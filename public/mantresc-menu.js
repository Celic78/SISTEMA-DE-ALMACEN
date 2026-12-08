(() => {
    const menu = document.querySelector('.workspace-mobile-menu');
    const topbar = document.querySelector('.workspace-topbar');
    if (!menu || !topbar) return;

    const toggle = menu.querySelector('summary');
    const desktop = topbar.parentElement;
    const mobile = menu.parentElement;
    const compact = window.matchMedia('(max-width: 900px)');

    function updateLayout() {
        if (compact.matches) {
            mobile.append(topbar);
        } else {
            menu.open = false;
            desktop.prepend(topbar);
        }
    }

    menu.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            toggle.focus();
        }
    });
    compact.addEventListener('change', updateLayout);
    updateLayout();
})();
