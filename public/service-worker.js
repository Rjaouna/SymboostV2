const CACHE_NAME = "symboost-cache-v5";
const urlsToCache = [
  "/manifest.json",
  "/icons/icon-192x192.png",
];

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(urlsToCache))
  );
  self.skipWaiting();
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => Promise.all(
      cacheNames
        .filter((cacheName) => cacheName.startsWith("symboost-cache-") && cacheName !== CACHE_NAME)
        .map((cacheName) => caches.delete(cacheName))
    ))
  );
  self.clients.claim();
});

self.addEventListener("fetch", (event) => {
  if (event.request.method !== "GET" || event.request.mode === "navigate") {
    return;
  }

  const requestUrl = new URL(event.request.url);
  // Only serve the explicitly listed public files from cache. API and health
  // requests must go directly to the network, including authenticated GETs.
  if (requestUrl.origin !== self.location.origin || requestUrl.search ||
      !urlsToCache.includes(requestUrl.pathname)) {
    return;
  }

  event.respondWith(
    caches.match(event.request).then((response) => {
      if (response) {
        return response;
      }

      return fetch(event.request);
    })
  );
});
