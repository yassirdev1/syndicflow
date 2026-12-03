import { cleanupOutdatedCaches, matchPrecache, precacheAndRoute } from 'workbox-precaching'
import { registerRoute } from 'workbox-routing'
import { NetworkOnly } from 'workbox-strategies'

// Precache the application shell and the offline document.
precacheAndRoute(self.__WB_MANIFEST)
cleanupOutdatedCaches()

// API and Sanctum traffic must always reach the server and must never enter a cache.
const isBackendRequest = ({ url }) =>
  url.pathname.startsWith('/api/') ||
  url.pathname === '/api' ||
  url.pathname.startsWith('/sanctum/') ||
  url.pathname === '/sanctum'

for (const method of ['GET', 'POST', 'PUT', 'PATCH', 'DELETE']) {
  registerRoute(isBackendRequest, new NetworkOnly(), method)
}

// Navigations are network-only. If the network is unavailable, show the precached
// offline document. API and Sanctum paths are explicitly excluded from navigation fallback.
registerRoute(
  ({ request, url }) =>
    request.mode === 'navigate' &&
    !url.pathname.startsWith('/api/') &&
    url.pathname !== '/api' &&
    !url.pathname.startsWith('/sanctum/') &&
    url.pathname !== '/sanctum',
  new NetworkOnly({
    plugins: [
      {
        handlerDidError: async () => (await matchPrecache('/offline.html')) ?? Response.error(),
      },
    ],
  }),
  'GET',
)
