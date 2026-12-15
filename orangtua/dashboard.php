<?php
/* ============================================================
 * PORTAL ORANG TUA - orangtua/dashboard.php
 * ------------------------------------------------------------
 * PENCAPAIAN ANAK (lintas aplikasi, satu database):
 *   - PENCAPAIAN BELAJAR : daftar Tujuan Pembelajaran (TP) per
 *     mata pelajaran dengan status KEMAMPUAN (SB/BSH = "Sudah
 *     Mampu") + catatan guru mapel. TANPA ANGKA NILAI sama
 *     sekali — orang tua melihat "anak sudah bisa apa saja".
 *   - PRESENSI   : rekap bulan berjalan + riwayat (data tables).
 *   - KEDISIPLINAN: poin pelanggaran & prestasi + riwayat +
 *     tahap notifikasi WA yang sudah dikirim sekolah.
 *   - PORTOFOLIO : karya digital siswa dari SIAKAD.
 *   - PERPUSTAKAAN: buku yang dipinjam, jatuh tempo & denda.
 *   - CATATAN WALI KELAS (siakad_catatan_wali).
 *   Tombol "Cetak Laporan Pencapaian" membuka laporan.php yang
 *   siap cetak (kop sekolah, tanpa nilai).
 *
 * Akses: wajib $_SESSION['wali_id'] (login orangtua/index.php
 * atau login aplikasi mana pun). Anak diverifikasi milik wali.
 * ============================================================ */
session_start();

if (!isset($_SESSION['wali_id']) || (int) $_SESSION['wali_id'] <= 0) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../koneksi.php';

$wali_id   = (int) $_SESSION['wali_id'];
$wali_nama = isset($_SESSION['wali_nama']) ? $_SESSION['wali_nama'] : 'Orang Tua';

/* ---------- Status capaian dari skala BB/MB/BSH/SB ----------
 * Dikembalikan sebagai label kalimat + ikon + warna. TIDAK ADA
 * angka yang ditampilkan di mana pun. */
function status_capaian($skala) {
    switch ($skala) {
        case 'SB':  return array('label' => 'Sudah Mampu',        'sub' => 'menguasai dengan sangat baik', 'ikon' => 'check-circle-2', 'warna' => 'emerald');
        case 'BSH': return array('label' => 'Sudah Mampu',        'sub' => 'menguasai dengan baik',        'ikon' => 'check-circle-2', 'warna' => 'emerald');
        case 'MB':  return array('label' => 'Sedang Berlatih',    'sub' => 'berkembang, perlu latihan',    'ikon' => 'loader',         'warna' => 'amber');
        case 'BB':  return array('label' => 'Perlu Pendampingan', 'sub' => 'mulai berkenalan, butuh bimbingan', 'ikon' => 'sprout',    'warna' => 'sky');
    }
    return array('label' => 'Belum Dinilai', 'sub' => 'guru belum mencatat kemampuan ini', 'ikon' => 'circle-dashed', 'warna' => 'slate');
}
function kelas_warna_capaian($warna) {
    $peta = array(
        'emerald' => array('bg' => 'bg-emerald-50',    'bd' => 'border-emerald-300',    'tx' => 'text-emerald-700',    'dot' => 'bg-emerald-500'),
        'amber'   => array('bg' => 'bg-amber-50',      'bd' => 'border-amber-300',      'tx' => 'text-amber-700',      'dot' => 'bg-amber-500'),
        'sky'     => array('bg' => 'bg-sky-50',        'bd' => 'border-sky-300',        'tx' => 'text-sky-700',        'dot' => 'bg-sky-500'),
        'slate'   => array('bg' => 'bg-slate-100',     'bd' => 'border-slate-300',      'tx' => 'text-slate-500',      'dot' => 'bg-slate-400'),
    );
    return isset($peta[$warna]) ? $peta[$warna] : $peta['slate'];
}
function inisial($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $hasil = '';
    foreach ($bagian as $b) { $hasil .= mb_strtoupper(mb_substr($b, 0, 1, 'UTF-8'), 'UTF-8'); if (mb_strlen($hasil, 'UTF-8') >= 2) { break; } }
    return $hasil !== '' ? $hasil : '?';
}

/* ============================================================
 * DATA ANAK (wajib milik wali yang login)
 * ============================================================ */
$anak_list = array();
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.kelas_id, u.foto,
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

if (count($anak_list) === 0) {
    /* Wali belum memiliki anak terhubung — tampilkan halaman kosong ramah */
    $ident = identitas_sekolah(true);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Portal Orang Tua</title>'
        . '<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;800&display=swap" rel="stylesheet"></head>'
        . '<body style="font-family:\'Plus Jakarta Sans\',sans-serif;background:#f0fdf4;display:grid;place-items:center;min-height:100vh;margin:0">'
        . '<div style="text-align:center;max-width:420px;padding:24px">'
        . '<div style="width:64px;height:64px;border-radius:20px;background:#d1fae5;display:grid;place-items:center;margin:0 auto 16px">'
        . '<svg xmlns="http://www.w3.org/2000/svg" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 7s.5-2 2.5-2S21 7 21 9c0 2.5-2.5 4-5 4"/><path d="M8 7s-.5-2-2.5-2S3 7 3 9c0 2.5 2.5 4 5 4"/><circle cx="12" cy="16" r="1"/><circle cx="9" cy="13" r="1"/><circle cx="15" cy="13" r="1"/></svg></div>'
        . '<h1 style="font-size:18px;color:#065f46;margin:0 0 8px">Belum Ada Data Anak</h1>'
        . '<p style="font-size:13px;color:#475569;line-height:1.6;margin:0">Akun Anda belum terhubung dengan data siswa manapun. '
        . 'Silakan hubungi wali kelas atau kantor sekolah untuk menghubungkan anak Anda ke akun ini.</p>'
        . '<a href="logout.php" style="display:inline-block;margin-top:18px;padding:10px 18px;border-radius:14px;background:#059669;color:#fff;font-weight:800;font-size:12px;text-decoration:none">Keluar</a>'
        . '</div></body></html>';
    exit;
}

/* ---------- Anak aktif (GET ?anak=) ---------- */
$anak_id_get = (int) (isset($_GET['anak']) ? $_GET['anak'] : 0);
$anak = null;
foreach ($anak_list as $a) { if ((int) $a['id'] === $anak_id_get) { $anak = $a; break; } }
if ($anak === null) { $anak = $anak_list[0]; }
$uid = (int) $anak['id'];

/* ---------- Tahun ajaran aktif ---------- */
$ta = mysqli_fetch_assoc(mysqli_query($koneksi,
    "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1"));
if (!$ta) { $ta = array('id' => 0, 'nama' => '-', 'semester' => 'Ganjil'); }

/* ============================================================
 * KUMPUL DATA ANAK AKTIF
 * ============================================================ */

/* Wali kelas anak (untuk ditampilkan & laporan) */
$wali_kelas_nama = '';
if ($anak['kelas_id'] !== null) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT a.nama FROM kelas k LEFT JOIN admins a ON a.id = k.wali_id WHERE k.id = ? LIMIT 1");
    $kid = (int) $anak['kelas_id'];
    mysqli_stmt_bind_param($stmt, 'i', $kid);
    mysqli_stmt_execute($stmt);
    $wk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($wk && $wk['nama'] !== null && $wk['nama'] !== '') { $wali_kelas_nama = $wk['nama']; }
}

/* --- PRESENSI --- */
$presensi_bulan = array('H' => 0, 'S' => 0, 'I' => 0, 'A' => 0);
$stmt = mysqli_prepare($koneksi,
    "SELECT status_harian, COUNT(*) AS jml FROM presensi_log
     WHERE user_id = ? AND tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
     GROUP BY status_harian");
mysqli_stmt_bind_param($stmt, 'i', $uid);
mysqli_stmt_execute($stmt);
$resB = mysqli_stmt_get_result($stmt);
while ($rB = mysqli_fetch_assoc($resB)) { $st = $rB['status_harian']; if (isset($presensi_bulan[$st])) { $presensi_bulan[$st] = (int) $rB['jml']; } }
$total_hari_sekolah = $presensi_bulan['H'] + $presensi_bulan['S'] + $presensi_bulan['I'] + $presensi_bulan['A'];

$presensi_riwayat = array();
$stmt = mysqli_prepare($koneksi,
    "SELECT tanggal, jam_datang, jam_pulang, status_datang, telat_menit, status_harian, sumber
     FROM presensi_log WHERE user_id = ?
     ORDER BY tanggal DESC, id DESC LIMIT 60");
mysqli_stmt_bind_param($stmt, 'i', $uid);
mysqli_stmt_execute($stmt);
$resP = mysqli_stmt_get_result($stmt);
while ($rP = mysqli_fetch_assoc($resP)) { $presensi_riwayat[] = $rP; }

/* --- POIN KEDISIPLINAN --- */
$poin_riwayat = array();
$stmt = mysqli_prepare($koneksi,
    "SELECT pp.tanggal, pp.poin, pp.catatan, pa.nama AS aturan, pa.jenis
     FROM presensi_poin pp
     LEFT JOIN presensi_aturan pa ON pa.id = pp.aturan_id
     WHERE pp.user_id = ?
     ORDER BY pp.tanggal DESC, pp.id DESC LIMIT 40");
mysqli_stmt_bind_param($stmt, 'i', $uid);
mysqli_stmt_execute($stmt);
$resPt = mysqli_stmt_get_result($stmt);
while ($rPt = mysqli_fetch_assoc($resPt)) { $poin_riwayat[] = $rPt; }

/* Tahap notifikasi WA yang sudah tercapai (presensi_poin_wa) */
$tahap_wa = array();
if (mysqli_query($koneksi, "SELECT 1 FROM presensi_poin_wa LIMIT 1")) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT tahap, poin_total, kirim_pada FROM presensi_poin_wa WHERE user_id = ? ORDER BY kirim_pada ASC");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $resT = mysqli_stmt_get_result($stmt);
    while ($rT = mysqli_fetch_assoc($resT)) { $tahap_wa[] = $rT; }
}

/* --- CAPAIAN BELAJAR (TP per mapel, TANPA angka) --- */
$capaian_mapel = array();
$sudah_mampu_total = 0;
$tercatat_total = 0;
if ($anak['kelas_id'] !== null && (int) $ta['id'] > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT cp.id AS cp_id, cp.deskripsi AS cp_desk, m.id AS mapel_id, m.nama AS mapel, m.kode AS mapel_kode, m.warna
         FROM siakad_cp cp
         JOIN siakad_mapel m ON m.id = cp.mapel_id
         WHERE cp.kelas_id = ? AND cp.tahun_ajaran_id = ?
         ORDER BY m.nama ASC");
    $kid = (int) $anak['kelas_id'];
    $tid = (int) $ta['id'];
    mysqli_stmt_bind_param($stmt, 'ii', $kid, $tid);
    mysqli_stmt_execute($stmt);
    $resCP = mysqli_stmt_get_result($stmt);

    while ($cp = mysqli_fetch_assoc($resCP)) {
        /* TP semester aktif di bawah CP ini */
        $tpSem = array();
        $stmt2 = mysqli_prepare($koneksi,
            "SELECT id, deskripsi FROM siakad_tp WHERE cp_id = ? AND semester = ? ORDER BY id ASC");
        mysqli_stmt_bind_param($stmt2, 'is', $cp['cp_id'], $ta['semester']);
        mysqli_stmt_execute($stmt2);
        $resTP = mysqli_stmt_get_result($stmt2);
        while ($rTP = mysqli_fetch_assoc($resTP)) { $tpSem[] = $rTP; }

        if (count($tpSem) === 0) { continue; }

        /* Nilai skala semua TP anak ini sekaligus (peta tp_id -> skala) */
        $tpIds = array();
        foreach ($tpSem as $t) { $tpIds[] = (int) $t['id']; }
        $in = implode(',', $tpIds);
        $nilaiMap = array();
        $qN = mysqli_query($koneksi,
            "SELECT tp_id, skala FROM siakad_nilai WHERE user_id = $uid AND tp_id IN ($in)");
        if ($qN) { while ($rN = mysqli_fetch_assoc($qN)) { $nilaiMap[(int) $rN['tp_id']] = $rN['skala']; } }

        /* Catatan guru mapel (deskripsi e-rapor) untuk mapel ini */
        $catatanGuru = '';
        $stmt3 = mysqli_prepare($koneksi,
            "SELECT teks FROM siakad_deskripsi WHERE user_id = ? AND mapel_id = ? AND tahun_ajaran_id = ? AND semester = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt3, 'iiis', $uid, $cp['mapel_id'], $tid, $ta['semester']);
        mysqli_stmt_execute($stmt3);
        $dG = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt3));
        if ($dG) { $catatanGuru = $dG['teks']; }

        /* Susun daftar TP + status */
        $daftar = array();
        foreach ($tpSem as $t) {
            $skala = isset($nilaiMap[(int) $t['id']]) ? $nilaiMap[(int) $t['id']] : '';
            $stc = status_capaian($skala);
            $daftar[] = array('deskripsi' => $t['deskripsi'], 'status' => $stc);
            if ($skala === 'SB' || $skala === 'BSH') { $sudah_mampu_total++; }
            if ($skala !== '') { $tercatat_total++; }
        }

        $capaian_mapel[] = array(
            'mapel' => $cp['mapel'], 'kode' => $cp['mapel_kode'], 'warna' => $cp['warna'],
            'cp' => $cp['cp_desk'], 'tp' => $daftar, 'catatan_guru' => $catatanGuru,
        );
    }
}

/* --- CATATAN WALI KELAS --- */
$catatan_wali = array();
if (mysqli_query($koneksi, "SELECT 1 FROM siakad_catatan_wali LIMIT 1")) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT jenis, isi, tindak_lanjut, created_at FROM siakad_catatan_wali
         WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $resC = mysqli_stmt_get_result($stmt);
    while ($rC = mysqli_fetch_assoc($resC)) { $catatan_wali[] = $rC; }
}

/* --- PORTOFOLIO --- */
$portofolio = array();
$qPo = mysqli_query($koneksi,
    "SELECT judul, deskripsi, file, created_at FROM siakad_portofolio
     WHERE user_id = $uid ORDER BY created_at DESC LIMIT 12");
if ($qPo) { while ($rPo = mysqli_fetch_assoc($qPo)) { $portofolio[] = $rPo; } }

/* --- PERPUSTAKAAN --- */
$pinjaman = array();
$qPj = mysqli_query($koneksi,
    "SELECT b.judul, b.penulis, e.kode AS kode_eksemplar, p.tgl_pinjam, p.jatuh_tempo,
            p.tgl_kembali, p.status, p.denda
     FROM perpus_pinjam p
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     WHERE p.user_id = $uid
     ORDER BY p.tgl_pinjam DESC LIMIT 15");
if ($qPj) { while ($rPj = mysqli_fetch_assoc($qPj)) { $pinjaman[] = $rPj; } }
$pinjaman_aktif = 0;
foreach ($pinjaman as $pj) { if ($pj['status'] === 'Dipinjam') { $pinjaman_aktif++; } }

/* --- Prestasi siswa (poin plus) --- */
$poin_plus  = (int) $anak['poin_prestasi'];
$poin_minus = (int) $anak['poin_pelanggaran'];

$ident = identitas_sekolah(true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pencapaian Anak &mdash; Portal Orang Tua <?php echo htmlspecialchars($ident['nama_sekolah']); ?></title>

<script src="https://cdn.tailwindcss.com"></script>
<script>
  tailwind.config = { theme: { extend: { fontFamily: { jakarta: ['"Plus Jakarta Sans"', 'sans-serif'] } } } };
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://unpkg.com/lucide@latest/dist/umd/lucide.min.js"></script>
<script src="../presensi/assets/tabel.js"></script>

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', sans-serif; }
  .blob { position: fixed; border-radius: 9999px; filter: blur(80px); opacity: .35; pointer-events: none; }
  .kartu { background: rgba(255,255,255,.9); border: 1px solid rgba(16,185,129,.18);
           box-shadow: 0 14px 40px -18px rgba(6,78,59,.25); backdrop-filter: blur(10px); }
  .tab-btn { transition: all .18s ease; }
  .tab-btn.aktif { background: linear-gradient(180deg, rgba(255,255,255,.3) 0%, rgba(255,255,255,0) 45%), linear-gradient(180deg, #10b981, #059669);
                   color: #fff !important; box-shadow: 0 10px 24px -8px rgba(5,150,105,.55); }
  .tab-panel { display: none; }
  .tab-panel.aktif { display: block; animation: muncul .28s ease both; }
  @keyframes muncul { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
  .anak-pill { transition: all .18s ease; }
  .anak-pill.aktif { background: #ecfdf5 !important; border-color: #10b981 !important; box-shadow: 0 8px 22px -8px rgba(16,185,129,.5); }
  .tbl-modern th { font-size: 10px; letter-spacing: .06em; text-transform: uppercase; color: #64748b; text-align: left; padding: 9px 12px; background: #f8fafc; }
  .tbl-modern td { padding: 9px 12px; font-size: 12px; color: #334155; border-top: 1px solid #f1f5f9; }
  .tbl-modern tr:hover td { background: #f8fafc; }
  @media print { body { background: #fff !important; } }
</style>
</head>
<body class="min-h-screen bg-gradient-to-br from-emerald-50 via-teal-50/60 to-amber-50 text-slate-800">

<div class="blob w-96 h-96 bg-emerald-300 top-[-140px] right-[-120px]"></div>
<div class="blob w-72 h-72 bg-amber-200 bottom-[-100px] left-[-100px]"></div>

<!-- ============ HEADER ============ -->
<header class="sticky top-0 z-30 bg-white/80 backdrop-blur border-b border-emerald-100">
  <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
      <?php if ($ident['sekolah_logo'] !== ''): ?>
      <img src="<?php echo htmlspecialchars($ident['sekolah_logo']); ?>" alt="Logo" class="w-10 h-10 rounded-xl object-contain bg-white border border-emerald-100 p-0.5 shrink-0">
      <?php else: ?>
      <div class="w-10 h-10 rounded-xl bg-emerald-500 flex items-center justify-center shrink-0"><i data-lucide="heart-handshake" class="w-5 h-5 text-white"></i></div>
      <?php endif; ?>
      <div class="min-w-0">
        <p class="text-sm font-extrabold text-emerald-900 truncate leading-tight">Portal Orang Tua</p>
        <p class="text-[10px] text-slate-400 font-semibold truncate"><?php echo htmlspecialchars($ident['nama_sekolah']); ?></p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <span class="hidden sm:flex items-center gap-1.5 text-[11px] font-bold text-slate-500 bg-slate-100 border border-slate-200 rounded-xl px-3 py-2">
        <i data-lucide="user-round" class="w-3.5 h-3.5 text-emerald-600"></i>
        <span class="max-w-[160px] truncate"><?php echo htmlspecialchars($wali_nama); ?></span>
      </span>
      <a href="laporan.php?anak=<?php echo $uid; ?>" target="_blank" rel="noopener" title="Cetak Laporan Pencapaian"
         class="h-10 px-3.5 rounded-xl bg-amber-100 border border-amber-300 text-amber-700 flex items-center gap-1.5 text-[11px] font-extrabold hover:bg-amber-200 transition">
        <i data-lucide="printer" class="w-4 h-4"></i> <span class="hidden sm:inline">Cetak Laporan</span>
      </a>
      <a href="logout.php" title="Keluar" class="w-10 h-10 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center hover:bg-rose-100 transition">
        <i data-lucide="log-out" class="w-[18px] h-[18px]"></i>
      </a>
    </div>
  </div>
</header>

<main class="relative max-w-6xl mx-auto px-4 sm:px-6 py-6 space-y-6">

  <!-- ============ PILIH ANAK ============ -->
  <?php if (count($anak_list) > 1): ?>
  <div class="flex gap-2.5 overflow-x-auto pb-1">
    <?php foreach ($anak_list as $a): ?>
    <a href="dashboard.php?anak=<?php echo (int) $a['id']; ?>"
       class="anak-pill <?php echo (int) $a['id'] === $uid ? 'aktif' : ''; ?> shrink-0 flex items-center gap-2.5 bg-white/85 border border-slate-200 rounded-2xl pl-2.5 pr-4 py-2 hover:border-emerald-300">
      <?php if ($a['foto'] !== null && $a['foto'] !== ''): ?>
      <img src="../presensi/<?php echo htmlspecialchars($a['foto']); ?>" alt="" class="w-8 h-8 rounded-xl object-cover">
      <?php else: ?>
      <span class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-700 text-[11px] font-extrabold flex items-center justify-center"><?php echo e(inisial($a['nama'])); ?></span>
      <?php endif; ?>
      <span class="text-xs font-extrabold text-slate-700 truncate max-w-[140px]"><?php echo htmlspecialchars($a['nama']); ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- ============ KARTU ANAK + RINGKASAN ============ -->
  <section class="kartu rounded-3xl p-5 sm:p-6">
    <div class="flex flex-col sm:flex-row sm:items-center gap-4">
      <?php if ($anak['foto'] !== null && $anak['foto'] !== ''): ?>
      <img src="../presensi/<?php echo htmlspecialchars($anak['foto']); ?>" alt="" class="w-16 h-16 rounded-2xl object-cover border border-emerald-200 shadow">
      <?php else: ?>
      <div class="w-16 h-16 rounded-2xl bg-emerald-500 text-white text-xl font-extrabold flex items-center justify-center shadow-lg"><?php echo e(inisial($anak['nama'])); ?></div>
      <?php endif; ?>
      <div class="min-w-0 flex-1">
        <h1 class="text-lg sm:text-xl font-extrabold text-slate-800 truncate"><?php echo htmlspecialchars($anak['nama']); ?></h1>
        <p class="text-xs text-slate-500 font-semibold mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-1">
          <span class="inline-flex items-center gap-1"><i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-emerald-500"></i><?php echo $anak['kelas_nama'] !== null ? htmlspecialchars($anak['kelas_nama']) : 'Belum ada kelas'; ?></span>
          <span class="inline-flex items-center gap-1"><i data-lucide="hash" class="w-3.5 h-3.5 text-emerald-500"></i>NISN: <?php echo $anak['identitas'] !== null && $anak['identitas'] !== '' ? htmlspecialchars($anak['identitas']) : '-'; ?></span>
          <?php if ($wali_kelas_nama !== ''): ?>
          <span class="inline-flex items-center gap-1"><i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-500"></i>Wali kelas: <?php echo htmlspecialchars($wali_kelas_nama); ?></span>
          <?php endif; ?>
        </p>
      </div>
      <div class="text-[10px] font-bold text-slate-400 bg-slate-100 border border-slate-200 rounded-xl px-3 py-1.5 text-center">
        T.A. <?php echo htmlspecialchars($ta['nama']); ?><br><?php echo htmlspecialchars($ta['semester']); ?>
      </div>
    </div>

    <!-- Ringkasan tanpa nilai -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mt-5">
      <div class="rounded-2xl border border-emerald-200 bg-emerald-50/70 px-4 py-3">
        <p class="text-[10px] font-extrabold text-emerald-600 uppercase tracking-wide flex items-center gap-1"><i data-lucide="star" class="w-3 h-3"></i>Kemampuan Dikuasai</p>
        <p class="text-lg font-extrabold text-emerald-800 mt-1"><?php echo $sudah_mampu_total; ?> <span class="text-[10px] font-bold text-emerald-500">dari <?php echo $tercatat_total; ?> tujuan pembelajaran</span></p>
      </div>
      <div class="rounded-2xl border border-teal-200 bg-teal-50/70 px-4 py-3">
        <p class="text-[10px] font-extrabold text-teal-600 uppercase tracking-wide flex items-center gap-1"><i data-lucide="calendar-check" class="w-3 h-3"></i>Kehadiran Bulan Ini</p>
        <p class="text-lg font-extrabold text-teal-800 mt-1"><?php echo $presensi_bulan['H']; ?> hari hadir</p>
        <p class="text-[10px] font-bold text-teal-500">S: <?php echo $presensi_bulan['S']; ?> &bull; I: <?php echo $presensi_bulan['I']; ?> &bull; A: <?php echo $presensi_bulan['A']; ?></p>
      </div>
      <div class="rounded-2xl border border-amber-200 bg-amber-50/70 px-4 py-3">
        <p class="text-[10px] font-extrabold text-amber-600 uppercase tracking-wide flex items-center gap-1"><i data-lucide="shield-alert" class="w-3 h-3"></i>Poin Kedisiplinan</p>
        <p class="text-lg font-extrabold text-amber-800 mt-1"><?php echo $poin_minus + $poin_plus; ?> <span class="text-[10px] font-bold text-amber-500">poin</span></p>
        <p class="text-[10px] font-bold text-amber-500">Prestasi +<?php echo $poin_plus; ?> &bull; Pelanggaran <?php echo $poin_minus; ?></p>
      </div>
      <div class="rounded-2xl border border-violet-200 bg-violet-50/70 px-4 py-3">
        <p class="text-[10px] font-extrabold text-violet-600 uppercase tracking-wide flex items-center gap-1"><i data-lucide="book" class="w-3 h-3"></i>Perpustakaan</p>
        <p class="text-lg font-extrabold text-violet-800 mt-1"><?php echo $pinjaman_aktif; ?> <span class="text-[10px] font-bold text-violet-500">buku dipinjam</span></p>
        <p class="text-[10px] font-bold text-violet-500"><?php echo count($portofolio); ?> karya di portofolio</p>
      </div>
    </div>

    <div class="mt-4 rounded-xl border border-sky-200 bg-sky-50 px-4 py-2.5 flex items-start gap-2.5">
      <i data-lucide="info" class="w-4 h-4 text-sky-600 mt-0.5 shrink-0"></i>
      <p class="text-[11px] font-semibold text-sky-800 leading-relaxed">
        Laporan di portal ini menampilkan <b>kemampuan yang sudah dikuasai anak</b> (deskripsi capaian),
        <b>tanpa menampilkan angka nilai</b> — sesuai kebijakan pelaporan sekolah untuk orang tua.
      </p>
    </div>
  </section>

  <!-- ============ TAB NAV ============ -->
  <nav class="flex gap-2 overflow-x-auto pb-1" id="tab-nav">
    <button data-tab="capaian" class="tab-btn aktif shrink-0 h-10 px-4 rounded-xl bg-white/80 border border-slate-200 text-slate-600 text-xs font-extrabold flex items-center gap-1.5"><i data-lucide="sparkles" class="w-4 h-4"></i> Pencapaian Belajar</button>
    <button data-tab="presensi" class="tab-btn shrink-0 h-10 px-4 rounded-xl bg-white/80 border border-slate-200 text-slate-600 text-xs font-extrabold flex items-center gap-1.5"><i data-lucide="calendar-check" class="w-4 h-4"></i> Presensi</button>
    <button data-tab="disiplin" class="tab-btn shrink-0 h-10 px-4 rounded-xl bg-white/80 border border-slate-200 text-slate-600 text-xs font-extrabold flex items-center gap-1.5"><i data-lucide="shield" class="w-4 h-4"></i> Kedisiplinan</button>
    <button data-tab="porto" class="tab-btn shrink-0 h-10 px-4 rounded-xl bg-white/80 border border-slate-200 text-slate-600 text-xs font-extrabold flex items-center gap-1.5"><i data-lucide="folder-heart" class="w-4 h-4"></i> Portofolio</button>
    <button data-tab="perpus" class="tab-btn shrink-0 h-10 px-4 rounded-xl bg-white/80 border border-slate-200 text-slate-600 text-xs font-extrabold flex items-center gap-1.5"><i data-lucide="library" class="w-4 h-4"></i> Perpustakaan</button>
  </nav>

  <!-- ============ TAB: CAPAIAN ============ -->
  <section id="tab-capaian" class="tab-panel aktif space-y-4">

    <?php if (count($capaian_mapel) === 0): ?>
    <div class="kartu rounded-3xl p-8 text-center">
      <i data-lucide="notebook-pen" class="w-10 h-10 text-emerald-300 mx-auto"></i>
      <p class="text-sm font-extrabold text-slate-700 mt-3">Belum Ada Capaian Dicatat</p>
      <p class="text-xs text-slate-500 font-medium mt-1.5 max-w-sm mx-auto">
        Guru & kurikulum belum mengisi tujuan pembelajaran untuk kelas
        <b><?php echo $anak['kelas_nama'] !== null ? htmlspecialchars($anak['kelas_nama']) : '-'; ?></b>
        pada semester <?php echo htmlspecialchars($ta['semester']); ?>. Muncul otomatis setelah diisi.
      </p>
    </div>
    <?php else: ?>
    <?php foreach ($capaian_mapel as $cm): ?>
    <div class="kartu rounded-3xl overflow-hidden">
      <div class="px-5 py-3.5 flex items-center justify-between gap-3 border-b border-slate-100" style="background: linear-gradient(90deg, <?php echo htmlspecialchars($cm['warna']); ?>14 0%, transparent 100%);">
        <div class="flex items-center gap-2.5 min-w-0">
          <span class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0" style="background: <?php echo htmlspecialchars($cm['warna']); ?>1f;">
            <i data-lucide="book-open" class="w-4.5 h-4.5 w-5 h-5" style="color: <?php echo htmlspecialchars($cm['warna']); ?>"></i>
          </span>
          <div class="min-w-0">
            <p class="text-sm font-extrabold text-slate-800 truncate"><?php echo htmlspecialchars($cm['mapel']); ?></p>
            <p class="text-[10px] text-slate-400 font-bold uppercase tracking-wide"><?php echo htmlspecialchars($cm['kode']); ?></p>
          </div>
        </div>
        <?php
        $mampu = 0; $tot = 0;
        foreach ($cm['tp'] as $t) { $tot++; if ($t['status']['label'] === 'Sudah Mampu') { $mampu++; } }
        ?>
        <span class="shrink-0 badge-inline text-[10px] font-extrabold rounded-full px-3 py-1.5 border"
              style="color:<?php echo htmlspecialchars($cm['warna']); ?>; border-color:<?php echo htmlspecialchars($cm['warna']); ?>55; background:<?php echo htmlspecialchars($cm['warna']); ?>14;">
          <?php echo $mampu; ?> dari <?php echo $tot; ?> kemampuan sudah mampu
        </span>
      </div>

      <?php if ($cm['cp'] !== null && trim((string) $cm['cp']) !== ''): ?>
      <p class="px-5 pt-3 text-[11px] text-slate-500 font-medium leading-relaxed">
        <span class="font-extrabold text-slate-600">Capaian pembelajaran:</span> <?php echo e($cm['cp']); ?>
      </p>
      <?php endif; ?>

      <div class="px-4 sm:px-5 py-3 space-y-2">
        <?php foreach ($cm['tp'] as $t): ?>
        <?php $w = kelas_warna_capaian($t['status']['warna']); ?>
        <div class="flex items-start gap-3 rounded-2xl border <?php echo $w['bd']; ?> <?php echo $w['bg']; ?> px-3.5 py-2.5">
          <i data-lucide="<?php echo $t['status']['ikon']; ?>" class="w-4.5 h-4.5 w-5 h-5 mt-0.5 shrink-0 <?php echo $w['tx']; ?>"></i>
          <div class="min-w-0 flex-1">
            <p class="text-xs font-bold text-slate-700 leading-relaxed"><?php echo e($t['deskripsi']); ?></p>
            <p class="text-[10px] font-extrabold <?php echo $w['tx']; ?> mt-0.5">
              <?php echo $t['status']['label']; ?> &mdash; <?php echo $t['status']['sub']; ?>
            </p>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <?php if ($cm['catatan_guru'] !== ''): ?>
      <div class="mx-4 sm:mx-5 mb-4 rounded-2xl bg-white border border-slate-200 px-3.5 py-2.5 flex items-start gap-2.5">
        <i data-lucide="message-square-quote" class="w-4 h-4 text-slate-400 mt-0.5 shrink-0"></i>
        <p class="text-[11px] text-slate-600 font-medium leading-relaxed">
          <span class="font-extrabold text-slate-700">Catatan guru mapel:</span> <?php echo e($cm['catatan_guru']); ?>
        </p>
      </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <?php if (count($catatan_wali) > 0): ?>
    <div class="kartu rounded-3xl p-5">
      <p class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-3">
        <i data-lucide="notebook-sticky" class="w-4 h-4 text-rose-500"></i> Catatan Pembinaan Wali Kelas
      </p>
      <div class="space-y-2.5">
        <?php foreach ($catatan_wali as $cw): ?>
        <div class="rounded-2xl border border-rose-100 bg-rose-50/60 px-3.5 py-2.5">
          <div class="flex items-center justify-between gap-2">
            <span class="text-[10px] font-extrabold text-rose-600 uppercase tracking-wide"><?php echo htmlspecialchars($cw['jenis']); ?></span>
            <span class="text-[10px] font-semibold text-slate-400"><?php echo htmlspecialchars(format_tanggal($cw['created_at'])); ?></span>
          </div>
          <p class="text-xs text-slate-700 font-medium leading-relaxed mt-1"><?php echo e($cw['isi']); ?></p>
          <?php if ($cw['tindak_lanjut'] !== null && $cw['tindak_lanjut'] !== ''): ?>
          <p class="text-[10.5px] text-slate-500 font-semibold mt-1 flex items-center gap-1">
            <i data-lucide="arrow-right-circle" class="w-3 h-3"></i> Tindak lanjut: <?php echo e($cw['tindak_lanjut']); ?>
          </p>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </section>

  <!-- ============ TAB: PRESENSI ============ -->
  <section id="tab-presensi" class="tab-panel space-y-4">
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
      <div class="kartu rounded-2xl px-4 py-3"><p class="text-[10px] font-extrabold text-emerald-600 uppercase">Hadir</p><p class="text-xl font-extrabold text-emerald-700"><?php echo $presensi_bulan['H']; ?></p></div>
      <div class="kartu rounded-2xl px-4 py-3"><p class="text-[10px] font-extrabold text-sky-600 uppercase">Sakit</p><p class="text-xl font-extrabold text-sky-700"><?php echo $presensi_bulan['S']; ?></p></div>
      <div class="kartu rounded-2xl px-4 py-3"><p class="text-[10px] font-extrabold text-amber-600 uppercase">Izin</p><p class="text-xl font-extrabold text-amber-700"><?php echo $presensi_bulan['I']; ?></p></div>
      <div class="kartu rounded-2xl px-4 py-3"><p class="text-[10px] font-extrabold text-rose-600 uppercase">Tanpa Ket.</p><p class="text-xl font-extrabold text-rose-700"><?php echo $presensi_bulan['A']; ?></p></div>
    </div>

    <div class="kartu rounded-3xl p-4 sm:p-5">
      <p class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-1">
        <i data-lucide="history" class="w-4 h-4 text-emerald-600"></i> Riwayat Kehadiran
        <span class="text-[10px] font-bold text-slate-400 normal-case">(maksimal 60 hari terakhir)</span>
      </p>
      <input id="cari-presensi" type="text" placeholder="Cari tanggal / status..."
             class="w-full sm:w-64 h-10 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 mt-2 mb-3">
      <div class="overflow-x-auto">
        <table id="tabel-presensi" class="tbl-modern w-full min-w-[560px]">
          <thead><tr><th>Tanggal</th><th>Datang</th><th>Pulang</th><th>Ketepatan</th><th>Status</th><th>Sumber</th></tr></thead>
          <tbody>
            <?php if (count($presensi_riwayat) === 0): ?>
            <tr><td colspan="6" style="text-align:center;color:#94a3b8;font-weight:600;padding:2rem 0">Belum ada riwayat presensi.</td></tr>
            <?php else: foreach ($presensi_riwayat as $p): ?>
            <tr>
              <td class="font-bold"><?php echo htmlspecialchars(tgl_id($p['tanggal'], true)); ?></td>
              <td><?php echo $p['jam_datang'] !== null ? date('H:i', strtotime($p['jam_datang'])) : '-'; ?></td>
              <td><?php echo $p['jam_pulang'] !== null ? date('H:i', strtotime($p['jam_pulang'])) : '-'; ?></td>
              <td>
                <?php if ($p['status_datang'] === 'Terlambat'): ?>
                <span class="text-rose-600 font-extrabold">Terlambat <?php echo (int) $p['telat_menit']; ?> mnt</span>
                <?php elseif ($p['status_datang'] === 'Tepat Waktu'): ?>
                <span class="text-emerald-600 font-extrabold">Tepat Waktu</span>
                <?php else: ?><span class="text-slate-400">-</span><?php endif; ?>
              </td>
              <td>
                <?php
                $mSt = array('H' => array('Hadir','bg-emerald-50 text-emerald-700 border-emerald-300'),
                             'S' => array('Sakit','bg-sky-50 text-sky-700 border-sky-300'),
                             'I' => array('Izin','bg-amber-50 text-amber-700 border-amber-300'),
                             'A' => array('Alpa','bg-rose-50 text-rose-700 border-rose-300'));
                $stInfo = isset($mSt[$p['status_harian']]) ? $mSt[$p['status_harian']] : array('-', 'bg-slate-50 text-slate-500 border-slate-300');
                ?>
                <span class="text-[10px] font-extrabold rounded-full px-2.5 py-1 border <?php echo $stInfo[1]; ?>"><?php echo $stInfo[0]; ?></span>
              </td>
              <td class="text-slate-400"><?php echo htmlspecialchars($p['sumber']); ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- ============ TAB: KEDISIPLINAN ============ -->
  <section id="tab-disiplin" class="tab-panel space-y-4">

    <?php if (count($tahap_wa) > 0): ?>
    <div class="kartu rounded-3xl p-4 sm:p-5">
      <p class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-2.5">
        <i data-lucide="bell-ring" class="w-4 h-4 text-amber-500"></i> Tahap Tindak Lanjut Sekolah
      </p>
      <div class="space-y-2">
        <?php
        $mTahap = array('wali'   => array('Pembinaan awal oleh wali kelas', 'Sekolah telah menginformasikan ke wali kelas untuk pembinaan di tingkat kelas.'),
                        'bk_sp1' => array('Pendampingan Guru BK', 'Anak didampingi Guru BK. Pemberitahuan telah dikirim ke Anda — belum ada pemanggilan.'),
                        'bk_sp2' => array('Pendampingan intensif (poin berat)', 'Poin anak masuk kategori berat; Guru BK melakukan pendampingan intensif.'));
        foreach ($tahap_wa as $tw):
            $infoT = isset($mTahap[$tw['tahap']]) ? $mTahap[$tw['tahap']] : array(ucfirst($tw['tahap']), '');
        ?>
        <div class="rounded-2xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 flex items-start gap-2.5">
          <i data-lucide="message-circle" class="w-4 h-4 text-amber-600 mt-0.5 shrink-0"></i>
          <div class="min-w-0 flex-1">
            <p class="text-xs font-extrabold text-amber-800"><?php echo $infoT[0]; ?></p>
            <p class="text-[10.5px] text-slate-500 font-medium mt-0.5"><?php echo $infoT[1]; ?></p>
            <p class="text-[10px] font-bold text-amber-500 mt-1"><?php echo htmlspecialchars(format_tanggal($tw['kirim_pada'])); ?></p>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="kartu rounded-3xl p-4 sm:p-5">
      <p class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-1">
        <i data-lucide="shield" class="w-4 h-4 text-rose-500"></i> Riwayat Poin Kedisiplinan
      </p>
      <p class="text-[11px] text-slate-500 font-medium mb-3">Prestasi bernilai plus, pelanggaran bernilai minus. Tindak lanjut sekolah muncul pada kartu di atas.</p>
      <input id="cari-poin" type="text" placeholder="Cari pelanggaran / prestasi..."
             class="w-full sm:w-64 h-10 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 mb-3">
      <div class="overflow-x-auto">
        <table id="tabel-poin" class="tbl-modern w-full min-w-[520px]">
          <thead><tr><th>Tanggal</th><th>Uraian</th><th>Jenis</th><th>Poin</th><th>Catatan</th></tr></thead>
          <tbody>
            <?php if (count($poin_riwayat) === 0): ?>
            <tr><td colspan="5" style="text-align:center;color:#94a3b8;font-weight:600;padding:2rem 0">Tidak ada pencatatan poin. Anak Anda bersih dari catatan kedisiplinan.</td></tr>
            <?php else: foreach ($poin_riwayat as $pr): ?>
            <tr>
              <td class="font-bold whitespace-nowrap"><?php echo htmlspecialchars(tgl_id($pr['tanggal'], false)); ?></td>
              <td class="font-semibold"><?php echo $pr['aturan'] !== null ? e($pr['aturan']) : '-'; ?></td>
              <td>
                <?php if ($pr['jenis'] === 'Prestasi'): ?>
                <span class="text-[10px] font-extrabold rounded-full px-2.5 py-1 border bg-emerald-50 text-emerald-700 border-emerald-300">Prestasi</span>
                <?php else: ?>
                <span class="text-[10px] font-extrabold rounded-full px-2.5 py-1 border bg-rose-50 text-rose-700 border-rose-300">Pelanggaran</span>
                <?php endif; ?>
              </td>
              <td class="font-extrabold <?php echo (int) $pr['poin'] >= 0 ? 'text-emerald-600' : 'text-rose-600'; ?>"><?php echo (int) $pr['poin'] >= 0 ? '+' : ''; ?><?php echo (int) $pr['poin']; ?></td>
              <td class="text-slate-500"><?php echo $pr['catatan'] !== null ? e($pr['catatan']) : '-'; ?></td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- ============ TAB: PORTOFOLIO ============ -->
  <section id="tab-porto" class="tab-panel">
    <?php if (count($portofolio) === 0): ?>
    <div class="kartu rounded-3xl p-8 text-center">
      <i data-lucide="folder-heart" class="w-10 h-10 text-emerald-300 mx-auto"></i>
      <p class="text-sm font-extrabold text-slate-700 mt-3">Belum Ada Karya Tersimpan</p>
      <p class="text-xs text-slate-500 font-medium mt-1.5">Karya anak (tugas, proyek, karya digital) yang diunggah guru akan tampil di sini.</p>
    </div>
    <?php else: ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
      <?php foreach ($portofolio as $po): ?>
      <div class="kartu rounded-2xl p-4 flex flex-col gap-2">
        <div class="flex items-center gap-2">
          <i data-lucide="file-image" class="w-4 h-4 text-violet-500 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-800 truncate"><?php echo e($po['judul']); ?></p>
        </div>
        <?php if ($po['deskripsi'] !== null && $po['deskripsi'] !== ''): ?>
        <p class="text-[11px] text-slate-500 font-medium leading-relaxed line-clamp-2"><?php echo e($po['deskripsi']); ?></p>
        <?php endif; ?>
        <a href="../siakad/<?php echo htmlspecialchars($po['file']); ?>" target="_blank" rel="noopener"
           class="mt-auto inline-flex items-center gap-1 text-[10.5px] font-extrabold text-violet-600 hover:underline">
          <i data-lucide="external-link" class="w-3 h-3"></i> Lihat karya
          <span class="ml-auto text-slate-300 font-bold"><?php echo htmlspecialchars(format_tanggal($po['created_at'], false)); ?></span>
        </a>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <!-- ============ TAB: PERPUSTAKAAN ============ -->
  <section id="tab-perpus" class="tab-panel">
    <div class="kartu rounded-3xl p-4 sm:p-5">
      <p class="text-sm font-extrabold text-slate-800 flex items-center gap-2 mb-1">
        <i data-lucide="library" class="w-4 h-4 text-violet-600"></i> Riwayat Peminjaman Buku
      </p>
      <p class="text-[11px] text-slate-500 font-medium mb-3">Pastikan buku dikembalikan sebelum jatuh tempo agar bebas denda.</p>
      <input id="cari-perpus" type="text" placeholder="Cari judul buku / status..."
             class="w-full sm:w-64 h-10 rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 mb-3">
      <div class="overflow-x-auto">
        <table id="tabel-perpus" class="tbl-modern w-full min-w-[560px]">
          <thead><tr><th>Buku</th><th>Kode</th><th>Pinjam</th><th>Jatuh Tempo</th><th>Status</th><th>Denda</th></tr></thead>
          <tbody>
            <?php if (count($pinjaman) === 0): ?>
            <tr><td colspan="6" style="text-align:center;color:#94a3b8;font-weight:600;padding:2rem 0">Belum ada riwayat peminjaman buku.</td></tr>
            <?php else: foreach ($pinjaman as $pj): ?>
            <?php
            $telat = false;
            if ($pj['status'] === 'Dipinjam' && strtotime($pj['jatuh_tempo']) < strtotime(date('Y-m-d'))) { $telat = true; }
            ?>
            <tr>
              <td class="font-bold max-w-[220px] truncate" title="<?php echo e($pj['judul']); ?>"><?php echo e($pj['judul']); ?></td>
              <td class="text-slate-400 font-semibold"><?php echo e($pj['kode_eksemplar']); ?></td>
              <td class="whitespace-nowrap"><?php echo htmlspecialchars(format_tanggal($pj['tgl_pinjam'], false)); ?></td>
              <td class="whitespace-nowrap font-semibold <?php echo $telat ? 'text-rose-600' : ''; ?>">
                <?php echo htmlspecialchars(format_tanggal($pj['jatuh_tempo'], false)); ?>
              </td>
              <td>
                <?php if ($pj['status'] === 'Dipinjam'): ?>
                <span class="text-[10px] font-extrabold rounded-full px-2.5 py-1 border <?php echo $telat ? 'bg-rose-50 text-rose-700 border-rose-300' : 'bg-teal-50 text-teal-700 border-teal-300'; ?>">
                  <?php echo $telat ? 'Terlambat!' : 'Dipinjam'; ?>
                </span>
                <?php else: ?>
                <span class="text-[10px] font-extrabold rounded-full px-2.5 py-1 border bg-slate-50 text-slate-500 border-slate-300">Kembali</span>
                <?php endif; ?>
              </td>
              <td class="font-extrabold <?php echo (float) $pj['denda'] > 0 ? 'text-rose-600' : 'text-slate-400'; ?>">
                <?php echo (float) $pj['denda'] > 0 ? format_rupiah($pj['denda']) : '-'; ?>
              </td>
            </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- Ajukan izin (link ke portal presensi milik sekolah) -->
  <section class="kartu rounded-3xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-3">
    <div class="flex items-center gap-3 min-w-0 flex-1">
      <span class="w-10 h-10 rounded-2xl bg-sky-100 border border-sky-200 flex items-center justify-center shrink-0">
        <i data-lucide="send" class="w-5 h-5 text-sky-600"></i>
      </span>
      <div class="min-w-0">
        <p class="text-sm font-extrabold text-slate-800">Anak Sakit / Izin / Alpa?</p>
        <p class="text-[11px] text-slate-500 font-medium">Ajukan surat keterangan langsung dari HP — wali kelas akan memverifikasi.</p>
      </div>
    </div>
    <a href="../presensi/portal_ortu.php" target="_blank" rel="noopener"
       class="shrink-0 h-10 px-4 rounded-xl bg-sky-500 text-white text-xs font-extrabold flex items-center justify-center gap-2 shadow-lg shadow-sky-500/30 hover:brightness-110 transition">
      <i data-lucide="paper-plane" class="w-4 h-4"></i> Ajukan Izin
    </a>
  </section>

  <p class="text-center text-[10px] font-semibold text-slate-400 pb-4">
    &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($ident['nama_sekolah']); ?> &bull; Portal Orang Tua &mdash; data bersumber dari E-Presensi, SIAKAD & E-Perpustakaan sekolah.
  </p>
</main>

<script>
if (window.lucide) { lucide.createIcons(); }

/* ---------- Pindah tab ---------- */
(function () {
  var btn = document.querySelectorAll('#tab-nav .tab-btn');
  btn.forEach(function (b) {
    b.addEventListener('click', function () {
      var id = b.getAttribute('data-tab');
      btn.forEach(function (x) { x.classList.toggle('aktif', x === b); });
      document.querySelectorAll('.tab-panel').forEach(function (p) {
        p.classList.toggle('aktif', p.id === 'tab-' + id);
      });
      if (window.lucide) { lucide.createIcons(); }
    });
  });
})();

/* ---------- Data tables ---------- */
document.addEventListener('DOMContentLoaded', function () {
  if (typeof initTabel !== 'function') { return; }
  initTabel({ tabel: '#tabel-presensi', cari: '#cari-presensi', kolomNoSort: [], awal: 10 });
  initTabel({ tabel: '#tabel-poin',     cari: '#cari-poin',     kolomNoSort: [], awal: 10 });
  initTabel({ tabel: '#tabel-perpus',   cari: '#cari-perpus',   kolomNoSort: [], awal: 10 });
});
</script>
</body>
</html>
