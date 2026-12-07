'use strict';

const wooPanelMenu = document.querySelector('#toplevel_page_woopanel > a');
if (wooPanelMenu) {
    wooPanelMenu.target = '_blank';
    wooPanelMenu.rel = 'noopener';
}
