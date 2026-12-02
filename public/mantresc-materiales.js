document.querySelectorAll('[data-material-picker]').forEach(picker => {
    const searchBox = picker.querySelector('[data-material-search-box]');
    const search = picker.querySelector('[data-material-search]');
    const select = picker.querySelector('[name="id_material"]');
    const status = picker.querySelector('[data-material-search-status]');
    const [placeholder, ...materials] = Array.from(select.options);
    const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();

    searchBox.hidden = false;
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
    });
    search.addEventListener('input', () => {
        const term = normalize(search.value);
        const selected = select.value;
        const matching = materials.filter(option => normalize(option.dataset.materialName).includes(term));

        select.replaceChildren(placeholder, ...matching);
        select.value = matching.some(option => option.value === selected) ? selected : '';
        status.textContent = matching.length ? '' : 'No encontramos materiales con ese nombre.';
    });
});
