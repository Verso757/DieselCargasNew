// sw.js - Service Worker para modo offline
// Incrementa SW_VERSION en cada despliegue para invalidar caché de forma controlada.
const SW_VERSION = '2026-04-20-cleanup-entrypoints';
const CACHE_NAME = `diesel-pwa-${SW_VERSION}`;
const OFFLINE_URL = 'offline.html';
const urlsToCache = [
  // App shell
  'index.php',
  // index.html es un redirect legacy; no es necesario en el app shell.
  'manifest.json',
  'logo.png',
  'images/icon-192.png',
  'images/icon-512.png',
  'sw.js',
  OFFLINE_URL
];

// Permite activar una nueva versión inmediatamente (desde el cliente)
self.addEventListener('message', (event) => {
  const data = event.data || {};
  if (data && data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

// Instalación del Service Worker
self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => {
        console.log('Cache abierto:', CACHE_NAME);
        // addAll falla si un recurso no se puede cachear (por ejemplo, index.php sin sesión);
        // aquí cacheamos de forma tolerante.
        return Promise.all(urlsToCache.map(async (u) => {
          try {
            await cache.add(u);
          } catch (e) {
            // No bloquear instalación por recursos dinámicos.
            console.warn('No se pudo cachear:', u, e);
          }
        }));
      })
  );
  self.skipWaiting();
});

// Activación del Service Worker
self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.map(cacheName => {
          if (cacheName !== CACHE_NAME) {
            console.log('Eliminando cache antiguo:', cacheName);
            return caches.delete(cacheName);
          }
        })
      );
    })
  );
  self.clients.claim();
});

// Interceptar peticiones
self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);

  // App shell: permitir abrir la PWA en modo avión.
  // Cache network-first con fallback a cache para index.php.
  const isNavigation = request.mode === 'navigate' || (request.headers.get('accept') || '').includes('text/html');
  const isIndex = url.pathname.endsWith('/index.php') || url.pathname === '/' || url.pathname.endsWith('/index.php/');
  if (isNavigation && isIndex) {
    event.respondWith((async () => {
      try {
        const networkResponse = await fetch(request);
        // Cachear la última versión exitosa del app shell
        const cache = await caches.open(CACHE_NAME);
        cache.put('index.php', networkResponse.clone());
        return networkResponse;
      } catch (_) {
        const cached = await caches.match('index.php', { ignoreSearch: true });
        if (cached) return cached;
        const offline = await caches.match(OFFLINE_URL);
        return offline;
      }
    })());
    return;
  }
  
  // NUNCA cachear APIs - siempre ir a la red para datos frescos
  if (url.pathname.includes('/api/') || url.pathname.includes('api.php')) {
    event.respondWith(fetch(request));
    return;
  }
  
  // NUNCA cachear páginas del dashboard - siempre ir a la red
  if (url.pathname.includes('/dashboard/')) {
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
    return;
  }
  
  // NUNCA cachear archivos PHP dinámicos (excepto index.php manejado arriba)
  if (url.pathname.endsWith('.php')) {
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
    return;
  }
  
  // Solo cachear peticiones GET
  if (request.method !== 'GET') {
    return;
  }

  event.respondWith((async () => {
    const accept = request.headers.get('accept') || '';
    const isNavigation = request.mode === 'navigate' || accept.includes('text/html');

    if (isNavigation) {
      try {
        const networkResponse = await fetch(request);
        return networkResponse;
      } catch (_) {
        const cached = await caches.match(request);
        if (cached) return cached;
        const offline = await caches.match(OFFLINE_URL);
        return offline;
      }
    }

    const cached = await caches.match(request);
    if (cached) return cached;

    try {
      const networkResponse = await fetch(request);
      if (!networkResponse || networkResponse.status !== 200 || networkResponse.type !== 'basic') {
        return networkResponse;
      }
      const responseToCache = networkResponse.clone();
      const cache = await caches.open(CACHE_NAME);
      cache.put(request, responseToCache);
      return networkResponse;
    } catch (_) {
      return cached;
    }
  })());
});

// Sincronización en segundo plano
self.addEventListener('sync', event => {
  if (event.tag === 'sync-cargas') {
    event.waitUntil(sincronizarCargas());
  }
});

async function sincronizarCargas() {
  const db = await openIndexedDB();
  const tx = db.transaction('cargas_pendientes', 'readonly');
  const store = tx.objectStore('cargas_pendientes');
  const cargas = await store.getAll();

  const endpoint = new URL('api/guardar_carga.php', self.registration.scope).toString();
  
  for (const carga of cargas) {
    try {
      const formData = new FormData();
      for (const [key, value] of (carga.data || [])) {
        if (value && typeof value === 'object' && value.__file && value.blob) {
          formData.append(key, value.blob, value.name || 'archivo');
        } else {
          formData.append(key, value);
        }
      }

      const response = await fetch(endpoint, {
        method: 'POST',
        body: formData
      });
      
      let ok = response.ok;
      try {
        const json = await response.clone().json();
        ok = ok && !!json.success;
      } catch (_) {
        // Si no es JSON, dejamos ok como estaba.
      }

      if (ok) {
        // Eliminar de IndexedDB si se sincronizó correctamente
        const txDelete = db.transaction('cargas_pendientes', 'readwrite');
        await txDelete.objectStore('cargas_pendientes').delete(carga.id);
      }
    } catch (error) {
      console.error('Error sincronizando carga:', error);
    }
  }
}

function openIndexedDB() {
  return new Promise((resolve, reject) => {
    const request = indexedDB.open('DieselDB', 1);
    request.onupgradeneeded = () => {
      const db = request.result;
      if (!db.objectStoreNames.contains('cargas_pendientes')) {
        db.createObjectStore('cargas_pendientes', { keyPath: 'id', autoIncrement: true });
      }
    };
    request.onerror = () => reject(request.error);
    request.onsuccess = () => resolve(request.result);
  });
}

// Notificaciones push (opcional)
self.addEventListener('push', event => {
  const data = event.data ? event.data.json() : {};
  const title = data.title || 'Control de Diesel';
  const options = {
    body: data.body || 'Nueva notificación',
    icon: '/icon-192.png',
    badge: '/icon-192.png',
    vibrate: [200, 100, 200]
  };
  
  event.waitUntil(
    self.registration.showNotification(title, options)
  );
});