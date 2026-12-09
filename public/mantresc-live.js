const panel = document.querySelector('[data-live-panel]');
const notifications = document.querySelector('[data-live-notifications]');
const editedForms = new WeakSet();
let refreshing = false;

function hasDraft(form) {
    if (!editedForms.has(form)) return false;

    const original = form.cloneNode(true);
    HTMLFormElement.prototype.reset.call(original);
    return Array.from(form.elements).some((field, index) => {
        const initial = original.elements[index];
        if (field.type === 'file') return field.files.length > 0;
        if (field.matches('[data-recoleccion-fecha-campo]')) return field.value !== '';
        if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== initial.checked;
        if (field instanceof HTMLSelectElement) {
            return Array.from(field.options).some((option, position) => option.selected !== initial.options[position].selected);
        }
        return field.value !== initial.value;
    });
}

function isInUse(card) {
    return card.contains(document.activeElement)
        || card.querySelector('details[open], dialog[open]') !== null
        || Array.from(card.querySelectorAll('form')).some(hasDraft);
}

function refreshCards(updatedPanel) {
    const currentCards = new Map(Array.from(panel.children, card => [card.dataset.liveKey, card]));
    let position = panel.firstElementChild;
    for (const incoming of updatedPanel.children) {
        const key = incoming.dataset.liveKey;
        const current = currentCards.get(key);
        currentCards.delete(key);

        if (current && isInUse(current)) {
            const material = current.querySelector('[data-live-material]');
            const updatedMaterial = incoming.querySelector('[data-live-material]');
            if (material && updatedMaterial && material.innerHTML !== updatedMaterial.innerHTML) {
                material.replaceChildren(...updatedMaterial.childNodes);
            }
            if (current === position) position = current.nextElementSibling;
            continue;
        }

        const card = current?.isEqualNode(incoming) ? current : document.importNode(incoming, true);
        if (current && card !== current) {
            if (position === current) position = current.nextElementSibling;
            current.remove();
        }
        if (card !== position) panel.insertBefore(card, position);
        position = card.nextElementSibling;
    }

    for (const card of currentCards.values()) {
        if (!isInUse(card)) card.remove();
    }
}

if (panel) {
    panel.addEventListener('input', event => {
        if (event.target.form) editedForms.add(event.target.form);
    });

    panel.addEventListener('change', event => {
        const toggle = event.target;
        if (toggle.form) editedForms.add(toggle.form);
        if (!toggle.matches('.assignment-option input[type="checkbox"]')) return;

        const field = toggle.closest('.assignment-option')?.querySelector('.assignment-option-field :is(input, select)');
        if (!field) return;

        field.disabled = !toggle.checked;
        field.required = toggle.checked;
    });
}

if (panel || notifications) {
    window.setInterval(async () => {
        if (document.hidden || refreshing) return;

        refreshing = true;
        try {
            const response = await fetch(window.location.href, { cache: 'no-store' });
            if (!response.ok || response.redirected) return;

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updatedNotifications = page.querySelector('[data-live-notifications]');
            if (notifications && updatedNotifications && !notifications.contains(document.activeElement)
                && notifications.innerHTML !== updatedNotifications.innerHTML) {
                notifications.replaceChildren(...updatedNotifications.childNodes);
            }

            const updatedPanel = page.querySelector('[data-live-panel]');
            if (panel && updatedPanel) refreshCards(updatedPanel);
        } catch {
            // Keep the last confirmed state when a refresh fails.
        } finally {
            refreshing = false;
        }
    }, 15000);
}