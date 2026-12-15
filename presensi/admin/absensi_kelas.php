<?php
/* ============================================================
 * E-PRESENSI - admin/absensi_kelas.php
 * INPUT ABSENSI MANUAL S/I/A (wali kelas / kesiswaan):
 *   - Filter kelas + tanggal (GET, default hari ini)
 *   - Peran 'guru' hanya melihat kelas yang diampu
 *     (kelas.wali_id = akun yang login), lainnya semua kelas
 *   - Tabel siswa kelas_anggota is_current + status hari ini
 *     dari presensi_log (chip H/S/I/A atau "Belum ada data")
 *   - Tombol [S][I][A] -> modal (jenis, keterangan, foto surat
 *     dikompresi browser): INSERT presensi_izin (sumber "Wali
 *     Kelas", status "Ditambahkan") + upsert presensi_log
 *     (status_harian jenis, sumber "Manual"; bila log scan
 *     sudah ada hanya status_harian diperbarui)
 *   - "Set Semua Hadir" -> seluruh log kelas pada tanggal itu
 *     di-reset menjadi H
 * ============================================================ */
require_once '_init.php';

/* ---------- Simpan foto surat izin (dataURL base64) ---------- */
function simpan_foto_izin($b64) {
    if ($b64 === null || $b64 === '') { return null; }
    $bagian = explode(',', $b64, 2);
    if (count($bagian) < 2) { return null; }
    $bin = base64_decode($bagian[1]);
    if ($bin === false || strlen($bin) <= 0 || strlen($bin) > 300 * 1024) { return null; }
    $info = @getimagesizefromstring($bin);
    if ($info === false) { return null; }
    $dir = dirname(__DIR__) . '/uploads/izin';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
    if (file_put_contents($dir . '/' . $nama, $bin) === false) { return null; }
    return 'uploads/izin/' . $nama;
}

/* ---------- Kelas yang boleh diakses sesuai peran ---------- */
$semua_kelas = array();
if ($admin_role === 'guru') {
    $stmt = mysqli_prepare($koneksi,
        "SELECT k.id, k.nama, k.tingkat, t.nama AS ta_nama
         FROM kelas k
         JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
         WHERE k.wali_id = ?
         ORDER BY t.aktif DESC, k.nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
} else {
    $res = mysqli_query($koneksi,
        "SELECT k.id, k.nama, k.tingkat, t.nama AS ta_nama
         FROM kelas k
         JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
         ORDER BY t.aktif DESC, k.nama ASC");
}
while ($r = mysqli_fetch_assoc($res)) { $semua_kelas[] = $r; }

/* ---------- Validasi filter GET ---------- */
$kelas_id = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$kelas_ok = false;
foreach ($semua_kelas as $k) {
    if ((int) $k['id'] === $kelas_id) { $kelas_ok = true; break; }
}
if (!$kelas_ok) {
    $kelas_id = (count($semua_kelas) > 0) ? (int) $semua_kelas[0]['id'] : 0;
}

$tanggal = isset($_GET['tanggal']) ? trim($_GET['tanggal']) : date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) { $tanggal = date('Y-m-d'); }

$tautan_balik = 'absensi_kelas.php?kelas=' . $kelas_id . '&tanggal=' . urlencode($tanggal);

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi     = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
    $tanggal  = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) { $tanggal = date('Y-m-d'); }
    $tautan = 'absensi_kelas.php?kelas=' . $kelas_id . '&tanggal=' . urlencode($tanggal);

    /* Pastikan kelas boleh diakses peran ini */
    $boleh_kelas = false;
    foreach ($semua_kelas as $k) {
        if ((int) $k['id'] === $kelas_id) { $boleh_kelas = true; break; }
    }
    if (!$boleh_kelas) {
        flash_err('Kelas tidak ditemukan / bukan kelas yang Anda ampu.');
        header('Location: absensi_kelas.php'); exit;
    }

    /* ---------- 1. Catat S/I/A satu siswa ---------- */
    if ($aksi === 'catat') {
        $user_id    = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $jenis      = isset($_POST['jenis']) ? trim($_POST['jenis']) : 'S';
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';
        if (!in_array($jenis, array('S', 'I', 'A'), true)) { $jenis = 'S'; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT u.nama, ka.id AS ka_id
             FROM kelas_anggota ka
             JOIN users u ON u.id = ka.user_id
             WHERE ka.kelas_id = ? AND ka.user_id = ? AND ka.is_current = 1
             LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $kelas_id, $user_id);
        mysqli_stmt_execute($stmt);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($user_id <= 0 || !$siswa) {
            flash_err('Siswa tidak ditemukan pada kelas ini.');
            header('Location: ' . $tautan); exit;
        }

        /* Foto surat (opsional) */
        $foto = simpan_foto_izin(isset($_POST['foto_base64']) ? $_POST['foto_base64'] : '');

        /* 1a. Catatan izin masuk tabel presensi_izin */
        $labelJenis = ($jenis === 'S') ? 'Sakit' : (($jenis === 'I') ? 'Izin' : 'Alpa');
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO presensi_izin (user_id, tanggal, jenis, foto, keterangan, sumber, status, admin_id)
             VALUES (?, ?, ?, ?, ?, 'Wali Kelas', 'Ditambahkan', ?)");
        $fotoNull = ($foto !== null) ? $foto : null;
        $ketNull  = ($keterangan !== '') ? $keterangan : null;
        mysqli_stmt_bind_param($ins, 'issssi', $user_id, $tanggal, $jenis, $fotoNull, $ketNull, $admin_id);
        mysqli_stmt_execute($ins);

        /* 1b. Upsert presensi_log tanggal tersebut */
        $stmt = mysqli_prepare($koneksi, "SELECT id, jam_datang FROM presensi_log WHERE user_id = ? AND tanggal = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'is', $user_id, $tanggal);
        mysqli_stmt_execute($stmt);
        $log = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($log) {
            /* Sudah ada log (mis. hasil scan): hanya status_harian yang diganti */
            $upd = mysqli_prepare($koneksi, "UPDATE presensi_log SET status_harian = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'si', $jenis, $log['id']);
            mysqli_stmt_execute($upd);
        } else {
            $insLog = mysqli_prepare($koneksi,
                "INSERT INTO presensi_log (user_id, tanggal, status_harian, sumber)
                 VALUES (?, ?, ?, 'Manual')");
            mysqli_stmt_bind_param($insLog, 'iss', $user_id, $tanggal, $jenis);
            mysqli_stmt_execute($insLog);
        }

        flash_ok('Status <b>' . $labelJenis . '</b> untuk <b>' . e($siswa['nama']) . '</b> pada ' . tgl_id($tanggal) . ' tersimpan. Catatan izin masuk daftar Izin Online.');
        header('Location: ' . $tautan); exit;
    }

    /* ---------- 2. Set semua siswa kelas jadi Hadir ---------- */
    if ($aksi === 'semua_hadir') {
        $res = mysqli_query($koneksi,
            "SELECT user_id FROM kelas_anggota WHERE kelas_id = " . $kelas_id . " AND is_current = 1");
        $diproses = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $uid = (int) $r['user_id'];
            $stmt = mysqli_prepare($koneksi, "SELECT id FROM presensi_log WHERE user_id = ? AND tanggal = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'is', $uid, $tanggal);
            mysqli_stmt_execute($stmt);
            $log = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            if ($log) {
                $upd = mysqli_prepare($koneksi, "UPDATE presensi_log SET status_harian = 'H' WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'i', $log['id']);
                mysqli_stmt_execute($upd);
            } else {
                $insLog = mysqli_prepare($koneksi,
                    "INSERT INTO presensi_log (user_id, tanggal, status_harian, sumber)
                     VALUES (?, ?, 'H', 'Manual')");
                mysqli_stmt_bind_param($insLog, 'is', $uid, $tanggal);
                mysqli_stmt_execute($insLog);
            }
            $diproses++;
        }
        flash_ok('<b>' . $diproses . '</b> siswa pada kelas ini ditandai <b>Hadir (H)</b> untuk ' . tgl_id($tanggal) . '.');
        header('Location: ' . $tautan); exit;
    }

    header('Location: ' . $tautan); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$siswa_list = array();
if ($kelas_id > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.foto,
                pl.jam_datang, pl.jam_pulang, pl.status_harian, pl.status_datang, pl.sumber
         FROM kelas_anggota ka
         JOIN users u ON u.id = ka.user_id
         LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal = ?
         WHERE ka.kelas_id = ? AND ka.is_current = 1
         ORDER BY u.nama ASC");
    mysqli_stmt_bind_param($stmt, 'si', $tanggal, $kelas_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $siswa_list[] = $r; }
}

/* ---------- Ringkasan H/S/I/A ---------- */
$ringkas = array('H' => 0, 'S' => 0, 'I' => 0, 'A' => 0, 'belum' => 0);
foreach ($siswa_list as $s) {
    $st = (string) $s['status_harian'];
    if ($st === 'H' || $st === 'S' || $st === 'I' || $st === 'A') { $ringkas[$st]++; }
    else { $ringkas['belum']++; }
}

/* ---------- Chip status harian ---------- */
function chip_absensi($st, $status_datang) {
    if ($st === 'H') {
        if ($status_datang === 'Terlambat') { return badge_pill('H - Terlambat', 'amber'); }
        return badge_pill('Hadir (H)', 'emerald');
    }
    if ($st === 'S') { return badge_pill('Sakit (S)', 'amber'); }
    if ($st === 'I') { return badge_pill('Izin (I)', 'sky'); }
    if ($st === 'A') { return badge_pill('Alpa (A)', 'rose'); }
    return badge_pill('Belum ada data', 'slate');
}

function inisial_absensi($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $a = isset($bagian[0]) ? mb_substr($bagian[0], 0, 1) : '?';
    $b = isset($bagian[1]) ? mb_substr($bagian[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
}

$nama_kelas_terpilih = '';
foreach ($semua_kelas as $k) {
    if ((int) $k['id'] === $kelas_id) { $nama_kelas_terpilih = $k['nama']; break; }
}

$aktif    = 'absensi';
$judul    = 'Absensi Kelas (S/I/A)';
$subjudul = 'Input manual kehadiran oleh wali kelas - ' . ($nama_kelas_terpilih !== '' ? $nama_kelas_terpilih . ' - ' : '') . tgl_id($tanggal);
require_once '_header.php';
?>

<!-- ---------- FILTER KELAS + TANGGAL ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5">
  <form method="GET" action="absensi_kelas.php" class="flex flex-wrap items-end gap-3">
    <div>
      <label class="lbl">Kelas</label>
      <select name="kelas" class="inp !h-10 !w-48" onchange="this.form.submit()">
        <?php if (count($semua_kelas) === 0): ?>
        <option value="0">- tidak ada kelas -</option>
        <?php endif; ?>
        <?php foreach ($semua_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>" <?php echo $kelas_id === (int) $k['id'] ? 'selected' : ''; ?>><?php echo e($k['nama']); ?> (<?php echo e($k['ta_nama']); ?>)</option>
        <?php endforeach; ?>
      </select>
      <?php if ($admin_role === 'guru'): ?>
      <p class="text-[10px] text-slate-400 mt-1 font-semibold">Sebagai Guru, Anda hanya melihat kelas yang Anda ampu.</p>
      <?php endif; ?>
    </div>
    <div>
      <label class="lbl">Tanggal</label>
      <input type="date" name="tanggal" value="<?php echo e($tanggal); ?>" class="inp !h-10 !w-44" onchange="this.form.submit()">
    </div>
    <button type="submit" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
      <i data-lucide="refresh-cw" class="w-4 h-4"></i> Tampilkan
    </button>
  </form>
</div>

<!-- ---------- RINGKASAN ---------- -->
<?php if ($kelas_id > 0): ?>
<div class="grid grid-cols-2 md:grid-cols-5 gap-4 mb-5">
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Jumlah Siswa</p>
    <p class="text-2xl font-extrabold text-slate-800 mt-1"><?php echo count($siswa_list); ?></p>
  </div>
  <div class="glass glass-hover rounded-2xl p-4">
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Hadir (H)</p>
    <p class="text-2xl font-extrabold text-emerald-600 mt-1"><?php echo $ringkas['H']; ?></p>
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

<!-- ---------- TABEL SISWA ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="clipboard-check" class="w-5 h-5 text-emerald-600"></i> Daftar Siswa
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo e($nama_kelas_terpilih); ?></span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-siswa" type="text" placeholder="Cari nama siswa..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
      </div>
      <form method="POST" action="absensi_kelas.php" onsubmit="return confirm('Tandai SEMUA siswa kelas ini Hadir (H) untuk tanggal terpilih?');">
        <input type="hidden" name="aksi" value="semua_hadir">
        <input type="hidden" name="kelas_id" value="<?php echo $kelas_id; ?>">
        <input type="hidden" name="tanggal" value="<?php echo e($tanggal); ?>">
        <button type="submit" class="h-10 px-4 rounded-xl bg-emerald-500/10 border border-emerald-400/30 text-emerald-700 text-xs font-extrabold flex items-center gap-2 hover:bg-emerald-500/25 transition">
          <i data-lucide="check-check" class="w-4 h-4"></i> Set Semua Hadir
        </button>
      </form>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[880px]" id="tabel-absensi">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Identitas (NISN)</th>
          <th class="px-3 py-3 font-extrabold">JK</th>
          <th class="px-3 py-3 font-extrabold">Status Hari Ini</th>
          <th class="px-3 py-3 font-extrabold">Datang</th>
          <th class="px-3 py-3 font-extrabold">Pulang</th>
          <th class="px-3 py-3 font-extrabold text-right">Input S / I / A</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($siswa_list) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada siswa pada kelas ini. Tempatkan siswa lewat menu Kelas &amp; Rombel.</td></tr>
        <?php endif; ?>
        <?php foreach ($siswa_list as $s): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-user="<?php echo (int) $s['id']; ?>"
            data-nama="<?php echo e($s['nama']); ?>"
            data-status="<?php echo e((string) $s['status_harian']); ?>">
          <td class="px-3 py-3">
            <div class="flex items-center gap-3">
              <?php if ($s['foto']): ?>
              <img src="../<?php echo e($s['foto']); ?>" alt="foto" class="w-9 h-9 rounded-full object-cover ring-2 ring-white shadow">
              <?php else: ?>
              <span class="w-9 h-9 rounded-full flex items-center justify-center text-[11px] font-extrabold text-white shadow" style="background: linear-gradient(180deg, #34d399, #059669);"><?php echo e(inisial_absensi($s['nama'])); ?></span>
              <?php endif; ?>
              <span class="font-bold text-slate-800"><?php echo e($s['nama']); ?></span>
            </div>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e((string) $s['identitas'] !== '' ? $s['identitas'] : '-'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $s['jenis_kelamin']); ?>"><?php
            if ($s['jenis_kelamin'] === 'L') { echo badge_pill('L', 'sky'); }
            elseif ($s['jenis_kelamin'] === 'P') { echo badge_pill('P', 'fuchsia'); }
            else { echo badge_pill('-', 'slate'); }
          ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $s['status_harian']); ?>"><?php echo chip_absensi((string) $s['status_harian'], (string) $s['status_datang']); ?></td>
          <td class="px-3 py-3 font-bold text-slate-700" data-nilai="<?php echo e($s['jam_datang'] ? date('H:i', strtotime($s['jam_datang'])) : ''); ?>"><?php echo $s['jam_datang'] ? date('H:i', strtotime($s['jam_datang'])) : '-'; ?></td>
          <td class="px-3 py-3 text-slate-600" data-nilai="<?php echo e($s['jam_pulang'] ? date('H:i', strtotime($s['jam_pulang'])) : ''); ?>"><?php echo $s['jam_pulang'] ? date('H:i', strtotime($s['jam_pulang'])) : '-'; ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-1.5">
              <button type="button" title="Tandai Sakit" onclick="bukaCatat(this.closest('tr'), 'S')"
                      class="w-9 h-9 rounded-lg bg-amber-500/10 border border-amber-400/30 text-amber-700 text-xs font-extrabold flex items-center justify-center hover:bg-amber-500/25 transition">S</button>
              <button type="button" title="Tandai Izin" onclick="bukaCatat(this.closest('tr'), 'I')"
                      class="w-9 h-9 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-700 text-xs font-extrabold flex items-center justify-center hover:bg-sky-500/25 transition">I</button>
              <button type="button" title="Tandai Alpa" onclick="bukaCatat(this.closest('tr'), 'A')"
                      class="w-9 h-9 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-700 text-xs font-extrabold flex items-center justify-center hover:bg-rose-500/25 transition">A</button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="text-[10px] text-slate-400 mt-3">
    <?php echo $ringkas['belum'] > 0
      ? 'Terdapat <b>' . $ringkas['belum'] . '</b> siswa yang belum memiliki data presensi pada tanggal ini.'
      : 'Seluruh siswa sudah memiliki status presensi pada tanggal ini.'; ?>
    Scan kiosk / mobile tetap dihitung: input manual hanya mengganti status harian (S/I/A).
  </p>
</div>

<?php else: ?>

<div class="glass rounded-2xl p-10 text-center">
  <i data-lucide="school" class="w-10 h-10 text-slate-300 mx-auto"></i>
  <p class="text-sm font-bold text-slate-500 mt-3">
    <?php echo $admin_role === 'guru'
      ? 'Belum ada kelas yang Anda ampu. Minta administrator menetapkan Anda sebagai wali kelas pada menu Kelas &amp; Rombel.'
      : 'Belum ada kelas. Tambahkan kelas terlebih dahulu pada menu Kelas &amp; Rombel.'; ?>
  </p>
  <a href="kelas.php" class="inline-flex items-center gap-2 mt-4 h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold">
    <i data-lucide="school" class="w-4 h-4"></i> Buka Kelas &amp; Rombel
  </a>
</div>
<?php endif; ?>

<!-- ================= MODAL CATAT S/I/A ================= -->
<div id="modal-catat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-catat')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="modal-catat-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="clipboard-check" class="w-4 h-4 text-emerald-600"></i> Input Status Siswa
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-catat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="absensi_kelas.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="catat">
        <input type="hidden" name="kelas_id" id="catat-kelas" value="<?php echo $kelas_id; ?>">
        <input type="hidden" name="tanggal" id="catat-tanggal" value="<?php echo e($tanggal); ?>">
        <input type="hidden" name="user_id" id="catat-user" value="0">
        <input type="hidden" name="foto_base64" id="catat-foto-b64" value="">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa</p>
          <p id="catat-nama" class="text-sm font-extrabold text-slate-800">-</p>
          <p class="text-[10px] text-slate-400 font-semibold mt-0.5"><?php echo tgl_id($tanggal); ?></p>
        </div>

        <div>
          <label class="lbl">Jenis Status *</label>
          <select name="jenis" id="catat-jenis" class="inp">
            <option value="S">S - Sakit</option>
            <option value="I">I - Izin</option>
            <option value="A">A - Alpa (tanpa keterangan)</option>
          </select>
        </div>
        <div>
          <label class="lbl">Keterangan / Alasan</label>
          <textarea name="keterangan" id="catat-keterangan" rows="2" class="inp" placeholder="mis. demam, surat dokter, acara keluarga"></textarea>
        </div>
        <div>
          <label class="lbl">Foto Surat Keterangan (opsional)</label>
          <div class="flex items-center gap-3">
            <input type="file" id="catat-foto" accept="image/*"
                   class="flex-1 text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-emerald-500/15 file:border file:border-emerald-400/40 file:text-emerald-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
            <img id="catat-foto-preview" alt="pratinjau foto" class="hidden w-14 h-14 rounded-xl object-cover ring-2 ring-white shadow">
            <button type="button" id="catat-foto-hapus" onclick="hapusFotoCatat()" class="hidden w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center" title="Buang foto terpilih">
              <i data-lucide="x" class="w-4 h-4"></i>
            </button>
          </div>
          <p class="text-[10px] text-slate-400 mt-1">Foto otomatis dikompresi di browser (maks 250 KB) sebelum dikirim.</p>
        </div>

        <p class="text-[11px] text-slate-500 font-semibold leading-relaxed bg-sky-50 border border-sky-200 rounded-xl px-3.5 py-2.5">
          Status akan dicatat sebagai catatan izin (sumber <b>Wali Kelas</b>) dan langsung mengubah status harian siswa pada tanggal terpilih.
        </p>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-catat')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Status
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-absensi',
  cari: '#cari-siswa',
  kolomNoSort: [6],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Modal catat S/I/A ---------- */
function bukaCatat(tr, jenis) {
  if (!tr) { return; }
  document.getElementById('catat-user').value = tr.dataset.user;
  document.getElementById('catat-nama').textContent = tr.dataset.nama;
  document.getElementById('catat-jenis').value = jenis;
  document.getElementById('catat-keterangan').value = '';
  document.getElementById('catat-foto-b64').value = '';
  document.getElementById('catat-foto').value = '';
  document.getElementById('catat-foto-preview').classList.add('hidden');
  document.getElementById('catat-foto-hapus').classList.add('hidden');
  bukaModal('modal-catat');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Foto surat: kompresi di browser ---------- */
document.getElementById('catat-foto').addEventListener('change', function () {
  var file = this.files && this.files[0] ? this.files[0] : null;
  if (!file) { return; }
  kompresFoto(file, function (dataURL) {
    if (!dataURL) { pesanToast('Foto tidak dapat diproses.', 'salah'); return; }
    document.getElementById('catat-foto-b64').value = dataURL;
    var p = document.getElementById('catat-foto-preview');
    p.src = dataURL;
    p.classList.remove('hidden');
    document.getElementById('catat-foto-hapus').classList.remove('hidden');
  });
});
function hapusFotoCatat() {
  document.getElementById('catat-foto-b64').value = '';
  document.getElementById('catat-foto-preview').classList.add('hidden');
  document.getElementById('catat-foto-hapus').classList.add('hidden');
  document.getElementById('catat-foto').value = '';
}
</script>

<?php require_once '_footer.php'; ?>
