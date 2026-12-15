<?php
/* ============================================================
 * E-PRESENSI - admin/dashboard.php
 * Beranda admin: kartu statistik harian, tabel scan terakhir
 * hari ini (DataTables), dan kartu aksi cepat.
 * ============================================================ */
require_once '_init.php';

/* ---------- Statistik warga sekolah (1 query) ---------- */
$statWarga = array('siswa' => 0, 'guru' => 0, 'staf' => 0, 'bk' => 0);
$q = mysqli_query($koneksi,
    "SELECT SUM(jenis = 'Siswa') AS siswa, SUM(jenis = 'Guru') AS guru,
            SUM(jenis = 'Staf')  AS staf,  SUM(counseling_flag = 1 AND jenis = 'Siswa') AS bk
     FROM users");
if ($q && ($r = mysqli_fetch_assoc($q))) {
    $statWarga = array(
        'siswa' => (int) $r['siswa'],
        'guru'  => (int) $r['guru'],
        'staf'  => (int) $r['staf'],
        'bk'    => (int) $r['bk'],
    );
}

/* ---------- Statistik presensi hari ini + izin menunggu (1 query) ---------- */
$statHari = array('hadir' => 0, 'telat' => 0, 'belum' => 0, 'izin' => 0);
$q = mysqli_query($koneksi,
    "SELECT SUM(jam_datang IS NOT NULL) AS hadir,
            SUM(status_datang = 'Terlambat') AS telat,
            SUM(jam_datang IS NOT NULL AND jam_pulang IS NULL) AS belum,
            (SELECT COUNT(*) FROM presensi_izin WHERE status = 'Menunggu') AS izin
     FROM presensi_log
     WHERE tanggal = CURDATE()");
if ($q && ($r = mysqli_fetch_assoc($q))) {
    $statHari = array(
        'hadir' => (int) $r['hadir'],
        'telat' => (int) $r['telat'],
        'belum' => (int) $r['belum'],
        'izin'  => (int) $r['izin'],
    );
}

/* ---------- Scan terakhir hari ini ---------- */
$riwayat = array();
$stmt = mysqli_prepare($koneksi,
    "SELECT pl.id, pl.jam_datang, pl.jam_pulang, pl.status_datang, pl.telat_menit, pl.status_harian, pl.sumber,
            u.nama, u.jenis, u.jabatan, k.nama AS kelas_nama
     FROM presensi_log pl
     JOIN users u ON u.id = pl.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE pl.tanggal = CURDATE()
     ORDER BY COALESCE(pl.jam_pulang, pl.jam_datang, CONCAT(pl.tanggal, ' 00:00:00')) DESC, pl.id DESC
     LIMIT 50");
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($r = mysqli_fetch_assoc($res)) { $riwayat[] = $r; }

/* Badge status harian kecil (H/S/I/A) */
function chip_harian_dashboard($st) {
    if ($st === 'H') { return badge_pill('Hadir', 'emerald'); }
    if ($st === 'S') { return badge_pill('Sakit', 'amber'); }
    if ($st === 'I') { return badge_pill('Izin', 'sky'); }
    if ($st === 'A') { return badge_pill('Alpa', 'rose'); }
    return badge_pill((string) $st, 'slate');
}

/* Tombol HAPUS hanya untuk peran Administrator / Kesiswaan */
$bolehHapus = boleh(array('admin', 'kesiswaan'));
$colspanTabel = $bolehHapus ? 9 : 8;

$aktif    = 'dashboard';
$judul    = 'Dashboard';
$subjudul = 'Ringkasan kehadiran & kedisiplinan hari ini - ' . tgl_id(date('Y-m-d'));
require_once '_header.php';
?>

<!-- ---------- Sambutan dashboard + menu dropdown ---------- -->
<section class="relative z-20 mb-5 rounded-3xl border border-white/80 bg-gradient-to-br from-white/90 via-emerald-50/80 to-sky-50/90 p-5 sm:p-7 shadow-[0_18px_50px_-32px_rgba(16,120,105,.38)]">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-5">
    <div class="max-w-2xl">
      <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200/80 bg-white/75 px-3 py-1 text-[10px] font-extrabold uppercase tracking-[.16em] text-emerald-700">
        <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Ruang kendali presensi
      </span>
      <h2 class="mt-3 text-xl sm:text-2xl font-extrabold tracking-tight text-slate-800">
        Selamat datang, <?php echo e($admin_nama); ?>
      </h2>
      <p class="mt-1.5 text-xs sm:text-sm leading-relaxed text-slate-500">
        Pantau kehadiran dan buka fitur yang Anda perlukan dari satu tempat.
      </p>
    </div>

    <div class="relative shrink-0">
      <button id="btn-menu-dashboard" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="menu-dashboard"
              class="group inline-flex h-12 items-center justify-center gap-2.5 rounded-2xl bg-white/90 px-4 text-xs font-extrabold text-slate-700 shadow-sm ring-1 ring-slate-200/80 transition hover:-translate-y-0.5 hover:bg-white hover:shadow-lg focus:outline-none focus-visible:ring-4 focus-visible:ring-emerald-200">
        <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 transition group-hover:bg-emerald-100">
          <i data-lucide="layout-grid" class="w-4 h-4"></i>
        </span>
        Jelajahi menu
        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400 transition-transform" id="ikon-menu-dashboard"></i>
      </button>

      <div id="menu-dashboard" class="hidden absolute right-0 top-[calc(100%+10px)] z-50 w-[min(92vw,760px)] max-h-[70vh] overflow-y-auto rounded-3xl border border-white/90 bg-white/95 p-3 sm:p-4 shadow-[0_28px_80px_-28px_rgba(15,23,42,.35)] backdrop-blur-xl"
           role="menu" aria-labelledby="btn-menu-dashboard">
        <div class="mb-3 flex items-center justify-between gap-3 px-1">
          <div>
            <p class="text-sm font-extrabold text-slate-800">Menu E-Presensi</p>
            <p class="mt-0.5 text-[10px] font-medium text-slate-400">Pilih fitur untuk melanjutkan</p>
          </div>
          <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[9px] font-extrabold uppercase tracking-wider text-emerald-700">Akses sesuai peran</span>
        </div>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
          <?php $menuGrupDropdown = false; ?>
          <?php foreach ($MENU_TAMPIL as $menuDashboard): ?>
            <?php if (isset($menuDashboard['grup'])): ?>
              <?php if ($menuGrupDropdown): ?></div><?php endif; ?>
              <?php $menuGrupDropdown = true; ?>
              <div class="rounded-2xl bg-slate-50/80 p-2.5">
                <p class="mb-1.5 px-2 text-[9px] font-extrabold uppercase tracking-[.15em] text-slate-400"><?php echo e($menuDashboard['grup']); ?></p>
            <?php else: ?>
              <?php if ($menuDashboard['id'] !== 'dashboard'): ?>
              <a href="<?php echo e($menuDashboard['href']); ?>"
                 <?php echo isset($menuDashboard['luar']) ? 'target="_blank" rel="noopener"' : ''; ?>
                 role="menuitem"
                 class="group flex items-center gap-2.5 rounded-xl px-2 py-2 text-[11px] font-bold text-slate-600 transition hover:bg-white hover:text-emerald-700 hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-300">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-slate-200/70 bg-white text-slate-500 shadow-sm transition group-hover:border-emerald-200 group-hover:bg-emerald-50 group-hover:text-emerald-700">
                  <i data-lucide="<?php echo e($menuDashboard['ikon']); ?>" class="w-4 h-4"></i>
                </span>
                <span class="min-w-0 flex-1 truncate"><?php echo e($menuDashboard['label']); ?></span>
                <?php if (isset($menuDashboard['luar'])): ?>
                <i data-lucide="external-link" class="w-3 h-3 shrink-0 text-slate-300"></i>
                <?php endif; ?>
              </a>
              <?php endif; ?>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php if ($menuGrupDropdown): ?></div><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ---------- Kartu statistik ---------- -->
<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total Siswa</p>
        <p class="text-2xl font-extrabold text-slate-800 mt-1"><?php echo $statWarga['siswa']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-fuchsia-500/10 border border-fuchsia-500/25 flex items-center justify-center">
        <i data-lucide="graduation-cap" class="w-5 h-5 text-fuchsia-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Guru</p>
        <p class="text-2xl font-extrabold text-slate-800 mt-1"><?php echo $statWarga['guru']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-indigo-500/10 border border-indigo-500/25 flex items-center justify-center">
        <i data-lucide="presentation" class="w-5 h-5 text-indigo-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Staf</p>
        <p class="text-2xl font-extrabold text-slate-800 mt-1"><?php echo $statWarga['staf']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-slate-500/10 border border-slate-400/25 flex items-center justify-center">
        <i data-lucide="briefcase" class="w-5 h-5 text-slate-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Hadir Hari Ini</p>
        <p class="text-2xl font-extrabold text-emerald-600 mt-1"><?php echo $statHari['hadir']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center">
        <i data-lucide="scan-line" class="w-5 h-5 text-emerald-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Terlambat</p>
        <p class="text-2xl font-extrabold text-amber-600 mt-1"><?php echo $statHari['telat']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center">
        <i data-lucide="alarm-clock" class="w-5 h-5 text-amber-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Belum Pulang</p>
        <p class="text-2xl font-extrabold text-sky-600 mt-1"><?php echo $statHari['belum']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-sky-500/10 border border-sky-500/25 flex items-center justify-center">
        <i data-lucide="door-open" class="w-5 h-5 text-sky-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Izin Menunggu</p>
        <p class="text-2xl font-extrabold text-violet-600 mt-1"><?php echo $statHari['izin']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center">
        <i data-lucide="file-check" class="w-5 h-5 text-violet-600"></i>
      </span>
    </div>
  </div>

  <div class="glass glass-hover rounded-2xl p-4 sm:p-5">
    <div class="flex items-center justify-between">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa Flag BK</p>
        <p class="text-2xl font-extrabold text-rose-600 mt-1"><?php echo $statWarga['bk']; ?></p>
      </div>
      <span class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center">
        <i data-lucide="heart-handshake" class="w-5 h-5 text-rose-600"></i>
      </span>
    </div>
  </div>
</div>

<!-- ---------- Aksi cepat ---------- -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mt-5">
  <a href="../index.php" target="_blank" rel="noopener" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <span class="w-10 h-10 rounded-xl btn-glossy flex items-center justify-center shrink-0"><i data-lucide="monitor-play" class="w-5 h-5 text-white"></i></span>
    <span>
      <span class="block text-sm font-extrabold text-slate-800">Layar Kiosk</span>
      <span class="block text-[10px] text-slate-500 font-semibold">Buka gerbang scan kartu</span>
    </span>
  </a>
  <a href="mobile_scan.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <span class="w-10 h-10 rounded-xl bg-sky-500/10 border border-sky-500/25 flex items-center justify-center shrink-0"><i data-lucide="smartphone" class="w-5 h-5 text-sky-600"></i></span>
    <span>
      <span class="block text-sm font-extrabold text-slate-800">Scan Mobile</span>
      <span class="block text-[10px] text-slate-500 font-semibold">Presensi via kamera HP</span>
    </span>
  </a>
  <a href="import_warga.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <span class="w-10 h-10 rounded-xl bg-pink-500/10 border border-pink-500/25 flex items-center justify-center shrink-0"><i data-lucide="file-spreadsheet" class="w-5 h-5 text-pink-600"></i></span>
    <span>
      <span class="block text-sm font-extrabold text-slate-800">Import Excel/CSV</span>
      <span class="block text-[10px] text-slate-500 font-semibold">Masukkan data warga massal</span>
    </span>
  </a>
  <a href="cetak_kartu.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <span class="w-10 h-10 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center shrink-0"><i data-lucide="credit-card" class="w-5 h-5 text-violet-600"></i></span>
    <span>
      <span class="block text-sm font-extrabold text-slate-800">Cetak Kartu</span>
      <span class="block text-[10px] text-slate-500 font-semibold">Kartu barcode CR80</span>
    </span>
  </a>
</div>

<!-- ---------- Scan terakhir hari ini ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="activity" class="w-5 h-5 text-emerald-600"></i> Scan Terakhir Hari Ini
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat); ?> scan</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-scan" type="text" placeholder="Cari nama / kelas..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-scan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Kelas / Jabatan</th>
          <th class="px-3 py-3 font-extrabold">Datang</th>
          <th class="px-3 py-3 font-extrabold">Pulang</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Telat (menit)</th>
          <th class="px-3 py-3 font-extrabold">Sumber</th>
          <?php if ($bolehHapus): ?>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (count($riwayat) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="<?php echo $colspanTabel; ?>" class="px-3 py-8 text-center text-slate-400">Belum ada scan hari ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($riwayat as $r): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($r['nama']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($r['jenis']); ?>"><?php
            if ($r['jenis'] === 'Siswa') { echo badge_pill('Siswa', 'fuchsia'); }
            elseif ($r['jenis'] === 'Guru') { echo badge_pill('Guru', 'indigo'); }
            else { echo badge_pill('Staf', 'slate'); }
          ?></td>
          <td class="px-3 py-3 text-xs text-slate-600 font-semibold"><?php echo e($r['kelas_nama'] !== null && $r['kelas_nama'] !== '' ? $r['kelas_nama'] : (string) $r['jabatan']); ?></td>
          <td class="px-3 py-3 font-bold text-slate-700" data-nilai="<?php echo e($r['jam_datang'] ? date('H:i', strtotime($r['jam_datang'])) : ''); ?>"><?php echo $r['jam_datang'] ? date('H:i', strtotime($r['jam_datang'])) : '-'; ?></td>
          <td class="px-3 py-3 text-slate-600" data-nilai="<?php echo e($r['jam_pulang'] ? date('H:i', strtotime($r['jam_pulang'])) : ''); ?>"><?php echo $r['jam_pulang'] ? date('H:i', strtotime($r['jam_pulang'])) : '-'; ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($r['status_harian']); ?>">
            <?php
              if ($r['status_harian'] === 'H' && $r['status_datang'] === 'Terlambat') {
                  echo badge_pill('Terlambat', 'amber');
              } else {
                  echo chip_harian_dashboard($r['status_harian']);
              }
            ?>
          </td>
          <td class="px-3 py-3 font-bold <?php echo (int) $r['telat_menit'] > 0 ? 'text-amber-600' : 'text-slate-400'; ?>"><?php echo (int) $r['telat_menit']; ?></td>
          <td class="px-3 py-3"><span class="text-[11px] font-bold text-slate-500"><?php echo e($r['sumber']); ?></span></td>
          <?php if ($bolehHapus): ?>
          <td class="px-3 py-3">
            <form method="POST" action="edit_log.php" onsubmit="return confirm('Yakin HAPUS presensi ini? Data hadir akan dihilangkan dari rekap hari ini. Tindakan tercatat di riwayat edit.');">
              <input type="hidden" name="aksi" value="hapus">
              <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
              <input type="hidden" name="back" value="dashboard.php">
              <button type="submit" title="Hapus presensi ini (mis. salah scan)"
                      class="h-7 px-2.5 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[10.5px] font-extrabold inline-flex items-center gap-1 hover:bg-rose-500/25 transition">
                <i data-lucide="trash-2" class="w-3 h-3"></i> Hapus
              </button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-scan',
  cari: '#cari-scan',
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

(function () {
  var tombol = document.getElementById('btn-menu-dashboard');
  var menu = document.getElementById('menu-dashboard');
  var ikon = document.getElementById('ikon-menu-dashboard');
  if (!tombol || !menu) { return; }

  function tutupMenu() {
    menu.classList.add('hidden');
    tombol.setAttribute('aria-expanded', 'false');
    if (ikon) { ikon.classList.remove('rotate-180'); }
  }

  tombol.addEventListener('click', function (event) {
    event.stopPropagation();
    var buka = menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !buka);
    tombol.setAttribute('aria-expanded', buka ? 'true' : 'false');
    if (ikon) { ikon.classList.toggle('rotate-180', buka); }
  });

  document.addEventListener('click', function (event) {
    if (!menu.contains(event.target) && !tombol.contains(event.target)) { tutupMenu(); }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !menu.classList.contains('hidden')) {
      tutupMenu();
      tombol.focus();
    }
  });
})();
</script>

<?php require_once '_footer.php'; ?>
