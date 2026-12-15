<?php
/* ============================================================
 * PORTAL ORANG TUA - orangtua/laporan.php
 * ------------------------------------------------------------
 * LAPORAN PENCAPAIAN BELAJAR (SIAP CETAK) - TANPA ANGKA NILAI.
 *   - Satu halaman per anak; dibuka dari dashboard (?anak=ID).
 *   - Menampilkan kalimat "sudah bisa melakukan apa saja" dari
 *     data Tujuan Pembelajaran (TP) berstatus SB/BSH, ditambah
 *     daftar kemampuan yang masih berlatih & catatan guru mapel.
 *   - Kop surat otomatis dari Pengaturan Identitas Sekolah
 *     (logo, nama, alamat, telepon, email) + blok tanda tangan
 *     wali kelas, orang tua, dan mengetahui kepala sekolah.
 *   - Dicetak lewat tombol Cetak (window.print) — layout A4.
 * ============================================================ */
session_start();

if (!isset($_SESSION['wali_id']) || (int) $_SESSION['wali_id'] <= 0) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../koneksi.php';

$wali_id   = (int) $_SESSION['wali_id'];
$wali_nama = isset($_SESSION['wali_nama']) ? $_SESSION['wali_nama'] : 'Orang Tua';

/* ---------- Validasi anak milik wali ---------- */
$anak_id_get = (int) (isset($_GET['anak']) ? $_GET['anak'] : 0);
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.kelas_id, u.poin_pelanggaran, u.poin_prestasi,
            k.nama AS kelas_nama
     FROM wali_anak wa
     JOIN users u ON u.id = wa.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE wa.wali_id = ? AND u.id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'ii', $wali_id, $anak_id_get);
mysqli_stmt_execute($stmt);
$anak = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$anak) {
    header('Location: dashboard.php');
    exit;
}
$uid = (int) $anak['id'];

/* ---------- Tahun ajaran aktif ---------- */
$ta = mysqli_fetch_assoc(mysqli_query($koneksi,
    "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1"));
if (!$ta) { $ta = array('id' => 0, 'nama' => '-', 'semester' => 'Ganjil'); }

/* ---------- Wali kelas ---------- */
$wali_kelas_nama = '';
if ($anak['kelas_id'] !== null) {
    $kid = (int) $anak['kelas_id'];
    $stmt = mysqli_prepare($koneksi,
        "SELECT a.nama FROM kelas k LEFT JOIN admins a ON a.id = k.wali_id WHERE k.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $kid);
    mysqli_stmt_execute($stmt);
    $wk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($wk && $wk['nama'] !== null && $wk['nama'] !== '') { $wali_kelas_nama = $wk['nama']; }
}

/* ---------- Presensi bulan berjalan (kalimat ringkas) ---------- */
$pres = array('H' => 0, 'S' => 0, 'I' => 0, 'A' => 0);
$stmt = mysqli_prepare($koneksi,
    "SELECT status_harian, COUNT(*) AS jml FROM presensi_log
     WHERE user_id = ? AND tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
     GROUP BY status_harian");
mysqli_stmt_bind_param($stmt, 'i', $uid);
mysqli_stmt_execute($stmt);
$resB = mysqli_stmt_get_result($stmt);
while ($rB = mysqli_fetch_assoc($resB)) { $st = $rB['status_harian']; if (isset($pres[$st])) { $pres[$st] = (int) $rB['jml']; } }

/* ---------- Capaian per mapel (kalimat kemampuan) ---------- */
$daftar_mapel = array();
if ($anak['kelas_id'] !== null && (int) $ta['id'] > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT cp.id AS cp_id, m.id AS mapel_id, m.nama AS mapel, m.kode AS mapel_kode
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
        $tpSem = array();
        $stmt2 = mysqli_prepare($koneksi,
            "SELECT id, deskripsi FROM siakad_tp WHERE cp_id = ? AND semester = ? ORDER BY id ASC");
        mysqli_stmt_bind_param($stmt2, 'is', $cp['cp_id'], $ta['semester']);
        mysqli_stmt_execute($stmt2);
        $resTP = mysqli_stmt_get_result($stmt2);
        while ($rTP = mysqli_fetch_assoc($resTP)) { $tpSem[] = $rTP; }
        if (count($tpSem) === 0) { continue; }

        $tpIds = array();
        foreach ($tpSem as $t) { $tpIds[] = (int) $t['id']; }
        $in = implode(',', $tpIds);
        $nilaiMap = array();
        $qN = mysqli_query($koneksi,
            "SELECT tp_id, skala FROM siakad_nilai WHERE user_id = $uid AND tp_id IN ($in)");
        if ($qN) { while ($rN = mysqli_fetch_assoc($qN)) { $nilaiMap[(int) $rN['tp_id']] = $rN['skala']; } }

        $sudah = array(); $berlatih = array();
        foreach ($tpSem as $t) {
            $skala = isset($nilaiMap[(int) $t['id']]) ? $nilaiMap[(int) $t['id']] : '';
            if ($skala === 'SB' || $skala === 'BSH') { $sudah[] = $t['deskripsi']; }
            elseif ($skala === 'MB' || $skala === 'BB') { $berlatih[] = $t['deskripsi']; }
        }

        $catatanGuru = '';
        $stmt3 = mysqli_prepare($koneksi,
            "SELECT teks FROM siakad_deskripsi WHERE user_id = ? AND mapel_id = ? AND tahun_ajaran_id = ? AND semester = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt3, 'iiis', $uid, $cp['mapel_id'], $tid, $ta['semester']);
        mysqli_stmt_execute($stmt3);
        $dG = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt3));
        if ($dG) { $catatanGuru = $dG['teks']; }

        /* Tampilkan hanya mapel yang punya kemampuan sudah mampu atau catatan guru */
        if (count($sudah) > 0 || count($berlatih) > 0 || $catatanGuru !== '') {
            $daftar_mapel[] = array(
                'mapel' => $cp['mapel'], 'kode' => $cp['mapel_kode'],
                'sudah' => $sudah, 'berlatih' => $berlatih, 'catatan' => $catatanGuru,
            );
        }
    }
}

/* ---------- Catatan wali kelas ---------- */
$catatan_wali = array();
if (mysqli_query($koneksi, "SELECT 1 FROM siakad_catatan_wali LIMIT 1")) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT jenis, isi, created_at FROM siakad_catatan_wali WHERE user_id = ? ORDER BY created_at DESC LIMIT 6");
    mysqli_stmt_bind_param($stmt, 'i', $uid);
    mysqli_stmt_execute($stmt);
    $resC = mysqli_stmt_get_result($stmt);
    while ($rC = mysqli_fetch_assoc($resC)) { $catatan_wali[] = $rC; }
}

$ident = identitas_sekolah(true);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Laporan Pencapaian &mdash; <?php echo htmlspecialchars($anak['nama']); ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">

<style>
  * { -webkit-tap-highlight-color: transparent; }
  body { font-family: 'Plus Jakarta Sans', 'Segoe UI', sans-serif; background: #e2e8f0; color: #1e293b; margin: 0; }
  .lembar { width: 210mm; max-width: 100%; margin: 14px auto; background: #fff; padding: 14mm 14mm 18mm; box-shadow: 0 20px 60px rgba(15,23,42,.25); }
  /* ---------- KOP SURAT dari identitas sekolah ---------- */
  .kop { display: flex; align-items: center; gap: 12px; border-bottom: 3px double #1e293b; padding-bottom: 10px; }
  .kop img { width: 64px; height: 64px; object-fit: contain; }
  .kop-tengah { flex: 1; text-align: center; line-height: 1.35; }
  .kop-tengah .s1 { font-size: 15px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; }
  .kop-tengah .s2 { font-size: 10px; color: #475569; }
  .kop-tengah .s3 { font-size: 10px; color: #64748b; }
  h1.judul { text-align: center; font-size: 14px; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; margin: 18px 0 4px; }
  p.subjudul { text-align: center; font-size: 10.5px; color: #64748b; margin: 0 0 14px; }
  .ident { width: 100%; font-size: 11px; border-collapse: collapse; margin-bottom: 12px; }
  .ident td { padding: 2.5px 0; vertical-align: top; }
  .ident td.l { width: 32mm; color: #64748b; font-weight: 700; }
  .ident td.v { font-weight: 700; }
  .bagian { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #065f46;
            background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 8px; padding: 6px 10px; margin: 14px 0 8px; }
  .mapel-box { border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; margin-bottom: 9px; page-break-inside: avoid; }
  .mapel-box h3 { margin: 0 0 6px; font-size: 11.5px; font-weight: 800; color: #0f172a; }
  ul.bisa { margin: 4px 0 4px; padding-left: 20px; }
  ul.bisa li { font-size: 10.5px; line-height: 1.55; margin-bottom: 3px; }
  ul.bisa li::marker { color: #059669; }
  ul.latih { margin: 4px 0; padding-left: 20px; color: #475569; }
  ul.latih li { font-size: 10.5px; line-height: 1.5; margin-bottom: 2px; }
  ul.latih li::marker { color: #d97706; }
  .ket-guru { font-size: 10.5px; color: #334155; background: #f8fafc; border-left: 3px solid #6366f1; padding: 6px 9px; border-radius: 0 8px 8px 0; margin-top: 6px; }
  .info-hadir { font-size: 10.5px; color: #0f172a; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 7px 10px; }
  .ttd { width: 100%; border-collapse: collapse; margin-top: 22px; page-break-inside: avoid; }
  .ttd td { width: 33.33%; text-align: center; font-size: 10.5px; vertical-align: top; padding: 0 6px; }
  .ttd .nm { margin-top: 62px; font-weight: 800; border-top: 1px solid #1e293b; display: inline-block; padding-top: 3px; min-width: 150px; }
  .ttd .nip { font-size: 9.5px; color: #64748b; }
  .catatan-wali-item { font-size: 10.5px; line-height: 1.55; border-bottom: 1px dashed #e2e8f0; padding: 4px 0; }
  .tombol-cetak { position: fixed; right: 18px; bottom: 18px; display: flex; gap: 10px; }
  .tombol-cetak a { padding: 11px 20px; border-radius: 14px; font-weight: 800; font-size: 12.5px; text-decoration: none;
                    background: #059669; color: #fff; box-shadow: 0 12px 26px -8px rgba(5,150,105,.6); }
  .tombol-cetak a.kembali { background: #fff; color: #334155; border: 1px solid #cbd5e1; box-shadow: none; }
  .kosong { font-size: 10.5px; color: #64748b; font-style: italic; }
  @media print {
    body { background: #fff; }
    .lembar { box-shadow: none; margin: 0; width: auto; padding: 8mm 12mm; }
    .tombol-cetak { display: none; }
    @page { size: A4; margin: 10mm; }
  }
  @media (max-width: 720px) { .lembar { padding: 20px 14px; } .kop img { width: 46px; height: 46px; } }
</style>
</head>
<body>

<div class="lembar">

  <!-- ============ KOP SEKOLAH ============ -->
  <div class="kop">
    <?php if ($ident['sekolah_logo'] !== ''): ?>
    <img src="<?php echo htmlspecialchars($ident['sekolah_logo']); ?>" alt="Logo">
    <?php endif; ?>
    <div class="kop-tengah">
      <div class="s1"><?php echo htmlspecialchars($ident['nama_sekolah']); ?></div>
      <?php if ($ident['sekolah_alamat'] !== '' || $ident['sekolah_telepon'] !== '' || $ident['sekolah_email'] !== ''): ?>
      <div class="s2">
        <?php if ($ident['sekolah_alamat'] !== ''): ?><?php echo htmlspecialchars($ident['sekolah_alamat']); ?><br><?php endif; ?>
        <?php if ($ident['sekolah_telepon'] !== ''): ?>Telp/WA: <?php echo htmlspecialchars($ident['sekolah_telepon']); ?><?php endif; ?>
        <?php if ($ident['sekolah_email'] !== ''): ?> &bull; <?php echo htmlspecialchars($ident['sekolah_email']); ?><?php endif; ?>
        <?php if ($ident['sekolah_website'] !== ''): ?> &bull; <?php echo htmlspecialchars($ident['sekolah_website']); ?><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php if ($ident['sekolah_npsn'] !== ''): ?>
    <div style="text-align:right;font-size:9.5px;color:#64748b;font-weight:700">NPSN:<br><?php echo htmlspecialchars($ident['sekolah_npsn']); ?></div>
    <?php endif; ?>
  </div>

  <h1 class="judul">Laporan Pencapaian Kemampuan Anak</h1>
  <p class="subjudul">Tahun Ajaran <?php echo htmlspecialchars($ta['nama']); ?> &mdash; Semester <?php echo htmlspecialchars($ta['semester']); ?> &bull; Laporan ini berisi deskripsi kemampuan, tanpa angka nilai</p>

  <!-- ============ IDENTITAS ============ -->
  <table class="ident">
    <tr><td class="l">Nama Anak</td><td class="v">: <?php echo htmlspecialchars($anak['nama']); ?></td>
        <td class="l">Kelas</td><td class="v">: <?php echo $anak['kelas_nama'] !== null ? htmlspecialchars($anak['kelas_nama']) : '-'; ?></td></tr>
    <tr><td class="l">NISN</td><td class="v">: <?php echo $anak['identitas'] !== null && $anak['identitas'] !== '' ? htmlspecialchars($anak['identitas']) : '-'; ?></td>
        <td class="l">Wali Kelas</td><td class="v">: <?php echo $wali_kelas_nama !== '' ? htmlspecialchars($wali_kelas_nama) : '-'; ?></td></tr>
    <tr><td class="l">Diisi oleh</td><td class="v">: <?php echo htmlspecialchars($wali_nama); ?> <span style="color:#94a3b8">(Orang Tua/Wali)</span></td>
        <td class="l">Dicetak</td><td class="v">: <?php echo htmlspecialchars(tgl_id(date('Y-m-d'))); ?></td></tr>
  </table>

  <!-- ============ REKAP KEBIASAAN (bukan nilai) ============ -->
  <div class="bagian">Kebiasaan Datang ke Sekolah (Bulan Ini)</div>
  <div class="info-hadir">
    <?php echo htmlspecialchars($anak['nama']); ?> datang ke sekolah <b><?php echo $pres['H']; ?> hari</b> selama bulan berjalan
    (sakit <?php echo $pres['S']; ?> hari, izin <?php echo $pres['I']; ?> hari, tanpa keterangan <?php echo $pres['A']; ?> hari).
    <?php if ($pres['A'] === 0 && $pres['H'] > 0): ?>Kebiasaan datangnya terjaga dengan baik.&nbsp;<?php endif; ?>
  </div>

  <!-- ============ KEMAMPUAN PER MAPEL ============ -->
  <div class="bagian">Apa yang Sudah Bisa Dilakukan Anak</div>

  <?php if (count($daftar_mapel) === 0): ?>
  <p class="kosong">Guru belum mencatat tujuan pembelajaran / penilaian kemampuan untuk kelas ini pada semester berjalan.
  Laporan akan otomatis terisi setelah guru menginput penilaian di aplikasi SIAKAD sekolah.</p>
  <?php else: ?>
  <?php foreach ($daftar_mapel as $dm): ?>
  <div class="mapel-box">
    <h3><?php echo htmlspecialchars($dm['mapel']); ?></h3>

    <?php if (count($dm['sudah']) > 0): ?>
    <p style="font-size:10.5px;font-weight:800;color:#059669;margin:6px 0 0">Sudah mampu melakukan:</p>
    <ul class="bisa">
      <?php foreach ($dm['sudah'] as $s): ?><li><?php echo htmlspecialchars($s); ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if (count($dm['berlatih']) > 0): ?>
    <p style="font-size:10.5px;font-weight:800;color:#d97706;margin:8px 0 0">Sedang berlatih / perlu pendampingan:</p>
    <ul class="latih">
      <?php foreach ($dm['berlatih'] as $b): ?><li><?php echo htmlspecialchars($b); ?></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>

    <?php if ($dm['catatan'] !== ''): ?>
    <div class="ket-guru"><b>Catatan guru:</b> <?php echo htmlspecialchars($dm['catatan']); ?></div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>

  <!-- ============ CATATAN WALI KELAS ============ -->
  <?php if (count($catatan_wali) > 0): ?>
  <div class="bagian">Catatan Pembinaan Wali Kelas</div>
  <?php foreach ($catatan_wali as $cw): ?>
  <div class="catatan-wali-item">
    <b><?php echo htmlspecialchars($cw['jenis']); ?></b> (<?php echo htmlspecialchars(format_tanggal($cw['created_at'], false)); ?>) &mdash;
    <?php echo htmlspecialchars($cw['isi']); ?>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>

  <!-- ============ TANDA TANGAN ============ -->
  <table class="ttd">
    <tr>
      <td>
        Orang Tua / Wali,
        <div class="nm"><?php echo htmlspecialchars($wali_nama); ?></div>
      </td>
      <td>
        Wali Kelas,
        <div class="nm"><?php echo $wali_kelas_nama !== '' ? htmlspecialchars($wali_kelas_nama) : '( ______________________ )'; ?></div>
      </td>
      <td>
        Mengetahui,<br>Kepala Sekolah,
        <div class="nm"><?php echo $ident['sekolah_kepala'] !== '' ? htmlspecialchars($ident['sekolah_kepala']) : '( ______________________ )'; ?></div>
        <div class="nip"><?php echo $ident['sekolah_kepala_nip'] !== '' ? 'NIP. ' . htmlspecialchars($ident['sekolah_kepala_nip']) : ''; ?></div>
      </td>
    </tr>
  </table>

</div>

<div class="tombol-cetak">
  <a href="dashboard.php?anak=<?php echo $uid; ?>" class="kembali">Kembali</a>
  <a href="javascript:window.print()">Cetak Laporan</a>
</div>

</body>
</html>
