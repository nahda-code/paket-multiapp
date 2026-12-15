<?php
/* ============================================================
 * E-PRESENSI - admin/akun_admin.php
 * AKUN STAF SISTEM (tabel admins)  (peran: admin saja)
 * ------------------------------------------------------------
 * Tempat PEMBUATAN & PENGEEDITAN akun login staf sistem yang
 * masuk ke admin semua aplikasi: admin, kesiswaan, piket,
 * kurikulum, pustakawan, sarpras, kabeng, toolman, bk, uks, guru.
 *
 * PEMISAHAN PENGGUNA (kebijakan sekolah):
 *   - Siswa      -> menu Data Siswa        (tabel users, jenis Siswa)
 *   - Guru       -> menu Data Guru         (tabel users, jenis Guru)
 *   - Staf/Waka  -> menu Staf & Waka       (tabel users, jenis Staf)
 *   - STAF SISTEM-> menu ini               (tabel admins)
 *   - Orang Tua  -> menu Akun Orang Tua    (tabel wali)
 *
 * Aturan keamanan:
 *   - Password disimpan bcrypt (password_hash).
 *   - Tidak boleh menghapus akun sendiri / akun admin terakhir.
 *   - Username unik; kode kartu login unik antar akun staf.
 *
 * LOGIN SCAN KARTU:
 *   Kolom "Kode Kartu Login" menghubungkan kartu fisik pegawai
 *   (barcode Code128: GUR-xxxx / STF-xxxx / NIP) ke akun ini.
 *   Menembak kartu di halaman login aplikasi mana pun langsung
 *   masuk dengan akun ini (peran tetap menentukan aplikasi yang
 *   boleh dibuka). Kosongkan untuk menonaktifkan kartu.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin'))) {
    flash_err('Menu Akun Staf Sistem hanya untuk <b>Administrator</b>.');
    header('Location: dashboard.php');
    exit;
}

/* Daftar peran sistem (label + urutan tampil) */
function daftar_peran_sistem() {
    return array(
        'admin'      => 'Administrator',
        'kesiswaan'  => 'Admin Kesiswaan (Presensi)',
        'piket'      => 'Guru Piket (Presensi)',
        'kurikulum'  => 'Waka Kurikulum (SIAKAD)',
        'guru'       => 'Guru (SIAKAD / Wali Kelas)',
        'pustakawan' => 'Pustakawan (Perpustakaan)',
        'sarpras'    => 'Waka Sarpras (Sarpras)',
        'kabeng'     => 'Kabeng Lab (Sarpras)',
        'toolman'    => 'Toolman Lab (Sarpras)',
        'bk'         => 'Guru BK (BK-UKS)',
        'uks'        => 'Petugas UKS (BK-UKS)',
    );
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $PERAN_SAH = array_keys(daftar_peran_sistem());

    /* ---------- 1. Tambah akun (pilih nama dari Data Guru / Staf & Waka) ---------- */
    if ($aksi === 'tambah') {
        $warga_id   = (int) (isset($_POST['warga_id']) ? $_POST['warga_id'] : 0);
        $username   = isset($_POST['username']) ? strtolower(trim($_POST['username'])) : '';
        $role       = isset($_POST['role']) ? trim($_POST['role']) : 'guru';
        $no_wa      = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
        $password   = isset($_POST['password']) ? trim($_POST['password']) : '';
        $kode_kartu = trim((string) (isset($_POST['kode_kartu']) ? $_POST['kode_kartu'] : ''));

        /* Nama diambil LANGSUNG dari data warga (bukan ketikan bebas) */
        $warga = null;
        if ($warga_id > 0) {
            $qW = mysqli_prepare($koneksi, "SELECT nama, no_wa FROM users WHERE id = ? AND jenis IN ('Guru','Staf') LIMIT 1");
            mysqli_stmt_bind_param($qW, 'i', $warga_id);
            mysqli_stmt_execute($qW);
            $warga = mysqli_fetch_assoc(mysqli_stmt_get_result($qW));
        }

        if ($warga_id <= 0 || !$warga) {
            flash_err('Pilih dulu <b>nama dari Data Guru / Staf &amp; Waka</b>. Kalau orangnya belum terdaftar, tambahkan di menu <b>Data Guru</b> atau <b>Staf &amp; Waka</b>.');
        } elseif ($username === '' || $password === '') {
            flash_err('Username dan password wajib diisi.');
        } elseif (!in_array($role, $PERAN_SAH, true)) {
            flash_err('Peran tidak dikenali.');
        } elseif (kartu_staf_terpakai($kode_kartu, 0)) {
            flash_err('Kode kartu <b>' . e($kode_kartu) . '</b> sudah dipakai akun staf lain.');
        } else {
            $nama = $warga['nama'];
            if ($no_wa === '' && (string) $warga['no_wa'] !== '') { $no_wa = (string) $warga['no_wa']; }

            $cek = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE username = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $username);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Username <b>' . e($username) . '</b> sudah dipakai akun lain.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $waNull    = ($no_wa !== '') ? $no_wa : null;
                $kartuNull = ($kode_kartu !== '') ? $kode_kartu : null;
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO admins (username, password, nama, role, no_wa, kode_kartu) VALUES (?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'ssssss', $username, $hash, $nama, $role, $waNull, $kartuNull);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Akun staf sistem <b>' . e($username) . '</b> atas nama <b>' . e($nama) . '</b> (' . e(label_peran($role)) . ') berhasil dibuat.');
                } else {
                    flash_err('Gagal membuat akun: ' . e(mysqli_stmt_error($ins)));
                }
            }
        }
        header('Location: akun_admin.php'); exit;
    }

    /* ---------- 2. Edit akun ---------- */
    if ($aksi === 'edit') {
        $id         = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $username   = isset($_POST['username']) ? strtolower(trim($_POST['username'])) : '';
        $nama       = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $role       = isset($_POST['role']) ? trim($_POST['role']) : 'guru';
        $no_wa      = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
        $password   = isset($_POST['password']) ? trim($_POST['password']) : '';
        $kode_kartu = trim((string) (isset($_POST['kode_kartu']) ? $_POST['kode_kartu'] : ''));

        if ($id <= 0 || $username === '' || $nama === '') {
            flash_err('Data edit tidak lengkap.');
            header('Location: akun_admin.php'); exit;
        }
        if (!in_array($role, $PERAN_SAH, true)) {
            flash_err('Peran tidak dikenali.');
            header('Location: akun_admin.php'); exit;
        }

        /* Perisai akun terakhir: tidak boleh menurunkan peran admin terakhir */
        if ($admin_role === 'admin') {
            $qJml = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM admins WHERE role = 'admin'");
            $jmlAdmin = ($qJml) ? (int) mysqli_fetch_assoc($qJml)['c'] : 1;
            $qLama = mysqli_prepare($koneksi, "SELECT role FROM admins WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($qLama, 'i', $id);
            mysqli_stmt_execute($qLama);
            $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($qLama));
            if ($lama && $lama['role'] === 'admin' && $jmlAdmin <= 1 && $role !== 'admin') {
                flash_err('Tidak boleh mengubah peran <b>Administrator terakhir</b>. Buat akun admin lain dulu.');
                header('Location: akun_admin.php'); exit;
            }
        }

        /* username unik */
        $cek = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE username = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'si', $username, $id);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
            flash_err('Username <b>' . e($username) . '</b> sudah dipakai akun lain.');
            header('Location: akun_admin.php'); exit;
        }

        /* kode kartu login unik antar akun staf */
        if (kartu_staf_terpakai($kode_kartu, $id)) {
            flash_err('Kode kartu <b>' . e($kode_kartu) . '</b> sudah dipakai akun staf lain.');
            header('Location: akun_admin.php'); exit;
        }

        $waNull    = ($no_wa !== '') ? $no_wa : null;
        $kartuNull = ($kode_kartu !== '') ? $kode_kartu : null;
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upd = mysqli_prepare($koneksi,
                "UPDATE admins SET username = ?, password = ?, nama = ?, role = ?, no_wa = ?, kode_kartu = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ssssssi', $username, $hash, $nama, $role, $waNull, $kartuNull, $id);
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE admins SET username = ?, nama = ?, role = ?, no_wa = ?, kode_kartu = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'sssssi', $username, $nama, $role, $waNull, $kartuNull, $id);
        }

        if (mysqli_stmt_execute($upd)) {
            flash_ok('Akun <b>' . e($username) . '</b> berhasil diperbarui.');
        } else {
            flash_err('Gagal memperbarui akun: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: akun_admin.php'); exit;
    }

    /* ---------- 3. Hapus akun ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);

        if ($id === $admin_id) {
            flash_err('Tidak bisa menghapus akun yang sedang dipakai login.');
            header('Location: akun_admin.php'); exit;
        }

        $q = mysqli_prepare($koneksi, "SELECT nama, role FROM admins WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$lama) {
            flash_err('Akun tidak ditemukan.');
        } elseif ($lama['role'] === 'admin') {
            $qJml = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM admins WHERE role = 'admin'");
            $jmlAdmin = ($qJml) ? (int) mysqli_fetch_assoc($qJml)['c'] : 1;
            if ($jmlAdmin <= 1) {
                flash_err('Tidak boleh menghapus <b>Administrator terakhir</b>.');
                header('Location: akun_admin.php'); exit;
            }
            hapus_admin($id);
            flash_ok('Akun Administrator <b>' . e($lama['nama']) . '</b> dihapus.');
        } else {
            hapus_admin($id);
            flash_ok('Akun <b>' . e($lama['nama']) . '</b> (' . e(label_peran($lama['role'])) . ') dihapus.');
        }
        header('Location: akun_admin.php'); exit;
    }

    header('Location: akun_admin.php'); exit;
}

/* Hapus akun + penugasan wali kelas yang menunjuknya */
function hapus_admin($id) {
    global $koneksi;
    mysqli_query($koneksi, "UPDATE kelas SET wali_id = NULL WHERE wali_id = " . (int) $id);
    $del = mysqli_prepare($koneksi, "DELETE FROM admins WHERE id = ?");
    mysqli_stmt_bind_param($del, 'i', $id);
    return mysqli_stmt_execute($del);
}

/* Kartu staf sudah dipakai akun lain? ($id = akun yang sedang
   diedit, boleh 0 saat tambah). Kosong selalu dianggap bebas. */
function kartu_staf_terpakai($kode, $id) {
    global $koneksi;
    $kode = trim((string) $kode);
    if ($kode === '') { return false; }
    $cek = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE kode_kartu = ? AND id <> ? LIMIT 1");
    mysqli_stmt_bind_param($cek, 'si', $kode, $id);
    mysqli_stmt_execute($cek);
    return (bool) mysqli_fetch_assoc(mysqli_stmt_get_result($cek));
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_akun = array();
$res = mysqli_query($koneksi,
    "SELECT id, username, nama, role, no_wa, kode_kartu,
            (SELECT COUNT(*) FROM kelas k WHERE k.wali_id = admins.id) AS jml_wali_kelas
     FROM admins
     ORDER BY FIELD(role, 'admin','kesiswaan','kurikulum','sarpras','pustakawan','bk','uks','guru','piket','kabeng','toolman'), nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_akun[] = $r; }

$PERAN_LIST = daftar_peran_sistem();

/* Daftar warga (Guru & Staf) untuk dipilih saat menambah akun baru */
$daftar_warga_akun = array();
$resW = mysqli_query($koneksi,
    "SELECT id, jenis, nama, identitas, kode_kartu, no_wa
     FROM users
     WHERE jenis IN ('Guru','Staf')
     ORDER BY FIELD(jenis, 'Guru', 'Staf'), nama ASC");
if ($resW) { while ($rW = mysqli_fetch_assoc($resW)) { $daftar_warga_akun[] = $rW; } }

function badge_peran_sistem($role) {
    $peta = array(
        'admin'      => 'rose',
        'kesiswaan'  => 'indigo',
        'kurikulum'  => 'violet',
        'sarpras'    => 'cyan',
        'pustakawan' => 'amber',
        'bk'         => 'fuchsia',
        'uks'        => 'emerald',
        'guru'       => 'sky',
        'piket'      => 'slate',
        'kabeng'     => 'slate',
        'toolman'    => 'slate',
    );
    return badge_pill(label_peran($role), isset($peta[$role]) ? $peta[$role] : 'slate');
}

$aktif    = 'akunadmin';
$judul    = 'Akun Staf Sistem';
$subjudul = 'Pembuatan & pengeditan akun login staf/waka yang masuk ke admin aplikasi (terpisah dari siswa, guru, dan orang tua)';
require_once '_header.php';
?>

<!-- Info pemisahan pengguna -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex items-start gap-3 border border-sky-200/70 bg-sky-50/60">
  <span class="w-9 h-9 rounded-xl bg-sky-500/10 border border-sky-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="shield-user" class="w-4.5 h-4.5 text-sky-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b class="text-slate-800">Tempat mengelola setiap jenis pengguna kini TERPISAH:</b>
    siswa &rarr; menu <b>Data Siswa</b>, guru &rarr; menu <b>Data Guru</b>, staf/waka non-admin &rarr; menu <b>Staf &amp; Waka</b>,
    akun login staf sistem &rarr; <b>halaman ini</b>, dan orang tua &rarr; menu <b>Akun Orang Tua</b>.
    Akun di halaman ini dipakai untuk <b>login admin semua aplikasi</b> (presensi, siakad, perpustakaan, sarpras, BK-UKS, lapor kejadian).
    Saat <b>Tambah Akun</b>, nama dipilih langsung dari <b>Data Guru / Staf &amp; Waka</b> lalu tinggal memilih perannya.
    Membuat guru di menu <b>Data Guru</b> (dengan username &amp; password) juga <b>otomatis membuat akun sistem peran Guru</b> - tanpa perlu diatur di sini.
    Isi kolom <b>Kode Kartu Login</b> (boleh menembak kartu langsung) agar akun ini bisa masuk lewat <b>scan kartu</b> di halaman login.
  </div>
</div>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="users-round" class="w-5 h-5 text-amber-600"></i> Daftar Akun Staf Sistem
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_akun); ?> akun</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Tambah Akun
      </button>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-akun" type="text" placeholder="Cari username / nama..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-amber-400/60 transition-all" />
      </div>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[900px]" id="tabel-akun">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Username</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Peran</th>
          <th class="px-3 py-3 font-extrabold">Kode Kartu Login</th>
          <th class="px-3 py-3 font-extrabold">No WA</th>
          <th class="px-3 py-3 font-extrabold">Catatan</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_akun) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada akun.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_akun as $a): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $a['id']; ?>"
            data-username="<?php echo e($a['username']); ?>"
            data-nama="<?php echo e($a['nama']); ?>"
            data-role="<?php echo e($a['role']); ?>"
            data-wa="<?php echo e((string) $a['no_wa']); ?>"
            data-kartu="<?php echo e((string) $a['kode_kartu']); ?>">
          <td class="px-3 py-3 font-extrabold text-slate-800" data-nilai="<?php echo e($a['username']); ?>"><?php echo e($a['username']); ?></td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo e($a['nama']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($a['role']); ?>"><?php echo badge_peran_sistem($a['role']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $a['kode_kartu']); ?>">
            <?php if ((string) $a['kode_kartu'] !== ''): ?>
            <span class="inline-flex items-center gap-1.5 text-xs font-extrabold font-mono text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-2 py-1">
              <i data-lucide="scan-line" class="w-3.5 h-3.5"></i> <?php echo e($a['kode_kartu']); ?>
            </span>
            <?php else: ?>
            <span class="text-[11px] text-slate-300 font-bold">belum diatur</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 text-xs text-slate-600" data-nilai="<?php echo e((string) $a['no_wa']); ?>"><?php echo e((string) $a['no_wa'] !== '' ? $a['no_wa'] : '-'); ?></td>
          <td class="px-3 py-3 text-[11px] font-semibold text-slate-500">
            <?php if ((int) $a['id'] === $admin_id): ?>
            <span class="text-amber-600 font-bold">akun Anda</span>
            <?php elseif ((int) $a['jml_wali_kelas'] > 0): ?>
            <span class="text-violet-600 font-bold">wali kelas <?php echo (int) $a['jml_wali_kelas']; ?> rombel</span>
            <?php else: ?>
            -
            <?php endif; ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Edit akun" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <?php if ((int) $a['id'] !== $admin_id): ?>
              <form method="POST" action="akun_admin.php" onsubmit="return confirm('Yakin hapus akun ini? Wali kelas yang dipegangnya akan dilepas.');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
                <button type="submit" title="Hapus akun" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                  <i data-lucide="trash-2" class="w-4 h-4"></i>
                </button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL FORM AKUN (tambah/edit) ================= -->
<div id="modal-akun" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-akun')">
  <div class="modal-kartu !max-w-md">
    <div class="modal-kepala">
      <h3 id="modal-akun-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-plus" class="w-4 h-4 text-amber-600"></i> Tambah Akun Staf Sistem
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-akun')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="akun_admin.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="akun-aksi" value="tambah">
        <input type="hidden" name="id" id="akun-id" value="0">

        <div id="baris-pilih-warga">
          <label class="lbl">Pilih Nama dari Data Guru / Staf *</label>
          <select name="warga_id" id="akun-warga" class="inp">
            <option value="">- pilih nama warga sekolah -</option>
            <?php foreach (array('Guru' => 'Data Guru', 'Staf' => 'Staf & Waka') as $jenisGrup => $labelGrup): ?>
            <optgroup label="<?php echo e($labelGrup); ?>">
              <?php foreach ($daftar_warga_akun as $w): if ($w['jenis'] !== $jenisGrup) { continue; } ?>
              <option value="<?php echo (int) $w['id']; ?>"
                      data-nama="<?php echo e($w['nama']); ?>"
                      data-usul="<?php echo e((string) $w['identitas'] !== '' ? $w['identitas'] : $w['kode_kartu']); ?>"
                      data-wa="<?php echo e((string) $w['no_wa']); ?>"
                      data-jenis="<?php echo e($w['jenis']); ?>">
                <?php echo e($w['nama']); ?><?php echo (string) $w['identitas'] !== '' ? ' - NIP ' . e($w['identitas']) : ''; ?>
              </option>
              <?php endforeach; ?>
            </optgroup>
            <?php endforeach; ?>
          </select>
          <p class="text-[10px] text-slate-400 mt-1">Orangnya belum terdaftar? Tambahkan dulu di menu <b>Data Guru</b> atau <b>Staf &amp; Waka</b>, lalu kembali ke sini.</p>
        </div>
        <div>
          <label class="lbl">Username *</label>
          <input type="text" name="username" id="akun-username" required class="inp lowercase" placeholder="terisi otomatis dari NIP / kode">
        </div>
        <div>
          <label class="lbl">Nama Lengkap *</label>
          <input type="text" name="nama" id="akun-nama" required readonly class="inp bg-slate-50" placeholder="terisi otomatis dari pilihan">
        </div>
        <div>
          <label class="lbl">Peran Sistem *</label>
          <select name="role" id="akun-role" required class="inp">
            <?php foreach ($PERAN_LIST as $kunci => $label): ?>
            <option value="<?php echo e($kunci); ?>"><?php echo e($label); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="text-[10px] text-slate-400 mt-1">Pilih perannya setelah nama dipilih. Untuk guru, peran otomatis <b>Guru</b> (boleh diubah). Peran menentukan aplikasi apa saja yang bisa dibuka.</p>
        </div>
        <div>
          <label class="lbl">No. WhatsApp</label>
          <input type="text" name="no_wa" id="akun-wa" class="inp" placeholder="08xxxxxxxxxx (untuk WA notifikasi)">
        </div>
        <div>
          <label class="lbl">Kode Kartu Login <span class="text-slate-300 normal-case tracking-normal">(opsional)</span></label>
          <div class="flex gap-2">
            <div class="relative flex-1">
              <i data-lucide="scan-line" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-emerald-500"></i>
              <input type="text" name="kode_kartu" id="akun-kartu" class="inp pl-10 font-mono" placeholder="GUR-0001 / NIP - kosongkan bila tanpa kartu">
            </div>
            <button type="button" title="Tembak kartu dengan alat scan" onclick="document.getElementById('akun-kartu').focus()"
                    class="w-11 h-11 rounded-xl bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition shrink-0">
              <i data-lucide="scan-line" class="w-4.5 h-4.5 w-5 h-5"></i>
            </button>
          </div>
          <p class="text-[10px] text-slate-400 mt-1">Kartu fisik pegawai untuk <b>login scan</b> di semua aplikasi. Boleh diisi langsung dengan menembak kartu (alat scan keyboard + Enter), NIP, atau kode GUR/STF miliknya.</p>
        </div>
        <div>
          <label class="lbl">Password <span id="akun-pass-hint" class="text-rose-500">*</span></label>
          <input type="text" name="password" id="akun-password" class="inp" placeholder="min. 6 karakter">
          <p class="text-[10px] text-slate-400 mt-1" id="akun-pass-teks">Saat menambah akun baru password wajib. Saat mengedit: <b>kosongkan</b> bila password tidak diubah.</p>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-akun')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Akun
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-akun',
  cari: '#cari-akun',
  kolomNoSort: [5, 6],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('akun-aksi').value = 'tambah';
  document.getElementById('akun-id').value = '0';
  document.getElementById('modal-akun-judul').innerHTML = '<i data-lucide="user-plus" class="w-4 h-4 text-amber-600"></i> Tambah Akun Staf Sistem';
  ['akun-username', 'akun-nama', 'akun-wa', 'akun-password', 'akun-kartu'].forEach(function (id) {
    document.getElementById(id).value = '';
  });
  document.getElementById('akun-warga').value = '';
  document.getElementById('akun-role').value = 'guru';
  document.getElementById('akun-password').required = true;
  document.getElementById('baris-pilih-warga').classList.remove('hidden');
  document.getElementById('akun-nama').readOnly = true;
  bukaModal('modal-akun');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Pilih nama warga -> isi nama, usulan username, WA, peran ---------- */
document.getElementById('akun-warga').addEventListener('change', function () {
  var opt = this.options[this.selectedIndex];
  if (!opt || !opt.value) {
    document.getElementById('akun-nama').value = '';
    document.getElementById('akun-username').value = '';
    return;
  }
  document.getElementById('akun-nama').value = opt.getAttribute('data-nama') || '';
  document.getElementById('akun-username').value = (opt.getAttribute('data-usul') || '').toLowerCase();
  if ((opt.getAttribute('data-wa') || '') !== '') { document.getElementById('akun-wa').value = opt.getAttribute('data-wa'); }
  if (opt.getAttribute('data-jenis') === 'Guru') { document.getElementById('akun-role').value = 'guru'; }
});

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('akun-aksi').value = 'edit';
  document.getElementById('akun-id').value = tr.dataset.id;
  document.getElementById('modal-akun-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Akun: ' + tr.dataset.username;
  document.getElementById('baris-pilih-warga').classList.add('hidden');
  document.getElementById('akun-nama').readOnly = false;
  document.getElementById('akun-username').value = tr.dataset.username;
  document.getElementById('akun-nama').value = tr.dataset.nama;
  document.getElementById('akun-role').value = tr.dataset.role;
  document.getElementById('akun-wa').value = tr.dataset.wa;
  document.getElementById('akun-kartu').value = tr.dataset.kartu || '';
  document.getElementById('akun-password').value = '';
  document.getElementById('akun-password').required = false;
  bukaModal('modal-akun');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
