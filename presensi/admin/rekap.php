<?php
/* ============================================================
 * E-PRESENSI - admin/rekap.php
 * REKAPITULASI PRESENSI & EKSPOR:
 *   - Filter GET: dari/sampai (default awal-akhir bulan ini),
 *     kelas, jenis warga, status (Tepat Waktu/Terlambat/S/I/A)
 *   - Query presensi_log JOIN users LEFT JOIN kelas dengan
 *     kondisi dinamis (prepared statement)
 *   - Kartu ringkasan: total, tepat waktu, terlambat, S, I, A
 *   - Ekspor CSV (?export=csv, filter sama, BOM UTF-8)
 *   - Cetak / PDF via window.print + @media print
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

/* ---------- Validasi filter GET ---------- */
$dari = isset($_GET['dari']) ? trim($_GET['dari']) : date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) { $dari = date('Y-m-01'); }
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) { $sampai = date('Y-m-t'); }
if (strtotime($sampai) < strtotime($dari)) { $bantu = $dari; $dari = $sampai; $sampai = $bantu; }

$kelas_id = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$jenis = isset($_GET['jenis']) ? trim($_GET['jenis']) : '';
if (!in_array($jenis, array('Siswa', 'Guru', 'Staf'), true)) { $jenis = ''; }
$status = isset($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($status, array('Tepat Waktu', 'Terlambat', 'S', 'I', 'A'), true)) { $status = ''; }

/* ============================================================
 * Query rekap dengan kondisi dinamis (prepared statement)
 * ============================================================ */
function query_rekap($dari, $sampai, $kelas_id, $jenis, $status, $batas = 0) {
    global $koneksi;

    $cond  = array("pl.tanggal >= ?", "pl.tanggal <= ?");
    $types = 'ss';
    $vals  = array($dari, $sampai);
    if ($kelas_id > 0) {
        $cond[] = "u.kelas_id = ?";
        $types .= 'i';
        $vals[] = $kelas_id;
    }
    if ($jenis !== '') {
        $cond[] = "u.jenis = ?";
        $types .= 's';
        $vals[] = $jenis;
    }
    if ($status !== '') {
        if ($status === 'Tepat Waktu' || $status === 'Terlambat') {
            $cond[] = "pl.status_datang = ?";
        } else {
            $cond[] = "pl.status_harian = ?";
        }
        $types .= 's';
        $vals[] = $status;
    }

    $sql = "SELECT pl.tanggal, pl.jam_datang, pl.jam_pulang, pl.status_datang, pl.telat_menit,
                   pl.status_harian, pl.sumber, u.nama, u.identitas, u.jenis, u.jabatan,
                   k.nama AS kelas_nama
            FROM presensi_log pl
            JOIN users u ON u.id = pl.user_id
            LEFT JOIN kelas k ON k.id = u.kelas_id
            WHERE " . implode(' AND ', $cond) . "
            ORDER BY pl.tanggal DESC, u.nama ASC";
    if ($batas > 0) { $sql .= " LIMIT " . $batas; }

    $stmt = mysqli_prepare($koneksi, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$vals);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    $hasil = array();
    while ($r = mysqli_fetch_assoc($res)) { $hasil[] = $r; }
    return $hasil;
}

/* ============================================================
 * EKSPOR CSV (sebelum output HTML apa pun)
 * ============================================================ */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap-presensi.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, array('Tanggal', 'Hari', 'Nama', 'Identitas', 'Jenis', 'Kelas/Jabatan',
                        'Jam Datang', 'Jam Pulang', 'Status Datang', 'Telat (menit)',
                        'Status Harian', 'Sumber'), ';', '"');
    $rows = query_rekap($dari, $sampai, $kelas_id, $jenis, $status, 0);
    foreach ($rows as $r) {
        fputcsv($out, array(
            tgl_id($r['tanggal'], false),
            nama_hari(date('N', strtotime($r['tanggal']))),
            $r['nama'],
            (string) $r['identitas'],
            $r['jenis'],
            ($r['kelas_nama'] !== null && $r['kelas_nama'] !== '') ? $r['kelas_nama'] : (string) $r['jabatan'],
            $r['jam_datang'] ? date('H:i', strtotime($r['jam_datang'])) : '',
            $r['jam_pulang'] ? date('H:i', strtotime($r['jam_pulang'])) : '',
            (string) $r['status_datang'],
            (int) $r['telat_menit'],
            (string) $r['status_harian'],
            $r['sumber'],
        ), ';', '"');
    }
    fclose($out);
    exit;
}

/* ============================================================
 * DATA TAMPILAN + RINGKASAN
 * ============================================================ */
$rekap = query_rekap($dari, $sampai, $kelas_id, $jenis, $status, 2000);

$ringkas = array('total' => 0, 'tepat' => 0, 'telat' => 0, 'S' => 0, 'I' => 0, 'A' => 0);
foreach ($rekap as $r) {
    $ringkas['total']++;
    if ($r['status_datang'] === 'Tepat Waktu') { $ringkas['tepat']++; }
    if ($r['status_datang'] === 'Terlambat')   { $ringkas['telat']++; }
    $st = (string) $r['status_harian'];
    if ($st === 'S' || $st === 'I' || $st === 'A') { $ringkas[$st]++; }
}

/* Chip status harian */
function chip_rekap($st) {
    if ($st === 'H') { return badge_pill('Hadir (H)', 'emerald'); }
    if ($st === 'S') { return badge_pill('Sakit (S)', 'amber'); }
    if ($st === 'I') { return badge_pill('Izin (I)', 'sky'); }
    if ($st === 'A') { return badge_pill('Alpa (A)', 'rose'); }
    return badge_pill((string) $st, 'slate');
}

$daftar_kelas = array();
$res = mysqli_query($koneksi,
    "SELECT k.id, k.nama, t.aktif FROM kelas k
     JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
     ORDER BY t.aktif DESC, k.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }

/* Tautan ekspor mempertahankan filter aktif */
$tautan_ekspor = 'rekap.php?export=csv&dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai)
               . '&kelas=' . $kelas_id . '&jenis=' . urlencode($jenis) . '&status=' . urlencode($status);

$aktif    = 'rekap';
$judul    = 'Rekapitulasi & Ekspor';
$subjudul = 'Rekap presensi ' . tgl_id($dari, false) . ' s.d. ' . tgl_id($sampai, false);
require_once '_header.php';
?>

<!-- ---------- FILTER ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 no-print">
  <form method="GET" action="rekap.php" class="flex flex-wrap items-end gap-3">
    <div>
      <label class="lbl">Dari Tanggal</label>
      <input type="date" name="dari" value="<?php echo e($dari); ?>" class="inp !h-10 !w-40">
    </div>
    <div>
      <label class="lbl">Sampai Tanggal</label>
      <input type="date" name="sampai" value="<?php echo e($sampai); ?>" class="inp !h-10 !w-40">
    </div>
    <div>
      <label class="lbl">Kelas</label>
      <select name="kelas" class="inp !h-10 !w-40">
        <option value="0">Semua Kelas</option>
        <?php foreach ($daftar_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>" <?php echo $kelas_id === (int) $k['id'] ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="lbl">Jenis Warga</label>
      <select name="jenis" class="inp !h-10 !w-36">
        <option value="">Semua Jenis</option>
        <option value="Siswa" <?php echo $jenis === 'Siswa' ? 'selected' : ''; ?>>Siswa</option>
        <option value="Guru" <?php echo $jenis === 'Guru' ? 'selected' : ''; ?>>Guru</option>
        <option value="Staf" <?php echo $jenis === 'Staf' ? 'selected' : ''; ?>>Staf</option>
      </select>
    </div>
    <div>
      <label class="lbl">Status</label>
      <select name="status" class="inp !h-10 !w-40">
        <option value="">Semua Status</option>
        <option value="Tepat Waktu" <?php echo $status === 'Tepat Waktu' ? 'selected' : ''; ?>>Tepat Waktu</option>
        <option value="Terlambat" <?php echo $status === 'Terlambat' ? 'selected' : ''; ?>>Terlambat</option>
        <option value="S" <?php echo $status === 'S' ? 'selected' : ''; ?>>Sakit (S)</option>
        <option value="I" <?php echo $status === 'I' ? 'selected' : ''; ?>>Izin (I)</option>
        <option value="A" <?php echo $status === 'A' ? 'selected' : ''; ?>>Alpa (A)</option>
      </select>
    </div>
    <button type="submit" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
      <i data-lucide="filter" class="w-4 h-4"></i> Terapkan
    </button>
    <a href="<?php echo e($tautan_ekspor); ?>" class="h-10 px-4 rounded-xl bg-emerald-500/10 border border-emerald-400/30 text-emerald-700 text-xs font-extrabold flex items-center gap-2 hover:bg-emerald-500/25 transition">
      <i data-lucide="download" class="w-4 h-4"></i> Ekspor CSV
    </a>
    <button type="button" onclick="window.print()" class="h-10 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-2">
      <i data-lucide="printer" class="w-4 h-4 text-slate-500"></i> Cetak / PDF
    </button>
    <div class="w-full sm:w-auto">
      <?php tombol_laporan_format('laporan.php?jenis=presensi_siswa&dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai) . '&kelas=' . $kelas_id, 'Laporan Resmi (PDF/Word/Excel)'); ?>
    </div>
  </form>
</div>

<!-- ---------- KARTU RINGKASAN ---------- -->
<div class="grid grid-cols-3 md:grid-cols-6 gap-4 mb-5">
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total Log</p>
    <p class="text-2xl font-extrabold text-slate-800 mt-1"><?php echo $ringkas['total']; ?></p>
  </div>
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Tepat Waktu</p>
    <p class="text-2xl font-extrabold text-emerald-600 mt-1"><?php echo $ringkas['tepat']; ?></p>
  </div>
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Terlambat</p>
    <p class="text-2xl font-extrabold text-amber-600 mt-1"><?php echo $ringkas['telat']; ?></p>
  </div>
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Sakit (S)</p>
    <p class="text-2xl font-extrabold text-amber-600 mt-1"><?php echo $ringkas['S']; ?></p>
  </div>
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Izin (I)</p>
    <p class="text-2xl font-extrabold text-sky-600 mt-1"><?php echo $ringkas['I']; ?></p>
  </div>
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Alpa (A)</p>
    <p class="text-2xl font-extrabold text-rose-600 mt-1"><?php echo $ringkas['A']; ?></p>
  </div>
</div>

<!-- ---------- TABEL REKAP ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="file-bar-chart" class="w-5 h-5 text-emerald-600"></i> Detail Presensi
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($rekap); ?> baris</span>
    </h2>
    <div class="relative no-print">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-rekap" type="text" placeholder="Cari nama / kelas..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[940px]" id="tabel-rekap">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Kelas / Jabatan</th>
          <th class="px-3 py-3 font-extrabold">Datang</th>
          <th class="px-3 py-3 font-extrabold">Pulang</th>
          <th class="px-3 py-3 font-extrabold">Status Datang</th>
          <th class="px-3 py-3 font-extrabold">Telat (menit)</th>
          <th class="px-3 py-3 font-extrabold">Status Harian</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($rekap) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="9" class="px-3 py-8 text-center text-slate-400">Tidak ada data presensi pada rentang / filter ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($rekap as $r): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($r['tanggal']); ?>">
            <?php echo e(tgl_id($r['tanggal'], false)); ?>
            <span class="block text-[9px] text-slate-400 font-semibold"><?php echo e(nama_hari(date('N', strtotime($r['tanggal'])))); ?></span>
          </td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($r['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e((string) $r['identitas'] !== '' ? $r['identitas'] : '-'); ?></p>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($r['jenis']); ?>"><?php
            if ($r['jenis'] === 'Siswa') { echo badge_pill('Siswa', 'fuchsia'); }
            elseif ($r['jenis'] === 'Guru') { echo badge_pill('Guru', 'indigo'); }
            else { echo badge_pill('Staf', 'slate'); }
          ?></td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e(($r['kelas_nama'] !== null && $r['kelas_nama'] !== '') ? $r['kelas_nama'] : ((string) $r['jabatan'] !== '' ? $r['jabatan'] : '-')); ?></td>
          <td class="px-3 py-3 font-bold text-slate-700" data-nilai="<?php echo e($r['jam_datang'] ? date('H:i', strtotime($r['jam_datang'])) : ''); ?>"><?php echo $r['jam_datang'] ? date('H:i', strtotime($r['jam_datang'])) : '-'; ?></td>
          <td class="px-3 py-3 text-slate-600" data-nilai="<?php echo e($r['jam_pulang'] ? date('H:i', strtotime($r['jam_pulang'])) : ''); ?>"><?php echo $r['jam_pulang'] ? date('H:i', strtotime($r['jam_pulang'])) : '-'; ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $r['status_datang']); ?>"><?php
            if ($r['status_datang'] === 'Tepat Waktu') { echo badge_pill('Tepat Waktu', 'emerald'); }
            elseif ($r['status_datang'] === 'Terlambat') { echo badge_pill('Terlambat', 'amber'); }
            else { echo badge_pill('-', 'slate'); }
          ?></td>
          <td class="px-3 py-3 font-bold <?php echo (int) $r['telat_menit'] > 0 ? 'text-amber-600' : 'text-slate-400'; ?>" data-nilai="<?php echo (int) $r['telat_menit']; ?>"><?php echo (int) $r['telat_menit']; ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $r['status_harian']); ?>"><?php echo chip_rekap((string) $r['status_harian']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($ringkas['total'] > count($rekap)): ?>
  <p class="text-[10px] text-slate-400 mt-3 font-semibold">Menampilkan <?php echo count($rekap); ?> dari <?php echo $ringkas['total']; ?> baris. Gunakan filter lebih spesifik atau Ekspor CSV untuk data lengkap.</p>
  <?php endif; ?>
</div>

<style>
  @media print {
    #sidebar, #sidebar-backdrop, header, footer, .bg-ambient, .blob, .no-print { display: none !important; }
    body { background: #ffffff !important; }
    #area-konten { padding-left: 0 !important; }
    main { padding: 0 !important; max-width: none !important; }
    table { font-size: 10px; }
    th, td { padding: 4px 6px !important; }
  }
</style>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-rekap',
  cari: '#cari-rekap',
  perHalaman: [25, 50, 100, 0],
  awal: 25
});
</script>

<?php require_once '_footer.php'; ?>
