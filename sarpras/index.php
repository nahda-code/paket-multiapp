<?php
/* ============================================================
 * E-SARPRAS - index.php (HALAMAN PUBLIK / KATALOG)
 * Katalog inventaris sekolah yang bisa dilihat siapa pun TANPA
 * LOGIN (hanya baca). Pencarian + filter ruangan/kondisi/status
 * diproses di server (GET). Tombol "Lapor Kerusakan" mengarah ke
 * lapor.php; link kecil menuju panel admin.
 * Tema: pastel terang dengan aksen cyan (#06B6D4) aplikasi ini.
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

$nama_sekolah = get_setting('nama_sekolah', 'Sekolah Nusantara');
$aksen        = $APP['aksen'];

/* ---------- Filter GET ---------- */
$DAFTAR_KONDISI = array('Baik', 'Rusak Ringan', 'Rusak Berat');
$f_q       = isset($_GET['q']) ? trim($_GET['q']) : '';
$f_ruangan = isset($_GET['ruangan']) ? (int) $_GET['ruangan'] : 0;
$f_kondisi = isset($_GET['kondisi']) ? trim($_GET['kondisi']) : '';
$f_status  = isset($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($f_status, array('Tersedia', 'Dipinjam'), true)) { $f_status = ''; }
if (!in_array($f_kondisi, $DAFTAR_KONDISI, true)) { $f_kondisi = ''; }

/* ---------- Query katalog (server-side, read-only) ---------- */
$cond  = '';
$types = '';
$params = array();
if ($f_q !== '') {
    $cond .= " AND (i.nama_barang LIKE ? OR i.kode_barang LIKE ?)";
    $like = '%' . $f_q . '%';
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}
if ($f_ruangan > 0) { $cond .= " AND i.ruangan_id = ?"; $types .= 'i'; $params[] = $f_ruangan; }
if ($f_kondisi !== '') { $cond .= " AND i.kondisi = ?"; $types .= 's'; $params[] = $f_kondisi; }
if ($f_status !== '') { $cond .= " AND i.status = ?"; $types .= 's'; $params[] = $f_status; }

$stmt = mysqli_prepare($koneksi,
    "SELECT i.id, i.kode_barang, i.nama_barang, i.kategori, i.status, i.kondisi, i.bisa_dipinjam,
            r.kode AS kode_ruangan, r.nama AS nama_ruangan
     FROM items i
     LEFT JOIN ruangan r ON r.id = i.ruangan_id
     WHERE 1=1" . $cond . "
     ORDER BY i.nama_barang ASC");
if (count($params) > 0) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$res_i = mysqli_stmt_get_result($stmt);
$daftar_barang = array();
$total_tersedia = 0;
$total_dipinjam = 0;
while ($row = mysqli_fetch_assoc($res_i)) {
    $daftar_barang[] = $row;
    if ($row['status'] === 'Tersedia') { $total_tersedia++; } else { $total_dipinjam++; }
}
$total_barang = count($daftar_barang);

/* ---------- Opsi filter ---------- */
$res_r = mysqli_query($koneksi, "SELECT id, kode, nama FROM ruangan ORDER BY nama ASC");
$opsi_ruangan = array();
while ($row = mysqli_fetch_assoc($res_r)) { $opsi_ruangan[] = $row; }

function badge_status_publik($status) {
    if ($status === 'Tersedia') {
        return '<span class="badge badge-ok"><span class="w-1.5 h-1.5 rounded-full animate-pulse" style="background:currentColor"></span>Tersedia</span>';
    }
    return '<span class="badge badge-warn"><span class="w-1.5 h-1.5 rounded-full" style="background:currentColor"></span>Dipinjam</span>';
}

function badge_kondisi_publik($kondisi) {
    $kondisi = ($kondisi === '' || $kondisi === null) ? 'Baik' : $kondisi;
    if ($kondisi === 'Baik') {
        return '<span class="badge badge-ok">Baik</span>';
    }
    if ($kondisi === 'Rusak Ringan') {
        return '<span class="badge badge-warn">Rusak Ringan</span>';
    }
    if ($kondisi === 'Rusak Berat') {
        return '<span class="badge badge-bad">Rusak Berat</span>';
    }
    return '<span class="badge badge-abu">' . htmlspecialchars((string) $kondisi) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Katalog Inventaris - <?php echo htmlspecialchars($nama_sekolah); ?> | E-SARPRAS</title>

<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body {
    font-family: 'Plus Jakarta Sans', sans-serif;
    background: linear-gradient(180deg, #f6fbfd 0%, #eef6f9 100%);
    color: #164e63; min-height: 100vh; overflow-x: hidden;
  }
  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1000px 620px at 85% -10%, rgba(6,182,212,.18), transparent 60%),
      radial-gradient(820px 520px at -10% 32%, rgba(45,212,191,.12), transparent 55%),
      radial-gradient(900px 620px at 50% 112%, rgba(103,232,249,.14), transparent 55%),
      linear-gradient(180deg, #f6fbfd 0%, #eef6f9 100%);
  }
  .blob { position: fixed; border-radius: 9999px; filter: blur(110px); opacity: .30; z-index: -1; pointer-events: none; animation: float 14s ease-in-out infinite alternate; }
  @keyframes float { from { transform: translateY(-20px); } to { transform: translateY(24px); } }
  .glass {
    background: rgba(255,255,255,.74);
    backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 10px 34px -18px rgba(6,182,212,.30);
  }
  .glass-hover { transition: transform .25s ease, background .25s ease, box-shadow .25s ease; }
  .glass-hover:hover { transform: translateY(-3px); background: rgba(255,255,255,.95); box-shadow: 0 20px 46px -18px rgba(6,182,212,.35); }
  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #06B6D4 0%, #0891B2 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(6,182,212,.45);
    transition: transform .2s ease, filter .2s ease;
  }
  .btn-glossy:hover { transform: translateY(-1px); filter: brightness(1.06); }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .badge-ok   { color: #047857; background: rgba(16,185,129,.12); border-color: rgba(5,150,105,.35); }
  .badge-warn { color: #b45309; background: rgba(245,158,11,.14); border-color: rgba(217,119,6,.35); }
  .badge-bad  { color: #be123c; background: rgba(244,63,94,.12);  border-color: rgba(225,29,72,.35); }
  .badge-abu  { color: #475569; background: rgba(148,163,184,.12); border-color: rgba(148,163,184,.40); }
  .chip {
    display: inline-flex; align-items: center; gap: 7px;
    padding: 8px 16px; border-radius: 9999px; font-size: 12px; font-weight: 800;
    border: 1px solid #d7e8ee; background: rgba(255,255,255,.85); color: #475569;
    cursor: pointer; transition: all .2s ease; white-space: nowrap;
  }
  .chip:hover { color: #0f172a; }
  .chip-aktif {
    background: linear-gradient(180deg, rgba(255,255,255,.25) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #06B6D4, #0891B2);
    color: #fff; border-color: transparent; box-shadow: 0 8px 22px -6px rgba(6,182,212,.45);
  }
  .judul-gradien {
    background: linear-gradient(100deg, #06B6D4 10%, #0EA5E9 45%, #14B8A6 90%);
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }
  .fade-in { animation: fadein .35s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  .kode-mono { font-family: 'Courier New', monospace; letter-spacing: 1.5px; }
  input:focus, select:focus { outline: none; }
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(6,182,212,.35); border-radius: 8px; }
  ::-webkit-scrollbar-track { background: transparent; }
  select option { color: #164e63; background: #ffffff; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-ambient"></div>
<div class="blob w-[420px] h-[420px] bg-cyan-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[380px] h-[380px] bg-teal-300 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>

<!-- ================= NAVBAR ================= -->
<header class="max-w-7xl mx-auto px-4 sm:px-6 pt-6 flex flex-wrap items-center justify-between gap-4">
  <div class="flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl btn-glossy flex items-center justify-center shrink-0">
      <i data-lucide="boxes" class="w-6 h-6 text-white"></i>
    </div>
    <div>
      <h1 class="text-lg sm:text-xl font-extrabold tracking-wide">E-SARPRAS</h1>
      <p class="text-[11px] sm:text-xs font-medium text-slate-500"><?php echo htmlspecialchars($nama_sekolah); ?></p>
    </div>
  </div>
  <div class="flex items-center gap-2.5">
    <a href="lapor.php" class="btn-glossy rounded-xl px-4 h-11 flex items-center gap-2 text-xs font-extrabold">
      <i data-lucide="wrench" class="w-4 h-4"></i> Lapor Kerusakan
    </a>
    <a href="admin/" class="glass rounded-xl px-4 h-11 flex items-center gap-2 text-xs font-extrabold text-slate-600 hover:text-slate-800 transition">
      <i data-lucide="lock-keyhole" class="w-4 h-4"></i> Login Petugas
    </a>
  </div>
</header>

<main class="max-w-7xl mx-auto px-4 sm:px-6 pb-12">

  <!-- ================= HERO ================= -->
  <section class="mt-8 sm:mt-12 text-center fade-in">
    <span class="badge badge-ok mx-auto">
      <span class="w-1.5 h-1.5 rounded-full animate-pulse" style="background:currentColor"></span>
      Data ketersediaan barang langsung dari sistem inventaris
    </span>
    <h2 class="mt-4 text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight text-slate-800">
      Katalog <span class="judul-gradien">Inventaris</span> Sekolah
    </h2>
    <p class="mt-3 text-sm sm:text-base max-w-2xl mx-auto leading-relaxed text-slate-500">
      Cek nama, kode, lokasi, dan ketersediaan barang milik sekolah di bawah ini.
      Halaman ini hanya untuk melihat data &mdash; transaksi dilayani petugas sarpras.
    </p>

    <!-- Kartu statistik -->
    <div class="grid grid-cols-3 gap-3 sm:gap-4 max-w-2xl mx-auto mt-7">
      <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl mx-auto flex items-center justify-center border bg-cyan-500/15 border-cyan-400/30">
          <i data-lucide="package" class="w-5 h-5 text-cyan-600"></i>
        </div>
        <p class="text-2xl sm:text-3xl font-extrabold tabular-nums mt-2.5 text-slate-800"><?php echo $total_barang; ?></p>
        <p class="text-[10px] sm:text-xs font-semibold mt-1 text-slate-400">Barang (sesuai filter)</p>
      </div>
      <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl mx-auto flex items-center justify-center border badge-ok">
          <i data-lucide="circle-check" class="w-5 h-5"></i>
        </div>
        <p class="text-2xl sm:text-3xl font-extrabold tabular-nums mt-2.5 text-slate-800"><?php echo $total_tersedia; ?></p>
        <p class="text-[10px] sm:text-xs font-semibold mt-1 text-slate-400">Tersedia</p>
      </div>
      <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
        <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-xl mx-auto flex items-center justify-center border badge-warn">
          <i data-lucide="hourglass" class="w-5 h-5"></i>
        </div>
        <p class="text-2xl sm:text-3xl font-extrabold tabular-nums mt-2.5 text-slate-800"><?php echo $total_dipinjam; ?></p>
        <p class="text-[10px] sm:text-xs font-semibold mt-1 text-slate-400">Dipinjam</p>
      </div>
    </div>

    <div class="glass rounded-2xl px-5 py-4 max-w-2xl mx-auto mt-6 flex items-start gap-3 text-left">
      <i data-lucide="info" class="w-5 h-5 shrink-0 mt-0.5 text-teal-600"></i>
      <p class="text-xs sm:text-[13px] leading-relaxed font-medium text-slate-500">
        <b class="text-slate-800">Ingin meminjam barang?</b> Layanan peminjaman dan pengembalian dilayani langsung oleh petugas di
        ruang Sarpras sekolah (kartu &amp; barang dipindai oleh petugas). Menemukan barang rusak? Gunakan tombol
        <b class="text-slate-800">Lapor Kerusakan</b> di atas.
      </p>
    </div>
  </section>

  <!-- ================= TOOLBAR PENCARIAN ================= -->
  <section class="mt-10">
    <form method="GET" action="index.php" class="glass rounded-2xl p-3 sm:p-4 flex flex-wrap items-center gap-3">
      <div class="relative flex-1 min-w-[220px]">
        <i data-lucide="search" class="w-[18px] h-[18px] absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input name="q" type="text" value="<?php echo htmlspecialchars($f_q); ?>" placeholder="Cari nama barang / kode INV..."
               class="w-full h-11 pl-11 pr-4 rounded-xl border border-slate-200 bg-white/90 text-sm text-slate-800 placeholder-slate-400 focus:border-cyan-400/70 focus:ring-4 focus:ring-cyan-500/15 transition-all" />
      </div>
      <select name="ruangan" class="h-11 px-3 rounded-xl border border-slate-200 bg-white/90 text-xs font-bold text-slate-700 cursor-pointer">
        <option value="0">Semua Ruangan</option>
        <?php foreach ($opsi_ruangan as $r): ?>
        <option value="<?php echo (int) $r['id']; ?>" <?php echo $f_ruangan === (int) $r['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($r['kode'] . ' - ' . $r['nama']); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="kondisi" class="h-11 px-3 rounded-xl border border-slate-200 bg-white/90 text-xs font-bold text-slate-700 cursor-pointer">
        <option value="">Semua Kondisi</option>
        <?php foreach (array('Baik', 'Rusak Ringan', 'Rusak Berat') as $k): ?>
        <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $f_kondisi === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($k); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="status" class="h-11 px-3 rounded-xl border border-slate-200 bg-white/90 text-xs font-bold text-slate-700 cursor-pointer">
        <option value="">Semua Status</option>
        <option value="Tersedia" <?php echo $f_status === 'Tersedia' ? 'selected' : ''; ?>>Tersedia</option>
        <option value="Dipinjam" <?php echo $f_status === 'Dipinjam' ? 'selected' : ''; ?>>Dipinjam</option>
      </select>
      <button type="submit" class="h-11 px-5 rounded-xl btn-glossy text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="filter" class="w-4 h-4"></i> Cari
      </button>
      <a href="index.php" class="chip">Reset</a>
    </form>
  </section>

  <!-- ================= GRID KATALOG ================= -->
  <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 mt-6">
    <?php foreach ($daftar_barang as $it): ?>
    <div class="glass glass-hover rounded-2xl p-5 fade-in">
      <div class="flex items-start justify-between gap-2">
        <div class="w-11 h-11 rounded-xl border flex items-center justify-center shrink-0 bg-cyan-500/15 border-cyan-400/30">
          <i data-lucide="package" class="w-5 h-5 text-teal-600"></i>
        </div>
        <?php echo badge_status_publik($it['status']); ?>
      </div>
      <p class="font-extrabold text-[15px] mt-3.5 leading-snug text-slate-800"><?php echo htmlspecialchars($it['nama_barang']); ?></p>
      <p class="kode-mono text-[11px] font-bold mt-1 text-cyan-700"><?php echo htmlspecialchars($it['kode_barang']); ?></p>
      <div class="flex flex-wrap gap-1.5 mt-2.5">
        <span class="badge badge-abu"><?php echo htmlspecialchars($it['kategori']); ?></span>
        <?php if ((int) $it['bisa_dipinjam'] === 1): ?>
        <span class="badge badge-ok">boleh dipinjam</span>
        <?php endif; ?>
      </div>
      <p class="text-xs mt-2.5 flex items-center gap-1.5 font-medium text-slate-500">
        <i data-lucide="map-pin" class="w-3.5 h-3.5"></i>
        <?php echo htmlspecialchars($it['nama_ruangan'] ? $it['kode_ruangan'] . ' - ' . $it['nama_ruangan'] : 'Lokasi belum diatur'); ?>
      </p>
      <div class="mt-2.5"><?php echo badge_kondisi_publik($it['kondisi']); ?></div>
    </div>
    <?php endforeach; ?>
    <?php if ($total_barang === 0): ?>
    <div class="col-span-full text-center py-14 glass rounded-2xl">
      <i data-lucide="search-x" class="w-9 h-9 text-slate-300 mx-auto"></i>
      <p class="text-sm text-slate-400 font-semibold mt-3">Tidak ada barang yang cocok dengan pencarian / filter.</p>
    </div>
    <?php endif; ?>
  </section>
</main>

<!-- ================= FOOTER ================= -->
<footer class="border-t py-6" style="border-color:rgba(214,235,242,.9)">
  <div class="max-w-7xl mx-auto px-4 sm:px-6 flex flex-wrap items-center justify-between gap-3">
    <p class="text-[11px] font-medium flex items-center gap-1.5 text-slate-400">
      <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
      E-SARPRAS &bull; Sistem Inventaris, Peminjaman &amp; Layanan Lab Sekolah
    </p>
    <p class="text-[11px] font-medium text-slate-400">
      &copy; <?php echo date('Y'); ?> &bull; Transaksi hanya dilayani petugas via
      <a href="admin/" class="font-bold hover:underline text-cyan-700">halaman admin</a>
    </p>
  </div>
</footer>

<script>
if (window.lucide) { lucide.createIcons(); }
</script>
</body>
</html>
