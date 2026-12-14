// Service worker de l'application installée. Il ne garde jamais une page de gestion (données
// privées) : les pages passent toujours par le réseau, avec la page « hors connexion » en
// secours ; seuls les fichiers de /build (noms uniques à chaque version) restent en cache.
const VERSION = @js($version);
const OFFLINE = @js($offline);
const CACHE = 'app-' + VERSION;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' })))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        if (self.registration.navigationPreload) {
            await self.registration.navigationPreload.enable();
        }
        for (const key of await caches.keys()) {
            if (key !== CACHE) await caches.delete(key);
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        event.respondWith((async () => {
            try {
                return (await event.preloadResponse) || (await fetch(request));
            } catch {
                return (await caches.match(OFFLINE)) || Response.error();
            }
        })());
        return;
    }

    if (url.pathname.startsWith('/build/')) {
        event.respondWith((async () => {
            const cache = await caches.open(CACHE);
            const hit = await cache.match(request);
            if (hit) return hit;
            const response = await fetch(request);
            if (response.ok) cache.put(request, response.clone());
            return response;
        })());
    }
});
