'use strict';

(() => {
    const sidebar = document.querySelector('.dashboard-sidebar');
    const navigation = sidebar?.querySelector('.dashboard-nav');
    if (!navigation) return;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'dashboard-menu-toggle';
    button.innerHTML = '<span class="dashboard-menu-icon" aria-hidden="true"></span><span>منو</span>';
    navigation.id = 'workspace-navigation';
    button.setAttribute('aria-controls', navigation.id);
    sidebar.insertBefore(button, navigation);
    sidebar.dataset.menuEnhanced = '';
    const toggle = open => {
        sidebar.toggleAttribute('data-menu-open', open);
        button.setAttribute('aria-expanded', String(open));
    };
    toggle(false);
    button.addEventListener('click', () => toggle(!sidebar.hasAttribute('data-menu-open')));
    sidebar.addEventListener('keydown', event => {
        if (event.key === 'Escape' && sidebar.hasAttribute('data-menu-open')) {
            toggle(false);
            button.focus();
        }
    });
})();
