'use strict';

const wooPanelInvoicesMenu = document.querySelector('#toplevel_page_woopanel-invoices > a');
if (wooPanelInvoicesMenu) {
    wooPanelInvoicesMenu.target = '_blank';
    wooPanelInvoicesMenu.rel = 'noopener';
}
