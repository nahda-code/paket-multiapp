<?php
/* ============================================================
 * LAPOR KEJADIAN SISWA - admin/_header.php (khusus aplikasi lapor)
 * Kepala layout ringkas satu halaman (tanpa sidebar panel penuh):
 *   - <head> lengkap (Tailwind CDN, font, ikon, CSS glossy soft-light)
 *   - TOPBAR: ikon + nama aplikasi, judul halaman, tanggal,
 *     switcher ukuran tampilan, chip pengguna, tombol Portal & Keluar
 *   - Banner pesan flash (POST-Redirect-GET)
 *   - Wadah konten utama
 * Tema & kelas CSS identik dengan header admin aplikasi lain.
 *
 * Variabel yang diset halaman pemanggil SEBELUM include:
 *   $judul    -> judul halaman
 *   $subjudul -> keterangan kecil di bawah judul
 * ============================================================ */
if (!isset($judul))    { $judul = $APP['nama']; }
if (!isset($subjudul)) { $subjudul = 'Lapor kejadian pelanggaran / prestasi siswa'; }

/* ---------- Warna aksen -> rgb untuk bayangan/gradien CSS ---------- */
$aksen_hex = ltrim($APP['aksen'], '#');
$aksen_rgb = implode(',', sscanf($aksen_hex, '%02x%02x%02x'));

/* ---------- Label peran pengguna saat ini ---------- */
if (!function_exists('label_peran_lapor')) {
    function label_peran_lapor($peran) {
        $daftar = array(
            'admin' => 'Administrator', 'kesiswaan' => 'Admin Kesiswaan', 'piket' => 'Guru Piket',
            'kurikulum' => 'Waka Kurikulum', 'guru' => 'Guru', 'pustakawan' => 'Pustakawan',
            'sarpras' => 'Waka Sarpras', 'kabeng' => 'Kabeng Lab', 'toolman' => 'Toolman Lab',
            'bk' => 'Guru BK', 'uks' => 'Petugas UKS',
        );
        return isset($daftar[$peran]) ? $daftar[$peran] : ucfirst((string) $peran);
    }
}

$ident = identitas_sekolah();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($judul); ?> - <?php echo htmlspecialchars($APP['nama']); ?></title>

<script>
/* Ukuran tampilan dipulihkan SEBELUM halaman digambar (anti kedip) */
(function () {
  var u = 'sedang';
  try { var s = localStorage.getItem('ukuran-tampilan'); if (s === 'kecil' || s === 'sedang' || s === 'besar') { u = s; } } catch (e) {}
  document.documentElement.setAttribute('data-ukuran', u);
})();
</script>
<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<script src="../assets/app.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f3f5fb; color: #1e293b; min-height: 100vh; }

  /* ---------- PENYESUAIAN UKURAN TAMPILAN ---------- */
  html[data-ukuran="kecil"]  { font-size: 13px; }
  html[data-ukuran="sedang"] { font-size: 14px; }
  html[data-ukuran="besar"]  { font-size: 15.5px; }

  /* ---------- Latar pastel lembut (glossy soft-light) ---------- */
  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1000px 620px at 85% -10%, rgba(<?php echo $aksen_rgb; ?>,.16), transparent 60%),
      radial-gradient(820px 520px at -10% 32%, rgba(139,124,248,.12), transparent 55%),
      radial-gradient(900px 620px at 50% 112%, rgba(14,165,233,.10), transparent 55%),
      linear-gradient(180deg, #f8f9fe 0%, #eff3fa 100%);
  }
  .blob { position: fixed; border-radius: 9999px; filter: blur(110px); opacity: .40; z-index: -1; pointer-events: none; animation: float 14s ease-in-out infinite alternate; }
  @keyframes float { from { transform: translateY(-20px); } to { transform: translateY(24px); } }

  /* ---------- Kartu kaca putih lembut ---------- */
  .glass {
    background: rgba(255,255,255,.74);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 10px 34px -18px rgba(15,23,42,.22);
  }
  .glass-hover { transition: transform .25s ease, background .25s ease, box-shadow .25s ease; }
  .glass-hover:hover { transform: translateY(-2px); background: rgba(255,255,255,.95); box-shadow: 0 20px 46px -18px rgba(<?php echo $aksen_rgb; ?>,.30); }

  /* ---------- Tombol glossy (warna aksen aplikasi) ---------- */
  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(<?php echo $aksen_rgb; ?>,.45);
    transition: transform .2s ease, filter .2s ease, box-shadow .2s ease;
  }
  .btn-glossy:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:active:not(:disabled) { transform: translateY(0) scale(.985); }
  .btn-glossy:disabled { opacity: .4; cursor: not-allowed; box-shadow: none; }
  .btn-putih {
    position: relative; color: #1e293b;
    background: rgba(255,255,255,.9); border: 1px solid #e2e8f0;
    box-shadow: 0 6px 18px -8px rgba(15,23,42,.18);
    transition: transform .2s ease, filter .2s ease;
  }
  .btn-putih:hover { transform: translateY(-1px); background: #fff; }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }

  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
  table { border-collapse: collapse; }
  th { text-align: left; }
  input:focus, select:focus, textarea:focus { outline: none; }
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.45); border-radius: 8px; }
  ::-webkit-scrollbar-track { background: transparent; }
  select option { color: #1e293b; background: #ffffff; }

  /* ---------- Input form seragam ---------- */
  .inp {
    width: 100%; height: 2.625rem; padding: 0 14px; border-radius: 12px;
    background: rgba(255,255,255,.92); border: 1px solid #dbe2ec;
    color: #1e293b; font-size: 13px; font-weight: 600;
    transition: border .15s ease, box-shadow .15s ease;
  }
  textarea.inp { height: auto; padding: 10px 14px; }
  .inp:focus { border-color: rgba(<?php echo $aksen_rgb; ?>,.75); box-shadow: 0 0 0 4px rgba(<?php echo $aksen_rgb; ?>,.14); }
  .lbl { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }

  /* ---------- SWITCHER UKURAN TAMPILAN (topbar) ---------- */
  .ukuran-switch { display: flex; align-items: center; gap: 2px; padding: 3px; border-radius: 12px; }
  .ukuran-switch button {
    width: 30px; height: 30px; border-radius: 9px; display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 800; color: #64748b; transition: all .18s ease;
  }
  .ukuran-switch button:hover { color: #1e293b; background: rgba(255,255,255,.9); }
  .ukuran-switch button.ukuran-aktif {
    color: #fff; background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    box-shadow: 0 6px 16px -6px rgba(<?php echo $aksen_rgb; ?>,.6);
  }
</style>
</head>
<body class="font-jakarta flex flex-col">

<div class="bg-ambient"></div>
<div class="blob w-[420px] h-[420px] bg-violet-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[360px] h-[360px] bg-pink-300 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>
<div class="blob w-[300px] h-[300px] bg-sky-300 top-[38%] left-[44%]" style="animation-delay:-3s; opacity:.30"></div>

<div id="area-konten" class="flex flex-col min-h-screen">

  <!-- ================= TOPBAR ================= -->
  <header class="sticky top-0 z-30 glass !bg-white/75 border-b border-slate-200/80 px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <div class="w-10 h-10 rounded-xl btn-glossy flex items-center justify-center shrink-0">
        <i data-lucide="<?php echo $APP['ikon']; ?>" class="w-5 h-5"></i>
      </div>
      <div class="min-w-0">
        <h1 class="text-[15px] font-extrabold text-slate-800 leading-tight truncate"><?php echo htmlspecialchars($judul); ?></h1>
        <p class="text-[10px] text-slate-400 font-medium truncate hidden sm:block"><?php echo htmlspecialchars($subjudul); ?></p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <span class="hidden md:flex items-center gap-1.5 h-10 px-3 rounded-xl bg-slate-50 border border-slate-200 text-[11px] font-bold text-slate-500">
        <i data-lucide="calendar-days" class="w-3.5 h-3.5"></i>
        <span id="tanggal-topbar">-</span>
      </span>

      <!-- SWITCHER UKURAN TAMPILAN: kecil / sedang / besar -->
      <div class="ukuran-switch glass" title="Ukuran tampilan">
        <button type="button" data-u="kecil"  title="Tampilan kecil"><i data-lucide="a-arrow-down" class="w-4 h-4"></i></button>
        <button type="button" data-u="sedang" title="Tampilan sedang"><i data-lucide="type" class="w-4 h-4"></i></button>
        <button type="button" data-u="besar"  title="Tampilan besar"><i data-lucide="a-arrow-up" class="w-4 h-4"></i></button>
      </div>

      <!-- Chip pengguna (nama + peran) -->
      <span class="hidden sm:flex items-center gap-2 h-10 pl-2.5 pr-3 rounded-xl bg-white/80 border border-slate-200" title="Akun yang sedang login">
        <span class="w-7 h-7 rounded-lg btn-glossy flex items-center justify-center text-[10px] font-extrabold text-white">
          <?php echo e(mb_strtoupper(mb_substr($admin_nama, 0, 1))); ?>
        </span>
        <span class="min-w-0 leading-tight">
          <span class="block text-[11px] font-extrabold text-slate-700 truncate max-w-[140px]"><?php echo htmlspecialchars($admin_nama); ?></span>
          <span class="block text-[9px] font-extrabold uppercase tracking-wider" style="color: <?php echo $APP['aksen2']; ?>"><?php echo htmlspecialchars(label_peran_lapor($admin_role)); ?></span>
        </span>
      </span>

      <a href="../index.php" title="Kembali ke Portal Aplikasi" class="w-10 h-10 rounded-xl glass glass-hover flex items-center justify-center shrink-0">
        <i data-lucide="layout-grid" class="w-[18px] h-[18px]" style="color: <?php echo $APP['aksen']; ?>"></i>
      </a>
      <a href="logout.php" title="Keluar (Logout)" class="w-10 h-10 rounded-xl flex items-center justify-center bg-rose-50 border border-rose-200 text-rose-600 hover:bg-rose-100 transition shrink-0">
        <i data-lucide="log-out" class="w-[18px] h-[18px]"></i>
      </a>
    </div>
  </header>

  <main class="flex-1 px-4 sm:px-6 py-6 w-full max-w-7xl mx-auto">

  <?php if ($flash_ok !== ''): ?>
  <div class="fade-in mb-5 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-emerald-800 leading-snug"><?php echo $flash_ok; ?></p>
  </div>
  <?php endif; ?>
  <?php if ($flash_err !== ''): ?>
  <div class="fade-in mb-5 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-rose-800 leading-snug"><?php echo $flash_err; ?></p>
  </div>
  <?php endif; ?>

<script>
/* ---------- Tanggal di topbar ---------- */
(function () {
  var el = document.getElementById('tanggal-topbar');
  if (el) { el.textContent = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }); }
})();
if (window.lucide) { lucide.createIcons(); }

/* ---------- Switcher ukuran tampilan (kecil/sedang/besar) ---------- */
(function () {
  var tombol = document.querySelectorAll('.ukuran-switch button');
  function tandai(u) {
    tombol.forEach(function (b) { b.classList.toggle('ukuran-aktif', b.getAttribute('data-u') === u); });
  }
  function gantiUkuran(u) {
    document.documentElement.setAttribute('data-ukuran', u);
    try { localStorage.setItem('ukuran-tampilan', u); } catch (e) {}
    tandai(u);
    if (typeof pesanToast === 'function') {
      pesanToast(u === 'kecil' ? 'Tampilan kecil (imut) aktif.' : (u === 'besar' ? 'Tampilan besar aktif.' : 'Tampilan sedang aktif.'), 'ok');
    }
  }
  tombol.forEach(function (b) {
    b.addEventListener('click', function () { gantiUkuran(b.getAttribute('data-u')); });
  });
  tandai(document.documentElement.getAttribute('data-ukuran') || 'sedang');
})();
</script>
