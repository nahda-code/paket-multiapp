<?php
/* ============================================================
 * E-SARPRAS - admin/dashboard.php
 * Ringkasan statistik inventaris + pengingat WA otomatis:
 *   - Kartu stat: aset, tersedia, dipinjam, rusak, tiket Baru,
 *     booking Menunggu, bahan stok kritis
 *   - Pemeriksaan keterlambatan otomatis (proses_notifikasi_terlambat)
 *   - Tabel transaksi terlambat teratas + tombol WA satu klik
 *   - Tabel 10 transaksi terakhir (DataTables)
 *   - Aksi cepat
 * Port dari dashboard lama, disesuaikan skema baru.
 * ============================================================ */
require_once '_init.php';

/* ---------- PENGINGAT WA OTOMATIS (jalan tiap dashboard dibuka) ---------- */
$stat_notifikasi = proses_notifikasi_terlambat(true);

/* ---------- Helper hitung cepat ---------- */
function stat_hitung($sql) {
    global $koneksi;
    $r = mysqli_query($koneksi, $sql);
    if (!$r) { return 0; }
    $row = mysqli_fetch_row($r);
    return (int) $row[0];
}

$total_aset   = stat_hitung("SELECT COUNT(*) FROM items");
$tersedia     = stat_hitung("SELECT COUNT(*) FROM items WHERE status = 'Tersedia'");
$dipinjam     = stat_hitung("SELECT COUNT(*) FROM items WHERE status = 'Dipinjam'");
$rusak        = stat_hitung("SELECT COUNT(*) FROM items WHERE kondisi IN ('Rusak Ringan','Rusak Berat')");
$tiket_baru   = stat_hitung("SELECT COUNT(*) FROM sarpras_tiket WHERE status = 'Baru'");
$booking_wait = stat_hitung("SELECT COUNT(*) FROM sarpras_booking WHERE status = 'Menunggu'");
$bahan_kritis = stat_hitung("SELECT COUNT(*) FROM sarpras_bahan WHERE stok <= min_stok");

/* ---------- Transaksi TERLAMBAT teratas (+ tombol WA satu klik) ---------- */
$daftar_terlambat = array();
$resT = mysqli_query($koneksi,
    "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, t.status,
            u.nama, u.identitas, u.no_wa
     FROM transactions t
     JOIN users u ON u.id = t.user_id
     WHERE t.status = 'Dipinjam' AND t.jatuh_tempo IS NOT NULL AND t.jatuh_tempo < NOW()
     ORDER BY t.jatuh_tempo ASC
     LIMIT 5");
if ($resT) {
    while ($row = mysqli_fetch_assoc($resT)) { $daftar_terlambat[] = $row; }
}

/* ---------- Transaksi TERAKHIR 10 ---------- */
$trx_res = mysqli_query($koneksi,
    "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, t.waktu_kembali, t.status,
            u.nama, u.identitas, u.jenis
     FROM transactions t
     JOIN users u ON u.id = t.user_id
     ORDER BY t.waktu_pinjam DESC
     LIMIT 10");

$detail_map = array();
$d_res = mysqli_query($koneksi,
    "SELECT td.transaction_id, i.kode_barang, i.nama_barang
     FROM transaction_details td
     JOIN items i ON i.id = td.item_id
     ORDER BY i.nama_barang ASC");
while ($r = mysqli_fetch_assoc($d_res)) {
    $detail_map[$r['transaction_id']][] = $r;
}

$trx_terbaru = array();
while ($row = mysqli_fetch_assoc($trx_res)) {
    $trx_terbaru[] = array(
        'row'    => $row,
        'barang' => isset($detail_map[$row['id']]) ? $detail_map[$row['id']] : array(),
    );
}

$aktif    = 'dashboard';
$judul    = 'Dashboard';
$subjudul = 'Ringkasan inventaris, transaksi & layanan lab';
require '_header.php';
?>

<!-- ================= INFO PENGINGAT WA OTOMATIS ================= -->
<?php if ($stat_notifikasi['gateway_aktif'] && $stat_notifikasi['terkirim'] > 0): ?>
<div class="fade-in mb-5 rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 flex items-start gap-3">
  <i data-lucide="send" class="w-5 h-5 text-emerald-600 shrink-0 mt-0.5"></i>
  <p class="text-sm font-semibold text-emerald-800 leading-snug">
    Pengingat WA otomatis <b>terkirim</b> ke <?php echo (int) $stat_notifikasi['terkirim']; ?> peminjam
    yang melewati batas kembali (via WA Gateway).
    <?php if ($stat_notifikasi['antrean'] > 0): ?>Masih ada <b><?php echo (int) $stat_notifikasi['antrean']; ?></b> di antrean (tanpa nomor WA / gagal).<?php endif; ?>
  </p>
</div>
<?php endif; ?>
<?php if ($stat_notifikasi['gateway_aktif'] && $stat_notifikasi['pesan_gagal'] !== ''): ?>
<div class="fade-in mb-5 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 flex items-start gap-3">
  <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
  <p class="text-sm font-semibold text-rose-800 leading-snug">
    Pengiriman WA Gateway gagal: <?php echo e($stat_notifikasi['pesan_gagal']); ?> &mdash; periksa URL/token di menu <b>Pengaturan</b>.
  </p>
</div>
<?php endif; ?>

<!-- ================= KARTU STATISTIK ================= -->
<div class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-4">
  <div class="glass glass-hover rounded-2xl p-5">
    <div class="w-10 h-10 rounded-xl bg-cyan-500/15 border border-cyan-400/30 flex items-center justify-center mb-3">
      <i data-lucide="boxes" class="w-5 h-5 text-cyan-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $total_aset; ?></p>
    <p class="text-xs text-slate-500 font-semibold mt-1">Total Aset</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5">
    <div class="w-10 h-10 rounded-xl bg-emerald-500/15 border border-emerald-400/30 flex items-center justify-center mb-3">
      <i data-lucide="circle-check" class="w-5 h-5 text-emerald-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $tersedia; ?></p>
    <p class="text-xs text-slate-500 font-semibold mt-1">Tersedia</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5">
    <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-400/30 flex items-center justify-center mb-3">
      <i data-lucide="package-search" class="w-5 h-5 text-amber-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $dipinjam; ?></p>
    <p class="text-xs text-slate-500 font-semibold mt-1">Dipinjam</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5 <?php echo $rusak > 0 ? '!border-rose-400/40 !bg-rose-500/[0.06]' : ''; ?>">
    <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-400/30 flex items-center justify-center mb-3">
      <i data-lucide="wrench" class="w-5 h-5 text-rose-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $rusak; ?></p>
    <p class="text-xs font-semibold mt-1 <?php echo $rusak > 0 ? 'text-rose-600' : 'text-slate-500'; ?>">Kondisi Rusak</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5 <?php echo $tiket_baru > 0 ? '!border-amber-400/40 !bg-amber-500/[0.06]' : ''; ?>">
    <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-400/30 flex items-center justify-center mb-3">
      <i data-lucide="wrench" class="w-5 h-5 text-amber-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $tiket_baru; ?></p>
    <p class="text-xs font-semibold mt-1 <?php echo $tiket_baru > 0 ? 'text-amber-600' : 'text-slate-500'; ?>">Tiket Baru</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5 <?php echo $booking_wait > 0 ? '!border-fuchsia-400/40 !bg-fuchsia-500/[0.06]' : ''; ?>">
    <div class="w-10 h-10 rounded-xl bg-fuchsia-500/15 border border-fuchsia-400/30 flex items-center justify-center mb-3">
      <i data-lucide="calendar-check" class="w-5 h-5 text-fuchsia-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $booking_wait; ?></p>
    <p class="text-xs font-semibold mt-1 <?php echo $booking_wait > 0 ? 'text-fuchsia-600' : 'text-slate-500'; ?>">Booking Menunggu</p>
  </div>
  <div class="glass glass-hover rounded-2xl p-5 <?php echo $bahan_kritis > 0 ? '!border-rose-400/40 !bg-rose-500/[0.06]' : ''; ?>">
    <div class="w-10 h-10 rounded-xl bg-rose-500/15 border border-rose-400/30 flex items-center justify-center mb-3">
      <i data-lucide="flask-conical" class="w-5 h-5 text-rose-600"></i>
    </div>
    <p class="text-3xl font-extrabold tabular-nums"><?php echo $bahan_kritis; ?></p>
    <p class="text-xs font-semibold mt-1 <?php echo $bahan_kritis > 0 ? 'text-rose-600' : 'text-slate-500'; ?>">Bahan Kritis</p>
  </div>
</div>

<!-- ================= TERLAMBAT + AKSI CEPAT ================= -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mt-6">

  <!-- Transaksi terlambat teratas -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="alarm-clock" class="w-5 h-5 text-rose-600"></i> Transaksi Melewati Batas Kembali
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">
      Pengingat WA otomatis dijalankan saat halaman ini dibuka (dan berkala lewat cron).
      Tombol <b>WA</b> di bawah membuka WhatsApp dengan pesan siap kirim.
    </p>
    <div class="space-y-2">
      <?php if (count($daftar_terlambat) === 0): ?>
      <div class="text-center py-6">
        <i data-lucide="check-circle-2" class="w-8 h-8 text-emerald-600 mx-auto"></i>
        <p class="text-xs text-slate-500 mt-2 font-semibold">Tidak ada keterlambatan. Semua tepat waktu!</p>
      </div>
      <?php endif; ?>
      <?php foreach ($daftar_terlambat as $t): ?>
      <div class="rounded-xl border border-rose-400/25 bg-rose-500/[0.06] px-3.5 py-2.5">
        <div class="flex items-center justify-between gap-2">
          <p class="text-sm font-bold truncate"><?php echo e($t['nama']); ?> <span class="text-[10px] text-slate-500 font-semibold">(<?php echo e($t['identitas']); ?>)</span></p>
          <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10 shrink-0">+<?php echo hari_terlambat($t['jatuh_tempo']); ?> hari</span>
        </div>
        <p class="text-[10px] text-slate-500 mt-0.5">
          <?php echo e($t['kode_transaksi'] ? $t['kode_transaksi'] : '-'); ?> &bull; batas <?php echo format_tanggal($t['jatuh_tempo'], false); ?>
        </p>
        <?php if (nomor_wa($t['no_wa']) !== ''): ?>
        <a href="<?php echo e(tautan_wa($t['no_wa'], pesan_pengingat_wa($t))); ?>" target="_blank" rel="noopener"
           class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-500/15 border border-emerald-400/40 text-emerald-600 text-[10px] font-extrabold hover:bg-emerald-500/25 transition">
          <i data-lucide="message-circle" class="w-3.5 h-3.5"></i> Ingatkan via WA
        </a>
        <?php else: ?>
        <p class="mt-2 text-[10px] text-amber-600 font-bold flex items-center gap-1">
          <i data-lucide="phone-off" class="w-3 h-3"></i> No. WA belum diisi
        </p>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <a href="laporan.php?status=terlambat" class="mt-3 w-full h-10 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-[11px] font-bold text-slate-700">
      <i data-lucide="clipboard-list" class="w-3.5 h-3.5 text-emerald-600"></i> Buka Laporan &amp; Pengingat WA
    </a>
  </div>

  <!-- Aksi cepat -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="zap" class="w-5 h-5 text-cyan-600"></i> Aksi Cepat
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Menu lengkap tersedia di sidebar sebelah kiri.</p>
    <div class="grid grid-cols-1 gap-3">
      <a href="transaksi.php" class="glass glass-hover rounded-xl p-4 flex items-center gap-3 group">
        <div class="w-10 h-10 rounded-xl bg-cyan-500/15 border border-cyan-400/30 flex items-center justify-center shrink-0">
          <i data-lucide="scan-line" class="w-5 h-5 text-cyan-600"></i>
        </div>
        <div class="min-w-0">
          <p class="text-sm font-extrabold">Scan Transaksi</p>
          <p class="text-[11px] text-slate-500 font-medium">Peminjaman &amp; pengembalian via alat scan</p>
        </div>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto group-hover:text-slate-700 transition"></i>
      </a>
      <a href="barang.php" class="glass glass-hover rounded-xl p-4 flex items-center gap-3 group">
        <div class="w-10 h-10 rounded-xl bg-sky-500/15 border border-sky-400/30 flex items-center justify-center shrink-0">
          <i data-lucide="package-plus" class="w-5 h-5 text-sky-600"></i>
        </div>
        <div class="min-w-0">
          <p class="text-sm font-extrabold">Tambah Barang</p>
          <p class="text-[11px] text-slate-500 font-medium">Kode INV otomatis + stiker mini</p>
        </div>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto group-hover:text-slate-700 transition"></i>
      </a>
      <a href="tiket.php" class="glass glass-hover rounded-xl p-4 flex items-center gap-3 group">
        <div class="w-10 h-10 rounded-xl bg-amber-500/15 border border-amber-400/30 flex items-center justify-center shrink-0">
          <i data-lucide="wrench" class="w-5 h-5 text-amber-600"></i>
        </div>
        <div class="min-w-0">
          <p class="text-sm font-extrabold">Tiket Kerusakan</p>
          <p class="text-[11px] text-slate-500 font-medium">Laporan rusak dari HP guru/siswa</p>
        </div>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto group-hover:text-slate-700 transition"></i>
      </a>
      <a href="audit.php" class="glass glass-hover rounded-xl p-4 flex items-center gap-3 group">
        <div class="w-10 h-10 rounded-xl bg-pink-500/15 border border-pink-400/30 flex items-center justify-center shrink-0">
          <i data-lucide="clipboard-list" class="w-5 h-5 text-pink-600"></i>
        </div>
        <div class="min-w-0">
          <p class="text-sm font-extrabold">Audit Stock Opname</p>
          <p class="text-[11px] text-slate-500 font-medium">Scan stiker tiap barang per semester</p>
        </div>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto group-hover:text-slate-700 transition"></i>
      </a>
    </div>
  </div>
</div>

<!-- ================= TRANSAKSI TERAKHIR ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="history" class="w-5 h-5 text-cyan-600"></i> 10 Transaksi Terakhir
    </h2>
    <a href="laporan.php" class="text-[11px] font-bold text-cyan-600 hover:text-cyan-700 flex items-center gap-1.5 transition">
      Lihat semua laporan <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
    </a>
  </div>
  <div class="overflow-x-auto -mx-2">
    <table class="w-full text-sm min-w-[720px]" id="tabel-terbaru">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Peminjam</th>
          <th class="px-3 py-3 font-extrabold">Barang</th>
          <th class="px-3 py-3 font-extrabold">Waktu Pinjam</th>
          <th class="px-3 py-3 font-extrabold">Batas Kembali</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($trx_terbaru) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada transaksi.</td></tr>
        <?php endif; ?>
        <?php foreach ($trx_terbaru as $item): $row = $item['row']; $telat = sudah_terlambat($row['status'], $row['jatuh_tempo']); ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-cyan-700 whitespace-nowrap" data-nilai="<?php echo e((string) $row['kode_transaksi']); ?>"><?php echo e($row['kode_transaksi'] ? $row['kode_transaksi'] : '-'); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold"><?php echo e($row['nama']); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5"><?php echo e($row['identitas']); ?> &bull; <?php echo e($row['jenis']); ?></p>
          </td>
          <td class="px-3 py-3">
            <?php foreach ($item['barang'] as $b): ?>
            <p class="text-[11px] text-slate-700 leading-relaxed"><span class="inline-block w-1.5 h-1.5 rounded-full bg-cyan-400 mr-1.5 align-middle"></span><?php echo e($b['nama_barang']); ?></p>
            <?php endforeach; ?>
            <?php if (count($item['barang']) === 0): ?><p class="text-slate-400 text-[11px]">-</p><?php endif; ?>
          </td>
          <td class="px-3 py-3 text-xs text-slate-700 whitespace-nowrap" data-nilai="<?php echo date('Y-m-d H:i:s', strtotime($row['waktu_pinjam'])); ?>"><?php echo format_tanggal($row['waktu_pinjam']); ?></td>
          <td class="px-3 py-3 text-xs whitespace-nowrap <?php echo $telat ? 'text-rose-600 font-bold' : 'text-slate-700'; ?>" data-nilai="<?php echo $row['jatuh_tempo'] ? date('Y-m-d H:i:s', strtotime($row['jatuh_tempo'])) : ''; ?>">
            <?php echo $row['jatuh_tempo'] ? format_tanggal($row['jatuh_tempo']) : '-'; ?>
            <?php if ($telat): ?><span class="block text-[9px] font-extrabold text-rose-600">+<?php echo hari_terlambat($row['jatuh_tempo']); ?> hari</span><?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo $telat ? 'Terlambat' : $row['status']; ?>"><?php echo badge_transaksi($row['status'], $row['jatuh_tempo']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-terbaru', perHalaman: [5, 10, 25, 0], awal: 5 });

/* ---------- POLOKAN PENGINGAT WA OTOMATIS (tiap 5 menit) ----------
   Selama dashboard terbuka, halaman memanggil api/cek_jatuh_tempo.php
   berkala (otorisasi memakai session admin). Bila ada pesan baru
   terkirim lewat gateway, halaman dimuat ulang agar banner segar. */
(function poloTerlambat() {
  var INTERVAL_MENIT = 5;
  setInterval(function () {
    fetch('../api/cek_jatuh_tempo.php', { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.ok && j.gateway_aktif && j.terkirim > 0) { location.reload(); }
      })
      .catch(function () { /* diamkan: server tidak terjangkau / sesi berakhir */ });
  }, INTERVAL_MENIT * 60 * 1000);
})();
</script>

<?php require '_footer.php'; ?>
