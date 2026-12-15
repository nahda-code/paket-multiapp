<?php
/* ============================================================
 * SIAKAD - admin/siswa_binaan.php
 * DASBOR GURU WALI: SISWA BINAAN & PEMBINAAN
 * ------------------------------------------------------------
 * Untuk peran guru (guru wali pendamping) + admin/kurikulum
 * (pantau per guru). Berbeda dari guru_wali.php (dasbor wali
 * kelas per rombel), halaman ini menampilkan SISWA BINAAN yang
 * ditugaskan Waka Kurikulum pada menu Guru Wali.
 *
 *   - Tugas guru wali (konsep pemerintah): pendampingan
 *     akademik & pembentukan karakter, pemantauan perkembangan
 *     (poin, presensi, status BK), dan komunikasi dengan orang
 *     tua melalui koordinasi wali kelas & Guru BK.
 *   - Notifikasi: setiap pelanggaran/aktivitas poin siswa
 *     binaan otomatis dikirim (WA) ke guru wali, layaknya wali
 *     kelas, sehingga guru wali ikut terlibat di alur BK.
 *   - Catatan pembinaan tersimpan pada siakad_catatan_wali
 *     dengan sumber 'Guru Wali' (terlihat juga di dasbor wali
 *     kelas & di halaman ini).
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('guru', 'admin', 'kurikulum'))) {
    flash_err('Dasbor siswa binaan khusus akun <b>Guru Wali</b>.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $user_id = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);
    $balik   = 'siswa_binaan.php' . ($admin_role !== 'guru' && isset($_POST['guru_filter']) && (int) $_POST['guru_filter'] > 0
                ? '?guru=' . (int) $_POST['guru_filter'] : '');

    /* Siswa harus merupakan BINAAN guru yang sedang login
       (atau bebas untuk admin/kurikulum yang memantau). */
    $bolehTulis = false;
    $binaan = null;
    if ($user_id > 0) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT gw.id, gw.guru_id, u.nama, u.kelas_id
             FROM guru_wali_siswa gw
             JOIN users u ON u.id = gw.user_id
             WHERE gw.user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $binaan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $bolehTulis = ($binaan && ($admin_role !== 'guru' || (int) $binaan['guru_id'] === $admin_id));
    }

    if ($aksi === 'tambah_catatan') {
        $jenis  = isset($_POST['jenis']) ? trim($_POST['jenis']) : 'Bimbingan';
        $isi    = isset($_POST['isi']) ? trim($_POST['isi']) : '';
        $tindak = isset($_POST['tindak_lanjut']) ? trim($_POST['tindak_lanjut']) : '';

        if (!in_array($jenis, array('Bimbingan', 'Peringatan', 'Perkembangan', 'Lainnya'), true)) { $jenis = 'Bimbingan'; }

        if (!$bolehTulis) {
            flash_err('Siswa tidak termasuk binaan Anda (atau tidak ditemukan).');
        } elseif ($isi === '') {
            flash_err('Isi catatan wajib diisi.');
        } else {
            $kelasNull = ($binaan['kelas_id'] !== null && (int) $binaan['kelas_id'] > 0) ? (int) $binaan['kelas_id'] : 0;
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_catatan_wali (kelas_id, user_id, jenis, isi, tindak_lanjut, wali_id, sumber)
                 VALUES (?, ?, ?, ?, ?, ?, 'Guru Wali')");
            mysqli_stmt_bind_param($ins, 'iisssi', $kelasNull, $user_id, $jenis, $isi, $tindak, $admin_id);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Catatan pembinaan <b>Guru Wali</b> untuk ' . e($binaan['nama']) . ' tersimpan.');
            } else {
                flash_err('Gagal menyimpan catatan: ' . e(mysqli_stmt_error($ins)));
            }
            mysqli_stmt_close($ins);
        }
        header('Location: ' . $balik); exit;
    }

    if ($aksi === 'hapus_catatan') {
        $catatan_id = (int) (isset($_POST['catatan_id']) ? $_POST['catatan_id'] : 0);

        /* Hanya penulis catatan guru wali (atau admin) boleh hapus */
        $stmt = mysqli_prepare($koneksi,
            "SELECT sumber, wali_id FROM siakad_catatan_wali WHERE id = ? AND sumber = 'Guru Wali' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $catatan_id);
        mysqli_stmt_execute($stmt);
        $c = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        $bolehHapus = ($c && ($admin_role !== 'guru' || (int) $c['wali_id'] === $admin_id));
        if (!$c) {
            flash_err('Catatan tidak ditemukan.');
        } elseif (!$bolehHapus) {
            flash_err('Anda tidak berhak menghapus catatan ini.');
        } else {
            $del = mysqli_prepare($koneksi, "DELETE FROM siakad_catatan_wali WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $catatan_id);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
            flash_ok('Catatan pembinaan dihapus.');
        }
        header('Location: ' . $balik); exit;
    }

    header('Location: siswa_binaan.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* Tabel penugasan tersedia? (jaring pengaman skema v2 memastikan,
   tetapi tetap dijaga agar halaman tidak error) */
$tabelSiap = false;
$qT = mysqli_query($koneksi, "SHOW TABLES LIKE 'guru_wali_siswa'");
if ($qT && mysqli_num_rows($qT) > 0) { $tabelSiap = true; }

/* Guru yang sedang dipantau:
   - guru            -> akun sendiri
   - admin/kurikulum -> ?guru=ID (default: guru wali pertama) */
$daftar_guru_wali = array();
if ($tabelSiap) {
    $res = mysqli_query($koneksi,
        "SELECT a.id, a.nama, COUNT(gw.user_id) AS jml
         FROM guru_wali_siswa gw
         JOIN admins a ON a.id = gw.guru_id
         GROUP BY a.id, a.nama
         ORDER BY a.nama ASC");
    while ($r = mysqli_fetch_assoc($res)) { $daftar_guru_wali[] = $r; }
}

$guruPantau = ($admin_role === 'guru') ? $admin_id : 0;
$guruPantauNama = '';
if ($admin_role !== 'guru') {
    $guruPantau = (int) (isset($_GET['guru']) ? $_GET['guru'] : 0);
    if ($guruPantau <= 0 && count($daftar_guru_wali) > 0) { $guruPantau = (int) $daftar_guru_wali[0]['id']; }
    foreach ($daftar_guru_wali as $g) { if ((int) $g['id'] === $guruPantau) { $guruPantauNama = $g['nama']; break; } }
} else {
    $guruPantauNama = $admin_nama;
}

/* Siswa binaan */
$binaan = array();
if ($tabelSiap && $guruPantau > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.no_wa,
                u.poin_pelanggaran, u.poin_prestasi, u.counseling_flag,
                gw.catatan_tugas, gw.created_at AS tugas_sejak,
                ka.kelas_id, kl.nama AS kelas_nama
         FROM guru_wali_siswa gw
         JOIN users u ON u.id = gw.user_id
         LEFT JOIN kelas_anggota ka ON ka.user_id = u.id AND ka.is_current = 1
         LEFT JOIN kelas kl ON kl.id = ka.kelas_id
         WHERE gw.guru_id = ?
         ORDER BY u.nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $guruPantau);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $binaan[] = $r; }
    mysqli_stmt_close($stmt);
}

/* Kumpulkan id untuk query lanjutan */
$ids = '';
foreach ($binaan as $b) { $ids .= ($ids === '' ? '' : ',') . (int) $b['id']; }

/* Presensi hari ini */
$presensi_hari_ini = array();
if ($ids !== '') {
    $res = mysqli_query($koneksi,
        "SELECT user_id, status_harian FROM presensi_log WHERE tanggal = CURDATE() AND user_id IN (" . $ids . ")");
    while ($r = mysqli_fetch_assoc($res)) { $presensi_hari_ini[(int) $r['user_id']] = $r['status_harian']; }
}

/* Rekap H/S/I/A bulan berjalan */
$rekap_bulan = array();
if ($ids !== '') {
    $res = mysqli_query($koneksi,
        "SELECT user_id,
                SUM(status_harian = 'H') AS h, SUM(status_harian = 'S') AS s,
                SUM(status_harian = 'I') AS i, SUM(status_harian = 'A') AS a
         FROM presensi_log
         WHERE user_id IN (" . $ids . ") AND tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
         GROUP BY user_id");
    while ($r = mysqli_fetch_assoc($res)) { $rekap_bulan[(int) $r['user_id']] = $r; }
}

/* Keputusan BK terakhir per siswa */
$keputusan_bk = array();
if ($ids !== '') {
    $res = mysqli_query($koneksi,
        "SELECT bk.user_id, bk.keputusan, bk.created_at
         FROM bkuks_keputusan bk
         JOIN (SELECT user_id, MAX(id) AS mid FROM bkuks_keputusan GROUP BY user_id) last
           ON last.mid = bk.id
         WHERE bk.user_id IN (" . $ids . ")");
    while ($r = mysqli_fetch_assoc($res)) { $keputusan_bk[(int) $r['user_id']] = $r; }
}

/* Riwayat poin terakhir (pelanggaran & prestasi) per siswa */
$riwayat_poin = array();
if ($ids !== '') {
    $res = mysqli_query($koneksi,
        "SELECT pp.user_id, pp.tanggal, pp.poin, a.nama AS aturan_nama, a.jenis
         FROM presensi_poin pp
         JOIN presensi_aturan a ON a.id = pp.aturan_id
         WHERE pp.user_id IN (" . $ids . ")
         ORDER BY pp.id DESC
         LIMIT 300");
    while ($r = mysqli_fetch_assoc($res)) {
        $uid = (int) $r['user_id'];
        if (!isset($riwayat_poin[$uid]) || count($riwayat_poin[$uid]) < 8) { $riwayat_poin[$uid][] = $r; }
    }
}

/* Catatan pembinaan (semua sumber) per siswa */
$catatan = array();
if ($ids !== '') {
    $res = mysqli_query($koneksi,
        "SELECT cw.*, u.nama AS siswa, a.nama AS penulis
         FROM siakad_catatan_wali cw
         JOIN users u ON u.id = cw.user_id
         LEFT JOIN admins a ON a.id = cw.wali_id
         WHERE cw.user_id IN (" . $ids . ")
         ORDER BY cw.id DESC");
    while ($r = mysqli_fetch_assoc($res)) { $catatan[] = $r; }
}

/* Ringkasan */
$jmlBk   = 0; $totPoin = 0; $hadirHariIni = 0;
foreach ($binaan as $b) {
    if ((int) $b['counseling_flag'] === 1) { $jmlBk++; }
    $totPoin += (int) $b['poin_pelanggaran'];
    $st = isset($presensi_hari_ini[(int) $b['id']]) ? $presensi_hari_ini[(int) $b['id']] : '';
    if ($st === 'H') { $hadirHariIni++; }
}

$aktif    = 'siswabinaan';
$judul    = 'Siswa Binaan (Guru Wali)';
$subjudul = 'Pendampingan siswa binaan: poin kedisiplinan, presensi, status BK, dan catatan pembinaan guru wali';
require_once '_header.php';
?>

<!-- ---------- Info tugas guru wali ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex items-start gap-3 border border-cyan-200/70 bg-cyan-50/60">
  <span class="w-9 h-9 rounded-xl bg-cyan-500/10 border border-cyan-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="user-round-check" class="w-4.5 h-4.5 text-cyan-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b class="text-slate-800">Peran Guru Wali Pendamping:</b> mendampingi siswa binaan dalam <b>capaian akademik dan
    pembentukan karakter</b>, memantau <b>poin kedisiplinan &amp; kehadiran</b>, mengadakan pembicaraan pembinaan
    (catat hasilnya di kolom aksi), serta <b>berkomunikasi dengan orang tua</b> melalui koordinasi Wali Kelas dan Guru BK.
    Saat siswa binaan mendapat pelanggaran/aktivitas poin, Anda otomatis menerima <b>notifikasi WhatsApp</b>
    (pembinaan awal, ambang SP1, ambang SP2) sehingga ikut terlibat dalam alur pembinaan BK.
  </div>
</div>

<?php if ($admin_role !== 'guru' && count($daftar_guru_wali) > 0): ?>
<!-- ---------- Pilih guru wali (admin/kurikulum) ---------- -->
<div class="glass rounded-2xl p-4 mb-5">
  <div class="flex flex-wrap items-center gap-3">
    <label class="text-xs font-extrabold text-slate-600 inline-flex items-center gap-2">
      <i data-lucide="filter" class="w-4 h-4 text-cyan-600"></i> Pantau Guru Wali:
    </label>
    <div class="flex flex-wrap gap-1.5">
      <?php foreach ($daftar_guru_wali as $g): ?>
      <a href="siswa_binaan.php?guru=<?php echo (int) $g['id']; ?>"
         class="h-8 px-3 rounded-lg text-[11px] font-extrabold inline-flex items-center gap-1.5 transition <?php echo ((int) $g['id'] === $guruPantau) ? 'btn-glossy text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'; ?>">
        <?php echo e($g['nama']); ?> <span class="opacity-70">(<?php echo (int) $g['jml']; ?>)</span>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (count($binaan) === 0): ?>
<!-- ---------- Belum ada siswa binaan ---------- -->
<div class="glass rounded-2xl p-8 text-center max-w-lg mx-auto mt-6">
  <i data-lucide="user-round-search" class="w-10 h-10 text-slate-300 mx-auto"></i>
  <h2 class="text-sm font-extrabold text-slate-700 mt-3">Belum ada siswa binaan pada akun Anda</h2>
  <p class="text-[11.5px] text-slate-500 font-medium mt-1.5 leading-relaxed">
    Guru wali pendamping ditetapkan oleh <b>Waka Kurikulum</b> pada menu <b>Guru Wali</b> (aplikasi SIAKAD).
    Satu guru wali membimbing beberapa siswa terpilih, berbeda dengan wali kelas yang membina satu rombel.
    Setelah ditugaskan, siswa binaan Anda tampil di halaman ini.
  </p>
  <a href="dashboard.php" class="inline-flex items-center gap-2 mt-4 h-10 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">
    <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali ke Beranda
  </a>
</div>

<?php else: ?>

<!-- ---------- Ringkasan ---------- -->
<div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mb-5">
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center"><i data-lucide="users" class="w-5 h-5 text-violet-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa Binaan</p><p class="text-xl font-extrabold text-slate-800"><?php echo count($binaan); ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center"><i data-lucide="shield-alert" class="w-5 h-5 text-rose-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Di Antrean BK</p><p class="text-xl font-extrabold text-slate-800"><?php echo $jmlBk; ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center"><i data-lucide="scale" class="w-5 h-5 text-amber-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total Poin Minus</p><p class="text-xl font-extrabold text-slate-800"><?php echo $totPoin; ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center"><i data-lucide="calendar-check" class="w-5 h-5 text-emerald-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Hadir Hari Ini</p><p class="text-xl font-extrabold text-slate-800"><?php echo $hadirHariIni; ?>/<?php echo count($binaan); ?></p></div>
  </div>
</div>

<!-- ---------- Tabel siswa binaan ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="users" class="w-5 h-5 text-cyan-600"></i>
      Daftar Siswa Binaan<?php echo ($guruPantauNama !== '' ? ' - ' . e($guruPantauNama) : ''); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($binaan); ?> siswa</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-binaan" type="text" placeholder="Cari nama siswa..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
    <div class="w-full sm:w-auto">
      <?php tombol_laporan_format('laporan.php?jenis=binaan_saya&dari=' . date('Y-m-01') . '&sampai=' . date('Y-m-t'), 'Cetak Laporan Binaan'); ?>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[980px]" id="tabel-binaan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Fokus Pendampingan</th>
          <th class="px-3 py-3 font-extrabold">Poin Pelanggaran</th>
          <th class="px-3 py-3 font-extrabold">Presensi Hari Ini</th>
          <th class="px-3 py-3 font-extrabold">Rekap Bulan Ini (H/S/I/A)</th>
          <th class="px-3 py-3 font-extrabold">Status BK</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($binaan as $b):
            $uid = (int) $b['id'];
            $statusHari = isset($presensi_hari_ini[$uid]) ? $presensi_hari_ini[$uid] : '';
            $rk = isset($rekap_bulan[$uid]) ? $rekap_bulan[$uid] : array('h' => 0, 's' => 0, 'i' => 0, 'a' => 0);
        ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-uid="<?php echo $uid; ?>"
            data-nama="<?php echo e($b['nama']); ?>"
            data-kelas="<?php echo e(($b['kelas_nama'] !== null && $b['kelas_nama'] !== '') ? $b['kelas_nama'] : '-'); ?>"
            data-poin="<?php echo (int) $b['poin_pelanggaran']; ?>"
            data-catatan='<?php echo json_encode(array_values(array_filter($catatan, function ($c) use ($uid) { return (int) $c['user_id'] === $uid; })), JSON_HEX_APOS | JSON_HEX_QUOT); ?>'
            data-poinlog='<?php echo json_encode(isset($riwayat_poin[$uid]) ? array_values($riwayat_poin[$uid]) : array(), JSON_HEX_APOS | JSON_HEX_QUOT); ?>'>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($b['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold font-mono"><?php echo e((string) $b['identitas']); ?></p>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e(($b['kelas_nama'] !== null && $b['kelas_nama'] !== '') ? $b['kelas_nama'] : '-'); ?>">
            <?php echo ($b['kelas_nama'] !== null && $b['kelas_nama'] !== '') ? badge_pill($b['kelas_nama'], 'violet') : '<span class="text-[11px] text-slate-400 font-semibold">tanpa rombel</span>'; ?>
          </td>
          <td class="px-3 py-3 text-[11.5px] text-slate-600 max-w-[180px]" data-nilai="<?php echo e((string) $b['catatan_tugas']); ?>"><?php echo ($b['catatan_tugas'] !== null && $b['catatan_tugas'] !== '') ? e($b['catatan_tugas']) : '-'; ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $b['poin_pelanggaran']; ?>">
            <span class="text-sm font-extrabold <?php echo (int) $b['poin_pelanggaran'] <= (int) get_setting('ew_wali', '-15') ? 'text-rose-600' : 'text-slate-700'; ?>"><?php echo (int) $b['poin_pelanggaran']; ?></span>
            <span class="text-[10px] font-extrabold text-emerald-600 ml-1">+<?php echo (int) $b['poin_prestasi']; ?></span>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($statusHari); ?>"><?php
            $map = array('H' => array('Hadir', 'emerald'), 'S' => array('Sakit', 'amber'), 'I' => array('Izin', 'sky'), 'A' => array('Absen', 'rose'));
            echo ($statusHari !== '' && isset($map[$statusHari])) ? badge_pill($map[$statusHari][0], $map[$statusHari][1]) : '<span class="text-[11px] text-slate-400 font-semibold">belum ada</span>';
          ?></td>
          <td class="px-3 py-3 text-[11.5px] font-bold text-slate-600 whitespace-nowrap" data-nilai="<?php echo (int) $rk['h']; ?>">
            <span class="text-emerald-600"><?php echo (int) $rk['h']; ?></span> /
            <span class="text-amber-600"><?php echo (int) $rk['s']; ?></span> /
            <span class="text-sky-600"><?php echo (int) $rk['i']; ?></span> /
            <span class="text-rose-600"><?php echo (int) $rk['a']; ?></span>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $b['counseling_flag']; ?>"><?php
            if ((int) $b['counseling_flag'] === 1) {
                echo badge_pill('Di Antrean BK', 'rose');
            } elseif (isset($keputusan_bk[$uid])) {
                echo ($keputusan_bk[$uid]['keputusan'] === 'panggil') ? badge_pill('Dipanggil ' . tgl_id($keputusan_bk[$uid]['created_at'], false), 'amber') : badge_pill('Dibina BK', 'emerald');
            } else {
                echo badge_pill('Baik', 'slate');
            }
          ?></td>
          <td class="px-3 py-3">
            <div class="flex justify-end gap-2">
              <button type="button" title="Tulis catatan pembinaan guru wali" onclick="bukaCatatan(this.closest('tr'))"
                      class="h-8 px-3 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-700 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-cyan-500/25 transition">
                <i data-lucide="notebook-sticky" class="w-3.5 h-3.5"></i> Catatan
              </button>
              <button type="button" title="Riwayat catatan &amp; poin" onclick="bukaRiwayat(this.closest('tr'))"
                      class="h-8 px-3 rounded-lg bg-slate-500/10 border border-slate-400/30 text-slate-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-slate-500/25 transition">
                <i data-lucide="history" class="w-3.5 h-3.5"></i> Riwayat
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ---------- Riwayat semua catatan binaan ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="notebook-pen" class="w-5 h-5 text-emerald-600"></i> Semua Catatan Pembinaan Siswa Binaan
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($catatan); ?> catatan</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-catatan" type="text" placeholder="Cari isi catatan..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[780px]" id="tabel-catatan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Waktu</th>
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Sumber</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Isi Catatan</th>
          <th class="px-3 py-3 font-extrabold">Tindak Lanjut</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($catatan) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada catatan. Klik <b>Catatan</b> pada tabel siswa binaan untuk mulai menulis.</td></tr>
        <?php endif; ?>
        <?php foreach ($catatan as $c): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($c['created_at']); ?>"><?php echo e(format_tanggal($c['created_at'])); ?></td>
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($c['siswa']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $c['sumber']); ?>"><?php
            echo badge_pill(($c['sumber'] === 'Guru Wali') ? 'Guru Wali' : 'Wali Kelas', ($c['sumber'] === 'Guru Wali') ? 'cyan' : 'violet');
          ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($c['jenis']); ?>"><?php
            $petaWarna = array('Bimbingan' => 'sky', 'Peringatan' => 'rose', 'Perkembangan' => 'emerald', 'Lainnya' => 'slate');
            echo badge_pill($c['jenis'], isset($petaWarna[$c['jenis']]) ? $petaWarna[$c['jenis']] : 'slate');
          ?></td>
          <td class="px-3 py-3 text-[11.5px] text-slate-600 max-w-[260px]"><?php echo nl2br(e($c['isi'])); ?></td>
          <td class="px-3 py-3 text-[11.5px] text-slate-500 max-w-[180px]"><?php echo e((string) $c['tindak_lanjut'] !== '' ? $c['tindak_lanjut'] : '-'); ?></td>
          <td class="px-3 py-3">
            <?php if ($c['sumber'] === 'Guru Wali' && ($admin_role !== 'guru' || (int) $c['wali_id'] === $admin_id)): ?>
            <form method="POST" action="siswa_binaan.php<?php echo ($admin_role !== 'guru' && $guruPantau > 0 ? '?guru=' . $guruPantau : ''); ?>" onsubmit="return confirm('Yakin hapus catatan ini?');">
              <input type="hidden" name="aksi" value="hapus_catatan">
              <input type="hidden" name="guru_filter" value="<?php echo $guruPantau; ?>">
              <input type="hidden" name="catatan_id" value="<?php echo (int) $c['id']; ?>">
              <button type="submit" title="Hapus catatan" class="h-8 w-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 inline-flex items-center justify-center hover:bg-rose-500/25 transition">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
              </button>
            </form>
            <?php else: ?>
            <span class="text-[10px] text-slate-400 font-semibold">terkunci</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL TULIS CATATAN GURU WALI ================= -->
<div id="modal-catatan" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-catatan')">
  <div class="modal-kartu" style="max-width:540px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="notebook-sticky" class="w-4 h-4 text-cyan-600"></i> Catatan Pembinaan Guru Wali
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-catatan')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="siswa_binaan.php<?php echo ($admin_role !== 'guru' && $guruPantau > 0 ? '?guru=' . $guruPantau : ''); ?>">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_catatan">
        <input type="hidden" name="guru_filter" value="<?php echo $guruPantau; ?>">
        <input type="hidden" name="user_id" id="ct-user-id">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-cyan-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="ct-siswa-nama">-</p>
        </div>

        <div>
          <label class="lbl">Jenis Catatan *</label>
          <select name="jenis" class="inp" id="ct-jenis">
            <option value="Bimbingan">Bimbingan</option>
            <option value="Peringatan">Peringatan</option>
            <option value="Perkembangan">Perkembangan (positif)</option>
            <option value="Lainnya">Lainnya</option>
          </select>
        </div>
        <div>
          <label class="lbl">Isi Catatan *</label>
          <textarea name="isi" id="ct-isi" rows="4" required class="inp resize-y" placeholder="Hasil pendampingan, komitmen siswa, kondisi terkini..."></textarea>
        </div>
        <div>
          <label class="lbl">Tindak Lanjut</label>
          <input type="text" name="tindak_lanjut" id="ct-tindak" maxlength="255" class="inp" placeholder="mis. dipantau 2 minggu, koordinasi dengan wali kelas...">
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-catatan')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Catatan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL RIWAYAT SISWA BINAAN ================= -->
<div id="modal-riwayat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-riwayat')">
  <div class="modal-kartu" style="max-width:600px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="history" class="w-4 h-4 text-slate-600"></i> Riwayat: <span id="rw-siswa-nama">-</span>
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-riwayat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-4 max-h-[420px] overflow-y-auto">
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">Riwayat Poin Terakhir</p>
        <div id="rw-poin" class="space-y-2"></div>
      </div>
      <div>
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">Catatan Pembinaan (Wali Kelas &amp; Guru Wali)</p>
        <div id="rw-isi" class="space-y-2"></div>
      </div>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-binaan',
  cari: '#cari-binaan',
  kolomNoSort: [7],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});
initTabel({
  tabel: '#tabel-catatan',
  cari: '#cari-catatan',
  kolomNoSort: [6],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});

function bukaCatatan(tr) {
  if (!tr) { return; }
  document.getElementById('ct-user-id').value     = tr.dataset.uid;
  document.getElementById('ct-siswa-nama').textContent = tr.dataset.nama + (tr.dataset.kelas && tr.dataset.kelas !== '-' ? ' - ' + tr.dataset.kelas : '') + ' (poin ' + tr.dataset.poin + ')';
  document.getElementById('ct-isi').value         = '';
  document.getElementById('ct-tindak').value      = '';
  document.getElementById('ct-jenis').value       = 'Bimbingan';
  bukaModal('modal-catatan');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaRiwayat(tr) {
  if (!tr) { return; }
  document.getElementById('rw-siswa-nama').textContent = tr.dataset.nama;

  /* Riwayat poin */
  var poin = [];
  try { poin = JSON.parse(tr.dataset.poinlog || '[]'); } catch (e) { poin = []; }
  var kotakPoin = document.getElementById('rw-poin');
  kotakPoin.innerHTML = '';
  if (poin.length === 0) {
    kotakPoin.innerHTML = '<p class="text-[11px] text-slate-400 font-semibold">Belum ada riwayat poin.</p>';
  } else {
    poin.forEach(function (p) {
      var negatif = parseInt(p.poin, 10) < 0;
      var el = document.createElement('div');
      el.className = 'rounded-xl border border-slate-200 bg-white px-3 py-2 flex items-center justify-between gap-2';
      el.innerHTML = '<div><p class="text-[11px] font-extrabold text-slate-700">' + p.aturan_nama + '</p>' +
                     '<p class="text-[10px] text-slate-400 font-semibold">' + p.jenis + ' &bull; ' + p.tanggal + '</p></div>' +
                     '<span class="text-xs font-extrabold ' + (negatif ? 'text-rose-600' : 'text-emerald-600') + '">' + p.poin + '</span>';
      kotakPoin.appendChild(el);
    });
  }

  /* Catatan pembinaan */
  var catatan = [];
  try { catatan = JSON.parse(tr.dataset.catatan || '[]'); } catch (e) { catatan = []; }
  var kotak = document.getElementById('rw-isi');
  kotak.innerHTML = '';
  if (catatan.length === 0) {
    kotak.innerHTML = '<p class="text-[11px] text-slate-400 font-semibold">Belum ada catatan pembinaan.</p>';
  } else {
    catatan.forEach(function (c) {
      var el = document.createElement('div');
      el.className = 'rounded-xl border border-slate-200 bg-white px-3 py-2.5';
      el.innerHTML = '<div class="flex items-center justify-between gap-2 mb-1">' +
                     '<span class="text-[10px] font-extrabold text-slate-500">' + (c.sumber || 'Wali Kelas') + ' &bull; ' + c.jenis + '</span>' +
                     '<span class="text-[10px] text-slate-400 font-semibold">' + (c.created_at || '') + '</span></div>' +
                     '<p class="text-[11px] text-slate-600 whitespace-pre-line">' + c.isi + '</p>' +
                     ((c.tindak_lanjut && c.tindak_lanjut !== '') ? '<p class="text-[10px] text-cyan-700 font-bold mt-1">Tindak lanjut: ' + c.tindak_lanjut + '</p>' : '');
      kotak.appendChild(el);
    });
  }
  bukaModal('modal-riwayat');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php endif; ?>

<?php require_once '_footer.php'; ?>
