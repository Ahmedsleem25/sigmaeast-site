/* Sigma admin app on the phone: every page and file comes from the network, nothing of the admin is
   saved on the phone. With no connection a short Arabic page says so. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => { e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k.startsWith('sigma-admin')).map(k => caches.delete(k)))).then(() => self.clients.claim())); });
const OFF = '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>لوحة سجما</title>'
  + '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0f2340;color:#fff;font:16px/1.8 Tahoma,sans-serif;text-align:center;padding:24px;box-sizing:border-box}'
  + 'b{display:block;font-size:20px;margin-bottom:6px}button{margin-top:18px;font:inherit;border:0;border-radius:10px;padding:10px 26px;background:#F58921;color:#0E1B2A;cursor:pointer}</style></head>'
  + '<body><div><b>لا يوجد اتصال بالإنترنت</b>تحتاج اللوحة إلى الإنترنت لعرض أحدث الأرقام.<br><button onclick="location.reload()">إعادة المحاولة</button></div></body></html>';
self.addEventListener('fetch', e => {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(() => new Response(OFF, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } })));
});
