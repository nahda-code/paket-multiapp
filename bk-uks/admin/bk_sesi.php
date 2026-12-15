<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/bk_sesi.php
 * SESI KONSELING BK:
 *   - Tab status: Menunggu (default) / Berlangsung / Selesai /
 *     Batal / Semua (GET status)
 *   - Role bk (bukan admin): hanya melihat sesi miliknya sendiri
 *     atau sesi tanpa guru BK (guru_id NULL)
 *   - Aksi: Mulai, Selesai, Batal, dan tautan Catatan Kasus
 *   - Tombol "Sesi Manual": cari siswa + guru + jadwal -> INSERT
 *     bkuks_sesi sumber 'Manual'
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus Guru BK ---------- */
if (!boleh(array('admin', 'bk'))) {
    flash_err('Khusus Guru BK.');
    header('Location: dashboard.php');
    exit;
}

$daftar_jam  = array('08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00');
$daftar_tab  = array('Menunggu', 'Berlangsung', 'Selesai', 'Batal', 'Semua');
$besok       = date('Y-m-d', strtotime('+1 day'));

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

/* Role bk hanya boleh mengolah sesi miliknya / sesi tanpa guru */
function sesi_bisa_diolah($sesi, $admin_id, $admin_role) {
    if ($admin_role === 'admin') { return true; }
    return ($sesi['guru_id'] === null || (int) $sesi['guru_id'] === $admin_id);
}

/* ---------- Tab status aktif (GET status) ---------- */
$f_status = 'Menunggu';
if (isset($_GET['status']) && in_array((string) $_GET['status'], $daftar_tab, true)) {
    $f_status = (string) $_GET['status'];
}

/* ============================================================
 * PROSES POST (POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? trim((string) $_POST['aksi']) : '';
    $tab  = (isset($_POST['status']) && in_array((string) $_POST['status'], $daftar_tab, true))
          ? (string) $_POST['status'] : 'Menunggu';

    /* ---------- Mulai / Selesai / Batal sesi ---------- */
    if ($aksi === 'mulai' || $aksi === 'selesai' || $aksi === 'batal') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, status, guru_id, user_id FROM bkuks_sesi WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $sesi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        $valid = false;
        if (!$sesi) {
            flash_err('Sesi tidak ditemukan.');
        } elseif (!sesi_bisa_diolah($sesi, $admin_id, $admin_role)) {
            flash_err('Hanya Guru BK pemilik sesi (atau Administrator) yang dapat mengubah sesi ini.');
        } else {
            if ($aksi === 'mulai') {
                $valid = ($sesi['status'] === 'Menunggu');
                if (!$valid) { flash_err('Sesi hanya bisa dimulai dari status Menunggu.'); }
            } elseif ($aksi === 'selesai') {
                $valid = ($sesi['status'] === 'Berlangsung');
                if (!$valid) { flash_err('Sesi hanya bisa diselesaikan saat status Berlangsung.'); }
            } else {
                $valid = ($sesi['status'] === 'Menunggu' || $sesi['status'] === 'Berlangsung');
                if (!$valid) { flash_err('Sesi sudah selesai / dibatalkan.'); }
            }
        }

        if ($valid) {
            if ($aksi === 'mulai' && $admin_role === 'bk') {
                /* Guru BK yang memulai sesi tanpa guru otomatis menjadi pemiliknya */
                $upd = mysqli_prepare($koneksi,
                    "UPDATE bkuks_sesi SET status = 'Berlangsung', guru_id = IFNULL(guru_id, ?) WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'ii', $admin_id, $id);
            } else {
                $status_baru = ($aksi === 'mulai') ? 'Berlangsung' : (($aksi === 'selesai') ? 'Selesai' : 'Batal');
                $upd = mysqli_prepare($koneksi, "UPDATE bkuks_sesi SET status = ? WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'si', $status_baru, $id);
            }
            if (mysqli_stmt_execute($upd)) {
                $stmtN = mysqli_prepare($koneksi,
                    "SELECT u.nama FROM bkuks_sesi s JOIN users u ON u.id = s.user_id WHERE s.id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtN, 'i', $id);
                mysqli_stmt_execute($stmtN);
                $barisN = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtN));
                $namaS  = ($barisN) ? htmlspecialchars($barisN['nama']) : 'siswa';

                if ($aksi === 'mulai')   { flash_ok('Sesi konseling dengan <b>' . $namaS . '</b> sedang berlangsung.'); }
                if ($aksi === 'selesai') { flash_ok('Sesi konseling dengan <b>' . $namaS . '</b> selesai. Jangan lupa tulis catatan kasus.'); }
                if ($aksi === 'batal')   { flash_ok('Sesi konseling dengan <b>' . $namaS . '</b> dibatalkan.'); }
            } else {
                flash_err('Gagal memperbarui status sesi.');
            }
        }
        header('Location: bk_sesi.php?status=' . urlencode($tab));
        exit;
    }

    /* ---------- Buat sesi manual ---------- */
    if ($aksi === 'buat_manual') {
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
            flash_err('Pilih siswa terlebih dahulu (gunakan pencarian di modal).');
        } elseif (!$guru) {
            flash_err('Guru BK pilihan tidak ditemukan.');
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false) {
            flash_err('Tanggal sesi tidak valid.');
        } elseif (!in_array($jam, $daftar_jam, true)) {
            flash_err('Jam sesi tidak valid.');
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO bkuks_sesi (user_id, guru_id, tanggal, jam, keluhan, sumber, status, admin_id)
                 VALUES (?, ?, ?, ?, ?, 'Manual', 'Menunggu', ?)");
            mysqli_stmt_bind_param($ins, 'iisssi', $user_id, $guru_id, $tanggal, $jam, $keluhan, $admin_id);
            if (mysqli_stmt_execute($ins)) {
                flash_ok('Sesi manual untuk <b>' . htmlspecialchars($siswa['nama']) . '</b> dibuat (' .
                    htmlspecialchars($guru['nama']) . ', ' . tgl_id($tanggal, false) . ' pukul ' . htmlspecialchars($jam) . ').');
            } else {
                flash_err('Gagal membuat sesi manual.');
            }
        }
        header('Location: bk_sesi.php?status=' . urlencode($tab));
        exit;
    }

    header('Location: bk_sesi.php?status=' . urlencode($tab));
    exit;
}

/* ============================================================
 * DATA: SESI SESUAI TAB + PERAN
 * ============================================================ */
$where  = array();
$types  = '';
$params = array();
if ($f_status !== 'Semua') {
    $where[]  = 's.status = ?';
    $types   .= 's';
    $params[] = $f_status;
}
if ($admin_role !== 'admin') {
    $where[]  = '(s.guru_id = ? OR s.guru_id IS NULL)';
    $types   .= 'i';
    $params[] = $admin_id;
}
$sqlWhere = (count($where) > 0) ? 'WHERE ' . implode(' AND ', $where) : '';
$urutan   = ($f_status === 'Menunggu' || $f_status === 'Berlangsung') ? 'ASC' : 'DESC';

$sql = "SELECT s.id, s.tanggal, s.jam, s.status, s.sumber, s.keluhan,
               u.nama AS siswa_nama, u.identitas, kl.nama AS kelas_nama,
               a.nama AS guru_nama
        FROM bkuks_sesi s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN kelas kl ON kl.id = u.kelas_id
        LEFT JOIN admins a ON a.id = s.guru_id
        $sqlWhere
        ORDER BY s.tanggal $urutan, s.jam ASC
        LIMIT 300";

$stmt = mysqli_prepare($koneksi, $sql);
if ($stmt && count($params) > 0) {
    $refs = array($stmt, $types);
    foreach ($params as $kunci => $nilai) { $refs[] = &$params[$kunci]; }
    call_user_func_array('mysqli_stmt_bind_param', $refs);
}
if ($stmt) { mysqli_stmt_execute($stmt); $res = mysqli_stmt_get_result($stmt); } else { $res = false; }

$sesi_list = array();
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $sesi_list[] = $row; } }

/* ---------- Guru BK untuk modal manual ---------- */
$daftar_guru = array();
$res = mysqli_query($koneksi, "SELECT id, nama FROM admins WHERE role = 'bk' ORDER BY nama ASC");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $daftar_guru[] = $row; } }

/* ---------- Pencarian siswa untuk sesi manual (GET cari) ---------- */
$cari = isset($_GET['cari']) ? trim((string) $_GET['cari']) : '';
$hasil_cari = array();
if ($cari !== '') {
    $like = '%' . $cari . '%';
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, kl.nama AS kelas_nama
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

$aktif    = 'bksesi';
$judul    = 'Sesi Konseling';
$subjudul = 'Jadwal dan status sesi konseling BK (booking mandiri, early warning, manual)';
require '_header.php';
?>

<!-- ================= TAB STATUS ================= -->
<div class="glass rounded-2xl p-3 mb-5 flex flex-wrap items-center gap-2">
  <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 px-2 hidden sm:inline">Status</span>
  <?php foreach ($daftar_tab as $tab): ?>
  <a href="bk_sesi.php?status=<?php echo e($tab); ?>"
     class="h-9 px-3.5 rounded-xl text-[11px] font-extrabold flex items-center gap-1.5 transition <?php echo ($tab === $f_status) ? 'btn-glossy text-white' : 'text-slate-600 border border-slate-200 bg-white/80 hover:bg-white'; ?>">
    <?php if ($tab === 'Semua'): ?>
    <i data-lucide="list" class="w-3.5 h-3.5"></i> Semua
    <?php else: ?>
    <?php echo badge_status_sesi($tab); ?>
    <?php endif; ?>
  </a>
  <?php endforeach; ?>
  <button type="button" onclick="bukaModal('modal-manual')"
          class="h-9 px-3.5 rounded-xl bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-indigo-500/25 transition ml-auto shrink-0">
    <i data-lucide="plus-circle" class="w-3.5 h-3.5"></i> Sesi Manual
  </button>
</div>

<?php if ($admin_role !== 'admin'): ?>
<p class="text-[11px] text-slate-500 font-semibold mb-4 flex items-center gap-1.5 -mt-2">
  <i data-lucide="info" class="w-3.5 h-3.5 text-sky-500"></i>
  Anda melihat sesi milik Anda sendiri dan sesi yang belum memiliki Guru BK.
</p>
<?php endif; ?>

<!-- ================= TABEL SESI ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-500"></i> Daftar Sesi
      <span class="badge border-indigo-300 text-indigo-600 bg-indigo-50"><?php echo count($sesi_list); ?> sesi</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-sesi" type="text" placeholder="Cari siswa / guru / keluhan..."
             class="w-48 sm:w-64 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-indigo-400/60 transition-all">
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[980px]" id="tabel-sesi">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Jam</th>
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Guru BK</th>
          <th class="px-3 py-3 font-extrabold">Sumber</th>
          <th class="px-3 py-3 font-extrabold">Keluhan Awal</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($sesi_list) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Tidak ada sesi untuk tab status ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($sesi_list as $s): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs" data-nilai="<?php echo e(tgl_id($s['tanggal'], false)); ?>"><?php echo e(tgl_id($s['tanggal'], false)); ?></td>
          <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs"><?php echo e($s['jam'] !== null && $s['jam'] !== '' ? substr((string) $s['jam'], 0, 5) : '-'); ?></td>
          <td class="px-3 py-3 font-bold text-slate-800 text-xs">
            <?php echo e($s['siswa_nama']); ?>
            <span class="block text-[10px] text-slate-400 font-semibold"><?php echo e($s['kelas_nama'] !== null && $s['kelas_nama'] !== '' ? $s['kelas_nama'] : '-'); ?></span>
          </td>
          <td class="px-3 py-3 text-slate-600 text-xs font-semibold"><?php echo e($s['guru_nama'] !== null && $s['guru_nama'] !== '' ? $s['guru_nama'] : 'Belum ditentukan'); ?></td>
          <td class="px-3 py-3"><?php echo badge_sumber_sesi($s['sumber']); ?></td>
          <td class="px-3 py-3 text-slate-600 text-xs max-w-[180px] truncate" title="<?php echo e($s['keluhan']); ?>"><?php echo e($s['keluhan'] !== null && $s['keluhan'] !== '' ? $s['keluhan'] : '-'); ?></td>
          <td class="px-3 py-3"><?php echo badge_status_sesi($s['status']); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <?php if ($s['status'] === 'Menunggu'): ?>
              <form method="POST" action="bk_sesi.php">
                <input type="hidden" name="aksi" value="mulai">
                <input type="hidden" name="status" value="<?php echo e($f_status); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                <button type="submit" title="Mulai sesi"
                        class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                  <i data-lucide="play" class="w-4 h-4"></i>
                </button>
              </form>
              <?php endif; ?>
              <?php if ($s['status'] === 'Berlangsung'): ?>
              <form method="POST" action="bk_sesi.php">
                <input type="hidden" name="aksi" value="selesai">
                <input type="hidden" name="status" value="<?php echo e($f_status); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                <button type="submit" title="Tandai selesai"
                        class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                  <i data-lucide="check" class="w-4 h-4"></i>
                </button>
              </form>
              <?php endif; ?>
              <?php if ($s['status'] === 'Menunggu' || $s['status'] === 'Berlangsung'): ?>
              <form method="POST" action="bk_sesi.php" onsubmit="return confirm('Yakin batalkan sesi konseling ini?');">
                <input type="hidden" name="aksi" value="batal">
                <input type="hidden" name="status" value="<?php echo e($f_status); ?>">
                <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                <button type="submit" title="Batalkan sesi"
                        class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                  <i data-lucide="x" class="w-4 h-4"></i>
                </button>
              </form>
              <?php endif; ?>
              <?php if ($s['status'] === 'Selesai' || $s['status'] === 'Berlangsung'): ?>
              <a href="bk_catatan.php?sesi=<?php echo (int) $s['id']; ?>" title="Buka catatan kasus privat"
                 class="w-8 h-8 rounded-lg bg-violet-500/10 border border-violet-400/30 text-violet-600 flex items-center justify-center hover:bg-violet-500/25 transition">
                <i data-lucide="lock" class="w-4 h-4"></i>
              </a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL SESI MANUAL ================= -->
<div id="modal-manual" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-manual')">
  <div class="modal-kartu" style="max-width:620px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="plus-circle" class="w-4 h-4 text-indigo-600"></i> Buat Sesi Manual
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-manual')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-3">
      <!-- Pencarian siswa (GET) -->
      <form method="GET" action="bk_sesi.php" class="flex gap-2" autocomplete="off">
        <input type="hidden" name="status" value="<?php echo e($f_status); ?>">
        <div class="relative flex-1">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input type="text" name="cari" value="<?php echo e($cari); ?>" required placeholder="Cari siswa: nama / NISN / kode kartu"
                 class="w-full h-11 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs font-semibold placeholder-slate-400 focus:border-indigo-400/60 transition-all">
        </div>
        <button type="submit" class="h-11 px-4 btn-glossy rounded-xl text-xs font-extrabold shrink-0">Cari</button>
      </form>

      <?php if ($cari === ''): ?>
      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-5 text-center">
        <i data-lucide="search" class="w-6 h-6 text-slate-300 mx-auto"></i>
        <p class="text-xs text-slate-400 font-semibold mt-2">Ketik kata kunci untuk mencari siswa, lalu tekan tombol Pilih pada hasil.</p>
      </div>
      <?php elseif (count($hasil_cari) === 0): ?>
      <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-5 text-center">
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
                <button type="button" onclick='pilihSesiManual(<?php echo json_encode(array("id" => (int) $h["id"], "nama" => $h["nama"], "kelas" => ($h["kelas_nama"] !== null ? $h["kelas_nama"] : "")), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                        class="h-8 px-3.5 btn-glossy rounded-lg text-[11px] font-extrabold">Pilih</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>

      <!-- Form buat sesi manual -->
      <form method="POST" action="bk_sesi.php" class="space-y-3 pt-3 border-t border-slate-100">
        <input type="hidden" name="aksi" value="buat_manual">
        <input type="hidden" name="status" value="<?php echo e($f_status); ?>">
        <input type="hidden" name="user_id" id="manual-user-id" value="">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-indigo-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="manual-siswa-nama">Belum ada siswa dipilih</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label class="lbl">Guru BK *</label>
            <select name="guru_id" required class="inp !h-10 text-xs">
              <?php foreach ($daftar_guru as $g): ?>
              <option value="<?php echo (int) $g['id']; ?>" <?php echo ($admin_role === 'bk' && (int) $g['id'] === $admin_id) ? 'selected' : ''; ?>><?php echo e($g['nama']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="lbl">Tanggal *</label>
            <input type="date" name="tanggal" required min="<?php echo e($besok); ?>" value="<?php echo e($besok); ?>" class="inp !h-10 text-xs">
          </div>
          <div>
            <label class="lbl">Jam *</label>
            <select name="jam" class="inp !h-10 text-xs">
              <?php foreach ($daftar_jam as $j): ?>
              <option value="<?php echo e($j); ?>"><?php echo e($j); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <label class="lbl">Keluhan Awal (opsional &amp; rahasia)</label>
          <textarea name="keluhan" rows="2" class="inp resize-y" placeholder="mis. Dipanggil karena insiden di kelas"></textarea>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-manual')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4 text-white"></i> Buat Sesi Manual
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-sesi',
  cari: '#cari-sesi',
  kolomNoSort: [7],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* Pilih siswa hasil pencarian -> isi form sesi manual */
function pilihSesiManual(data) {
  document.getElementById('manual-user-id').value = data.id;
  document.getElementById('manual-siswa-nama').textContent = data.nama + (data.kelas ? ' - ' + data.kelas : '');
}

<?php if ($cari !== ''): ?>
/* Pulang dari pencarian -> modal manual langsung terbuka */
bukaModal('modal-manual');
<?php endif; ?>
</script>

<?php require '_footer.php'; ?>
