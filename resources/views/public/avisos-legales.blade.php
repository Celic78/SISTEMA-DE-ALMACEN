<dialog class="public-notice" id="privacidad" aria-labelledby="titulo-privacidad">
    <header>
        <h2 id="titulo-privacidad">Aviso de privacidad</h2>
        <form method="dialog"><button class="button button-secondary" autofocus>Cerrar</button></form>
    </header>
    <div class="notice-body" tabindex="0">
        <p class="notice-draft">Borrador. Falta confirmar el domicilio y el medio de contacto para las solicitudes de privacidad.</p>
        <h3>Responsables del tratamiento de datos</h3>
        <p>Las siguientes personas administran los datos personales del proyecto independiente SIRE-M, Sistema de Reportes Escolares y Mantenimiento.</p>
        <ul>
            <li>Cinthya Celic Cortes Lopez</li>
            <li>Durán García Keiry Nuria</li>
            <li>Flores Sanchez Tzianly Bricy</li>
        </ul>
        <h3>¿Qué información se utiliza?</h3>
        <p>Para identificar al personal y administrar los permisos, SIRE-M utiliza el nombre, el correo electrónico y el perfil asignado. El sistema envía códigos al correo registrado para activar la cuenta o recuperar el acceso.</p>
        <p>Al reportar una falla se registra quién la comunica, la ubicación del bien, la descripción y las fotografías que se adjunten. Evita incluir rostros, credenciales, datos de salud o información de otras personas que no sea necesaria para atender el reporte.</p>
        <h3>¿Para qué se utilizan los datos?</h3>
        <p>Coordinación revisa las incidencias y asigna las órdenes de trabajo. El personal técnico documenta la atención y solicita materiales. Almacén registra los movimientos relacionados con esas solicitudes. Cada perfil consulta la información que permiten sus permisos.</p>
        <p>El sistema mantiene un historial de operaciones y registra datos como la dirección IP para identificar la actividad de las cuentas. Los informes exportados pueden incluir datos del personal. Compártelos únicamente con personas autorizadas.</p>
        <h3>¿Qué derechos tienes?</h3>
        <p>Puedes solicitar el acceso a tus datos, la rectificación de información incorrecta, la cancelación de tus datos o la oposición a su tratamiento. Estos derechos se conocen como derechos ARCO.</p>
        <p>También puedes solicitar que se limite el uso o la divulgación de tu información y, cuando el tratamiento dependa de tu consentimiento, revocarlo.</p>
        <p>Dirige tu solicitud a las responsables del proyecto. Indica tu nombre, un medio para recibir la respuesta, los datos a los que se refiere tu petición y el derecho que deseas ejercer. Si solicitas una corrección, señala el cambio y aporta los documentos que lo respalden. Deberás acreditar tu identidad y, si actúas en nombre de otra persona, tu representación. Nunca envíes contraseñas ni códigos de acceso.</p>
        <h3>Cambios al aviso</h3>
        <p>Las actualizaciones de este texto se podrán consultar en el pie de página de SIRE-M.</p>
    </div>
</dialog>

<dialog class="public-notice" id="cookies" aria-labelledby="titulo-cookies">
    <header>
        <h2 id="titulo-cookies">Aviso de cookies</h2>
        <form method="dialog"><button class="button button-secondary" autofocus>Cerrar</button></form>
    </header>
    <div class="notice-body" tabindex="0">
        <p>Las cookies son pequeños datos que el navegador guarda para que SIRE-M reconozca tu sesión entre páginas.</p>
        <h3>Cookies necesarias</h3>
        <ul>
            <li><strong>Sesión ({{ config('session.cookie') }}).</strong> Permite mantener el acceso y continuar procesos como la activación de la cuenta. La sesión caduca tras {{ config('session.lifetime') }} minutos de inactividad.</li>
            <li><strong>Protección de solicitudes (XSRF-TOKEN).</strong> Ayuda a comprobar que las solicitudes corresponden a tu sesión y a prevenir envíos no autorizados.</li>
        </ul>
        <h3>Preferencia de apariencia</h3>
        <p>Si cambias entre el tema claro y el oscuro, el portal público guarda tu elección en el almacenamiento local del navegador con el nombre <code>mantresc-theme</code>. Esta preferencia se conserva hasta que la cambies o borres los datos del sitio.</p>
        <h3>¿Cómo puedes gestionar estos datos?</h3>
        <p>En la configuración de privacidad de tu navegador puedes eliminar los datos del sitio o bloquear las cookies. Si las bloqueas, es posible que no puedas iniciar sesión o enviar formularios. Si usas un equipo compartido, cierra la sesión al terminar.</p>
    </div>
</dialog>

<script>
    document.querySelectorAll('.notice-link[aria-controls]').forEach((button) => {
        const notice = document.getElementById(button.getAttribute('aria-controls'));
        button.addEventListener('click', () => {
            notice.showModal();
            notice.querySelector('.notice-body').scrollTop = 0;
        });
    });
</script>
