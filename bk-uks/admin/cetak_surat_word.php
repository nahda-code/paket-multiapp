<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/cetak_surat_word.php
 * UNDUH SURAT PANGGILAN / UNDANGAN ORANG TUA FORMAT WORD (.doc)
 * (peran: admin, bk)
 * ------------------------------------------------------------
 * - ?id=ID surat -> file .doc siap dibuka & DIEDIT di Microsoft
 *   Word / LibreOffice / WPS oleh Guru BK (menempatkan/menyunting
 *   kop surat, isi, dan tanda tangan sesuai kebutuhan).
 * - KOP SURAT otomatis dari PENGATURAN IDENTITAS SEKOLAH
 *   (nama, alamat, telepon, email, website, logo, kepala sekolah+NIP).
 *   Logo disisipkan sebagai gambar; bila versi Word yang dipakai
 *   tidak menampilkannya, tersedia baris petunjuk "SISIPKAN LOGO"
 *   yang tinggal diganti - mudah diedit.
 * - Tanda tangan: Guru BK (penanda tangan surat) + blok
 *   "Mengetahui - Kepala Sekolah" (nama & NIP dari pengaturan).
 * - Riwayat surat juga bisa diunduh dari menu Surat Panggilan.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'bk'))) {
    flash_err('Unduh surat Word khusus peran Guru BK / Administrator.');
    header('Location: dashboard.php');
    exit;
}

/* ---------- Ambil data surat ---------- */
$surat_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$stmt = mysqli_prepare($koneksi,
    "SELECT sp.id, sp.nomor, sp.tanggal, sp.alasan, sp.poin_total, sp.created_at,
            u.nama, u.identitas, kl.nama AS kelas_nama
     FROM bkuks_surat_panggilan sp
     JOIN users u ON u.id = sp.user_id
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     WHERE sp.id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $surat_id);
mysqli_stmt_execute($stmt);
$surat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$surat) {
    flash_err('Surat panggilan tidak ditemukan.');
    header('Location: surat_panggilan.php');
    exit;
}

$ident = identitas_sekolah();
$kelas_surat = ($surat['kelas_nama'] !== null && $surat['kelas_nama'] !== '') ? $surat['kelas_nama'] : '-';

/* Nama file Word yang rapi */
$nama_file = 'Surat_Panggilan_' . str_replace('/', '-', $surat['nomor']) . '.doc';

/* ------------------------------------------------------------
 * Keluaran .doc (HTML dengan header Microsoft Word).
 * Word membuka file ini sebagai dokumen yang bisa diedit.
 * ------------------------------------------------------------ */
header('Content-Type: application/vnd.ms-word; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nama_file . '"');
header('Cache-Control: max-age=0');
?>
<html xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:w="urn:schemas-microsoft-com:office:word"
      xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta charset="UTF-8">
<title><?php echo e($surat['nomor']); ?></title>
<!--[if gte mso 9]>
<xml><w:WordDocument><w:View>Print</w:View><w:Zoom>100</w:Zoom></w:WordDocument></xml>
<![endif]-->
<style>
  @page { size: 21cm 29.7cm; margin: 2cm 2.4cm 2cm 2.8cm; }
  body  { font-family: 'Times New Roman', Georgia, serif; font-size: 12pt; color: #111111; }
  p     { margin: 0 0 10pt; text-align: justify; line-height: 1.55; }
  .kop-nama  { font-size: 18pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1.5pt; margin: 0; }
  .kop-unit  { font-size: 12pt; font-weight: bold; letter-spacing: 3pt; margin: 4pt 0 0; }
  .kop-detail{ font-size: 9.5pt; color: #333333; margin: 4pt 0 0; }
  .kop-petunjuk { font-size: 8pt; color: #999999; font-style: italic; }
  .judul  { text-align: center; font-size: 14pt; font-weight: bold; text-decoration: underline; letter-spacing: 1pt; margin: 26pt 0 20pt; }
  .tabel-no { border-collapse: collapse; width: 100%; margin-bottom: 4pt; }
  .tabel-no td { padding: 1pt 0; vertical-align: top; font-size: 12pt; }
  .blok-ttd { margin-top: 34pt; width: 300pt; text-align: center; font-size: 12pt; line-height: 1.6; }
  .blok-ttd-bawah { margin-top: 30pt; font-size: 11pt; text-align: justify; color: #555555; }
  .garis-kop  { border: none; border-top: 3px solid #111111; margin: 6pt 0 0; }
  .garis-kop2 { border: none; border-top: 1px solid #111111; margin: 2pt 0 14pt; }
</style>
</head>
<body>

  <!-- ================= KOP SURAT (otomatis dari Pengaturan Identitas Sekolah) ================= -->
  <table style="width:100%;border-collapse:collapse">
    <tr>
      <td style="width:78pt;text-align:center;vertical-align:middle">
        <?php if ($ident['sekolah_logo'] !== ''): ?>
        <img src="<?php echo e($ident['sekolah_logo']); ?>" alt="Logo" style="width:68px;height:68px;object-fit:contain">
        <?php endif; ?>
        <p class="kop-petunjuk" style="text-align:center;margin:2pt 0 0">[SISIPKAN LOGO DI SINI bila gambar tidak tampil]</p>
      </td>
      <td style="text-align:center;vertical-align:middle">
        <p class="kop-nama"><?php echo e($ident['nama_sekolah']); ?></p>
        <?php if ($ident['sekolah_npsn'] !== ''): ?>
        <p class="kop-detail">NPSN: <?php echo e($ident['sekolah_npsn']); ?></p>
        <?php endif; ?>
        <p class="kop-unit">RUANG BIMBINGAN &amp; KONSELING</p>
        <?php if ($ident['sekolah_alamat'] !== ''): ?>
        <p class="kop-detail"><?php echo e($ident['sekolah_alamat']); ?></p>
        <?php endif; ?>
        <p class="kop-detail">
          <?php if ($ident['sekolah_telepon'] !== ''): ?>Telp. <?php echo e($ident['sekolah_telepon']); ?><?php endif; ?>
          <?php if ($ident['sekolah_email'] !== ''): ?><?php echo ($ident['sekolah_telepon'] !== '') ? ' &bull; ' : ''; ?><?php echo e($ident['sekolah_email']); ?><?php endif; ?>
          <?php if ($ident['sekolah_website'] !== ''): ?><?php echo ($ident['sekolah_telepon'] !== '' || $ident['sekolah_email'] !== '') ? ' &bull; ' : ''; ?><?php echo e($ident['sekolah_website']); ?><?php endif; ?>
        </p>
      </td>
    </tr>
  </table>
  <hr class="garis-kop">
  <hr class="garis-kop2">

  <!-- ================= NOMOR & TANGGAL ================= -->
  <table class="tabel-no">
    <tr>
      <td style="width:90pt">Nomor</td><td style="width:14pt">:</td>
      <td><b><?php echo e($surat['nomor']); ?></b></td>
    </tr>
    <tr>
      <td>Tanggal Surat</td><td>:</td>
      <td><?php echo e(tgl_id($surat['created_at'], false)); ?></td>
    </tr>
    <tr>
      <td>Lampiran</td><td>:</td>
      <td>1 (satu) berkas</td>
    </tr>
    <tr>
      <td>Hal</td><td>:</td>
      <td><b>Panggilan Orang Tua/Wali Siswa</b></td>
    </tr>
  </table>

  <!-- ================= JUDUL ================= -->
  <p class="judul">SURAT PANGGILAN ORANG TUA/WALI</p>

  <!-- ================= ISI ================= -->
  <p style="margin-bottom:2pt">Yth. Bapak/Ibu Orang Tua/Wali dari</p>
  <p style="margin-bottom:2pt"><b><?php echo e($surat['nama']); ?></b><?php echo ($kelas_surat !== '-') ? ' &mdash; Kelas ' . e($kelas_surat) : ''; ?></p>
  <p style="margin-bottom:16pt">di&nbsp;&nbsp;Tempat</p>

  <p>Dengan hormat,</p>
  <p><?php echo nl2br(e($surat['alasan'])); ?></p>
  <p>
    Sebagai data pendamping, akumulasi poin kedisiplinan Ananda saat ini tercatat
    <b><?php echo e($surat['poin_total']); ?> poin</b> pada Sistem Portal Sekolah
    <?php echo e($ident['nama_sekolah']); ?>.
  </p>
  <p>
    Sehubungan dengan hal tersebut, kami mengharapkan kehadiran Bapak/Ibu di Ruang Bimbingan &amp; Konseling pada:
  </p>
  <p style="text-align:center"><b>Hari/Tanggal&nbsp;&nbsp;: <?php echo e(tgl_id($surat['tanggal'])); ?></b></p>
  <p>
    Demikian surat panggilan ini kami sampaikan. Atas perhatian dan kehadiran Bapak/Ibu, kami ucapkan terima kasih.
  </p>

  <!-- ================= TANDA TANGAN GURU BK ================= -->
  <div class="blok-ttd">
    <p style="text-align:center;margin:0">Hormat kami,</p>
    <p style="text-align:center;margin:0">Guru Bimbingan &amp; Konseling</p>
    <p style="text-align:center;margin:52pt 0 0"><u><b><?php echo e($admin_nama); ?></b></u></p>
  </div>

  <!-- ================= BLOK MENGETAHUI KEPALA SEKOLAH ================= -->
  <p class="blok-ttd-bawah">
    Mengetahui,<?php if ($ident['sekolah_kepala'] !== ''): ?>
    Kepala <?php echo e($ident['nama_sekolah']); ?> &mdash; <u><b><?php echo e($ident['sekolah_kepala']); ?></b></u><?php echo ($ident['sekolah_kepala_nip'] !== '') ? ', NIP ' . e($ident['sekolah_kepala_nip']) : ''; ?>,
    tanda tangan resmi ditempatkan oleh Bapak/Ibu Kepala Sekolah pada dokumen akhir setelah surat disunting.&nbsp;<?php endif; ?>
    <span style="color:#999999;font-style:italic;font-size:9pt">[Dokumen ini dapat diedit: tempatkan kop, logo, isi surat, dan tanda tangan sesuai kebijakan sekolah.]</span>
  </p>

</body>
</html>
