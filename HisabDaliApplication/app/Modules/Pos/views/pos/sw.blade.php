{{--
    M14.06 The service worker of the POS counter, sent as JavaScript by
    PosController::worker with the scope of the counter. It keeps the
    counter page last opened, its catalogue and the site's built CSS and
    JavaScript, and answers with them only when no answer comes from the
    server, for at most $hours hours. Everything else goes through
    untouched. Any redirect of the counter page (signed out, another
    business) clears what was kept. Written by hand (batch 10).
    Needs: $hours, $index (path of the counter's first page).
--}}
const KEEP = 'hisab-pos-v1';
const MAX_AGE = {{ (int) $hours }} * 3600 * 1000;
const INDEX = {!! json_encode($index, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!};
const ID = '[0-9a-fA-F-]{36}';
const PAGE = new RegExp('^' + INDEX + '/' + ID + '/?$');
const CATALOGUE = new RegExp('^' + INDEX + '/' + ID + '/catalogue$');

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil((async () => {
    for (const name of await caches.keys()) if (name.startsWith('hisab-pos-') && name !== KEEP) await caches.delete(name);
    await self.clients.claim();
})()));
self.addEventListener('message', (e) => { if (e.data === 'forget') e.waitUntil(caches.delete(KEEP)); });

const stamp = async (response, extra) => {
    const headers = new Headers(response.headers);
    Object.entries(extra).forEach(([k, v]) => headers.set(k, v));
    return new Response(await response.blob(), { status: response.status, statusText: response.statusText, headers });
};
const kept = async (key) => {
    const found = await (await caches.open(KEEP)).match(key);
    if (!found || Date.now() - Number(found.headers.get('X-Hisab-At') || 0) > MAX_AGE) return null;
    return stamp(found, { 'X-Hisab-Cached': '1' });
};
const nothing = () => new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><p style="font:18px sans-serif;padding:24px">' + {!! json_encode(__('pos.offline.no_page'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!} + '</p>', { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });

// The server first; what was kept only when no answer comes.
const fromServer = async (request, key) => {
    let response;
    try {
        response = await fetch(request);
        if ([502, 503, 504].includes(response.status)) throw new Error('down');
    } catch (e) {
        return (await kept(key)) || (request.mode === 'navigate' ? nothing() : Response.error());
    }
    if (response.ok && !response.redirected) {
        const copy = await stamp(response.clone(), { 'X-Hisab-At': String(Date.now()) });
        const store = await caches.open(KEEP);
        await store.put(key, copy).catch(() => {});
        if (request.mode === 'navigate') await store.put(INDEX + '?last', new Response(self.location.origin + key)).catch(() => {});
    } else if (response.type === 'opaqueredirect' || response.redirected || response.status === 401) {
        await caches.delete(KEEP);
    }
    return response;
};
const lastPage = async (request) => {
    try {
        return await fetch(request);
    } catch (e) {
        const last = await (await caches.open(KEEP)).match(INDEX + '?last');
        return last ? Response.redirect(await last.text(), 302) : nothing();
    }
};
const built = async (request) => {
    const store = await caches.open(KEEP);
    const found = await store.match(request);
    if (found) return found;
    const response = await fetch(request);
    if (response.ok) await store.put(request, response.clone()).catch(() => {});
    return response;
};

self.addEventListener('fetch', (e) => {
    const url = new URL(e.request.url);
    if (e.request.method !== 'GET' || url.origin !== self.location.origin) return;
    const page = e.request.mode === 'navigate';
    if (page && PAGE.test(url.pathname)) e.respondWith(fromServer(e.request, url.pathname));
    else if (page && url.pathname === INDEX) e.respondWith(lastPage(e.request));
    else if (CATALOGUE.test(url.pathname) && !url.searchParams.has('fresh')) e.respondWith(fromServer(e.request, url.pathname));
    else if (url.pathname.startsWith('/build/')) e.respondWith(built(e.request));
});
