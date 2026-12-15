<?php
/* ============================================================
 * E-PRESENSI - portal_ortu.php
 * PORTAL ORANG TUA (akun wali - TANPA layout panel admin):
 *   - Wajib $_SESSION['wali_id'] (login lewat admin/login.php,
 *     akun tabel wali) selain itu redirect ke halaman login
 *   - Layout sendiri: glass pastel emerald + tab per anak
 *   - Per anak: kartu identitas, presensi hari ini, 7 hari
 *     terakhir, ringkasan poin + 5 poin terakhir, status izin
 *   - FORM AJUKAN IZIN: tanggal, jenis S/I/A, keterangan, foto
 *     surat (kompresi browser -> base64 -> uploads/izin/) ->
 *     INSERT presensi_izin (sumber "Orang Tua", status
 *     "Menunggu") -> verifikasi lanjut di admin/izin.php
 * ============================================================ */
session_start();

/* ---------- Wajib login sebagai wali ---------- */
if (!isset($_SESSION['wali_id'])) {
    header('Location: admin/login.php');
    exit;
}

require_once __DIR__ . '/../koneksi.php';

$wali_id   = (int) $_SESSION['wali_id'];
$wali_nama = isset($_SESSION['wali_nama']) ? $_SESSION['wali_nama'] : 'Orang Tua';

/* ---------- Simpan foto surat hasil kompresi browser ---------- */
function simpan_foto_izin_wali($b64) {
    if ($b64 === null || $b64 === '') { return null; }
    $bagian = explode(',', $b64, 2);
    if (count($bagian) < 2) { return null; }
    $bin = base64_decode($bagian[1]);
    if ($bin === false || strlen($bin) <= 0 || strlen($bin) > 300 * 1024) { return null; }
    $info = @getimagesizefromstring($bin);
    if ($info === false) { return null; }
    $dir = __DIR__ . '/uploads/izin';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
    if (file_put_contents($dir . '/' . $nama, $bin) === false) { return null; }
    return 'uploads/izin/' . $nama;
}

/* ============================================================
 * AKSI POST: AJUKAN IZIN (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['aksi']) ? $_POST['aksi'] : '') === 'ajukan') {
    $anak_id = (int) (isset($_POST['anak_id']) ? $_POST['anak_id'] : 0);
    $tanggal = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
    $jenis   = isset($_POST['jenis']) ? trim($_POST['jenis']) : 'S';
    if (!in_array($jenis, array('S', 'I', 'A'), true)) { $jenis = 'S'; }
    $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';

    /* Pastikan anak ini benar milik wali yang login */
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM wali_anak WHERE wali_id = ? AND user_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $wali_id, $anak_id);
    mysqli_stmt_execute($stmt);
    $milikSaya = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$milikSaya) {
        $_SESSION['flash_err'] = 'Data anak tidak ditemukan pada akun Anda.';
        header('Location: portal_ortu.php'); exit;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $_SESSION['flash_err'] = 'Tanggal izin wajib diisi dengan benar.';
        header('Location: portal_ortu.php'); exit;
    }

    /* Foto surat (opsional) */
    $foto = simpan_foto_izin_wali(isset($_POST['foto_base64']) ? $_POST['foto_base64'] : '');
    $fotoNull  = ($foto !== null) ? $foto : null;
    $ketNull   = ($keterangan !== '') ? $keterangan : null;

    $ins = mysqli_prepare($koneksi,
        "INSERT INTO presensi_izin (user_id, tanggal, jenis, foto, keterangan, sumber, status)
         VALUES (?, ?, ?, ?, ?, 'Orang Tua', 'Menunggu')");
    mysqli_stmt_bind_param($ins, 'issss', $anak_id, $tanggal, $jenis, $fotoNull, $ketNull);
    if (mysqli_stmt_execute($ins)) {
        $_SESSION['flash_ok'] = 'Pengajuan terkirim, menunggu verifikasi wali kelas.';

        /* ============================================================
         * WA NOTIFIKASI KE WALI KELAS
         * Setiap pengajuan izin baru otomatis memberi tahu wali kelas
         * (users.kelas_id -> kelas.wali_id -> admins.no_wa) agar segera
         * memverifikasi di menu "Izin Kelas Binaan (Wali)".
         * Bisa dimatikan lewat setting wa_izin_aktif = 0 (Pengaturan & WA).
         * ============================================================ */
        if (get_setting('wa_izin_aktif', '1') === '1') {
            $stmt = mysqli_prepare($koneksi,
                "SELECT u.nama, k.nama AS kelas_nama, k.wali_id
                 FROM users u
                 LEFT JOIN kelas k ON k.id = u.kelas_id
                 WHERE u.id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'i', $anak_id);
            mysqli_stmt_execute($stmt);
            $dIzin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($dIzin && $dIzin['wali_id'] !== null && (int) $dIzin['wali_id'] > 0) {
                $waliKelasId = (int) $dIzin['wali_id'];
                $stmt = mysqli_prepare($koneksi,
                    "SELECT nama, no_wa FROM admins WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmt, 'i', $waliKelasId);
                mysqli_stmt_execute($stmt);
                $wk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if ($wk) {
                    $labelJenisWa = ($jenis === 'S') ? 'Sakit (S)' : (($jenis === 'I') ? 'Izin (I)' : 'Alpa (A)');
                    $kelasWa      = ($dIzin['kelas_nama'] !== null && $dIzin['kelas_nama'] !== '') ? $dIzin['kelas_nama'] : '-';
                    $pesanWa = "Notifikasi Izin Siswa\n\n"
                        . "Assalamualaikum, Bapak/Ibu " . $wk['nama'] . ".\n\n"
                        . "Ananda " . $dIzin['nama'] . " (" . $kelasWa . ") mengajukan izin "
                        . $labelJenisWa . " pada " . tgl_id($tanggal) . " melalui portal orang tua "
                        . "(diajukan oleh: " . $wali_nama . ").\n\n"
                        . "Keterangan: " . ($keterangan !== '' ? $keterangan : '-') . "\n\n"
                        . "Mohon verifikasi di E-Presensi, menu \"Izin Kelas Binaan (Wali)\".\n\n"
                        . "-- Sistem Portal Sekolah";
                    $noWk = ($wk['no_wa'] !== null && $wk['no_wa'] !== '') ? nomor_wa($wk['no_wa']) : '';
                    if ($noWk !== '') {
                        $okWa = kirim_wa_log('presensi', 'WA Izin ke Wali Kelas', $wk['nama'], $noWk, $pesanWa);
                        $_SESSION['flash_ok'] .= $okWa
                            ? ' Wali kelas telah dinotifikasi melalui WhatsApp.'
                            : ' WA ke wali kelas GAGAL terkirim (cek Pengaturan & WA).';
                    } else {
                        $_SESSION['flash_ok'] .= ' Nomor WhatsApp wali kelas belum diisi, notifikasi WA tidak terkirim.';
                    }
                }
            }
        }
    } else {
        $_SESSION['flash_err'] = 'Pengajuan gagal dikirim. Coba beberapa saat lagi.';
    }
    header('Location: portal_ortu.php'); exit;
}

/* ---------- Pesan flash ---------- */
$flash_ok  = isset($_SESSION['flash_ok'])  ? $_SESSION['flash_ok']  : '';
$flash_err = isset($_SESSION['flash_err']) ? $_SESSION['flash_err'] : '';
unset($_SESSION['flash_ok'], $_SESSION['flash_err']);

/* ============================================================
 * DATA ANAK + PRESENSI + POIN + IZIN
 * ============================================================ */
$anak_list = array();
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.jenis, u.kelas_id, u.foto,
            u.poin_pelanggaran, u.poin_prestasi, u.counseling_flag,
            k.nama AS kelas_nama
     FROM wali_anak wa
     JOIN users u ON u.id = wa.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE wa.wali_id = ?
     ORDER BY u.nama ASC");
mysqli_stmt_bind_param($stmt, 'i', $wali_id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($r = mysqli_fetch_assoc($res)) { $anak_list[] = $r; }

foreach ($anak_list as $idx => $a) {
    $uid = (int) $a['id'];

    /* Presensi hari ini */
    $stmt = mysqli_prepare($koneksi,
        "SELECT jam_datang, jam_pulang, status_datang, telat_menit, status_harian
         FROM presensi_log WHERE user_id = ? AND tanggal = CURDATE() LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $anak_list[$idx]['hari_ini'] = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    /* 7 hari terakhir */
    $stmt = mysqli_prepare($koneksi,
        "SELECT tanggal, jam_datang, jam_pulang, status_datang, telat_menit, status_harian
         FROM presensi_log
         WHERE user_id = ? AND tanggal >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         ORDER BY tanggal DESC, id DESC");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $resH = mysqli_stmt_get_result($stmt);
    $tujuh = array();
    while ($rH = mysqli_fetch_assoc($resH)) { $tujuh[] = $rH; }
    $anak_list[$idx]['tujuh_hari'] = $tujuh;

    /* 5 poin terakhir */
    $stmt = mysqli_prepare($koneksi,
        "SELECT pp.tanggal, pp.poin, pp.catatan, a.nama AS aturan_nama, a.jenis
         FROM presensi_poin pp
         JOIN presensi_aturan a ON a.id = pp.aturan_id
         WHERE pp.user_id = ?
         ORDER BY pp.tanggal DESC, pp.id DESC LIMIT 5");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $resP = mysqli_stmt_get_result($stmt);
    $poinTerakhir = array();
    while ($rP = mysqli_fetch_assoc($resP)) { $poinTerakhir[] = $rP; }
    $anak_list[$idx]['poin_terakhir'] = $poinTerakhir;

    /* 3 pengajuan izin terakhir */
    $stmt = mysqli_prepare($koneksi,
        "SELECT tanggal, jenis, status, keterangan
         FROM presensi_izin
         WHERE user_id = ?
         ORDER BY id DESC LIMIT 3");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $resI = mysqli_stmt_get_result($stmt);
    $izinTerakhir = array();
    while ($rI = mysqli_fetch_assoc($resI)) { $izinTerakhir[] = $rI; }
    $anak_list[$idx]['izin_terakhir'] = $izinTerakhir;
}

/* ---------- Helper tampilan ---------- */
function inisial_wali($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $a = isset($bagian[0]) ? mb_substr($bagian[0], 0, 1) : '?';
    $b = isset($bagian[1]) ? mb_substr($bagian[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
}

function badge_harian_portal($st, $status_datang) {
    if ($st === 'H') {
        if ($status_datang === 'Terlambat') {
            return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Terlambat</span>';
        }
        return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>Hadir</span>';
    }
    if ($st === 'S') { return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>Sakit</span>'; }
    if ($st === 'I') { return '<span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10"><span class="w-1.5 h-1.5 rounded-full bg-sky-400"></span>Izin</span>'; }
    if ($st === 'A') { return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>Alpa</span>'; }
    return '<span class="badge border-slate-300 text-slate-500 bg-slate-50"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Belum Ada Data</span>';
}

function badge_status_izin_portal($status) {
    if ($status === 'Menunggu')    { return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10">Menunggu</span>'; }
    if ($status === 'Disetujui')   { return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">Disetujui</span>'; }
    if ($status === 'Ditambahkan') { return '<span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10">Ditambahkan</span>'; }
    return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">Ditolak</span>';
}

$nama_sekolah = get_setting('nama_sekolah', 'Sekolah Nusantara');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Portal Orang Tua - <?php echo htmlspecialchars($APP['nama']); ?></title>

<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<script src="assets/app.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; color: #1e293b; min-height: 100vh; }

  /* ---------- Latar pastel emerald (aksen E-Presensi) ---------- */
  .bg-portal {
    position: fixed; inset: 0; z-index: -2;
    background:
      radial-gradient(1000px 620px at 85% -10%, rgba(16,185,129,.18), transparent 60%),
      radial-gradient(820px 520px at -10% 32%, rgba(56,189,248,.12), transparent 55%),
      radial-gradient(900px 620px at 50% 112%, rgba(139,124,248,.10), transparent 55%),
      linear-gradient(180deg, #f6fdf9 0%, #eff8f3 48%, #eef4fb 100%);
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

  .btn-glossy {
    position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%);
    box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 30px -6px rgba(16,185,129,.45);
    transition: transform .2s ease, filter .2s ease;
  }
  .btn-glossy:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.06); }
  .btn-glossy:disabled { opacity: .4; cursor: not-allowed; }

  .badge { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; border: 1px solid; white-space: nowrap; }
  .tab-anak { transition: all .2s ease; }
  .tab-anak.aktif { color: #fff; background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981 0%, #059669 100%); box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 10px 26px -8px rgba(16,185,129,.55); }
  .inp {
    width: 100%; height: 42px; padding: 0 14px; border-radius: 12px;
    background: rgba(255,255,255,.92); border: 1px solid #dbe2ec;
    color: #1e293b; font-size: 13px; font-weight: 600;
    transition: border .15s ease, box-shadow .15s ease;
  }
  textarea.inp { height: auto; padding: 10px 14px; }
  .inp:focus { outline: none; border-color: rgba(16,185,129,.75); box-shadow: 0 0 0 4px rgba(16,185,129,.14); }
  .lbl { display: block; font-size: 10.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
  select option { color: #1e293b; background: #ffffff; }
  .fade-in { animation: fadein .3s ease both; }
  @keyframes fadein { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  ::-webkit-scrollbar { width: 8px; }
  ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.45); border-radius: 8px; }
</style>
</head>
<body class="font-jakarta">

<div class="bg-portal"></div>
<div class="blob w-[420px] h-[420px] bg-emerald-300 top-[-140px] right-[-100px]"></div>
<div class="blob w-[360px] h-[360px] bg-sky-300 bottom-[-120px] left-[-120px]" style="animation-delay:-6s"></div>

<!-- ================= HEADER ================= -->
<header class="sticky top-0 z-30 glass !bg-white/75 border-b border-slate-200/80">
  <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <div class="w-10 h-10 rounded-xl btn-glossy flex items-center justify-center shrink-0">
        <i data-lucide="scan-line" class="w-5 h-5 text-white"></i>
      </div>
      <div class="min-w-0">
        <h1 class="text-sm sm:text-base font-extrabold text-slate-800 leading-tight truncate"><?php echo htmlspecialchars($APP['nama']); ?></h1>
        <p class="text-[10px] text-slate-400 font-semibold">Portal Orang Tua &bull; <?php echo htmlspecialchars($nama_sekolah); ?></p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <div class="hidden sm:flex items-center gap-2.5 glass rounded-xl px-3 py-2">
        <span class="w-7 h-7 rounded-lg btn-glossy flex items-center justify-center"><i data-lucide="user-round" class="w-3.5 h-3.5 text-white"></i></span>
        <div class="min-w-0">
          <p class="text-[11px] font-extrabold text-slate-800 truncate max-w-[180px]"><?php echo htmlspecialchars($wali_nama); ?></p>
          <p class="text-[9px] text-slate-400 font-semibold">Akun Wali / Orang Tua</p>
        </div>
      </div>
      <a href="admin/logout.php" class="rounded-xl px-3 py-2 text-[11px] font-bold bg-rose-50 border border-rose-200 text-rose-600 flex items-center gap-1.5 hover:bg-rose-100 transition">
        <i data-lucide="log-out" class="w-3.5 h-3.5"></i> Keluar
      </a>
    </div>
  </div>
</header>

<main class="max-w-6xl mx-auto px-4 sm:px-6 py-6">

  <?php if ($flash_ok !== ''): ?>
  <div class="fade-in mb-5 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-emerald-800 leading-snug"><?php echo htmlspecialchars($flash_ok); ?></p>
  </div>
  <?php endif; ?>
  <?php if ($flash_err !== ''): ?>
  <div class="fade-in mb-5 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
    <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
    <p class="text-sm font-semibold text-rose-800 leading-snug"><?php echo htmlspecialchars($flash_err); ?></p>
  </div>
  <?php endif; ?>

  <p class="text-sm font-bold text-slate-500 mb-4 flex items-center gap-2">
    <i data-lucide="users" class="w-4 h-4 text-emerald-600"></i> Pilih anak untuk melihat presensi, poin kedisiplinan, dan mengajukan izin:
  </p>

  <!-- ---------- TAB PER ANAK ---------- -->
  <div class="flex flex-wrap gap-2 mb-5">
    <?php foreach ($anak_list as $idx => $a): ?>
    <button type="button" id="tab-anak-<?php echo $idx; ?>" onclick="pilihAnak(<?php echo $idx; ?>)"
            class="tab-anak <?php echo $idx === 0 ? 'aktif' : 'glass text-slate-600'; ?> rounded-xl px-4 py-2.5 text-xs font-extrabold flex items-center gap-2">
      <i data-lucide="user" class="w-3.5 h-3.5"></i> <?php echo htmlspecialchars($a['nama']); ?>
    </button>
    <?php endforeach; ?>
  </div>

  <?php if (count($anak_list) === 0): ?>
  <div class="glass rounded-2xl p-10 text-center">
    <i data-lucide="user-search" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-sm font-bold text-slate-500 mt-3">Belum ada data anak yang terhubung dengan akun Anda.<br>Silakan hubungi pihak sekolah agar data anak ditautkan pada akun wali ini.</p>
  </div>
  <?php endif; ?>

  <?php foreach ($anak_list as $idx => $a): ?>
  <div id="panel-anak-<?php echo $idx; ?>" class="<?php echo $idx === 0 ? '' : 'hidden'; ?>">

    <!-- ---------- KARTU ANAK + HARI INI ---------- -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">

      <!-- Identitas anak -->
      <div class="glass glass-hover rounded-2xl p-5 text-center">
        <?php if ($a['foto']): ?>
        <img src="<?php echo e($a['foto']); ?>" alt="foto" class="w-20 h-20 rounded-full object-cover ring-4 ring-white shadow-lg mx-auto">
        <?php else: ?>
        <span class="w-20 h-20 rounded-full flex items-center justify-center text-2xl font-extrabold text-white shadow-lg mx-auto" style="background: linear-gradient(180deg, #34d399, #059669);"><?php echo e(inisial_wali($a['nama'])); ?></span>
        <?php endif; ?>
        <h2 class="text-lg font-extrabold text-slate-800 mt-3 leading-tight"><?php echo e($a['nama']); ?></h2>
        <p class="text-xs font-bold text-slate-500 mt-0.5"><?php echo ($a['kelas_nama'] !== null && $a['kelas_nama'] !== '') ? e($a['kelas_nama']) : 'Tanpa Kelas'; ?></p>
        <p class="text-[10px] text-slate-400 font-semibold"><?php echo e((string) $a['identitas'] !== '' ? 'NISN ' . $a['identitas'] : e($a['jenis'])); ?></p>
        <div class="flex items-center justify-center gap-2 mt-3">
          <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10">Pelanggaran <b class="ml-1"><?php echo (int) $a['poin_pelanggaran']; ?></b></span>
          <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">Prestasi <b class="ml-1">+<?php echo (int) $a['poin_prestasi']; ?></b></span>
        </div>
        <?php if ((int) $a['counseling_flag'] === 1): ?>
        <div class="mt-3 rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 flex items-center gap-2 justify-center">
          <i data-lucide="heart-handshake" class="w-4 h-4 text-rose-600"></i>
          <p class="text-[10px] font-bold text-rose-700">Siswa sedang dalam pendampingan BK</p>
        </div>
        <?php endif; ?>
      </div>

      <!-- Hari ini -->
      <div class="glass rounded-2xl p-5 md:col-span-2">
        <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-500 flex items-center gap-2 mb-3">
          <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> Presensi Hari Ini - <?php echo e(nama_hari(date('N'))); ?>, <?php echo e(date('d-m-Y')); ?>
        </p>
        <?php $hi = $a['hari_ini']; ?>
        <?php if ($hi): ?>
        <div class="grid grid-cols-3 gap-3">
          <div class="rounded-xl bg-white/80 border border-slate-100 px-4 py-3">
            <p class="text-[9px] font-extrabold uppercase tracking-wider text-slate-400">Jam Datang</p>
            <p class="text-xl font-extrabold text-slate-800 mt-1"><?php echo $hi['jam_datang'] ? e(date('H:i', strtotime($hi['jam_datang']))) : '-'; ?></p>
          </div>
          <div class="rounded-xl bg-white/80 border border-slate-100 px-4 py-3">
            <p class="text-[9px] font-extrabold uppercase tracking-wider text-slate-400">Jam Pulang</p>
            <p class="text-xl font-extrabold text-slate-800 mt-1"><?php echo $hi['jam_pulang'] ? e(date('H:i', strtotime($hi['jam_pulang']))) : '-'; ?></p>
          </div>
          <div class="rounded-xl bg-white/80 border border-slate-100 px-4 py-3 flex flex-col items-start justify-center">
            <p class="text-[9px] font-extrabold uppercase tracking-wider text-slate-400">Status</p>
            <div class="mt-1"><?php echo badge_harian_portal((string) $hi['status_harian'], (string) $hi['status_datang']); ?></div>
          </div>
        </div>
        <?php if ((string) $hi['status_harian'] === 'H' && $hi['jam_pulang'] === null): ?>
        <p class="text-[11px] text-slate-500 font-semibold mt-3 flex items-center gap-1.5">
          <i data-lucide="door-open" class="w-3.5 h-3.5 text-sky-500"></i> Anak Anda sudah scan datang dan belum scan pulang.
        </p>
        <?php endif; ?>
        <?php else: ?>
        <div class="rounded-xl bg-slate-50 border border-slate-100 px-4 py-6 text-center">
          <i data-lucide="calendar-off" class="w-7 h-7 text-slate-300 mx-auto"></i>
          <p class="text-xs font-bold text-slate-500 mt-2">Belum ada aktivitas presensi hari ini.</p>
        </div>
        <?php endif; ?>

        <!-- Status izin terkirim -->
        <?php if (count($a['izin_terakhir']) > 0): ?>
        <div class="mt-4">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">Pengajuan Izin Terakhir</p>
          <div class="space-y-1.5">
            <?php foreach ($a['izin_terakhir'] as $iz): ?>
            <div class="flex items-center gap-2 bg-white/80 rounded-xl px-3 py-2 border border-slate-100">
              <span class="text-[11px] font-extrabold text-slate-700 whitespace-nowrap"><?php echo e(tgl_id($iz['tanggal'], false)); ?></span>
              <span class="badge <?php echo $iz['jenis'] === 'S' ? 'border-amber-300 text-amber-600 bg-amber-50' : ($iz['jenis'] === 'I' ? 'border-sky-300 text-sky-600 bg-sky-50' : 'border-rose-300 text-rose-600 bg-rose-50'); ?> !text-[10px]"><?php echo e($iz['jenis']); ?></span>
              <span class="text-[10px] text-slate-400 font-semibold truncate flex-1"><?php echo e((string) $iz['keterangan'] !== '' ? $iz['keterangan'] : 'tanpa keterangan'); ?></span>
              <?php echo badge_status_izin_portal($iz['status']); ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- ---------- 7 HARI TERAKHIR + POIN ---------- -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-5">

      <div class="glass rounded-2xl p-5">
        <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-500 flex items-center gap-2 mb-3">
          <i data-lucide="calendar-days" class="w-4 h-4 text-emerald-600"></i> 7 Hari Terakhir
        </p>
        <?php if (count($a['tujuh_hari']) === 0): ?>
        <p class="text-xs text-slate-400 font-semibold py-4 text-center">Belum ada riwayat presensi 7 hari terakhir.</p>
        <?php else: ?>
        <div class="space-y-1.5">
          <?php foreach ($a['tujuh_hari'] as $h): ?>
          <div class="flex items-center gap-2 bg-white/80 rounded-xl px-3 py-2 border border-slate-100">
            <span class="text-[11px] font-extrabold text-slate-700 w-24 whitespace-nowrap"><?php echo e(nama_hari(date('N', strtotime($h['tanggal'])))); ?></span>
            <span class="text-[11px] font-bold text-slate-500 w-20 whitespace-nowrap"><?php echo e(date('d-m-Y', strtotime($h['tanggal']))); ?></span>
            <span class="text-[11px] font-extrabold text-slate-700 w-12"><?php echo $h['jam_datang'] ? e(date('H:i', strtotime($h['jam_datang']))) : '-'; ?></span>
            <span class="text-[11px] font-extrabold text-slate-700 w-12"><?php echo $h['jam_pulang'] ? e(date('H:i', strtotime($h['jam_pulang']))) : '-'; ?></span>
            <span class="ml-auto"><?php echo badge_harian_portal((string) $h['status_harian'], (string) $h['status_datang']); ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <div class="glass rounded-2xl p-5">
        <p class="text-[11px] font-extrabold tracking-wider uppercase text-slate-500 flex items-center gap-2 mb-3">
          <i data-lucide="scale" class="w-4 h-4 text-pink-600"></i> Poin Kedisiplinan
        </p>
        <?php if (count($a['poin_terakhir']) === 0): ?>
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-5 text-center">
          <i data-lucide="sparkles" class="w-6 h-6 text-emerald-600 mx-auto"></i>
          <p class="text-xs font-bold text-emerald-700 mt-1.5">Belum ada catatan poin. Pertahankan kedisiplinan!</p>
        </div>
        <?php else: ?>
        <div class="space-y-1.5">
          <?php foreach ($a['poin_terakhir'] as $p): ?>
          <div class="flex items-center gap-2 bg-white/80 rounded-xl px-3 py-2 border border-slate-100">
            <span class="badge <?php echo $p['jenis'] === 'Pelanggaran' ? 'border-rose-400/40 text-rose-600 bg-rose-400/10' : 'border-emerald-400/40 text-emerald-600 bg-emerald-400/10'; ?> !text-[10px] shrink-0"><?php echo (int) $p['poin'] > 0 ? '+' . (int) $p['poin'] : (int) $p['poin']; ?></span>
            <span class="text-[11px] font-bold text-slate-700 truncate flex-1"><?php echo e($p['aturan_nama']); ?></span>
            <span class="text-[10px] text-slate-400 font-semibold whitespace-nowrap"><?php echo e(tgl_id($p['tanggal'], false)); ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <p class="text-[10px] text-slate-400 font-semibold mt-2">Total pelanggaran <?php echo (int) $a['poin_pelanggaran']; ?> poin &bull; total prestasi +<?php echo (int) $a['poin_prestasi']; ?> poin.</p>
        <?php endif; ?>
      </div>
    </div>

    <!-- ---------- FORM AJUKAN IZIN ---------- -->
    <div class="glass rounded-2xl p-5 sm:p-6 mt-5">
      <div class="flex items-center gap-2 mb-4">
        <span class="w-9 h-9 rounded-xl bg-sky-500/10 border border-sky-500/25 flex items-center justify-center">
          <i data-lucide="file-signature" class="w-4.5 h-4.5 text-sky-600"></i>
        </span>
        <div>
          <h3 class="text-sm font-extrabold text-slate-800 leading-tight">Ajukan Izin untuk <?php echo e($a['nama']); ?></h3>
          <p class="text-[10px] text-slate-400 font-semibold">Pengajuan akan diverifikasi wali kelas di menu Izin Online sekolah</p>
        </div>
      </div>

      <form method="POST" action="portal_ortu.php" autocomplete="off" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <input type="hidden" name="aksi" value="ajukan">
        <input type="hidden" name="anak_id" value="<?php echo (int) $a['id']; ?>">
        <input type="hidden" name="foto_base64" class="foto-b64" value="">

        <div>
          <label class="lbl">Tanggal *</label>
          <input type="date" name="tanggal" required class="inp" value="<?php echo e(date('Y-m-d')); ?>">
        </div>
        <div>
          <label class="lbl">Jenis *</label>
          <select name="jenis" class="inp">
            <option value="S">S - Sakit</option>
            <option value="I">I - Izin</option>
            <option value="A">A - Alpa (tanpa keterangan)</option>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="lbl">Keterangan / Alasan</label>
          <textarea name="keterangan" rows="2" class="inp" placeholder="mis. demam, akan dibawa ke dokter, acara keluarga"></textarea>
        </div>
        <div class="sm:col-span-2">
          <label class="lbl">Foto Surat Keterangan (opsional)</label>
          <div class="flex items-center gap-3">
            <input type="file" accept="image/*" class="foto-input flex-1 text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-sky-500/15 file:border file:border-sky-400/40 file:text-sky-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
            <img class="foto-preview hidden w-14 h-14 rounded-xl object-cover ring-2 ring-white shadow" alt="pratinjau foto">
            <button type="button" class="foto-hapus hidden w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center" title="Buang foto terpilih">
              <i data-lucide="x" class="w-4 h-4"></i>
            </button>
          </div>
          <p class="text-[10px] text-slate-400 mt-1">Foto otomatis dikompresi di browser (maks 250 KB) sebelum dikirim.</p>
        </div>
        <div class="sm:col-span-2">
          <button type="submit" class="w-full h-12 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="send" class="w-4 h-4"></i> Kirim Pengajuan Izin
          </button>
        </div>
      </form>
    </div>
  </div>
  <?php endforeach; ?>

  <p class="text-center text-[10px] text-slate-400 font-medium mt-8">
    Portal Sekolah &bull; <?php echo htmlspecialchars($APP['nama']); ?> &bull; Satu database db_sarpras
  </p>
</main>

<script>
if (window.lucide) { lucide.createIcons(); }

/* ---------- Tab per anak ---------- */
function pilihAnak(idx) {
  document.querySelectorAll('[id^="panel-anak-"]').forEach(function (p) { p.classList.add('hidden'); });
  var panel = document.getElementById('panel-anak-' + idx);
  if (panel) { panel.classList.remove('hidden'); }
  document.querySelectorAll('[id^="tab-anak-"]').forEach(function (t) {
    t.classList.remove('aktif');
    t.classList.add('glass', 'text-slate-600');
  });
  var tab = document.getElementById('tab-anak-' + idx);
  if (tab) {
    tab.classList.add('aktif');
    tab.classList.remove('glass', 'text-slate-600');
  }
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Foto surat: kompresi di browser (tiap form anak) ---------- */
document.querySelectorAll('.foto-input').forEach(function (input) {
  input.addEventListener('change', function () {
    var form = input.closest('form');
    if (!form) { return; }
    var file = input.files && input.files[0] ? input.files[0] : null;
    if (!file) { return; }
    kompresFoto(file, function (dataURL) {
      if (!dataURL) { pesanToast('Foto tidak dapat diproses.', 'salah'); return; }
      form.querySelector('.foto-b64').value = dataURL;
      var p = form.querySelector('.foto-preview');
      p.src = dataURL;
      p.classList.remove('hidden');
      form.querySelector('.foto-hapus').classList.remove('hidden');
    });
  });
});
document.querySelectorAll('.foto-hapus').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var form = btn.closest('form');
    if (!form) { return; }
    form.querySelector('.foto-b64').value = '';
    form.querySelector('.foto-preview').classList.add('hidden');
    btn.classList.add('hidden');
    form.querySelector('.foto-input').value = '';
  });
});
</script>
</body>
</html>
