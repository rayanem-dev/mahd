// Page « Pas de connexion » (français / arabe / anglais) construite dans le service worker : aucun cache, aucune ressource externe.
function offlinePage() {
  var l = (self.navigator.language || 'fr').slice(0, 2), T = {
    fr: ['Pas de connexion', 'Mahd a besoin d\'internet pour afficher les données de votre crèche. Vérifiez votre connexion puis réessayez.', 'Réessayer', 'ltr'],
    en: ['No connection', 'Mahd needs the internet to show your daycare data. Check your connection and try again.', 'Try again', 'ltr'],
    ar: ['لا يوجد اتصال', 'يحتاج مهد إلى الإنترنت لعرض بيانات حضانتكم. تحقّقوا من الاتصال ثم أعيدوا المحاولة.', 'إعادة المحاولة', 'rtl']
  }, t = T[l] || T.fr;
  var html = '<!doctype html><html lang="' + (T[l] ? l : 'fr') + '" dir="' + t[3] + '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mahd</title>'
    + '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,"Segoe UI",Tahoma,sans-serif;background:#f6f7fc;color:#272a45;text-align:center;padding:24px}'
    + '.c{max-width:360px}h1{font-size:1.4rem;margin:.4em 0}p{color:#555a73;line-height:1.5}a{display:inline-block;margin-top:14px;padding:10px 22px;border-radius:99px;background:#565e99;color:#fff;text-decoration:none}'
    + '@media(prefers-color-scheme:dark){body{background:#161625;color:#ece9f6}p{color:#b8b6c4}a{background:#7a86d9;color:#161625}}</style></head>'
    + '<body><div class="c"><div style="font-size:2.6rem">📡</div><h1>' + t[0] + '</h1><p>' + t[1] + '</p><a href="/" onclick="location.reload();return false">' + t[2] + '</a></div></body></html>';
  return new Response(html, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
}
