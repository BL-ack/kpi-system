const CACHE_NAME = 'task-tracker-v1';
const urlsToCache = [
  '/',
  '/index.html',
  '/css/index.css',
  '/js/theme.js',
  '/js/export.js',
  '/js/utils.js',
  // Add more static files (fonts, images, etc.)
  'https://fonts.googleapis.com/css2?family=Syne:wght@400;500;600;700;800&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;1,9..40,300&display=swap'
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => cache.addAll(urlsToCache))
  );
});

self.addEventListener('fetch', event => {
  // For API calls (PHP backend) → Network first, then cache (fresh data preferred)
  if (event.request.url.includes('/api/')) {
    event.respondWith(
      fetch(event.request)
        .then(response => {
          if (!response || response.status !== 200) return response;
          const responseClone = response.clone();
          caches.open(CACHE_NAME).then(cache => {
            cache.put(event.request, responseClone);
          });
          return response;
        })
        .catch(() => caches.match(event.request))  // fallback to cache if offline
    );
  } 
  // For static assets → Cache first (fast loading)
  else {
    event.respondWith(
      caches.match(event.request)
        .then(response => response || fetch(event.request))
    );
  }
});