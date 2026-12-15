<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/uks_kunjungan.php
 * LOG KUNJUNGAN UKS: DataTable lengkap dengan filter rentang
 * tanggal & status akhir, kartu ringkasan hari ini, detail modal,
 * dan hapus data (dengan konfirmasi).
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus petugas UKS ---------- */
if (!boleh(array('admin', 'uks'))) {
    flash_err('Khusus petugas UKS.');
    header('Location: dashboard.php');
    exit;
}

$daftar_status = array('Kembali ke Kelas', 'Istirahat di UKS', 'Dipulangkan', 'Dirujuk');

/* ============================================================
 * PROSES POST: HAPUS KUNJUNGAN
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'hapus') {
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $stmt = mysqli_prepare($koneksi, "DELETE FROM bkuks_uks WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
        flash_ok('Data kunjungan UKS berhasil dihapus.');
    } else {
        flash_err('Data kunjungan tidak ditemukan / gagal dihapus.');
    }
    header('Location: uks_kunjungan.php');
    exit;
}

/* ============================================================
 * FILTER GET: rentang tanggal + status
 * ============================================================ */
$tgl_awal  = isset($_GET['awal'])  ? trim((string) $_GET['awal'])  : '';
$tgl_akhir = isset($_GET['akhir']) ? trim((string) $_GET['akhir']) : '';
$f_status  = isset($_GET['status']) ? trim((string) $_GET['status']) : '';

$where  = array();
$types  = '';
$params = array();
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_awal))  { $where[] = 'k.tanggal >= ?';  $types .= 's'; $params[] = $tgl_awal; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_akhir)) { $where[] = 'k.tanggal <= ?';  $types .= 's'; $params[] = $tgl_akhir; }
if ($f_status !== '' && in_array($f_status, $daftar_status, true)) { $where[] = 'k.status_akhir = ?'; $types .= 's'; $params[] = $f_status; }
$sqlWhere = (count($where) > 0) ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT k.id, k.tanggal, k.jam, k.keluhan, k.suhu, k.tensi, k.tindakan,
               k.jumlah_obat, k.status_akhir,
               u.nama, u.identitas, u.kode_kartu, kl.nama AS kelas_nama, o.nama AS obat_nama
        FROM bkuks_uks k
        JOIN users u ON u.id = k.user_id
        LEFT JOIN kelas kl ON kl.id = u.kelas_id
        LEFT JOIN bkuks_obat o ON o.id = k.obat_id
        $sqlWhere
        ORDER BY k.tanggal DESC, k.jam DESC
        LIMIT 500";

$stmt = mysqli_prepare($koneksi, $sql);
if ($stmt && count($params) > 0) {
    $refs = array($stmt, $types);
    foreach ($params as $kunci => $nilai) { $refs[] = &$params[$kunci]; }
    call_user_func_array('mysqli_stmt_bind_param', $refs);
}
if ($stmt) { mysqli_stmt_execute($stmt); $res = mysqli_stmt_get_result($stmt); } else { $res = false; }

$kunjungan = array();
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $kunjungan[] = $row; } }

/* ---------- Badge status akhir ---------- */
function badge_akhir($status) {
    if ($status === 'Kembali ke Kelas') { return badge_pill('Kembali ke Kelas', 'emerald'); }
    if ($status === 'Istirahat di UKS') { return badge_pill('Istirahat di UKS', 'amber'); }
    if ($status === 'Dipulangkan')      { return badge_pill('Dipulangkan', 'sky'); }
    if ($status === 'Dirujuk')          { return badge_pill('Dirujuk', 'rose'); }
    return badge_pill((string) $status, 'slate');
}

/* ---------- Kartu ringkasan hari ini ---------- */
function hitung_hari_ini($statusEkstra) {
    global $koneksi;
    if ($statusEkstra === '') {
        $res = mysqli_query($koneksi, "SELECT COUNT(*) FROM bkuks_uks WHERE tanggal = CURDATE()");
    } else {
        $res = mysqli_query($koneksi, "SELECT COUNT(*) FROM bkuks_uks WHERE tanggal = CURDATE() AND status_akhir = '" . $statusEkstra . "'");
    }
    if (!$res) { return 0; }
    $row = mysqli_fetch_row($res);
    return ($row) ? (int) $row[0] : 0;
}
$ring_total = hitung_hari_ini('');
$ring_istirahat = hitung_hari_ini('Istirahat di UKS');
$ring_pulang    = hitung_hari_ini('Dipulangkan');
$ring_dirujuk   = hitung_hari_ini('Dirujuk');

$aktif    = 'ukskunjungan';
$judul    = 'Log Kunjungan UKS';
$subjudul = 'Riwayat pemeriksaan dan pertolongan pertama di ruang UKS';
require '_header.php';
?>

<!-- ================= RINGKASAN HARI INI ================= -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
  <div class="glass rounded-2xl px-4 py-3.5">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 flex items-center gap-1.5"><i data-lucide="stethoscope" class="w-3.5 h-3.5 text-rose-500"></i> Kunjungan Hari Ini</p>
    <p class="text-2xl font-extrabold text-slate-800 mt-1"><?php echo $ring_total; ?></p>
  </div>
  <div class="glass rounded-2xl px-4 py-3.5">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500 flex items-center gap-1.5"><i data-lucide="armchair" class="w-3.5 h-3.5"></i> Istirahat di UKS</p>
    <p class="text-2xl font-extrabold text-amber-600 mt-1"><?php echo $ring_istirahat; ?></p>
  </div>
  <div class="glass rounded-2xl px-4 py-3.5">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-500 flex items-center gap-1.5"><i data-lucide="home" class="w-3.5 h-3.5"></i> Dipulangkan</p>
    <p class="text-2xl font-extrabold text-sky-600 mt-1"><?php echo $ring_pulang; ?></p>
  </div>
  <div class="glass rounded-2xl px-4 py-3.5">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-500 flex items-center gap-1.5"><i data-lucide="hospital" class="w-3.5 h-3.5"></i> Dirujuk</p>
    <p class="text-2xl font-extrabold text-rose-600 mt-1"><?php echo $ring_dirujuk; ?></p>
  </div>
</div>

<!-- ================= FILTER ================= -->
<div class="glass rounded-2xl p-4 mb-5">
  <form method="GET" action="uks_kunjungan.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end" autocomplete="off">
    <div>
      <label class="lbl">Tanggal Awal</label>
      <input type="date" name="awal" value="<?php echo e($tgl_awal); ?>" class="inp">
    </div>
    <div>
      <label class="lbl">Tanggal Akhir</label>
      <input type="date" name="akhir" value="<?php echo e($tgl_akhir); ?>" class="inp">
    </div>
    <div>
      <label class="lbl">Status Akhir</label>
      <select name="status" class="inp">
        <option value="">Semua Status</option>
        <?php foreach ($daftar_status as $st): ?>
        <option value="<?php echo e($st); ?>" <?php echo ($f_status === $st) ? 'selected' : ''; ?>><?php echo e($st); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="flex gap-2 lg:col-span-2">
      <button type="submit" class="flex-1 h-[42px] btn-glossy rounded-xl text-xs font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="filter" class="w-4 h-4 text-white"></i> Terapkan Filter
      </button>
      <a href="uks_kunjungan.php" class="h-[42px] px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-1.5">
        <i data-lucide="x" class="w-3.5 h-3.5"></i> Reset
      </a>
    </div>
  </form>
</div>

<!-- ================= TABEL KUNJUNGAN ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="clipboard-list" class="w-4 h-4 text-rose-500"></i> Data Kunjungan
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($kunjungan); ?> data</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-kunjungan" type="text" placeholder="Cari nama / keluhan / tindakan..."
             class="w-48 sm:w-64 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-rose-400/60 transition-all">
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[1050px]" id="tabel-kunjungan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Jam</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Keluhan</th>
          <th class="px-3 py-3 font-extrabold">Suhu</th>
          <th class="px-3 py-3 font-extrabold">Tensi</th>
          <th class="px-3 py-3 font-extrabold">Tindakan</th>
          <th class="px-3 py-3 font-extrabold">Obat</th>
          <th class="px-3 py-3 font-extrabold">Status Akhir</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($kunjungan) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="11" class="px-3 py-8 text-center text-slate-400">Belum ada data kunjungan untuk filter ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($kunjungan as $k): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs" data-nilai="<?php echo e(tgl_id($k['tanggal'], false)); ?>"><?php echo e(tgl_id($k['tanggal'], false)); ?></td>
          <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs"><?php echo e(substr((string) $k['jam'], 0, 5)); ?></td>
          <td class="px-3 py-3 font-bold text-slate-800 text-xs">
            <?php echo e($k['nama']); ?>
            <span class="block text-[10px] text-slate-400 font-semibold font-mono"><?php echo e($k['kode_kartu']); ?></span>
          </td>
          <td class="px-3 py-3 text-slate-600 text-xs font-semibold"><?php echo e($k['kelas_nama'] !== null && $k['kelas_nama'] !== '' ? $k['kelas_nama'] : '-'); ?></td>
          <td class="px-3 py-3 text-slate-600 text-xs max-w-[170px] truncate" title="<?php echo e($k['keluhan']); ?>"><?php echo e($k['keluhan'] !== '' ? $k['keluhan'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs font-bold text-slate-700" data-nilai="<?php echo e($k['suhu'] !== null ? $k['suhu'] : ''); ?>"><?php echo e($k['suhu'] !== null ? rtrim(rtrim(number_format((float) $k['suhu'], 1, ',', '.'), '0'), ',') . ' &deg;C' : '-'); ?></td>
          <td class="px-3 py-3 text-xs font-bold text-slate-700"><?php echo e($k['tensi'] !== null && $k['tensi'] !== '' ? $k['tensi'] : '-'); ?></td>
          <td class="px-3 py-3 text-slate-600 text-xs max-w-[160px] truncate" title="<?php echo e($k['tindakan']); ?>"><?php echo e($k['tindakan'] !== null && $k['tindakan'] !== '' ? $k['tindakan'] : '-'); ?></td>
          <td class="px-3 py-3 text-slate-600 text-xs max-w-[130px] truncate" title="<?php echo e($k['obat_nama']); ?>">
            <?php if ($k['obat_nama'] !== null && $k['obat_nama'] !== ''): ?>
              <?php echo e($k['obat_nama']); ?> <span class="text-[10px] text-slate-400 font-bold">(x<?php echo e(rtrim(rtrim(number_format((float) $k['jumlah_obat'], 1, ',', '.'), '0'), ',')); ?>)</span>
            <?php else: ?>
              -
            <?php endif; ?>
          </td>
          <td class="px-3 py-3"><?php echo badge_akhir($k['status_akhir']); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Lihat detail"
                      onclick="bukaDetail(this)"
                      data-tanggal="<?php echo e(tgl_id($k['tanggal'], false)); ?>"
                      data-jam="<?php echo e(substr((string) $k['jam'], 0, 5)); ?>"
                      data-nama="<?php echo e($k['nama']); ?>"
                      data-kelas="<?php echo e($k['kelas_nama'] !== null && $k['kelas_nama'] !== '' ? $k['kelas_nama'] : '-'); ?>"
                      data-kode="<?php echo e($k['kode_kartu']); ?>"
                      data-keluhan="<?php echo e($k['keluhan']); ?>"
                      data-suhu="<?php echo e($k['suhu'] !== null ? rtrim(rtrim(number_format((float) $k['suhu'], 1, ',', '.'), '0'), ',') . ' &deg;C' : '-'); ?>"
                      data-tensi="<?php echo e($k['tensi'] !== null && $k['tensi'] !== '' ? $k['tensi'] : '-'); ?>"
                      data-tindakan="<?php echo e($k['tindakan'] !== null && $k['tindakan'] !== '' ? $k['tindakan'] : '-'); ?>"
                      data-obat="<?php echo e($k['obat_nama'] !== null && $k['obat_nama'] !== '' ? $k['obat_nama'] . ' (x' . rtrim(rtrim(number_format((float) $k['jumlah_obat'], 1, ',', '.'), '0'), ',') . ')' : '-'); ?>"
                      data-status="<?php echo e($k['status_akhir']); ?>"
                      class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                <i data-lucide="eye" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="uks_kunjungan.php" onsubmit="return confirm('Yakin hapus data kunjungan ini?');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $k['id']; ?>">
                <button type="submit" title="Hapus data kunjungan"
                        class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                  <i data-lucide="trash-2" class="w-4 h-4"></i>
                </button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL DETAIL ================= -->
<div id="modal-detail" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-detail')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="stethoscope" class="w-4 h-4 text-rose-500"></i> Detail Kunjungan UKS
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-detail')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-3 text-sm">
      <div class="flex items-center gap-3 pb-3 border-b border-slate-100">
        <div class="w-11 h-11 rounded-xl btn-glossy flex items-center justify-center shrink-0"><i data-lucide="user-round" class="w-5 h-5 text-white"></i></div>
        <div>
          <p class="font-extrabold text-slate-800" id="d-nama">-</p>
          <p class="text-[11px] font-semibold text-slate-500" id="d-sub">-</p>
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Tanggal / Jam</p>
          <p class="text-xs font-bold text-slate-700 mt-0.5"><span id="d-tanggal">-</span> <span class="text-slate-400">pukul</span> <span id="d-jam">-</span></p>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Suhu / Tensi</p>
          <p class="text-xs font-bold text-slate-700 mt-0.5"><span id="d-suhu">-</span> &bull; <span id="d-tensi">-</span></p>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 sm:col-span-2">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Keluhan</p>
          <p class="text-xs font-bold text-slate-700 mt-0.5 leading-relaxed" id="d-keluhan">-</p>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 sm:col-span-2">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Tindakan Pertolongan</p>
          <p class="text-xs font-bold text-slate-700 mt-0.5 leading-relaxed" id="d-tindakan">-</p>
        </div>
        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 sm:col-span-2">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Obat</p>
          <p class="text-xs font-bold text-slate-700 mt-0.5" id="d-obat">-</p>
        </div>
        <div class="rounded-xl px-3 py-2.5 sm:col-span-2">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Status Akhir</p>
          <p id="d-status">-</p>
        </div>
      </div>
      <div class="flex justify-end pt-1">
        <button type="button" onclick="tutupModal('modal-detail')" class="h-10 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-kunjungan',
  cari: '#cari-kunjungan',
  kolomNoSort: [10],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* Isi modal detail dari atribut data baris */
function bukaDetail(el) {
  var d = el.dataset;
  document.getElementById('d-nama').textContent    = d.nama;
  document.getElementById('d-sub').textContent     = d.kelas + ' - ' + d.kode;
  document.getElementById('d-tanggal').textContent = d.tanggal;
  document.getElementById('d-jam').textContent     = d.jam;
  document.getElementById('d-suhu').textContent    = d.suhu;
  document.getElementById('d-tensi').textContent   = d.tensi;
  document.getElementById('d-keluhan').textContent = d.keluhan && d.keluhan !== '' ? d.keluhan : '-';
  document.getElementById('d-tindakan').textContent = d.tindakan && d.tindakan !== '' ? d.tindakan : '-';
  document.getElementById('d-obat').textContent    = d.obat;
  document.getElementById('d-status').innerHTML    = badgeStatus(d.status);
  bukaModal('modal-detail');
}

function badgeStatus(t) {
  if (t === 'Kembali ke Kelas') return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Kembali ke Kelas</span>';
  if (t === 'Istirahat di UKS') return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Istirahat di UKS</span>';
  if (t === 'Dipulangkan')      return '<span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Dipulangkan</span>';
  if (t === 'Dirujuk')          return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Dirujuk</span>';
  return '<span class="badge border-slate-300 text-slate-600 bg-slate-50"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>' + t + '</span>';
}
</script>

<?php require '_footer.php'; ?>
