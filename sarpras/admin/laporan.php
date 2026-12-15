<?php
/* ============================================================
 * E-SARPRAS - admin/laporan.php
 * LAPORAN TRANSAKSI & PENGINGAT WA (port dari kode lama):
 *   - Filter GET: dari/sampai, status (Semua/Dipinjam/Kembali/
 *     terlambat), cari nama/identitas peminjam
 *   - DataTable transaksi (barang GROUP_CONCAT, badge status,
 *     denda + tombol tandai lunas)
 *   - Tombol WA pengingat manual (tautan_wa + pesan siap kirim)
 *   - Kartu ringkasan + Ekspor CSV + Cetak
 * Scope: kabeng/toolman hanya transaksi barang ruangan diampu.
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

/* ---------- Kumpulkan filter GET ---------- */
$f_status = isset($_GET['status']) ? $_GET['status'] : 'semua';
if (!in_array($f_status, array('semua', 'Dipinjam', 'Kembali', 'terlambat'), true)) { $f_status = 'semua'; }
$f_dari   = isset($_GET['dari']) ? trim($_GET['dari']) : '';
$f_sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : '';
$f_cari   = isset($_GET['cari']) ? trim($_GET['cari']) : '';

/* ---------- Bangun WHERE (dipakai tabel + ekspor + ringkasan) ---------- */
function where_laporan($f_status, $f_dari, $f_sampai, $f_cari, $ids_diampu) {
    global $koneksi;
    $cond  = '';
    $types = '';
    $params = array();
    if ($f_status === 'Dipinjam' || $f_status === 'Kembali') {
        $cond .= " AND t.status = '" . mysqli_real_escape_string($koneksi, $f_status) . "'";
    } elseif ($f_status === 'terlambat') {
        $cond .= " AND t.status = 'Dipinjam' AND t.jatuh_tempo IS NOT NULL AND t.jatuh_tempo < NOW()";
    }
    if ($f_dari !== '' && strtotime($f_dari) !== false) {
        $cond .= " AND t.waktu_pinjam >= ?";
        $types .= 's';
        $params[] = date('Y-m-d 00:00:00', strtotime($f_dari));
    }
    if ($f_sampai !== '' && strtotime($f_sampai) !== false) {
        $cond .= " AND t.waktu_pinjam <= ?";
        $types .= 's';
        $params[] = date('Y-m-d 23:59:59', strtotime($f_sampai));
    }
    if ($f_cari !== '') {
        $cond .= " AND (u.nama LIKE ? OR u.identitas LIKE ? OR t.kode_transaksi LIKE ?)";
        $like = '%' . $f_cari . '%';
        $types .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (count($ids_diampu) > 0) {
        $cond .= " AND EXISTS (SELECT 1 FROM transaction_details tdx JOIN items ix ON ix.id = tdx.item_id
                   WHERE tdx.transaction_id = t.id AND ix.ruangan_id IN (" . implode(',', $ids_diampu) . "))";
    }
    return array($cond, $types, $params);
}

/* ============================================================
 * EKSPOR CSV (sama filter) - sebelum layout
 * ============================================================ */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    list($cond, $types, $params) = where_laporan($f_status, $f_dari, $f_sampai, $f_cari, $ids_diampu);
    $stmt = mysqli_prepare($koneksi,
        "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, t.waktu_kembali, t.status,
                t.notifikasi_wa, t.waktu_notifikasi, t.denda, t.denda_status, u.nama, u.identitas, u.jenis, u.no_wa
         FROM transactions t JOIN users u ON u.id = t.user_id
         WHERE 1=1" . $cond . "
         ORDER BY t.waktu_pinjam DESC");
    if (count($params) > 0) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="laporan_transaksi_sarpras_' . date('Y-m-d') . '.csv"');
    echo "\xEF\xBB\xBF"; // BOM UTF-8 untuk Excel
    $out = fopen('php://output', 'w');
    fputcsv($out, array('No', 'Kode Transaksi', 'Peminjam', 'Identitas', 'Jenis', 'Daftar Barang', 'Waktu Pinjam', 'Batas Kembali', 'Waktu Kembali', 'Status', 'Denda', 'Status Denda', 'Pengingat WA'), ',', '"', '\\');
    $no = 0;
    while ($row = mysqli_fetch_assoc($res)) {
        $no++;
        $d = mysqli_prepare($koneksi,
            "SELECT i.kode_barang, i.nama_barang FROM transaction_details td
             JOIN items i ON i.id = td.item_id
             WHERE td.transaction_id = ? ORDER BY i.nama_barang ASC");
        mysqli_stmt_bind_param($d, 'i', $row['id']);
        mysqli_stmt_execute($d);
        $rd = mysqli_stmt_get_result($d);
        $barang = array();
        while ($b = mysqli_fetch_assoc($rd)) { $barang[] = $b['nama_barang'] . ' (' . $b['kode_barang'] . ')'; }

        $statusTxt = $row['status'];
        if (sudah_terlambat($row['status'], $row['jatuh_tempo'])) {
            $statusTxt = 'Terlambat ' . hari_terlambat($row['jatuh_tempo']) . ' hari';
        }

        fputcsv($out, array(
            $no,
            $row['kode_transaksi'] ?: '-',
            $row['nama'],
            (string) $row['identitas'],
            $row['jenis'],
            implode('; ', $barang),
            format_tanggal($row['waktu_pinjam']),
            $row['jatuh_tempo'] ? format_tanggal($row['jatuh_tempo']) : '-',
            $row['waktu_kembali'] ? format_tanggal($row['waktu_kembali']) : '-',
            $statusTxt,
            (float) $row['denda'] > 0 ? format_rupiah($row['denda']) : '-',
            (float) $row['denda'] > 0 ? (((int) $row['denda_status'] === 1) ? 'Lunas' : 'Belum Lunas') : '-',
            $row['notifikasi_wa'] ? 'Sudah diingatkan' : 'Belum',
        ), ',', '"', '\\');
    }
    fclose($out);
    exit;
}

/* ============================================================
 * AKSI POST: tandai denda lunas
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    if ($aksi === 'denda_lunas') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $res = mysqli_prepare($koneksi, "SELECT denda, denda_status FROM transactions WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($res, 'i', $id);
        mysqli_stmt_execute($res);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($res));
        if (!$row) {
            flash_err('Transaksi tidak ditemukan.');
        } elseif ((float) $row['denda'] <= 0) {
            flash_err('Transaksi ini tidak memiliki denda.');
        } elseif ((int) $row['denda_status'] === 1) {
            flash_err('Denda sudah ditandai lunas sebelumnya.');
        } else {
            $upd = mysqli_prepare($koneksi, "UPDATE transactions SET denda_status = 1 WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'i', $id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('Denda <b>' . format_rupiah($row['denda']) . '</b> ditandai <b>LUNAS</b>.');
            } else {
                flash_err('Gagal memperbarui status denda.');
            }
        }
        header('Location: laporan.php');
        exit;
    }
    header('Location: laporan.php');
    exit;
}

/* ============================================================
 * DATA TABEL + RINGKASAN
 * ============================================================ */
list($cond, $types, $params) = where_laporan($f_status, $f_dari, $f_sampai, $f_cari, $ids_diampu);

$stmt = mysqli_prepare($koneksi,
    "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, t.waktu_kembali, t.status,
            t.notifikasi_wa, t.waktu_notifikasi, t.denda, t.denda_status,
            u.nama, u.identitas, u.jenis, u.no_wa,
            (SELECT GROUP_CONCAT(i2.nama_barang ORDER BY i2.nama_barang SEPARATOR '; ')
             FROM transaction_details td2 JOIN items i2 ON i2.id = td2.item_id
             WHERE td2.transaction_id = t.id) AS barang_list
     FROM transactions t JOIN users u ON u.id = t.user_id
     WHERE 1=1" . $cond . "
     ORDER BY t.waktu_pinjam DESC");
if (count($params) > 0) { mysqli_stmt_bind_param($stmt, $types, ...$params); }
mysqli_stmt_execute($stmt);
$res_log = mysqli_stmt_get_result($stmt);

$semua_log = array();
$jumlah_dipinjam = 0;
$jumlah_terlambat = 0;
$denda_belum_lunas = 0.0;
while ($row = mysqli_fetch_assoc($res_log)) {
    $terlambat = sudah_terlambat($row['status'], $row['jatuh_tempo']);
    if ($row['status'] === 'Dipinjam') { $jumlah_dipinjam++; }
    if ($terlambat) { $jumlah_terlambat++; }
    if ((float) $row['denda'] > 0 && (int) $row['denda_status'] === 0) {
        $denda_belum_lunas += (float) $row['denda'];
    }

    $linkWa = '';
    if ($row['status'] === 'Dipinjam' && nomor_wa($row['no_wa']) !== '') {
        $linkWa = tautan_wa($row['no_wa'], pesan_pengingat_wa($row));
    }

    $statusNilai = $row['status'];
    if ($terlambat) { $statusNilai = 'Terlambat'; }

    $semua_log[] = array(
        'row'         => $row,
        'link_wa'     => $linkWa,
        'terlambat'   => $terlambat,
        'statusNilai' => $statusNilai,
    );
}

$gateway_aktif = (trim(get_setting('wa_gateway_url', '')) !== '' && trim(get_setting('wa_gateway_token', '')) !== '');

$aktif    = 'laporan';
$judul    = 'Laporan & Pengingat WA';
$subjudul = 'Riwayat transaksi, denda, dan pengingat WhatsApp terlambat';
require '_header.php';
?>

<!-- ================= KARTU RINGKASAN ================= -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
  <div class="glass glass-hover rounded-2xl p-5">
    <div class="w-10 h-10 rounded-xl bg-cyan-500/15 border border-cyan-400/30 flex items-center justify-center mb-3">
      <i data-lucide="layers" class="w-5 h-5 text-cyan-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo count($semua_log); ?></p>
    <p class="text-xs text-slate-500 font-semibold mt-1">Transaksi (sesuai filter)</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5 <?php echo $jumlah_terlambat > 0 ? '!border-rose-400/40 !bg-rose-500/[0.06]' : ''; ?>">
    <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-400/30 flex items-center justify-center mb-3">
      <i data-lucide="alarm-clock" class="w-5 h-5 text-rose-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $jumlah_terlambat; ?></p>
    <p class="text-xs font-semibold mt-1 <?php echo $jumlah_terlambat > 0 ? 'text-rose-600' : 'text-slate-500'; ?>">Terlambat / <?php echo $jumlah_dipinjam; ?> dipinjam</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5 <?php echo $denda_belum_lunas > 0 ? '!border-amber-400/40 !bg-amber-500/[0.06]' : ''; ?>">
    <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-400/30 flex items-center justify-center mb-3">
      <i data-lucide="receipt-text" class="w-5 h-5 text-amber-600"></i>
    </div>
    <p class="text-xl font-extrabold tabular-nums <?php echo $denda_belum_lunas > 0 ? 'text-amber-600' : ''; ?>"><?php echo format_rupiah($denda_belum_lunas); ?></p>
    <p class="text-xs font-semibold mt-1 text-slate-500">Denda Belum Lunas</p>
  </div>
</div>

<!-- ================= FILTER ================= -->
<form method="GET" action="laporan.php" class="glass rounded-2xl p-4 mt-5 flex flex-wrap items-end gap-3" id="kertas-filter">
  <div>
    <label class="lbl">Status</label>
    <select name="status" class="inp !w-44">
      <option value="semua" <?php echo $f_status === 'semua' ? 'selected' : ''; ?>>Semua</option>
      <option value="Dipinjam" <?php echo $f_status === 'Dipinjam' ? 'selected' : ''; ?>>Dipinjam</option>
      <option value="Kembali" <?php echo $f_status === 'Kembali' ? 'selected' : ''; ?>>Kembali</option>
      <option value="terlambat" <?php echo $f_status === 'terlambat' ? 'selected' : ''; ?>>Terlambat</option>
    </select>
  </div>
  <div>
    <label class="lbl">Dari Tanggal</label>
    <input type="date" name="dari" value="<?php echo e($f_dari); ?>" class="inp !w-44">
  </div>
  <div>
    <label class="lbl">Sampai Tanggal</label>
    <input type="date" name="sampai" value="<?php echo e($f_sampai); ?>" class="inp !w-44">
  </div>
  <div>
    <label class="lbl">Cari Peminjam / Kode</label>
    <input type="text" name="cari" value="<?php echo e($f_cari); ?>" placeholder="nama / NISN / TRX-..." class="inp !w-52">
  </div>
  <button type="submit" class="h-[42px] px-4 rounded-xl btn-glossy text-xs font-extrabold flex items-center gap-2">
    <i data-lucide="filter" class="w-4 h-4"></i> Terapkan
  </button>
  <a href="laporan.php?export=csv&amp;status=<?php echo e($f_status); ?>&amp;dari=<?php echo e($f_dari); ?>&amp;sampai=<?php echo e($f_sampai); ?>&amp;cari=<?php echo e($f_cari); ?>"
     class="h-[42px] px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-700">
    <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-600"></i> Ekspor CSV
  </a>
  <button type="button" onclick="window.print()" class="h-[42px] px-4 rounded-xl glass glass-hover flex items-center gap-2 text-xs font-bold text-slate-700">
    <i data-lucide="printer" class="w-4 h-4"></i> Cetak
  </button>
</form>

<style>
  @media print {
    body * { visibility: hidden !important; }
    #kertas-laporan, #kertas-laporan * { visibility: visible !important; }
    #kertas-laporan {
      position: absolute; left: 0; top: 0; width: 100%;
      background: #fff !important; border: none !important;
    }
    #sidebar, header, footer { display: none !important; }
    #area-konten { padding-left: 0 !important; }
    main { padding: 0 !important; margin: 0 !important; }
  }
  @page { margin: 12mm; }
</style>

<!-- ================= TABEL LAPORAN ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5" id="kertas-laporan">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="scroll-text" class="w-5 h-5 text-cyan-600"></i> Riwayat Peminjaman &amp; Pengembalian
      </h2>
      <p class="text-xs text-slate-500 font-medium mt-1">
        Cari, urutkan, dan tentukan jumlah data per halaman di bawah tabel &bull;
        <?php if ($gateway_aktif): ?>
        <span class="text-emerald-600 font-bold">WA Gateway aktif</span> &mdash; pengingat terlambat terkirim otomatis.
        <?php else: ?>
        <span class="text-amber-600 font-bold">Tanpa gateway</span> &mdash; klik tombol WA untuk kirim pengingat (pesan dibuat otomatis).
        <?php endif; ?>
      </p>
    </div>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-log" type="text" placeholder="Cari dalam tabel..."
             class="w-44 sm:w-60 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto -mx-2">
    <table class="w-full text-sm min-w-[1080px]" id="tabel-log">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Peminjam</th>
          <th class="px-3 py-3 font-extrabold">Barang</th>
          <th class="px-3 py-3 font-extrabold">Waktu Pinjam</th>
          <th class="px-3 py-3 font-extrabold">Batas Kembali</th>
          <th class="px-3 py-3 font-extrabold">Kembali</th>
          <th class="px-3 py-3 font-extrabold">Denda</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Pengingat WA</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($semua_log) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="10" class="px-3 py-8 text-center text-slate-400">Belum ada transaksi pada filter ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($semua_log as $item): $row = $item['row']; ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition <?php echo $item['terlambat'] ? 'bg-rose-500/[0.04]' : ''; ?>">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap" data-nilai="<?php echo e((string) $row['kode_transaksi']); ?>"><?php echo e($row['kode_transaksi'] ? $row['kode_transaksi'] : '-'); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold"><?php echo e($row['nama']); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5"><?php echo e($row['identitas']); ?> &bull; <?php echo e($row['jenis']); ?></p>
          </td>
          <td class="px-3 py-3 text-[11px] text-slate-700 leading-relaxed max-w-[220px]"><?php echo e($row['barang_list'] ? $row['barang_list'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-700 whitespace-nowrap" data-nilai="<?php echo date('Y-m-d H:i:s', strtotime($row['waktu_pinjam'])); ?>"><?php echo format_tanggal($row['waktu_pinjam']); ?></td>
          <td class="px-3 py-3 text-xs whitespace-nowrap <?php echo $item['terlambat'] ? 'text-rose-600 font-bold' : 'text-slate-700'; ?>" data-nilai="<?php echo $row['jatuh_tempo'] ? date('Y-m-d H:i:s', strtotime($row['jatuh_tempo'])) : ''; ?>">
            <?php echo $row['jatuh_tempo'] ? format_tanggal($row['jatuh_tempo']) : '-'; ?>
            <?php if ($item['terlambat']): ?>
            <span class="block text-[9px] font-extrabold text-rose-600">+<?php echo hari_terlambat($row['jatuh_tempo']); ?> hari</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 text-xs text-slate-700 whitespace-nowrap" data-nilai="<?php echo $row['waktu_kembali'] ? date('Y-m-d H:i:s', strtotime($row['waktu_kembali'])) : ''; ?>">
            <?php echo $row['waktu_kembali'] ? format_tanggal($row['waktu_kembali']) : '-'; ?>
          </td>
          <td class="px-3 py-3 whitespace-nowrap" data-nilai="<?php echo (float) $row['denda']; ?>">
            <?php if ((float) $row['denda'] > 0): ?>
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border text-[10px] font-extrabold <?php echo ((int) $row['denda_status'] === 1) ? 'border-emerald-400/40 text-emerald-600 bg-emerald-400/10' : 'border-amber-400/40 text-amber-600 bg-amber-400/10'; ?>">
              <?php echo format_rupiah($row['denda']) . ((int) $row['denda_status'] === 1 ? ' - Lunas' : ' - Belum Lunas'); ?>
            </span>
            <?php if ((int) $row['denda_status'] === 0): ?>
            <form method="POST" action="laporan.php" onsubmit="return confirm('Tandai denda ini sudah lunas?');">
              <input type="hidden" name="aksi" value="denda_lunas">
              <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
              <button type="submit" class="mt-1 text-[9px] font-bold text-slate-500 hover:text-slate-800 underline underline-offset-2 transition">Tandai lunas</button>
            </form>
            <?php endif; ?>
            <?php else: ?>
            <span class="text-slate-400 text-[11px]">-</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($item['statusNilai']); ?>"><?php echo badge_transaksi($row['status'], $row['jatuh_tempo']); ?></td>
          <td class="px-3 py-3">
            <?php if ($row['status'] === 'Dipinjam'): ?>
              <?php if ((int) $row['notifikasi_wa'] === 1): ?>
              <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 text-[10px] font-extrabold whitespace-nowrap" title="Pengingat WA sudah terkirim">
                <i data-lucide="mail-check" class="w-3.5 h-3.5"></i>
                Terkirim <?php echo $row['waktu_notifikasi'] ? format_tanggal($row['waktu_notifikasi'], false) : ''; ?>
              </span>
              <?php elseif ($item['link_wa'] !== ''): ?>
              <a href="<?php echo e($item['link_wa']); ?>" target="_blank" rel="noopener"
                 class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-500/15 border border-emerald-400/40 text-emerald-600 text-[11px] font-extrabold hover:bg-emerald-500/25 transition whitespace-nowrap">
                <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> Ingatkan WA
              </a>
              <?php else: ?>
              <span class="text-slate-400 text-[10px]">No. WA kosong</span>
              <?php endif; ?>
            <?php else: ?>
              <span class="text-slate-400 text-[11px]">-</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-1.5">
              <?php if ((float) $row['denda'] > 0 && (int) $row['denda_status'] === 0): ?>
              <form method="POST" action="laporan.php" onsubmit="return confirm('Tandai denda ini sudah lunas?');">
                <input type="hidden" name="aksi" value="denda_lunas">
                <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">
                <button type="submit" title="Tandai denda lunas" class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                  <i data-lucide="circle-check" class="w-4 h-4"></i>
                </button>
              </form>
              <?php endif; ?>
              <span class="text-slate-300 text-[10px]">-</span>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-log', cari: '#cari-log', kolomNoSort: [8, 9], perHalaman: [10, 25, 50, 100, 0], awal: 10 });
</script>

<?php require '_footer.php'; ?>
