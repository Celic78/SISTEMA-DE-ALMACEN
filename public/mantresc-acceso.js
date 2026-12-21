(() => {
    const busy = new Map();
    const messages = new WeakMap();
    let sequence = 0;

    // La paginación de Laravel usa spans para los enlaces no disponibles.
    document.querySelectorAll('nav span[aria-disabled="true"][aria-label]').forEach(item => {
        item.setAttribute('role', 'link');
        item.setAttribute('aria-label', item.textContent.includes('«') || item.getAttribute('aria-label').includes('Previous')
            ? 'Página anterior' : 'Página siguiente');
    });

    function markRequired(field) {
        const label = field.labels?.[0];
        if (!label || field.type === 'hidden') return;
        let mark = label.querySelector('.required-mark');
        if (!mark && field.required) {
            const caption = Array.from(label.childNodes).find(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
            if (!caption && !label.querySelector('[data-report-space-label]')) return;
            const wrap = document.createElement('span');
            const title = caption || label.querySelector('[data-report-space-label]');
            title.before(wrap);
            mark = document.createElement('span');
            mark.className = 'required-mark';
            mark.setAttribute('aria-hidden', 'true');
            mark.title = 'Obligatorio';
            mark.textContent = ' *';
            wrap.append(title, mark);
        }
        if (mark) mark.hidden = !field.required;
    }
    document.querySelectorAll('[required]').forEach(markRequired);
    new MutationObserver(changes => {
        for (const change of changes) {
            if (change.type === 'attributes') {
                markRequired(change.target);
                if (!change.target.willValidate) clearError(change.target);
            } else {
                for (const node of change.addedNodes) {
                    if (node.nodeType !== Node.ELEMENT_NODE) continue;
                    if (node.matches('[required]')) markRequired(node);
                    node.querySelectorAll('[required]').forEach(markRequired);
                }
            }
        }
    }).observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['required', 'disabled']});

    function showError(field, text, announce = true) {
        let message = messages.get(field);
        if (!message) {
            message = document.createElement('small');
            message.id = 'field-error-' + (++sequence);
            message.className = 'field-error';
            (field.closest('label') || field).after(message);
            messages.set(field, message);
            field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), message.id].filter(Boolean).join(' '));
        }
        if (announce) message.setAttribute('role', 'alert');
        else message.removeAttribute('role');
        message.textContent = text;
        message.hidden = false;
        field.setAttribute('aria-invalid', 'true');
    }

    function clearError(field) {
        const message = messages.get(field);
        if (!message) return;
        message.textContent = '';
        message.hidden = true;
        field.removeAttribute('aria-invalid');
    }

    document.addEventListener('invalid', event => {
        const field = event.target;
        if (!field.willValidate) return;
        const v = field.validity;
        let text = 'Revisa el formato de este dato.';
        if (v.valueMissing) {
            if (field.type === 'file') text = 'Adjunta el archivo requerido.';
            else if (field.type === 'checkbox') text = 'Marca esta casilla para continuar.';
            else if (field.matches('select, [type="radio"]')) text = 'Selecciona una opción.';
            else text = 'Completa este campo.';
        } else if (v.typeMismatch && field.type === 'email') text = 'Escribe un correo válido, por ejemplo nombre@dominio.mx.';
        else if (v.tooShort) text = 'Escribe al menos ' + field.minLength + ' caracteres.';
        else if (v.rangeUnderflow) text = 'El valor mínimo es ' + field.min + '.';
        else if (v.rangeOverflow) text = 'El valor máximo es ' + field.max + '.';
        else if (v.customError) text = field.validationMessage;
        showError(field, text);
    }, true);
    for (const type of ['input', 'change']) {
        document.addEventListener(type, event => clearError(event.target));
    }

    const summary = document.querySelector('[data-validation-summary]');
    if (summary) {
        // En pantallas con varias filas, no atribuir el error a una fila distinta.
        const errors = JSON.parse(summary.dataset.validationSummary || '{}');
        for (const [name, text] of Object.entries(errors)) {
            const fields = document.getElementsByName(name);
            // El resumen ya anuncia los errores devueltos por el servidor.
            if (fields.length === 1 && fields[0].type !== 'hidden') showError(fields[0], text[0], false);
        }
        const target = summary.closest('details');
        if (target) target.open = true;
        summary.focus();
    }

    // Esperar a que los validadores y diálogos de cada módulo acepten el envío.
    window.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || form.method !== 'post' || form.target === '_blank') return;
        const button = event.submitter;
        if (busy.has(form) || (button?.dataset.confirm && !window.confirm(button.dataset.confirm))) {
            event.preventDefault();
            return;
        }
        const status = document.createElement('span');
        status.className = 'submit-feedback';
        status.setAttribute('role', 'status');
        form.append(status);
        status.textContent = 'Enviando…';
        // Conservar el nombre y valor del botón en la petición.
        button?.setAttribute('aria-busy', 'true');
        const reset = () => {
            button?.removeAttribute('aria-busy');
            status.remove();
            busy.delete(form);
        };
        busy.set(form, reset);
        setTimeout(() => { if (busy.get(form) === reset) reset(); }, 30000);
    });
    window.addEventListener('pageshow', () => busy.forEach(reset => reset()));
})();
