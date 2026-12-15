<?php
/* ============================================================
 * E-Perpustakaan - opac.php
 * KATALOG PUBLIK (OPAC - Online Public Access Catalog):
 *   - Tanpa login. Layout mandiri glass pastel amber.
 *   - Kotak cari (judul / penulis / kategori) + filter kategori
 *     (dropdown DISTINCT) + filter tipe (Fisik / E-Book).
 *   - Grid kartu buku: sampul / kotak gradien amber, chip kategori
 *     + rak, badge tipe, badge ketersediaan eksemplar, tombol
 *     Baca Online (E-Book) dan Detail (modal sinopsis + ISBN +
 *     daftar eksemplar tersedia).
 *   - Pagination sederhana (24 buku per halaman, GET hal=).
 *   - Kartu info: arahan ke Layanan Mandiri & login admin.
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

$perHal = 24;

/* ---------- Filter (GET) ---------- */
$q        = isset($_GET['q']) ? trim($_GET['q']) : '';
$fKategori = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$fTipe     = isset($_GET['tipe']) && in_array($_GET['tipe'], array('Fisik', 'E-Book'), true) ? $_GET['tipe'] : '';
$hal       = isset($_GET['hal']) ? (int) $_GET['hal'] : 1;
if ($hal < 1) { $hal = 1; }

/* ---------- Daftar kategori (dropdown) ---------- */
$daftarKategori = array();
$resK = mysqli_query($koneksi,
    "SELECT DISTINCT kategori FROM perpus_buku
     WHERE kategori IS NOT NULL AND kategori <> ''
     ORDER BY kategori ASC");
if ($resK) { while ($r = mysqli_fetch_assoc($resK)) { $daftarKategori[] = $r['kategori']; } }

/* ---------- Bangun WHERE ---------- */
$sqlWhere = "WHERE 1=1";
if ($q !== '') {
    $sqlWhere .= " AND (b.judul LIKE ? OR b.penulis LIKE ? OR b.kategori LIKE ? OR b.penerbit LIKE ?)";
}
if ($fKategori !== '') {
    $sqlWhere .= " AND b.kategori = ?";
}
if ($fTipe !== '') {
    $sqlWhere .= " AND b.tipe = ?";
}

/* Bind parameter filter sesuai kombinasi (jumlah placeholder selalu cocok) */
function bind_filter_buku($stmt) {
    global $q, $fKategori, $fTipe;
    if ($q !== '') {
        $kata = '%' . $q . '%';
        if ($fKategori !== '' && $fTipe !== '') {
            mysqli_stmt_bind_param($stmt, 'ssssss', $kata, $kata, $kata, $kata, $fKategori, $fTipe);
        } elseif ($fKategori !== '') {
            mysqli_stmt_bind_param($stmt, 'sssss', $kata, $kata, $kata, $kata, $fKategori);
        } elseif ($fTipe !== '') {
            mysqli_stmt_bind_param($stmt, 'sssss', $kata, $kata, $kata, $kata, $fTipe);
        } else {
            mysqli_stmt_bind_param($stmt, 'ssss', $kata, $kata, $kata, $kata);
        }
    } elseif ($fKategori !== '' && $fTipe !== '') {
        mysqli_stmt_bind_param($stmt, 'ss', $fKategori, $fTipe);
    } elseif ($fKategori !== '') {
        mysqli_stmt_bind_param($stmt, 's', $fKategori);
    } elseif ($fTipe !== '') {
        mysqli_stmt_bind_param($stmt, 's', $fTipe);
    }
}

/* ---------- Hitung total ---------- */
$stmtC = mysqli_prepare($koneksi,
    "SELECT COUNT(*) AS c
     FROM perpus_buku b
     $sqlWhere");
bind_filter_buku($stmtC);
mysqli_stmt_execute($stmtC);
$total = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmtC))['c'];

$jmlHlm = max(1, (int) ceil($total / $perHal));
if ($hal > $jmlHlm) { $hal = $jmlHlm; }
$offset = ($hal - 1) * $perHal;

/* ---------- Daftar buku halaman ini ---------- */
$sqlBuku =
    "SELECT b.id, b.judul, b.penulis, b.penerbit, b.tahun, b.isbn, b.kategori, b.rak,
            b.sampul, b.tipe, b.file_ebook, b.sinopsis,
        (SELECT COUNT(*) FROM perpus_eksemplar e WHERE e.buku_id = b.id AND e.status = 'Tersedia') AS jml_tersedia,
        (SELECT COUNT(*) FROM perpus_eksemplar e WHERE e.buku_id = b.id) AS jml_eks
     FROM perpus_buku b
     $sqlWhere
     ORDER BY b.judul ASC
     LIMIT $perHal OFFSET $offset";
$stmtB = mysqli_prepare($koneksi, $sqlBuku);
bind_filter_buku($stmtB);
mysqli_stmt_execute($stmtB);
$daftarBuku = mysqli_fetch_all(mysqli_stmt_get_result($stmtB), MYSQLI_ASSOC);

/* ---------- Daftar kode eksemplar tersedia (untuk modal detail) ---------- */
$eksemplarPerBuku = array();
if (count($daftarBuku) > 0) {
    $ids = array();
    foreach ($daftarBuku as $b) { $ids[] = (int) $b['id']; }
    $idIn = implode(',', $ids);
    $resE = mysqli_query($koneksi,
        "SELECT buku_id, kode FROM perpus_eksemplar
         WHERE buku_id IN ($idIn) AND status = 'Tersedia'
         ORDER BY kode ASC");
    if ($resE) {
        while ($r = mysqli_fetch_assoc($resE)) {
            $eksemplarPerBuku[(int) $r['buku_id']][] = $r['kode'];
        }
    }
}

/* ---------- URL pagination (pertahankan filter) ---------- */
function url_halaman($hal) {
    global $q, $fKategori, $fTipe;
    $param = array();
    if ($q !== '')        { $param['q'] = $q; }
    if ($fKategori !== ''){ $param['kategori'] = $fKategori; }
    if ($fTipe !== '')    { $param['tipe'] = $fTipe; }
    if ($hal > 1)         { $param['hal'] = $hal; }
    return 'opac.php' . (count($param) > 0 ? '?' . http_build_query($param) : '');
}

$namaSekolah = get_setting('nama_sekolah', 'Sekolah Nusantara');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>OPAC - Perpustakaan <?php echo htmlspecialchars($namaSekolah); ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<script>tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f3f5fb; color: #1e293b; min-height: 100vh; }

  /* ---------- Latar pastel lembut (glossy soft-light, aksen amber) ---------- */
  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1000px 620px at 85% -10%, rgba(245,158,11,.18), transparent 60%),
      radial-gradient(820px 520px at -10% 32%, rgba(139,124,248,.10), transparent 55%),
      radial-gradient(900px 620px at 50% 112%, rgba(16,185,129,.10), transparent 55%),
      linear-gradient(180deg, #f8f9fe 0%, #f6f1e7 100%);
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
  .glass-hover:hover { transform: translateY(-2px); background: rgba(255,255,255,.95); box-shadow: 0 20px 46px -18px rgba(245,158,11,.30); }

  /* ---------- Tombol glossy amber ---------- */
  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #F59E0B 0%, #D97706 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(245,158,11,.45);
    transition: transform .2s ease, filter .2s ease, box-shadow .2s ease;
  }
  .btn-glossy:hover { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:active { transform: translateY(0) scale(.985); }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .chip { display: inline-flex; align-items: center; gap: 5px; font-size: 10px; font-weight: 800; padding: 3px 9px; border-radius: 9999px; background: rgba(245,158,11,.10); border: 1px solid rgba(245,158,11,.30); color: #b45309; }
  .inp {
    width: 100%; height: 46px; padding: 0 14px; border-radius: 14px;
    background: rgba(255,255,255,.92); border: 1px solid #dbe2ec;
    color: #1e293b; font-size: 13.5px; font-weight: 600;
    transition: border .15s ease, box-shadow .15s ease;
  }
  .inp:focus { outline: none; border-color: rgba(245,158,11,.75); box-shadow: 0 0 0 4px rgba(245,158,11,.14); }
  .lbl { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.45); border-radius: 8px; }
  ::-webkit-scrollbar-track { background: transparent; }

  /* ---------- MODAL detail buku ---------- */
  .modal-overlay {
    position: fixed; inset: 0; z-index: 70;
    background: rgba(15,23,42,.45); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
    display: flex; align-items: center; justify-content: center; padding: 16px;
    opacity: 0; pointer-events: none; transition: opacity .22s ease;
  }
  .modal-overlay.terbuka { opacity: 1; pointer-events: auto; }
  .modal-kartu {
    width: 100%; max-width: 560px; max-height: 88vh; overflow-y: auto;
    background: rgba(255,255,255,.98);
    border: 1px solid #e2e8f0; border-radius: 20px; color: #1e293b;
    box-shadow: 0 30px 90px -12px rgba(15,23,42,.40);
    transform: translateY(14px) scale(.97); transition: transform .22s ease;
  }
  .modal-overlay.terbuka .modal-kartu { transform: translateY(0) scale(1); }
  .modal-kartu .modal-kepala {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    padding: 16px 20px; border-bottom: 1px solid #e8edf5;
    position: sticky; top: 0; background: rgba(255,255,255,.92); backdrop-filter: blur(8px);
    z-index: 1;
  }
  .modal-kartu .modal-isi { padding: 20px; }
  .modal-tutup {
    width: 32px; height: 32px; border-radius: 10px; border: 1px solid #e2e8f0;
    background: #f1f5f9; color: #64748b;
    display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all .15s ease;
  }
  .modal-tutup:hover { background: #e2e8f0; color: #1e293b; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-ambient"></div>
<div class="blob w-[420px] h-[420px] bg-amber-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[360px] h-[360px] bg-orange-200 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>

<!-- ================= HEADER ================= -->
<header class="glass border-b border-white/60 sticky top-0 z-40">
  <div class="max-w-6xl mx-auto px-4 sm:px-6 py-3.5 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <?php $identOpac = identitas_sekolah(); ?>
      <?php if ($identOpac['sekolah_logo'] !== ''): ?>
      <img src="<?php echo e($identOpac['sekolah_logo']); ?>" alt="Logo sekolah" class="w-11 h-11 rounded-xl object-contain shrink-0 bg-white border border-amber-200 p-0.5">
      <?php else: ?>
      <div class="w-11 h-11 rounded-xl btn-glossy flex items-center justify-center shrink-0">
        <i data-lucide="library" class="w-6 h-6 text-white"></i>
      </div>
      <?php endif; ?>
      <div class="min-w-0">
        <h1 class="text-base sm:text-lg font-extrabold tracking-wide leading-tight text-slate-800 truncate">
          OPAC &mdash; Perpustakaan <?php echo htmlspecialchars($namaSekolah); ?>
        </h1>
        <p class="text-[10px] text-slate-500 font-semibold">Katalog daring publik &bull; cari koleksi &amp; baca E-Book tanpa login</p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <a href="mandiri.php" class="rounded-xl px-3 py-2 text-[11px] font-bold bg-amber-50 border border-amber-200 text-amber-700 flex items-center gap-1.5 hover:bg-amber-100 transition">
        <i data-lucide="smartphone" class="w-3.5 h-3.5"></i><span class="hidden sm:inline">Layanan Mandiri</span>
      </a>
      <a href="admin/login.php" class="rounded-xl px-3 py-2 text-[11px] font-bold glass glass-hover text-slate-700 flex items-center gap-1.5">
        <i data-lucide="log-in" class="w-3.5 h-3.5"></i><span class="hidden sm:inline">Login Pustakawan</span>
      </a>
    </div>
  </div>
</header>

<main class="max-w-6xl mx-auto px-4 sm:px-6 py-6">

  <!-- ================= PENCARIAN + FILTER ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 mb-6">
    <form method="GET" action="opac.php" class="grid grid-cols-1 sm:grid-cols-12 gap-3">
      <div class="sm:col-span-6">
        <label class="lbl">Cari Koleksi</label>
        <div class="relative">
          <i data-lucide="search" class="w-4.5 h-4.5 w-[18px] h-[18px] absolute left-4 top-1/2 -translate-y-1/2 text-amber-500"></i>
          <input type="text" name="q" value="<?php echo e($q); ?>" placeholder="judul, penulis, kategori, atau penerbit..."
                 class="inp pl-11" />
        </div>
      </div>
      <div class="sm:col-span-3">
        <label class="lbl">Kategori</label>
        <select name="kategori" class="inp">
          <option value="">Semua Kategori</option>
          <?php foreach ($daftarKategori as $k): ?>
          <option value="<?php echo e($k); ?>" <?php echo $fKategori === $k ? 'selected' : ''; ?>><?php echo e($k); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="sm:col-span-2">
        <label class="lbl">Tipe</label>
        <select name="tipe" class="inp">
          <option value="">Semua Tipe</option>
          <option value="Fisik" <?php echo $fTipe === 'Fisik' ? 'selected' : ''; ?>>Buku Fisik</option>
          <option value="E-Book" <?php echo $fTipe === 'E-Book' ? 'selected' : ''; ?>>E-Book</option>
        </select>
      </div>
      <div class="sm:col-span-1 flex items-end">
        <button type="submit" class="w-full h-[46px] btn-glossy rounded-2xl text-sm font-extrabold flex items-center justify-center" title="Cari">
          <i data-lucide="search" class="w-4 h-4"></i>
        </button>
      </div>
    </form>
    <?php if ($q !== '' || $fKategori !== '' || $fTipe !== ''): ?>
    <div class="mt-3 flex flex-wrap items-center gap-2">
      <span class="text-[11px] font-bold text-slate-500">Filter aktif:</span>
      <?php if ($q !== ''): ?>
      <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10">Kata: <?php echo e($q); ?></span>
      <?php endif; ?>
      <?php if ($fKategori !== ''): ?>
      <span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10">Kategori: <?php echo e($fKategori); ?></span>
      <?php endif; ?>
      <?php if ($fTipe !== ''): ?>
      <span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10">Tipe: <?php echo e($fTipe); ?></span>
      <?php endif; ?>
      <a href="opac.php" class="text-[11px] font-extrabold text-rose-500 hover:text-rose-600 inline-flex items-center gap-1">
        <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Hapus semua filter
      </a>
    </div>
    <?php endif; ?>
  </div>

  <!-- ================= INFO HASIL ================= -->
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4 px-1">
    <p class="text-sm font-bold text-slate-600">
      <?php if ($total === 0): ?>
      Tidak ada koleksi yang cocok.
      <?php else: ?>
      Ditemukan <span class="text-amber-600 font-extrabold"><?php echo $total; ?></span> koleksi
      <?php endif; ?>
      <span class="text-slate-400 font-semibold text-xs">&bull; halaman <?php echo $hal; ?> dari <?php echo $jmlHlm; ?></span>
    </p>
  </div>

  <!-- ================= GRID KARTU BUKU ================= -->
  <?php if (count($daftarBuku) === 0): ?>
  <div class="glass rounded-2xl px-6 py-14 text-center">
    <i data-lucide="book-x" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-base font-extrabold text-slate-500 mt-3">Koleksi tidak ditemukan</p>
    <p class="text-xs text-slate-400 font-medium mt-1">Coba kata kunci lain, atau hapus filter pencarian.</p>
  </div>
  <?php else: ?>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
    <?php foreach ($daftarBuku as $b):
        $tersedia = (int) $b['jml_tersedia'];
        $ebook    = ($b['tipe'] === 'E-Book');
    ?>
    <div class="glass glass-hover rounded-2xl p-4 flex flex-col">
      <!-- Sampul -->
      <?php if ($b['sampul'] !== null && $b['sampul'] !== ''): ?>
      <img src="<?php echo e($b['sampul']); ?>" alt="Sampul <?php echo e($b['judul']); ?>"
           class="w-full h-44 object-cover rounded-xl border border-white/70 mb-3" loading="lazy" />
      <?php else: ?>
      <div class="w-full h-44 rounded-xl mb-3 flex items-center justify-center border border-amber-400/30"
           style="background: linear-gradient(135deg, rgba(245,158,11,.22) 0%, rgba(217,119,6,.14) 55%, rgba(251,191,36,.20) 100%);">
        <i data-lucide="book" class="w-12 h-12 text-amber-500"></i>
      </div>
      <?php endif; ?>

      <!-- Judul + penulis -->
      <h3 class="font-extrabold text-slate-800 leading-snug text-sm" title="<?php echo e($b['judul']); ?>"><?php echo e($b['judul']); ?></h3>
      <p class="text-[11px] text-slate-500 font-semibold mt-0.5">
        <?php echo ($b['penulis'] !== null && $b['penulis'] !== '') ? e($b['penulis']) : 'Tanpa penulis'; ?>
        <?php echo ($b['tahun'] !== null && $b['tahun'] !== '') ? ' &bull; ' . e($b['tahun']) : ''; ?>
      </p>

      <!-- Chip kategori + rak -->
      <div class="flex flex-wrap gap-1.5 mt-2">
        <?php if ($b['kategori'] !== null && $b['kategori'] !== ''): ?>
        <span class="chip"><i data-lucide="tag" class="w-3 h-3"></i> <?php echo e($b['kategori']); ?></span>
        <?php endif; ?>
        <?php if ($b['rak'] !== null && $b['rak'] !== '' && $b['rak'] !== '-'): ?>
        <span class="chip" style="background: rgba(139,124,248,.10); border-color: rgba(139,124,248,.30); color: #6d5ef2;"><i data-lucide="map-pin" class="w-3 h-3"></i> Rak <?php echo e($b['rak']); ?></span>
        <?php endif; ?>
      </div>

      <!-- Badge tipe + ketersediaan -->
      <div class="flex flex-wrap items-center gap-1.5 mt-3">
        <?php if ($ebook): ?>
        <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><i data-lucide="tablet" class="w-3 h-3"></i> E-Book</span>
        <?php else: ?>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><i data-lucide="book" class="w-3 h-3"></i> Fisik</span>
        <?php endif; ?>
        <?php if ($ebook): ?>
        <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><i data-lucide="wifi" class="w-3 h-3"></i> Akses Online</span>
        <?php elseif ($tersedia > 0): ?>
        <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span> Tersedia <?php echo $tersedia; ?></span>
        <?php else: ?>
        <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span> Sedang dipinjam semua</span>
        <?php endif; ?>
      </div>

      <!-- Aksi -->
      <div class="mt-auto pt-3 flex gap-2">
        <?php if ($ebook && $b['file_ebook'] !== null && $b['file_ebook'] !== ''): ?>
        <a href="<?php echo e($b['file_ebook']); ?>" target="_blank" rel="noopener"
           class="flex-1 h-9 btn-glossy rounded-xl text-[11px] font-extrabold flex items-center justify-center gap-1.5">
          <i data-lucide="book-open" class="w-3.5 h-3.5"></i> Baca Online
        </a>
        <?php else: ?>
        <button type="button" onclick='bukaDetail(<?php echo json_encode(array(
            'judul' => $b['judul'], 'penulis' => (string) $b['penulis'], 'penerbit' => (string) $b['penerbit'],
            'tahun' => (string) $b['tahun'], 'isbn' => (string) $b['isbn'], 'kategori' => (string) $b['kategori'],
            'rak' => (string) $b['rak'], 'sinopsis' => (string) $b['sinopsis'],
            'tersedia' => $tersedia, 'total' => (int) $b['jml_eks'],
            'eksemplar' => isset($eksemplarPerBuku[(int) $b['id']]) ? $eksemplarPerBuku[(int) $b['id']] : array(),
        ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="flex-1 h-9 rounded-xl glass glass-hover text-[11px] font-extrabold text-slate-700 flex items-center justify-center gap-1.5">
          <i data-lucide="info" class="w-3.5 h-3.5"></i> Detail
        </button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- ================= PAGINATION ================= -->
  <?php if ($jmlHlm > 1): ?>
  <div class="mt-6 flex items-center justify-center gap-3">
    <?php if ($hal > 1): ?>
    <a href="<?php echo e(url_halaman($hal - 1)); ?>" class="h-10 px-4 glass glass-hover rounded-xl text-xs font-extrabold text-slate-700 inline-flex items-center gap-1.5">
      <i data-lucide="chevron-left" class="w-4 h-4"></i> Sebelumnya
    </a>
    <?php endif; ?>
    <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10">Halaman <?php echo $hal; ?> / <?php echo $jmlHlm; ?></span>
    <?php if ($hal < $jmlHlm): ?>
    <a href="<?php echo e(url_halaman($hal + 1)); ?>" class="h-10 px-4 glass glass-hover rounded-xl text-xs font-extrabold text-slate-700 inline-flex items-center gap-1.5">
      Berikutnya <i data-lucide="chevron-right" class="w-4 h-4"></i>
    </a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- ================= KARTU INFO BAWAH ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 mt-8">
    <div class="flex flex-col sm:flex-row items-center gap-4">
      <div class="w-12 h-12 rounded-xl bg-amber-500/10 border border-amber-400/30 flex items-center justify-center shrink-0">
        <i data-lucide="smartphone" class="w-6 h-6 text-amber-600"></i>
      </div>
      <div class="min-w-0 flex-1 text-center sm:text-left">
        <p class="text-sm font-extrabold text-slate-800">Siswa / guru masuk lewat <span class="text-amber-600">Layanan Mandiri</span> untuk perpanjangan</p>
        <p class="text-[11px] text-slate-500 font-medium mt-0.5 leading-relaxed">
          Login dengan akun siswa untuk melihat pinjaman aktif, mengajukan perpanjangan, membaca riwayat, dan membuka E-Book.
        </p>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <a href="mandiri.php" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-1.5">
          <i data-lucide="smartphone" class="w-3.5 h-3.5"></i> Layanan Mandiri
        </a>
        <a href="admin/login.php" class="h-10 px-4 glass glass-hover rounded-xl text-xs font-bold text-slate-700 inline-flex items-center gap-1.5">
          <i data-lucide="log-in" class="w-3.5 h-3.5"></i> Login Admin
        </a>
      </div>
    </div>
  </div>

  <p class="text-center text-[10px] text-slate-400 font-medium mt-6 mb-2">
    Portal Sekolah &bull; E-Perpustakaan Sekolah &bull; Satu database db_sarpras
  </p>
</main>

<!-- ================= MODAL DETAIL BUKU ================= -->
<div id="modal-detail" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-detail')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="book-open-text" class="w-4 h-4 text-amber-600"></i> Detail Koleksi
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-detail')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi" id="isi-detail"></div>
    <div class="px-5 pb-5">
      <button type="button" onclick="tutupModal('modal-detail')" class="w-full h-11 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Tutup</button>
    </div>
  </div>
</div>

<script>
/* ---------- Helper modal ---------- */
function bukaModal(id) {
  var m = document.getElementById(id);
  if (!m) return;
  m.classList.add('terbuka');
  document.body.style.overflow = 'hidden';
  if (window.lucide) { lucide.createIcons(); }
}
function tutupModal(id) {
  var m = document.getElementById(id);
  if (!m) return;
  m.classList.remove('terbuka');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') {
    document.querySelectorAll('.modal-overlay.terbuka').forEach(function (m) { m.classList.remove('terbuka'); });
    document.body.style.overflow = '';
  }
});

/* ---------- Detail koleksi ---------- */
function escTeks(s) {
  s = String(s == null ? '' : s);
  s = s.split('&').join('&amp;');
  s = s.split('<').join('&lt;');
  s = s.split('>').join('&gt;');
  s = s.split('"').join('&quot;');
  s = s.split("'").join('&#39;');
  return s;
}

function barisDetail(label, nilai) {
  return '<div class="flex items-start justify-between gap-3 text-xs py-1.5 border-b border-dashed border-slate-200 last:border-0">' +
    '<span class="text-slate-400 font-bold shrink-0">' + escTeks(label) + '</span>' +
    '<b class="text-slate-700 text-right">' + (nilai === '' ? '-' : escTeks(nilai)) + '</b></div>';
}

function bukaDetail(d) {
  var eksemplar = d.eksemplar || [];
  var daftarEks = '';
  if (eksemplar.length === 0) {
    daftarEks = '<p class="text-[11px] text-slate-400 font-semibold italic">Tidak ada eksemplar tersedia saat ini.</p>';
  } else {
    daftarEks = '<div class="flex flex-wrap gap-1.5">' + eksemplar.map(function (kode) {
      return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><i data-lucide="copy" class="w-3 h-3"></i> ' + escTeks(kode) + '</span>';
    }).join('') + '</div>';
  }

  document.getElementById('isi-detail').innerHTML =
    '<h4 class="font-extrabold text-base text-slate-800 leading-snug">' + escTeks(d.judul) + '</h4>' +
    '<p class="text-xs text-slate-500 font-semibold mt-1">' + escTeks(d.penulis === '' ? 'Tanpa penulis' : d.penulis) +
      (d.tahun !== '' ? ' &bull; ' + escTeks(d.tahun) : '') + '</p>' +
    '<div class="mt-3">' +
      barisDetail('Penerbit', d.penerbit) +
      barisDetail('ISBN', d.isbn) +
      barisDetail('Kategori', d.kategori) +
      barisDetail('Lokasi Rak', d.rak) +
      barisDetail('Ketersediaan', d.tersedia + ' dari ' + d.total + ' eksemplar tersedia') +
    '</div>' +
    '<div class="mt-3">' +
      '<p class="lbl">Sinopsis</p>' +
      '<p class="text-xs text-slate-600 leading-relaxed font-medium whitespace-pre-line">' +
        (d.sinopsis === '' ? 'Sinopsis belum tersedia untuk koleksi ini.' : escTeks(d.sinopsis)) + '</p>' +
    '</div>' +
    '<div class="mt-3">' +
      '<p class="lbl">Eksemplar Tersedia (kode stiker)</p>' + daftarEks +
    '</div>' +
    '<div class="mt-3 rounded-xl bg-amber-500/[0.08] border border-amber-400/30 px-4 py-3 flex items-start gap-2.5">' +
      '<i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>' +
      '<p class="text-[11px] text-slate-600 font-semibold leading-relaxed">Peminjaman buku fisik dilakukan langsung di meja pustakawan dengan scan kartu anggota. E-Book bisa dibaca online dari menu Layanan Mandiri.</p>' +
    '</div>';

  bukaModal('modal-detail');
  if (window.lucide) { lucide.createIcons(); }
}

if (window.lucide) { lucide.createIcons(); }
</script>
</body>
</html>
