(() => {
    const button = document.querySelector('.workspace-menu-toggle');
    const drawer = document.getElementById('workspace-drawer');
    const menu = document.getElementById('workspace-menu');
    const topbar = document.querySelector('.workspace-topbar');
    if (!button || !menu || !topbar || typeof drawer?.showModal !== 'function') return;

    const desktopMenu = menu.parentElement;
    const desktopTopbar = topbar.parentElement;
    const mobileHeader = button.parentElement;
    const compact = window.matchMedia('(max-width: 900px)');

    function updateLayout() {
        if (compact.matches) {
            mobileHeader.append(topbar);
            drawer.append(menu);
            button.hidden = false;
            return;
        }

        if (drawer.open) drawer.close();
        desktopMenu.insertBefore(menu, drawer);
        desktopTopbar.prepend(topbar);
        button.hidden = true;
    }

    button.addEventListener('click', () => {
        drawer.showModal();
        button.setAttribute('aria-expanded', 'true');
    });

    drawer.querySelector('.workspace-drawer-close').addEventListener('click', () => drawer.close());
    drawer.addEventListener('close', () => {
        button.setAttribute('aria-expanded', 'false');
        if (compact.matches) button.focus();
    });
    drawer.addEventListener('click', event => {
        if (event.target !== drawer) return;
        const { left, right, top, bottom } = drawer.getBoundingClientRect();
        if (event.clientX < left || event.clientX >= right || event.clientY < top || event.clientY >= bottom) drawer.close();
    });

    compact.addEventListener('change', updateLayout);
    updateLayout();
})();
