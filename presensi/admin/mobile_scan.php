<?php
/* ============================================================
 * E-PRESENSI - admin/mobile_scan.php
 * SCAN VIA KAMERA HP / GAGDET (untuk guru piket):
 *   - Panel kamera html5-qrcode (start/stop; hasil decode
 *     diproses lalu tombol "Mulai Ulang" untuk kamera berikutnya)
 *   - Mode FOTO & PINDAI: ambil/gambar foto kartu lalu barcode
 *     di-decode dari file gambar (scanFile) -> BERFUNGSI TANPA
 *     HTTPS, karena tidak memakai getUserMedia (kamera live).
 *   - Panel input manual / alat scan USB (hidScanner + input)
 *   - Deteksi otomatis Secure Context: bila halaman dibuka
 *     lewat HTTP (bukan localhost/HTTPS), tombol kamera langsung
 *     disembunyikan + panduan solusi ditampilkan; mode foto,
 *     manual, dan alat scan tetap normal.
 *   - Proses: fetch api/kiosk_scan.php?mobile=1 (sumber tercatat
 *     'Mobile') -> kartu hasil (nama, sub, jam, badge status)
 *     + suara beep ok / pulang / salah + riwayat sesi
 *   - Pustaka html5-qrcode dimuat dari assets LOKAL (bisa jalan
 *     tanpa internet); cadangan CDN bila file lokal hilang.
 * ============================================================ */
require_once '_init.php';

/* Geofencing aktif? (validasi tetap di server pada api/kiosk_scan.php) */
$geoAktif = geo_aktif();

$aktif    = 'mobile';
$judul    = 'Scan Mobile (HP)';
$subjudul = $geoAktif
    ? 'Presensi lewat kamera HP, foto kartu, atau input manual / alat scan USB - wajib di radius titik absen GPS'
    : 'Presensi lewat kamera HP, foto kartu, atau input manual / alat scan USB - sumber tercatat "Mobile"';
require_once '_header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

  <!-- ---------- PANEL KAMERA ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex items-center justify-between gap-3 mb-3">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="smartphone" class="w-5 h-5 text-sky-600"></i> Scan Kamera HP
      </h2>
      <span id="badge-mode-kamera" class="badge border-slate-300 text-slate-600 bg-slate-50">Memeriksa...</span>
    </div>

    <?php if ($geoAktif): ?>
    <div id="chip-gps" class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2 mb-3 flex items-center gap-2 text-[11px] font-extrabold text-slate-600">
      <span id="chip-gps-dot" class="w-2 h-2 rounded-full bg-amber-500 animate-pulse shrink-0"></span>
      <span id="chip-gps-teks">GPS: mencari lokasi...</span>
    </div>
    <?php endif; ?>

    <div id="pembaca-kamera" class="rounded-2xl overflow-hidden bg-slate-900/90 border border-slate-200 min-h-[260px] flex items-center justify-center">
      <p id="kamera-pesan" class="text-xs font-bold text-slate-400 px-6 py-8 text-center">
        Kamera belum berjalan. Tekan tombol <b>Mulai Kamera</b> lalu arahkan ke barcode pada kartu.
      </p>
    </div>
    <!-- Elemen tersembunyi khusus decode berkas foto (scanFile) -->
    <div id="pembaca-foto" class="hidden"></div>

    <div class="flex flex-wrap items-center gap-2 mt-4">
      <button type="button" id="btn-mulai-kamera" onclick="mulaiKamera()"
              class="h-11 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="camera" class="w-4 h-4"></i> Mulai Kamera
      </button>
      <label for="input-foto"
             class="h-11 px-5 rounded-xl text-xs font-extrabold flex items-center gap-2 cursor-pointer select-none border border-emerald-300 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition">
        <i data-lucide="image-plus" class="w-4 h-4"></i> Foto &amp; Pindai
        <input id="input-foto" type="file" accept="image/*" class="hidden" onchange="pindaiFoto(this)">
      </label>
      <button type="button" id="btn-berhenti-kamera" onclick="berhentiKamera()" class="hidden h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-2">
        <i data-lucide="square" class="w-4 h-4"></i> Berhenti
      </button>
      <button type="button" id="btn-mulai-ulang" onclick="mulaiKamera()" class="hidden h-11 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="rotate-ccw" class="w-4 h-4"></i> Mulai Ulang
      </button>
    </div>

    <div id="kotak-info-kamera" class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 mt-4 flex items-start gap-2">
      <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
      <p id="info-kamera" class="text-[11px] font-semibold text-amber-800 leading-relaxed">
        Kamera hanya dapat dibuka pada <b>localhost</b> atau alamat <b>HTTPS</b> (kebijakan keamanan browser).
        Bila kamera gagal dibuka, gunakan <b>Foto &amp; Pindai</b> atau panel input manual / alat scan USB di samping.
      </p>
    </div>
  </div>

  <!-- ---------- PANEL INPUT MANUAL / USB ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="keyboard" class="w-5 h-5 text-violet-600"></i> Input Manual / Alat Scan USB
    </h2>

    <form onsubmit="event.preventDefault(); ambilDariInput();">
      <label class="lbl">Kode Kartu (barcode)</label>
      <div class="flex gap-2">
        <div class="relative flex-1">
          <i data-lucide="scan-line" class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-emerald-500"></i>
          <input id="input-kode" type="text" autocomplete="off" placeholder="tembak alat scan / ketik kode lalu Enter..."
                 class="inp !h-14 !text-base pl-12 placeholder-slate-400 font-bold tracking-wider">
        </div>
        <button type="submit" class="h-14 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
          <i data-lucide="play" class="w-4 h-4"></i> Proses
        </button>
      </div>
      <p class="text-[10px] text-slate-400 mt-2">Alat scan USB mode keyboard langsung terdeteksi di halaman ini (ketik cepat + Enter), tanpa perlu menekan tombol Proses.</p>
    </form>

    <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 mt-4 flex items-start gap-2">
      <i data-lucide="badge-check" class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5"></i>
      <p class="text-[11px] font-semibold text-emerald-800 leading-relaxed">
        Setiap scan lewat halaman ini tercatat dengan sumber <b>Mobile</b> pada log presensi, sehingga mudah dibedakan dari scan kiosk gerbang.
      </p>
    </div>
  </div>
</div>

<!-- ---------- KARTU HASIL SCAN ---------- -->
<div id="kotak-hasil" class="hidden glass rounded-2xl p-5 sm:p-6 mt-5">
  <div id="hasil-loader" class="hidden flex flex-col items-center gap-3 py-6">
    <div class="spinner"></div>
    <p class="text-sm font-bold text-slate-500">Memproses kartu...</p>
  </div>
  <div id="hasil-isi" class="hidden flex flex-col sm:flex-row items-center gap-5">
    <div id="hasil-foto" class="w-24 h-24 rounded-full overflow-hidden ring-4 ring-white shadow-lg flex items-center justify-center text-2xl font-extrabold text-white shrink-0" style="background: linear-gradient(180deg, #34d399, #059669);">-</div>
    <div class="flex-1 min-w-0 text-center sm:text-left">
      <h3 id="hasil-nama" class="text-xl font-extrabold text-slate-800 leading-tight">-</h3>
      <p id="hasil-sub" class="text-xs font-bold text-slate-500 mt-0.5">-</p>
      <div class="flex flex-wrap items-center gap-2 mt-2 justify-center sm:justify-start">
        <span id="hasil-jam" class="text-2xl font-extrabold text-slate-700 jam-angka">-</span>
        <span id="hasil-badge">-</span>
      </div>
      <p id="hasil-pesan" class="text-xs font-semibold text-slate-500 mt-1.5">-</p>
    </div>
  </div>
</div>

<!-- ---------- RIWAYAT SESI ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-500 flex items-center gap-2 mb-3">
    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> Riwayat Sesi Scan Ini
    <span class="badge border-slate-300 text-slate-600 bg-slate-50" id="riwayat-jumlah">0 scan</span>
  </p>
  <ul id="riwayat-sesi" class="space-y-2">
    <li class="text-xs text-slate-400 font-semibold py-3 text-center" id="riwayat-kosong">Belum ada scan pada sesi ini.</li>
  </ul>
</div>

<style>
  .spinner {
    width: 42px; height: 42px; border-radius: 9999px;
    border: 4px solid rgba(16,185,129,.25); border-top-color: #10b981;
    animation: putar .8s linear infinite;
  }
  @keyframes putar { to { transform: rotate(360deg); } }
  .jam-angka { font-variant-numeric: tabular-nums; }
  /* Video html5-qrcode mengikuti lebar panel */
  #pembaca-kamera video { width: 100% !important; border-radius: 14px; }
  #pembaca-kamera img[alt="Info icon"] { display: none; }
  /* Pratinjau foto kartu pada mode Foto & Pindai */
  #pembaca-kamera img.pratinjau-foto { max-height: 260px; width: auto; max-width: 100%; object-fit: contain; }
</style>

<!-- Pustaka dimuat dari assets lokal (bisa offline); cadangan CDN bila file lokal tidak ada -->
<script src="../assets/html5-qrcode.min.js"></script>
<script>
  if (typeof Html5Qrcode === 'undefined') {
    document.write('<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"><\/script>');
  }
</script>
<script>
/* ============================================================
 * DETEKSI MODE KAMERA (Secure Context)
 * Kamera langsung hanya tersedia bila halaman dibuka lewat
 * HTTPS atau localhost. Bila tidak, mode Foto & Pindai,
 * input manual, dan alat scan USB tetap berfungsi normal.
 * ============================================================ */
var scanner        = null;
var scannerFoto    = null;
var kameraJalan    = false;
var kameraTerkunci = false; /* true bila HTTP tanpa SSL */
var sedangProses   = false;

function setPesanKamera(teks) {
  var el = document.getElementById('kamera-pesan');
  if (el) { el.innerHTML = teks; }
}

function pesanKameraAwal() {
  return 'Kamera belum berjalan. Tekan tombol <b>Mulai Kamera</b> lalu arahkan ke barcode pada kartu.';
}

function periksaModeKamera() {
  var aman = (window.isSecureContext === true)
          && !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
  var badge = document.getElementById('badge-mode-kamera');

  if (aman) {
    badge.textContent = 'Kamera Langsung: Siap';
    badge.className   = 'badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10';
    setPesanKamera(pesanKameraAwal());
  } else {
    kameraTerkunci = true;
    badge.textContent = 'Kamera Langsung: Terkunci (HTTP)';
    badge.className   = 'badge border-rose-400/40 text-rose-600 bg-rose-400/10';
    setPesanKamera('<b>Kamera langsung tidak tersedia</b> karena halaman dibuka lewat HTTP (bukan HTTPS / localhost).<br>Gunakan tombol <b>Foto &amp; Pindai</b> atau panel <b>Input Manual / Alat Scan USB</b> - keduanya tetap berfungsi normal.');
    tampilkanInfoHttp();
  }
  aturTombolKamera();
}

/* Panduan saat halaman berjalan di HTTP tanpa SSL */
function tampilkanInfoHttp() {
  var kotak = document.getElementById('kotak-info-kamera');
  kotak.className = 'rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2.5 mt-4 flex items-start gap-2';
  document.getElementById('info-kamera').innerHTML =
    '<b>Kamera langsung diblokir browser</b> karena alamat ini belum HTTPS (kebijakan Secure Context browser). Pilihan solusi:' +
    '<ul class="mt-1.5 space-y-1 list-disc list-inside">' +
    '<li><b>Tanpa SSL, langsung pakai:</b> tombol <b>Foto &amp; Pindai</b> (foto kartu lalu dipindai otomatis) atau <b>Input Manual / Alat Scan USB</b>.</li>' +
    '<li><b>Aktifkan SSL di aaPanel:</b> menu Website &rarr; situs presensi &rarr; SSL &rarr; tempel sertifikat (sertifikat self-signed pun bisa) &rarr; aktifkan Force HTTPS.</li>' +
    '<li><b>Android Chrome tanpa SSL:</b> buka <b>chrome://flags</b> &rarr; cari <i>Insecure origins treated as secure</i> &rarr; isi alamat server (mis. http://192.168.1.10) &rarr; Relaunch.</li>' +
    '<li><b>iPhone:</b> kamera langsung hanya lewat HTTPS; di HTTP gunakan mode Foto &amp; Pindai.</li>' +
    '</ul>';
}

function aturTombolKamera() {
  document.getElementById('btn-mulai-kamera').classList.toggle('hidden', kameraJalan || kameraTerkunci);
  document.getElementById('btn-berhenti-kamera').classList.toggle('hidden', !kameraJalan);
  document.getElementById('btn-mulai-ulang').classList.toggle('hidden', kameraJalan || kameraTerkunci);
}

/* ============================================================
 * KAMERA LANGSUNG html5-qrcode (butuh HTTPS / localhost)
 * ============================================================ */
function mulaiKamera() {
  if (kameraJalan) { return; }
  if (kameraTerkunci) {
    pesanToast('Kamera langsung butuh HTTPS / localhost. Gunakan Foto & Pindai atau input manual.', 'salah');
    return;
  }
  if (typeof Html5Qrcode === 'undefined') {
    pesanToast('Pustaka html5-qrcode belum termuat.', 'salah');
    return;
  }
  setPesanKamera('Membuka kamera...');
  scanner = new Html5Qrcode('pembaca-kamera');
  scanner.start(
    { facingMode: 'environment' },
    { fps: 10, qrbox: { width: 260, height: 160 } },
    function (teksTerbaca) {
      /* Kode terbaca: hentikan kamera dulu agar tidak scan ganda,
         lalu proses kode; tombol Mulai Ulang muncul setelahnya */
      berhentiKamera(function () { prosesKode(teksTerbaca); });
    },
    function () { /* frame tanpa kode terbaca - abaikan */ }
  ).then(function () {
    kameraJalan = true;
    aturTombolKamera();
  }).catch(function (err) {
    scanner = null;
    setPesanKamera('Kamera gagal dibuka. Pastikan izin kamera diberikan, halaman diakses lewat <b>localhost / HTTPS</b>, dan tidak dipakai aplikasi lain.');
    pesanToast('Kamera tidak dapat dibuka.', 'salah');
  });
}

function berhentiKamera(selesai) {
  if (scanner && kameraJalan) {
    scanner.stop().then(function () {
      scanner.clear();
      scanner = null;
      kameraJalan = false;
      aturTombolKamera();
      setPesanKamera('Kamera berhenti. Tekan <b>Mulai Ulang</b> untuk memindai kartu berikutnya.');
      if (selesai) { selesai(); }
    }).catch(function () {
      kameraJalan = false;
      aturTombolKamera();
      if (selesai) { selesai(); }
    });
  } else {
    kameraJalan = false;
    aturTombolKamera();
    if (selesai) { selesai(); }
  }
}

/* ============================================================
 * MODE FOTO & PINDAI (jalan di HTTP polos, tanpa SSL)
 * Foto kartu diambil lewat aplikasi kamera HP (input file)
 * atau dipilih dari galeri, lalu barcode di-decode dari
 * gambar memakai scanFile - tidak memakai getUserMedia.
 * ============================================================ */
function kembalikanAreaKamera() {
  var area = document.getElementById('pembaca-kamera');
  area.innerHTML = '<p id="kamera-pesan" class="text-xs font-bold text-slate-400 px-6 py-8 text-center"></p>';
}

function pindaiFoto(input) {
  var file = input.files && input.files[0];
  input.value = ''; /* agar foto yang sama tetap bisa dipilih ulang */
  if (!file) { return; }
  if (typeof Html5Qrcode === 'undefined') {
    pesanToast('Pustaka pemindai belum termuat.', 'salah');
    return;
  }
  if (kameraJalan) { berhentiKamera(); }

  /* Tampilkan pratinjau foto pada panel kamera */
  var area = document.getElementById('pembaca-kamera');
  var url  = URL.createObjectURL(file);
  area.innerHTML = '<img src="' + url + '" alt="pratinjau kartu" class="pratinjau-foto">';
  setTimeout(function () { URL.revokeObjectURL(url); }, 15000);

  /* Decode barcode dari berkas foto (instance terpisah) */
  if (!scannerFoto) { scannerFoto = new Html5Qrcode('pembaca-foto'); }
  scannerFoto.scanFile(file, false)
    .then(function (teksTerbaca) {
      kembalikanAreaKamera();
      setPesanKamera('Foto berhasil dipindai - hasil ditampilkan pada kartu di bawah. Ambil foto berikutnya bila perlu.');
      prosesKode(teksTerbaca);
    })
    .catch(function () {
      kembalikanAreaKamera();
      setPesanKamera('Barcode <b>tidak terbaca</b> dari foto. Ambil foto ulang: lebih dekat, cukup terang, barcode penuh dan tidak buram (jangan miring).');
      pesanToast('Barcode tidak terbaca dari foto. Coba foto ulang lebih dekat & terang.', 'salah');
    });
}

/* ============================================================
 * GEOFENCING: posisi GPS perangkat (watchPosition) + token kios
 * Koordinat dikirim mentah ke server; keputusan dihitung server.
 * ============================================================ */
var GEO_KIOSK = { aktif: <?php echo $geoAktif ? 'true' : 'false'; ?> };
var GEO = { posisi: null, status: 'mencari' };

function perbaruiChipGps() {
  var dot = document.getElementById('chip-gps-dot');
  var teks = document.getElementById('chip-gps-teks');
  if (!dot || !teks) { return; }
  if (GEO.status === 'siap') {
    dot.className = 'w-2 h-2 rounded-full bg-emerald-500 shrink-0';
    teks.textContent = 'GPS siap (\u00b1' + GEO.posisi.acc + ' m) - lokasi akan diverifikasi saat scan';
  } else if (GEO.status === 'gagal') {
    dot.className = 'w-2 h-2 rounded-full bg-rose-500 shrink-0';
    teks.textContent = 'GPS tidak tersedia / izin ditolak - scan mungkin ditolak (aturan titik absen)';
  } else {
    dot.className = 'w-2 h-2 rounded-full bg-amber-500 animate-pulse shrink-0';
    teks.textContent = 'GPS: mencari lokasi...';
  }
}

if (GEO_KIOSK.aktif) {
  if (navigator.geolocation) {
    navigator.geolocation.watchPosition(function (p) {
      GEO.posisi = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy || 0) };
      GEO.status = 'siap';
      perbaruiChipGps();
    }, function () {
      GEO.posisi = null;
      GEO.status = 'gagal';
      perbaruiChipGps();
    }, { enableHighAccuracy: true, maximumAge: 15000, timeout: 25000 });
  } else {
    GEO.status = 'tidakdidukung';
    perbaruiChipGps();
  }
}

/* ============================================================
 * PEMROSESAN KODE KARTU (api/kiosk_scan.php?mobile=1)
 * ============================================================ */
function inisial(nama) {
  var bagian = String(nama || '?').trim().split(/\s+/);
  var a = bagian.length > 0 ? bagian[0].charAt(0) : '?';
  var b = bagian.length > 1 ? bagian[1].charAt(0) : '';
  return (a + b).toUpperCase();
}

function badgeHtml(d) {
  var tip = String(d.tip || '');
  if (tip === 'geo') {
    return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>Di Luar Area</span>';
  }
  if (tip === 'gps') {
    return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>GPS Dibutuhkan</span>';
  }
  if (tip === 'pulang') {
    return '<span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10"><span class="w-1.5 h-1.5 rounded-full bg-sky-400"></span>Selamat Jalan</span>';
  }
  if (tip === 'ok' && d.status_datang === 'Tepat Waktu') {
    return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>Tepat Waktu</span>';
  }
  if (tip === 'ok') {
    return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Terlambat ' + (d.telat_menit || 0) + ' menit</span>';
  }
  if (tip === 'libur') {
    return '<span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10"><span class="w-1.5 h-1.5 rounded-full bg-violet-400"></span>Hari Libur</span>';
  }
  if (tip === 'nonaktif') {
    return '<span class="badge border-slate-300 text-slate-600 bg-slate-50"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Presensi Nonaktif</span>';
  }
  if (tip === 'batas') {
    return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Lewat Batas Scan</span>';
  }
  if (tip === 'info') {
    return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Informasi</span>';
  }
  return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>Gagal</span>';
}

function renderHasil(d) {
  var fotoEl = document.getElementById('hasil-foto');
  var warna = 'linear-gradient(180deg, #34d399, #059669)';
  if (d.tip === 'pulang') { warna = 'linear-gradient(180deg, #38bdf8, #0284c7)'; }
  else if (d.tip !== 'ok') { warna = 'linear-gradient(180deg, #fb7185, #e11d48)'; }

  if (d.foto) {
    fotoEl.innerHTML = '<img src="../' + d.foto + '" alt="foto" class="w-full h-full object-cover">';
  } else {
    fotoEl.innerHTML = inisial(d.nama);
  }
  fotoEl.style.background = warna;

  document.getElementById('hasil-nama').textContent  = d.nama || (d.ok ? '-' : 'Tidak Dikenali');
  document.getElementById('hasil-sub').textContent   = d.sub || '-';
  document.getElementById('hasil-jam').textContent   = d.jam || '-';
  document.getElementById('hasil-badge').innerHTML   = badgeHtml(d);
  document.getElementById('hasil-pesan').textContent = d.pesan || '';

  document.getElementById('hasil-loader').classList.add('hidden');
  var isi = document.getElementById('hasil-isi');
  isi.classList.remove('hidden');
  isi.classList.add('flex');
  document.getElementById('kotak-hasil').classList.remove('hidden');

  if (d.tip === 'ok')          { beep('ok'); }
  else if (d.tip === 'pulang') { beep('pulang'); }
  else                         { beep('salah'); }

  tambahRiwayat(d);
}

var riwayatSesi = [];
function tambahRiwayat(d) {
  var mode = String(d.mode || '');
  if (d.tip === 'pulang') { mode = 'pulang'; }
  else if (d.tip === 'ok') { mode = 'datang'; }
  riwayatSesi.unshift({
    nama: d.nama || (d.ok ? '-' : 'Kartu tidak dikenali'),
    sub: d.sub || '-',
    jam: d.jam || '-',
    mode: mode,
    tip: d.tip || 'salah'
  });
  if (riwayatSesi.length > 30) { riwayatSesi.pop(); }
  gambarRiwayat();
}

function gambarRiwayat() {
  var ul = document.getElementById('riwayat-sesi');
  document.getElementById('riwayat-jumlah').textContent = riwayatSesi.length + ' scan';
  if (riwayatSesi.length === 0) { return; }
  var kosong = document.getElementById('riwayat-kosong');
  if (kosong) { kosong.remove(); }
  var html = '';
  for (var i = 0; i < riwayatSesi.length; i++) {
    var r = riwayatSesi[i];
    var kelasMode = (r.mode === 'pulang') ? 'border-sky-300 text-sky-600 bg-sky-50' : 'border-violet-300 text-violet-600 bg-violet-50';
    var kelasTip = 'border-slate-300 text-slate-500 bg-slate-50';
    if (r.tip === 'ok')     { kelasTip = 'border-emerald-300 text-emerald-600 bg-emerald-50'; }
    else if (r.tip === 'pulang') { kelasTip = 'border-sky-300 text-sky-600 bg-sky-50'; }
    else if (r.tip !== 'salah')  { kelasTip = 'border-amber-300 text-amber-600 bg-amber-50'; }
    html += '<li class="flex items-center gap-3 bg-white/70 rounded-xl px-3 py-2 border border-slate-100">'
         +  '<span class="w-8 h-8 rounded-full shrink-0 flex items-center justify-center text-[11px] font-extrabold text-white" style="background: linear-gradient(180deg, #34d399, #059669);">' + inisial(r.nama) + '</span>'
         +  '<span class="flex-1 min-w-0"><span class="block text-sm font-bold text-slate-700 truncate">' + String(r.nama || '') + '</span>'
         +  '<span class="block text-[10px] text-slate-400 font-semibold truncate">' + String(r.sub || '') + '</span></span>'
         +  '<span class="badge ' + kelasMode + ' !text-[10px]">' + (r.mode === 'pulang' ? 'Pulang' : 'Datang') + '</span>'
         +  '<span class="badge ' + kelasTip + ' !text-[10px]">' + String(r.jam || '-') + '</span>'
         +  '</li>';
  }
  ul.innerHTML = html;
}

function prosesKode(kode) {
  kode = String(kode || '').trim();
  if (kode === '' || sedangProses) { return; }
  sedangProses = true;

  var kotak  = document.getElementById('kotak-hasil');
  var loader = document.getElementById('hasil-loader');
  var isi    = document.getElementById('hasil-isi');
  kotak.classList.remove('hidden');
  isi.classList.add('hidden');
  isi.classList.remove('flex');
  loader.classList.remove('hidden');
  loader.classList.add('flex');

  var fd = new FormData();
  fd.append('kode', kode);

  /* Geofencing: sertakan koordinat GPS + token kios (bila ada) */
  if (GEO_KIOSK.aktif) {
    if (GEO.posisi) {
      fd.append('lat', GEO.posisi.lat);
      fd.append('lng', GEO.posisi.lng);
      fd.append('acc', GEO.posisi.acc);
    }
    try {
      var tk = localStorage.getItem('presensi-kios-token') || '';
      if (tk) { fd.append('kios', tk); }
    } catch (e) {}
  }

  /* API berada di folder presensi/api (satu tingkat di atas admin/) */
  fetch('../api/kiosk_scan.php?mobile=1', { method: 'POST', body: fd })
    .then(function (res) { return res.json(); })
    .then(function (d) {
      renderHasil(d);
      /* Kamera sudah berhenti setelah decode: selalu siapkan
         tombol Mulai Ulang untuk pindaian berikutnya */
      if (!kameraTerkunci) {
        document.getElementById('btn-mulai-ulang').classList.remove('hidden');
      }
    })
    .catch(function () {
      renderHasil({ ok: false, tip: 'salah', nama: 'Kesalahan Jaringan', sub: '-', jam: '-', pesan: 'Tidak dapat menghubungi server. Cek koneksi perangkat.' });
    })
    .then(function () { sedangProses = false; });
}

function ambilDariInput() {
  var input = document.getElementById('input-kode');
  var kode = String(input.value || '').trim();
  if (kode === '') { pesanToast('Masukkan kode kartu terlebih dahulu.', 'salah'); return; }
  input.value = '';
  prosesKode(kode);
}

/* Penangkap scanner USB (PANDA & kompatibel) - dipasang SEKALI */
hidScanner(function (kode) { prosesKode(kode); });

/* Deteksi mode kamera segera saat halaman terbuka */
periksaModeKamera();
</script>

<?php require_once '_footer.php'; ?>
