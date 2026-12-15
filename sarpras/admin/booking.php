<?php
/* ============================================================
 * E-SARPRAS - admin/booking.php
 * BOOKING / RESERVASI RUANGAN ANTI-BENTROK:
 *   - Tab status: Menunggu (default) / Disetujui / Ditolak
 *   - Tambah booking: ruangan, pemesan (cari siswa/guru), tanggal,
 *     jam mulai-selesai, keperluan -> validasi bentrok (overlap).
 *   - Setujui (cek ulang bentrok dengan yang Disetujui) / Tolak
 *     (dengan catatan). Kabeng/toolman hanya ruangan diampu.
 * ============================================================ */
require_once '_init.php';

/* ---------- Scope ruangan ---------- */
function ruangan_diampu() {
    global $koneksi, $admin_id, $admin_role;
    if ($admin_role === 'admin' || $admin_role === 'sarpras') { return array(); }
    $ids = array();
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $ids[] = (int) $row['id']; }
    return $ids;
}

$STATUS_LIST = array('Menunggu', 'Disetujui', 'Ditolak');
$ids_diampu = ruangan_diampu();

/* Cek booking milik ruangan dalam scope */
function booking_dalam_scope($koneksi, $ids_diampu, $booking_id) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT b.ruangan_id FROM sarpras_booking b WHERE b.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $booking_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$row) { return false; }
    if (count($ids_diampu) === 0) { return true; }
    return in_array((int) $row['ruangan_id'], $ids_diampu, true);
}

/* Cek bentrok: booking ruangan sama + tanggal sama + status diberikan
   + jam overlap (existing.jam_mulai < baru.jam_selesai AND existing.jam_selesai > baru.jam_mulai) */
function booking_bentrok($koneksi, $ruangan_id, $tanggal, $jam_mulai, $jam_selesai, $status_cek, $kecuali_id = 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT b.id, u.nama AS nama_pemesan
         FROM sarpras_booking b
         JOIN users u ON u.id = b.user_id
         WHERE b.ruangan_id = ? AND b.tanggal = ?
           AND b.status IN (" . implode(',', array_map(function ($s) use ($koneksi) { return "'" . mysqli_real_escape_string($koneksi, $s) . "'"; }, $status_cek)) . ")
           AND b.jam_mulai < ? AND b.jam_selesai > ? AND b.id != ?
         LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'isssi', $ruangan_id, $tanggal, $jam_selesai, $jam_mulai, $kecuali_id);
    mysqli_stmt_execute($stmt);
    return mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'tambah_booking') {
        $ruangan_id = isset($_POST['ruangan_id']) ? (int) $_POST['ruangan_id'] : 0;
        $user_id    = isset($_POST['user_id']) ? (int) $_POST['user_id'] : 0;
        $tanggal    = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
        $jam_mulai  = isset($_POST['jam_mulai']) ? trim($_POST['jam_mulai']) : '';
        $jam_selesai= isset($_POST['jam_selesai']) ? trim($_POST['jam_selesai']) : '';
        $keperluan  = isset($_POST['keperluan']) ? trim($_POST['keperluan']) : '';

        $tglOk = strtotime($tanggal) !== false;
        if ($tglOk) { $tanggal = date('Y-m-d', strtotime($tanggal)); }
        $jamOk = preg_match('/^\d{2}:\d{2}$/', $jam_mulai) && preg_match('/^\d{2}:\d{2}$/', $jam_selesai);
        if ($ruangan_id > 0 && count($ids_diampu) > 0 && !in_array($ruangan_id, $ids_diampu, true)) { $ruangan_id = 0; }

        $namaUser = '';
        if ($user_id > 0) {
            $c = mysqli_prepare($koneksi, "SELECT nama FROM users WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($c, 'i', $user_id);
            mysqli_stmt_execute($c);
            $rU = mysqli_fetch_assoc(mysqli_stmt_get_result($c));
            $namaUser = $rU ? $rU['nama'] : '';
        }

        if ($ruangan_id <= 0) {
            flash_err('Ruangan wajib dipilih.');
        } elseif ($user_id <= 0 || $namaUser === '') {
            flash_err('Pemesan wajib dipilih dari daftar siswa/guru/staf.');
        } elseif (!$tglOk) {
            flash_err('Tanggal tidak valid.');
        } elseif (!$jamOk || strcmp($jam_mulai, $jam_selesai) >= 0) {
            flash_err('Jam mulai harus lebih awal dari jam selesai.');
        } elseif ($keperluan === '') {
            flash_err('Keperluan wajib diisi.');
        } else {
            $bentrok = booking_bentrok($koneksi, $ruangan_id, $tanggal, $jam_mulai, $jam_selesai, array('Menunggu', 'Disetujui'));
            if ($bentrok) {
                flash_err('Jadwal BENTROK dengan booking lain (' . e($bentrok['nama_pemesan']) . ', booking #' . (int) $bentrok['id'] . '). Pilih jam/ruangan lain.');
            } else {
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO sarpras_booking (ruangan_id, user_id, tanggal, jam_mulai, jam_selesai, keperluan, status, admin_id)
                     VALUES (?, ?, ?, ?, ?, ?, 'Menunggu', ?)");
                mysqli_stmt_bind_param($ins, 'iissssi', $ruangan_id, $user_id, $tanggal, $jam_mulai, $jam_selesai, $keperluan, $admin_id);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Booking tersimpan dengan status <b>Menunggu</b> persetujuan.');
                } else {
                    flash_err('Gagal menyimpan booking.');
                }
            }
        }
        header('Location: booking.php');
        exit;
    }

    if ($aksi === 'setujui_booking') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        if (!booking_dalam_scope($koneksi, $ids_diampu, $id)) {
            flash_err('Booking tidak ditemukan / di luar ruangan yang Anda ampu.');
        } else {
            $c = mysqli_prepare($koneksi,
                "SELECT b.*, r.nama AS nama_ruangan FROM sarpras_booking b JOIN ruangan r ON r.id = b.ruangan_id WHERE b.id = ? LIMIT 1");
            mysqli_stmt_bind_param($c, 'i', $id);
            mysqli_stmt_execute($c);
            $b = mysqli_fetch_assoc(mysqli_stmt_get_result($c));
            if (!$b || $b['status'] !== 'Menunggu') {
                flash_err('Booking hanya bisa disetujui saat status Menunggu.');
            } else {
                $bentrok = booking_bentrok($koneksi, (int) $b['ruangan_id'], $b['tanggal'], $b['jam_mulai'], $b['jam_selesai'], array('Disetujui'), $id);
                if ($bentrok) {
                    flash_err('Tidak bisa menyetujui: BENTROK dengan booking yang sudah Disetujui (' . e($bentrok['nama_pemesan']) . ').');
                } else {
                    $upd = mysqli_prepare($koneksi,
                        "UPDATE sarpras_booking SET status = 'Disetujui', catatan_admin = 'Disetujui', admin_id = ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, 'ii', $admin_id, $id);
                    if (mysqli_stmt_execute($upd)) {
                        flash_ok('Booking <b>#' . $id . '</b> disetujui.');
                    } else {
                        flash_err('Gagal menyetujui booking.');
                    }
                }
            }
        }
        header('Location: booking.php');
        exit;
    }

    if ($aksi === 'tolak_booking') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $catatan = isset($_POST['catatan_admin']) ? trim($_POST['catatan_admin']) : '';
        if (!booking_dalam_scope($koneksi, $ids_diampu, $id)) {
            flash_err('Booking tidak ditemukan / di luar ruangan yang Anda ampu.');
        } elseif ($catatan === '') {
            flash_err('Alasan penolakan (catatan) wajib diisi.');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE sarpras_booking SET status = 'Ditolak', catatan_admin = ?, admin_id = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'sii', $catatan, $admin_id, $id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('Booking <b>#' . $id . '</b> ditolak.');
            } else {
                flash_err('Gagal menolak booking.');
            }
        }
        header('Location: booking.php');
        exit;
    }

    header('Location: booking.php');
    exit;
}

/* ============================================================
 * DATA: tab status + daftar booking
 * ============================================================ */
$f_status = isset($_GET['status']) ? $_GET['status'] : 'Menunggu';
if (!in_array($f_status, $STATUS_LIST, true)) { $f_status = 'Menunggu'; }

$condScope = '';
if (count($ids_diampu) > 0) {
    $condScope = " AND b.ruangan_id IN (" . implode(',', $ids_diampu) . ")";
}
$stmt = mysqli_prepare($koneksi,
    "SELECT b.*, r.kode AS kode_ruangan, r.nama AS nama_ruangan,
            u.nama AS nama_pemesan, u.identitas, u.jenis, k.nama AS nama_kelas,
            a.nama AS admin_nama
     FROM sarpras_booking b
     JOIN ruangan r ON r.id = b.ruangan_id
     JOIN users u ON u.id = b.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     LEFT JOIN admins a ON a.id = b.admin_id
     WHERE b.status = ?" . $condScope . "
     ORDER BY b.tanggal DESC, b.jam_mulai DESC");
mysqli_stmt_bind_param($stmt, 's', $f_status);
mysqli_stmt_execute($stmt);
$res_b = mysqli_stmt_get_result($stmt);
$daftar_booking = array();
while ($row = mysqli_fetch_assoc($res_b)) { $daftar_booking[] = $row; }

/* ---------- Opsi ruangan (scope) & pemesan ---------- */
$res_r = mysqli_query($koneksi,
    "SELECT id, kode, nama FROM ruangan" .
    (count($ids_diampu) > 0 ? " WHERE id IN (" . implode(',', $ids_diampu) . ")" : "") .
    " ORDER BY nama ASC");
$opsi_ruangan = array();
while ($row = mysqli_fetch_assoc($res_r)) { $opsi_ruangan[] = $row; }

$res_u = mysqli_query($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.jenis, k.nama AS nama_kelas
     FROM users u LEFT JOIN kelas k ON k.id = u.kelas_id
     ORDER BY u.nama ASC LIMIT 400");
$opsi_user = array();
while ($row = mysqli_fetch_assoc($res_u)) { $opsi_user[] = $row; }

$aktif    = 'booking';
$judul    = 'Booking Ruangan';
$subjudul = 'Reservasi lab & ruangan anti-bentrok + persetujuan';
require '_header.php';
?>

<!-- ================= TAB STATUS ================= -->
<div class="glass rounded-2xl p-1.5 flex flex-wrap gap-1.5">
  <?php foreach ($STATUS_LIST as $st): ?>
  <a href="booking.php?status=<?php echo e($st); ?>"
     class="flex-1 min-w-[140px] h-11 rounded-xl <?php echo $f_status === $st ? 'btn-glossy' : ''; ?> flex items-center justify-center gap-2 text-sm <?php echo $f_status === $st ? 'font-extrabold' : 'font-bold text-slate-600 hover:text-slate-900'; ?> transition">
    <?php echo e($st); ?>
  </a>
  <?php endforeach; ?>
  <button type="button" onclick="bukaFormTambah()" class="flex-1 min-w-[140px] h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-sm font-extrabold text-slate-700">
    <i data-lucide="plus" class="w-4 h-4"></i> Tambah Booking
  </button>
</div>

<!-- ================= TABEL BOOKING ================= -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2">
      <i data-lucide="calendar-check" class="w-5 h-5 text-cyan-600"></i> Booking Status: <?php echo e($f_status); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_booking); ?> data</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-booking" type="text" placeholder="Cari ruangan / pemesan..."
             class="w-44 sm:w-60 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[980px]" id="tabel-booking">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Jam</th>
          <th class="px-3 py-3 font-extrabold">Ruangan</th>
          <th class="px-3 py-3 font-extrabold">Pemesan</th>
          <th class="px-3 py-3 font-extrabold">Keperluan</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Catatan Admin</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_booking) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Belum ada booking pada status ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_booking as $b): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 text-xs font-bold whitespace-nowrap" data-nilai="<?php echo e($b['tanggal']); ?>"><?php echo tgl_id($b['tanggal'], false); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600 whitespace-nowrap" data-nilai="<?php echo e($b['jam_mulai']); ?>"><?php echo e(substr($b['jam_mulai'], 0, 5)); ?> - <?php echo e(substr($b['jam_selesai'], 0, 5)); ?></td>
          <td class="px-3 py-3 text-xs"><span class="font-bold text-slate-700"><?php echo e($b['kode_ruangan']); ?></span> <?php echo e($b['nama_ruangan']); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold text-xs"><?php echo e($b['nama_pemesan']); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5"><?php echo e($b['jenis'] === 'Siswa' ? ($b['nama_kelas'] ? $b['nama_kelas'] : '-') : ($b['identitas'] ? $b['identitas'] : '-')); ?></p>
          </td>
          <td class="px-3 py-3 text-xs text-slate-600 max-w-[220px]"><?php echo e($b['keperluan']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($b['status']); ?>">
            <?php echo badge_pill($b['status'], $b['status'] === 'Menunggu' ? 'amber' : ($b['status'] === 'Disetujui' ? 'emerald' : 'rose')); ?>
          </td>
          <td class="px-3 py-3 text-xs text-slate-500 max-w-[180px]"><?php echo e($b['catatan_admin'] ? $b['catatan_admin'] : '-'); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-1.5">
              <?php if ($b['status'] === 'Menunggu'): ?>
              <form method="POST" action="booking.php" onsubmit="return confirm('Setujui booking ini?');">
                <input type="hidden" name="aksi" value="setujui_booking">
                <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                <button type="submit" title="Setujui" class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                  <i data-lucide="check" class="w-4 h-4"></i>
                </button>
              </form>
              <button type="button" title="Tolak" onclick='bukaTolak(<?php echo json_encode(array("id" => (int) $b["id"], "nama" => (string) $b["nama_pemesan"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                <i data-lucide="x" class="w-4 h-4"></i>
              </button>
              <?php else: ?>
              <span class="text-slate-300 text-[10px]">-</span>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL TAMBAH BOOKING ================= -->
<div id="modal-booking" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-booking')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="calendar-check" class="w-4 h-4 text-cyan-600"></i> Tambah Booking Ruangan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-booking')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="booking.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_booking">
        <input type="hidden" name="user_id" id="booking-user-id" value="0">
        <div>
          <label class="lbl">Ruangan</label>
          <select name="ruangan_id" id="booking-ruangan" required class="inp">
            <option value="">- Pilih ruangan -</option>
            <?php foreach ($opsi_ruangan as $r): ?>
            <option value="<?php echo (int) $r['id']; ?>"><?php echo e($r['kode'] . ' - ' . $r['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="lbl">Pemesan (siswa / guru / staf)</label>
          <div class="flex gap-2">
            <input type="text" id="booking-user-tampil" readonly placeholder="belum dipilih" class="inp flex-1 !bg-slate-50">
            <button type="button" onclick="bukaModal('modal-cari-user')" class="h-[42px] px-3 rounded-xl glass glass-hover text-xs font-bold text-cyan-600 shrink-0 flex items-center gap-1.5">
              <i data-lucide="search" class="w-4 h-4"></i> Cari
            </button>
          </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
          <div>
            <label class="lbl">Tanggal</label>
            <input type="date" name="tanggal" id="booking-tanggal" required value="<?php echo date('Y-m-d'); ?>" class="inp">
          </div>
          <div>
            <label class="lbl">Jam Mulai</label>
            <input type="time" name="jam_mulai" id="booking-mulai" required value="07:30" class="inp">
          </div>
          <div>
            <label class="lbl">Jam Selesai</label>
            <input type="time" name="jam_selesai" id="booking-selesai" required value="09:00" class="inp">
          </div>
        </div>
        <div>
          <label class="lbl">Keperluan</label>
          <input type="text" name="keperluan" id="booking-keperluan" required placeholder="mis. Praktikum jaringan kelas XI TKJ" class="inp">
        </div>
        <p class="text-[10px] text-slate-400 leading-relaxed">
          Sistem otomatis menolak bila ada booking lain pada ruangan &amp; tanggal sama dengan jam yang beririsan.
        </p>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-booking')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Booking
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL CARI PEMESAN ================= -->
<div id="modal-cari-user" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-cari-user')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-search" class="w-4 h-4 text-cyan-600"></i> Cari Pemesan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-cari-user')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi">
      <input type="text" id="filter-user" oninput="filterUser()" placeholder="Ketik nama untuk mencari..." class="inp mb-3" autocomplete="off">
      <div id="daftar-user" class="space-y-1.5 max-h-72 overflow-y-auto pr-1">
        <?php foreach ($opsi_user as $u): ?>
        <div class="user-baris flex items-center justify-between gap-2 rounded-xl border border-slate-200 px-3.5 py-2" data-nama="<?php echo e(strtolower($u['nama'] . ' ' . (string) $u['identitas'] . ' ' . (string) $u['nama_kelas'])); ?>">
          <div class="min-w-0">
            <p class="text-xs font-bold truncate"><?php echo e($u['nama']); ?></p>
            <p class="text-[10px] text-slate-500 mt-0.5">
              <?php echo e($u['jenis']); ?><?php echo $u['nama_kelas'] ? ' - ' . e($u['nama_kelas']) : ($u['identitas'] ? ' - ' . e($u['identitas']) : ''); ?>
            </p>
          </div>
          <button type="button" onclick='pilihUser(<?php echo json_encode(array("id" => (int) $u["id"], "nama" => (string) $u["nama"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
            class="shrink-0 h-8 px-3 rounded-lg btn-glossy text-[10px] font-extrabold">Pilih</button>
        </div>
        <?php endforeach; ?>
        <?php if (count($opsi_user) === 0): ?>
        <p class="text-sm text-slate-400 text-center py-6">Belum ada data peminjam.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- ================= MODAL TOLAK BOOKING ================= -->
<div id="modal-tolak" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-tolak')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="x-circle" class="w-4 h-4 text-rose-600"></i> Tolak Booking
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-tolak')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="booking.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tolak_booking">
        <input type="hidden" name="id" id="tolak-id">
        <p id="tolak-nama" class="text-xs font-bold text-slate-600"></p>
        <div>
          <label class="lbl">Alasan Penolakan (catatan admin)</label>
          <textarea name="catatan_admin" rows="3" required class="inp" placeholder="mis. bentrok jadwal ulangan / ruangan maintenance"></textarea>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-tolak')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 rounded-xl text-sm font-extrabold text-white flex items-center justify-center gap-2 bg-rose-500 hover:bg-rose-600 transition">
            <i data-lucide="x" class="w-4 h-4"></i> Tolak Booking
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-booking', cari: '#cari-booking', kolomNoSort: [7], perHalaman: [10, 25, 50, 0], awal: 10 });

function bukaFormTambah() {
  document.getElementById('booking-user-id').value = '0';
  document.getElementById('booking-user-tampil').value = '';
  document.getElementById('booking-keperluan').value = '';
  bukaModal('modal-booking');
}

function pilihUser(data) {
  document.getElementById('booking-user-id').value = data.id;
  document.getElementById('booking-user-tampil').value = data.nama;
  tutupModal('modal-cari-user');
}

function filterUser() {
  const q = document.getElementById('filter-user').value.trim().toLowerCase();
  document.querySelectorAll('#daftar-user .user-baris').forEach(function (row) {
    const nama = row.getAttribute('data-nama') || '';
    row.style.display = (!q || nama.indexOf(q) !== -1) ? '' : 'none';
  });
}

function bukaTolak(data) {
  document.getElementById('tolak-id').value = data.id;
  document.getElementById('tolak-nama').textContent = 'Booking #' + data.id + ' - ' + data.nama;
  bukaModal('modal-tolak');
}
</script>

<?php require '_footer.php'; ?>
