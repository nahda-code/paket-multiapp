<?php
/* ============================================================
 * E-Perpustakaan - admin/dashboard.php
 * Ringkasan harian pustakawan:
 *   - Kartu statistik koleksi & sirkulasi
 *   - Tabel pinjaman jatuh tempo <= 2 hari (termasuk terlambat)
 *   - Aktivitas sirkulasi terakhir (10 transaksi)
 *   - Aksi cepat: Sirkulasi, Buku Tamu, Cetak Stiker
 * ============================================================ */
require_once '_init.php';

/* ---------- Badge jatuh tempo pinjaman ---------- */
function badge_tempo_pinjam($jatuh_tempo) {
    if ($jatuh_tempo === null || $jatuh_tempo === '' || $jatuh_tempo === '0000-00-00') {
        return '<span class="badge border-slate-300 text-slate-600 bg-slate-50">-</span>';
    }
    $selisih = (int) floor((strtotime(date('Y-m-d')) - strtotime($jatuh_tempo)) / 86400);
    if ($selisih > 0) {
        return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>Terlambat ' . $selisih . ' hr</span>';
    }
    if ($selisih === 0) {
        return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>Hari ini</span>';
    }
    if ($selisih === -1) {
        return '<span class="badge border-sky-400/40 text-sky-600 bg-sky-400/10">Besok</span>';
    }
    return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">' . tgl_id($jatuh_tempo, false) . '</span>';
}

/* ---------- Statistik utama (satu query) ---------- */
$stat = mysqli_fetch_assoc(mysqli_query($koneksi,
    "SELECT
        (SELECT COUNT(*) FROM perpus_buku)                                     AS judul_buku,
        (SELECT COUNT(*) FROM perpus_eksemplar)                                AS total_eksemplar,
        (SELECT COUNT(*) FROM perpus_eksemplar WHERE status = 'Tersedia')      AS tersedia,
        (SELECT COUNT(*) FROM perpus_eksemplar WHERE status = 'Dipinjam')      AS dipinjam,
        (SELECT COUNT(*) FROM perpus_pinjam WHERE status = 'Dipinjam' AND jatuh_tempo < CURDATE()) AS terlambat,
        (SELECT COUNT(*) FROM perpus_tamu WHERE tanggal = CURDATE())           AS kunjungan,
        (SELECT COUNT(*) FROM perpus_perpanjangan WHERE status = 'Menunggu')   AS perpanjangan"));
if (!$stat) {
    $stat = array('judul_buku' => 0, 'total_eksemplar' => 0, 'tersedia' => 0, 'dipinjam' => 0,
                  'terlambat' => 0, 'kunjungan' => 0, 'perpanjangan' => 0);
}

/* ---------- Pinjaman jatuh tempo <= 2 hari ---------- */
$daftarTempo = array();
$resTempo = mysqli_query($koneksi,
    "SELECT p.id, p.jatuh_tempo, u.nama, u.identitas, e.kode, b.judul
     FROM perpus_pinjam p
     JOIN users u ON u.id = p.user_id
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     WHERE p.status = 'Dipinjam' AND p.jatuh_tempo <= DATE_ADD(CURDATE(), INTERVAL 2 DAY)
     ORDER BY p.jatuh_tempo ASC, p.id ASC
     LIMIT 15");
if ($resTempo) { while ($r = mysqli_fetch_assoc($resTempo)) { $daftarTempo[] = $r; } }

/* ---------- Aktivitas sirkulasi terakhir (10) ---------- */
$daftarAkt = array();
$resAkt = mysqli_query($koneksi,
    "SELECT p.id, p.status, p.tgl_pinjam, p.tgl_kembali, p.jatuh_tempo, p.denda, u.nama, u.identitas, e.kode, b.judul
     FROM perpus_pinjam p
     JOIN users u ON u.id = p.user_id
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     ORDER BY p.id DESC
     LIMIT 10");
if ($resAkt) { while ($r = mysqli_fetch_assoc($resAkt)) { $daftarAkt[] = $r; } }

$aktif    = 'dashboard';
$judul    = 'Dashboard';
$subjudul = 'Ringkasan koleksi, sirkulasi, dan layanan perpustakaan hari ini';
require '_header.php';
?>

<!-- ================= KARTU STATISTIK ================= -->
<div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-7 gap-3 mb-5">
  <?php
  $kartu = array(
    array('book-open',        'sky',      'Judul Buku',        $stat['judul_buku']),
    array('copy',             'violet',   'Eksemplar',         $stat['total_eksemplar']),
    array('check-circle-2',   'emerald',  'Tersedia',          $stat['tersedia']),
    array('book-marked',      'amber',    'Sedang Dipinjam',   $stat['dipinjam']),
    array('alarm-clock',      'rose',     'Terlambat',         $stat['terlambat']),
    array('door-open',        'cyan',     'Kunjungan Hari Ini', $stat['kunjungan']),
    array('timer',            'indigo',   'Perpanjangan',      $stat['perpanjangan']),
  );
  foreach ($kartu as $k):
      $warnaAngka = array('sky' => 'text-sky-600', 'violet' => 'text-violet-600', 'emerald' => 'text-emerald-600',
                          'amber' => 'text-amber-600', 'rose' => 'text-rose-600', 'cyan' => 'text-cyan-600',
                          'indigo' => 'text-indigo-600');
      $warnaIkon  = array('sky' => 'bg-sky-500/10 text-sky-600 border-sky-500/25', 'violet' => 'bg-violet-500/10 text-violet-600 border-violet-500/25',
                          'emerald' => 'bg-emerald-500/10 text-emerald-600 border-emerald-500/25', 'amber' => 'bg-amber-500/10 text-amber-600 border-amber-500/25',
                          'rose' => 'bg-rose-500/10 text-rose-600 border-rose-500/25', 'cyan' => 'bg-cyan-500/10 text-cyan-600 border-cyan-500/25',
                          'indigo' => 'bg-indigo-500/10 text-indigo-600 border-indigo-500/25');
  ?>
  <div class="glass glass-hover rounded-2xl p-4">
    <div class="w-9 h-9 rounded-xl border flex items-center justify-center mb-2.5 <?php echo $warnaIkon[$k[1]]; ?>">
      <i data-lucide="<?php echo $k[0]; ?>" class="w-4 h-4"></i>
    </div>
    <p class="text-2xl font-extrabold leading-none <?php echo $warnaAngka[$k[1]]; ?>"><?php echo (int) $k[3]; ?></p>
    <p class="text-[10px] font-bold text-slate-500 mt-1.5 leading-tight"><?php echo $k[2]; ?></p>
  </div>
  <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mb-5">

  <!-- ================= TABEL JATUH TEMPO <= 2 HARI ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="alarm-clock" class="w-5 h-5 text-rose-500"></i> Jatuh Tempo &le; 2 Hari
      </h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftarTempo); ?> pinjaman</span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[640px]" id="tabel-tempo">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Peminjam</th>
            <th class="px-3 py-3 font-extrabold">Kode Eksemplar</th>
            <th class="px-3 py-3 font-extrabold">Judul Buku</th>
            <th class="px-3 py-3 font-extrabold">Jatuh Tempo</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftarTempo) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Tidak ada pinjaman yang mendekati jatuh tempo. Semua aman.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftarTempo as $t): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800"><?php echo e($t['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($t['identitas']); ?></p>
            </td>
            <td class="px-3 py-3 font-bold text-amber-700 whitespace-nowrap" data-nilai="<?php echo e($t['kode']); ?>"><?php echo e($t['kode']); ?></td>
            <td class="px-3 py-3 font-semibold text-slate-700"><?php echo e($t['judul']); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo e($t['jatuh_tempo']); ?>"><?php echo badge_tempo_pinjam($t['jatuh_tempo']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ================= AKSI CEPAT ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="zap" class="w-5 h-5 text-amber-500"></i> Aksi Cepat
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Pintasan menu layanan yang paling sering dipakai.</p>
    <div class="space-y-3">
      <a href="sirkulasi.php" class="flex items-center gap-3 rounded-xl border border-violet-400/30 bg-violet-500/10 px-4 py-3.5 hover:bg-violet-500/20 transition">
        <span class="w-10 h-10 rounded-xl bg-white/70 border border-violet-400/40 flex items-center justify-center shrink-0"><i data-lucide="scan-barcode" class="w-5 h-5 text-violet-600"></i></span>
        <span class="min-w-0">
          <span class="block text-sm font-extrabold text-slate-800">Sirkulasi Scan Kilat</span>
          <span class="block text-[10px] text-slate-500 font-semibold">Pinjam &amp; kembalikan buku via alat scan PANDA</span>
        </span>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto shrink-0"></i>
      </a>
      <a href="buku_tamu.php" class="flex items-center gap-3 rounded-xl border border-emerald-400/30 bg-emerald-500/10 px-4 py-3.5 hover:bg-emerald-500/20 transition">
        <span class="w-10 h-10 rounded-xl bg-white/70 border border-emerald-400/40 flex items-center justify-center shrink-0"><i data-lucide="door-open" class="w-5 h-5 text-emerald-600"></i></span>
        <span class="min-w-0">
          <span class="block text-sm font-extrabold text-slate-800">Buku Tamu Digital</span>
          <span class="block text-[10px] text-slate-500 font-semibold">Catat kunjungan pengunjung perpustakaan</span>
        </span>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto shrink-0"></i>
      </a>
      <a href="cetak_stiker.php" class="flex items-center gap-3 rounded-xl border border-cyan-400/30 bg-cyan-500/10 px-4 py-3.5 hover:bg-cyan-500/20 transition">
        <span class="w-10 h-10 rounded-xl bg-white/70 border border-cyan-400/40 flex items-center justify-center shrink-0"><i data-lucide="printer" class="w-5 h-5 text-cyan-600"></i></span>
        <span class="min-w-0">
          <span class="block text-sm font-extrabold text-slate-800">Cetak Stiker Barcode</span>
          <span class="block text-[10px] text-slate-500 font-semibold">Label 40 x 20 mm untuk setiap eksemplar</span>
        </span>
        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 ml-auto shrink-0"></i>
      </a>
    </div>
    <div class="mt-5 pt-4 border-t border-slate-200">
      <div class="rounded-xl bg-amber-500/[0.07] border border-amber-400/25 px-4 py-3">
      <p class="text-[11px] text-slate-600 leading-relaxed font-medium flex items-start gap-2">
        <i data-lucide="info" class="w-3.5 h-3.5 text-amber-500 shrink-0 mt-0.5"></i>
        <span>Pengaturan berlaku: lama pinjam <b><?php echo (int) get_setting('perpus_lama_pinjam', '7'); ?> hari</b>,
        maks <b><?php echo (int) get_setting('perpus_maks_pinjam', '3'); ?> buku</b>,
        denda <b><?php echo format_rupiah(get_setting('perpus_denda_hari', '500')); ?>/hari</b>.</span>
      </p>
      </div>
    </div>
  </div>
</div>

<!-- ================= AKTIVITAS SIRKULASI TERAKHIR ================= -->
<div class="glass rounded-2xl p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="history" class="w-5 h-5 text-indigo-500"></i> Aktivitas Sirkulasi Terakhir
    </h2>
    <a href="sirkulasi.php" class="text-[11px] font-extrabold text-amber-600 hover:text-amber-700 inline-flex items-center gap-1">
      Buka Sirkulasi <i data-lucide="arrow-right" class="w-3 h-3"></i>
    </a>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-aktivitas">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Waktu</th>
          <th class="px-3 py-3 font-extrabold">Peminjam</th>
          <th class="px-3 py-3 font-extrabold">Kode</th>
          <th class="px-3 py-3 font-extrabold">Judul Buku</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftarAkt) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada aktivitas sirkulasi.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftarAkt as $a):
            $sudahKembali = ($a['status'] === 'Kembali');
            $waktuTampil  = $sudahKembali ? format_tanggal($a['tgl_kembali']) : format_tanggal($a['tgl_pinjam']);
            $labelWaktu   = $sudahKembali ? 'kembali' : 'pinjam';
            $telat        = (!$sudahKembali && strtotime($a['jatuh_tempo']) < strtotime(date('Y-m-d')));
        ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 text-xs text-slate-500 font-semibold whitespace-nowrap">
            <span class="text-slate-400">[<?php echo $labelWaktu; ?>]</span> <?php echo $waktuTampil; ?>
          </td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800"><?php echo e($a['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($a['identitas']); ?></p>
          </td>
          <td class="px-3 py-3 font-bold text-amber-700 whitespace-nowrap" data-nilai="<?php echo e($a['kode']); ?>"><?php echo e($a['kode']); ?></td>
          <td class="px-3 py-3 font-semibold text-slate-700"><?php echo e($a['judul']); ?></td>
          <td class="px-3 py-3">
            <?php if ($sudahKembali): ?>
              <?php echo badge_pill('Kembali', 'emerald'); ?>
            <?php elseif ($telat): ?>
              <?php echo badge_pill('Terlambat', 'rose'); ?>
            <?php else: ?>
              <?php echo badge_pill('Dipinjam', 'amber'); ?>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-tempo', perHalaman: [10, 25, 50, 0], awal: 10 });
initTabel({ tabel: '#tabel-aktivitas', perHalaman: [10, 25, 50, 0], awal: 10 });
</script>

<?php require '_footer.php'; ?>
