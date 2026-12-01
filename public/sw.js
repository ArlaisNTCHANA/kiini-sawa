/*
 * KIINI SAWA — service worker de l'application installable.
 * - Pages : toujours depuis le réseau (données personnelles, jamais mises en cache) ; hors connexion : le mode rapide (/rapide, qui
 *   lit la copie gardée sur le téléphone) pour les écrans du quotidien, sinon la page « hors ligne ».
 * - Fichiers compilés (/assets/…, noms versionnés) et icônes : mis en cache pour un chargement rapide.
 */
const VERSION = 'ks-v6'; // v6 : la Bible hors ligne (01/12/2026)
const OFFLINE_URL = '/hors-ligne';
// « Aujourd'hui en un geste » : la coquille (sans donnée personnelle) est gardée pour fonctionner sans réseau
const QUICK_URL = '/rapide';
const QUICK_FALLBACK = ['/dashboard', '/mes-plans/rituels', '/journal', '/bilan/du-jour', QUICK_URL];
// Lecture hors ligne : la coquille (sans donnée personnelle) lit la copie gardée sur l'appareil, si la personne l'a acceptée
const READING_URL = '/hors-ligne/lecture';
const READING_FALLBACK = /^\/(methode|mes-plans|plan-|plan_|mes-tests|agenda|planner|hors-ligne\/lecture)/;
// La Bible hors ligne : la page de lecture (sans donnée personnelle) et les traductions que la personne a choisi de garder
// (Cache Storage « ks-bible », rempli par la page /bible ; jamais effacé par une nouvelle version du service worker)
const BIBLE_CACHE = 'ks-bible';
const BIBLE_URL = '/bible/hors-ligne';
const PRECACHE = [OFFLINE_URL, QUICK_URL, READING_URL, BIBLE_URL, '/icons/icon-192.png', '/icons/apple-touch-icon.png'];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(VERSION).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION && k !== BIBLE_CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  // Navigation : réseau d'abord ; sans réseau, le mode rapide pour les écrans du quotidien, la lecture hors ligne pour le livre,
  // les plans, les tests et l'agenda, sinon la page hors ligne
  // La Bible : sans réseau, la page de lecture hors ligne (elle lit l'adresse demandée : /bible/jean/3?versets=16…)
  if (request.mode === 'navigate' && /^\/bible(\/|$)/.test(url.pathname)) {
    event.respondWith(fetch(request).then((response) => {
      if (url.pathname === BIBLE_URL && response.ok) {
        const copy = response.clone();
        caches.open(BIBLE_CACHE).then((cache) => cache.put(BIBLE_URL, copy));
      }
      return response;
    }).catch(() => caches.match(BIBLE_URL).then((r) => r || caches.match(OFFLINE_URL))));
    return;
  }
  if (url.pathname.startsWith(BIBLE_URL + '/') && !url.search) {
    // Traduction gardée : depuis l'appareil d'abord (adresse sans ?v= ; avec ?v=, c'est un téléchargement : le réseau)
    event.respondWith(caches.match(url.pathname, { cacheName: BIBLE_CACHE }).then((r) => r || fetch(request)));
    return;
  }

  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).then((response) => {
        // La coquille du mode rapide est rafraîchie à chaque visite (elle ne contient aucune donnée personnelle)
        if ((url.pathname === QUICK_URL || url.pathname === READING_URL) && response.ok) {
          const copy = response.clone();
          caches.open(VERSION).then((cache) => cache.put(url.pathname, copy));
        }
        return response;
      }).catch(() => caches.match(QUICK_FALLBACK.includes(url.pathname) ? QUICK_URL : (READING_FALLBACK.test(url.pathname) ? READING_URL : OFFLINE_URL))
        .then((r) => r || caches.match(OFFLINE_URL)))
    );
    return;
  }

  // Fichiers statiques versionnés : cache d'abord
  if (url.pathname.startsWith('/assets/') || url.pathname.startsWith('/icons/') || url.pathname.startsWith('/lib/')) {
    event.respondWith(
      caches.match(request).then((cached) => cached || fetch(request).then((response) => {
        if (response.ok) {
          const copy = response.clone();
          caches.open(VERSION).then((cache) => cache.put(request, copy));
        }
        return response;
      }))
    );
  }
});

// Notifications sur le téléphone
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: 'KIINI SAWA', body: event.data ? event.data.text() : '' }; }
  event.waitUntil(self.registration.showNotification(data.title || 'KIINI SAWA', {
    body: data.body || '',
    icon: '/icons/icon-192.png',
    badge: '/icons/favicon-32.png',
    tag: data.tag || undefined,
    data: { url: data.url || '/dashboard' },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = new URL((event.notification.data && event.notification.data.url) || '/dashboard', self.location.origin).href;
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
    for (const w of wins) { if (w.url === url && 'focus' in w) return w.focus(); }
    return self.clients.openWindow(url);
  }));
});
