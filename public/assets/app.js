// Modèles de messages : remplit le textarea
(function () {
  var kind = document.getElementById('kind'), body = document.getElementById('body');
  if (kind && body) kind.addEventListener('change', function () {
    var o = kind.options[kind.selectedIndex];
    if (o.dataset.body) body.value = o.dataset.body;
  });
})();

// Scan caméra (navigateurs compatibles BarcodeDetector). Un lecteur USB, qui "tape" le code, fonctionne sans cela.
(function () {
  var btn = document.getElementById('cam'), vid = document.getElementById('vid'), input = document.getElementById('code');
  if (!btn) return;
  if (!('BarcodeDetector' in window)) { btn.style.display = 'none'; return; }
  btn.addEventListener('click', async function () {
    try {
      var stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
      vid.srcObject = stream; vid.hidden = false; await vid.play();
      var det = new BarcodeDetector({ formats: ['qr_code', 'code_128', 'ean_13'] });
      var timer = setInterval(async function () {
        var found = await det.detect(vid).catch(function () { return []; });
        if (found.length) {
          clearInterval(timer);
          stream.getTracks().forEach(function (t) { t.stop(); });
          input.value = found[0].rawValue;
          input.form.submit();
        }
      }, 300);
    } catch (e) { alert(e.message); }
  });
})();

// Garder le champ de scan actif (lecteur USB)
(function () {
  var input = document.getElementById('code');
  if (input) document.addEventListener('click', function (e) {
    if (!/INPUT|SELECT|TEXTAREA|BUTTON|A/.test(e.target.tagName)) input.focus();
  });
})();
