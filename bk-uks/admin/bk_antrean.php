<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/bk_antrean.php
 * ANTREAN EARLY WARNING BK:
 *   - Daftar siswa dengan counseling_flag = 1 (terdeteksi
 *     melewati ambang poin kedisiplinan / perlu pendampingan)
 *   - Kartu penjelasan + ambang SP1/SP2 dari settings
 *     (ew_sp1 / ew_sp2, nilai minus)
 *   - Aksi per siswa: [Buat Sesi BK] (jadwal konseling, sumber
 *     Early Warning) dan [Tandai Didampingi] (keluar antrean)
 *   - Tombol "Tambah Manual ke Antrean": cari siswa lalu set
 *     counseling_flag = 1
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus Guru BK ---------- */
if (!boleh(array('admin', 'bk'))) {
    flash_err('Khusus Guru BK.');
    header('Location: dashboard.php');
    exit;
}

$daftar_jam = array('08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00');
$besok      = date('Y-m-d', strtotime('+1 day'));

/* ============================================================
 * PROSES POST (POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? trim((string) $_POST['aksi']) : '';

    /* ---------- Buat sesi BK dari antrean early warning ---------- */
    if ($aksi === 'buat_sesi') {
        $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id']   : 0;
        $guru_id = isset($_POST['guru_id']) ? (int) $_POST['guru_id']   : 0;
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        $jam     = isset($_POST['jam'])     ? trim((string) $_POST['jam'])     : '';
        $keluhan = isset($_POST['keluhan']) ? trim((string) $_POST['keluhan']) : '';

        $stmtU = mysqli_prepare($koneksi,
            "SELECT nama FROM users WHERE id = ? AND status_aktif = 'aktif' LIMIT 1");
        mysqli_stmt_bind_param($stmtU, 'i', $user_id);
        mysqli_stmt_execute($stmtU);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtU));

        $stmtG = mysqli_prepare($koneksi,
            "SELECT nama FROM admins WHERE id = ? AND role = 'bk' LIMIT 1");
        mysqli_stmt_bind_param($stmtG, 'i', $guru_id);
        mysqli_stmt_execute($stmtG);
        $guru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtG));

        if (!$siswa) {
            flash_err('Siswa tidak ditemukan.');
        } elseif (!$guru) {
            flash_err('Guru BK pilihan tidak ditemukan.');
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false) {
            flash_err('Tanggal sesi tidak valid.');
        } elseif ($tanggal < $besok) {
            flash_err('Tanggal sesi minimal besok.');
        } elseif (!in_array($jam, $daftar_jam, true)) {
            flash_err('Jam sesi tidak valid.');
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO bkuks_sesi (user_id, guru_id, tanggal, jam, status, sumber, keluhan, admin_id)
                 VALUES (?, ?, ?, ?, 'Menunggu', 'Early Warning', ?, ?)");
            mysqli_stmt_bind_param($ins, 'iisssi', $user_id, $guru_id, $tanggal, $jam, $keluhan, $admin_id);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Sesi BK early warning untuk <b>' . htmlspecialchars($siswa['nama']) . '</b> dijadwalkan dengan ' .
                    htmlspecialchars($guru['nama']) . ' pada ' . tgl_id($tanggal, false) . ' pukul ' . htmlspecialchars($jam) . '.');
            } else {
                flash_err('Gagal menyimpan sesi BK.');
            }
        }
        header('Location: bk_antrean.php');
        exit;
    }

    /* ---------- Tandai sudah didampingi (keluar dari antrean) ---------- */
    if ($aksi === 'tandai_didampingi') {
        $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $stmtU = mysqli_prepare($koneksi, "SELECT nama FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtU, 'i', $user_id);
        mysqli_stmt_execute($stmtU);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtU));

        if (!$siswa) {
            flash_err('Siswa tidak ditemukan.');
        } else {
            $upd = mysqli_prepare($koneksi, "UPDATE users SET counseling_flag = 0 WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'i', $user_id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('<b>' . htmlspecialchars($siswa['nama']) . '</b> ditandai sudah didampingi dan dikeluarkan dari antrean early warning.');
            } else {
                flash_err('Gagal memperbarui status siswa.');
            }
        }
        header('Location: bk_antrean.php');
        exit;
    }

    /* ---------- Tambah manual ke antrean ---------- */
    if ($aksi === 'tandai_flag') {
        $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $stmtU = mysqli_prepare($koneksi,
            "SELECT nama FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
        mysqli_stmt_bind_param($stmtU, 'i', $user_id);
        mysqli_stmt_execute($stmtU);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtU));

        if (!$siswa) {
            flash_err('Siswa tidak ditemukan.');
        } else {
            $upd = mysqli_prepare($koneksi, "UPDATE users SET counseling_flag = 1 WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'i', $user_id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('<b>' . htmlspecialchars($siswa['nama']) . '</b> ditambahkan ke antrean early warning BK.');
            } else {
                flash_err('Gagal menambahkan siswa ke antrean.');
            }
        }
        header('Location: bk_antrean.php');
        exit;
    }

    header('Location: bk_antrean.php');
    exit;
}

/* ---------- Ambang early warning dari settings ---------- */
$ew_sp1 = (int) get_setting('ew_sp1', '-25');
$ew_sp2 = (int) get_setting('ew_sp2', '-50');

/* ---------- Badge tingkat ambang ---------- */
function badge_ambang($poin, $sp1, $sp2) {
    if ($poin <= $sp2) { return badge_pill('SP2', 'rose'); }
    if ($poin <= $sp1) { return badge_pill('SP1', 'amber'); }
    return badge_pill('Perhatian', 'slate');
}

/* ---------- Daftar Guru BK (pilihan modal buat sesi) ---------- */
$daftar_guru = array();
$res = mysqli_query($koneksi, "SELECT id, nama FROM admins WHERE role = 'bk' ORDER BY nama ASC");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $daftar_guru[] = $row; } }

/* ---------- Antrean early warning (counseling_flag = 1) ---------- */
$antrean = array();
$res = mysqli_query($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.kode_kartu, u.poin_pelanggaran, u.poin_prestasi,
            kl.nama AS kelas_nama
     FROM users u
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     WHERE u.counseling_flag = 1 AND u.status_aktif = 'aktif'
     ORDER BY u.poin_pelanggaran ASC, u.nama ASC");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $antrean[] = $row; } }

/* ---------- Guru Wali pendamping siswa antrean ----------
   Guru wali ikut terlibat pembinaan (menerima WA seperti wali
   kelas); ditampilkan agar Guru BK mengetahui mitra pendamping. */
$guru_wali_map = array();
if (count($antrean) > 0) {
    $qT = mysqli_query($koneksi, "SHOW TABLES LIKE 'guru_wali_siswa'");
    if ($qT && mysqli_num_rows($qT) > 0) {
        $idsA = '';
        foreach ($antrean as $s) { $idsA .= ($idsA === '' ? '' : ',') . (int) $s['id']; }
        $resG = mysqli_query($koneksi,
            "SELECT gw.user_id, a.nama
             FROM guru_wali_siswa gw
             JOIN admins a ON a.id = gw.guru_id
             WHERE gw.user_id IN (" . $idsA . ")
             ORDER BY a.nama ASC");
        while ($rG = mysqli_fetch_assoc($resG)) { $guru_wali_map[(int) $rG['user_id']][] = $rG['nama']; }
    }
}

/* ---------- Pencarian siswa untuk tambah manual (GET cari) ---------- */
$cari = isset($_GET['cari']) ? trim((string) $_GET['cari']) : '';
$hasil_cari = array();
if ($cari !== '') {
    $like = '%' . $cari . '%';
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.counseling_flag, kl.nama AS kelas_nama
         FROM users u
         LEFT JOIN kelas kl ON kl.id = u.kelas_id
         WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
           AND (u.nama LIKE ? OR u.identitas LIKE ? OR u.kode_kartu LIKE ?)
         ORDER BY u.nama ASC
         LIMIT 20");
    mysqli_stmt_bind_param($stmt, 'sss', $like, $like, $like);
    mysqli_stmt_execute($stmt);
    $resC = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($resC)) { $hasil_cari[] = $row; }
}

$aktif    = 'bkantrean';
$judul    = 'Antrean Early Warning';
$subjudul = 'Siswa yang perlu didampingi Guru BK (deteksi otomatis poin kedisiplinan)';
require '_header.php';
?>

<!-- ================= KARTU PENJELASAN + AMBANG ================= -->
<div class="glass rounded-2xl p-5 mb-5 flex flex-wrap items-start gap-4">
  <div class="w-11 h-11 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center shrink-0">
    <i data-lucide="shield-alert" class="w-5 h-5 text-amber-600"></i>
  </div>
  <div class="flex-1 min-w-[260px]">
    <h2 class="font-extrabold text-sm">Apa itu Antrean Early Warning?</h2>
    <p class="text-xs text-slate-500 font-medium mt-1 leading-relaxed">
      Siswa masuk antrean ini ketika ditandai <b>counseling flag</b> (otomatis oleh sistem poin kedisiplinan atau manual oleh Guru BK).
      Poin pelanggaran bernilai <b>minus</b>: semakin kecil semakin serius. Tindak lanjuti dengan <b>Buat Sesi BK</b>,
      lalu tekan <b>Tandai Didampingi</b> setelah pendampingan dilakukan.
    </p>
    <div class="flex flex-wrap gap-2 mt-2.5">
      <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><i data-lucide="flag" class="w-3 h-3"></i> SP1: poin &le; <?php echo $ew_sp1; ?></span>
      <span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><i data-lucide="siren" class="w-3 h-3"></i> SP2: poin &le; <?php echo $ew_sp2; ?></span>
      <span class="badge border-slate-300 text-slate-500 bg-slate-50"><i data-lucide="settings-2" class="w-3 h-3"></i> Ambang diatur di settings (ew_sp1 / ew_sp2)</span>
    </div>
  </div>
</div>

<!-- ================= TABEL ANTREAN ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="list-filter" class="w-4 h-4 text-amber-500"></i> Siswa di Antrean
      <span class="badge border-amber-300 text-amber-600 bg-amber-50"><?php echo count($antrean); ?> siswa</span>
    </h2>
    <div class="flex items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-antrean" type="text" placeholder="Cari nama / kelas..."
               class="w-48 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-amber-400/60 transition-all">
      </div>
      <button type="button" onclick="bukaModal('modal-manual')"
              class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2 shrink-0">
        <i data-lucide="user-plus" class="w-4 h-4 text-white"></i> Tambah Manual ke Antrean
      </button>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[760px]" id="tabel-antrean">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Poin Pelanggaran</th>
          <th class="px-3 py-3 font-extrabold">Poin Prestasi</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($antrean) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Antrean kosong. Tidak ada siswa yang perlu didampingi saat ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($antrean as $s): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-800 text-xs">
            <?php echo e($s['nama']); ?>
            <span class="block text-[10px] text-slate-400 font-semibold font-mono"><?php echo e($s['identitas'] !== null && $s['identitas'] !== '' ? $s['identitas'] : $s['kode_kartu']); ?></span>
          </td>
          <td class="px-3 py-3 text-slate-600 text-xs font-semibold">
            <?php echo e($s['kelas_nama'] !== null && $s['kelas_nama'] !== '' ? $s['kelas_nama'] : '-'); ?>
            <?php if (isset($guru_wali_map[(int) $s['id']])): ?>
            <span class="block text-[10px] text-cyan-700 font-bold mt-0.5">Guru Wali: <?php echo e(implode(', ', $guru_wali_map[(int) $s['id']])); ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($s['poin_pelanggaran']); ?>">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="text-xs font-extrabold text-rose-600"><?php echo e($s['poin_pelanggaran']); ?></span>
              <?php echo badge_ambang((int) $s['poin_pelanggaran'], $ew_sp1, $ew_sp2); ?>
            </div>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($s['poin_prestasi']); ?>">
            <span class="text-xs font-extrabold text-emerald-600"><?php echo e($s['poin_prestasi']); ?></span>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Buat Sesi BK"
                      onclick='bukaSesiBK(<?php echo json_encode(array("id" => (int) $s["id"], "nama" => $s["nama"], "kelas" => ($s["kelas_nama"] !== null ? $s["kelas_nama"] : "")), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                      class="h-8 px-3 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-indigo-500/25 transition">
                <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i> Buat Sesi BK
              </button>
              <form method="POST" action="bk_antrean.php" onsubmit="return confirm('Tandai siswa ini SUDAH didampingi dan keluar dari antrean?');">
                <input type="hidden" name="aksi" value="tandai_didampingi">
                <input type="hidden" name="user_id" value="<?php echo (int) $s['id']; ?>">
                <button type="submit" title="Tandai sudah didampingi"
                        class="h-8 px-3 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-emerald-500/25 transition">
                  <i data-lucide="check" class="w-3.5 h-3.5"></i> Didampingi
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

<!-- ================= MODAL BUAT SESI BK ================= -->
<div id="modal-buat-sesi" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-buat-sesi')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="calendar-plus" class="w-4 h-4 text-indigo-600"></i> Buat Sesi BK (Early Warning)
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-buat-sesi')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="bk_antrean.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="buat_sesi">
        <input type="hidden" name="user_id" id="sesi-user-id">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-indigo-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="sesi-siswa-nama">-</p>
        </div>

        <div>
          <label class="lbl">Guru BK *</label>
          <select name="guru_id" required class="inp">
            <?php if (count($daftar_guru) === 0): ?>
            <option value="">- Belum ada Guru BK -</option>
            <?php else: ?>
            <?php foreach ($daftar_guru as $g): ?>
            <option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['nama']); ?></option>
            <?php endforeach; ?>
            <?php endif; ?>
          </select>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Tanggal Sesi *</label>
            <input type="date" name="tanggal" id="sesi-tanggal" required min="<?php echo e($besok); ?>" value="<?php echo e($besok); ?>" class="inp">
          </div>
          <div>
            <label class="lbl">Jam *</label>
            <select name="jam" class="inp">
              <?php foreach ($daftar_jam as $j): ?>
              <option value="<?php echo e($j); ?>">Pukul <?php echo e($j); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <label class="lbl">Keluhan Awal (opsional &amp; rahasia)</label>
          <textarea name="keluhan" rows="2" class="inp resize-y" placeholder="mis. Sering terlambat, nilai menurun drastis"></textarea>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-buat-sesi')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4 text-white"></i> Jadwalkan Sesi
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL TAMBAH MANUAL ================= -->
<div id="modal-manual" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-manual')">
  <div class="modal-kartu" style="max-width:600px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-plus" class="w-4 h-4 text-amber-600"></i> Tambah Manual ke Antrean
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-manual')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-3">
      <form method="GET" action="bk_antrean.php" class="flex gap-2" autocomplete="off">
        <div class="relative flex-1">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input type="text" name="cari" value="<?php echo e($cari); ?>" required placeholder="Ketik nama / NISN / kode kartu lalu Enter"
                 class="w-full h-11 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs font-semibold placeholder-slate-400 focus:border-amber-400/60 transition-all">
        </div>
        <button type="submit" class="h-11 px-4 btn-glossy rounded-xl text-xs font-extrabold shrink-0">Cari</button>
      </form>

      <?php if ($cari === ''): ?>
      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-6 text-center">
        <i data-lucide="search" class="w-6 h-6 text-slate-300 mx-auto"></i>
        <p class="text-xs text-slate-400 font-semibold mt-2">Ketik kata kunci di atas untuk mencari siswa.</p>
      </div>
      <?php elseif (count($hasil_cari) === 0): ?>
      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-6 text-center">
        <i data-lucide="user-x" class="w-6 h-6 text-slate-300 mx-auto"></i>
        <p class="text-xs text-slate-400 font-semibold mt-2">Tidak ada siswa yang cocok dengan "<?php echo e($cari); ?>".</p>
      </div>
      <?php else: ?>
      <div class="rounded-xl border border-slate-200 overflow-hidden">
        <table class="w-full text-xs">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-400 bg-slate-50">
              <th class="px-3 py-2.5 font-extrabold text-left">Siswa</th>
              <th class="px-3 py-2.5 font-extrabold text-left">Kelas</th>
              <th class="px-3 py-2.5 font-extrabold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hasil_cari as $h): ?>
            <tr class="border-t border-slate-100">
              <td class="px-3 py-2.5 font-bold text-slate-700">
                <?php echo e($h['nama']); ?>
                <span class="block text-[10px] text-slate-400 font-semibold font-mono"><?php echo e($h['identitas'] !== null && $h['identitas'] !== '' ? $h['identitas'] : '-'); ?></span>
              </td>
              <td class="px-3 py-2.5 text-slate-600 font-semibold"><?php echo e($h['kelas_nama'] !== null && $h['kelas_nama'] !== '' ? $h['kelas_nama'] : '-'); ?></td>
              <td class="px-3 py-2.5 text-right">
                <?php if ((int) $h['counseling_flag'] === 1): ?>
                <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Sudah di antrean</span>
                <?php else: ?>
                <form method="POST" action="bk_antrean.php">
                  <input type="hidden" name="aksi" value="tandai_flag">
                  <input type="hidden" name="user_id" value="<?php echo (int) $h['id']; ?>">
                  <button type="submit" class="h-8 px-3.5 btn-glossy rounded-lg text-[11px] font-extrabold">Pilih</button>
                </form>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

      <div class="flex justify-end">
        <button type="button" onclick="tutupModal('modal-manual')" class="h-10 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Tutup</button>
      </div>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-antrean',
  cari: '#cari-antrean',
  kolomNoSort: [4],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* Buka modal buat sesi dari baris antrean */
function bukaSesiBK(data) {
  document.getElementById('sesi-user-id').value    = data.id;
  document.getElementById('sesi-siswa-nama').textContent = data.nama + (data.kelas ? ' - ' + data.kelas : '');
  document.getElementById('sesi-tanggal').value    = '<?php echo e($besok); ?>';
  bukaModal('modal-buat-sesi');
}

<?php if ($cari !== ''): ?>
/* Pulang dari pencarian -> modal manual langsung terbuka */
bukaModal('modal-manual');
<?php endif; ?>
</script>

<?php require '_footer.php'; ?>
