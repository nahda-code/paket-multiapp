/* ============================================================
 * KAMERA KARTU (assets/kamera_kartu.js) - v3.2
 * Memindai barcode kartu memakai KAMERA HP:
 *   - kamera langsung   : hanya jalan di HTTPS / localhost
 *     (kebijakan "Secure Context" semua browser modern)
 *   - Foto & Pindai     : foto kartu diambil lewat aplikasi kamera
 *     HP lalu barcode di-decode dari gambar (scanFile) - JALAN di
 *     HTTP polos, jadi selalu bisa dipakai di jaringan sekolah.
 * Pemakaian di halaman:
 *   initKameraKartu({ area:'...', pesan:'...', tutup:'...',
 *                     onKode: function (kode) { ... } });
 *   kameraKartuMulai() / kameraKartuBerhenti() / kameraKartuFoto(this)
 * ============================================================ */
(function () {
  'use strict';
  var cfg = { area: 'pembaca-kamera-kartu', pesan: 'pesan-kamera-kartu', tutup: 'btn-kamera-tutup', onKode: null };
  var scanner = null, scannerFoto = null, jalan = false;

  function $(id) { return document.getElementById(id); }
  function pesan(html) { var el = $(cfg.pesan); if (el) { el.innerHTML = html; } }
  function aturTutup() {
    var b = $(cfg.tutup);
    if (b) { b.classList.toggle('hidden', !jalan); }
  }
  function konteksAman() {
    if (window.isSecureContext) { return true; }
    return location.hostname === 'localhost' || location.hostname === '127.0.0.1';
  }
  function pustakaAda() {
    if (typeof Html5Qrcode === 'undefined') {
      pesan('Pustaka pemindai belum termuat. Cek koneksi internet (CDN) atau berkas <b>assets/html5-qrcode.min.js</b>.');
      return false;
    }
    return true;
  }

  window.initKameraKartu = function (opsi) {
    for (var k in opsi) {
      if (Object.prototype.hasOwnProperty.call(opsi, k)) { cfg[k] = opsi[k]; }
    }
  };
  window.kameraKartuAman = konteksAman;

  window.kameraKartuMulai = function () {
    if (jalan) { return; }
    if (!pustakaAda()) { return; }
    if (!konteksAman()) {
      pesan('<b>Kamera langsung butuh HTTPS / localhost</b> (kebijakan keamanan browser). Di HP lewat HTTP polos gunakan tombol <b>Foto &amp; Pindai</b> - hasilnya sama. Solusi HTTPS: pasang SSL di hosting/aaPanel, atau buka lewat localhost.');
      return;
    }
    pesan('Membuka kamera... arahkan barcode kartu ke dalam kotak.');
    scanner = new Html5Qrcode(cfg.area);
    scanner.start(
      { facingMode: 'environment' },
      { fps: 10, qrbox: { width: 240, height: 150 } },
      function (teks) {
        window.kameraKartuBerhenti(function () {
          if (cfg.onKode) { cfg.onKode(String(teks).trim()); }
        });
      },
      function () { /* frame tanpa kode terbaca - abaikan */ }
    ).then(function () {
      jalan = true;
      aturTutup();
      pesan('Kamera berjalan. Arahkan barcode kartu ke dalam kotak.');
    }).catch(function () {
      scanner = null;
      pesan('Kamera gagal dibuka. Pastikan izin kamera diberikan, halaman dibuka lewat <b>localhost / HTTPS</b>, dan kamera tidak sedang dipakai aplikasi lain. Alternatif tanpa HTTPS: <b>Foto &amp; Pindai</b>.');
    });
  };

  window.kameraKartuBerhenti = function (selesai) {
    if (scanner && jalan) {
      scanner.stop().then(function () {
        scanner.clear();
        scanner = null;
        jalan = false;
        aturTutup();
        pesan('Kamera ditutup. Tekan "Scan pakai HP" untuk memindai lagi.');
        if (selesai) { selesai(); }
      }).catch(function () {
        scanner = null;
        jalan = false;
        aturTutup();
        if (selesai) { selesai(); }
      });
    } else {
      jalan = false;
      aturTutup();
      if (selesai) { selesai(); }
    }
  };

  window.kameraKartuFoto = function (input) {
    var file = input.files && input.files[0];
    input.value = ''; /* agar foto yang sama bisa dipilih ulang */
    if (!file) { return; }
    if (!pustakaAda()) { return; }
    if (jalan) { window.kameraKartuBerhenti(); }

    var area = $(cfg.area);
    if (area) {
      var url = URL.createObjectURL(file);
      area.innerHTML = '<img src="' + url + '" alt="pratinjau kartu" style="width:100%;max-height:220px;object-fit:contain;background:#0f172a;border-radius:8px;">';
      setTimeout(function () { try { URL.revokeObjectURL(url); } catch (e) {} }, 15000);
    }
    pesan('Memindai barcode dari foto...');
    if (!scannerFoto) { scannerFoto = new Html5Qrcode(cfg.area); }
    scannerFoto.scanFile(file, false)
      .then(function (teks) {
        if (area) { area.innerHTML = ''; }
        pesan('Foto terbaca.');
        if (cfg.onKode) { cfg.onKode(String(teks).trim()); }
      })
      .catch(function () {
        if (area) { area.innerHTML = ''; }
        pesan('Barcode <b>tidak terbaca</b> dari foto. Ulangi: foto lebih dekat, cahaya cukup, barcode penuh &amp; tidak buram, kartu tidak miring.');
      });
  };
})();
