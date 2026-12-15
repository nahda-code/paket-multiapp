<?php
/* ============================================================
 * E-PRESENSI - admin/kelas.php
 * CRUD KELAS / ROMBEL + PENEMPATAN SISWA:
 *   - Tabel utama: nama, tingkat, tahun ajaran, wali kelas
 *     (JOIN admins), jumlah anggota, aksi (Kelola, Edit, Hapus)
 *   - Kelola (?kelas=ID): daftar anggota is_current + tombol
 *     "Keluarkan" (menonaktifkan keanggotaan & kelas_id siswa)
 *   - "Tempatkan Siswa": modal checkbox siswa aktif yang belum
 *     berada di kelas ini -> matikan keanggotaan lama, buat
 *     kelas_anggota baru is_current=1, perbarui users.kelas_id
 *   - Keanggotaan lama tidak dihapus (riwayat per tahun ajaran)
 * ============================================================ */
require_once '_init.php';

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- 1. Tambah kelas ---------- */
    if ($aksi === 'tambah') {
        $nama      = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $tingkat   = isset($_POST['tingkat']) ? trim($_POST['tingkat']) : '10';
        $ta_id     = (int) (isset($_POST['tahun_ajaran_id']) ? $_POST['tahun_ajaran_id'] : 0);
        $wali_id   = (int) (isset($_POST['wali_id']) ? $_POST['wali_id'] : 0);

        if ($nama === '' || $ta_id <= 0) {
            flash_err('Nama kelas dan tahun ajaran wajib diisi.');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE nama = ? AND tahun_ajaran_id = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $nama, $ta_id);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Kelas <b>' . e($nama) . '</b> sudah ada pada tahun ajaran tersebut.');
            } else {
                $waliNull = ($wali_id > 0) ? $wali_id : null;
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO kelas (tahun_ajaran_id, nama, tingkat, wali_id) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'issi', $ta_id, $nama, $tingkat, $waliNull);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Kelas <b>' . e($nama) . '</b> berhasil ditambahkan. Buka <b>Kelola</b> untuk menempatkan siswa.');
                } else {
                    flash_err('Gagal menyimpan kelas: ' . e(mysqli_stmt_error($ins)));
                }
            }
        }
        header('Location: kelas.php'); exit;
    }

    /* ---------- 2. Edit kelas ---------- */
    if ($aksi === 'edit') {
        $id        = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $nama      = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $tingkat   = isset($_POST['tingkat']) ? trim($_POST['tingkat']) : '10';
        $ta_id     = (int) (isset($_POST['tahun_ajaran_id']) ? $_POST['tahun_ajaran_id'] : 0);
        $wali_id   = (int) (isset($_POST['wali_id']) ? $_POST['wali_id'] : 0);

        if ($id <= 0 || $nama === '' || $ta_id <= 0) {
            flash_err('Data edit tidak lengkap.');
            header('Location: kelas.php'); exit;
        }

        $cek = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE nama = ? AND tahun_ajaran_id = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'sii', $nama, $ta_id, $id);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
            flash_err('Kelas <b>' . e($nama) . '</b> sudah ada pada tahun ajaran tersebut.');
            header('Location: kelas.php'); exit;
        }

        $waliNull = ($wali_id > 0) ? $wali_id : null;
        $upd = mysqli_prepare($koneksi,
            "UPDATE kelas SET nama = ?, tingkat = ?, tahun_ajaran_id = ?, wali_id = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'ssiii', $nama, $tingkat, $ta_id, $waliNull, $id);
        if (mysqli_stmt_execute($upd)) {
            flash_ok('Data kelas <b>' . e($nama) . '</b> berhasil diperbarui.');
        } else {
            flash_err('Gagal memperbarui kelas: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: kelas.php'); exit;
    }

    /* ---------- 3. Hapus kelas ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $stmt = mysqli_prepare($koneksi, "SELECT nama FROM kelas WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $kelas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$kelas) {
            flash_err('Kelas tidak ditemukan.');
        } else {
            /* Lepaskan anggota: keanggotaan kelas ini dimatikan,
               siswa yang kelas aktifnya kelas ini dikosongkan */
            mysqli_query($koneksi, "UPDATE kelas_anggota SET is_current = 0 WHERE kelas_id = " . $id);
            mysqli_query($koneksi, "UPDATE users SET kelas_id = NULL WHERE kelas_id = " . $id);
            $del = mysqli_prepare($koneksi, "DELETE FROM kelas WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Kelas <b>' . e($kelas['nama']) . '</b> berhasil dihapus. Seluruh anggotanya dilepas (riwayat penempatan tetap tersimpan).');
            } else {
                flash_err('Gagal menghapus kelas.');
            }
        }
        header('Location: kelas.php'); exit;
    }

    /* ---------- 4. Keluarkan siswa dari kelas ---------- */
    if ($aksi === 'keluarkan') {
        $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $user_id  = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);

        $stmt = mysqli_prepare($koneksi, "SELECT nama FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($kelas_id <= 0 || $user_id <= 0 || !$siswa) {
            flash_err('Data siswa / kelas tidak lengkap.');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE kelas_anggota SET is_current = 0 WHERE kelas_id = ? AND user_id = ? AND is_current = 1");
            mysqli_stmt_bind_param($upd, 'ii', $kelas_id, $user_id);
            mysqli_stmt_execute($upd);
            mysqli_query($koneksi, "UPDATE users SET kelas_id = NULL WHERE id = " . $user_id . " AND kelas_id = " . $kelas_id);
            flash_ok('Siswa <b>' . e($siswa['nama']) . '</b> dikeluarkan dari kelas. Riwayat keanggotaan tetap tersimpan.');
        }
        header('Location: kelas.php?kelas=' . $kelas_id); exit;
    }

    /* ---------- 5. Tempatkan siswa (bisa banyak sekaligus) ---------- */
    if ($aksi === 'tempatkan') {
        $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $pilihan  = isset($_POST['siswa']) && is_array($_POST['siswa']) ? $_POST['siswa'] : array();

        $stmt = mysqli_prepare($koneksi, "SELECT id, nama, tahun_ajaran_id FROM kelas WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $kelas_id);
        mysqli_stmt_execute($stmt);
        $kelas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$kelas || count($pilihan) === 0) {
            flash_err('Pilih minimal satu siswa untuk ditempatkan.');
            header('Location: kelas.php'); exit;
        }

        $ta_id = (int) $kelas['tahun_ajaran_id'];
        $berhasil = 0;
        foreach ($pilihan as $uid) {
            $uid = (int) $uid;
            if ($uid <= 0) { continue; }
            /* Matikan keanggotaan is_current lama siswa ini */
            mysqli_query($koneksi, "UPDATE kelas_anggota SET is_current = 0 WHERE user_id = " . $uid . " AND is_current = 1");
            /* Buat / aktifkan keanggotaan di kelas baru */
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
                 VALUES (?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE is_current = 1, tahun_ajaran_id = VALUES(tahun_ajaran_id)");
            mysqli_stmt_bind_param($ins, 'iii', $kelas_id, $uid, $ta_id);
            mysqli_stmt_execute($ins);
            /* Selaraskan kelas aktif pada data warga */
            mysqli_query($koneksi, "UPDATE users SET kelas_id = " . $kelas_id . " WHERE id = " . $uid);
            $berhasil++;
        }
        flash_ok('<b>' . $berhasil . '</b> siswa berhasil ditempatkan ke kelas <b>' . e($kelas['nama']) . '</b>.');
        header('Location: kelas.php?kelas=' . $kelas_id); exit;
    }

    header('Location: kelas.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_ta = array();
$res = mysqli_query($koneksi, "SELECT id, nama, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, nama DESC, FIELD(semester, 'Genap', 'Ganjil') ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_ta[] = $r; }

$daftar_guru = array();
$res = mysqli_query($koneksi,
    "SELECT id, nama, role FROM admins WHERE role IN ('guru', 'admin', 'kurikulum') ORDER BY nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_guru[] = $r; }

$daftar_kelas = array();
$res = mysqli_query($koneksi,
    "SELECT k.*,
            t.nama AS ta_nama, t.semester AS ta_semester, t.aktif AS ta_aktif,
            a.nama AS wali_nama,
            (SELECT COUNT(*) FROM kelas_anggota ka WHERE ka.kelas_id = k.id AND ka.is_current = 1) AS jml_anggota
     FROM kelas k
     JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
     LEFT JOIN admins a ON a.id = k.wali_id
     ORDER BY t.aktif DESC, k.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }

/* ---------- Mode KELOLA (?kelas=ID) ---------- */
$kelola_id   = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$kelas_dipilih = null;
$anggota     = array();
$kandidat    = array();

if ($kelola_id > 0) {
    foreach ($daftar_kelas as $k) {
        if ((int) $k['id'] === $kelola_id) { $kelas_dipilih = $k; break; }
    }

    if ($kelas_dipilih) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.foto
             FROM kelas_anggota ka
             JOIN users u ON u.id = ka.user_id
             WHERE ka.kelas_id = ? AND ka.is_current = 1
             ORDER BY u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'i', $kelola_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) { $anggota[] = $r; }

        /* Siswa aktif yang belum berada di kelas ini */
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, k2.nama AS kelas_sekarang
             FROM users u
             LEFT JOIN kelas k2 ON k2.id = u.kelas_id
             WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
               AND u.id NOT IN (SELECT user_id FROM kelas_anggota WHERE kelas_id = ? AND is_current = 1)
             ORDER BY u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'i', $kelola_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) { $kandidat[] = $r; }
    }
}

function inisial_siswa($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $a = isset($bagian[0]) ? mb_substr($bagian[0], 0, 1) : '?';
    $b = isset($bagian[1]) ? mb_substr($bagian[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
}

if ($kelas_dipilih) {
    $aktif    = 'kelas';
    $judul    = 'Kelola Kelas: ' . $kelas_dipilih['nama'];
    $subjudul = 'Penempatan & pelepasan siswa pada kelas ini - ' . $kelas_dipilih['ta_nama'] . ' semester ' . $kelas_dipilih['ta_semester'];
    require_once '_header.php';
?>

<!-- ---------- TAMPILAN KELOLA KELAS ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="school" class="w-5 h-5 text-cyan-600"></i> Anggota Kelas <?php echo e($kelas_dipilih['nama']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($anggota); ?> siswa</span>
      <?php echo ((int) $kelas_dipilih['ta_aktif'] === 1) ? badge_pill('Tahun Ajaran Aktif', 'emerald') : badge_pill('Tahun Ajaran Lalu', 'slate'); ?>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <a href="kelas.php" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
        <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Semua Kelas
      </a>
      <button type="button" onclick="bukaModal('modal-tempatkan')" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Tempatkan Siswa
      </button>
    </div>
  </div>

  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Wali Kelas</p>
      <p class="text-sm font-extrabold text-slate-800 mt-0.5"><?php echo ($kelas_dipilih['wali_nama'] !== null && $kelas_dipilih['wali_nama'] !== '') ? e($kelas_dipilih['wali_nama']) : '- belum ada -'; ?></p>
    </div>
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Tingkat</p>
      <p class="text-sm font-extrabold text-slate-800 mt-0.5"><?php echo e($kelas_dipilih['tingkat']); ?></p>
    </div>
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Tahun Ajaran</p>
      <p class="text-sm font-extrabold text-slate-800 mt-0.5"><?php echo e($kelas_dipilih['ta_nama']) . ' - ' . e($kelas_dipilih['ta_semester']); ?></p>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[560px]" id="tabel-anggota">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Identitas (NISN)</th>
          <th class="px-3 py-3 font-extrabold">JK</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($anggota) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Belum ada siswa di kelas ini. Klik "Tempatkan Siswa".</td></tr>
        <?php endif; ?>
        <?php foreach ($anggota as $s): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3">
            <div class="flex items-center gap-3">
              <?php if ($s['foto']): ?>
              <img src="../<?php echo e($s['foto']); ?>" alt="foto" class="w-9 h-9 rounded-full object-cover ring-2 ring-white shadow">
              <?php else: ?>
              <span class="w-9 h-9 rounded-full flex items-center justify-center text-[11px] font-extrabold text-white shadow" style="background: linear-gradient(180deg, #22d3ee, #0891b2);"><?php echo e(inisial_siswa($s['nama'])); ?></span>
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
          <td class="px-3 py-3">
            <div class="flex items-center justify-end">
              <form method="POST" action="kelas.php" onsubmit="return confirm('Keluarkan <?php echo e($s['nama']); ?> dari kelas ini?');">
                <input type="hidden" name="aksi" value="keluarkan">
                <input type="hidden" name="kelas_id" value="<?php echo (int) $kelas_dipilih['id']; ?>">
                <input type="hidden" name="user_id" value="<?php echo (int) $s['id']; ?>">
                <button type="submit" title="Keluarkan dari kelas"
                        class="h-8 px-2.5 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[11px] font-extrabold flex items-center gap-1 hover:bg-rose-500/25 transition">
                  <i data-lucide="log-out" class="w-3.5 h-3.5"></i> Keluarkan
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

<!-- ================= MODAL TEMPATKAN SISWA ================= -->
<div id="modal-tempatkan" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-tempatkan')">
  <div class="modal-kartu !max-w-xl">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-plus" class="w-4 h-4 text-cyan-600"></i> Tempatkan Siswa ke <?php echo e($kelas_dipilih['nama']); ?>
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-tempatkan')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="kelas.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tempatkan">
        <input type="hidden" name="kelas_id" value="<?php echo (int) $kelas_dipilih['id']; ?>">

        <?php if (count($kandidat) === 0): ?>
        <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-6 text-center">
          <i data-lucide="check-circle-2" class="w-7 h-7 text-emerald-600 mx-auto"></i>
          <p class="text-xs font-bold text-emerald-700 mt-2">Semua siswa aktif sudah berada di kelas ini.</p>
        </div>
        <?php else: ?>
        <div class="flex items-center justify-between gap-2">
          <p class="text-[11px] font-bold text-slate-500">Centang siswa yang akan ditempatkan (siswa aktif di luar kelas ini):</p>
          <button type="button" onclick="pilihSemuaKandidat()" class="text-[11px] font-extrabold text-cyan-700 hover:text-cyan-800">Pilih semua</button>
        </div>
        <div class="max-h-72 overflow-y-auto space-y-1.5 rounded-xl border border-slate-200 bg-slate-50/60 p-2">
          <?php foreach ($kandidat as $c): ?>
          <label class="flex items-center gap-3 rounded-lg bg-white border border-slate-100 px-3 py-2 cursor-pointer hover:border-cyan-300 transition">
            <input type="checkbox" name="siswa[]" value="<?php echo (int) $c['id']; ?>" class="chk-kandidat w-4 h-4 accent-cyan-600">
            <span class="flex-1 min-w-0">
              <span class="block text-xs font-extrabold text-slate-800 truncate"><?php echo e($c['nama']); ?></span>
              <span class="block text-[10px] text-slate-400 font-semibold">
                <?php echo e((string) $c['identitas'] !== '' ? $c['identitas'] : 'tanpa NISN'); ?>
                <?php if ($c['kelas_sekarang'] !== null && $c['kelas_sekarang'] !== ''): ?>
                &bull; saat ini di <?php echo e($c['kelas_sekarang']); ?>
                <?php endif; ?>
              </span>
            </span>
          </label>
          <?php endforeach; ?>
        </div>
        <p class="text-[10px] text-slate-400">Penempatan otomatis menonaktifkan keanggotaan kelas lama siswa (riwayat tetap tersimpan) dan memperbarui kelas aktif pada data warga.</p>
        <?php endif; ?>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-tempatkan')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" <?php echo count($kandidat) === 0 ? 'disabled' : ''; ?> class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="check" class="w-4 h-4"></i> Tempatkan Terpilih
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-anggota',
  kolomNoSort: [3],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

function pilihSemuaKandidat() {
  document.querySelectorAll('.chk-kandidat').forEach(function (c) { c.checked = true; });
}
</script>

<?php require_once '_footer.php'; ?>
<?php
exit; /* Selesai: tampilan kelola berbeda dari daftar utama */
}

/* ============================================================
 * TAMPILAN UTAMA: DAFTAR KELAS
 * ============================================================ */
$aktif    = 'kelas';
$judul    = 'Kelas & Rombel';
$subjudul = 'Kelola rombongan belajar per tahun ajaran beserta wali kelas & anggotanya';
require_once '_header.php';
?>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="school" class="w-5 h-5 text-cyan-600"></i> Daftar Kelas
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_kelas); ?> kelas</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-kelas" type="text" placeholder="Cari nama / wali / tahun..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
      </div>
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="plus" class="w-4 h-4"></i> Tambah Kelas
      </button>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[820px]" id="tabel-kelas">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Tingkat</th>
          <th class="px-3 py-3 font-extrabold">Tahun Ajaran</th>
          <th class="px-3 py-3 font-extrabold">Wali Kelas</th>
          <th class="px-3 py-3 font-extrabold">Anggota</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_kelas) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada kelas. Klik "Tambah Kelas".</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_kelas as $k): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $k['id']; ?>"
            data-nama="<?php echo e($k['nama']); ?>"
            data-tingkat="<?php echo e($k['tingkat']); ?>"
            data-ta="<?php echo (int) $k['tahun_ajaran_id']; ?>"
            data-wali="<?php echo (int) $k['wali_id']; ?>">
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800"><?php echo e($k['nama']); ?></p>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($k['tingkat']); ?>"><?php echo badge_pill('Tingkat ' . $k['tingkat'], 'cyan'); ?></td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600 whitespace-nowrap">
            <?php echo e($k['ta_nama'] . ' - ' . $k['ta_semester']); ?>
            <?php echo ((int) $k['ta_aktif'] === 1) ? badge_pill('Aktif', 'emerald') : ''; ?>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo ($k['wali_nama'] !== null && $k['wali_nama'] !== '') ? e($k['wali_nama']) : '-'; ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $k['jml_anggota']; ?>">
            <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo (int) $k['jml_anggota']; ?> siswa</span>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <a href="kelas.php?kelas=<?php echo (int) $k['id']; ?>" title="Kelola anggota kelas"
                 class="h-8 px-2.5 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-700 text-[11px] font-extrabold flex items-center gap-1 hover:bg-cyan-500/25 transition">
                <i data-lucide="users" class="w-3.5 h-3.5"></i> Kelola
              </a>
              <button type="button" title="Edit kelas" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="kelas.php" onsubmit="return confirm('Yakin hapus kelas ini? Seluruh anggota akan dilepas dari kelas.');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $k['id']; ?>">
                <button type="submit" title="Hapus kelas" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL FORM KELAS (tambah/edit) ================= -->
<div id="modal-kelas" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-kelas')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 id="modal-kelas-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="school" class="w-4 h-4 text-cyan-600"></i> Tambah Kelas
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-kelas')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="kelas.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="kelas-aksi" value="tambah">
        <input type="hidden" name="id" id="kelas-id" value="0">

        <div>
          <label class="lbl">Nama Kelas *</label>
          <input type="text" name="nama" id="kelas-nama" required class="inp" placeholder="mis. X RPL 1">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="lbl">Tingkat *</label>
            <select name="tingkat" id="kelas-tingkat" class="inp">
              <option value="10">10</option>
              <option value="11">11</option>
              <option value="12">12</option>
              <option value="13">13</option>
            </select>
          </div>
          <div>
            <label class="lbl">Tahun Ajaran *</label>
            <select name="tahun_ajaran_id" id="kelas-ta" class="inp" required>
              <?php foreach ($daftar_ta as $t): ?>
              <option value="<?php echo (int) $t['id']; ?>"><?php echo e($t['nama'] . ' - ' . $t['semester']); ?><?php echo ((int) $t['aktif'] === 1) ? ' (aktif)' : ''; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <label class="lbl">Wali Kelas</label>
          <select name="wali_id" id="kelas-wali" class="inp">
            <option value="0">- belum ditentukan -</option>
            <?php foreach ($daftar_guru as $g): ?>
            <option value="<?php echo (int) $g['id']; ?>"><?php echo e($g['nama']); ?> (<?php echo e(label_peran($g['role'])); ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-kelas')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Kelas
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-kelas',
  cari: '#cari-kelas',
  kolomNoSort: [5],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('kelas-aksi').value = 'tambah';
  document.getElementById('kelas-id').value = '0';
  document.getElementById('modal-kelas-judul').innerHTML = '<i data-lucide="school" class="w-4 h-4 text-cyan-600"></i> Tambah Kelas';
  document.getElementById('kelas-nama').value = '';
  document.getElementById('kelas-tingkat').value = '10';
  document.getElementById('kelas-wali').value = '0';
  bukaModal('modal-kelas');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('kelas-aksi').value = 'edit';
  document.getElementById('kelas-id').value = tr.dataset.id;
  document.getElementById('modal-kelas-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Kelas: ' + tr.dataset.nama;
  document.getElementById('kelas-nama').value = tr.dataset.nama;
  document.getElementById('kelas-tingkat').value = tr.dataset.tingkat;
  document.getElementById('kelas-ta').value = tr.dataset.ta;
  document.getElementById('kelas-wali').value = tr.dataset.wali || '0';
  bukaModal('modal-kelas');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
