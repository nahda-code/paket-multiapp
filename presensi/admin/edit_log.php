<?php
/* ============================================================
 * E-PRESENSI - admin/edit_log.php
 * EDIT DATA PRESENSI YANG SUDAH TERCATAT  (peran: admin, kesiswaan)
 * ------------------------------------------------------------
 * - Filter tanggal + kelas, daftar presensi_log (DataTable)
 * - Modal edit per baris: status harian (H/S/I/A), jam datang,
 *   jam pulang, status datang (Tepat Waktu/Terlambat), telat menit
 * - Setiap perubahan dicatat ke presensi_edit_log (jejak audit:
 *   apa yang berubah, siapa, kapan) - riwayat edit tampil di bawah
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kesiswaan'))) {
    flash_err('Menu ini hanya untuk peran <b>Administrator</b> atau <b>Kesiswaan</b>.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'edit') {
        $id      = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $back    = 'edit_log.php?tgl=' . urlencode((string) (isset($_POST['tgl']) ? $_POST['tgl'] : ''));

        if ($id <= 0) { flash_err('Data tidak ditemukan.'); header('Location: edit_log.php'); exit; }

        $stmt = mysqli_prepare($koneksi, "SELECT * FROM presensi_log WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$lama) { flash_err('Data presensi tidak ditemukan.'); header('Location: edit_log.php'); exit; }

        /* ---------- Nilai baru dari form ---------- */
        $statusHarian = isset($_POST['status_harian']) ? strtoupper(trim($_POST['status_harian'])) : 'H';
        if (!in_array($statusHarian, array('H', 'S', 'I', 'A'), true)) { $statusHarian = 'H'; }

        $jamDatang = trim((string) (isset($_POST['jam_datang']) ? $_POST['jam_datang'] : ''));
        $jamPulang = trim((string) (isset($_POST['jam_pulang']) ? $_POST['jam_pulang'] : ''));

        $statusDatang = isset($_POST['status_datang']) ? trim($_POST['status_datang']) : '';
        if (!in_array($statusDatang, array('Tepat Waktu', 'Terlambat'), true)) { $statusDatang = ''; }

        $telat = (int) (isset($_POST['telat_menit']) ? $_POST['telat_menit'] : 0);
        if ($telat < 0) { $telat = 0; }

        /* Validasi format datetime-local: 2025-01-31T06:45 */
        $patOk = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/';
        $jamD  = null;
        $jamP  = null;
        if ($jamDatang !== '') {
            if (!preg_match($patOk, $jamDatang)) {
                flash_err('Format jam datang tidak dikenali.');
                header('Location: ' . $back); exit;
            }
            $jamD = str_replace('T', ' ', strlen($jamDatang) === 16 ? $jamDatang . ':00' : $jamDatang);
            /* Pastikan tanggal jam datang = tanggal presensi */
            $jamD = $lama['tanggal'] . ' ' . substr($jamD, 11);
        }
        if ($jamPulang !== '') {
            if (!preg_match($patOk, $jamPulang)) {
                flash_err('Format jam pulang tidak dikenali.');
                header('Location: ' . $back); exit;
            }
            $jamP = $lama['tanggal'] . ' ' . substr(str_replace('T', ' ', strlen($jamPulang) === 16 ? $jamPulang . ':00' : $jamPulang), 11);
        }

        /* ---------- Susun ringkasan perubahan (jejak audit) ---------- */
        $ubah = array();

        if ($lama['status_harian'] !== $statusHarian) {
            $ubah[] = 'status ' . $lama['status_harian'] . '->' . $statusHarian;
        }
        $lamaD = ($lama['jam_datang'] !== null && $lama['jam_datang'] !== '') ? substr($lama['jam_datang'], 11, 5) : '';
        $baruD = ($jamD !== null) ? substr($jamD, 11, 5) : '';
        if ($lamaD !== $baruD) { $ubah[] = 'jam_datang ' . ($lamaD !== '' ? $lamaD : '-') . '->' . ($baruD !== '' ? $baruD : '-'); }

        $lamaP = ($lama['jam_pulang'] !== null && $lama['jam_pulang'] !== '') ? substr($lama['jam_pulang'], 11, 5) : '';
        $baruP = ($jamP !== null) ? substr($jamP, 11, 5) : '';
        if ($lamaP !== $baruP) { $ubah[] = 'jam_pulang ' . ($lamaP !== '' ? $lamaP : '-') . '->' . ($baruP !== '' ? $baruP : '-'); }

        $lamaSD = (string) $lama['status_datang'];
        if ($lamaSD !== $statusDatang) { $ubah[] = 'status_datang ' . ($lamaSD !== '' ? $lamaSD : '-') . '->' . ($statusDatang !== '' ? $statusDatang : '-'); }

        if ((int) $lama['telat_menit'] !== $telat) { $ubah[] = 'telat ' . (int) $lama['telat_menit'] . '->' . $telat . ' mnt'; }

        if (count($ubah) === 0) {
            flash_ok('Tidak ada perubahan yang dilakukan.');
            header('Location: ' . $back); exit;
        }

        /* ---------- Update ---------- */
        $upd = mysqli_prepare($koneksi,
            "UPDATE presensi_log
             SET status_harian = ?, jam_datang = ?, jam_pulang = ?, status_datang = ?, telat_menit = ?, sumber = 'Manual'
             WHERE id = ?");
        $jd = ($jamD !== null) ? $jamD : null;
        $jp = ($jamP !== null) ? $jamP : null;
        $sd = ($statusDatang !== '') ? $statusDatang : null;
        mysqli_stmt_bind_param($upd, 'ssssii', $statusHarian, $jd, $jp, $sd, $telat, $id);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        /* ---------- Jejak audit ---------- */
        $ringkasan = substr(implode('; ', $ubah), 0, 250);
        $log = mysqli_prepare($koneksi,
            "INSERT INTO presensi_edit_log (log_id, ringkasan, admin_id) VALUES (?, ?, ?)");
        if ($log) {
            mysqli_stmt_bind_param($log, 'isi', $id, $ringkasan, $admin_id);
            mysqli_stmt_execute($log);
            mysqli_stmt_close($log);
        }

        flash_ok('Data presensi berhasil diperbarui (' . e($ringkasan) . '). Perubahan tercatat di riwayat edit.');
        header('Location: ' . $back); exit;
    }

    /* ---------- HAPUS data presensi (peran: admin, kesiswaan) ----------
     * Menghapus baris presensi_log yang salah scan / tidak seharusnya
     * tercatat hadir. Jejak audit disimpan DULU (sebelum delete) supaya
     * riwayat edit tetap menampilkan siapa yang menghapus apa.       */
    if ($aksi === 'hapus') {
        $id   = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $back = trim((string) (isset($_POST['back']) ? $_POST['back'] : ''));

        /* Anti open-redirect: hanya izinkan kembali ke halaman aplikasi ini */
        if ($back !== 'dashboard.php' && strpos($back, 'edit_log.php') !== 0) {
            $back = 'edit_log.php';
        }

        if ($id <= 0) {
            flash_err('Data presensi tidak ditemukan.');
            header('Location: ' . $back);
            exit;
        }

        $stmt = mysqli_prepare($koneksi,
            "SELECT pl.*, u.nama, u.identitas, u.jenis, k.nama AS kelas_nama
             FROM presensi_log pl
             JOIN users u ON u.id = pl.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             WHERE pl.id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if (!$lama) {
            flash_err('Data presensi tidak ditemukan (kemungkinan sudah dihapus).');
            header('Location: ' . $back);
            exit;
        }

        /* ---------- Jejak audit SEBELUM baris dihapus ---------- */
        $ketKelas = ($lama['kelas_nama'] !== null && $lama['kelas_nama'] !== '') ? $lama['kelas_nama'] : (string) $lama['jenis'];
        $jamD     = ($lama['jam_datang']  !== null && $lama['jam_datang']  !== '') ? substr($lama['jam_datang'],  11, 5) : '-';
        $jamP     = ($lama['jam_pulang']  !== null && $lama['jam_pulang']  !== '') ? substr($lama['jam_pulang'],  11, 5) : '-';
        $ringkasan = 'HAPUS presensi: ' . $lama['nama'] . ' (' . $ketKelas . ') pada ' . tgl_id($lama['tanggal'], false)
                   . ' | datang ' . $jamD . ', pulang ' . $jamP . ', status ' . $lama['status_harian']
                   . ', sumber ' . (string) $lama['sumber'];
        $log = mysqli_prepare($koneksi,
            "INSERT INTO presensi_edit_log (log_id, ringkasan, admin_id) VALUES (?, ?, ?)");
        if ($log) {
            mysqli_stmt_bind_param($log, 'isi', $id, $ringkasan, $admin_id);
            mysqli_stmt_execute($log);
            mysqli_stmt_close($log);
        }

        /* ---------- Hapus baris presensi ---------- */
        $del = mysqli_prepare($koneksi, "DELETE FROM presensi_log WHERE id = ?");
        mysqli_stmt_bind_param($del, 'i', $id);
        mysqli_stmt_execute($del);
        mysqli_stmt_close($del);

        flash_ok('Presensi <b>' . e($lama['nama']) . '</b> tanggal ' . e(tgl_id($lama['tanggal'], false)) . ' berhasil dihapus. Tercatat di riwayat edit.');
        header('Location: ' . $back);
        exit;
    }

    header('Location: edit_log.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$tgl = isset($_GET['tgl']) ? trim($_GET['tgl']) : date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) { $tgl = date('Y-m-d'); }

$kelasFilter = isset($_GET['kelas']) ? (int) $_GET['kelas'] : 0;

/* Daftar kelas untuk dropdown filter */
$daftar_kelas = array();
$res = mysqli_query($koneksi, "SELECT id, nama FROM kelas ORDER BY nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }

/* Data presensi sesuai filter */
$data = array();
$sql = "SELECT pl.*, u.nama, u.identitas, u.jenis, k.nama AS kelas_nama
        FROM presensi_log pl
        JOIN users u ON u.id = pl.user_id
        LEFT JOIN kelas k ON k.id = u.kelas_id
        WHERE pl.tanggal = ?";
if ($kelasFilter > 0) { $sql .= " AND u.kelas_id = " . $kelasFilter; }
$sql .= " ORDER BY u.nama ASC";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, 's', $tgl);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
while ($r = mysqli_fetch_assoc($res)) { $data[] = $r; }
mysqli_stmt_close($stmt);

/* Riwayat edit (audit) - LEFT JOIN agar entri "HAPUS" tetap tampil
   walaupun baris presensi_log-nya sudah tidak ada */
$riwayat_edit = array();
$res = mysqli_query($koneksi,
    "SELECT el.*, u.nama AS siswa, a.nama AS petugas
     FROM presensi_edit_log el
     LEFT JOIN presensi_log pl ON pl.id = el.log_id
     LEFT JOIN users u ON u.id = pl.user_id
     LEFT JOIN admins a ON a.id = el.admin_id
     ORDER BY el.waktu DESC, el.id DESC
     LIMIT 100");
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) { $riwayat_edit[] = $r; }
}

$aktif    = 'editpresensi';
$judul    = 'Edit Data Presensi';
$subjudul = 'Perbaiki data presensi tercatat - setiap perubahan tercatat di riwayat edit';
require_once '_header.php';
?>

<main class="flex-1 px-4 sm:px-6 py-5 space-y-5">

  <!-- ---------- FILTER ---------- -->
  <form method="GET" action="edit_log.php" class="glass rounded-2xl p-5 flex flex-wrap items-end gap-4">
    <div>
      <label class="lbl" for="tgl">Tanggal</label>
      <input class="inp h-11" type="date" id="tgl" name="tgl" value="<?php echo e($tgl); ?>">
    </div>
    <div>
      <label class="lbl" for="kelas">Kelas</label>
      <select class="inp h-11 w-44" id="kelas" name="kelas">
        <option value="0">- semua kelas -</option>
        <?php foreach ($daftar_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>" <?php echo $kelasFilter === (int) $k['id'] ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="h-11 px-5 btn-glossy rounded-xl text-xs font-extrabold inline-flex items-center gap-2">
      <i data-lucide="filter" class="w-4 h-4"></i> Tampilkan
    </button>
    <p class="text-[10px] text-slate-400 w-full sm:w-auto sm:flex-1 sm:text-right">
      <i data-lucide="info" class="w-3 h-3 inline align-[-1px]"></i>
      Data diubah di sini langsung mempengaruhi rekap &amp; laporan presensi.
    </p>
  </form>

  <!-- ---------- TABEL DATA PRESENSI ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="clipboard-list" class="w-5 h-5 text-emerald-600"></i> Data Presensi <?php echo e(tgl_id($tgl)); ?>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($data); ?> baris</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-presensi" type="text" placeholder="Cari nama / kelas..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-emerald-400/60 transition-all" />
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[880px]" id="tabel-presensi">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Nama</th>
            <th class="px-3 py-3 font-extrabold">Kelas</th>
            <th class="px-3 py-3 font-extrabold">Status</th>
            <th class="px-3 py-3 font-extrabold">Datang</th>
            <th class="px-3 py-3 font-extrabold">Pulang</th>
            <th class="px-3 py-3 font-extrabold">Ketepatan</th>
            <th class="px-3 py-3 font-extrabold">Sumber</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($data) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Tidak ada data presensi pada tanggal ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($data as $d): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
              data-id="<?php echo (int) $d['id']; ?>"
              data-status-harian="<?php echo e($d['status_harian']); ?>"
              data-jam-datang="<?php echo e($d['jam_datang'] !== null ? substr($d['jam_datang'], 0, 16) : ''); ?>"
              data-jam-pulang="<?php echo e($d['jam_pulang'] !== null ? substr($d['jam_pulang'], 0, 16) : ''); ?>"
              data-status-datang="<?php echo e((string) $d['status_datang']); ?>"
              data-telat="<?php echo (int) $d['telat_menit']; ?>"
              data-nama="<?php echo e($d['nama']); ?>">
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800 leading-tight"><?php echo e($d['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e((string) $d['identitas']); ?></p>
            </td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e(($d['kelas_nama'] !== null && $d['kelas_nama'] !== '') ? $d['kelas_nama'] : ($d['jenis'] === 'Siswa' ? '-' : $d['jenis'])); ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo e($d['status_harian']); ?>"><?php
              $st = $d['status_harian'];
              $map = array('H' => array('Hadir', 'emerald'), 'S' => array('Sakit', 'amber'), 'I' => array('Izin', 'sky'), 'A' => array('Absen', 'rose'));
              if (isset($map[$st])) { echo badge_pill($map[$st][0], $map[$st][1]); } else { echo badge_pill($st, 'slate'); }
            ?></td>
            <td class="px-3 py-3 font-mono text-[11.5px] font-bold text-slate-600"><?php echo e($d['jam_datang'] !== null ? substr($d['jam_datang'], 11, 5) : '-'); ?></td>
            <td class="px-3 py-3 font-mono text-[11.5px] font-bold text-slate-600"><?php echo e($d['jam_pulang'] !== null ? substr($d['jam_pulang'], 11, 5) : '-'); ?></td>
            <td class="px-3 py-3 text-xs font-semibold" data-nilai="<?php echo (int) $d['telat_menit']; ?>"><?php
              if ($d['status_datang'] === 'Terlambat') {
                echo '<span class="text-rose-600 font-extrabold">' . (int) $d['telat_menit'] . ' mnt</span>';
              } elseif ($d['status_datang'] === 'Tepat Waktu') {
                echo '<span class="text-emerald-600">Tepat</span>';
              } else {
                echo '<span class="text-slate-400">-</span>';
              }
            ?></td>
            <td class="px-3 py-3 text-[10.5px] font-bold text-slate-400"><?php echo e($d['sumber']); ?></td>
            <td class="px-3 py-3">
              <div class="flex justify-end gap-1.5">
                <button type="button" title="Edit data presensi" onclick="bukaEdit(this.closest('tr'))"
                        class="h-8 px-3 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-indigo-500/25 transition">
                  <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit
                </button>
                <form method="POST" action="edit_log.php" onsubmit="return confirm('Yakin HAPUS data presensi ini? Data tercatat hadir akan dihilangkan dari rekap & laporan. Tindakan ini tercatat di riwayat edit.');">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                  <input type="hidden" name="back" value="edit_log.php?tgl=<?php echo urlencode($tgl); ?>&kelas=<?php echo $kelasFilter; ?>">
                  <button type="submit" title="Hapus data presensi"
                          class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-rose-500/25 transition">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus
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

  <!-- ---------- RIWAYAT EDIT (AUDIT) ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="scroll-text" class="w-5 h-5 text-slate-500"></i> Riwayat Edit Data Presensi
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat_edit); ?> terakhir</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-edit" type="text" placeholder="Cari siswa / petugas..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-slate-400/60 transition-all" />
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[700px]" id="tabel-edit">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Waktu Edit</th>
            <th class="px-3 py-3 font-extrabold">Siswa</th>
            <th class="px-3 py-3 font-extrabold">Perubahan</th>
            <th class="px-3 py-3 font-extrabold">Oleh</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($riwayat_edit) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Belum ada riwayat perubahan data presensi.</td></tr>
          <?php endif; ?>
          <?php foreach ($riwayat_edit as $re): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($re['waktu']); ?>"><?php echo e(format_tanggal($re['waktu'])); ?></td>
            <td class="px-3 py-3 font-bold text-slate-800"><?php echo e(($re['siswa'] !== null && $re['siswa'] !== '') ? $re['siswa'] : '(data dihapus)'); ?></td>
            <td class="px-3 py-3 text-[11.5px] font-semibold text-slate-600"><?php echo e($re['ringkasan']); ?></td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-500"><?php echo e(($re['petugas'] !== null && $re['petugas'] !== '') ? $re['petugas'] : '-'); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<!-- ================= MODAL EDIT PRESENSI ================= -->
<div id="modal-edit" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-edit')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil-line" class="w-4 h-4 text-indigo-600"></i> Edit Data Presensi
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-edit')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="edit_log.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="edit">
        <input type="hidden" name="id" id="edit-id" value="0">
        <input type="hidden" name="tgl" value="<?php echo e($tgl); ?>">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
          <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa</p>
          <p id="edit-nama" class="text-sm font-extrabold text-slate-800">-</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="lbl" for="edit-status-harian">Status Harian *</label>
            <select class="inp" id="edit-status-harian" name="status_harian">
              <option value="H">H - Hadir</option>
              <option value="S">S - Sakit</option>
              <option value="I">I - Izin</option>
              <option value="A">A - Absen / Tanpa Keterangan</option>
            </select>
          </div>
          <div>
            <label class="lbl" for="edit-status-datang">Ketepatan Datang</label>
            <select class="inp" id="edit-status-datang" name="status_datang">
              <option value="">- tidak diatur -</option>
              <option value="Tepat Waktu">Tepat Waktu</option>
              <option value="Terlambat">Terlambat</option>
            </select>
          </div>
          <div>
            <label class="lbl" for="edit-jam-datang">Jam Datang</label>
            <input class="inp" type="datetime-local" id="edit-jam-datang" name="jam_datang">
          </div>
          <div>
            <label class="lbl" for="edit-jam-pulang">Jam Pulang</label>
            <input class="inp" type="datetime-local" id="edit-jam-pulang" name="jam_pulang">
          </div>
          <div>
            <label class="lbl" for="edit-telat">Telat (menit)</label>
            <input class="inp" type="number" id="edit-telat" name="telat_menit" min="0" value="0">
          </div>
        </div>

        <p class="text-[10px] text-slate-400 flex items-center gap-1.5">
          <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
          Semua perubahan dicatat otomatis di <b>Riwayat Edit</b> (siswa, perubahan, petugas, waktu).
        </p>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-edit')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Perubahan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-presensi',
  cari: '#cari-presensi',
  kolomNoSort: [7],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});
initTabel({
  tabel: '#tabel-edit',
  cari: '#cari-edit',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});

function bukaEdit(tr) {
  if (!tr) { return; }
  var d = tr.dataset;
  document.getElementById('edit-id').value            = d.id;
  document.getElementById('edit-nama').textContent    = d.nama;
  document.getElementById('edit-status-harian').value = d.statusHarian;
  document.getElementById('edit-status-datang').value = d.statusDatang || '';
  document.getElementById('edit-jam-datang').value    = d.jamDatang || '';
  document.getElementById('edit-jam-pulang').value    = d.jamPulang || '';
  document.getElementById('edit-telat').value         = d.telat || '0';
  bukaModal('modal-edit');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
