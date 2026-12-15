<?php
/* ============================================================
 * E-SARPRAS - admin/kir.php
 * KIR (Kartu Inventaris Ruangan):
 *   - Dropdown ruangan -> GET ?ruangan=ID -> dokumen KIR A4 siap
 *     cetak (kop, tabel aset, total, ttd) + Ekspor CSV.
 * Scope: kabeng/toolman hanya ruangan yang diampu.
 * ============================================================ */
require_once '_init.php';

/* ---------- Scope ruangan ---------- */
function ruangan_diampu() {
    global $koneksi, $admin_id, $admin_role;
    if ($admin_role === 'admin' || $admin_role === 'sarpras') { return array(); }
    $ids = array();
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $ids[] = (int) $row['id']; }
    return $ids;
}

$ids_diampu = ruangan_diampu();

/* ---------- Opsi ruangan (scope) ---------- */
$res_r = mysqli_query($koneksi,
    "SELECT id, kode, nama, tipe, lokasi FROM ruangan" .
    (count($ids_diampu) > 0 ? " WHERE id IN (" . implode(',', $ids_diampu) . ")" : "") .
    " ORDER BY nama ASC");
$opsi_ruangan = array();
while ($row = mysqli_fetch_assoc($res_r)) { $opsi_ruangan[] = $row; }

/* ============================================================
 * EKSPOR CSV (sebelum layout supaya header murni CSV)
 * ============================================================ */
$f_ruangan = isset($_GET['ruangan']) ? (int) $_GET['ruangan'] : 0;
if ($f_ruangan > 0 && count($ids_diampu) > 0 && !in_array($f_ruangan, $ids_diampu, true)) {
    flash_err('Ruangan tersebut di luar ruangan yang Anda ampu.');
    header('Location: kir.php');
    exit;
}

$ruangan = null;
if ($f_ruangan > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT id, kode, nama, tipe, lokasi FROM ruangan WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $f_ruangan);
    mysqli_stmt_execute($stmt);
    $ruangan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

/* Item pada ruangan terpilih */
$daftar_item = array();
if ($ruangan) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT kode_barang, nama_barang, kategori, tahun_perolehan, kondisi, status
         FROM items WHERE ruangan_id = ?
         ORDER BY kode_barang ASC");
    mysqli_stmt_bind_param($stmt, 'i', $ruangan['id']);
    mysqli_stmt_execute($stmt);
    $res_i = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res_i)) { $daftar_item[] = $row; }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!$ruangan) {
        flash_err('Pilih ruangan dulu untuk ekspor CSV.');
        header('Location: kir.php');
        exit;
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="KIR_' . preg_replace('/[^A-Za-z0-9]+/', '_', $ruangan['kode']) . '_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM agar Excel membaca UTF-8
    $out = fopen('php://output', 'w');
    fputcsv($out, array('KIR', $ruangan['kode'] . ' - ' . $ruangan['nama']), ',', '"', '\\');
    fputcsv($out, array('No', 'Kode Barang', 'Nama Barang', 'Kategori', 'Tahun Perolehan', 'Kondisi', 'Status'), ',', '"', '\\');
    $no = 0;
    foreach ($daftar_item as $it) {
        $no++;
        fputcsv($out, array($no, $it['kode_barang'], $it['nama_barang'], $it['kategori'], (string) $it['tahun_perolehan'], $it['kondisi'], $it['status']), ',', '"', '\\');
    }
    fclose($out);
    exit;
}

$identKIR     = identitas_sekolah();
$nama_sekolah = $identKIR['nama_sekolah'];
$logoKIR      = $identKIR['sekolah_logo'];

$aktif    = 'kir';
$judul    = 'KIR Ruangan';
$subjudul = 'Kartu Inventaris Ruangan - cetak A4 & ekspor CSV';
require '_header.php';
?>

<!-- ================= TOOLBAR ================= -->
<form method="GET" action="kir.php" class="glass rounded-2xl p-4 flex flex-wrap items-end gap-3">
  <div>
    <label class="lbl">Pilih Ruangan</label>
    <select name="ruangan" class="inp !w-72" onchange="this.form.submit()">
      <option value="0">- Pilih ruangan -</option>
      <?php foreach ($opsi_ruangan as $r): ?>
      <option value="<?php echo (int) $r['id']; ?>" <?php echo $f_ruangan === (int) $r['id'] ? 'selected' : ''; ?>><?php echo e($r['kode'] . ' - ' . $r['nama']); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php if ($ruangan): ?>
  <button type="button" onclick="window.print()" class="h-[42px] px-4 rounded-xl btn-glossy text-xs font-extrabold flex items-center gap-2">
    <i data-lucide="printer" class="w-4 h-4"></i> Cetak KIR
  </button>
  <a href="kir.php?ruangan=<?php echo (int) $ruangan['id']; ?>&amp;export=csv" class="h-[42px] px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-700">
    <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-600"></i> Ekspor CSV
  </a>
  <?php endif; ?>
</form>

<?php if (!$ruangan): ?>
<div class="glass rounded-2xl p-5 sm:p-6 mt-5 text-center py-12">
  <i data-lucide="file-text" class="w-10 h-10 text-slate-300 mx-auto"></i>
  <p class="text-sm text-slate-400 font-semibold mt-3">Pilih ruangan di atas untuk menampilkan Kartu Inventaris Ruangan (KIR).</p>
</div>
<?php endif; ?>

<!-- ================= DOKUMEN KIR ================= -->
<?php if ($ruangan): ?>
<div id="kir-cetak" class="bg-white mt-5 rounded-2xl px-8 py-8 shadow-sm border border-slate-200">
  <style>
    #kir-cetak { font-family: 'Times New Roman', Times, serif; color: #111827; }
    #kir-cetak .kop { text-align: center; border-bottom: 3px double #111827; padding-bottom: 10px; margin-bottom: 18px; }
    #kir-cetak .kop h1 { font-size: 17px; font-weight: 700; margin: 0; letter-spacing: .5px; }
    #kir-cetak .kop h2 { font-size: 14px; font-weight: 700; margin: 2px 0 0; }
    #kir-cetak .kop p { font-size: 11px; margin: 3px 0 0; color: #374151; }
    #kir-cetak .judul-kir { text-align: center; font-size: 14px; font-weight: 700; text-decoration: underline; margin: 4px 0 16px; letter-spacing: .5px; }
    #kir-cetak .info-ruangan { font-size: 12px; margin-bottom: 12px; line-height: 1.7; }
    #kir-cetak table.kir-tabel { width: 100%; border-collapse: collapse; font-size: 11px; }
    #kir-cetak table.kir-tabel th, #kir-cetak table.kir-tabel td { border: 1px solid #111827; padding: 6px 8px; vertical-align: top; }
    #kir-cetak table.kir-tabel th { background: #f1f5f9; font-weight: 700; text-align: center; }
    #kir-cetak td.no { text-align: center; width: 34px; }
    #kir-cetak td.kode { font-family: 'Courier New', monospace; font-weight: 700; white-space: nowrap; }
    #kir-cetak .ttd { margin-top: 28px; display: flex; justify-content: flex-end; }
    #kir-cetak .ttd .blok { text-align: center; font-size: 12px; line-height: 1.7; min-width: 220px; }
    #kir-cetak .ttd .garis-ttd { margin-top: 58px; border-top: 1px solid #111827; padding-top: 4px; font-weight: 700; }

    /* ---------- CETAK: hanya dokumen KIR ---------- */
    @media print {
      body * { visibility: hidden !important; }
      #kir-cetak, #kir-cetak * { visibility: visible !important; }
      #kir-cetak {
        position: absolute; left: 0; top: 0; width: 100%;
        border: none !important; box-shadow: none !important; border-radius: 0 !important;
        padding: 0 !important; margin: 0 !important;
      }
      #sidebar, header, footer { display: none !important; }
      #area-konten { padding-left: 0 !important; }
      main { padding: 0 !important; margin: 0 !important; }
      form.glass { display: none !important; }
    }
    @page { size: A4; margin: 2cm; }
  </style>

  <div class="kop">
    <?php if ($logoKIR !== ''): ?><img src="<?php echo e($logoKIR); ?>" alt="Logo" style="width:64px;height:64px;object-fit:contain;margin:0 auto 4px;display:block"><?php endif; ?>
    <h1>KARTU INVENTARIS RUANGAN (KIR)</h1>
    <h2><?php echo e($nama_sekolah); ?></h2>
    <p>Sistem Inventaris &amp; Sarpras Prasarana - E-SARPRAS</p>
  </div>

  <p class="judul-kir">DAFTAR ASET / BARANG INVENTARIS RUANGAN</p>

  <div class="info-ruangan">
    <b>Kode Ruangan&nbsp;&nbsp;: </b><?php echo e($ruangan['kode']); ?><br>
    <b>Nama Ruangan&nbsp;: </b><?php echo e($ruangan['nama']); ?> (<?php echo e($ruangan['tipe']); ?>)<br>
    <b>Lokasi&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: </b><?php echo e($ruangan['lokasi'] ? $ruangan['lokasi'] : '-'); ?><br>
    <b>Tanggal Cetak&nbsp;: </b><?php echo tgl_id(date('Y-m-d'), false); ?>
  </div>

  <table class="kir-tabel">
    <thead>
      <tr>
        <th style="width:34px">No</th>
        <th style="width:110px">Kode Barang</th>
        <th>Nama Barang</th>
        <th style="width:120px">Kategori</th>
        <th style="width:90px">Tahun</th>
        <th style="width:110px">Kondisi</th>
        <th style="width:90px">Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if (count($daftar_item) === 0): ?>
      <tr><td colspan="7" style="text-align:center;padding:18px 0;color:#6b7280">Belum ada aset tercatat pada ruangan ini.</td></tr>
      <?php endif; ?>
      <?php $no = 0; foreach ($daftar_item as $it): $no++; ?>
      <tr>
        <td class="no"><?php echo $no; ?></td>
        <td class="kode"><?php echo e($it['kode_barang']); ?></td>
        <td><?php echo e($it['nama_barang']); ?></td>
        <td><?php echo e($it['kategori']); ?></td>
        <td style="text-align:center"><?php echo e($it['tahun_perolehan'] ? $it['tahun_perolehan'] : '-'); ?></td>
        <td style="text-align:center"><?php echo e($it['kondisi']); ?></td>
        <td style="text-align:center"><?php echo e($it['status']); ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (count($daftar_item) > 0): ?>
      <tr>
        <td colspan="2" style="font-weight:700;text-align:right">TOTAL ASET</td>
        <td colspan="5" style="font-weight:700"><?php echo count($daftar_item); ?> buah barang</td>
      </tr>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="ttd">
    <div class="blok">
      <p><?php echo e($ruangan['lokasi'] ? $ruangan['lokasi'] : 'Sekolah'); ?>, <?php echo tgl_id(date('Y-m-d'), false); ?></p>
      <p>Waka Sarpras / Petugas</p>
      <div class="garis-ttd"><?php echo e($admin_nama); ?></div>
    </div>
  </div>
</div>
<?php endif; ?>

<script src="../assets/tabel.js"></script>
<script>
/* Cetak dokumen KIR via tombol toolbar (window.print) */
</script>

<?php require '_footer.php'; ?>
