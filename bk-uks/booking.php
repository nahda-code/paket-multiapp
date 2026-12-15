<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - booking.php
 * LAYANAN MANDIRI SISWA: BOOKING KONSELING RAHASIA
 * Halaman MANDIRI di root aplikasi (TANPA _init/_header):
 *   - session_start() sendiri + wajib sesi siswa (user_id),
 *     selain itu redirect ke admin/login.php
 *   - Pilih Guru BK, tanggal (minimal besok), slot jam, dan
 *     keluhan awal (opsional & rahasia)
 *   - Validasi: maksimal 1 pengajuan Menunggu per siswa, slot
 *     guru tidak boleh bentrok, tanggal minimal besok
 *   - Daftar "Pengajuan Saya" + tombol Batal (bila Menunggu)
 * Tema: glass pastel rose (aksen #F43F5E) sama dengan panel admin.
 * ============================================================ */
session_start();
require_once __DIR__ . '/../koneksi.php';

/* ---------- Wajib login SISWA ---------- */
if (!isset($_SESSION['user_id'])) {
    header('Location: admin/login.php');
    exit;
}
$user_id = (int) $_SESSION['user_id'];

$daftar_jam = array('08:00', '09:00', '10:00', '11:00', '13:00', '14:00');
$besok      = date('Y-m-d', strtotime('+1 day'));

/* ---------- Flash mandiri (POST-Redirect-GET) ---------- */
$flash_ok_b  = isset($_SESSION['booking_ok'])  ? $_SESSION['booking_ok']  : '';
$flash_err_b = isset($_SESSION['booking_err']) ? $_SESSION['booking_err'] : '';
unset($_SESSION['booking_ok'], $_SESSION['booking_err']);

/* ---------- Badge status & sumber ---------- */
function booking_badge_status($status) {
    $peta = array(
        'Menunggu'    => 'border-amber-400/50 text-amber-600 bg-amber-400/10',
        'Berlangsung' => 'border-sky-400/50 text-sky-600 bg-sky-400/10',
        'Selesai'     => 'border-emerald-400/50 text-emerald-600 bg-emerald-400/10',
        'Batal'       => 'border-slate-300 text-slate-500 bg-slate-100',
    );
    $kelas = isset($peta[$status]) ? $peta[$status] : $peta['Batal'];
    return '<span class="badge ' . $kelas . '"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>' . htmlspecialchars((string) $status) . '</span>';
}

function booking_badge_sumber($sumber) {
    $peta = array(
        'Mandiri'       => 'border-sky-400/50 text-sky-600 bg-sky-400/10',
        'Early Warning' => 'border-rose-400/50 text-rose-600 bg-rose-400/10',
        'Manual'        => 'border-slate-300 text-slate-500 bg-slate-100',
    );
    $kelas = isset($peta[$sumber]) ? $peta[$sumber] : $peta['Manual'];
    return '<span class="badge ' . $kelas . '"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>' . htmlspecialchars((string) $sumber) . '</span>';
}

/* ============================================================
 * PROSES POST (POST-Redirect-GET)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? trim((string) $_POST['aksi']) : '';

    /* ---------- Batal pengajuan ---------- */
    if ($aksi === 'batal') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $stmt = mysqli_prepare($koneksi,
            "SELECT id FROM bkuks_sesi WHERE id = ? AND user_id = ? AND status = 'Menunggu' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);
        mysqli_stmt_execute($stmt);
        $baris = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$baris) {
            $_SESSION['booking_err'] = 'Pengajuan tidak ditemukan atau sudah diproses.';
        } else {
            $upd = mysqli_prepare($koneksi, "UPDATE bkuks_sesi SET status = 'Batal' WHERE id = ? AND user_id = ?");
            mysqli_stmt_bind_param($upd, 'ii', $id, $user_id);
            if (mysqli_stmt_execute($upd)) {
                $_SESSION['booking_ok'] = 'Pengajuan konseling berhasil dibatalkan.';
            } else {
                $_SESSION['booking_err'] = 'Gagal membatalkan pengajuan.';
            }
        }
        header('Location: booking.php');
        exit;
    }

    /* ---------- Kirim pengajuan booking ---------- */
    if ($aksi === 'booking') {
        $guru_id = isset($_POST['guru_id']) ? (int) $_POST['guru_id']     : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        $jam     = isset($_POST['jam'])     ? trim((string) $_POST['jam'])     : '';
        $keluhan = isset($_POST['keluhan']) ? trim((string) $_POST['keluhan']) : '';

        $stmtG = mysqli_prepare($koneksi, "SELECT nama FROM admins WHERE id = ? AND role = 'bk' LIMIT 1");
        mysqli_stmt_bind_param($stmtG, 'i', $guru_id);
        mysqli_stmt_execute($stmtG);
        $guru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtG));

        /* Maksimal 1 pengajuan berstatus Menunggu per siswa */
        $stmtC = mysqli_prepare($koneksi, "SELECT COUNT(*) FROM bkuks_sesi WHERE user_id = ? AND status = 'Menunggu'");
        mysqli_stmt_bind_param($stmtC, 'i', $user_id);
        mysqli_stmt_execute($stmtC);
        $rowC     = mysqli_fetch_row(mysqli_stmt_get_result($stmtC));
        $menunggu = ($rowC) ? (int) $rowC[0] : 0;

        /* Slot guru tidak boleh bentrok (Menunggu / Berlangsung) */
        $bentrok = 0;
        $stmtB = mysqli_prepare($koneksi,
            "SELECT COUNT(*) FROM bkuks_sesi
             WHERE guru_id = ? AND tanggal = ? AND jam = ? AND status IN ('Menunggu','Berlangsung')");
        mysqli_stmt_bind_param($stmtB, 'iss', $guru_id, $tanggal, $jam);
        mysqli_stmt_execute($stmtB);
        $rowB    = mysqli_fetch_row(mysqli_stmt_get_result($stmtB));
        $bentrok = ($rowB) ? (int) $rowB[0] : 0;

        if (!$guru) {
            $_SESSION['booking_err'] = 'Guru BK pilihan tidak tersedia.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false) {
            $_SESSION['booking_err'] = 'Tanggal tidak valid.';
        } elseif ($tanggal < $besok) {
            $_SESSION['booking_err'] = 'Tanggal konseling minimal besok.';
        } elseif (!in_array($jam, $daftar_jam, true)) {
            $_SESSION['booking_err'] = 'Slot jam tidak valid.';
        } elseif ($menunggu >= 1) {
            $_SESSION['booking_err'] = 'Anda masih memiliki satu pengajuan berstatus Menunggu. Batalkan dahulu bila ingin mengubah jadwal.';
        } elseif ($bentrok > 0) {
            $_SESSION['booking_err'] = 'Slot pukul ' . htmlspecialchars($jam) . ' pada tanggal tersebut sudah terisi. Silakan pilih slot lain.';
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO bkuks_sesi (user_id, guru_id, tanggal, jam, keluhan, sumber, status)
                 VALUES (?, ?, ?, ?, ?, 'Mandiri', 'Menunggu')");
            mysqli_stmt_bind_param($ins, 'iisss', $user_id, $guru_id, $tanggal, $jam, $keluhan);
            if (mysqli_stmt_execute($ins)) {
                $_SESSION['booking_ok'] = 'Pengajuan konseling terkirim ke ' . htmlspecialchars($guru['nama']) .
                    ' untuk ' . tgl_id($tanggal, false) . ' pukul ' . htmlspecialchars($jam) . '. Menunggu konfirmasi Guru BK.';
            } else {
                $_SESSION['booking_err'] = 'Gagal menyimpan pengajuan. Silakan coba lagi.';
            }
        }
        header('Location: booking.php');
        exit;
    }

    header('Location: booking.php');
    exit;
}

/* ---------- Data siswa ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT u.nama, u.kode_kartu, u.identitas, kl.nama AS kelas_nama
     FROM users u
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     WHERE u.id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$siswa) {
    header('Location: admin/logout.php');
    exit;
}

/* ---------- Daftar Guru BK ---------- */
$daftar_guru = array();
$res = mysqli_query($koneksi, "SELECT id, nama FROM admins WHERE role = 'bk' ORDER BY nama ASC");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $daftar_guru[] = $row; } }

/* ---------- Pengajuan saya ---------- */
$pengajuan = array();
$stmt = mysqli_prepare($koneksi,
    "SELECT s.id, s.tanggal, s.jam, s.status, s.sumber, s.keluhan, a.nama AS guru_nama
     FROM bkuks_sesi s
     LEFT JOIN admins a ON a.id = s.guru_id
     WHERE s.user_id = ?
     ORDER BY s.id DESC
     LIMIT 20");
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($res)) { $pengajuan[] = $row; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Booking Konseling Rahasia - <?php echo htmlspecialchars($APP['nama']); ?></title>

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
  body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f3f5fb; color: #1e293b; min-height: 100vh; }

  .bg-ambient {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1000px 620px at 85% -10%, rgba(244,63,94,.16), transparent 60%),
      radial-gradient(820px 520px at -10% 32%, rgba(244,114,182,.12), transparent 55%),
      radial-gradient(900px 620px at 50% 112%, rgba(251,146,60,.10), transparent 55%),
      linear-gradient(180deg, #fff5f7 0%, #fdeef2 100%);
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
  .glass-hover:hover { transform: translateY(-2px); background: rgba(255,255,255,.95); box-shadow: 0 20px 46px -18px rgba(244,63,94,.30); }

  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, <?php echo $APP['aksen']; ?> 0%, <?php echo $APP['aksen2']; ?> 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(244,63,94,.45);
    transition: transform .2s ease, filter .2s ease, box-shadow .2s ease;
  }
  .btn-glossy:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:active:not(:disabled) { transform: translateY(0) scale(.985); }

  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }

  .inp {
    width: 100%; height: 42px; padding: 0 14px; border-radius: 12px;
    background: rgba(255,255,255,.92); border: 1px solid #f1d3da;
    color: #1e293b; font-size: 13px; font-weight: 600;
    transition: border .15s ease, box-shadow .15s ease;
  }
  textarea.inp { height: auto; padding: 10px 14px; }
  .inp:focus { outline: none; border-color: rgba(244,63,94,.75); box-shadow: 0 0 0 4px rgba(244,63,94,.14); }
  .lbl { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #be185d; margin-bottom: 6px; }

  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
  table { border-collapse: collapse; }
  select option { color: #1e293b; background: #ffffff; }
  ::-webkit-scrollbar { width: 8px; height: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(244,63,94,.35); border-radius: 8px; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-ambient"></div>
<div class="blob w-[420px] h-[420px] bg-rose-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[360px] h-[360px] bg-pink-300 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>

<div class="max-w-3xl mx-auto px-4 py-8 space-y-5">

  <!-- ================= HEADER ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 flex flex-wrap items-center gap-4">
    <div class="w-14 h-14 rounded-2xl btn-glossy flex items-center justify-center shrink-0">
      <i data-lucide="messages-square" class="w-7 h-7 text-white"></i>
    </div>
    <div class="flex-1 min-w-[200px]">
      <h1 class="text-lg sm:text-xl font-extrabold text-slate-800 leading-tight">Booking Konseling Rahasia</h1>
      <p class="text-xs text-slate-500 font-semibold mt-0.5">
        <?php echo htmlspecialchars(get_setting('nama_sekolah', 'Sekolah Nusantara')); ?> &bull; <?php echo htmlspecialchars($APP['nama']); ?>
      </p>
      <p class="text-xs text-slate-600 font-bold mt-1.5 flex items-center gap-1.5 flex-wrap">
        <i data-lucide="user-round" class="w-3.5 h-3.5 text-rose-500"></i>
        <?php echo e($siswa['nama']); ?>
        <span class="text-slate-400 font-semibold">&bull;</span>
        <?php echo e($siswa['kelas_nama'] !== null && $siswa['kelas_nama'] !== '' ? $siswa['kelas_nama'] : '-'); ?>
        <span class="text-slate-400 font-semibold font-mono">&bull; <?php echo e($siswa['kode_kartu']); ?></span>
      </p>
    </div>
    <a href="admin/logout.php" class="h-10 px-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 text-xs font-extrabold flex items-center gap-2 hover:bg-rose-100 transition">
      <i data-lucide="log-out" class="w-4 h-4"></i> Keluar
    </a>
  </div>

  <!-- ================= KARTU PRIVASI ================= -->
  <div class="glass rounded-2xl px-5 py-4 flex items-start gap-3 border-l-4 !border-l-violet-500">
    <div class="w-9 h-9 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="lock" class="w-5 h-5 text-violet-600"></i>
    </div>
    <div>
      <p class="text-sm font-extrabold text-slate-800 flex items-center gap-2 flex-wrap">Privasi Terjamin <span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10">Rahasia</span></p>
      <p class="text-xs text-slate-500 font-medium mt-0.5 leading-relaxed">
        Pengajuan &amp; catatan bersifat rahasia; hanya dibaca Guru BK. Isi keluhan tidak akan dibagikan kepada guru lain maupun siswa lain (kode etik BK).
      </p>
    </div>
  </div>

  <!-- ================= FLASH ================= -->
  <?php if ($flash_ok_b !== ''): ?>
  <div class="fade-in rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-emerald-800 leading-snug"><?php echo $flash_ok_b; ?></p>
  </div>
  <?php endif; ?>
  <?php if ($flash_err_b !== ''): ?>
  <div class="fade-in rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-rose-800 leading-snug"><?php echo $flash_err_b; ?></p>
  </div>
  <?php endif; ?>

  <!-- ================= PILIH GURU BK ================= -->
  <div class="glass rounded-2xl p-5">
    <div class="flex items-center gap-2 mb-1">
      <i data-lucide="graduation-cap" class="w-5 h-5 text-rose-500"></i>
      <h2 class="font-extrabold text-sm sm:text-base">Pilih Guru BK</h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50 ml-auto"><?php echo count($daftar_guru); ?> guru</span>
    </div>
    <p class="text-xs text-slate-500 font-medium mb-4">Klik <b>Pilih</b> pada guru tujuan, lalu lengkapi form booking di bawah.</p>

    <?php if (count($daftar_guru) === 0): ?>
    <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 flex items-center gap-2.5">
      <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0"></i>
      <p class="text-xs font-bold text-amber-700">Belum ada Guru BK terdaftar. Hubungi pihak sekolah.</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <?php foreach ($daftar_guru as $g): ?>
      <div class="kartu-guru glass glass-hover rounded-2xl px-4 py-3.5 flex items-center gap-3">
        <div class="w-11 h-11 rounded-xl btn-glossy flex items-center justify-center shrink-0 font-extrabold text-lg text-white">
          <?php echo e(mb_strtoupper(mb_substr((string) $g['nama'], 0, 1))); ?>
        </div>
        <div class="flex-1 min-w-0">
          <p class="text-sm font-extrabold text-slate-800 truncate"><?php echo e($g['nama']); ?></p>
          <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider">Guru BK</p>
        </div>
        <button type="button" onclick="pilihGuru(<?php echo (int) $g['id']; ?>, this)"
                class="h-9 px-3.5 rounded-xl btn-glossy text-[11px] font-extrabold flex items-center gap-1.5 shrink-0">
          <i data-lucide="hand" class="w-3.5 h-3.5 text-white"></i> Pilih
        </button>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- ================= FORM BOOKING ================= -->
  <div id="form-booking" class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex items-center gap-2 mb-1">
      <i data-lucide="calendar-plus" class="w-5 h-5 text-rose-500"></i>
      <h2 class="font-extrabold text-sm sm:text-base">Form Booking Konseling</h2>
    </div>
    <p class="text-xs text-slate-500 font-medium mb-4">
      Guru tujuan: <b id="guru-terpilih" class="text-rose-600">pilih dari daftar di atas</b>. Satu pengajuan aktif per kali.
    </p>

    <form method="POST" action="booking.php" class="grid grid-cols-1 sm:grid-cols-2 gap-4" autocomplete="off">
      <input type="hidden" name="aksi" value="booking">

      <div class="sm:col-span-2">
        <label class="lbl">Guru BK *</label>
        <select name="guru_id" id="f-guru" required class="inp">
          <?php if (count($daftar_guru) === 0): ?>
          <option value="">- Belum ada Guru BK -</option>
          <?php else: ?>
          <?php foreach ($daftar_guru as $g): ?>
          <option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['nama']); ?></option>
          <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </div>

      <div>
        <label class="lbl">Tanggal Konseling *</label>
        <input type="date" name="tanggal" required min="<?php echo e($besok); ?>" value="<?php echo e($besok); ?>" class="inp">
        <p class="text-[10px] text-slate-400 mt-1">Minimal besok (boleh memilih hari berikutnya).</p>
      </div>

      <div>
        <label class="lbl">Jam *</label>
        <select name="jam" required class="inp">
          <?php foreach ($daftar_jam as $j): ?>
          <option value="<?php echo e($j); ?>">Pukul <?php echo e($j); ?></option>
          <?php endforeach; ?>
        </select>
        <p class="text-[10px] text-slate-400 mt-1">Slot yang sudah terisi akan ditolak otomatis.</p>
      </div>

      <div class="sm:col-span-2">
        <label class="lbl">Keluhan awal (opsional &amp; rahasia)</label>
        <textarea name="keluhan" rows="3" class="inp resize-y" placeholder="Ceritakan singkat keluhan Anda (hanya dibaca Guru BK)..."></textarea>
      </div>

      <div class="sm:col-span-2">
        <button type="submit" <?php echo (count($daftar_guru) === 0) ? 'disabled' : ''; ?>
                class="w-full h-12 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="send" class="w-4 h-4 text-white"></i> Kirim Pengajuan Booking
        </button>
      </div>
    </form>
  </div>

  <!-- ================= PENGAJUAN SAYA ================= -->
  <div class="glass rounded-2xl p-5">
    <div class="flex items-center gap-2 mb-4">
      <i data-lucide="clipboard-list" class="w-5 h-5 text-rose-500"></i>
      <h2 class="font-extrabold text-sm sm:text-base">Pengajuan Saya</h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50 ml-auto"><?php echo count($pengajuan); ?> data</span>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[620px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold text-left">Tanggal</th>
            <th class="px-3 py-3 font-extrabold text-left">Jam</th>
            <th class="px-3 py-3 font-extrabold text-left">Guru BK</th>
            <th class="px-3 py-3 font-extrabold text-left">Sumber</th>
            <th class="px-3 py-3 font-extrabold text-left">Status</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($pengajuan) === 0): ?>
          <tr>
            <td colspan="6" class="px-3 py-8 text-center text-slate-400 text-xs">Belum ada pengajuan konseling. Isi form di atas untuk mengajukan.</td>
          </tr>
          <?php endif; ?>
          <?php foreach ($pengajuan as $p): ?>
          <tr class="border-t border-slate-200 hover:bg-rose-50/40 transition">
            <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs"><?php echo e(tgl_id($p['tanggal'], false)); ?></td>
            <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs"><?php echo e($p['jam'] !== null && $p['jam'] !== '' ? substr((string) $p['jam'], 0, 5) : '-'); ?></td>
            <td class="px-3 py-3 text-xs font-bold text-slate-700"><?php echo e($p['guru_nama'] !== null && $p['guru_nama'] !== '' ? $p['guru_nama'] : 'Belum ditentukan'); ?></td>
            <td class="px-3 py-3"><?php echo booking_badge_sumber($p['sumber']); ?></td>
            <td class="px-3 py-3"><?php echo booking_badge_status($p['status']); ?></td>
            <td class="px-3 py-3 text-right">
              <?php if ($p['status'] === 'Menunggu'): ?>
              <form method="POST" action="booking.php" onsubmit="return confirm('Yakin batalkan pengajuan konseling ini?');">
                <input type="hidden" name="aksi" value="batal">
                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                <button type="submit" class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-rose-500/25 transition">
                  <i data-lucide="x" class="w-3.5 h-3.5"></i> Batal
                </button>
              </form>
              <?php else: ?>
              <span class="text-[10px] text-slate-400 font-semibold">-</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <p class="text-center text-[10px] text-slate-400 font-medium pb-2">
    Portal Sekolah &bull; <?php echo htmlspecialchars($APP['nama']); ?> &bull; Satu database db_sarpras
  </p>
</div>

<script>
if (window.lucide) { lucide.createIcons(); }

/* Pilih guru dari kartu -> isi select form + sorot kartu */
function pilihGuru(id, btn) {
  var sel = document.getElementById('f-guru');
  if (!sel) return;
  sel.value = String(id);
  document.querySelectorAll('.kartu-guru').forEach(function (c) {
    c.classList.remove('ring-2', 'ring-rose-300');
  });
  var kartu = btn.closest('.kartu-guru');
  if (kartu) { kartu.classList.add('ring-2', 'ring-rose-300'); }
  var nama = kartu ? kartu.querySelector('.font-extrabold.text-slate-800') : null;
  var info = document.getElementById('guru-terpilih');
  if (info && nama) { info.textContent = nama.textContent.trim(); }
  var form = document.getElementById('form-booking');
  if (form) { form.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
}
</script>
</body>
</html>
