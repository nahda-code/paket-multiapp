<?php
/* ============================================================
 * E-Perpustakaan - mandiri.php
 * LAYANAN MANDIRI SISWA / GURU (halaman root, TANPA layout admin):
 *   - Wajib login akun siswa/guru ($_SESSION['user_id'], dibuat
 *     oleh admin/login.php). Bila belum login -> admin/login.php.
 *   - (1) Pinjaman Saya  : daftar pinjaman aktif + badge terlambat
 *         + tombol Ajukan Perpanjangan (bila perpanjangan_ke = 0
 *         dan tidak ada pengajuan Menunggu) -> POST-Redirect-GET.
 *   - (2) Riwayat pinjaman selesai (tgl kembali, terlambat, denda).
 *   - (3) E-Book: koleksi tipe E-Book dengan tombol Baca Online.
 *   - (4) Kartu aturan (lama pinjam, maks buku, denda/hari) dari
 *         settings. Layout glass pastel amber seperti OPAC.
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

/* ---------- Wajib login akun siswa/guru ---------- */
if (!isset($_SESSION['user_id'])) {
    header('Location: admin/login.php');
    exit;
}
$userId = (int) $_SESSION['user_id'];

/* ---------- Pesan flash (pola POST-Redirect-GET) ---------- */
$flash_ok  = isset($_SESSION['flash_ok'])  ? $_SESSION['flash_ok']  : '';
$flash_err = isset($_SESSION['flash_err']) ? $_SESSION['flash_err'] : '';
unset($_SESSION['flash_ok'], $_SESSION['flash_err']);

/* ---------- POST: ajukan perpanjangan ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi     = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $pinjamId = isset($_POST['pinjam_id']) ? (int) $_POST['pinjam_id'] : 0;

    if ($aksi === 'ajukan' && $pinjamId > 0) {
        /* Pastikan pinjaman milik user ini dan masih Dipinjam */
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, perpanjangan_ke,
                (SELECT COUNT(*) FROM perpus_perpanjangan x WHERE x.pinjam_id = perpus_pinjam.id AND x.status = 'Menunggu') AS ada_menunggu
             FROM perpus_pinjam
             WHERE id = ? AND user_id = ? AND status = 'Dipinjam'
             LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $pinjamId, $userId);
        mysqli_stmt_execute($stmt);
        $pinjam = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$pinjam) {
            $_SESSION['flash_err'] = 'Pinjaman tidak ditemukan atau sudah tidak aktif.';
        } elseif ((int) $pinjam['perpanjangan_ke'] >= 1) {
            $_SESSION['flash_err'] = 'Pinjaman ini sudah pernah diperpanjang. Maksimal <b>1x perpanjangan</b> per pinjaman.';
        } elseif ((int) $pinjam['ada_menunggu'] > 0) {
            $_SESSION['flash_err'] = 'Sudah ada pengajuan perpanjangan yang <b>Menunggu</b> untuk pinjaman ini. Mohon tunggu keputusan pustakawan.';
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO perpus_perpanjangan (pinjam_id, status) VALUES (?, 'Menunggu')");
            mysqli_stmt_bind_param($ins, 'i', $pinjamId);
            if (mysqli_stmt_execute($ins)) {
                $_SESSION['flash_ok'] = 'Pengajuan perpanjangan terkirim. Menunggu persetujuan pustakawan.';
            } else {
                $_SESSION['flash_err'] = 'Gagal mengirim pengajuan. Coba lagi beberapa saat.';
            }
        }
    }
    header('Location: mandiri.php');
    exit;
}

/* ---------- Data user ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.kode_kartu, u.identitas, u.jenis, u.jabatan, k.nama AS kelas_nama
     FROM users u LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE u.id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
if (!$user) {
    session_unset();
    session_destroy();
    header('Location: admin/login.php');
    exit;
}

$subUser = '-';
if ($user['jenis'] === 'Siswa' && $user['kelas_nama'] !== null && $user['kelas_nama'] !== '') {
    $subUser = $user['kelas_nama'];
} elseif ($user['jenis'] !== 'Siswa' && $user['jabatan'] !== null && $user['jabatan'] !== '') {
    $subUser = $user['jabatan'];
} elseif ($user['identitas'] !== null && $user['identitas'] !== '') {
    $subUser = $user['identitas'];
}

/* ---------- Pinjaman aktif + status perpanjangan ---------- */
$daftarPinjam = array();
$stmtP = mysqli_prepare($koneksi,
    "SELECT p.id, p.tgl_pinjam, p.jatuh_tempo, p.perpanjangan_ke,
            e.kode, b.judul,
        (SELECT COUNT(*) FROM perpus_perpanjangan x WHERE x.pinjam_id = p.id AND x.status = 'Menunggu') AS ada_menunggu,
        (SELECT x.status FROM perpus_perpanjangan x WHERE x.pinjam_id = p.id ORDER BY x.id DESC LIMIT 1) AS status_perpanjangan,
        (SELECT x.catatan FROM perpus_perpanjangan x WHERE x.pinjam_id = p.id ORDER BY x.id DESC LIMIT 1) AS catatan_perpanjangan
     FROM perpus_pinjam p
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     WHERE p.user_id = ? AND p.status = 'Dipinjam'
     ORDER BY p.jatuh_tempo ASC");
mysqli_stmt_bind_param($stmtP, 'i', $userId);
mysqli_stmt_execute($stmtP);
$resP = mysqli_stmt_get_result($stmtP);
while ($r = mysqli_fetch_assoc($resP)) { $daftarPinjam[] = $r; }

/* ---------- Riwayat pinjaman selesai ---------- */
$daftarRiwayat = array();
$stmtR = mysqli_prepare($koneksi,
    "SELECT p.tgl_pinjam, p.tgl_kembali, p.jatuh_tempo, p.terlambat_hari, p.denda,
            e.kode, b.judul
     FROM perpus_pinjam p
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     WHERE p.user_id = ? AND p.status = 'Kembali'
     ORDER BY p.tgl_kembali DESC
     LIMIT 100");
mysqli_stmt_bind_param($stmtR, 'i', $userId);
mysqli_stmt_execute($stmtR);
$resR = mysqli_stmt_get_result($stmtR);
while ($r = mysqli_fetch_assoc($resR)) { $daftarRiwayat[] = $r; }

/* ---------- Koleksi E-Book ---------- */
$daftarEbook = array();
$resE = mysqli_query($koneksi,
    "SELECT id, judul, penulis, tahun, kategori, sampul, file_ebook
     FROM perpus_buku
     WHERE tipe = 'E-Book' AND file_ebook IS NOT NULL AND file_ebook <> ''
     ORDER BY judul ASC");
if ($resE) { while ($r = mysqli_fetch_assoc($resE)) { $daftarEbook[] = $r; } }

/* ---------- Pengaturan aturan peminjaman ---------- */
$lamaPinjam = max(1, (int) get_setting('perpus_lama_pinjam', '7'));
$maksPinjam = max(1, (int) get_setting('perpus_maks_pinjam', '3'));
$dendaHari  = max(0, (int) get_setting('perpus_denda_hari', '500'));
$namaSekolah = get_setting('nama_sekolah', 'Sekolah Nusantara');

/* ---------- Badge jatuh tempo ---------- */
function badge_tempo_mandiri($jatuh_tempo) {
    if ($jatuh_tempo === null || $jatuh_tempo === '' || $jatuh_tempo === '0000-00-00') {
        return '<span class="badge border-slate-300 text-slate-600 bg-slate-50">-</span>';
    }
    $selisih = (int) floor((strtotime(date('Y-m-d')) - strtotime($jatuh_tempo)) / 86400);
    if ($selisih > 0) {
        return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>Terlambat ' . $selisih . ' hari</span>';
    }
    if ($selisih === 0) {
        return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>Jatuh tempo hari ini</span>';
    }
    return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">Kembali paling lambat ' . tgl_id($jatuh_tempo, false) . '</span>';
}

function badge_perpanjangan_mandiri($status, $catatan) {
    if ($status === 'Menunggu') {
        return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><i data-lucide="clock" class="w-3 h-3"></i> Perpanjangan: Menunggu</span>';
    }
    if ($status === 'Disetujui') {
        return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><i data-lucide="check-circle-2" class="w-3 h-3"></i> Perpanjangan: Disetujui</span>';
    }
    if ($status === 'Ditolak') {
        return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><i data-lucide="x-circle" class="w-3 h-3"></i> Perpanjangan: Ditolak</span>'
            . ($catatan !== null && $catatan !== '' ? '<p class="text-[10px] text-rose-500 font-semibold mt-1">Catatan: ' . htmlspecialchars($catatan) . '</p>' : '');
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Layanan Mandiri - Perpustakaan <?php echo htmlspecialchars($namaSekolah); ?></title>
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

  .glass {
    background: rgba(255,255,255,.74);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.95);
    box-shadow: 0 10px 34px -18px rgba(15,23,42,.22);
  }
  .glass-hover { transition: transform .25s ease, background .25s ease, box-shadow .25s ease; }
  .glass-hover:hover { transform: translateY(-2px); background: rgba(255,255,255,.95); box-shadow: 0 20px 46px -18px rgba(245,158,11,.30); }

  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #F59E0B 0%, #D97706 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(245,158,11,.45);
    transition: transform .2s ease, filter .2s ease, box-shadow .2s ease;
  }
  .btn-glossy:hover { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:active { transform: translateY(0) scale(.985); }
  .btn-glossy:disabled { opacity: .4; cursor: not-allowed; box-shadow: none; }
  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .chip { display: inline-flex; align-items: center; gap: 5px; font-size: 10px; font-weight: 800; padding: 3px 9px; border-radius: 9999px; background: rgba(245,158,11,.10); border: 1px solid rgba(245,158,11,.30); color: #b45309; }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.45); border-radius: 8px; }
  ::-webkit-scrollbar-track { background: transparent; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-ambient"></div>
<div class="blob w-[420px] h-[420px] bg-amber-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[360px] h-[360px] bg-orange-200 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>

<!-- ================= HEADER ================= -->
<header class="glass border-b border-white/60 sticky top-0 z-40">
  <div class="max-w-5xl mx-auto px-4 sm:px-6 py-3 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <div class="w-10 h-10 rounded-xl btn-glossy flex items-center justify-center shrink-0">
        <i data-lucide="smartphone" class="w-5 h-5 text-white"></i>
      </div>
      <div class="min-w-0">
        <h1 class="text-sm sm:text-base font-extrabold tracking-wide leading-tight text-slate-800 truncate">Layanan Mandiri Perpustakaan</h1>
        <p class="text-[10px] text-slate-500 font-semibold truncate"><?php echo htmlspecialchars($namaSekolah); ?></p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <div class="glass rounded-xl px-3 py-1.5 text-right hidden sm:block">
        <p class="text-xs font-extrabold text-slate-800 leading-tight"><?php echo htmlspecialchars($user['nama']); ?></p>
        <p class="text-[10px] text-slate-500 font-semibold"><?php echo htmlspecialchars($user['kode_kartu']); ?> &bull; <?php echo htmlspecialchars($subUser); ?></p>
      </div>
      <a href="opac.php" class="rounded-xl px-3 py-2 text-[11px] font-bold glass glass-hover text-slate-700 flex items-center gap-1.5" title="Katalog publik">
        <i data-lucide="library" class="w-3.5 h-3.5"></i><span class="hidden sm:inline">OPAC</span>
      </a>
      <a href="admin/logout.php" class="rounded-xl px-3 py-2 text-[11px] font-bold bg-rose-50 border border-rose-200 text-rose-600 flex items-center gap-1.5 hover:bg-rose-100 transition">
        <i data-lucide="log-out" class="w-3.5 h-3.5"></i><span class="hidden sm:inline">Keluar</span>
      </a>
    </div>
  </div>
</header>

<main class="max-w-5xl mx-auto px-4 sm:px-6 py-6 space-y-6">

  <!-- ================= FLASH ================= -->
  <?php if ($flash_ok !== ''): ?>
  <div class="fade-in rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-emerald-800 leading-snug"><?php echo $flash_ok; ?></p>
  </div>
  <?php endif; ?>
  <?php if ($flash_err !== ''): ?>
  <div class="fade-in rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-rose-800 leading-snug"><?php echo $flash_err; ?></p>
  </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

    <!-- ================= PINJAMAN SAYA ================= -->
    <div class="glass rounded-2xl p-5 sm:p-6 lg:col-span-2">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-1">
        <h2 class="font-extrabold flex items-center gap-2">
          <i data-lucide="book-marked" class="w-5 h-5 text-amber-500"></i> Pinjaman Saya
        </h2>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarPinjam); ?> pinjaman aktif</span>
      </div>
      <p class="text-xs text-slate-500 font-medium mb-4">Buku yang sedang kamu pinjam. Perpanjangan diajukan lewat tombol di bawah dan <b>disetujui pustakawan</b>.</p>

      <?php if (count($daftarPinjam) === 0): ?>
      <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center">
        <i data-lucide="book-up" class="w-8 h-8 text-slate-300 mx-auto"></i>
        <p class="text-sm font-bold text-slate-500 mt-2">Tidak ada pinjaman aktif.</p>
        <p class="text-[11px] text-slate-400 font-medium mt-1">Cari koleksi menarik di OPAC, lalu pinjam di meja pustakawan dengan scan kartu.</p>
      </div>
      <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($daftarPinjam as $p):
            $bisaAjukan = ((int) $p['perpanjangan_ke'] === 0 && (int) $p['ada_menunggu'] === 0);
        ?>
        <div class="rounded-xl border border-slate-200 bg-white/80 px-4 py-3.5 fade-in">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="font-extrabold text-sm text-slate-800 leading-snug"><?php echo e($p['judul']); ?></p>
              <p class="text-[10px] font-extrabold text-amber-700 mt-0.5"><?php echo e($p['kode']); ?></p>
            </div>
            <?php echo badge_tempo_mandiri($p['jatuh_tempo']); ?>
          </div>
          <div class="flex flex-wrap items-center gap-2 mt-2.5">
            <span class="badge border-slate-300 text-slate-500 bg-slate-50">Pinjam: <?php echo format_tanggal($p['tgl_pinjam'], false); ?></span>
            <?php echo badge_perpanjangan_mandiri($p['status_perpanjangan'], $p['catatan_perpanjangan']); ?>
            <?php if ((int) $p['perpanjangan_ke'] >= 1): ?>
            <span class="badge border-indigo-400/40 text-indigo-600 bg-indigo-400/10">Sudah diperpanjang</span>
            <?php endif; ?>
          </div>
          <?php if ($bisaAjukan): ?>
          <form method="POST" action="mandiri.php" class="mt-3" onsubmit="this.querySelector('button').disabled=true; return true;">
            <input type="hidden" name="aksi" value="ajukan">
            <input type="hidden" name="pinjam_id" value="<?php echo (int) $p['id']; ?>">
            <button type="submit" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-1.5">
              <i data-lucide="timer" class="w-4 h-4"></i> Ajukan Perpanjangan
            </button>
          </form>
          <?php else: ?>
          <p class="text-[10px] text-slate-400 font-semibold mt-2.5 flex items-center gap-1.5">
            <i data-lucide="info" class="w-3 h-3"></i>
            Tombol pengajuan tidak tersedia <?php echo (int) $p['perpanjangan_ke'] >= 1 ? '(maksimal 1x perpanjangan tercapai)' : '(masih ada pengajuan menunggu keputusan)'; ?>.
          </p>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- ================= KARTU ATURAN ================= -->
    <div class="space-y-5">
      <div class="glass rounded-2xl p-5 sm:p-6">
        <h2 class="font-extrabold flex items-center gap-2 mb-1">
          <i data-lucide="scroll-text" class="w-5 h-5 text-indigo-500"></i> Aturan Peminjaman
        </h2>
        <p class="text-xs text-slate-500 font-medium mb-4">Berlaku untuk seluruh anggota perpustakaan.</p>
        <div class="space-y-2.5">
          <div class="flex items-center justify-between rounded-xl border border-amber-400/30 bg-amber-500/[0.07] px-4 py-3">
            <span class="text-[11px] font-bold text-slate-600 flex items-center gap-2"><i data-lucide="calendar-days" class="w-4 h-4 text-amber-500"></i> Lama pinjam</span>
            <b class="text-sm font-extrabold text-amber-600"><?php echo $lamaPinjam; ?> hari</b>
          </div>
          <div class="flex items-center justify-between rounded-xl border border-violet-400/30 bg-violet-500/[0.07] px-4 py-3">
            <span class="text-[11px] font-bold text-slate-600 flex items-center gap-2"><i data-lucide="library" class="w-4 h-4 text-violet-500"></i> Maks buku</span>
            <b class="text-sm font-extrabold text-violet-600"><?php echo $maksPinjam; ?> buku</b>
          </div>
          <div class="flex items-center justify-between rounded-xl border border-rose-400/30 bg-rose-500/[0.07] px-4 py-3">
            <span class="text-[11px] font-bold text-slate-600 flex items-center gap-2"><i data-lucide="alarm-clock" class="w-4 h-4 text-rose-500"></i> Denda keterlambatan</span>
            <b class="text-sm font-extrabold text-rose-600"><?php echo format_rupiah($dendaHari); ?>/hari</b>
          </div>
          <div class="flex items-center justify-between rounded-xl border border-emerald-400/30 bg-emerald-500/[0.07] px-4 py-3">
            <span class="text-[11px] font-bold text-slate-600 flex items-center gap-2"><i data-lucide="timer" class="w-4 h-4 text-emerald-500"></i> Perpanjangan mandiri</span>
            <b class="text-sm font-extrabold text-emerald-600">Maks 1x</b>
          </div>
        </div>
        <p class="text-[10px] text-slate-400 font-medium mt-3 leading-relaxed">
          Kartu dengan pinjaman terlambat otomatis diblokir dari peminjaman baru hingga buku dikembalikan.
        </p>
      </div>
    </div>
  </div>

  <!-- ================= E-BOOK ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-1">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="tablet" class="w-5 h-5 text-emerald-500"></i> E-Book
      </h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarEbook); ?> koleksi digital</span>
    </div>
    <p class="text-xs text-slate-500 font-medium mb-4">Baca langsung dari perangkat kamu - tanpa antre, tanpa harus ke perpustakaan.</p>

    <?php if (count($daftarEbook) === 0): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center">
      <i data-lucide="book-x" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <p class="text-sm font-bold text-slate-500 mt-2">Belum ada E-Book yang dipublikasikan.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($daftarEbook as $eb): ?>
      <div class="rounded-xl border border-slate-200 bg-white/80 p-4 glass-hover fade-in">
        <?php if ($eb['sampul'] !== null && $eb['sampul'] !== ''): ?>
        <img src="<?php echo e($eb['sampul']); ?>" alt="Sampul <?php echo e($eb['judul']); ?>" class="w-full h-32 object-cover rounded-lg border border-white/70 mb-3" loading="lazy" />
        <?php else: ?>
        <div class="w-full h-32 rounded-lg mb-3 flex items-center justify-center border border-emerald-400/30"
             style="background: linear-gradient(135deg, rgba(16,185,129,.16) 0%, rgba(245,158,11,.16) 100%);">
          <i data-lucide="book-open" class="w-9 h-9 text-emerald-500"></i>
        </div>
        <?php endif; ?>
        <p class="font-extrabold text-sm text-slate-800 leading-snug" title="<?php echo e($eb['judul']); ?>"><?php echo e($eb['judul']); ?></p>
        <p class="text-[10px] text-slate-500 font-semibold mt-0.5">
          <?php echo ($eb['penulis'] !== null && $eb['penulis'] !== '') ? e($eb['penulis']) : 'Tanpa penulis'; ?>
          <?php echo ($eb['tahun'] !== null && $eb['tahun'] !== '') ? ' &bull; ' . e($eb['tahun']) : ''; ?>
        </p>
        <?php if ($eb['kategori'] !== null && $eb['kategori'] !== ''): ?>
        <span class="chip mt-2"><i data-lucide="tag" class="w-3 h-3"></i> <?php echo e($eb['kategori']); ?></span>
        <?php endif; ?>
        <a href="<?php echo e($eb['file_ebook']); ?>" target="_blank" rel="noopener"
           class="mt-3 w-full h-9 btn-glossy rounded-xl text-[11px] font-extrabold flex items-center justify-center gap-1.5">
          <i data-lucide="book-open" class="w-3.5 h-3.5"></i> Baca Online
        </a>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ================= RIWAYAT PINJAMAN ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-1">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="history" class="w-5 h-5 text-slate-400"></i> Riwayat Pinjaman
      </h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarRiwayat); ?> selesai</span>
    </div>
    <p class="text-xs text-slate-500 font-medium mb-4">Pinjaman yang sudah dikembalikan, beserta catatan keterlambatan dan denda.</p>

    <?php if (count($daftarRiwayat) === 0): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center">
      <i data-lucide="inbox" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <p class="text-sm font-bold text-slate-500 mt-2">Belum ada riwayat pengembalian.</p>
    </div>
    <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($daftarRiwayat as $r):
          $telat  = (int) $r['terlambat_hari'];
          $denda  = (float) $r['denda'];
      ?>
      <div class="rounded-xl border border-slate-200 bg-white/80 px-4 py-3.5 fade-in flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="font-extrabold text-sm text-slate-800 leading-snug"><?php echo e($r['judul']); ?></p>
          <p class="text-[10px] font-extrabold text-amber-700 mt-0.5"><?php echo e($r['kode']); ?></p>
          <p class="text-[10px] text-slate-400 font-semibold mt-1">Pinjam <?php echo format_tanggal($r['tgl_pinjam'], false); ?> &bull; Kembali <?php echo format_tanggal($r['tgl_kembali']); ?></p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <?php if ($telat > 0): ?>
          <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">Terlambat <?php echo $telat; ?> hari</span>
          <span class="badge border-rose-400 bg-rose-500 text-white">Denda <?php echo format_rupiah($denda); ?></span>
          <?php else: ?>
          <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">Tepat waktu</span>
          <?php endif; ?>
          <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><i data-lucide="check-circle-2" class="w-3 h-3"></i> Kembali</span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <p class="text-center text-[10px] text-slate-400 font-medium">
    Portal Sekolah &bull; E-Perpustakaan Sekolah &bull; Satu database db_sarpras
  </p>
</main>

<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
