<?php
/* ============================================================
 * E-PRESENSI - admin/tahun_ajaran.php
 * CRUD TAHUN AJARAN (nama, semester Ganjil/Genap, status aktif):
 *   - Tambah / edit / hapus lewat modal
 *   - Mengaktifkan satu: semua dinonaktifkan lalu target aktif
 *     (kelas, kelas_anggota, dan penempatan siswa selalu rujuk
 *     tahun ajaran yang aktif)
 *   - Hapus diblokir bila tahun ajaran masih dipakai kelas /
 *     kelas_anggota (riwayat penempatan tidak boleh patah)
 *   - DataTables: pencarian, sorting, pagination
 * ============================================================ */
require_once '_init.php';

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- 1. Aktifkan satu tahun ajaran ---------- */
    if ($aksi === 'aktifkan') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "SELECT nama, semester FROM tahun_ajaran WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $ta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$ta) {
            flash_err('Tahun ajaran tidak ditemukan.');
        } else {
            mysqli_query($koneksi, "UPDATE tahun_ajaran SET aktif = 0 WHERE aktif = 1");
            $upd = mysqli_prepare($koneksi, "UPDATE tahun_ajaran SET aktif = 1 WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'i', $id);
            mysqli_stmt_execute($upd);
            flash_ok('Tahun ajaran <b>' . e($ta['nama']) . ' semester ' . e($ta['semester']) . '</b> kini AKTIF. Semua dropdown kelas & penempatan siswa otomatis mengikuti tahun ajaran ini.');
        }
        header('Location: tahun_ajaran.php'); exit;
    }

    /* ---------- 2. Tambah tahun ajaran ---------- */
    if ($aksi === 'tambah') {
        $nama     = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $semester = isset($_POST['semester']) ? trim($_POST['semester']) : 'Ganjil';
        if (!in_array($semester, array('Ganjil', 'Genap'), true)) { $semester = 'Ganjil'; }

        if ($nama === '') {
            flash_err('Nama tahun ajaran wajib diisi (contoh: 2026/2027).');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM tahun_ajaran WHERE nama = ? AND semester = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'ss', $nama, $semester);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Tahun ajaran <b>' . e($nama) . ' semester ' . e($semester) . '</b> sudah ada.');
            } else {
                $aktif = isset($_POST['aktif']) ? 1 : 0;
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO tahun_ajaran (nama, semester, aktif) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'ssi', $nama, $semester, $aktif);
                if (mysqli_stmt_execute($ins)) {
                    $idBaru = (int) mysqli_insert_id($koneksi);
                    if ($aktif === 1) {
                        mysqli_query($koneksi, "UPDATE tahun_ajaran SET aktif = 0 WHERE id <> " . $idBaru);
                    }
                    flash_ok('Tahun ajaran <b>' . e($nama) . ' semester ' . e($semester) . '</b> berhasil ditambahkan.');
                } else {
                    flash_err('Gagal menyimpan tahun ajaran: ' . e(mysqli_stmt_error($ins)));
                }
            }
        }
        header('Location: tahun_ajaran.php'); exit;
    }

    /* ---------- 3. Edit tahun ajaran ---------- */
    if ($aksi === 'edit') {
        $id       = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $nama     = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $semester = isset($_POST['semester']) ? trim($_POST['semester']) : 'Ganjil';
        if (!in_array($semester, array('Ganjil', 'Genap'), true)) { $semester = 'Ganjil'; }

        if ($id <= 0 || $nama === '') {
            flash_err('Data edit tidak lengkap.');
            header('Location: tahun_ajaran.php'); exit;
        }

        $cek = mysqli_prepare($koneksi, "SELECT id FROM tahun_ajaran WHERE nama = ? AND semester = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'ssi', $nama, $semester, $id);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
            flash_err('Tahun ajaran <b>' . e($nama) . ' semester ' . e($semester) . '</b> sudah dipakai data lain.');
            header('Location: tahun_ajaran.php'); exit;
        }

        $aktif = isset($_POST['aktif']) ? 1 : 0;
        $upd = mysqli_prepare($koneksi, "UPDATE tahun_ajaran SET nama = ?, semester = ?, aktif = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'ssii', $nama, $semester, $aktif, $id);
        if (mysqli_stmt_execute($upd)) {
            if ($aktif === 1) {
                /* Hanya satu boleh aktif: matikan selain target */
                mysqli_query($koneksi, "UPDATE tahun_ajaran SET aktif = 0 WHERE id <> " . $id);
                flash_ok('Tahun ajaran <b>' . e($nama) . '</b> diperbarui dan kini AKTIF.');
            } else {
                flash_ok('Tahun ajaran <b>' . e($nama) . '</b> berhasil diperbarui.');
            }
        } else {
            flash_err('Gagal memperbarui tahun ajaran: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: tahun_ajaran.php'); exit;
    }

    /* ---------- 4. Hapus tahun ajaran (blokir bila dipakai) ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "SELECT nama, semester FROM tahun_ajaran WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $ta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$ta) {
            flash_err('Tahun ajaran tidak ditemukan.');
        } else {
            $dipakai = 0;
            $q = mysqli_prepare($koneksi,
                "SELECT (SELECT COUNT(*) FROM kelas          WHERE tahun_ajaran_id = ?) +
                        (SELECT COUNT(*) FROM kelas_anggota  WHERE tahun_ajaran_id = ?) AS total");
            mysqli_stmt_bind_param($q, 'ii', $id, $id);
            mysqli_stmt_execute($q);
            $r = mysqli_fetch_assoc(mysqli_stmt_get_result($q));
            if ($r) { $dipakai = (int) $r['total']; }

            if ($dipakai > 0) {
                flash_err('Tahun ajaran <b>' . e($ta['nama']) . ' semester ' . e($ta['semester']) . '</b> tidak dapat dihapus karena masih dipakai <b>' . $dipakai . '</b> data kelas / penempatan siswa.');
            } elseif (mysqli_num_rows(mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 AND id = " . $id)) > 0) {
                flash_err('Tahun ajaran yang AKTIF tidak dapat dihapus. Aktifkan tahun ajaran lain terlebih dahulu.');
            } else {
                $del = mysqli_prepare($koneksi, "DELETE FROM tahun_ajaran WHERE id = ?");
                mysqli_stmt_bind_param($del, 'i', $id);
                if (mysqli_stmt_execute($del)) {
                    flash_ok('Tahun ajaran <b>' . e($ta['nama']) . ' semester ' . e($ta['semester']) . '</b> berhasil dihapus.');
                } else {
                    flash_err('Gagal menghapus tahun ajaran.');
                }
            }
        }
        header('Location: tahun_ajaran.php'); exit;
    }

    header('Location: tahun_ajaran.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_ta = array();
$res = mysqli_query($koneksi,
    "SELECT t.*,
            (SELECT COUNT(*) FROM kelas WHERE kelas.tahun_ajaran_id = t.id) AS jml_kelas
     FROM tahun_ajaran t
     ORDER BY t.nama DESC, FIELD(t.semester, 'Genap', 'Ganjil') ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_ta[] = $r; }

$aktif    = 'tahun';
$judul    = 'Tahun Ajaran';
$subjudul = 'Kelola periode ajaran - hanya satu yang aktif menjadi acuan kelas & penempatan siswa';
require_once '_header.php';
?>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="calendar-range" class="w-5 h-5 text-indigo-600"></i> Daftar Tahun Ajaran
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_ta); ?> periode</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-ta" type="text" placeholder="Cari tahun ajaran..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-indigo-400/60 transition-all" />
      </div>
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="plus" class="w-4 h-4"></i> Tambah Tahun Ajaran
      </button>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[640px]" id="tabel-ta">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tahun Ajaran</th>
          <th class="px-3 py-3 font-extrabold">Semester</th>
          <th class="px-3 py-3 font-extrabold">Jumlah Kelas</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_ta) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada tahun ajaran. Klik "Tambah Tahun Ajaran".</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_ta as $t): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $t['id']; ?>"
            data-nama="<?php echo e($t['nama']); ?>"
            data-semester="<?php echo e($t['semester']); ?>"
            data-aktif="<?php echo (int) $t['aktif']; ?>">
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($t['nama']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($t['semester']); ?>"><?php
            echo ($t['semester'] === 'Ganjil') ? badge_pill('Ganjil', 'indigo') : badge_pill('Genap', 'cyan');
          ?></td>
          <td class="px-3 py-3 font-semibold text-slate-600" data-nilai="<?php echo (int) $t['jml_kelas']; ?>"><?php echo (int) $t['jml_kelas']; ?> kelas</td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $t['aktif']; ?>"><?php
            echo ((int) $t['aktif'] === 1) ? badge_pill('Aktif', 'emerald') : badge_pill('Nonaktif', 'slate');
          ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <?php if ((int) $t['aktif'] !== 1): ?>
              <form method="POST" action="tahun_ajaran.php" onsubmit="return confirm('Jadikan tahun ajaran ini AKTIF? Tahun ajaran aktif lain akan dinonaktifkan.');">
                <input type="hidden" name="aksi" value="aktifkan">
                <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
                <button type="submit" title="Aktifkan tahun ajaran ini"
                        class="h-8 px-2.5 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 text-[11px] font-extrabold flex items-center gap-1 hover:bg-emerald-500/25 transition">
                  <i data-lucide="power" class="w-3.5 h-3.5"></i> Aktifkan
                </button>
              </form>
              <?php endif; ?>
              <button type="button" title="Edit tahun ajaran" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="tahun_ajaran.php" onsubmit="return confirm('Yakin hapus tahun ajaran ini? (diblokir otomatis bila masih dipakai kelas)');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
                <button type="submit" title="Hapus tahun ajaran" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL FORM TAHUN AJARAN ================= -->
<div id="modal-ta" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-ta')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="modal-ta-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="calendar-plus" class="w-4 h-4 text-indigo-600"></i> Tambah Tahun Ajaran
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-ta')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="tahun_ajaran.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="ta-aksi" value="tambah">
        <input type="hidden" name="id" id="ta-id" value="0">

        <div>
          <label class="lbl">Nama Tahun Ajaran *</label>
          <input type="text" name="nama" id="ta-nama" required class="inp" placeholder="mis. 2026/2027">
        </div>
        <div>
          <label class="lbl">Semester *</label>
          <select name="semester" id="ta-semester" class="inp">
            <option value="Ganjil">Ganjil</option>
            <option value="Genap">Genap</option>
          </select>
        </div>
        <label class="flex items-center gap-2.5 rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-3 cursor-pointer">
          <input type="checkbox" name="aktif" id="ta-aktif" class="w-4 h-4 accent-emerald-600">
          <span class="text-xs font-bold text-emerald-800">Jadikan AKTIF (menonaktifkan tahun ajaran aktif lain)</span>
        </label>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-ta')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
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
  tabel: '#tabel-ta',
  cari: '#cari-ta',
  kolomNoSort: [4],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('ta-aksi').value = 'tambah';
  document.getElementById('ta-id').value = '0';
  document.getElementById('modal-ta-judul').innerHTML = '<i data-lucide="calendar-plus" class="w-4 h-4 text-indigo-600"></i> Tambah Tahun Ajaran';
  document.getElementById('ta-nama').value = '';
  document.getElementById('ta-semester').value = 'Ganjil';
  document.getElementById('ta-aktif').checked = false;
  bukaModal('modal-ta');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('ta-aksi').value = 'edit';
  document.getElementById('ta-id').value = tr.dataset.id;
  document.getElementById('modal-ta-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Tahun Ajaran';
  document.getElementById('ta-nama').value = tr.dataset.nama;
  document.getElementById('ta-semester').value = tr.dataset.semester;
  document.getElementById('ta-aktif').checked = (tr.dataset.aktif === '1');
  bukaModal('modal-ta');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
