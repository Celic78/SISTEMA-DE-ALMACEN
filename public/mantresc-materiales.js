(() => {
    const words = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().match(/[a-z0-9]+/g) ?? [];
    const nextRow = new WeakMap();
    const groupOptions = new WeakMap();
    const clockStates = new WeakMap();
    const started = performance.now();
    const minuteOf = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));

    function oneEdit(first, second) {
        if (Math.abs(first.length - second.length) > 1) return false;

        const [shorter, longer] = first.length > second.length ? [second, first] : [first, second];
        let index = 0;
        while (index < shorter.length && shorter[index] === longer[index]) index += 1;

        return longer.slice(index + 1) === shorter.slice(index + (shorter.length === longer.length ? 1 : 0));
    }

    function scoreOption(option, terms) {
        const label = words(option.textContent);
        let score = 0;
        for (const term of terms) {
            if (label.some(word => word === term)) continue;
            if (label.some(word => word.includes(term))) {
                score += 1;
            } else if (/^[a-z]{4,}$/.test(term) && label.some(word => /^[a-z]+$/.test(word) && oneEdit(term, word))) {
                score += 2;
            } else {
                return Infinity;
            }
        }

        return score;
    }

    function filterItems(dropdown) {
        const terms = words(dropdown.querySelector('[data-material-search]').value);
        let matches = 0;
        dropdown.querySelectorAll('[data-material-group]').forEach(group => {
            if (!groupOptions.has(group)) {
                groupOptions.set(group, Array.from(group.querySelectorAll('[data-material-option]')));
            }

            const options = groupOptions.get(group).map(option => ({ option, score: scoreOption(option, terms) }));
            for (const { option, score } of options.sort((first, second) => first.score - second.score)) {
                option.hidden = !Number.isFinite(score);
                if (!option.hidden) matches += 1;
                group.append(option);
            }
            group.hidden = options.every(({ option }) => option.hidden);
        });
        dropdown.querySelector('[data-material-search-status]').textContent = matches ? '' : 'No hay coincidencias.';
    }

    document.querySelectorAll('[data-space-picker]').forEach(picker => {
        const select = picker.querySelector('select');
        const dropdown = picker.querySelector('details');
        const list = dropdown.querySelector('.material-dropdown-options');
        for (const sourceGroup of select.querySelectorAll('optgroup')) {
            const group = document.createElement('div');
            group.dataset.materialGroup = '';
            const title = document.createElement('strong');
            title.textContent = sourceGroup.label;
            group.append(title);
            for (const source of sourceGroup.querySelectorAll('option')) {
                const option = document.createElement('button');
                option.type = 'button';
                option.dataset.materialOption = source.value;
                option.textContent = source.textContent.trim();
                group.append(option);
            }
            list.append(group);
        }

        dropdown.querySelector('summary').textContent = select.selectedOptions[0].textContent.trim();
        select.hidden = true;
        dropdown.hidden = false;
    });

    function localNow(schedule) {
        if (!clockStates.has(schedule)) {
            clockStates.set(schedule, new Intl.DateTimeFormat('en-CA', {
                timeZone: schedule.dataset.zona,
                year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
            }));
        }

        const clock = Number(schedule.dataset.reloj) + performance.now() - started;
        const parts = Object.fromEntries(clockStates.get(schedule).formatToParts(clock).map(({ type, value }) => [type, value]));
        return {
            date: [parts.year, parts.month, parts.day].join('-'),
            minute: minuteOf(parts.hour + ':' + parts.minute),
        };
    }

    const isWeekend = date => new Date(date + 'T00:00:00Z').getUTCDay() % 6 === 0;
    const hourText = minute => String(Math.floor(minute / 60)).padStart(2, '0')
        + ':' + String(minute % 60).padStart(2, '0');

    const displayedMonths = new WeakMap();
    const monthLabel = new Intl.DateTimeFormat('es-MX', { timeZone: 'UTC', month: 'long', year: 'numeric' });
    const dateLabel = new Intl.DateTimeFormat('es-MX', { timeZone: 'UTC', dateStyle: 'full' });

    function unavailable(schedule, date, now) {
        return date < now.date || isWeekend(date)
            || JSON.parse(schedule.dataset.inhabiles).includes(date)
            || (date === now.date && now.minute >= minuteOf(schedule.dataset.cierre));
    }

    function renderCalendar(schedule) {
        const now = localNow(schedule);
        const currentMonth = now.date.slice(0, 7) + '-01';
        const calendar = schedule.querySelector('[data-recoleccion-calendario]');
        const selected = schedule.querySelector('[name="fecha_recoleccion"]').value;
        const month = new Date((displayedMonths.get(schedule) ?? (selected ? selected.slice(0, 7) + '-01' : currentMonth)) + 'T00:00:00Z');
        const cursor = new Date(month);
        const cells = ['L', 'M', 'X', 'J', 'V', 'S', 'D'].map(day => {
            const label = document.createElement('strong');
            label.textContent = day;
            return label;
        });
        const firstWeekday = (month.getUTCDay() + 6) % 7;
        for (let blank = 0; blank < firstWeekday; blank += 1) cells.push(document.createElement('span'));

        while (cursor.getUTCMonth() === month.getUTCMonth()) {
            const day = document.createElement('button');
            const date = cursor.toISOString().slice(0, 10);
            day.type = 'button';
            day.textContent = cursor.getUTCDate();
            day.dataset.recoleccionDia = date;
            day.disabled = unavailable(schedule, date, now);
            day.setAttribute('aria-label', dateLabel.format(cursor));
            day.setAttribute('aria-pressed', String(date === selected));
            cells.push(day);
            cursor.setUTCDate(cursor.getUTCDate() + 1);
        }

        calendar.querySelector('[data-recoleccion-titulo]').textContent = monthLabel.format(month);
        calendar.querySelector('[data-recoleccion-mes="-1"]').disabled = month.toISOString().slice(0, 10) <= currentMonth;
        calendar.querySelector('[data-recoleccion-dias]').replaceChildren(...cells);
    }

    function updateSchedule(schedule) {
        const now = localNow(schedule);
        const date = schedule.querySelector('[name="fecha_recoleccion"]').value;
        const time = schedule.querySelector('[name="hora_recoleccion"]');
        const opening = minuteOf(schedule.dataset.apertura);
        const isToday = date === now.date && !unavailable(schedule, date, now);
        time.min = hourText(isToday ? Math.max(opening, now.minute + 1) : opening);
    }

    document.addEventListener('click', event => {
        const day = event.target.closest('[data-recoleccion-dia]');
        const direction = event.target.closest('[data-recoleccion-mes]');
        if (day || direction) {
            const schedule = (day ?? direction).closest('[data-recoleccion]');
            const calendar = schedule.querySelector('[data-recoleccion-calendario]');
            const date = schedule.querySelector('[name="fecha_recoleccion"]');

            if (direction) {
                const shown = displayedMonths.get(schedule) ?? (date.value || localNow(schedule).date).slice(0, 7) + '-01';
                const next = new Date(shown + 'T00:00:00Z');
                next.setUTCMonth(next.getUTCMonth() + Number(direction.dataset.recoleccionMes));
                displayedMonths.set(schedule, next.toISOString().slice(0, 10));
                renderCalendar(schedule);
            } else if (!unavailable(schedule, day.dataset.recoleccionDia, localNow(schedule))) {
                date.value = day.dataset.recoleccionDia;
                date.dispatchEvent(new Event('change', { bubbles: true }));
                calendar.querySelector('[data-recoleccion-fecha]').textContent = day.getAttribute('aria-label');
                schedule.querySelector('[data-recoleccion-error]').textContent = '';
                calendar.open = false;
                calendar.querySelector('summary').focus();
                updateSchedule(schedule);
            } else {
                renderCalendar(schedule);
            }
            return;
        }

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
        if (dropdown.matches('[data-recoleccion-calendario]') && dropdown.open) {
            renderCalendar(dropdown.closest('[data-recoleccion]'));
            return;
        }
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
        if (event.target.matches('[name="hora_recoleccion"]')) {
            updateSchedule(event.target.closest('[data-recoleccion]'));
        }
    });

    document.addEventListener('submit', event => {
        if (!event.submitter?.matches('[data-envia-requisicion]')) return;

        const schedule = event.target.querySelector('[data-recoleccion]');
        const date = schedule.querySelector('[name="fecha_recoleccion"]').value;
        const calendar = schedule.querySelector('[data-recoleccion-calendario]');
        if (!date || unavailable(schedule, date, localNow(schedule))) {
            event.preventDefault();
            schedule.querySelector('[data-recoleccion-error]').textContent = 'Selecciona un día hábil disponible.';
            calendar.open = true;
            renderCalendar(schedule);
            calendar.querySelector('summary').focus();
            return;
        }

        updateSchedule(schedule);
        const time = schedule.querySelector('[name="hora_recoleccion"]');
        const required = time.required;
        time.required = true;
        const valid = time.reportValidity();
        time.required = required;
        if (!valid) event.preventDefault();
    });
})();
