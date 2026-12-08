/* QR Contact label for www.kynpharmacy.com.
   Fetches the signed, encrypted label from the registry and draws it into #qrcLabel.
   The QR holds https://www.kynpharmacy.com/qr/#QC2.… so a phone camera opens the reader;
   the part after # never reaches any server, and only a registered reader can open it. */
(function () {
  var box = document.getElementById("qrcLabel"); if (!box) return;
  var open = document.getElementById("qrcOpen");
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; }); }
  function svg(text) {
    var q = qrcode(0, "M"); q.addData(text); q.make();
    var n = q.getModuleCount(), W = 600, qs = 470, cell = qs / (n + 8), x0 = (W - qs) / 2 + cell * 4, y0 = 128 + cell * 4, d = "";
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c))
      d += "M" + (x0 + c * cell).toFixed(2) + " " + (y0 + r * cell).toFixed(2) + "h" + cell.toFixed(2) + "v" + cell.toFixed(2) + "h-" + cell.toFixed(2) + "z";
    var F = 'font-family="Atkinson Hyperlegible, Verdana, sans-serif"';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 760" role="img" aria-label="QR Contact code for KYN Pharmacy">' +
      '<rect x="3" y="3" width="594" height="754" rx="26" fill="#FFFFFF" stroke="#111111" stroke-width="6"/>' +
      '<path d="M3 29a26 26 0 0 1 26-26h542a26 26 0 0 1 26 26v83H3z" fill="#111111"/>' +
      '<rect x="36" y="34" width="44" height="44" rx="6" fill="#E8761C"/>' +
      '<text x="98" y="71" ' + F + ' font-size="40" font-weight="700" fill="#FFFFFF">QR Contact</text>' +
      '<text x="564" y="66" ' + F + ' font-size="17" font-weight="700" fill="#FFD08A" text-anchor="end">RSA · AES-256</text>' +
      '<path d="' + d + '" fill="#111111"/>' +
      '<text x="300" y="664" ' + F + ' font-size="30" font-weight="700" fill="#111111" text-anchor="middle">KYN Pharmacy</text>' +
      '<rect x="70" y="690" width="460" height="4" fill="#E8761C"/>' +
      '<text x="300" y="730" ' + F + ' font-size="19" fill="#3D3D3D" text-anchor="middle">Open with the QR Contact reader</text></svg>';
  }
  fetch("/api/qr.php?p=label", { cache: "no-store" }).then(function (r) { return r.json(); }).then(function (j) {
    if (!j.code) throw 0;
    var url = "https://www.kynpharmacy.com/qr/#" + j.code;
    box.innerHTML = '<a href="/qr/#' + esc(j.code) + '" aria-label="Open this QR Contact code in the reader">' + svg(url) + "</a>";
    if (open) { open.href = "/qr/#" + j.code; open.hidden = false; }
  }).catch(function () {
    box.innerHTML = '<p class="qrc-wait">The QR Contact code could not load. Please <a href="/contact/">ask us to call you</a> instead.</p>';
  });
})();
