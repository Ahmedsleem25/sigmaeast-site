/* sigmaeast.com app on the phone: pages come from the network first; with no connection the last copy
   of the page opens, or a short offline page. Nothing under /admin/ or /api/ is touched here. */
const V = 'sigma-site-v1';
const PRE = ['/offline.html', '/logo-lg.webp', '/icons/sigma-192.png'];
self.addEventListener('install', e => { e.waitUntil(caches.open(V).then(c => c.addAll(PRE)).then(() => self.skipWaiting())); });
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k.startsWith('sigma-site-') && k !== V).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
self.addEventListener('fetch', e => {
  const r = e.request, u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== location.origin || /^\/(admin|api)(\/|$)/.test(u.pathname)) return;
  if (r.mode === 'navigate') {
    const key = u.pathname; // one copy per page, without the query
    e.respondWith(fetch(r).then(res => { if (res.ok && res.type === 'basic') { const c = res.clone(); caches.open(V).then(x => x.put(key, c)); } return res; })
      .catch(() => caches.match(key).then(m => m || caches.match('/offline.html'))));
    return;
  }
  if (/\.(webp|png|svg|woff2)$/.test(u.pathname)) e.respondWith(caches.match(r).then(m => m || fetch(r).then(res => { if (res.ok && res.type === 'basic') { const c = res.clone(); caches.open(V).then(x => x.put(r, c)); } return res; })));
});
