// Service worker minimal, sans cache : il sert uniquement à rendre l'application installable
// (Chrome / Edge exigent un service worker). Toutes les requêtes passent par le réseau, comme sans lui.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
importScripts('sw-offline.js');   // seule différence avec la brique lib : page « Pas de connexion » (réponse intégrée, toujours sans cache)
self.addEventListener('fetch', (event) => { if (event.request.mode === 'navigate') event.respondWith(fetch(event.request).catch(offlinePage)); /* sinon : réseau direct, pas de cache */ });
