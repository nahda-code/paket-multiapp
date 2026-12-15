<?php
/* ============================================================
 * E-PRESENSI - admin/jam_libur.php
 * DUA PANEL PENGATURAN WAKTU:
 *   (a) JAM OPERASIONAL (presensi_jam, Senin-Minggu):
 *       jam_masuk, toleransi_menit, batas_scan_masuk, jam_pulang,
 *       aktif - SATU submit, loop UPDATE per hari
 *   (b) HARI LIBUR (presensi_libur): CRUD tanggal + keterangan,
 *       modal tambah/edit + DataTables; tanggal unik
 * Referensi kiosk: hari libur / hari nonaktif menolak scan.
 * ============================================================ */
require_once '_init.php';

/* ---------- Validasi nilai time (HH:MM) ---------- */
function normal_waktu($nilai, $bawaan) {
    $nilai = trim((string) $nilai);
    if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $nilai)) {
        $bagian = explode(':', $nilai);
        $j = (int) $bagian[0];
        $m = (int) $bagian[1];
        if ($j >= 0 && $j <= 23 && $m >= 0 && $m <= 59) {
            return sprintf('%02d:%02d:00', $j, $m);
        }
    }
    return $bawaan;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- (a) Simpan jam operasional (satu submit) ---------- */
    if ($aksi === 'simpan_jam') {
        $stmt = mysqli_prepare($koneksi,
            "INSERT INTO presensi_jam (hari, jam_masuk, toleransi_menit, batas_scan_masuk, jam_pulang, aktif)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE jam_masuk = VALUES(jam_masuk), toleransi_menit = VALUES(toleransi_menit),
                 batas_scan_masuk = VALUES(batas_scan_masuk), jam_pulang = VALUES(jam_pulang), aktif = VALUES(aktif)");
        $berhasil = 0;
        for ($hari = 1; $hari <= 7; $hari++) {
            $jamMasuk = normal_waktu(isset($_POST['jam_masuk_' . $hari]) ? $_POST['jam_masuk_' . $hari] : '', '06:45:00');
            $toler    = (int) (isset($_POST['toleransi_' . $hari]) ? $_POST['toleransi_' . $hari] : 15);
            if ($toler < 0)   { $toler = 0; }
            if ($toler > 720) { $toler = 720; }
            $batas    = normal_waktu(isset($_POST['batas_' . $hari]) ? $_POST['batas_' . $hari] : '', '09:00:00');
            $pulang   = normal_waktu(isset($_POST['pulang_' . $hari]) ? $_POST['pulang_' . $hari] : '', '15:30:00');
            $aktifH   = isset($_POST['aktif_' . $hari]) ? 1 : 0;

            $h = $hari; $t = $toler; $a = $aktifH;
            mysqli_stmt_bind_param($stmt, 'isisii', $h, $jamMasuk, $t, $batas, $pulang, $a);
            if (mysqli_stmt_execute($stmt)) { $berhasil++; }
        }
        mysqli_stmt_close($stmt);
        flash_ok('Jam operasional <b>' . $berhasil . ' hari</b> tersimpan. Perubahan langsung berlaku pada kiosk & scan mobile.');
        header('Location: jam_libur.php'); exit;
    }

    /* ---------- (b) Tambah hari libur ---------- */
    if ($aksi === 'tambah') {
        $tanggal    = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $keterangan === '') {
            flash_err('Tanggal dan keterangan libur wajib diisi.');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM presensi_libur WHERE tanggal = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $tanggal);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Tanggal <b>' . tgl_id($tanggal, false) . '</b> sudah terdaftar sebagai hari libur.');
            } else {
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO presensi_libur (tanggal, keterangan) VALUES (?, ?)");
                mysqli_stmt_bind_param($ins, 'ss', $tanggal, $keterangan);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Hari libur <b>' . e($keterangan) . '</b> pada ' . tgl_id($tanggal) . ' tersimpan. Scan kartu otomatis ditolak di tanggal tersebut.');
                } else {
                    flash_err('Gagal menyimpan hari libur: ' . e(mysqli_stmt_error($ins)));
                }
            }
        }
        header('Location: jam_libur.php'); exit;
    }

    /* ---------- (b) Edit hari libur ---------- */
    if ($aksi === 'edit') {
        $id         = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $tanggal    = isset($_POST['tanggal']) ? trim($_POST['tanggal']) : '';
        $keterangan = isset($_POST['keterangan']) ? trim($_POST['keterangan']) : '';

        if ($id <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || $keterangan === '') {
            flash_err('Data edit tidak lengkap.');
            header('Location: jam_libur.php'); exit;
        }

        $cek = mysqli_prepare($koneksi, "SELECT id FROM presensi_libur WHERE tanggal = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'si', $tanggal, $id);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
            flash_err('Tanggal <b>' . tgl_id($tanggal, false) . '</b> sudah dipakai data libur lain.');
            header('Location: jam_libur.php'); exit;
        }

        $upd = mysqli_prepare($koneksi, "UPDATE presensi_libur SET tanggal = ?, keterangan = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'ssi', $tanggal, $keterangan, $id);
        if (mysqli_stmt_execute($upd)) {
            flash_ok('Data hari libur berhasil diperbarui.');
        } else {
            flash_err('Gagal memperbarui hari libur: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: jam_libur.php'); exit;
    }

    /* ---------- (b) Hapus hari libur ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "SELECT tanggal, keterangan FROM presensi_libur WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $libur = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$libur) {
            flash_err('Data hari libur tidak ditemukan.');
        } else {
            $del = mysqli_prepare($koneksi, "DELETE FROM presensi_libur WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Hari libur <b>' . e($libur['keterangan']) . '</b> (' . tgl_id($libur['tanggal'], false) . ') berhasil dihapus.');
            } else {
                flash_err('Gagal menghapus hari libur.');
            }
        }
        header('Location: jam_libur.php'); exit;
    }

    header('Location: jam_libur.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_jam = array();
$res = mysqli_query($koneksi, "SELECT * FROM presensi_jam ORDER BY hari ASC");
while ($r = mysqli_fetch_assoc($res)) {
    $daftar_jam[(int) $r['hari']] = $r;
}
/* Jaring pengaman bila baris hari belum ada di database */
for ($hari = 1; $hari <= 7; $hari++) {
    if (!isset($daftar_jam[$hari])) {
        $daftar_jam[$hari] = array(
            'hari' => $hari, 'jam_masuk' => '06:45:00', 'toleransi_menit' => 15,
            'batas_scan_masuk' => '09:00:00', 'jam_pulang' => '15:30:00', 'aktif' => ($hari === 7 ? 0 : 1),
        );
    }
}

$daftar_libur = array();
$res = mysqli_query($koneksi,
    "SELECT * FROM presensi_libur ORDER BY tanggal DESC LIMIT 300");
while ($r = mysqli_fetch_assoc($res)) { $daftar_libur[] = $r; }

$aktif    = 'jamlibur';
$judul    = 'Jam Operasional & Libur';
$subjudul = 'Aturan jam masuk / pulang per hari dan daftar hari libur yang menolak scan';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">

  <!-- ================= (a) JAM OPERASIONAL ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="clock" class="w-5 h-5 text-amber-600"></i> Jam Operasional Mingguan
      </h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50">presensi_jam</span>
    </div>

    <form method="POST" action="jam_libur.php" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan_jam">
      <div class="space-y-2">
        <?php for ($hari = 1; $hari <= 7; $hari++): $j = $daftar_jam[$hari]; ?>
        <div class="rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-3">
          <div class="flex items-center justify-between gap-2 mb-2">
            <p class="text-xs font-extrabold text-slate-700 flex items-center gap-2">
              <span class="w-6 h-6 rounded-lg flex items-center justify-center text-[10px] font-extrabold text-white" style="background: linear-gradient(180deg, #fbbf24, #d97706);"><?php echo $hari; ?></span>
              <?php echo e(nama_hari($hari)); ?>
            </p>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" name="aktif_<?php echo $hari; ?>" class="w-4 h-4 accent-emerald-600" <?php echo (int) $j['aktif'] === 1 ? 'checked' : ''; ?>>
              <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500">Aktif</span>
            </label>
          </div>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            <div>
              <label class="lbl !mb-1 !text-[9px]">Jam Masuk</label>
              <input type="time" name="jam_masuk_<?php echo $hari; ?>" value="<?php echo e(substr($j['jam_masuk'], 0, 5)); ?>" class="inp !h-9 !text-xs">
            </div>
            <div>
              <label class="lbl !mb-1 !text-[9px]">Toleransi (menit)</label>
              <input type="number" name="toleransi_<?php echo $hari; ?>" min="0" max="720" value="<?php echo (int) $j['toleransi_menit']; ?>" class="inp !h-9 !text-xs">
            </div>
            <div>
              <label class="lbl !mb-1 !text-[9px]">Batas Scan Masuk</label>
              <input type="time" name="batas_<?php echo $hari; ?>" value="<?php echo e(substr($j['batas_scan_masuk'], 0, 5)); ?>" class="inp !h-9 !text-xs">
            </div>
            <div>
              <label class="lbl !mb-1 !text-[9px]">Jam Pulang</label>
              <input type="time" name="pulang_<?php echo $hari; ?>" value="<?php echo e(substr($j['jam_pulang'], 0, 5)); ?>" class="inp !h-9 !text-xs">
            </div>
          </div>
        </div>
        <?php endfor; ?>
      </div>

      <div class="rounded-xl bg-sky-50 border border-sky-200 px-3.5 py-2.5 mt-3 flex items-start gap-2">
        <i data-lucide="info" class="w-4 h-4 text-sky-600 shrink-0 mt-0.5"></i>
        <p class="text-[11px] font-semibold text-sky-800 leading-relaxed">
          Scan setelah <b>jam masuk + toleransi</b> tercatat <b>Terlambat</b>. Scan setelah <b>batas scan masuk</b> ditolak (harus lapor UKS / wali kelas). Mode pulang aktif setelah <b>jam pulang</b>. Hari nonaktif menolak semua scan.
        </p>
      </div>

      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2 mt-3">
        <i data-lucide="save" class="w-4 h-4"></i> Simpan Jam Operasional
      </button>
    </form>
  </div>

  <!-- ================= (b) HARI LIBUR ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
        <i data-lucide="calendar-x" class="w-5 h-5 text-rose-600"></i> Hari Libur
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_libur); ?> tanggal</span>
      </h2>
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="plus" class="w-4 h-4"></i> Tambah Libur
      </button>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[420px]" id="tabel-libur">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Tanggal</th>
            <th class="px-3 py-3 font-extrabold">Hari</th>
            <th class="px-3 py-3 font-extrabold">Keterangan</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_libur) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Belum ada hari libur terdaftar.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_libur as $l): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
              data-id="<?php echo (int) $l['id']; ?>"
              data-tanggal="<?php echo e($l['tanggal']); ?>"
              data-keterangan="<?php echo e($l['keterangan']); ?>">
            <td class="px-3 py-3 font-bold text-slate-800 whitespace-nowrap" data-nilai="<?php echo e($l['tanggal']); ?>"><?php echo e(tgl_id($l['tanggal'], false)); ?></td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e(nama_hari(date('N', strtotime($l['tanggal'])))); ?></td>
            <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e($l['keterangan']); ?></td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-2">
                <button type="button" title="Edit libur" onclick="bukaFormEdit(this.closest('tr'))"
                        class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="jam_libur.php" onsubmit="return confirm('Yakin hapus hari libur ini?');">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id" value="<?php echo (int) $l['id']; ?>">
                  <button type="submit" title="Hapus libur" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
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
</div>

<!-- ================= MODAL FORM HARI LIBUR ================= -->
<div id="modal-libur" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-libur')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="modal-libur-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="calendar-plus" class="w-4 h-4 text-rose-600"></i> Tambah Hari Libur
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-libur')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="jam_libur.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="libur-aksi" value="tambah">
        <input type="hidden" name="id" id="libur-id" value="0">

        <div>
          <label class="lbl">Tanggal *</label>
          <input type="date" name="tanggal" id="libur-tanggal" required class="inp">
        </div>
        <div>
          <label class="lbl">Keterangan *</label>
          <input type="text" name="keterangan" id="libur-keterangan" required class="inp" placeholder="mis. Hari Raya Idul Fitri / Cuti Bersama">
        </div>
        <p class="text-[11px] text-slate-500 font-semibold bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5">
          Pada tanggal libur, kiosk dan scan mobile menolak kartu dengan pesan hari libur.
        </p>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-libur')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-libur',
  kolomNoSort: [3],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('libur-aksi').value = 'tambah';
  document.getElementById('libur-id').value = '0';
  document.getElementById('modal-libur-judul').innerHTML = '<i data-lucide="calendar-plus" class="w-4 h-4 text-rose-600"></i> Tambah Hari Libur';
  document.getElementById('libur-tanggal').value = '';
  document.getElementById('libur-keterangan').value = '';
  bukaModal('modal-libur');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('libur-aksi').value = 'edit';
  document.getElementById('libur-id').value = tr.dataset.id;
  document.getElementById('modal-libur-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Hari Libur';
  document.getElementById('libur-tanggal').value = tr.dataset.tanggal;
  document.getElementById('libur-keterangan').value = tr.dataset.keterangan;
  bukaModal('modal-libur');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
