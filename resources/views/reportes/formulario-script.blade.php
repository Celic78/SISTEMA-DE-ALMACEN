<script>
(() => {
    const form = document.querySelector('[data-report-wizard]');
    if (!form) return;

    const steps = Array.from(form.querySelectorAll('[data-step]'));
    const previous = form.querySelector('[data-previous]');
    const next = form.querySelector('[data-next]');
    const submit = form.querySelector('[type="submit"]');
    let index = 0;

    function showStep(focus) {
        steps.forEach((step, position) => { step.hidden = position !== index; });
        previous.hidden = index === 0;
        const ultimoPaso = index === steps.length - 1;
        next.hidden = ultimoPaso;
        next.disabled = ultimoPaso;
        submit.hidden = !ultimoPaso;
        submit.disabled = !ultimoPaso;
        if (focus) {
            const heading = steps[index].querySelector('h2');
            heading.tabIndex = -1;
            heading.focus();
        }
    }

    next.addEventListener('click', () => {
        if (index < steps.length - 1 && Array.from(steps[index].querySelectorAll('input, select, textarea')).every(field => field.reportValidity())) {
            index += 1;
            showStep(true);
        }
    });
    previous.addEventListener('click', () => {
        if (index === 0) return;
        index -= 1;
        showStep(true);
    });
    form.addEventListener('invalid', event => {
        if (submit.disabled) return;
        const position = steps.findIndex(step => step.contains(event.target));
        if (position !== -1 && steps[position].hidden) {
            index = position;
            showStep(false);
        }
    }, true);
    showStep(false);

    const building = form.querySelector('[data-report-building]');
    const kind = form.querySelector('[data-report-space-kind]');
    const kindWrapper = form.querySelector('[data-report-space-kind-wrapper]');
    const space = form.querySelector('[data-report-space]');
    const spaceLabel = form.querySelector('[data-report-space-label]');
    const catalog = form.querySelector('[data-report-space-catalog]');
    const spaces = Array.from(catalog.content.querySelectorAll('option'));
    const kinds = new Map([['Aula', 'Aulas'], ['Laboratorio', 'Laboratorios'], ['Oficina', 'Oficinas y departamentos'],
        ['Área', 'Áreas comunes'], ['Baño', 'Sanitarios'], ['Acceso', 'Accesos y escaleras'], ['Otro', 'Otros espacios']]);

    function group(option) {
        if (option.dataset.kind === 'Zona') return 'Área';
        if (option.dataset.kind.startsWith('Cubículo')) return 'Oficina';
        return kinds.has(option.dataset.kind) ? option.dataset.kind : 'Otro';
    }

    const floor = form.querySelector('[data-report-floor]');
    const floorWrapper = form.querySelector('[data-report-floor-wrapper]');
    const floorOrder = ['Planta baja', 'Planta alta', 'Exterior', 'Por confirmar'];
    const inBuilding = option => option.dataset.building === building.value;
    const onFloor = option => inBuilding(option) && option.dataset.floor === floor.value;

    function showSpaces(selected = '') {
        const matching = spaces.filter(option => onFloor(option) && group(option) === kind.value);
        spaceLabel.textContent = ['Aula', 'Laboratorio'].includes(kind.value) ? kind.value : 'Espacio';
        const placeholder = !building.value ? 'Primero selecciona una ubicación'
            : !floor.options.length ? 'Esta ubicación aún no tiene espacios'
            : !floor.value ? 'Primero selecciona una planta'
            : !kind.value ? 'Primero selecciona el tipo de espacio'
            : kind.value === 'Aula' ? 'Selecciona un aula' : 'Selecciona un espacio';
        space.replaceChildren(new Option(placeholder, ''));
        const prefix = floor.value + ' · ';
        for (const option of matching) {
            const name = option.dataset.spaceName;
            space.add(new Option(name.startsWith(prefix) ? name.slice(prefix.length) : name, option.value));
        }
        space.value = matching.some(option => option.value === selected) ? selected : '';
        space.dispatchEvent(new Event('change'));
    }

    function showKinds(selected = '') {
        const options = spaces.filter(onFloor);
        const available = new Set(options.map(group));
        kind.replaceChildren();
        kindWrapper.hidden = available.size < 2;
        kind.required = !kindWrapper.hidden;
        if (kind.required) kind.add(new Option('Selecciona el tipo de espacio', ''));
        for (const [value, label] of kinds) {
            if (available.has(value)) kind.add(new Option(label, value));
        }
        const current = options.find(option => option.value === selected);
        if (current) kind.value = group(current);
        showSpaces(selected);
    }

    function showFloors(selected = '') {
        const options = spaces.filter(inBuilding);
        const floors = [...new Set(options.map(option => option.dataset.floor))];
        const rank = name => floorOrder.includes(name) ? floorOrder.indexOf(name) : floorOrder.length;
        floors.sort((a, b) => rank(a) - rank(b));
        floor.replaceChildren();
        floorWrapper.hidden = floors.length < 2;
        floor.disabled = floorWrapper.hidden;
        floor.required = !floorWrapper.hidden;
        if (floor.required) floor.add(new Option('Selecciona una planta', ''));
        for (const name of floors) floor.add(new Option(name, name));
        const current = options.find(option => option.value === selected);
        if (current) floor.value = current.dataset.floor;
        showKinds(selected);
    }

    building.addEventListener('change', () => showFloors());
    floor.addEventListener('change', () => showKinds());
    kind.addEventListener('change', () => showSpaces());
    showFloors(space.dataset.selected);

    const assets = form.querySelector('[data-report-assets]');
    const assetName = assets.querySelector('[data-report-asset-name]');
    const unit = assets.querySelector('[data-report-asset-unit]');
    const unitWrapper = assets.querySelector('[data-report-asset-unit-wrapper]');
    const other = assets.querySelector('[data-report-asset-other]');
    const otherFields = Array.from(other.querySelectorAll('input'));
    const status = assets.querySelector('[data-report-asset-status]');
    const otherValue = '__otro__';
    let inventory = [];
    let loadId = 0;

    const typesByCategory = @json($tiposPorCategoria);
    const detail = assets.querySelector('[data-unit-detail]');
    function showUnitDetail() {
        const item = inventory.find(item => String(item.id) === unit.value);
        detail.textContent = item ? [item.codigo_inventario, item.ubicacion_interna].filter(Boolean).join(' · ') : '';
        detail.hidden = !item;
    }

    unit.addEventListener('change', showUnitDetail);

    function showAssetUnits(selected = '') {
        const isOther = assetName.value === otherValue;
        const isType = assetName.value.startsWith('__tipo__:');
        other.hidden = !isOther && !isType;
        other.querySelector('[data-manual-name]').hidden = !isOther;
        otherFields.forEach(input => { input.disabled = !isOther; });
        otherFields[0].required = isOther;
        otherFields[1].disabled = other.hidden;

        const matches = inventory.filter(item => item.nombre === assetName.value);
        unitWrapper.hidden = matches.length === 0;
        unit.disabled = matches.length === 0;
        unit.required = matches.length > 0;
        unit.replaceChildren(new Option('Selecciona el número o código', ''));
        matches.forEach(item => unit.add(new Option(item.codigo_inventario, item.id)));
        if (matches.length === 1 && String(matches[0].id_espacio) === space.value) unit.value = unit.options[1].value;
        if (matches.some(item => String(item.id) === selected)) unit.value = selected;
        showUnitDetail();
    }

    async function loadAssets(selectedName = '', selectedUnit = '') {
        const requestId = ++loadId;
        inventory = [];
        next.disabled = Boolean(space.value);
        assetName.setAttribute('aria-busy', String(next.disabled));
        status.hidden = !space.value;
        status.textContent = space.value ? 'Cargando inventario…' : '';
        assetName.replaceChildren(new Option(space.value ? 'Cargando inventario…' : 'Primero selecciona un espacio', ''));
        showAssetUnits();
        if (!space.value) return;

        try {
            const response = await fetch(assets.dataset.url.replace('__espacio__', encodeURIComponent(space.value)), {
                headers: { Accept: 'application/json' }
            });
            if (!response.ok || response.redirected) throw new Error('Inventario no disponible');
            const items = await response.json();
            if (requestId !== loadId) return;
            inventory = items;
            status.hidden = true;
            status.textContent = '';
        } catch {
            if (requestId !== loadId) return;
            status.textContent = 'No se pudo consultar el inventario. Puedes escribir el nombre y número del bien.';
            status.hidden = false;
        }

        assetName.replaceChildren(new Option('Selecciona el bien afectado', ''));
        const esModuloConMesas = ['Cafetería', 'Taller de música'].includes(space.selectedOptions[0]?.textContent);
        if (['Aula', 'Laboratorio'].includes(kind.value) || esModuloConMesas) {
            for (const [category, types] of Object.entries(typesByCategory)) {
                const common = document.createElement('optgroup');
                common.label = category;
                for (const type of types.filter(type => !esModuloConMesas || ['Mesa', 'Silla'].includes(type))) common.append(new Option(type, '__tipo__:' + type));
                assetName.append(common);
            }
        }
        if (inventory.length) {
            const registered = document.createElement('optgroup');
            registered.label = 'Bienes con código de inventario';
            for (const name of new Set(inventory.map(item => item.nombre))) registered.append(new Option(name, name));
            assetName.append(registered);
        }
        if (inventory.some(item => String(item.id_espacio) !== space.value)) {
            status.textContent = 'Hay muebles registrados por planta. Elige un código solo si coincide con la etiqueta del mueble. Si lo desconoces, elige el tipo de bien.';
            status.hidden = false;
        }
        assetName.add(new Option('Otro mueble o elemento no inventariado', otherValue));
        if (Array.from(assetName.options).some(option => option.value === selectedName)) assetName.value = selectedName;
        showAssetUnits(selectedUnit);
        assetName.setAttribute('aria-busy', 'false');
        next.disabled = false;
    }

    space.addEventListener('change', () => {
        otherFields.forEach(input => { input.value = ''; });
        loadAssets();
    });
    assetName.addEventListener('change', () => showAssetUnits());
    loadAssets(assetName.dataset.selected, unit.dataset.selected);


    const reportTime = form.querySelector('[data-report-time]');
    if (reportTime) {
        const serverTime = Number(reportTime.dataset.reportTime);
        const start = performance.now();
        const formatter = new Intl.DateTimeFormat('es-MX', {
            timeZone: 'America/Mexico_City',
            year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
        });
        const refreshTime = () => {
            const current = new Date(serverTime + performance.now() - start);
            reportTime.dateTime = current.toISOString();
            reportTime.textContent = formatter.format(current);
        };
        refreshTime();
        window.setInterval(refreshTime, 1000);
    }

})();
</script>
