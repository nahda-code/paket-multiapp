<?php
/* ============================================================
 * SIAKAD - admin/guru_wali.php
 * DASBOR WALI KELAS: ANAK DIDIK & CATATAN PEMBINAAN
 * ------------------------------------------------------------
 * Untuk peran guru (wali kelas) + admin/kurikulum (pantau).
 *   - Kelas yang diampu = kelas.wali_id (TA aktif dulu, lalu
 *     semua kelas diampu)
 *   - Tabel anak didik: poin pelanggaran & prestasi (baca
 *     langsung dari tabel presensi di database bersama),
 *     presensi hari ini, rekap H/S/I/A bulan berjalan,
 *     status antrean BK (counseling_flag) & keputusan BK
 *   - CATATAN WALI (siakad_catatan_wali): tulis/hapus catatan
 *     bimbingan per siswa (jenis, isi, tindak lanjut)
 *   - Info alur: ketika poin anak didik mendekati ambang BK,
 *     WA pembinaan awal otomatis dikirim ke wali kelas
 *     (diproses aplikasi Presensi, sekali per tahap)
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('guru', 'admin', 'kurikulum'))) {
    flash_err('Menu wali kelas khusus akun <b>Guru</b>.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
/* ============================================================
 * ID AKUN MILIK WALI: akun sendiri + akun lain BERNAMA SAMA
 * (adopsi akun ganda) agar guru tetap dapat menulis catatan
 * meski penugasan wali tersimpan pada akun duplikatnya.
 * ============================================================ */
$idsWaliKu = array($admin_id);
$stmt = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE nama = ? AND id <> ?");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'si', $admin_nama, $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $idsWaliKu[] = (int) $r['id']; }
    mysqli_stmt_close($stmt);
}
$inWaliKu = implode(',', $idsWaliKu);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);

    /* Pastikan kelas benar milik wali (guru) atau admin/kurikulum */
    $kelola = false;
    if ($admin_role === 'guru') {
        $stmt = mysqli_prepare($koneksi, "SELECT 1 FROM kelas WHERE id = ? AND wali_id IN ($inWaliKu) LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $kelas_id);
        mysqli_stmt_execute($stmt);
        $kelola = mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
        mysqli_stmt_close($stmt);
    } else {
        $kelola = ($kelas_id > 0);
    }

    if ($aksi === 'tambah_catatan') {
        $user_id = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $jenis   = isset($_POST['jenis']) ? trim($_POST['jenis']) : 'Bimbingan';
        $isi     = isset($_POST['isi']) ? trim($_POST['isi']) : '';
        $tindak  = isset($_POST['tindak_lanjut']) ? trim($_POST['tindak_lanjut']) : '';

        if (!in_array($jenis, array('Bimbingan', 'Peringatan', 'Perkembangan', 'Lainnya'), true)) { $jenis = 'Bimbingan'; }

        /* Siswa harus anggota kelas yang dikelola */
        $anggota = false;
        if ($kelola && $user_id > 0) {
            $stmt = mysqli_prepare($koneksi,
                "SELECT 1 FROM kelas_anggota ka
                 JOIN kelas k ON k.id = ka.kelas_id
                 WHERE ka.user_id = ? AND ka.kelas_id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'ii', $user_id, $kelas_id);
            mysqli_stmt_execute($stmt);
            $anggota = mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
            mysqli_stmt_close($stmt);
        }

        if (!$kelola) {
            flash_err('Anda hanya dapat menulis catatan pada kelas yang diampu.');
        } elseif (!$anggota) {
            flash_err('Siswa tidak terdapat di kelas yang diampu.');
        } elseif ($isi === '') {
            flash_err('Isi catatan wajib diisi.');
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_catatan_wali (kelas_id, user_id, jenis, isi, tindak_lanjut, wali_id)
                 VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'iisssi', $kelas_id, $user_id, $jenis, $isi, $tindak, $admin_id);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Catatan wali kelas tersimpan.');
            } else {
                flash_err('Gagal menyimpan catatan: ' . e(mysqli_stmt_error($ins)));
            }
        }
        header('Location: guru_wali.php?kelas=' . $kelas_id);
        exit;
    }

    if ($aksi === 'hapus_catatan') {
        $catatan_id = (int) (isset($_POST['catatan_id']) ? $_POST['catatan_id'] : 0);

        /* Hanya penulis catatan (atau admin) yang boleh menghapus */
        $stmt = mysqli_prepare($koneksi, "SELECT kelas_id, user_id FROM siakad_catatan_wali WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $catatan_id);
        mysqli_stmt_execute($stmt);
        $c = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        $bolehHapus = false;
        if ($c) {
            if ($admin_role === 'guru') {
                $stmt = mysqli_prepare($koneksi,
                    "SELECT 1 FROM kelas WHERE id = ? AND wali_id IN ($inWaliKu) LIMIT 1");
                mysqli_stmt_bind_param($stmt, 'i', $c['kelas_id']);
                mysqli_stmt_execute($stmt);
                $bolehHapus = mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
                mysqli_stmt_close($stmt);
            } else {
                $bolehHapus = ((int) $c['kelas_id'] > 0);
            }
        }

        if ($catatan_id <= 0 || !$c) {
            flash_err('Catatan tidak ditemukan.');
        } elseif (!$bolehHapus) {
            flash_err('Anda tidak berhak menghapus catatan ini.');
        } else {
            mysqli_query($koneksi, "DELETE FROM siakad_catatan_wali WHERE id = " . $catatan_id);
            flash_ok('Catatan dihapus.');
        }
        header('Location: guru_wali.php?kelas=' . (int) $c['kelas_id']);
        exit;
    }

    header('Location: guru_wali.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* Tahun ajaran aktif */
$taAktif = 0;
$rTA = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = (int) $rowTA['id']; }

/* Kelas yang diampu (wali).
 * Dibuat tangguh agar tidak lagi muncul "belum ditugaskan"
 * padahal wali sudah ditetapkan Waka Kurikulum:
 *   1) SEMUA kelas dengan wali = akun saya / akun lain bernama
 *      sama (kasus akun ganda), tanpa saring tahun ajaran;
 *      kelas TA aktif ditampilkan duluan;
 *   2) bila seluruh kelas ternyata milik akun lain (nama sama),
 *      halaman tetap menampilkan data dengan pemberitahuan
 *      "akun ganda" agar admin merapikan akunnya. */
$kelas_ku    = array();
$adopsi_nama = false;
if ($admin_role === 'guru') {
    $sqlK = "SELECT id, nama, tingkat, tahun_ajaran_id, wali_id FROM kelas WHERE wali_id IN ($inWaliKu)";
    if ($taAktif > 0) { $sqlK .= " ORDER BY (tahun_ajaran_id = " . $taAktif . ") DESC, nama ASC"; }
    else { $sqlK .= " ORDER BY nama ASC"; }
    $rK = mysqli_query($koneksi, $sqlK);
    while ($r = mysqli_fetch_assoc($rK)) { $kelas_ku[] = $r; }

    if (count($kelas_ku) > 0) {
        $adaMilikSendiri = false;
        foreach ($kelas_ku as $k) { if ((int) $k['wali_id'] === $admin_id) { $adaMilikSendiri = true; break; } }
        $adopsi_nama = !$adaMilikSendiri;
    }
} else {
    $rK = mysqli_query($koneksi, "SELECT id, nama, tingkat, tahun_ajaran_id FROM kelas ORDER BY nama ASC");
    while ($r = mysqli_fetch_assoc($rK)) { $kelas_ku[] = $r; }
}

/* Kelas terpilih */
$kelasGet = isset($_GET['kelas']) ? (int) $_GET['kelas'] : 0;
$kelasAktif = null;
foreach ($kelas_ku as $k) {
    if ((int) $k['id'] === $kelasGet) { $kelasAktif = $k; break; }
}
if ($kelasAktif === null && count($kelas_ku) > 0) {
    $kelasAktif = $kelas_ku[0];
    $kelasGet   = (int) $kelasAktif['id'];
}

$adalahWali = ($kelasAktif !== null && $admin_role === 'guru' && (int) $kelasAktif['id'] === $kelasGet);

/* Anak didik kelas terpilih */
$anak = array();
if ($kelasAktif !== null) {
    $res = mysqli_query($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.no_wa,
                u.poin_pelanggaran, u.poin_prestasi, u.counseling_flag
         FROM kelas_anggota ka
         JOIN users u ON u.id = ka.user_id
         WHERE ka.kelas_id = " . $kelasGet . " AND ka.is_current = 1 AND u.jenis = 'Siswa'
         ORDER BY u.nama ASC");
    while ($r = mysqli_fetch_assoc($res)) { $anak[] = $r; }
}

/* Presensi hari ini (status harian) untuk siswa kelas ini */
$presensi_hari_ini = array();
if ($kelasAktif !== null && count($anak) > 0) {
    $ids = '';
    foreach ($anak as $a) { $ids .= ($ids === '' ? '' : ',') . (int) $a['id']; }
    $res = mysqli_query($koneksi,
        "SELECT user_id, status_harian FROM presensi_log WHERE tanggal = CURDATE() AND user_id IN (" . $ids . ")");
    while ($r = mysqli_fetch_assoc($res)) { $presensi_hari_ini[(int) $r['user_id']] = $r['status_harian']; }
}

/* Rekap H/S/I/A bulan berjalan per siswa */
$rekap_bulan = array();
if ($kelasAktif !== null && count($anak) > 0) {
    $res = mysqli_query($koneksi,
        "SELECT user_id,
                SUM(status_harian = 'H') AS h, SUM(status_harian = 'S') AS s,
                SUM(status_harian = 'I') AS i, SUM(status_harian = 'A') AS a
         FROM presensi_log
         WHERE user_id IN (" . $ids . ") AND tanggal >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
         GROUP BY user_id");
    while ($r = mysqli_fetch_assoc($res)) { $rekap_bulan[(int) $r['user_id']] = $r; }
}

/* Keputusan BK terakhir per siswa (status pembinaan/panggilan) */
$keputusan_bk = array();
if (count($anak) > 0) {
    $res = mysqli_query($koneksi,
        "SELECT bk.user_id, bk.keputusan, bk.created_at
         FROM bkuks_keputusan bk
         JOIN (SELECT user_id, MAX(id) AS mid FROM bkuks_keputusan GROUP BY user_id) last
           ON last.mid = bk.id
         WHERE bk.user_id IN (" . $ids . ")");
    while ($r = mysqli_fetch_assoc($res)) { $keputusan_bk[(int) $r['user_id']] = $r; }
}

/* Catatan wali kelas untuk kelas ini */
$catatan = array();
if ($kelasAktif !== null) {
    $res = mysqli_query($koneksi,
        "SELECT cw.*, u.nama AS siswa, a.nama AS penulis
         FROM siakad_catatan_wali cw
         JOIN users u ON u.id = cw.user_id
         LEFT JOIN admins a ON a.id = cw.wali_id
         WHERE cw.kelas_id = " . $kelasGet . "
         ORDER BY cw.id DESC");
    while ($r = mysqli_fetch_assoc($res)) { $catatan[] = $r; }
}

/* Guru Wali pendamping per siswa kelas ini (info tambahan) */
$guru_wali_map = array();
if (count($anak) > 0) {
    $qT = mysqli_query($koneksi, "SHOW TABLES LIKE 'guru_wali_siswa'");
    if ($qT && mysqli_num_rows($qT) > 0) {
        $res = mysqli_query($koneksi,
            "SELECT gw.user_id, a.nama
             FROM guru_wali_siswa gw
             JOIN admins a ON a.id = gw.guru_id
             WHERE gw.user_id IN (" . $ids . ")");
        while ($r = mysqli_fetch_assoc($res)) { $guru_wali_map[(int) $r['user_id']][] = $r['nama']; }
    }
}

$aktif    = 'anakdidik';
$judul    = 'Anak Didik & Catatan Wali';
$subjudul = 'Pemantauan kedisiplinan, presensi, dan catatan pembinaan anak didik wali kelas';
require_once '_header.php';
?>

<?php if (count($kelas_ku) === 0): ?>
<!-- ---------- Belum jadi wali kelas ---------- -->
<div class="glass rounded-2xl p-8 text-center max-w-lg mx-auto mt-6">
  <i data-lucide="user-x" class="w-10 h-10 text-slate-300 mx-auto"></i>
  <h2 class="text-sm font-extrabold text-slate-700 mt-3">Anda belum ditugaskan sebagai wali kelas</h2>
  <p class="text-[11.5px] text-slate-500 font-medium mt-1.5 leading-relaxed">
    Waka Kurikulum menetapkan wali kelas pada menu <b>Wali Kelas</b> (aplikasi SIAKAD).
    Setelah ditugaskan, halaman ini menampilkan daftar siswa kelas Anda, poin kedisiplinan,
    presensi, dan tempat menulis catatan pembinaan.
  </p>
  <p class="text-[11px] text-amber-600 font-semibold mt-2 leading-relaxed">
    Sudah ditetapkan tetapi halaman ini masih kosong? Kemungkinan akun Anda ganda (nama sama,
    akun berbeda) atau penugasan tersimpan di tahun ajaran lain - hubungi Administrator
    untuk merapikan data akun, atau ditetapkan ulang pada menu Wali Kelas.
  </p>
  <a href="dashboard.php" class="inline-flex items-center gap-2 mt-4 h-10 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">
    <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali ke Beranda
  </a>
</div>

<?php else: ?>

<?php if ($adopsi_nama): ?>
<!-- ---------- Pemberitahuan adopsi akun ganda ---------- -->
<div class="glass rounded-2xl p-4 mb-5 flex items-start gap-3 border border-amber-200/70 bg-amber-50/60">
  <span class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="alert-triangle" class="w-4.5 h-4.5 text-amber-600"></i>
  </span>
  <div class="text-[12px] text-slate-700 leading-relaxed">
    <b>Perhatian akun ganda:</b> penugasan wali kelas Anda tersimpan pada akun lain dengan nama
    yang sama (bukan akun yang sedang login). Data kelas tetap ditampilkan di halaman ini, namun
    mohon hubungi Administrator agar penugasan dipindahkan ke akun ini (atau akun ganda dihapus)
    supaya notifikasi WA dan kredensial login berjalan konsisten.
  </div>
</div>
<?php endif; ?>

<!-- ---------- Pilih kelas + info alur ---------- -->
<div class="glass rounded-2xl p-5 mb-5 flex flex-wrap items-center gap-3">
  <div class="flex items-center gap-3 flex-1 min-w-[220px]">
    <span class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="heart-handshake" class="w-5 h-5 text-rose-600"></i>
    </span>
    <div>
      <label class="lbl">Kelas yang Diampu</label>
      <div class="flex flex-wrap gap-1.5 mt-1">
        <?php foreach ($kelas_ku as $k): ?>
        <a href="guru_wali.php?kelas=<?php echo (int) $k['id']; ?>"
           class="h-8 px-3 rounded-lg text-[11px] font-extrabold inline-flex items-center transition <?php echo ((int) $k['id'] === $kelasGet) ? 'btn-glossy text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'; ?>">
          <?php echo e($k['nama']); ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <div class="text-[11px] text-slate-500 font-semibold max-w-[380px] border-l-2 border-amber-300 pl-3 leading-relaxed">
    <b class="text-amber-600">WA Otomatis:</b> ketika poin anak didik mendekati ambang BK, Anda menerima
    <b>WA pembinaan awal</b> (dikirim sekali per tahap). Saat mencapai ambang BK, Guru BK &amp; orang tua
    menerima pemberitahuan - keputusan pemanggilan orang tua tetap milik Guru BK.
  </div>
</div>

<!-- ---------- Ringkasan kelas ---------- -->
<?php
$jmlBk      = 0;
$totPoin    = 0;
foreach ($anak as $a) { if ((int) $a['counseling_flag'] === 1) { $jmlBk++; } $totPoin += (int) $a['poin_pelanggaran']; }
?>
<div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mb-5">
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-indigo-500/10 border border-indigo-500/25 flex items-center justify-center"><i data-lucide="users" class="w-5 h-5 text-indigo-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Anak Didik</p><p class="text-xl font-extrabold text-slate-800"><?php echo count($anak); ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center"><i data-lucide="shield-alert" class="w-5 h-5 text-rose-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Di Antrean BK</p><p class="text-xl font-extrabold text-slate-800"><?php echo $jmlBk; ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center"><i data-lucide="scale" class="w-5 h-5 text-amber-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total Poin Kelas</p><p class="text-xl font-extrabold text-slate-800"><?php echo $totPoin; ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center"><i data-lucide="notebook-sticky" class="w-5 h-5 text-emerald-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Catatan Wali</p><p class="text-xl font-extrabold text-slate-800"><?php echo count($catatan); ?></p></div>
  </div>
</div>

<!-- ---------- Tabel anak didik ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="users" class="w-5 h-5 text-indigo-600"></i> Data Anak Didik <?php echo e($kelasAktif['nama']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($anak); ?> siswa</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-anak" type="text" placeholder="Cari nama anak didik..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-rose-400/60 transition-all" />
    </div>
    <div class="w-full sm:w-auto">
      <?php tombol_laporan_format('laporan.php?jenis=wali_saya&dari=' . date('Y-m-01') . '&sampai=' . date('Y-m-t'), 'Cetak Laporan Kelas'); ?>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[960px]" id="tabel-anak">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Poin Pelanggaran</th>
          <th class="px-3 py-3 font-extrabold">Prestasi</th>
          <th class="px-3 py-3 font-extrabold">Presensi Hari Ini</th>
          <th class="px-3 py-3 font-extrabold">Rekap Bulan Ini (H/S/I/A)</th>
          <th class="px-3 py-3 font-extrabold">Status BK</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($anak) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada siswa di kelas ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($anak as $a):
            $uid = (int) $a['id'];
            $statusHari = isset($presensi_hari_ini[$uid]) ? $presensi_hari_ini[$uid] : '';
            $rk = isset($rekap_bulan[$uid]) ? $rekap_bulan[$uid] : array('h' => 0, 's' => 0, 'i' => 0, 'a' => 0);
        ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-uid="<?php echo $uid; ?>"
            data-nama="<?php echo e($a['nama']); ?>"
            data-poin="<?php echo (int) $a['poin_pelanggaran']; ?>"
            data-catatan='<?php echo json_encode(array_values(array_filter($catatan, function ($c) use ($uid) { return (int) $c['user_id'] === $uid; })), JSON_HEX_APOS | JSON_HEX_QUOT); ?>'>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($a['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold font-mono"><?php echo e((string) $a['identitas']); ?></p>
            <?php if (isset($guru_wali_map[$uid])): ?>
            <p class="text-[10px] text-cyan-700 font-bold mt-0.5 inline-flex items-center gap-1">
              <i data-lucide="user-round-check" class="w-3 h-3"></i> Guru Wali: <?php echo e(implode(', ', $guru_wali_map[$uid])); ?>
            </p>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $a['poin_pelanggaran']; ?>">
            <span class="text-sm font-extrabold <?php echo (int) $a['poin_pelanggaran'] <= (int) get_setting('ew_wali', '-15') ? 'text-rose-600' : 'text-slate-700'; ?>"><?php echo (int) $a['poin_pelanggaran']; ?></span>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $a['poin_prestasi']; ?>">
            <span class="text-sm font-extrabold text-emerald-600">+<?php echo (int) $a['poin_prestasi']; ?></span>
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
          <td class="px-3 py-3" data-nilai="<?php echo (int) $a['counseling_flag']; ?>"><?php
            if ((int) $a['counseling_flag'] === 1) {
                echo badge_pill('Di Antrean BK', 'rose');
            } elseif (isset($keputusan_bk[$uid])) {
                echo ($keputusan_bk[$uid]['keputusan'] === 'panggil') ? badge_pill('Dipanggil ' . tgl_id($keputusan_bk[$uid]['created_at'], false), 'amber') : badge_pill('Dibina BK', 'emerald');
            } else {
                echo badge_pill('Baik', 'slate');
            }
          ?></td>
          <td class="px-3 py-3">
            <div class="flex justify-end gap-2">
              <button type="button" title="Tulis catatan pembinaan" onclick="bukaCatatan(this.closest('tr'))"
                      class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-rose-500/25 transition">
                <i data-lucide="notebook-sticky" class="w-3.5 h-3.5"></i> Catatan
              </button>
              <button type="button" title="Lihat riwayat catatan" onclick="bukaRiwayat(this.closest('tr'))"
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

<!-- ---------- Riwayat semua catatan wali ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="notebook-pen" class="w-5 h-5 text-emerald-600"></i> Semua Catatan Wali Kelas <?php echo e($kelasAktif['nama']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($catatan); ?> catatan</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-catatan" type="text" placeholder="Cari isi catatan..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-catatan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Waktu</th>
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Isi Catatan</th>
          <th class="px-3 py-3 font-extrabold">Tindak Lanjut</th>
          <?php if ($admin_role !== 'guru'): ?><th class="px-3 py-3 font-extrabold">Penulis</th><?php endif; ?>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($catatan) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="<?php echo ($admin_role !== 'guru') ? 7 : 6; ?>" class="px-3 py-8 text-center text-slate-400">Belum ada catatan. Klik <b>Catatan</b> pada tabel anak didik untuk mulai menulis.</td></tr>
        <?php endif; ?>
        <?php foreach ($catatan as $c): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($c['created_at']); ?>"><?php echo e(format_tanggal($c['created_at'])); ?></td>
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($c['siswa']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($c['jenis']); ?>"><?php
            $petaWarna = array('Bimbingan' => 'sky', 'Peringatan' => 'rose', 'Perkembangan' => 'emerald', 'Lainnya' => 'slate');
            echo badge_pill($c['jenis'], isset($petaWarna[$c['jenis']]) ? $petaWarna[$c['jenis']] : 'slate');
            echo badge_pill(isset($c['sumber']) && $c['sumber'] === 'Guru Wali' ? 'Guru Wali' : 'Wali Kelas', isset($c['sumber']) && $c['sumber'] === 'Guru Wali' ? 'cyan' : 'violet');
          ?></td>
          <td class="px-3 py-3 text-[11.5px] text-slate-600 max-w-[260px]"><?php echo nl2br(e($c['isi'])); ?></td>
          <td class="px-3 py-3 text-[11.5px] text-slate-500 max-w-[180px]"><?php echo e((string) $c['tindak_lanjut'] !== '' ? $c['tindak_lanjut'] : '-'); ?></td>
          <?php if ($admin_role !== 'guru'): ?><td class="px-3 py-3 text-xs font-semibold text-slate-500"><?php echo e(($c['penulis'] !== null && $c['penulis'] !== '') ? $c['penulis'] : '-'); ?></td><?php endif; ?>
          <td class="px-3 py-3">
            <form method="POST" action="guru_wali.php" onsubmit="return confirm('Yakin hapus catatan ini?');">
              <input type="hidden" name="aksi" value="hapus_catatan">
              <input type="hidden" name="kelas_id" value="<?php echo $kelasGet; ?>">
              <input type="hidden" name="catatan_id" value="<?php echo (int) $c['id']; ?>">
              <button type="submit" title="Hapus catatan" class="h-8 w-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 inline-flex items-center justify-center hover:bg-rose-500/25 transition">
                <i data-lucide="trash-2" class="w-4 h-4"></i>
              </button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL TULIS CATATAN ================= -->
<div id="modal-catatan" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-catatan')">
  <div class="modal-kartu" style="max-width:540px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="notebook-sticky" class="w-4 h-4 text-rose-600"></i> Catatan Pembinaan Wali Kelas
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-catatan')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="guru_wali.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_catatan">
        <input type="hidden" name="kelas_id" value="<?php echo $kelasGet; ?>">
        <input type="hidden" name="user_id" id="ct-user-id">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-rose-600 shrink-0"></i>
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
          <textarea name="isi" id="ct-isi" rows="4" required class="inp resize-y" placeholder="Hasil pembicaraan, komitmen siswa, kondisi terkini..."></textarea>
        </div>
        <div>
          <label class="lbl">Tindak Lanjut</label>
          <input type="text" name="tindak_lanjut" id="ct-tindak" maxlength="255" class="inp" placeholder="mis. dipantau 2 minggu, koordinasi dengan guru mapel...">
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

<!-- ================= MODAL RIWAYAT CATATAN SISWA ================= -->
<div id="modal-riwayat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-riwayat')">
  <div class="modal-kartu" style="max-width:560px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="history" class="w-4 h-4 text-slate-600"></i> Riwayat Catatan: <span id="rw-siswa-nama">-</span>
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-riwayat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi">
      <div id="rw-isi" class="space-y-3 max-h-[320px] overflow-y-auto"></div>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-anak',
  cari: '#cari-anak',
  kolomNoSort: [6],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});
initTabel({
  tabel: '#tabel-catatan',
  cari: '#cari-catatan',
  kolomNoSort: [<?php echo ($admin_role !== 'guru') ? '6' : '5'; ?>],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});

function bukaCatatan(tr) {
  if (!tr) { return; }
  document.getElementById('ct-user-id').value     = tr.dataset.uid;
  document.getElementById('ct-siswa-nama').textContent = tr.dataset.nama + ' (poin ' + tr.dataset.poin + ')';
  document.getElementById('ct-isi').value         = '';
  document.getElementById('ct-tindak').value      = '';
  document.getElementById('ct-jenis').value       = 'Bimbingan';
  bukaModal('modal-catatan');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaRiwayat(tr) {
  if (!tr) { return; }
  var daftar = [];
  try { daftar = JSON.parse(tr.dataset.catatan || '[]'); } catch (e) { daftar = []; }
  document.getElementById('rw-siswa-nama').textContent = tr.dataset.nama;
  var wadah = document.getElementById('rw-isi');
  if (daftar.length === 0) {
    wadah.innerHTML = '<p class="text-xs text-slate-400 text-center py-6">Belum ada catatan untuk siswa ini.</p>';
  } else {
    var html = '';
    daftar.forEach(function (c) {
      html += '<div class="rounded-xl border border-slate-200 bg-white/80 px-4 py-3">'
            + '<div class="flex items-center justify-between gap-2 mb-1">'
            + '<span class="badge !text-[9px] !px-2 !py-0.5">' + c.jenis + '</span>'
            + '<span class="text-[10px] font-bold text-slate-400">' + c.created_at + '</span>'
            + '</div>'
            + '<p class="text-[11.5px] text-slate-700 whitespace-pre-line">' + (c.isi || '') + '</p>'
            + (c.tindak_lanjut ? '<p class="text-[10.5px] text-slate-500 font-semibold mt-1.5"><b>Tindak lanjut:</b> ' + c.tindak_lanjut + '</p>' : '')
            + '</div>';
    });
    wadah.innerHTML = html;
  }
  bukaModal('modal-riwayat');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php endif; ?>

<?php require_once '_footer.php'; ?>
