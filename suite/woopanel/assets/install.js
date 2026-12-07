'use strict';

(() => {
    const config = document.currentScript.dataset;
    if (!window.isSecureContext) return;
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(config.worker, { scope: config.scope }).catch(() => {
            // Browser installation can still be available through the manifest.
        });
    }
    if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone) return;
    const button = document.querySelector('[data-woopanel-install]');
    const help = document.querySelector('[data-woopanel-install-help]');
    if (!button || !help) return;
    let prompt;
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        prompt = event;
    });
    window.addEventListener('appinstalled', () => { button.hidden = help.hidden = true; });
    button.hidden = false;
    button.addEventListener('click', async () => {
        if (!prompt) {
            help.hidden = !help.hidden;
            return;
        }
        const request = prompt;
        prompt = undefined;
        await request.prompt();
    });
})();
