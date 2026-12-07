'use strict';

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || request.mode !== 'navigate') return;
    const url = new URL(request.url);
    const scope = new URL(self.registration.scope);
    if (url.origin !== scope.origin || ![scope.pathname, scope.pathname + '/login'].includes(url.pathname) ||
        !['woopanel', 'woopanel_invoices', 'woopanel_reports'].includes(url.searchParams.get('action') || 'woopanel')) return;
    event.respondWith(fetch(request).catch(() => new Response(
        '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WooPanel</title><h1>اتصال اینترنت برقرار نیست</h1><p>پس از اتصال، صفحهٔ WooPanel را دوباره باز کنید.</p></html>',
        { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } }
    )));
});
