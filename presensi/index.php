<?php
/* ============================================================
 * E-PRESENSI & KEDISIPLINAN - index.php
 * LAYAR KIOSK GERBANG (PUBLIK, tanpa login) - DUA MODE:
 *   1. MODE KIOSK  : komputer gerbang + alat scan USB (PANDA
 *      & kompatibel) -> hidScanner() menangkap kode kartu.
 *   2. MODE HP     : dibuka dari HP/tablet, kamera belakang
 *      menjadi pemindai barcode (html5-qrcode), scan berkelanjutan
 *      dengan jeda antar-kartu + pengaman kartu ganda. Cocok
 *      saat komputer gerbang tidak tersedia / piket berkeliling.
 *   Fitur: jam besar real-time, hasil <300ms (foto/nama/kelas/jam/
 *   badge Tepat Waktu-Terlambat-Selamat Jalan), bunyi berbeda per
 *   status + getar di HP, input manual cadangan, daftar 5 scan
 *   terakhir, tombol layar penuh, tautan panel admin.
 *   GEOFENCING: bila geo_aktif di menu "Titik Absen (GPS)", halaman
 *   ini membaca lokasi GPS perangkat (watchPosition) dan menyertakan
 *   koordinat + token kios pada setiap scan; server menolak scan di
 *   luar radius titik absen (keputusan dihitung di server).
 *   Pemasangan kios gerbang tanpa GPS: buka TAUTAN Pemasangan dari
 *   menu admin "Titik Absen (GPS)" sekali di perangkat ini
 *   (?kios=TOKEN tersimpan di localStorage, URL otomatis dibersihkan).
 *
 * CATATAN: kamera hanya dapat dibuka pada localhost / HTTPS
 * (kebijakan Secure Context browser). Mode USB selalu aktif.
 * ============================================================ */
require_once __DIR__ . '/../koneksi.php';

$identKiosk   = identitas_sekolah();
$nama_sekolah = $identKiosk['nama_sekolah'];
$logo_sekolah = $identKiosk['sekolah_logo'];
$hari_ini     = nama_hari(date('N')) . ', ' . date('d-m-Y');

/* Geofencing: status + daftar nama titik absen aktif (untuk UI) */
$geoAktif = geo_aktif();
$geoNama  = array();
if ($geoAktif) {
    foreach (geo_daftar_titik() as $gt) { $geoNama[] = $gt['nama']; }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<title>Kiosk Presensi - <?php echo e($nama_sekolah); ?></title>

<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="assets/app.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; color: #0f172a; }

  /* Latar pastel aksen emerald (aksen aplikasi E-Presensi) */
  .bg-kiosk {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1100px 700px at 50% -12%, rgba(16,185,129,.20), transparent 60%),
      radial-gradient(900px 600px at 90% 108%, rgba(56,189,248,.14), transparent 55%),
      radial-gradient(800px 520px at 4% 104%, rgba(139,124,248,.12), transparent 55%),
      linear-gradient(180deg, #f6fdf9 0%, #eff9f4 48%, #eef4fb 100%);
  }
  .blob { position: fixed; border-radius: 9999px; filter: blur(110px); opacity: .40; z-index: -1; pointer-events: none; animation: float 14s ease-in-out infinite alternate; }
  @keyframes float { from { transform: translateY(-20px); } to { transform: translateY(24px); } }

  .glass {
    background: rgba(255,255,255,.74);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 10px 34px -18px rgba(15,23,42,.22);
  }
  .glass-hover { transition: transform .25s ease, background .25s ease, box-shadow .25s ease; }
  .glass-hover:hover { transform: translateY(-2px); background: rgba(255,255,255,.95); }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; padding: 6px 14px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }

  .spinner {
    width: 46px; height: 46px; border-radius: 9999px;
    border: 4px solid rgba(16,185,129,.25); border-top-color: #10b981;
    animation: putar .8s linear infinite;
  }
  @keyframes putar { to { transform: rotate(360deg); } }

  .jam-angka { font-variant-numeric: tabular-nums; letter-spacing: .01em; }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(8px) scale(.98); } to { opacity: 1; transform: none; } }

  /* ---------- Switcher mode (USB / Kamera HP) ---------- */
  .mode-switch { display: inline-flex; gap: 4px; padding: 4px; border-radius: 16px; }
  .mode-switch button {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 9px 16px; border-radius: 12px; font-size: 12.5px; font-weight: 800;
    color: #64748b; transition: all .18s ease;
  }
  .mode-switch button.mode-aktif {
    color: #fff; background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 26px -8px rgba(16,185,129,.65);
  }
  @media (max-width: 420px) { .mode-switch button { padding: 8px 11px; font-size: 11px; } }

  /* ---------- Kamera HP ---------- */
  #pembaca-kamera video { width: 100% !important; border-radius: 16px; display: block; }
  #pembaca-kamera img[alt="Info icon"] { display: none; }
  .bingkai-kamera { position: relative; background: #0b1220; border-radius: 16px; overflow: hidden; }

  ::-webkit-scrollbar { width: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.45); border-radius: 8px; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-kiosk"></div>
<div class="blob w-[420px] h-[420px] bg-emerald-300 top-[-140px] left-[10%]"></div>
<div class="blob w-[360px] h-[360px] bg-sky-300 bottom-[-120px] right-[-90px]" style="animation-delay:-6s"></div>
<div class="blob w-[300px] h-[300px] bg-violet-300 top-[40%] right-[30%]" style="animation-delay:-3s; opacity:.30"></div>

<!-- Tombol layar penuh -->
<div class="fixed top-4 right-4 z-40 flex items-center gap-2">
  <button id="btn-fullscreen" type="button" title="Layar penuh"
          class="glass glass-hover w-11 h-11 rounded-xl flex items-center justify-center text-slate-600">
    <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
      <path stroke-linecap="round" stroke-linejoin="round" d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3"/>
    </svg>
  </button>
</div>
<a href="admin/" class="fixed bottom-3 right-4 z-40 text-[11px] font-bold text-slate-400 hover:text-emerald-600 transition">Panel Admin &rarr;</a>

<main class="min-h-screen flex flex-col items-center justify-center px-3 sm:px-4 py-8 gap-4 sm:gap-5">

  <!-- Kepala: logo sekolah + nama + jam besar -->
  <div class="text-center">
    <?php if ($logo_sekolah !== ''): ?>
    <img src="<?php echo e($logo_sekolah); ?>" alt="Logo sekolah" class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl object-contain mx-auto mb-2 bg-white border border-slate-200 shadow-sm p-1">
    <?php endif; ?>
    <p class="text-xs sm:text-sm font-extrabold tracking-[.3em] uppercase text-emerald-600/80"><?php echo e($nama_sekolah); ?></p>
    <div id="jam" class="jam-angka text-5xl sm:text-7xl md:text-8xl font-extrabold text-slate-800 mt-2 leading-none">--:--:--</div>
    <p id="tanggal" class="mt-2 text-xs sm:text-sm font-bold text-slate-500"><?php echo e($hari_ini); ?></p>
  </div>

  <!-- Switcher mode scan -->
  <div class="mode-switch glass fade-in" id="mode-switch">
    <button type="button" id="mode-usb" onclick="setMode('usb')" title="Alat scan USB di komputer gerbang">
      <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 4v8a6 6 0 006 6 6 6 0 006-6V4M6 4h4m4 0h4M12 18v4m-3 0h6"/></svg>
      Alat Scan USB
    </button>
    <button type="button" id="mode-kamera" onclick="setMode('kamera')" title="Kamera HP sebagai pemindai">
      <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8a2 2 0 012-2h1.6l1.2-1.8A2 2 0 0110 3.4h4a2 2 0 011.7 1L17 6h2a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V8zm9 9a4.5 4.5 0 100-9 4.5 4.5 0 000 9z"/></svg>
      Kamera HP
    </button>
  </div>

  <?php if ($geoAktif): ?>
  <!-- Status GPS (geofencing aktif) -->
  <div id="chip-gps" class="glass rounded-full px-4 py-2 flex items-center gap-2 text-[11px] font-extrabold text-slate-600">
    <span id="chip-gps-dot" class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
    <span id="chip-gps-teks">GPS: mencari lokasi...</span>
  </div>
  <p class="text-[10.5px] text-slate-400 font-semibold text-center -mt-1 max-w-md">
    Presensi divalidasi lewat GPS: hanya berlaku di radius titik absen sekolah<?php echo count($geoNama) > 0 ? ' (' . e(implode(', ', array_slice($geoNama, 0, 3))) . (count($geoNama) > 3 ? ', dll.' : '') . ')' : ''; ?>.
  </p>
  <?php endif; ?>

  <h1 class="text-xl sm:text-3xl font-extrabold text-slate-800 text-center">Silakan Scan Kartu Anda</h1>
  <p id="teks-bantuan" class="text-xs sm:text-sm text-slate-500 font-semibold text-center -mt-1 max-w-md">Sentuhkan kartu barcode pada alat pemindai di meja gerbang</p>

  <!-- ---------- PANEL MODE KAMERA HP ---------- -->
  <div id="panel-kamera" class="hidden glass rounded-3xl w-full max-w-xl p-4 sm:p-5">
    <div class="bingkai-kamera min-h-[220px] sm:min-h-[260px] flex items-center justify-center">
      <div id="pembaca-kamera" class="w-full"></div>
      <p id="kamera-pesan" class="absolute inset-0 flex items-center justify-center text-center text-xs font-bold text-slate-400 px-8">
        Kamera belum berjalan. Tekan tombol <b class="text-emerald-400">&nbsp;Mulai Kamera&nbsp;</b> lalu arahkan ke barcode pada kartu.
      </p>
    </div>
    <div class="flex flex-wrap items-center justify-center gap-2 mt-4">
      <button type="button" id="btn-mulai-kamera" onclick="mulaiKamera()"
              class="h-11 px-5 rounded-xl text-xs font-extrabold text-white flex items-center gap-2"
              style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%); box-shadow: 0 10px 26px -8px rgba(16,185,129,.6);">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8a2 2 0 012-2h1.6l1.2-1.8A2 2 0 0110 3.4h4a2 2 0 011.7 1L17 6h2a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V8zm9 9a4.5 4.5 0 100-9 4.5 4.5 0 000 9z"/></svg>
        Mulai Kamera
      </button>
      <button type="button" id="btn-berhenti-kamera" onclick="berhentiKamera()" class="hidden h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-2">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>
        Berhenti
      </button>
      <button type="button" id="btn-mulai-ulang" onclick="mulaiKamera()" class="hidden h-11 px-5 rounded-xl text-xs font-extrabold text-white flex items-center gap-2"
              style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%);">
        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 109-9 9.75 9.75 0 00-6.74 2.74L3 8m0-5v5h5"/></svg>
        Mulai Ulang
      </button>
    </div>
    <p class="text-[10.5px] text-slate-400 font-semibold text-center mt-3">
      Scan berkelanjutan: kartu berikutnya bisa langsung dipindai setelah jeda &plusmn;2,5 detik.<br>
      Kamera hanya aktif di <b>localhost / HTTPS</b> (aturan keamanan browser).
    </p>
  </div>

  <!-- ---------- PANEL MODE USB + INPUT MANUAL ---------- -->
  <div id="panel-usb" class="hidden glass rounded-3xl w-full max-w-xl p-4 sm:p-5">
    <form onsubmit="event.preventDefault(); ambilDariInput();" class="flex flex-col sm:flex-row gap-2">
      <input id="input-kode" type="text" autocomplete="off" placeholder="tembak alat scan / ketik kode, NISN, atau nama siswa lalu Enter..."
             class="flex-1 h-12 px-4 rounded-xl bg-white/90 border border-slate-200 text-sm font-bold tracking-wider placeholder-slate-400 focus:border-emerald-400/70 transition">
      <button type="submit" class="h-12 px-5 rounded-xl text-xs font-extrabold text-white flex items-center justify-center gap-2"
              style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%);">
        Proses
      </button>
    </form>
    <!-- Daftar saran siswa (siswa tidak membawa kartu -> ketik namanya) -->
    <div id="daftar-kandidat" class="hidden mt-2 rounded-xl overflow-hidden border border-slate-200 bg-white shadow-sm"></div>
    <p class="text-[10.5px] text-slate-400 font-semibold text-center mt-3">
      Alat scan USB mode keyboard langsung terdeteksi (ketik cepat + Enter), tanpa perlu menekan tombol Proses.<br>
      Siswa lupa membawa kartu? ketik <b>NISN</b> atau <b>nama siswa</b> lalu pilih dari daftar saran.
    </p>
  </div>

  <!-- AREA HASIL SCAN -->
  <div id="kotak-hasil" class="hidden glass rounded-3xl w-full max-w-xl p-6 sm:p-8 text-center">
    <!-- Loader saat fetch -->
    <div id="hasil-loader" class="hidden flex flex-col items-center gap-3 py-4">
      <div class="spinner"></div>
      <p class="text-sm font-bold text-slate-500">Memproses kartu...</p>
    </div>
    <!-- Isi hasil -->
    <div id="hasil-isi" class="hidden flex flex-col items-center gap-2">
      <div id="hasil-foto" class="w-28 h-28 rounded-full overflow-hidden ring-4 ring-white shadow-lg flex items-center justify-center text-3xl font-extrabold text-white" style="background: linear-gradient(180deg, #34d399, #059669);">-</div>
      <h2 id="hasil-nama" class="text-2xl sm:text-3xl font-extrabold text-slate-800 mt-2">-</h2>
      <p id="hasil-sub" class="text-sm font-bold text-slate-500">-</p>
      <p id="hasil-jam" class="text-4xl font-extrabold text-slate-700 jam-angka mt-1">-</p>
      <div id="hasil-badge" class="mt-2">-</div>
      <p id="hasil-pesan" class="text-xs font-semibold text-slate-500 mt-1">-</p>
    </div>
  </div>

  <!-- Daftar 5 scan terakhir hari ini -->
  <div class="glass rounded-2xl w-full max-w-xl p-4 sm:p-5">
    <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-500 flex items-center gap-2 mb-3">
      <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> 5 Scan Terakhir Hari Ini
    </p>
    <ul id="daftar-terakhir" class="space-y-2">
      <li class="text-xs text-slate-400 font-semibold py-3 text-center">Belum ada aktivitas scan hari ini.</li>
    </ul>
  </div>

</main>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
/* ---------- Konfigurasi geofencing (dari server) ---------- */
var GEO_KIOSK = { aktif: <?php echo $geoAktif ? 'true' : 'false'; ?> };

/* ---------- Pemasangan kios resmi: ?kios=TOKEN ----------
 * Dibuka SEKALI oleh admin di perangkat gerbang; token disimpan
 * di localStorage lalu URL dibersihkan agar tidak terlihat orang. */
(function () {
  try {
    var m = location.search.match(/[?&]kios=([A-Za-z0-9_\-]+)/);
    if (m && m[1]) {
      localStorage.setItem('presensi-kios-token', m[1]);
      history.replaceState(null, '', location.pathname);
    }
  } catch (e) {}
})();

/* ---------- GPS: posisi terus diperbarui (watchPosition) ---------- */
var GEO = { posisi: null, status: 'mencari' };

function perbaruiChipGps() {
  var dot = document.getElementById('chip-gps-dot');
  var teks = document.getElementById('chip-gps-teks');
  if (!dot || !teks) { return; }
  if (GEO.status === 'siap') {
    dot.className = 'w-2 h-2 rounded-full bg-emerald-500';
    teks.textContent = 'GPS: siap (\u00b1' + GEO.posisi.acc + ' m)';
  } else if (GEO.status === 'gagal') {
    dot.className = 'w-2 h-2 rounded-full bg-rose-500';
    teks.textContent = 'GPS: tidak tersedia / izin ditolak';
  } else if (GEO.status === 'tidakdidukung') {
    dot.className = 'w-2 h-2 rounded-full bg-rose-500';
    teks.textContent = 'GPS: browser tidak mendukung';
  } else {
    dot.className = 'w-2 h-2 rounded-full bg-amber-500 animate-pulse';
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

/* ---------- Jam real-time ---------- */
function perbaruiJam() {
  var el = document.getElementById('jam');
  if (el) { el.textContent = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }
  var tgl = document.getElementById('tanggal');
  if (tgl) { tgl.textContent = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); }
}
perbaruiJam();
setInterval(perbaruiJam, 1000);

/* ---------- Layar penuh ---------- */
document.getElementById('btn-fullscreen').addEventListener('click', function () {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen();
  } else {
    document.exitFullscreen();
  }
});

/* ============================================================
 * MODE SCAN: usb (alat USB/manual) <-> kamera (HP)
 * Pilihan tersimpan di localStorage; perangkat layar sentuh
 * disarankan langsung ke mode kamera.
 * ============================================================ */
var modeAktif = 'usb';
var panelKamera = document.getElementById('panel-kamera');
var panelUsb    = document.getElementById('panel-usb');
var teksBantuan = document.getElementById('teks-bantuan');

function setMode(mode) {
  modeAktif = mode;
  var kameraAktif = (mode === 'kamera');
  document.getElementById('mode-usb').classList.toggle('mode-aktif', !kameraAktif);
  document.getElementById('mode-kamera').classList.toggle('mode-aktif', kameraAktif);
  panelKamera.classList.toggle('hidden', !kameraAktif);
  panelUsb.classList.toggle('hidden', kameraAktif);
  teksBantuan.textContent = kameraAktif
    ? 'Arahkan kamera HP ke barcode pada kartu pelajar'
    : 'Sentuhkan kartu barcode pada alat pemindai di meja gerbang';
  try { localStorage.setItem('kiosk-mode', mode); } catch (e) {}
  if (!kameraAktif && scanner && kameraJalan) { berhentiKamera(); }
  if (typeof pesanToast === 'function') {
    pesanToast(kameraAktif ? 'Mode Kamera HP aktif - tekan Mulai Kamera.' : 'Mode Alat Scan USB aktif.', 'ok');
  }
}

/* Auto pilih mode: layar sentuh -> kamera, komputer -> USB */
(function () {
  var tersimpan = '';
  try { tersimpan = localStorage.getItem('kiosk-mode') || ''; } catch (e) {}
  var sentuh = (navigator.maxTouchPoints || 0) > 0 && window.matchMedia('(pointer: coarse)').matches;
  var mode = tersimpan === 'kamera' || (tersimpan === '' && sentuh) ? 'kamera' : 'usb';
  setMode(mode);
})();

/* ============================================================
 * KAMERA HP - html5-qrcode, scan BERKELANJUTAN
 *   - Setiap kode terbaca diproses tanpa menutup kamera
 *   - Jeda 2,5 detik antar pindaian (cooldown)
 *   - Kartu sama dalam 8 detik diabaikan (anti dobel)
 * ============================================================ */
var scanner     = null;
var kameraJalan = false;
var sedangProses = false;
var jedaSampai   = 0;      /* timestamp cooldown */
var kodeTerakhir = '';     /* anti kartu ganda */
var waktuKodeTerakhir = 0;

function setPesanKamera(teks) {
  var el = document.getElementById('kamera-pesan');
  if (el) { el.innerHTML = teks; }
}
function aturTombolKamera() {
  document.getElementById('btn-mulai-kamera').classList.toggle('hidden', kameraJalan);
  document.getElementById('btn-berhenti-kamera').classList.toggle('hidden', !kameraJalan);
  document.getElementById('btn-mulai-ulang').classList.toggle('hidden', kameraJalan);
  document.getElementById('kamera-pesan').classList.toggle('hidden', kameraJalan);
}

function mulaiKamera() {
  if (kameraJalan) { return; }
  if (typeof Html5Qrcode === 'undefined') {
    pesanToast('Pustaka html5-qrcode belum termuat.', 'salah');
    return;
  }
  setPesanKamera('Membuka kamera...');
  scanner = new Html5Qrcode('pembaca-kamera');
  scanner.start(
    { facingMode: 'environment' },
    { fps: 10, qrbox: { width: 250, height: 150 } },
    function (teksTerbaca) {
      var kini = Date.now();
      if (sedangProses || kini < jedaSampai) { return; }
      if (teksTerbaca === kodeTerakhir && (kini - waktuKodeTerakhir) < 8000) { return; }
      kodeTerakhir = teksTerbaca;
      waktuKodeTerakhir = kini;
      prosesKode(teksTerbaca);
    },
    function () { /* frame tanpa kode terbaca - abaikan */ }
  ).then(function () {
    kameraJalan = true;
    aturTombolKamera();
    if (typeof pesanToast === 'function') { pesanToast('Kamera berjalan. Silakan pindai kartu.', 'ok'); }
  }).catch(function (err) {
    scanner = null;
    setPesanKamera('Kamera gagal dibuka. Pastikan izin kamera diberikan, halaman diakses lewat <b>localhost / HTTPS</b>, dan tidak dipakai aplikasi lain.');
    pesanToast('Kamera tidak dapat dibuka.', 'salah');
  });
}

function berhentiKamera() {
  if (scanner && kameraJalan) {
    scanner.stop().then(function () {
      scanner.clear();
      scanner = null;
      kameraJalan = false;
      aturTombolKamera();
      setPesanKamera('Kamera berhenti. Tekan <b class="text-emerald-400">&nbsp;Mulai Kamera&nbsp;</b> untuk memindai lagi.');
    }).catch(function () {
      kameraJalan = false;
      aturTombolKamera();
    });
  } else {
    kameraJalan = false;
    aturTombolKamera();
  }
}

/* ---------- Input manual (mode USB) ---------- */
function ambilDariInput() {
  var input = document.getElementById('input-kode');
  var kode = String(input.value || '').trim();
  if (kode === '') { pesanToast('Masukkan kode kartu / NISN / nama siswa terlebih dahulu.', 'salah'); return; }
  input.value = '';
  sembunyikanKandidat();
  prosesKode(kode);
}

/* ============================================================
 * PEMROSESAN KODE KARTU -> api/kiosk_scan.php
 * ============================================================ */
var kotak    = document.getElementById('kotak-hasil');
var loader   = document.getElementById('hasil-loader');
var isi      = document.getElementById('hasil-isi');
var timerHilang = null;

function inisial(nama) {
  var bagian = String(nama || '?').trim().split(/\s+/);
  var a = bagian.length > 0 ? bagian[0].charAt(0) : '?';
  var b = bagian.length > 1 ? bagian[1].charAt(0) : '';
  return (a + b).toUpperCase();
}

function badgeHtml(tip, status, telat, pesan) {
  if (tip === 'geo') {
    return '<span class="badge border-rose-400/50 text-rose-700 bg-rose-100"><span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>DI LUAR AREA</span>';
  }
  if (tip === 'gps') {
    return '<span class="badge border-rose-400/50 text-rose-700 bg-rose-100"><span class="w-2 h-2 rounded-full bg-rose-500"></span>GPS DIBUTUHKAN</span>';
  }
  if (tip === 'pulang') {
    return '<span class="badge border-sky-400/50 text-sky-700 bg-sky-100"><span class="w-2 h-2 rounded-full bg-sky-500"></span>SELAMAT JALAN</span>';
  }
  if (tip === 'ok' && status === 'Tepat Waktu') {
    return '<span class="badge border-emerald-400/50 text-emerald-700 bg-emerald-100"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>TEPAT WAKTU</span>';
  }
  if (tip === 'ok') {
    return '<span class="badge border-amber-400/50 text-amber-700 bg-amber-100"><span class="w-2 h-2 rounded-full bg-amber-500"></span>TERLAMBAT ' + telat + ' MENIT</span>';
  }
  if (tip === 'libur') {
    return '<span class="badge border-violet-400/50 text-violet-700 bg-violet-100"><span class="w-2 h-2 rounded-full bg-violet-500"></span>HARI LIBUR</span>';
  }
  if (tip === 'nonaktif') {
    return '<span class="badge border-slate-300 text-slate-600 bg-slate-100"><span class="w-2 h-2 rounded-full bg-slate-400"></span>PRESENSI NONAKTIF</span>';
  }
  if (tip === 'batas') {
    return '<span class="badge border-amber-400/50 text-amber-700 bg-amber-100"><span class="w-2 h-2 rounded-full bg-amber-500"></span>LEWAT BATAS SCAN</span>';
  }
  if (tip === 'info') {
    return '<span class="badge border-amber-400/50 text-amber-700 bg-amber-100"><span class="w-2 h-2 rounded-full bg-amber-500"></span>INFORMASI</span>';
  }
  return '<span class="badge border-rose-400/50 text-rose-700 bg-rose-100"><span class="w-2 h-2 rounded-full bg-rose-500"></span>GAGAL</span>';
}

function warnaFoto(tip) {
  if (tip === 'pulang') { return 'linear-gradient(180deg, #38bdf8, #0284c7)'; }
  if (tip === 'ok')     { return 'linear-gradient(180deg, #34d399, #059669)'; }
  return 'linear-gradient(180deg, #fb7185, #e11d48)';
}

function getar(pola) {
  try { if (navigator.vibrate) { navigator.vibrate(pola); } } catch (e) {}
}

function renderHasil(d) {
  var fotoEl = document.getElementById('hasil-foto');
  if (d.foto) {
    fotoEl.innerHTML = '<img src="' + d.foto + '" alt="foto" class="w-full h-full object-cover">';
  } else {
    fotoEl.innerHTML = inisial(d.nama);
  }
  fotoEl.style.background = warnaFoto(d.tip);

  document.getElementById('hasil-nama').textContent = d.nama || '-';
  document.getElementById('hasil-sub').textContent  = d.sub || '-';
  document.getElementById('hasil-jam').textContent  = d.jam || '-';
  document.getElementById('hasil-badge').innerHTML  = badgeHtml(d.tip, d.status_datang, d.telat_menit, d.pesan);
  document.getElementById('hasil-pesan').textContent = d.pesan || '';

  loader.classList.add('hidden');
  isi.classList.remove('hidden');
  isi.classList.add('flex');

  /* Suara + getar sesuai hasil */
  if (d.tip === 'ok')          { beep('ok');     getar([120]); }
  else if (d.tip === 'pulang') { beep('pulang'); getar([90, 60, 90]); }
  else                         { beep('salah');  getar([300, 80, 300]); }

  /* Kartu hasil otomatis hilang 4 detik */
  if (timerHilang) { clearTimeout(timerHilang); }
  timerHilang = setTimeout(function () {
    kotak.classList.add('hidden');
    isi.classList.add('hidden');
    isi.classList.remove('flex');
  }, 4000);
}

function renderDaftar(daftar) {
  var ul = document.getElementById('daftar-terakhir');
  if (!daftar || daftar.length === 0) {
    ul.innerHTML = '<li class="text-xs text-slate-400 font-semibold py-3 text-center">Belum ada aktivitas scan hari ini.</li>';
    return;
  }
  var html = '';
  for (var i = 0; i < daftar.length; i++) {
    var r = daftar[i];
    var st = String(r.status || '');
    var kelasBadge = 'border-slate-300 text-slate-500 bg-slate-50';
    if (st === 'Tepat Waktu' || st === 'H')      { kelasBadge = 'border-emerald-300 text-emerald-600 bg-emerald-50'; }
    else if (st === 'Terlambat' || st === 'S')   { kelasBadge = 'border-amber-300 text-amber-600 bg-amber-50'; }
    else if (st === 'I')                          { kelasBadge = 'border-sky-300 text-sky-600 bg-sky-50'; }
    else if (st === 'A')                          { kelasBadge = 'border-rose-300 text-rose-600 bg-rose-50'; }
    var kelasMode = (r.mode === 'Pulang') ? 'border-sky-300 text-sky-600 bg-sky-50' : 'border-violet-300 text-violet-600 bg-violet-50';
    html += '<li class="flex items-center gap-3 bg-white/70 rounded-xl px-3 py-2 border border-slate-100">'
         +  '<span class="w-8 h-8 rounded-full shrink-0 flex items-center justify-center text-[11px] font-extrabold text-white" style="background: linear-gradient(180deg, #34d399, #059669);">' + inisial(r.nama) + '</span>'
         +  '<span class="flex-1 min-w-0 text-sm font-bold text-slate-700 truncate">' + String(r.nama || '') + '</span>'
         +  '<span class="badge ' + kelasMode + ' !text-[10px]">' + String(r.mode || '') + '</span>'
         +  '<span class="badge ' + kelasBadge + ' !text-[10px]">' + String(st || '-') + '</span>'
         +  '<span class="text-xs font-extrabold text-slate-500 jam-angka w-12 text-right">' + String(r.jam || '-') + '</span>'
         +  '</li>';
  }
  ul.innerHTML = html;
}

function prosesKode(kode) {
  if (sedangProses) { return; }
  sedangProses = true;
  jedaSampai = Date.now() + 2500; /* jeda antar kartu (mode kamera) */

  kotak.classList.remove('hidden');
  isi.classList.add('hidden');
  isi.classList.remove('flex');
  loader.classList.remove('hidden');
  loader.classList.add('flex');

  var fd = new FormData();
  fd.append('kode', kode);

  /* Geofencing: sertakan koordinat GPS + token kios resmi */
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

  fetch('api/kiosk_scan.php', { method: 'POST', body: fd })
    .then(function (res) { return res.json(); })
    .then(function (d) {
      renderHasil(d);
      if (d.daftar) { renderDaftar(d.daftar); }
    })
    .catch(function () {
      renderHasil({ ok: false, tip: 'salah', nama: 'Kesalahan Jaringan', sub: '-', jam: '-', pesan: 'Tidak dapat menghubungi server. Cek koneksi kiosk.' });
    })
    .then(function () { sedangProses = false; });
}

/* Penangkap scanner USB (PANDA & kompatibel) - dipasang SEKALI, aktif di kedua mode */
hidScanner(function (kode) { prosesKode(kode); });

/* ============================================================
 * SISWA TIDAK BAWA KARTU -> KETIK NAMA (daftar saran saat mengetik)
 * Pilihan langsung diproses sebagai presensi siswa tersebut.
 * ============================================================ */
var kandidatCache = [];

function sembunyikanKandidat() {
  var el = document.getElementById('daftar-kandidat');
  if (el) { el.classList.add('hidden'); el.innerHTML = ''; }
  kandidatCache = [];
}

function barisKandidat(k) {
  var foto = k.foto
    ? '<img src="' + k.foto + '" alt="" class="w-10 h-10 rounded-full object-cover ring-2 ring-white shadow shrink-0">'
    : '<span class="w-10 h-10 rounded-full text-xs font-extrabold text-white flex items-center justify-center shrink-0" style="background: linear-gradient(180deg,#34d399,#059669)">' + inisial(k.nama) + '</span>';
  var nis = k.identitas ? ' &middot; NISN/NIS ' + k.identitas : '';
  return '<button type="button" onclick="pilihKandidat(' + k.id + ')" class="w-full text-left px-3 py-2.5 flex items-center gap-3 hover:bg-emerald-50 transition border-b border-slate-100 last:border-0">'
    + foto
    + '<span class="min-w-0 flex-1">'
      + '<span class="block text-xs font-extrabold text-slate-800 truncate">' + (k.nama || '-') + '</span>'
      + '<span class="block text-[10px] font-semibold text-slate-400 truncate">' + (k.sub || '-') + nis + '</span>'
    + '</span>'
    + '<i data-lucide="corner-down-right" class="w-3.5 h-3.5 text-emerald-400 shrink-0"></i>'
  + '</button>';
}

function tampilkanKandidat(daftar, pesanAtas) {
  var el = document.getElementById('daftar-kandidat');
  if (!el) { return; }
  kandidatCache = daftar || [];
  if (!kandidatCache.length) { sembunyikanKandidat(); return; }
  var html = pesanAtas
    ? '<p class="px-3 py-2 text-[10px] font-extrabold text-amber-700 bg-amber-50 border-b border-amber-200">' + pesanAtas + '</p>' : '';
  for (var i = 0; i < kandidatCache.length; i++) { html += barisKandidat(kandidatCache[i]); }
  el.innerHTML = html;
  el.classList.remove('hidden');
  if (window.lucide) { lucide.createIcons(); }
}

function pilihKandidat(id) {
  for (var i = 0; i < kandidatCache.length; i++) {
    if (Number(kandidatCache[i].id) === Number(id)) {
      var k = kandidatCache[i];
      sembunyikanKandidat();
      prosesKode(k.kode_kartu || k.identitas || String(k.nama));
      return;
    }
  }
}

/* Saran LANGSUNG saat mengetik (debounce 350 ms) */
var pewaktuSaran = null;
(function () {
  var input = document.getElementById('input-kode');
  if (!input) { return; }
  input.addEventListener('input', function () {
    var q = String(input.value || '').trim();
    if (pewaktuSaran) { clearTimeout(pewaktuSaran); pewaktuSaran = null; }
    if (q.length < 3) { sembunyikanKandidat(); return; }
    pewaktuSaran = setTimeout(function () {
      fetch('api/lookup.php?nama=' + encodeURIComponent(q))
        .then(function (res) { return res.json(); })
        .then(function (d) {
          if (d && d.ok && d.banyak && d.kandidat && d.kandidat.length > 0) {
            tampilkanKandidat(d.kandidat, 'Pilih nama siswa:');
          } else {
            sembunyikanKandidat();
          }
        })
        .catch(function () { /* diam: saran tidak wajib */ });
    }, 350);
  });
  input.addEventListener('blur', function () {
    setTimeout(sembunyikanKandidat, 250); /* tunggu klik kandidat */
  });
})();
</script>
</body>
</html>
