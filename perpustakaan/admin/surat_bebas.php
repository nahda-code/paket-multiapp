<?php
/* ============================================================
 * E-Perpustakaan - admin/surat_bebas.php
 * SURAT KETERANGAN BEBAS PUSTAKA:
 *   - Cari siswa (GET q) + filter status bersih / menanggung.
 *   - Daftar siswa: jumlah pinjaman aktif -> badge BERSIH /
 *     MASIH MENANGGUNG; siswa bersih bisa dibuatkan surat.
 *   - Buat surat: nomor otomatis {urut3}/PPM/{romawi bulan}/{tahun}
 *     -> INSERT perpus_surat -> redirect ?cetak=ID.
 *   - Mode cetak (GET cetak=ID): halaman surat A4 siap cetak
 *     (@page A4 margin 2cm) dengan kop sekolah + ttd pustakawan.
 *   - Riwayat surat di bawah + cetak ulang.
 * ============================================================ */
require_once '_init.php';

$romawi = array(1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII');
$daftarAlasan = array('Kelas Akhir', 'Mutasi', 'Lainnya');

/* ============================================================
 * MODE CETAK SURAT (GET cetak=ID) - halaman berdiri sendiri
 * ============================================================ */
$cetakId = isset($_GET['cetak']) ? (int) $_GET['cetak'] : 0;
if ($cetakId > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT s.nomor, s.tanggal, s.alasan, u.nama, u.identitas, u.jenis, k.nama AS kelas_nama,
                (SELECT COUNT(*) FROM perpus_pinjam p WHERE p.user_id = u.id AND p.status = 'Dipinjam') AS jml_aktif
         FROM perpus_surat s
         JOIN users u ON u.id = s.user_id
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE s.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $cetakId);
    mysqli_stmt_execute($stmt);
    $surat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$surat) {
        flash_err('Surat tidak ditemukan. Mungkin sudah dihapus.');
        header('Location: surat_bebas.php');
        exit;
    }

    $identSurat = identitas_sekolah();
    $sekolah   = $identSurat['nama_sekolah'];
    $alamat    = $identSurat['sekolah_alamat'];
    $teleponS  = $identSurat['sekolah_telepon'];
    $emailS    = $identSurat['sekolah_email'];
    $logoS     = $identSurat['sekolah_logo'];
    $kalimat   = array(
        'Kelas Akhir' => 'Surat keterangan ini diterbitkan untuk keperluan kelulusan dan pengurusan administrasi kelas akhir.',
        'Mutasi'      => 'Surat keterangan ini diterbitkan untuk keperluan mutasi / pindah sekolah.',
        'Lainnya'     => 'Surat keterangan ini diterbitkan untuk keperluan administrasi sekolah.',
    );
    $kalimatAlasan = isset($kalimat[$surat['alasan']]) ? $kalimat[$surat['alasan']] : 'Surat keterangan ini diterbitkan untuk keperluan administrasi sekolah.';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cetak Surat - <?php echo htmlspecialchars($surat['nomor']); ?></title>
<style>
  @page { size: A4; margin: 2cm; }
  * { box-sizing: border-box; }
  body {
    font-family: 'Times New Roman', Georgia, serif;
    color: #000; background: #f1f5f9; margin: 0; padding: 18px;
  }
  .lembar {
    width: 21cm; max-width: 100%; min-height: 29.7cm; margin: 0 auto;
    background: #fff; padding: 2cm; box-shadow: 0 18px 50px -20px rgba(15,23,42,.35);
  }
  .kop { text-align: center; border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 26px; }
  .kop h1 { font-size: 20pt; margin: 0; letter-spacing: .02em; text-transform: uppercase; }
  .kop h2 { font-size: 13pt; margin: 4px 0 0; font-weight: 700; letter-spacing: .18em; text-transform: uppercase; }
  .kop p  { font-size: 10pt; margin: 4px 0 0; }
  .nomor { text-align: center; font-size: 12pt; line-height: 1.7; margin-bottom: 20px; }
  .judul { text-align: center; font-size: 14pt; font-weight: 700; text-decoration: underline; letter-spacing: .06em; margin-bottom: 22px; }
  .isi   { font-size: 12pt; line-height: 1.9; text-align: justify; }
  .data  { width: 100%; margin: 14px 0 6px 34px; font-size: 12pt; border-collapse: collapse; }
  .data td { padding: 2px 6px; vertical-align: top; }
  .ttd   { margin-top: 40px; width: 100%; border-collapse: collapse; font-size: 12pt; }
  .ttd td { vertical-align: top; text-align: center; width: 50%; }
  .nama-ttd { margin-top: 62px; font-weight: 700; text-decoration: underline; }
  .bilah { position: fixed; left: 0; right: 0; top: 0; z-index: 9;
           background: rgba(15,23,42,.92); color: #fff; padding: 10px 14px;
           display: flex; align-items: center; justify-content: center; gap: 10px;
           font-family: 'Plus Jakarta Sans', sans-serif; font-size: 13px; }
  .bilah button { height: 36px; padding: 0 18px; border-radius: 10px; border: none;
                  font-weight: 800; cursor: pointer; font-size: 12.5px; }
  .bilah .cetak { background: #F59E0B; color: #fff; }
  .bilah .kembali { background: rgba(255,255,255,.15); color: #fff; }
  @media print {
    body { background: #fff; padding: 0; }
    .lembar { width: auto; min-height: auto; box-shadow: none; padding: 0; }
    .bilah { display: none !important; }
  }
</style>
</head>
<body>

<div class="bilah">
  <button type="button" class="cetak" onclick="window.print()">Cetak Surat</button>
  <button type="button" class="kembali" onclick="window.location.href='surat_bebas.php'">Kembali</button>
  <span style="opacity:.7;font-size:11.5px">Kertas A4 - margin 2 cm</span>
</div>

<div class="lembar">
  <!-- KOP SURAT -->
  <div class="kop">
    <table style="width:100%;border-collapse:collapse">
      <tr>
        <td style="width:74px;vertical-align:middle;text-align:center">
          <?php if ($logoS !== ''): ?><img src="<?php echo e($logoS); ?>" alt="Logo" style="width:64px;height:64px;object-fit:contain"><?php endif; ?>
        </td>
        <td style="text-align:center;vertical-align:middle">
          <h1><?php echo htmlspecialchars($sekolah); ?></h1>
          <h2>Perpustakaan Sekolah</h2>
          <?php if ($alamat !== ''): ?>
          <p><?php echo htmlspecialchars($alamat); ?><?php echo ($teleponS !== '') ? ' &bull; Telp. ' . htmlspecialchars($teleponS) : ''; ?></p>
          <?php elseif ($teleponS !== ''): ?>
          <p>Telp. <?php echo htmlspecialchars($teleponS); ?></p>
          <?php endif; ?>
          <?php if ($emailS !== ''): ?>
          <p><?php echo htmlspecialchars($emailS); ?></p>
          <?php endif; ?>
        </td>
        <td style="width:74px"></td>
      </tr>
    </table>
  </div>

  <div class="nomor">
    Nomor&nbsp;&nbsp;: <b><?php echo htmlspecialchars($surat['nomor']); ?></b>
  </div>

  <div class="judul">SURAT KETERANGAN BEBAS PUSTAKA</div>

  <div class="isi">
    Yang bertanda tangan di bawah ini, pustakawan <?php echo htmlspecialchars($sekolah); ?>, menerangkan dengan sesungguhnya bahwa:
    <table class="data">
      <tr><td style="width:160px">Nama</td><td style="width:14px">:</td><td><b><?php echo htmlspecialchars($surat['nama']); ?></b></td></tr>
      <tr><td>NISN / Identitas</td><td>:</td><td><?php echo ($surat['identitas'] !== null && $surat['identitas'] !== '') ? htmlspecialchars($surat['identitas']) : '-'; ?></td></tr>
      <tr><td>Kelas</td><td>:</td><td><?php echo ($surat['kelas_nama'] !== null && $surat['kelas_nama'] !== '') ? htmlspecialchars($surat['kelas_nama']) : '-'; ?></td></tr>
    </table>
    <p>
      berdasarkan catatan sirkulasi perpustakaan, <b>dinyatakan BERSIH</b> dari segala tanggungan perpustakaan
      dan tidak sedang meminjam buku koleksi perpustakaan sekolah.
    </p>
    <p><?php echo htmlspecialchars($kalimatAlasan); ?></p>
    <p>
      Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.
    </p>
  </div>

  <!-- TANDA TANGAN -->
  <table class="ttd">
    <tr>
      <td>&nbsp;</td>
      <td><?php echo htmlspecialchars($sekolah); ?>, <?php echo tgl_id($surat['tanggal'], false); ?><br>Pustakawan</td>
    </tr>
    <tr>
      <td>&nbsp;</td>
      <td class="nama-ttd"><?php echo htmlspecialchars($admin_nama); ?></td>
    </tr>
  </table>
</div>

</body>
</html>
    <?php
    exit;
}

/* ============================================================
 * POST: BUAT SURAT BARU
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $userId  = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
    $alasan  = isset($_POST['alasan']) && in_array($_POST['alasan'], $daftarAlasan, true) ? $_POST['alasan'] : 'Kelas Akhir';

    if ($aksi === 'buat' && $userId > 0) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, nama, jenis,
                (SELECT COUNT(*) FROM perpus_pinjam p WHERE p.user_id = users.id AND p.status = 'Dipinjam') AS jml_aktif
             FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$siswa) {
            flash_err('Siswa tidak ditemukan.');
        } elseif ((int) $siswa['jml_aktif'] > 0) {
            flash_err('<b>' . htmlspecialchars($siswa['nama']) . '</b> masih menanggung <b>' . (int) $siswa['jml_aktif'] .
                      '</b> pinjaman aktif. Terima pengembaliannya dulu sebelum menerbitkan surat bebas pustaka.');
        } else {
            /* Nomor surat otomatis: {urut3}/PPM/{romawi bulan}/{tahun} */
            $tahun = (int) date('Y');
            $urut  = 1;
            $qU = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM perpus_surat WHERE YEAR(tanggal) = $tahun");
            if ($qU) { $urut = (int) mysqli_fetch_assoc($qU)['c'] + 1; }
            $nomor = sprintf('%03d', $urut) . '/PPM/' . $romawi[(int) date('n')] . '/' . $tahun;

            $ins = mysqli_prepare($koneksi,
                "INSERT INTO perpus_surat (nomor, user_id, tanggal, alasan, admin_id) VALUES (?, ?, CURDATE(), ?, ?)");
            mysqli_stmt_bind_param($ins, 'sisi', $nomor, $userId, $alasan, $admin_id);
            if (mysqli_stmt_execute($ins)) {
                $idBaru = (int) mysqli_insert_id($koneksi);
                flash_ok('Surat <b>' . htmlspecialchars($nomor) . '</b> untuk <b>' . htmlspecialchars($siswa['nama']) . '</b> berhasil dibuat.');
                header('Location: surat_bebas.php?cetak=' . $idBaru);
                exit;
            }
            flash_err('Gagal menyimpan surat ke database.');
        }
    }
    header('Location: surat_bebas.php');
    exit;
}

/* ============================================================
 * DAFTAR SISWA + FILTER
 * ============================================================ */
$q      = isset($_GET['q']) ? trim($_GET['q']) : '';
$fstatus = isset($_GET['status']) ? $_GET['status'] : 'semua';
if (!in_array($fstatus, array('semua', 'bersih', 'menanggung'), true)) { $fstatus = 'semua'; }

$sqlWhere = "WHERE u.jenis = 'Siswa'";
if ($q !== '') {
    $sqlWhere .= " AND (u.nama LIKE ? OR u.identitas LIKE ? OR u.kode_kartu LIKE ? OR k.nama LIKE ?)";
}
if ($fstatus === 'bersih') {
    $sqlWhere .= " AND (SELECT COUNT(*) FROM perpus_pinjam p WHERE p.user_id = u.id AND p.status = 'Dipinjam') = 0";
}
if ($fstatus === 'menanggung') {
    $sqlWhere .= " AND (SELECT COUNT(*) FROM perpus_pinjam p WHERE p.user_id = u.id AND p.status = 'Dipinjam') > 0";
}

$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.kode_kartu, k.nama AS kelas_nama,
        (SELECT COUNT(*) FROM perpus_pinjam p WHERE p.user_id = u.id AND p.status = 'Dipinjam') AS jml_aktif
     FROM users u
     LEFT JOIN kelas k ON k.id = u.kelas_id
     $sqlWhere
     ORDER BY u.nama ASC
     LIMIT 400");
if ($q !== '') {
    $kata = '%' . $q . '%';
    mysqli_stmt_bind_param($stmt, 'ssss', $kata, $kata, $kata, $kata);
}
mysqli_stmt_execute($stmt);
$daftarSiswa = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);

/* ---------- Riwayat surat ---------- */
$daftarSurat = array();
$resS = mysqli_query($koneksi,
    "SELECT s.id, s.nomor, s.tanggal, s.alasan, u.nama, k.nama AS kelas_nama
     FROM perpus_surat s
     JOIN users u ON u.id = s.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     ORDER BY s.id DESC
     LIMIT 200");
if ($resS) { while ($r = mysqli_fetch_assoc($resS)) { $daftarSurat[] = $r; } }

$aktif    = 'suratbebas';
$judul    = 'Surat Bebas Pustaka';
$subjudul = 'Terbitkan Surat Keterangan Bebas Pustaka untuk siswa bersih tanggungan (kelas akhir / mutasi)';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= DAFTAR SISWA ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="file-check" class="w-5 h-5 text-rose-500"></i> Cek Tanggungan Siswa
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarSiswa); ?> siswa</span>
      </h2>
      <div class="flex items-center gap-2">
        <form method="GET" action="surat_bebas.php" class="flex items-center gap-2">
          <input type="hidden" name="status" value="<?php echo e($fstatus); ?>">
          <div class="relative">
            <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
            <input name="q" value="<?php echo e($q); ?>" type="text" placeholder="Cari nama / NISN / kelas..."
                   class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-rose-400/60 transition-all" />
          </div>
          <button type="submit" class="h-10 px-3 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-1.5">
            <i data-lucide="search" class="w-3.5 h-3.5"></i> Cari
          </button>
        </form>
        <select onchange="window.location='<?php echo e('surat_bebas.php?status='); ?>' + this.value + '<?php echo ($q !== '') ? e('&q=' . rawurlencode($q)) : ''; ?>'"
                class="h-10 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 px-3">
          <option value="semua"      <?php echo $fstatus === 'semua'      ? 'selected' : ''; ?>>Semua Status</option>
          <option value="bersih"     <?php echo $fstatus === 'bersih'     ? 'selected' : ''; ?>>Bersih Saja</option>
          <option value="menanggung" <?php echo $fstatus === 'menanggung' ? 'selected' : ''; ?>>Masih Menanggung</option>
        </select>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[720px]" id="tabel-siswa">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Nama Siswa</th>
            <th class="px-3 py-3 font-extrabold">NISN</th>
            <th class="px-3 py-3 font-extrabold">Kelas</th>
            <th class="px-3 py-3 font-extrabold">Pinjaman Aktif</th>
            <th class="px-3 py-3 font-extrabold">Status</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftarSiswa) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Tidak ada siswa yang cocok dengan pencarian / filter.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftarSiswa as $s):
              $bersih = (int) $s['jml_aktif'] === 0;
          ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800"><?php echo e($s['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($s['kode_kartu']); ?></p>
            </td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo ($s['identitas'] !== null && $s['identitas'] !== '') ? e($s['identitas']) : '-'; ?></td>
            <td class="px-3 py-3 text-xs font-bold text-slate-600"><?php echo ($s['kelas_nama'] !== null && $s['kelas_nama'] !== '') ? e($s['kelas_nama']) : '-'; ?></td>
            <td class="px-3 py-3 text-center font-extrabold <?php echo $bersih ? 'text-emerald-600' : 'text-rose-600'; ?>" data-nilai="<?php echo (int) $s['jml_aktif']; ?>">
              <?php echo (int) $s['jml_aktif']; ?> buku
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo $bersih ? 'bersih' : 'menanggung'; ?>">
              <?php
              if ($bersih) { echo badge_pill('BERSIH', 'emerald'); }
              else         { echo badge_pill('MASIH MENANGGUNG', 'rose'); }
              ?>
            </td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end">
                <?php if ($bersih): ?>
                <button type="button" onclick='bukaModalSurat(<?php echo json_encode(array(
                    'id' => (int) $s['id'], 'nama' => $s['nama'], 'kelas' => (string) $s['kelas_nama'],
                ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                        class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/40 text-rose-600 text-[11px] font-extrabold hover:bg-rose-500/25 transition inline-flex items-center gap-1">
                  <i data-lucide="file-plus-2" class="w-3 h-3"></i> Buat Surat
                </button>
                <?php else: ?>
                <span class="text-[10px] text-slate-300">Belum bersih</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ================= KARTU INFO ================= -->
  <div class="space-y-5">
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-1">
        <i data-lucide="scroll-text" class="w-5 h-5 text-indigo-500"></i> Tentang Surat Ini
      </h2>
      <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
        Surat Keterangan Bebas Pustaka diberikan kepada siswa yang <b>bersih tanggungan</b>
        (tidak ada pinjaman aktif), biasanya untuk kelas akhir (kelulusan) atau mutasi sekolah.
      </p>
      <div class="space-y-2 text-[11px] font-semibold text-slate-600">
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Nomor surat otomatis: <b>{urut}/PPM/{bulan romawi}/{tahun}</b>.</p>
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Surat hanya bisa dibuat untuk siswa dengan <b>0 pinjaman aktif</b>.</p>
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Setelah dibuat, halaman surat A4 langsung terbuka siap dicetak.</p>
        <p class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Tanda tangan diisi nama petugas yang sedang login.</p>
      </div>
    </div>

    <!-- ================= RIWAYAT SURAT ================= -->
    <div class="glass rounded-2xl p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="font-extrabold flex items-center gap-2">
          <i data-lucide="history" class="w-5 h-5 text-slate-400"></i> Riwayat Surat
          <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarSurat); ?> surat</span>
        </h2>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-riwayat" type="text" placeholder="Cari nomor / nama..."
                 class="w-40 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-indigo-400/60 transition-all" />
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm min-w-[560px]" id="tabel-riwayat">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-500">
              <th class="px-3 py-3 font-extrabold">Nomor Surat</th>
              <th class="px-3 py-3 font-extrabold">Tanggal</th>
              <th class="px-3 py-3 font-extrabold">Nama</th>
              <th class="px-3 py-3 font-extrabold">Alasan</th>
              <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($daftarSurat) === 0): ?>
            <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada surat yang diterbitkan.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftarSurat as $rs): ?>
            <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
              <td class="px-3 py-3 font-extrabold text-rose-700 whitespace-nowrap"><?php echo e($rs['nomor']); ?></td>
              <td class="px-3 py-3 text-xs font-semibold text-slate-600 whitespace-nowrap"><?php echo tgl_id($rs['tanggal'], false); ?></td>
              <td class="px-3 py-3">
                <p class="font-bold text-slate-800"><?php echo e($rs['nama']); ?></p>
                <p class="text-[10px] text-slate-400 font-semibold"><?php echo ($rs['kelas_nama'] !== null && $rs['kelas_nama'] !== '') ? e($rs['kelas_nama']) : '-'; ?></p>
              </td>
              <td class="px-3 py-3 text-xs font-bold text-slate-600"><?php echo e($rs['alasan']); ?></td>
              <td class="px-3 py-3">
                <div class="flex items-center justify-end gap-2">
                  <a href="surat_bebas.php?cetak=<?php echo (int) $rs['id']; ?>" target="_blank" rel="noopener"
                     class="h-8 px-3 rounded-lg bg-sky-500/10 border border-sky-400/40 text-sky-600 text-[11px] font-extrabold hover:bg-sky-500/25 transition inline-flex items-center gap-1">
                    <i data-lucide="printer" class="w-3 h-3"></i> Cetak
                  </a>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ================= MODAL BUAT SURAT ================= -->
<div id="modal-surat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-surat')">
  <div class="modal-kartu" style="max-width:440px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="file-plus-2" class="w-4 h-4 text-rose-600"></i> Buat Surat Bebas Pustaka
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-surat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="surat_bebas.php">
      <div class="modal-isi space-y-3.5">
        <input type="hidden" name="aksi" value="buat">
        <input type="hidden" name="user_id" id="surat-user-id" value="0">
        <div class="rounded-xl border border-emerald-400/30 bg-emerald-400/[0.07] px-4 py-3">
          <p class="text-xs font-bold text-slate-800" id="surat-nama">-</p>
          <p class="text-[11px] text-slate-500 font-semibold mt-0.5" id="surat-kelas">-</p>
          <p class="text-[10px] text-emerald-600 font-extrabold mt-1.5 flex items-center gap-1.5">
            <i data-lucide="badge-check" class="w-3.5 h-3.5"></i> Status: BERSIH tanggungan perpustakaan
          </p>
        </div>
        <div>
          <label class="lbl">Alasan Penerbitan *</label>
          <select name="alasan" class="inp" required>
            <option value="Kelas Akhir">Kelas Akhir (kelulusan)</option>
            <option value="Mutasi">Mutasi / pindah sekolah</option>
            <option value="Lainnya">Lainnya (administrasi sekolah)</option>
          </select>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
          <p class="text-[11px] text-slate-500 font-semibold leading-relaxed">
            Nomor surat dibuat otomatis dengan format <b>{urut}/PPM/{bulan romawi}/{tahun}</b>.
            Halaman surat A4 langsung terbuka setelah disimpan.
          </p>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-surat')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Buat &amp; Cetak
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-siswa', kolomNoSort: [5], perHalaman: [10, 25, 50, 0], awal: 10 });
initTabel({ tabel: '#tabel-riwayat', cari: '#cari-riwayat', kolomNoSort: [4], perHalaman: [5, 10, 25, 0], awal: 5 });

/* ---------- Modal buat surat ---------- */
function bukaModalSurat(d) {
  document.getElementById('surat-user-id').value = d.id;
  document.getElementById('surat-nama').textContent = d.nama;
  document.getElementById('surat-kelas').textContent = d.kelas !== '' ? 'Kelas: ' + d.kelas : 'Tanpa kelas terdaftar';
  bukaModal('modal-surat');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
