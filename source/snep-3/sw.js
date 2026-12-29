/* MatuPBX PWA service worker.
 * Intentional: NAO cacheia HTML/API autenticadas (sessoes do painel).
 * Cache apenas dos icones do app; todo o resto vai para a rede.
 * Necessario p/ instalabilidade (PWA) + icone na tela inicial do Android.
 */
var CACHE = 'matupbx-pwa-v1';

self.addEventListener('install', function (event) {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(keys.map(function (k) {
                return k === CACHE ? null : caches.delete(k);
            }));
        }).then(function () { return self.clients.claim(); })
    );
});

self.addEventListener('fetch', function (event) {
    var url = new URL(event.request.url);
    if (url.pathname.indexOf('/images/pwa/') !== -1) {
        event.respondWith(
            caches.match(event.request).then(function (cached) {
                if (cached) { return cached; }
                return fetch(event.request).then(function (res) {
                    var copy = res.clone();
                    caches.open(CACHE).then(function (c) { c.put(event.request, copy); });
                    return res;
                });
            })
        );
        return;
    }
    // Todo o resto (painel, SIP.js, API): rede apenas, sem interceptar.
});
