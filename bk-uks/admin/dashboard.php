<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/dashboard.php
 * Ringkasan harian dua bidang dalam satu aplikasi:
 *   - UKS   : kunjungan hari ini, dipulangkan, dirujuk,
 *             obat stok kritis & kedaluwarsa <= 60 hari
 *   - BK    : siswa early warning, sesi menunggu, sesi hari ini,
 *             surat panggilan bulan ini
 * Ditambah tabel kunjungan UKS terakhir & sesi terdekat + aksi cepat.
 * ============================================================ */
require_once '_init.php';

/* ---------- Helper hitung cepat ---------- */
function hitung_sql($sql) {
    global $koneksi;
    $res = mysqli_query($koneksi, $sql);
    if (!$res) { return 0; }
    $row = mysqli_fetch_row($res);
    return ($row) ? (int) $row[0] : 0;
}

/* ---------- Statistik UKS ---------- */
$u_kunjungan   = hitung_sql("SELECT COUNT(*) FROM bkuks_uks WHERE tanggal = CURDATE()");
$u_pulang      = hitung_sql("SELECT COUNT(*) FROM bkuks_uks WHERE tanggal = CURDATE() AND status_akhir = 'Dipulangkan'");
$u_dirujuk     = hitung_sql("SELECT COUNT(*) FROM bkuks_uks WHERE tanggal = CURDATE() AND status_akhir = 'Dirujuk'");
$u_kritis      = hitung_sql("SELECT COUNT(*) FROM bkuks_obat WHERE stok <= min_stok");
$u_kedaluwarsa = hitung_sql("SELECT COUNT(*) FROM bkuks_obat WHERE kedaluwarsa IS NOT NULL AND kedaluwarsa >= CURDATE() AND kedaluwarsa <= DATE_ADD(CURDATE(), INTERVAL 60 DAY)");

/* ---------- Statistik BK ---------- */
$b_ew       = hitung_sql("SELECT COUNT(*) FROM users WHERE counseling_flag = 1 AND status_aktif = 'aktif'");
$b_menunggu = hitung_sql("SELECT COUNT(*) FROM bkuks_sesi WHERE status = 'Menunggu'");
$b_hari_ini = hitung_sql("SELECT COUNT(*) FROM bkuks_sesi WHERE tanggal = CURDATE() AND status <> 'Batal'");
$b_surat    = hitung_sql("SELECT COUNT(*) FROM bkuks_surat_panggilan WHERE YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE())");

/* ---------- Kunjungan UKS terakhir (8) ---------- */
$kunjungan_terakhir = array();
$res = mysqli_query($koneksi,
    "SELECT k.tanggal, k.jam, k.keluhan, k.status_akhir, u.nama, u.identitas, kl.nama AS kelas_nama
     FROM bkuks_uks k
     JOIN users u ON u.id = k.user_id
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     ORDER BY k.tanggal DESC, k.jam DESC
     LIMIT 8");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $kunjungan_terakhir[] = $row; } }

/* ---------- Sesi BK terdekat (8) ---------- */
$sesi_terdekat = array();
$res = mysqli_query($koneksi,
    "SELECT s.id, s.tanggal, s.jam, s.status, s.sumber, s.keluhan, u.nama AS siswa_nama,
            kl.nama AS kelas_nama, a.nama AS guru_nama
     FROM bkuks_sesi s
     JOIN users u ON u.id = s.user_id
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     LEFT JOIN admins a ON a.id = s.guru_id
     WHERE s.status IN ('Menunggu','Berlangsung') AND s.tanggal >= CURDATE()
     ORDER BY s.tanggal ASC, s.jam ASC
     LIMIT 8");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $sesi_terdekat[] = $row; } }

/* ---------- Badge status akhir kunjungan ---------- */
function badge_status_akhir($status) {
    if ($status === 'Kembali ke Kelas')  { return badge_pill('Kembali ke Kelas', 'emerald'); }
    if ($status === 'Istirahat di UKS')  { return badge_pill('Istirahat di UKS', 'amber'); }
    if ($status === 'Dipulangkan')       { return badge_pill('Dipulangkan', 'sky'); }
    if ($status === 'Dirujuk')           { return badge_pill('Dirujuk', 'rose'); }
    return badge_pill((string) $status, 'slate');
}

/* ---------- Badge status & sumber sesi ---------- */
function badge_status_sesi($status) {
    if ($status === 'Menunggu')    { return badge_pill('Menunggu', 'amber'); }
    if ($status === 'Berlangsung') { return badge_pill('Berlangsung', 'sky'); }
    if ($status === 'Selesai')     { return badge_pill('Selesai', 'emerald'); }
    if ($status === 'Batal')       { return badge_pill('Batal', 'slate'); }
    return badge_pill((string) $status, 'slate');
}

function badge_sumber_sesi($sumber) {
    if ($sumber === 'Mandiri')       { return badge_pill('Mandiri', 'sky'); }
    if ($sumber === 'Early Warning') { return badge_pill('Early Warning', 'rose'); }
    if ($sumber === 'Manual')        { return badge_pill('Manual', 'slate'); }
    return badge_pill((string) $sumber, 'slate');
}

$aktif    = 'dashboard';
$judul    = 'Dashboard BK & UKS';
$subjudul = 'Ringkasan kesehatan (UKS) dan konseling (BK) hari ini';
require '_header.php';
?>

<!-- ================= AKSI CEPAT ================= -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <a href="uks_scan.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3 group">
    <div class="w-11 h-11 rounded-xl btn-glossy flex items-center justify-center shrink-0"><i data-lucide="scan-line" class="w-5 h-5 text-white"></i></div>
    <div class="min-w-0">
      <p class="text-sm font-extrabold text-slate-800 truncate">Scan Kartu UKS</p>
      <p class="text-[10px] text-slate-500 font-semibold">Kartu peringatan medis</p>
    </div>
  </a>
  <a href="uks_kunjungan.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center shrink-0"><i data-lucide="stethoscope" class="w-5 h-5 text-emerald-600"></i></div>
    <div class="min-w-0">
      <p class="text-sm font-extrabold text-slate-800 truncate">Log Kunjungan</p>
      <p class="text-[10px] text-slate-500 font-semibold">Riwayat &amp; pemeriksaan UKS</p>
    </div>
  </a>
  <a href="bk_antrean.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center shrink-0"><i data-lucide="shield-alert" class="w-5 h-5 text-amber-600"></i></div>
    <div class="min-w-0">
      <p class="text-sm font-extrabold text-slate-800 truncate">Antrean BK</p>
      <p class="text-[10px] text-slate-500 font-semibold">Early warning siswa</p>
    </div>
  </a>
  <a href="bk_sesi.php" class="glass glass-hover rounded-2xl p-4 flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl bg-indigo-500/10 border border-indigo-500/25 flex items-center justify-center shrink-0"><i data-lucide="calendar-clock" class="w-5 h-5 text-indigo-600"></i></div>
    <div class="min-w-0">
      <p class="text-sm font-extrabold text-slate-800 truncate">Sesi BK</p>
      <p class="text-[10px] text-slate-500 font-semibold">Jadwal konseling</p>
    </div>
  </a>
</div>

<!-- ================= STATISTIK ================= -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-6">

  <!-- Seksi UKS -->
  <div class="glass rounded-2xl p-5">
    <div class="flex items-center gap-2 mb-4">
      <div class="w-9 h-9 rounded-xl btn-glossy flex items-center justify-center"><i data-lucide="heart-pulse" class="w-5 h-5 text-white"></i></div>
      <h2 class="font-extrabold text-sm">Kesehatan - UKS Hari Ini</h2>
      <span class="badge border-rose-300 text-rose-600 bg-rose-50 ml-auto"><?php echo tgl_id(date('Y-m-d'), false); ?></span>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
      <div class="rounded-xl border border-slate-200 bg-white/70 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Kunjungan</p>
        <p class="text-2xl font-extrabold text-slate-800 mt-0.5"><?php echo $u_kunjungan; ?></p>
      </div>
      <div class="rounded-xl border border-sky-200 bg-sky-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-500">Dipulangkan</p>
        <p class="text-2xl font-extrabold text-sky-600 mt-0.5"><?php echo $u_pulang; ?></p>
      </div>
      <div class="rounded-xl border border-rose-200 bg-rose-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-500">Dirujuk</p>
        <p class="text-2xl font-extrabold text-rose-600 mt-0.5"><?php echo $u_dirujuk; ?></p>
      </div>
      <div class="rounded-xl border border-amber-200 bg-amber-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500">Obat Stok Kritis</p>
        <p class="text-2xl font-extrabold text-amber-600 mt-0.5"><?php echo $u_kritis; ?></p>
      </div>
      <div class="rounded-xl border border-amber-200 bg-amber-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500">Kedaluwarsa &le;60 Hari</p>
        <p class="text-2xl font-extrabold text-amber-600 mt-0.5"><?php echo $u_kedaluwarsa; ?></p>
      </div>
      <a href="obat.php" class="rounded-xl border border-emerald-200 bg-emerald-500/5 px-3 py-3 flex flex-col justify-center hover:bg-emerald-500/10 transition">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-500">Kelola</p>
        <p class="text-xs font-extrabold text-emerald-600 mt-1 flex items-center gap-1">Stok Obat &amp; P3K <i data-lucide="arrow-right" class="w-3 h-3"></i></p>
      </a>
    </div>
  </div>

  <!-- Seksi BK -->
  <div class="glass rounded-2xl p-5">
    <div class="flex items-center gap-2 mb-4">
      <div class="w-9 h-9 rounded-xl bg-indigo-500/10 border border-indigo-500/25 flex items-center justify-center"><i data-lucide="messages-square" class="w-5 h-5 text-indigo-600"></i></div>
      <h2 class="font-extrabold text-sm">Konseling - BK</h2>
      <span class="badge border-indigo-300 text-indigo-600 bg-indigo-50 ml-auto"><?php echo htmlspecialchars(label_peran($admin_role)); ?></span>
    </div>
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
      <div class="rounded-xl border border-rose-200 bg-rose-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-500">Early Warning</p>
        <p class="text-2xl font-extrabold text-rose-600 mt-0.5"><?php echo $b_ew; ?></p>
        <p class="text-[10px] text-slate-400 font-semibold">siswa perlu didampingi</p>
      </div>
      <div class="rounded-xl border border-amber-200 bg-amber-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-500">Sesi Menunggu</p>
        <p class="text-2xl font-extrabold text-amber-600 mt-0.5"><?php echo $b_menunggu; ?></p>
        <p class="text-[10px] text-slate-400 font-semibold">menunggu diproses</p>
      </div>
      <div class="rounded-xl border border-sky-200 bg-sky-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-500">Sesi Hari Ini</p>
        <p class="text-2xl font-extrabold text-sky-600 mt-0.5"><?php echo $b_hari_ini; ?></p>
        <p class="text-[10px] text-slate-400 font-semibold">jadwal konseling</p>
      </div>
      <div class="rounded-xl border border-violet-200 bg-violet-500/5 px-3 py-3">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-violet-500">Surat Bulan Ini</p>
        <p class="text-2xl font-extrabold text-violet-600 mt-0.5"><?php echo $b_surat; ?></p>
        <p class="text-[10px] text-slate-400 font-semibold">surat panggilan orang tua</p>
      </div>
      <a href="bk_catatan.php" class="rounded-xl border border-violet-200 bg-violet-500/5 px-3 py-3 flex flex-col justify-center hover:bg-violet-500/10 transition">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-violet-500">Catatan Kasus</p>
        <p class="text-xs font-extrabold text-violet-600 mt-1 flex items-center gap-1"><i data-lucide="lock" class="w-3 h-3"></i> Privat &amp; Terenkripsi <i data-lucide="arrow-right" class="w-3 h-3"></i></p>
      </a>
      <a href="karier.php" class="rounded-xl border border-cyan-200 bg-cyan-500/5 px-3 py-3 flex flex-col justify-center hover:bg-cyan-500/10 transition">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-cyan-500">Pemetaan</p>
        <p class="text-xs font-extrabold text-cyan-600 mt-1 flex items-center gap-1">Rencana Karier <i data-lucide="arrow-right" class="w-3 h-3"></i></p>
      </a>
    </div>
  </div>
</div>

<!-- ================= TABEL RINGKAS ================= -->
<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">

  <!-- Kunjungan UKS terakhir -->
  <div class="glass rounded-2xl p-5">
    <div class="flex items-center justify-between gap-3 mb-3">
      <h2 class="font-extrabold text-sm flex items-center gap-2"><i data-lucide="stethoscope" class="w-4 h-4 text-rose-500"></i> Kunjungan UKS Terakhir</h2>
      <a href="uks_kunjungan.php" class="text-[11px] font-extrabold text-rose-600 hover:text-rose-700 flex items-center gap-1">Semua <i data-lucide="arrow-right" class="w-3 h-3"></i></a>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-xs min-w-[520px]" id="tabel-uks-dash">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-400">
            <th class="px-2.5 py-2.5 font-extrabold">Tanggal</th>
            <th class="px-2.5 py-2.5 font-extrabold">Nama</th>
            <th class="px-2.5 py-2.5 font-extrabold">Keluhan</th>
            <th class="px-2.5 py-2.5 font-extrabold">Status Akhir</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($kunjungan_terakhir) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="4" class="px-2.5 py-6 text-center text-slate-400">Belum ada kunjungan UKS.</td></tr>
          <?php endif; ?>
          <?php foreach ($kunjungan_terakhir as $k): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-2.5 py-2.5 whitespace-nowrap font-bold text-slate-600" data-nilai="<?php echo e(tgl_id($k['tanggal'], false)); ?>"><?php echo e(tgl_id($k['tanggal'], false)); ?><br><span class="text-[10px] text-slate-400 font-semibold"><?php echo e(substr((string) $k['jam'], 0, 5)); ?></span></td>
            <td class="px-2.5 py-2.5 font-bold text-slate-800"><?php echo e($k['nama']); ?><br><span class="text-[10px] text-slate-400 font-semibold"><?php echo e($k['kelas_nama'] !== null && $k['kelas_nama'] !== '' ? $k['kelas_nama'] : '-'); ?></span></td>
            <td class="px-2.5 py-2.5 text-slate-600 max-w-[180px] truncate" title="<?php echo e($k['keluhan']); ?>"><?php echo e($k['keluhan'] !== '' ? $k['keluhan'] : '-'); ?></td>
            <td class="px-2.5 py-2.5"><?php echo badge_status_akhir($k['status_akhir']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Sesi BK terdekat -->
  <div class="glass rounded-2xl p-5">
    <div class="flex items-center justify-between gap-3 mb-3">
      <h2 class="font-extrabold text-sm flex items-center gap-2"><i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-500"></i> Sesi Konseling Terdekat</h2>
      <a href="bk_sesi.php" class="text-[11px] font-extrabold text-indigo-600 hover:text-indigo-700 flex items-center gap-1">Semua <i data-lucide="arrow-right" class="w-3 h-3"></i></a>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-xs min-w-[520px]" id="tabel-sesi-dash">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-400">
            <th class="px-2.5 py-2.5 font-extrabold">Jadwal</th>
            <th class="px-2.5 py-2.5 font-extrabold">Siswa</th>
            <th class="px-2.5 py-2.5 font-extrabold">Guru BK</th>
            <th class="px-2.5 py-2.5 font-extrabold">Sumber</th>
            <th class="px-2.5 py-2.5 font-extrabold">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($sesi_terdekat) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="5" class="px-2.5 py-6 text-center text-slate-400">Tidak ada sesi terjadwal.</td></tr>
          <?php endif; ?>
          <?php foreach ($sesi_terdekat as $s): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-2.5 py-2.5 whitespace-nowrap font-bold text-slate-600" data-nilai="<?php echo e(tgl_id($s['tanggal'], false)); ?>"><?php echo e(tgl_id($s['tanggal'], false)); ?><br><span class="text-[10px] text-slate-400 font-semibold"><?php echo e($s['jam'] !== null && $s['jam'] !== '' ? substr((string) $s['jam'], 0, 5) : '-'); ?></span></td>
            <td class="px-2.5 py-2.5 font-bold text-slate-800"><?php echo e($s['siswa_nama']); ?><br><span class="text-[10px] text-slate-400 font-semibold"><?php echo e($s['kelas_nama'] !== null && $s['kelas_nama'] !== '' ? $s['kelas_nama'] : '-'); ?></span></td>
            <td class="px-2.5 py-2.5 text-slate-600"><?php echo e($s['guru_nama'] !== null && $s['guru_nama'] !== '' ? $s['guru_nama'] : 'Belum ditentukan'); ?></td>
            <td class="px-2.5 py-2.5"><?php echo badge_sumber_sesi($s['sumber']); ?></td>
            <td class="px-2.5 py-2.5"><?php echo badge_status_sesi($s['status']); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-uks-dash', kolomNoSort: [], perHalaman: [8, 25, 0], awal: 8 });
initTabel({ tabel: '#tabel-sesi-dash', kolomNoSort: [], perHalaman: [8, 25, 0], awal: 8 });
</script>

<?php require '_footer.php'; ?>
