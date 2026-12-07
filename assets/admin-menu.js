'use strict';

const wooPanelReportsMenu = document.querySelector('#toplevel_page_woopanel-reports > a');
if (wooPanelReportsMenu) {
    wooPanelReportsMenu.target = '_blank';
    wooPanelReportsMenu.rel = 'noopener';
}
