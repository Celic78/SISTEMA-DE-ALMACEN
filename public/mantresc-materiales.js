(() => {
    const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
    const nextRow = new WeakMap();
    const clockStates = new WeakMap();
    const started = performance.now();
    const minuteOf = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

    function filterItems(dropdown) {
        const term = normalize(dropdown.querySelector('[data-material-search]').value);
        let matches = 0;
        dropdown.querySelectorAll('[data-material-group]').forEach(group => {
            const options = Array.from(group.querySelectorAll('[data-material-option]'));
            options.forEach(option => {
                option.hidden = !normalize(option.textContent).includes(term);
                if (!option.hidden) matches += 1;
            });
            group.hidden = options.every(option => option.hidden);
        });
        dropdown.querySelector('[data-material-search-status]').textContent = matches
            ? '' : 'No encontramos artículos con ese nombre.';
    }

    function scheduleState(schedule) {
        if (!clockStates.has(schedule)) {
            clockStates.set(schedule, {
                days: 10,
                formatter: new Intl.DateTimeFormat('en-CA', {
                    timeZone: schedule.dataset.zona,
                    year: 'numeric', month: '2-digit', day: '2-digit',
                    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
                }),
            });
        }

        return clockStates.get(schedule);
    }

    function localNow(schedule, state) {
        const clock = Number(schedule.dataset.reloj) + performance.now() - started;
        const parts = Object.fromEntries(state.formatter.formatToParts(clock).map(({ type, value }) => [type, value]));
        return {
            date: [parts.year, parts.month, parts.day].join('-'),
            minute: minuteOf(parts.hour + ':' + parts.minute),
        };
    }

    function refreshDates(schedule) {
        const state = scheduleState(schedule);
        const now = localNow(schedule, state);
        const dates = schedule.querySelector('[name="fecha_recoleccion"]');
        const chosen = dates.value;
        const closing = minuteOf(schedule.dataset.cierre);
        const day = new Date(now.date + 'T00:00:00Z');
        const label = new Intl.DateTimeFormat('es-MX', { timeZone: 'UTC', dateStyle: 'full' });
        const options = [new Option('Selecciona una fecha', '')];

        while (options.length <= state.days) {
            const value = day.toISOString().slice(0, 10);
            if (day.getUTCDay() % 6 !== 0 && (value !== now.date || now.minute < closing)) {
                options.push(new Option(label.format(day), value));
            }
            day.setUTCDate(day.getUTCDate() + 1);
        }

        dates.replaceChildren(...options);
        dates.value = options.some(option => option.value === chosen) ? chosen : '';
    }

    function refreshTimes(schedule) {
        const now = localNow(schedule, scheduleState(schedule));
        const day = schedule.querySelector('[name="fecha_recoleccion"]').value;
        const time = schedule.querySelector('[name="hora_recoleccion"]');
        const chosen = time.value;
        const opening = minuteOf(schedule.dataset.apertura);
        const closing = minuteOf(schedule.dataset.cierre);
        const start = day === now.date ? Math.max(opening, now.minute + 1) : opening;
        const options = [new Option(day ? 'Selecciona una hora' : 'Selecciona una fecha primero', '')];

        if (day && day >= now.date) {
            for (let minute = start; minute <= closing; minute += 1) {
                const value = String(Math.floor(minute / 60)).padStart(2, '0') + ':' + String(minute % 60).padStart(2, '0');
                options.push(new Option(value, value));
            }
        }

        time.replaceChildren(...options);
        time.value = options.some(option => option.value === chosen) ? chosen : '';
    }

    document.addEventListener('click', event => {
        const option = event.target.closest('[data-material-option]');
        if (option) {
            const dropdown = option.closest('[data-material-dropdown]');
            const select = option.closest('[data-material-picker]').querySelector('[data-material-select]');
            select.value = option.dataset.materialOption;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            const summary = dropdown.querySelector('summary');
            summary.textContent = option.textContent.trim();
            dropdown.open = false;
            summary.focus();
            return;
        }

        document.querySelectorAll('[data-material-dropdown][open]').forEach(dropdown => {
            if (!dropdown.contains(event.target)) dropdown.open = false;
        });

        const more = event.target.closest('[data-recoleccion-mas]');
        if (more) {
            const schedule = more.closest('[data-recoleccion]');
            scheduleState(schedule).days += 10;
            refreshDates(schedule);
            refreshTimes(schedule);
            schedule.querySelector('[name="fecha_recoleccion"]').focus();
            return;
        }

        const button = event.target.closest('[data-material-add], [data-material-remove]');
        if (!button) return;

        const request = button.closest('[data-material-request]');
        const list = request.querySelector('[data-material-list]');
        const addButton = request.querySelector('[data-material-add]');

        if (button === addButton) {
            if (list.children.length >= 15) return;

            const number = nextRow.get(request) ?? 1;
            nextRow.set(request, number + 1);
            const row = request.querySelector('[data-material-template]').content.cloneNode(true);
            row.querySelectorAll('[name]').forEach(field => {
                field.name = field.name.replace('__fila__', String(number));
            });
            const summary = row.querySelector('summary');
            list.append(row);
            summary.focus();
        } else {
            button.closest('[data-material-picker]').remove();
            addButton.disabled = false;
            addButton.focus();
        }

        addButton.disabled = list.children.length >= 15;
    });

    document.addEventListener('toggle', event => {
        const dropdown = event.target;
        if (!dropdown.matches('[data-material-dropdown]') || !dropdown.open) return;

        const search = dropdown.querySelector('[data-material-search]');
        search.value = '';
        filterItems(dropdown);
        search.focus();
    }, true);

    document.addEventListener('keydown', event => {
        if (event.key === 'Enter' && event.target.matches('[data-material-search]')) event.preventDefault();
        const dropdown = event.target.closest('[data-material-dropdown][open]');
        if (event.key === 'Escape' && dropdown) {
            event.preventDefault();
            dropdown.open = false;
            dropdown.querySelector('summary').focus();
        }
    });

    document.addEventListener('input', event => {
        if (event.target.matches('[data-material-search]')) {
            filterItems(event.target.closest('[data-material-dropdown]'));
        }
    });

    document.addEventListener('focusin', event => {
        if (!event.target.matches('[name="fecha_recoleccion"], [name="hora_recoleccion"]')) return;

        const schedule = event.target.closest('[data-recoleccion]');
        refreshDates(schedule);
        refreshTimes(schedule);
    });

    document.addEventListener('change', event => {
        if (event.target.matches('[name="fecha_recoleccion"]')) {
            refreshTimes(event.target.closest('[data-recoleccion]'));
        }
    });

    document.addEventListener('submit', event => {
        if (!event.submitter?.matches('[data-envia-requisicion]')) return;

        const schedule = event.target.querySelector('[data-recoleccion]');
        refreshDates(schedule);
        refreshTimes(schedule);
        const empty = Array.from(schedule.querySelectorAll('select')).find(select => !select.value);
        if (empty) {
            event.preventDefault();
            const required = empty.required;
            empty.required = true;
            empty.reportValidity();
            empty.required = required;
        }
    });
})();
