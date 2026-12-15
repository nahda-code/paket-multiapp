<?php
/* ============================================================
 * PORTAL SEKOLAH - admin/login.php (satu akun untuk semua aplikasi)
 * DUA CARA MASUK:
 *   A. USERNAME + PASSWORD
 *   B. SCAN KARTU (barcode Code128 / alat scan USB mode keyboard)
 *      - Kartu pegawai  -> akun staf sistem (tabel admins,
 *        kolom kode_kartu, diisi admin di menu Akun Staf Sistem)
 *      - Kartu siswa    -> layanan mandiri aplikasi ini (bila ada)
 * Akun STAFF  : tabel admins (peran menentukan aplikasi yang boleh)
 * Akun SISWA  : tabel users (layanan mandiri aplikasi ini, bila ada)
 * Akun WALI   : tabel wali (portal orang tua, bila aplikasinya ada)
 * ============================================================ */
session_start();
require_once __DIR__ . '/../../koneksi.php';

/* Label peran (didefinisikan PALING AWAL agar aman dipakai di
   semua cabang POST sebelum tampilan dirender) */
if (!function_exists('label_peran_role')) {
    function label_peran_role($peran) {
        $daftar = array(
            'admin' => 'Administrator', 'kesiswaan' => 'Admin Kesiswaan', 'piket' => 'Guru Piket',
            'kurikulum' => 'Waka Kurikulum', 'guru' => 'Guru', 'pustakawan' => 'Pustakawan',
            'sarpras' => 'Waka Sarpras', 'kabeng' => 'Kabeng Lab', 'toolman' => 'Toolman Lab',
            'bk' => 'Guru BK', 'uks' => 'Petugas UKS',
        );
        return isset($daftar[$peran]) ? $daftar[$peran] : ucfirst((string) $peran);
    }
}

/* Sudah login? langsung ke tujuan */
if (isset($_SESSION['wali_setup_id']) && (int) $_SESSION['wali_setup_id'] > 0) {
    header('Location: ../../orangtua/ganti_password.php');
    exit;
}
if (isset($_SESSION['admin_id']) && ($_SESSION['admin_role'] === 'admin' || in_array($_SESSION['admin_role'], $APP['roles'], true))) {
    header('Location: dashboard.php');
    exit;
}
if (isset($_SESSION['user_id']) && $APP['halaman_siswa'] !== '') {
    header('Location: ' . $APP['halaman_siswa']);
    exit;
}
if (isset($_SESSION['wali_id']) && $APP['halaman_wali'] !== '') {
    header('Location: ' . $APP['halaman_wali']);
    exit;
}

$error = '';
if (isset($_GET['err']) && $_GET['err'] === 'akses') {
    $error = 'Peran Anda tidak memiliki akses ke aplikasi ini. Login dengan peran yang sesuai atau kembali ke Portal.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kartu'])) {
    /* ============================================================
     * CARA MASUK B: SCAN KARTU / KETIK KODE KARTU + Enter
     * ============================================================ */
    $kode  = isset($_POST['kartu']) ? trim((string) $_POST['kartu']) : '';
    $hasil = cari_akun_kartu($kode);

    if ($hasil['tipe'] === 'staf') {
        $staf = $hasil['row'];
        if ($staf['role'] === 'admin' || in_array($staf['role'], $APP['roles'], true)) {
            session_regenerate_id(true);
            $_SESSION['admin_id']   = (int) $staf['id'];
            $_SESSION['admin_nama'] = $staf['nama'];
            $_SESSION['admin_role'] = $staf['role'];
            header('Location: dashboard.php');
            exit;
        }
        $error = 'Kartu dikenali atas nama ' . $staf['nama'] . ' (' . label_peran_role($staf['role']) . '), tetapi peran tersebut tidak mengelola aplikasi ini. Masuk lewat Portal aplikasi yang sesuai.';
    } elseif ($hasil['tipe'] === 'siswa') {
        $siswaKartu = $hasil['row'];
        if ($APP['halaman_siswa'] !== '') {
            session_regenerate_id(true);
            $_SESSION['user_id']    = (int) $siswaKartu['id'];
            $_SESSION['user_nama']  = $siswaKartu['nama'];
            $_SESSION['user_kode']  = $siswaKartu['kode_kartu'];
            header('Location: ' . $APP['halaman_siswa']);
            exit;
        }
        $error = 'Aplikasi ini tidak menyediakan login siswa. Masuk lewat Portal.';
    } else {
        $error = $hasil['pesan'];
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    /* CARA MASUK A: USERNAME + PASSWORD */
    $username = isset($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        /* 1. AKUN STAFF (tabel admins) */
        $stmt = mysqli_prepare($koneksi, "SELECT id, username, password, nama, role FROM admins WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        $staf = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($staf && cek_password($password, $staf['password'], 'admins', (int) $staf['id'])) {
            if ($staf['role'] === 'admin' || in_array($staf['role'], $APP['roles'], true)) {
                session_regenerate_id(true);
                $_SESSION['admin_id']   = (int) $staf['id'];
                $_SESSION['admin_nama'] = $staf['nama'];
                $_SESSION['admin_role'] = $staf['role'];
                header('Location: dashboard.php');
                exit;
            }
            $error = 'Peran "' . label_peran_role($staf['role']) . '" tidak mengelola aplikasi ini. Masuk lewat Portal aplikasi yang sesuai.';
        } else {
            /* 2. AKUN SISWA (tabel users) untuk layanan mandiri */
            $stmt = mysqli_prepare($koneksi, "SELECT id, username, password, nama, kode_kartu, identitas FROM users WHERE username = ? AND status_aktif = 'aktif' LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $username);
            mysqli_stmt_execute($stmt);
            $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if ($siswa && cek_password($password, $siswa['password'], 'users', (int) $siswa['id'])) {
                if ($APP['halaman_siswa'] !== '') {
                    session_regenerate_id(true);
                    $_SESSION['user_id']    = (int) $siswa['id'];
                    $_SESSION['user_nama']  = $siswa['nama'];
                    $_SESSION['user_kode']  = $siswa['kode_kartu'];
                    header('Location: ' . $APP['halaman_siswa']);
                    exit;
                }
                $error = 'Aplikasi ini tidak menyediakan login siswa. Masuk lewat Portal.';
            } else {
                /* 3. AKUN WALI / ORANG TUA (tabel wali) */
                $stmt = mysqli_prepare($koneksi, "SELECT id, username, password, nama, password_reset_required FROM wali WHERE username = ? LIMIT 1");
                mysqli_stmt_bind_param($stmt, 's', $username);
                mysqli_stmt_execute($stmt);
                $wali = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

                if ($wali && cek_password($password, $wali['password'], 'wali', (int) $wali['id'])) {
                    if ($APP['halaman_wali'] !== '') {
                        session_regenerate_id(true);
                        unset($_SESSION['wali_id'], $_SESSION['wali_nama'], $_SESSION['wali_setup_id'], $_SESSION['wali_setup_nama'], $_SESSION['wali_setup_tujuan'], $_SESSION['wali_reset_token']);
                        if ((int) $wali['password_reset_required'] === 1) {
                            $_SESSION['wali_setup_id'] = (int) $wali['id'];
                            $_SESSION['wali_setup_nama'] = $wali['nama'];
                            $_SESSION['wali_setup_tujuan'] = 'presensi';
                            header('Location: ../../orangtua/ganti_password.php');
                            exit;
                        }
                        $_SESSION['wali_id'] = (int) $wali['id'];
                        $_SESSION['wali_nama'] = $wali['nama'];
                        header('Location: ' . $APP['halaman_wali']);
                        exit;
                    }
                    $error = 'Aplikasi ini tidak menyediakan portal wali. Masuk lewat Portal.';
                } else {
                    $error = 'Username atau password salah!';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - <?php echo htmlspecialchars($APP['nama']); ?></title>

<script>
/* Ukuran tampilan dipulihkan sebelum halaman digambar (anti kedip) */
(function () {
  var u = 'sedang';
  try { var s = localStorage.getItem('ukuran-tampilan'); if (s === 'kecil' || s === 'sedang' || s === 'besar') { u = s; } } catch (e) {}
  document.documentElement.setAttribute('data-ukuran', u);
})();
</script>
<script src="https://cdn.tailwindcss.com"></script>
<script>tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<style>
  * { -webkit-tap-highlight-color: transparent; }
  html[data-ukuran="kecil"]  { font-size: 13px; }
  html[data-ukuran="sedang"] { font-size: 14px; }
  html[data-ukuran="besar"]  { font-size: 15.5px; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f3f5fb; color: #1e293b; min-height: 100vh; }
  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(900px 600px at 80% -10%, rgba(139,124,248,.18), transparent 60%),
      radial-gradient(760px 500px at -10% 40%, rgba(236,72,153,.11), transparent 55%),
      radial-gradient(800px 560px at 50% 115%, rgba(14,165,233,.13), transparent 55%),
      linear-gradient(180deg, #f8f9fe 0%, #eef2fa 100%);
  }
  .blob { position: fixed; border-radius: 9999px; filter: blur(110px); opacity: .42; z-index: -1; pointer-events: none; animation: float 14s ease-in-out infinite alternate; }
  @keyframes float { from { transform: translateY(-20px); } to { transform: translateY(24px); } }
  .glass {
    background: rgba(255,255,255,.78);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 18px 50px -20px rgba(15,23,42,.28);
  }
  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(<?php echo implode(',', sscanf(ltrim($APP['aksen'], '#'), '%02x%02x%02x')); ?>,.45);
    transition: transform .2s ease, filter .2s ease;
  }
  .btn-glossy:hover { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:active { transform: translateY(0) scale(.985); }
  .btn-glossy:disabled { opacity: .45; cursor: not-allowed; }
  .ikon-melayang { animation: ikonmelayang 5s ease-in-out infinite alternate; }
  @keyframes ikonmelayang { from { transform: translateY(-3px) rotate(-2deg); } to { transform: translateY(3px) rotate(2deg); } }
  .shake { animation: shake .4s ease; }
  @keyframes shake { 0%,100% { transform: translateX(0); } 25% { transform: translateX(-6px); } 75% { transform: translateX(6px); } }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  input:focus { outline: none; }
  .kertu-aktif { border-color: rgba(<?php echo implode(',', sscanf(ltrim($APP['aksen'], '#'), '%02x%02x%02x')); ?>,.7) !important; box-shadow: 0 0 0 4px rgba(<?php echo implode(',', sscanf(ltrim($APP['aksen'], '#'), '%02x%02x%02x')); ?>,.14); }
</style>
</head>
<body class="font-jakarta flex items-center justify-center px-4 py-10">

<div class="bg-ambient"></div>
<div class="blob w-[380px] h-[380px] bg-violet-300 top-[-120px] right-[-80px]"></div>
<div class="blob w-[320px] h-[320px] bg-pink-300 bottom-[-100px] left-[-100px]" style="animation-delay:-6s"></div>

<div class="w-full max-w-md fade-in">

  <div class="text-center mb-6">
    <?php $identLogin = identitas_sekolah(); ?>
    <?php if ($identLogin['sekolah_logo'] !== ''): ?>
    <img src="<?php echo e($identLogin['sekolah_logo']); ?>" alt="Logo sekolah" class="w-16 h-16 rounded-2xl object-contain inline-block mb-3 ikon-melayang bg-white border border-slate-200 p-1 shadow-sm">
    <?php else: ?>
    <div class="w-16 h-16 rounded-2xl btn-glossy inline-flex items-center justify-center mb-3 ikon-melayang">
      <i data-lucide="<?php echo $APP['ikon']; ?>" class="w-8 h-8"></i>
    </div>
    <?php endif; ?>
    <h1 class="text-2xl font-extrabold tracking-wide text-slate-800"><?php echo htmlspecialchars($APP['nama']); ?></h1>
    <p class="text-xs text-slate-500 font-medium mt-1"><?php echo htmlspecialchars($identLogin['nama_sekolah']); ?></p>
    <?php if ($identLogin['sekolah_alamat'] !== ''): ?>
    <p class="text-[10px] text-slate-400 font-medium mt-0.5 max-w-xs mx-auto"><?php echo e($identLogin['sekolah_alamat']); ?></p>
    <?php endif; ?>
  </div>

  <div class="glass rounded-2xl p-6 sm:p-7">

    <?php if ($error !== ''): ?>
    <div class="shake mb-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-center gap-3">
      <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0"></i>
      <p class="text-sm font-bold text-rose-700"><?php echo htmlspecialchars($error); ?></p>
    </div>
    <?php endif; ?>

    <!-- ================= CARA 1: USERNAME + PASSWORD ================= -->
    <form method="POST" action="login.php" class="space-y-4" autocomplete="off">
      <div>
        <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Username</label>
        <div class="relative">
          <i data-lucide="user" class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input type="text" name="username" required autofocus placeholder="username / NISN"
                 class="w-full h-12 pl-12 pr-4 rounded-xl bg-white border border-slate-200 text-sm text-slate-800 placeholder-slate-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-500/15 transition-all" />
        </div>
      </div>
      <div>
        <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-1.5">Password</label>
        <div class="relative">
          <i data-lucide="key-round" class="w-5 h-5 absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input type="password" name="password" id="input-password" required placeholder="masukkan password"
                 class="w-full h-12 pl-12 pr-12 rounded-xl bg-white border border-slate-200 text-sm text-slate-800 placeholder-slate-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-500/15 transition-all" />
          <button type="button" onclick="lihatPassword()" id="btn-lihat" title="Lihat / sembunyikan password"
                  class="absolute right-3 top-1/2 -translate-y-1/2 w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition">
            <i data-lucide="eye" id="ikon-lihat" class="w-5 h-5"></i>
          </button>
        </div>
      </div>
      <button type="submit" class="w-full h-12 btn-glossy rounded-xl font-extrabold text-sm flex items-center justify-center gap-2">
        <i data-lucide="log-in" class="w-5 h-5"></i> Masuk
      </button>
    </form>

    <!-- ================= CARA 2: SCAN KARTU ================= -->
    <div class="flex items-center gap-3 my-5" aria-hidden="true">
      <span class="h-px flex-1 bg-slate-200"></span>
      <span class="text-[10px] font-extrabold uppercase tracking-[.18em] text-slate-400">atau masuk lewat kartu</span>
      <span class="h-px flex-1 bg-slate-200"></span>
    </div>

    <form method="POST" action="login.php" id="form-kartu" autocomplete="off"
          class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
      <label class="block text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-1.5 flex items-center gap-1.5">
        <i data-lucide="scan-line" class="w-4 h-4" style="color: <?php echo $APP['aksen']; ?>"></i>
        Kode Kartu (scan pegawai / pelajar)
      </label>
      <div class="flex gap-2">
        <input type="text" name="kartu" id="input-kartu" placeholder="tembak kartu lalu Enter..."
               class="flex-1 h-12 px-4 rounded-xl bg-white border border-slate-200 text-sm font-bold tracking-wider text-slate-800 placeholder-slate-400 placeholder:font-medium focus:border-indigo-400 focus:ring-4 focus:ring-indigo-500/15 transition-all" />
        <button type="submit" id="btn-kartu" class="h-12 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-1.5">
          <i data-lucide="scan-line" class="w-4 h-4"></i> Scan
        </button>
      </div>

      <div class="grid grid-cols-2 gap-2 mt-3">
        <button type="button" onclick="kameraKartuMulai()" class="h-12 rounded-xl glass glass-hover text-xs font-extrabold text-slate-700 flex items-center justify-center gap-1.5">
          <i data-lucide="camera" class="w-4 h-4 text-indigo-600"></i> Scan pakai HP
        </button>
        <label class="h-12 rounded-xl glass glass-hover text-xs font-extrabold text-slate-700 flex items-center justify-center gap-1.5 cursor-pointer">
          <i data-lucide="image-up" class="w-4 h-4 text-indigo-600"></i> Foto &amp; Pindai
          <input type="file" accept="image/*" capture="environment" class="hidden" onchange="kameraKartuFoto(this)">
        </label>
      </div>
      <div id="panel-kamera-kartu" class="mt-3 rounded-xl border border-indigo-200 bg-white/70 p-3">
        <div id="pembaca-kamera-kartu" class="rounded-lg overflow-hidden"></div>
        <p id="pesan-kamera-kartu" class="text-[11px] font-bold text-slate-500 mt-2 leading-relaxed text-center px-2">Kamera belum berjalan. Tekan <b>Scan pakai HP</b> untuk membuka kamera (butuh HTTPS/localhost), atau <b>Foto &amp; Pindai</b> - jalan di semua HP meski lewat HTTP.</p>
        <button type="button" id="btn-kamera-tutup" onclick="kameraKartuBerhenti()" class="hidden mt-2 w-full h-9 rounded-lg bg-slate-800 text-white text-[11px] font-extrabold">Tutup Kamera</button>
      </div>
      <p class="text-[10px] text-slate-400 font-semibold mt-2 leading-relaxed">
        Tempelkan kartu ke alat scan (mode keyboard + Enter) di mana saja di halaman ini - sistem mengirimnya otomatis.
        Tanpa alat scan: ketik kode kartu / NISN / NIP lalu Enter, atau pakai <b>kamera HP</b> (Scan pakai HP / Foto &amp; Pindai). Kartu pegawai diatur admin lewat menu <b>Akun Staf Sistem</b>.
      </p>
    </form>
  </div>

  <div class="glass rounded-xl px-4 py-3 mt-4 flex items-center gap-2.5 justify-center">
    <i data-lucide="shield-check" class="w-4 h-4 text-emerald-500 shrink-0"></i>
    <p class="text-[11px] text-slate-500 font-semibold text-center leading-relaxed">
      Dikelola oleh: <b class="text-slate-700"><?php
        $daftarPeran = array();
        foreach ($APP['roles'] as $rp) { $daftarPeran[] = label_peran_role($rp); }
        echo htmlspecialchars(implode(', ', $daftarPeran));
      ?></b>
    </p>
  </div>

  <p class="text-center mt-5">
    <a href="../../index.php" class="text-xs font-bold text-indigo-600 hover:text-indigo-700 inline-flex items-center gap-1.5 transition">
      <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i> Kembali ke Portal Aplikasi
    </a>
  </p>
</div>

<script>
if (window.lucide) { lucide.createIcons(); }
function lihatPassword() {
  var input = document.getElementById('input-password');
  var ikon  = document.getElementById('ikon-lihat');
  if (!input) { return; }
  var buka = input.type === 'password';
  input.type = buka ? 'text' : 'password';
  if (ikon) { ikon.setAttribute('data-lucide', buka ? 'eye-off' : 'eye'); }
  if (window.lucide) { lucide.createIcons(); }
}

/* ============================================================
 * PENANGKAP ALAT SCAN BARCODE USB (mode keyboard, pola sama
 * dengan assets/app.js di panel admin):
 *   - Akhiran ENTER / TAB          -> langsung kirim
 *   - Tanpa akhiran                -> kirim otomatis 350 ms diam
 * Ketikan manusia (jeda > 250 ms antar tombol) selalu direset.
 * Supaya ketikan username/password manusia tidak ikut terbaca,
 * pengiriman hanya terjadi bila polanya PASTI dari alat scan
 * (4 tombol terakhir berjarak <= 90 ms) dan kode >= 6 karakter.
 * ============================================================ */
(function () {
  'use strict';
  var bufferHid = '', waktuTerakhir = 0, waktuRiwayat = [], pewaktuFlush = null;

  function kosongkanHid() {
    bufferHid = '';
    waktuRiwayat = [];
    if (pewaktuFlush) { clearTimeout(pewaktuFlush); pewaktuFlush = null; }
  }
  function polaScanner() {
    if (waktuRiwayat.length < 4) { return false; }
    var akhir = waktuRiwayat.slice(-4);
    for (var i = 1; i < akhir.length; i++) {
      if (akhir[i] - akhir[i - 1] > 90) { return false; }
    }
    return true;
  }
  function kirimKartu(kode) {
    kode = String(kode || '').trim();
    if (kode === '') { return; }
    var input = document.getElementById('input-kartu');
    var form  = document.getElementById('form-kartu');
    var btn   = document.getElementById('btn-kartu');
    if (!input || !form) { return; }
    input.value = kode;
    input.classList.add('kertu-aktif');
    if (btn) { btn.disabled = true; }
    form.submit();
  }

  document.addEventListener('keydown', function (e) {
    /* Terminator: Enter / LF / Tab (termasuk CR+LF dari alat) */
    if (e.key === 'Enter' || e.key === 'Tab' || e.keyCode === 10 || e.keyCode === 13) {
      var kode = bufferHid;
      kosongkanHid();
      if (kode.length >= 6 && polaScanner()) {
        e.preventDefault();
        kirimKartu(kode.trim());
      }
      return;
    }
    if (e.key === 'Shift' || e.key === 'Control' || e.key === 'Alt' || e.key === 'Meta') { return; }
    var sekarang = Date.now();
    /* Ketikan manusia lambat (> 250 ms antar tombol) -> reset buffer */
    if (sekarang - waktuTerakhir > 250 && bufferHid.length > 0) { kosongkanHid(); }
    waktuTerakhir = sekarang;
    if (e.key.length !== 1) { return; }
    bufferHid += e.key;
    waktuRiwayat.push(sekarang);
    /* Alat TANPA akhiran: kirim otomatis setelah diam 350 ms.
       Dikirim hanya bila fokus bukan di kolom ketikan lain
       (kecuali sedang di kolom kartu itu sendiri). */
    if (bufferHid.length >= 6) {
      if (pewaktuFlush) { clearTimeout(pewaktuFlush); }
      pewaktuFlush = setTimeout(function () {
        var fokus = document.activeElement;
        var diKolomLain = fokus && fokus.tagName === 'INPUT' &&
                          fokus.id !== 'input-kartu' && fokus.type !== 'hidden';
        if (bufferHid.length >= 6 && polaScanner() && !diKolomLain) {
          var kode = bufferHid;
          kosongkanHid();
          kirimKartu(kode.trim());
        }
      }, 350);
    }
  });
})();
</script>

<script src="../assets/html5-qrcode.min.js"></script>
<script>if (typeof Html5Qrcode === 'undefined') { document.write('<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"><\/script>'); }</script>
<script src="../assets/kamera_kartu.js"></script>
<script>
initKameraKartu({
  area: 'pembaca-kamera-kartu', pesan: 'pesan-kamera-kartu', tutup: 'btn-kamera-tutup',
  onKode: function (kode) {
    var input = document.getElementById('input-kartu');
    var form  = document.getElementById('form-kartu');
    if (input && form) {
      input.value = kode;
      input.classList.add('kertu-aktif');
      form.submit();
    }
  }
});
</script>
</body>
</html>
