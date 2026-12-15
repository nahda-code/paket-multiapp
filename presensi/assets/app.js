/* ============================================================
 * PORTAL SEKOLAH - assets/app.js (bersama semua aplikasi)
 * Kumpulan helper UI yang dipakai berulang di banyak halaman:
 *   hidScanner(cb)   : penangkap alat scan barcode USB HID PANDA
 *                      (alat ketik cepat + Enter, seperti keyboard)
 *   beep(tipe)       : suara konfirmasi WebAudio ('ok'|'salah'|
 *                      'pulang') tanpa file audio
 *   kompresFoto(...) : kompresi foto di browser hingga <= 250 KB
 *   pesanToast(...)  : notifikasi mengambang singkat
 * ============================================================ */
(function () {
  'use strict';

  /* ---------- 1. SCANNER HID (PANDA 1D RJ333 & semua barcode scanner USB) ----------
     Alat scan mode keyboard "mengetik" karakter sangat cepat lalu menekan tombol
     akhiran. Konfigurasi akhiran alat bermacam-macam, semua ditangani:
       1. Akhiran ENTER (default PANDA) atau TAB  -> langsung kirim kode
          (termasuk LF/kode 10 dari setting CR+LF)
       2. TANPA AKHIRAN sama sekali               -> kirim otomatis setelah 350 ms
          diam, selama polanya pasti dari alat (>= 4 karakter, interval antar
          tombol <= 90 ms) dan kursor tidak sedang di kolom input
       3. Alat dengan jeda antar karakter lambat  -> tetap dikenali (toleransi
          reset naik dari 120 ms menjadi 250 ms)
     Ketikan manusia (jeda > 250 ms antar tombol) selalu direset sehingga tidak
     ikut terbaca sebagai scan. Dipasang SEKALI per halaman. */
  var bufferHid = '';
  var waktuTerakhir = 0;
  var waktuRiwayat = [];
  var pewaktuFlush = null;
  var terpasang = false;

  function kosongkanHid() {
    bufferHid = '';
    waktuRiwayat = [];
    if (pewaktuFlush) { clearTimeout(pewaktuFlush); pewaktuFlush = null; }
  }

  /* Pola scanner: 4 tombol terakhir konsisten sangat cepat (<= 90 ms antar
     tombol). Ketikan manusia hampir mustahil menahan ritme ini untuk 4+ tombol. */
  function polaScanner() {
    if (waktuRiwayat.length < 4) { return false; }
    var akhir = waktuRiwayat.slice(-4);
    for (var i = 1; i < akhir.length; i++) {
      if (akhir[i] - akhir[i - 1] > 90) { return false; }
    }
    return true;
  }

  function hidScanner(callback) {
    if (terpasang) { return; }
    terpasang = true;
    document.addEventListener('keydown', function (e) {
      /* ---------- Terminator: Enter / LF(kode 10) / Tab ---------- */
      if (e.key === 'Enter' || e.key === 'Tab' || e.keyCode === 10 || e.keyCode === 13) {
        var kode = bufferHid;
        kosongkanHid();
        if (kode.length >= 4) { callback(kode.trim()); }
        return;
      }
      if (e.key === 'Shift' || e.key === 'Control' || e.key === 'Alt' || e.key === 'Meta') { return; }
      var sekarang = Date.now();
      /* Ketikan manusia lambat (> 250 ms antar tombol) -> reset buffer */
      if (sekarang - waktuTerakhir > 250 && bufferHid.length > 0) {
        kosongkanHid();
      }
      waktuTerakhir = sekarang;
      if (e.key.length !== 1) { return; }
      bufferHid += e.key;
      waktuRiwayat.push(sekarang);
      /* ---------- Alat TANPA akhiran: kirim otomatis setelah diam 350 ms ---------- */
      if (bufferHid.length >= 4) {
        if (pewaktuFlush) { clearTimeout(pewaktuFlush); }
        pewaktuFlush = setTimeout(function () {
          var kode       = bufferHid;
          var pola       = polaScanner();
          var aktif      = document.activeElement;
          var diKolom    = !!aktif && (aktif.tagName === 'INPUT' || aktif.tagName === 'TEXTAREA');
          kosongkanHid();
          /* diKolom: bila karakter masuk ke kolom input, biarkan form tombol
             Proses yang memproses - mencegah ketikan cepat di kolom pencarian
             dianggap sebagai scan kartu */
          if (kode.length >= 4 && pola && !diKolom) { callback(kode.trim()); }
        }, 350);
      }
    });
  }

  /* ---------- 2. SUARA KONFIRMASI (WebAudio, tanpa file) ---------- */
  var konteksAudio = null;
  function nada(freq, mulai, durasi, tipe) {
    try {
      if (!konteksAudio) { konteksAudio = new (window.AudioContext || window.webkitAudioContext)(); }
      var osc = konteksAudio.createOscillator();
      var gain = konteksAudio.createGain();
      osc.type = tipe || 'sine';
      osc.frequency.value = freq;
      gain.gain.setValueAtTime(0.0001, konteksAudio.currentTime + mulai);
      gain.gain.exponentialRampToValueAtTime(0.28, konteksAudio.currentTime + mulai + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, konteksAudio.currentTime + mulai + durasi);
      osc.connect(gain); gain.connect(konteksAudio.destination);
      osc.start(konteksAudio.currentTime + mulai);
      osc.stop(konteksAudio.currentTime + mulai + durasi + 0.05);
    } catch (err) { /* audio tidak tersedia - abaikan */ }
  }
  function beep(tipe) {
    if (tipe === 'ok')      { nada(880, 0, 0.10); nada(1320, 0.10, 0.16); }
    else if (tipe === 'pulang') { nada(660, 0, 0.12); nada(990, 0.12, 0.12); nada(1320, 0.24, 0.18); }
    else if (tipe === 'salah')  { nada(220, 0, 0.30, 'square'); }
    else if (tipe === 'klik')   { nada(520, 0, 0.07); }
  }

  /* ---------- 3. KOMPRESI FOTO DI BROWSER (<= 250 KB) ----------
     kompresFoto(inputFile, function(dataURL){...}, maksKB)
     Hasil dataURL JPEG siap dikirim ke server (input hidden). */
  function kompresFoto(file, callback, maksKB) {
    maksKB = maksKB || 250;
    if (!file || !/^image\//.test(file.type)) { callback(null); return; }
    var pembaca = new FileReader();
    pembaca.onload = function (ev) {
      var img = new Image();
      img.onload = function () {
        var kualitas = 0.82;
        var sisiMaks = 1200;
        var lebar = img.width, tinggi = img.height;
        if (Math.max(lebar, tinggi) > sisiMaks) {
          var rasio = sisiMaks / Math.max(lebar, tinggi);
          lebar = Math.round(lebar * rasio);
          tinggi = Math.round(tinggi * rasio);
        }
        var canvas = document.createElement('canvas');
        canvas.width = lebar; canvas.height = tinggi;
        canvas.getContext('2d').drawImage(img, 0, 0, lebar, tinggi);
        var hasil = canvas.toDataURL('image/jpeg', kualitas);
        var ukuranKB = Math.round((hasil.length - 'data:image/jpeg;base64,'.length) * 0.75 / 1024);
        var percobaan = 0;
        while (ukuranKB > maksKB && percobaan < 8) {
          kualitas -= 0.10;
          sisiMaks = Math.max(500, Math.round(sisiMaks * 0.85));
          lebar = Math.round(img.width), tinggi = Math.round(img.height);
          if (Math.max(lebar, tinggi) > sisiMaks) {
            var r2 = sisiMaks / Math.max(lebar, tinggi);
            lebar = Math.round(img.width * r2); tinggi = Math.round(img.height * r2);
          }
          canvas.width = lebar; canvas.height = tinggi;
          canvas.getContext('2d').drawImage(img, 0, 0, lebar, tinggi);
          hasil = canvas.toDataURL('image/jpeg', Math.max(0.35, kualitas));
          ukuranKB = Math.round((hasil.length - 'data:image/jpeg;base64,'.length) * 0.75 / 1024);
          percobaan++;
        }
        callback(hasil);
      };
      img.onerror = function () { callback(null); };
      img.src = ev.target.result;
    };
    pembaca.onerror = function () { callback(null); };
    pembaca.readAsDataURL(file);
  }

  /* Simpan dataURL hasil kompresi menjadi File untuk input form */
  function dataURLKeBlob(dataURL) {
    var bagian = dataURL.split(',');
    var bin = atob(bagian[1]);
    var arr = new Uint8Array(bin.length);
    for (var i = 0; i < bin.length; i++) { arr[i] = bin.charCodeAt(i); }
    return new Blob([arr], { type: 'image/jpeg' });
  }

  /* ---------- 4. TOAST singkat ---------- */
  function pesanToast(teks, tipe) {
    var lama = document.getElementById('toast-portal');
    if (lama) { lama.remove(); }
    var warna = (tipe === 'ok') ? 'bg-emerald-600' : (tipe === 'salah') ? 'bg-rose-600' : 'bg-slate-800';
    var el = document.createElement('div');
    el.id = 'toast-portal';
    el.className = 'fixed bottom-6 left-1/2 -translate-x-1/2 z-[999] ' + warna + ' text-white text-sm font-bold px-5 py-3 rounded-2xl shadow-2xl';
    el.style.animation = 'toastin .25s ease';
    el.textContent = teks;
    document.body.appendChild(el);
    setTimeout(function () { el.remove(); }, 3200);
  }
  var styleToast = document.createElement('style');
  styleToast.textContent = '@keyframes toastin{from{opacity:0;transform:translate(-50%,14px)}to{opacity:1;transform:translate(-50%,0)}}';
  document.head.appendChild(styleToast);

  /* ---------- Ekspor ---------- */
  window.hidScanner = hidScanner;
  window.beep = beep;
  window.kompresFoto = kompresFoto;
  window.dataURLKeBlob = dataURLKeBlob;
  window.pesanToast = pesanToast;
})();
