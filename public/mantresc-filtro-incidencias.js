(() => {
    const formulario = document.getElementById('filtro-incidencias-periodo');
    if (!formulario) return;

    const periodo = formulario.elements.periodo;
    const campos = formulario.querySelectorAll('[data-periodos]');
    const mostrarCampos = () => {
        campos.forEach((campo) => {
            const visible = campo.dataset.periodos.split(' ').includes(periodo.value);
            campo.hidden = !visible;
            campo.querySelector('input, select').disabled = !visible;
        });
    };

    periodo.addEventListener('change', mostrarCampos);
    mostrarCampos();
})();
