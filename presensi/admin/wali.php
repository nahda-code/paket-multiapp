<?php
/* ============================================================
 * E-PRESENSI - admin/wali.php
 * AKUN ORANG TUA / WALI (tabel wali + wali_anak)
 * (peran: admin, kesiswaan)
 * ------------------------------------------------------------
 * Tempat PEMBUATAN & PENGEEDITAN akun portal orang tua.
 * TERPISAH dari Data Siswa / Data Guru / Staf & Waka / Akun
 * Staf Sistem sesuai kebijakan sekolah.
 *
 *   - Satu akun wali bisa memegang BEBERAPA anak (wali_anak).
 *   - Akun dipakai login di portal Orang Tua: <url-sekolah>/orangtua/
 *     untuk melihat pencapaian, presensi, dan poin anak.
 *   - Password disimpan bcrypt (password_hash); akun bawaan dari
 *     SQL seed (plaintext) otomatis naik kelas ke bcrypt saat login.
 *   - Nomor WA di akun wali dipakai untuk WA otomatis undangan &
 *     pemberitahuan dari semua aplikasi.
 *   - DataTables: pencarian, sorting, pagination
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kesiswaan'))) {
    flash_err('Menu Akun Orang Tua hanya untuk Administrator &amp; Kesiswaan.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- 1. Tambah akun wali ---------- */
    if ($aksi === 'tambah') {
        $nama     = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $username = isset($_POST['username']) ? strtolower(trim($_POST['username'])) : '';
        $password = isset($_POST['password']) ? trim($_POST['password']) : '';
        $no_wa    = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
        $anak_ids = isset($_POST['anak_ids']) && is_array($_POST['anak_ids']) ? array_map('intval', $_POST['anak_ids']) : array();

        if ($nama === '' || $username === '' || $password === '') {
            flash_err('Nama, username, dan password wajib diisi.');
        } else {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM wali WHERE username = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $username);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Username <b>' . e($username) . '</b> sudah dipakai akun wali lain.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $waNull = ($no_wa !== '') ? $no_wa : null;
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO wali (nama, username, password, no_wa) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'ssss', $nama, $username, $hash, $waNull);
                if (mysqli_stmt_execute($ins)) {
                    $wali_id = (int) mysqli_insert_id($koneksi);
                    $nAnak = 0;
                    foreach ($anak_ids as $uid) {
                        if ($uid <= 0) { continue; }
                        $rA = mysqli_prepare($koneksi, "INSERT IGNORE INTO wali_anak (wali_id, user_id) VALUES (?, ?)");
                        mysqli_stmt_bind_param($rA, 'ii', $wali_id, $uid);
                        mysqli_stmt_execute($rA);
                        $nAnak++;
                    }
                    flash_ok('Akun orang tua <b>' . e($nama) . '</b> dibuat' . ($nAnak > 0 ? ' dengan <b>' . $nAnak . ' anak terhubung</b>' : '') .
                        '. Login di portal <b>/orangtua/</b>.');
                } else {
                    flash_err('Gagal membuat akun wali: ' . e(mysqli_stmt_error($ins)));
                }
            }
        }
        header('Location: wali.php'); exit;
    }

    /* ---------- 2. Edit akun wali ---------- */
    if ($aksi === 'edit') {
        $id       = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $nama     = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $username = isset($_POST['username']) ? strtolower(trim($_POST['username'])) : '';
        $password = isset($_POST['password']) ? trim($_POST['password']) : '';
        $no_wa    = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';

        if ($id <= 0 || $nama === '' || $username === '') {
            flash_err('Data edit tidak lengkap.');
            header('Location: wali.php'); exit;
        }

        $cek = mysqli_prepare($koneksi, "SELECT id FROM wali WHERE username = ? AND id <> ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 'si', $username, $id);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
            flash_err('Username <b>' . e($username) . '</b> sudah dipakai akun wali lain.');
            header('Location: wali.php'); exit;
        }

        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $upd = mysqli_prepare($koneksi,
                "UPDATE wali SET nama = ?, username = ?, password = ?, no_wa = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ssssi', $nama, $username, $hash, $no_wa, $id);
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE wali SET nama = ?, username = ?, no_wa = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ssii', $nama, $username, $no_wa, $id);
        }

        if (mysqli_stmt_execute($upd)) {
            flash_ok('Akun orang tua <b>' . e($nama) . '</b> berhasil diperbarui.');
        } else {
            flash_err('Gagal memperbarui akun wali: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: wali.php'); exit;
    }

    /* ---------- 3. Hapus akun wali ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $q = mysqli_prepare($koneksi, "SELECT nama FROM wali WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$lama) {
            flash_err('Akun wali tidak ditemukan.');
        } else {
            mysqli_query($koneksi, "DELETE FROM wali_anak WHERE wali_id = " . $id);
            $del = mysqli_prepare($koneksi, "DELETE FROM wali WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Akun orang tua <b>' . e($lama['nama']) . '</b> beserta hubungan anaknya dihapus. Data siswa tidak terpengaruh.');
            } else {
                flash_err('Gagal menghapus akun wali.');
            }
        }
        header('Location: wali.php'); exit;
    }

    /* ---------- 4. Hubungkan anak ---------- */
    if ($aksi === 'hubungkan_anak') {
        $wali_id = (int) (isset($_POST['wali_id']) ? $_POST['wali_id'] : 0);
        $user_id = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);

        $qW = mysqli_prepare($koneksi, "SELECT nama FROM wali WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($qW, 'i', $wali_id);
        mysqli_stmt_execute($qW);
        $wali = mysqli_fetch_assoc(mysqli_stmt_get_result($qW));

        $qS = mysqli_prepare($koneksi, "SELECT nama FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
        mysqli_stmt_bind_param($qS, 'i', $user_id);
        mysqli_stmt_execute($qS);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($qS));

        if (!$wali || !$siswa) {
            flash_err('Data wali atau siswa tidak ditemukan.');
        } else {
            $rA = mysqli_prepare($koneksi, "INSERT IGNORE INTO wali_anak (wali_id, user_id) VALUES (?, ?)");
            mysqli_stmt_bind_param($rA, 'ii', $wali_id, $user_id);
            if (mysqli_stmt_execute($rA)) {
                flash_ok('Anak <b>' . e($siswa['nama']) . '</b> terhubung ke akun <b>' . e($wali['nama']) . '</b>.');
            } else {
                flash_err('Gagal menghubungkan anak.');
            }
        }
        header('Location: wali.php'); exit;
    }

    /* ---------- 5. Lepas anak ---------- */
    if ($aksi === 'lepas_anak') {
        $relasi_id = (int) (isset($_POST['relasi_id']) ? $_POST['relasi_id'] : 0);
        $rD = mysqli_prepare($koneksi, "DELETE FROM wali_anak WHERE id = ?");
        mysqli_stmt_bind_param($rD, 'i', $relasi_id);
        if (mysqli_stmt_execute($rD) && mysqli_stmt_affected_rows($rD) > 0) {
            flash_ok('Hubungan anak dilepas.');
        } else {
            flash_err('Hubungan tidak ditemukan.');
        }
        header('Location: wali.php'); exit;
    }

    header('Location: wali.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_wali = array();
$res = mysqli_query($koneksi,
    "SELECT w.id, w.nama, w.username, w.no_wa, w.created_at,
            COUNT(wa.user_id) AS jml_anak
     FROM wali w
     LEFT JOIN wali_anak wa ON wa.wali_id = w.id
     GROUP BY w.id
     ORDER BY w.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_wali[] = $r; }

/* detail anak per wali: [wali_id][relasi_id] = data */
$anak_per_wali = array();
$res = mysqli_query($koneksi,
    "SELECT wa.id AS relasi_id, wa.wali_id, u.id AS user_id, u.nama, u.identitas, u.no_wa, k.nama AS kelas_nama
     FROM wali_anak wa
     JOIN users u ON u.id = wa.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     ORDER BY u.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $anak_per_wali[(int) $r['wali_id']][] = $r; }

/* siswa aktif untuk dropdown hubungkan */
$daftar_siswa_ortu = array();
$res = mysqli_query($koneksi,
    "SELECT u.id, u.nama, u.identitas, k.nama AS kelas_nama
     FROM users u
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
     ORDER BY u.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_siswa_ortu[] = $r; }

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
$dir    = rtrim(str_replace('\\', '/', dirname(dirname(isset($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '/'))), '/');
$url_portal_ortu = $scheme . '://' . $host . $dir . '/orangtua/';

$aktif    = 'wali';
$judul    = 'Akun Orang Tua';
$subjudul = 'Pembuatan & pengeditan akun portal orang tua beserta hubungan anak (terpisah dari data siswa/guru/staf)';
require_once '_header.php';
?>

<!-- Info portal orang tua -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex items-start gap-3 border border-emerald-200/70 bg-emerald-50/60">
  <span class="w-9 h-9 rounded-xl bg-emerald-500/10 border border-emerald-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="key-round" class="w-4.5 h-4.5 text-emerald-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b class="text-slate-800">Portal Orang Tua</b> diakses di
    <span class="font-mono text-[11px] text-emerald-700 bg-emerald-100/60 px-1.5 py-0.5 rounded break-all"><?php echo e($url_portal_ortu); ?></span>
    dengan <b>username &amp; password yang dibuat di halaman ini</b> (satu akun bisa memegang beberapa anak).
    Username/password diberikan ke orang tua oleh sekolah; lupa password cukup di-reset di sini.
    Raport di portal menampilkan <b>deskripsi kemampuan</b> (bukan nilai angka).
  </div>
</div>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="heart-handshake" class="w-5 h-5 text-pink-600"></i> Daftar Akun Orang Tua
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_wali); ?> akun</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Tambah Akun Wali
      </button>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-wali" type="text" placeholder="Cari nama / username / anak..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-pink-400/60 transition-all" />
      </div>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[820px]" id="tabel-wali">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama Wali</th>
          <th class="px-3 py-3 font-extrabold">Username</th>
          <th class="px-3 py-3 font-extrabold">No WA</th>
          <th class="px-3 py-3 font-extrabold">Anak Terhubung</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_wali) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada akun orang tua. Klik "Tambah Akun Wali".</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_wali as $w): $anakList = isset($anak_per_wali[(int) $w['id']]) ? $anak_per_wali[(int) $w['id']] : array(); ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $w['id']; ?>"
            data-nama="<?php echo e($w['nama']); ?>"
            data-username="<?php echo e($w['username']); ?>"
            data-wa="<?php echo e((string) $w['no_wa']); ?>"
            data-anak='<?php echo e(json_encode(array_map(function ($x) {
                return array('relasi_id' => (int) $x['relasi_id'], 'user_id' => (int) $x['user_id'],
                             'nama' => $x['nama'], 'kelas' => ($x['kelas_nama'] !== null ? $x['kelas_nama'] : '-'),
                             'no_wa' => (string) $x['no_wa']);
            }, $anakList)), ENT_QUOTES); ?>'>
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($w['nama']); ?></td>
          <td class="px-3 py-3 font-extrabold text-pink-600" data-nilai="<?php echo e($w['username']); ?>"><?php echo e($w['username']); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600" data-nilai="<?php echo e((string) $w['no_wa']); ?>"><?php echo e((string) $w['no_wa'] !== '' ? $w['no_wa'] : '-'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $w['jml_anak']; ?>">
            <?php if (count($anakList) > 0): ?>
            <div class="flex flex-wrap gap-1">
              <?php foreach ($anakList as $x): ?>
              <span class="badge border-fuchsia-300 text-fuchsia-700 bg-fuchsia-50"><?php echo e($x['nama']); ?></span>
              <?php endforeach; ?>
            </div>
            <?php else: ?>
            <span class="text-[11px] text-amber-600 font-bold">belum ada</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Kelola anak (hubungkan/lepas)" onclick="bukaKelolaAnak(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 flex items-center justify-center hover:bg-emerald-500/25 transition">
                <i data-lucide="link" class="w-4 h-4"></i>
              </button>
              <button type="button" title="Edit akun wali" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="wali.php" onsubmit="return confirm('Yakin hapus akun wali ini? Hubungan anak ikut hilang.');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $w['id']; ?>">
                <button type="submit" title="Hapus akun" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL FORM WALI (tambah/edit) ================= -->
<div id="modal-wali" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-wali')">
  <div class="modal-kartu !max-w-md">
    <div class="modal-kepala">
      <h3 id="modal-wali-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-plus" class="w-4 h-4 text-pink-600"></i> Tambah Akun Orang Tua
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-wali')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="wali.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="wali-aksi" value="tambah">
        <input type="hidden" name="id" id="wali-id" value="0">

        <div>
          <label class="lbl">Nama Wali / Orang Tua *</label>
          <input type="text" name="nama" id="wali-nama" required class="inp" placeholder="mis. Bapak Hasan Santoso">
        </div>
        <div>
          <label class="lbl">Username *</label>
          <input type="text" name="username" id="wali-username" required class="inp lowercase" placeholder="mis. ortu-budi">
        </div>
        <div>
          <label class="lbl">Password <span id="wali-pass-hint" class="text-rose-500">*</span></label>
          <input type="text" name="password" id="wali-password" class="inp" placeholder="min. 6 karakter">
          <p class="text-[10px] text-slate-400 mt-1">Saat menambah akun wajib. Saat mengedit: kosongkan bila tidak diubah. Ini yang diserahkan ke orang tua untuk login portal.</p>
        </div>
        <div>
          <label class="lbl">No. WhatsApp</label>
          <input type="text" name="no_wa" id="wali-wa" class="inp" placeholder="62812xxxxxxx (tujuan WA otomatis sekolah)">
        </div>
        <div id="wali-anak-tambah" class="hidden">
          <label class="lbl">Hubungkan Anak (opsional, bisa juga nanti)</label>
          <select name="anak_ids[]" id="wali-anak-select" multiple size="4" class="inp">
            <?php foreach ($daftar_siswa_ortu as $s): ?>
            <option value="<?php echo (int) $s['id']; ?>"><?php echo e($s['nama'] . ($s['kelas_nama'] !== null ? ' - ' . $s['kelas_nama'] : '')); ?></option>
            <?php endforeach; ?>
          </select>
          <p class="text-[10px] text-slate-400 mt-1">Tekan Ctrl/klik (desktop) atau sentuh (HP) untuk memilih lebih dari satu anak.</p>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-wali')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Akun
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL KELOLA ANAK ================= -->
<div id="modal-anak" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-anak')">
  <div class="modal-kartu !max-w-lg">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="link" class="w-4 h-4 text-emerald-600"></i> <span id="anak-judul-nama">Kelola Anak</span>
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-anak')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-3">
      <input type="hidden" id="anak-wali-id" value="0">
      <div id="anak-daftar" class="space-y-2"></div>

      <div class="pt-2 border-t border-slate-200">
        <label class="lbl">Hubungkan Anak Baru</label>
        <form method="POST" action="wali.php" class="flex gap-2">
          <input type="hidden" name="aksi" value="hubungkan_anak">
          <input type="hidden" name="wali_id" id="anak-wali-id-post" value="0">
          <select name="user_id" required class="inp flex-1">
            <option value="">Pilih siswa</option>
            <?php foreach ($daftar_siswa_ortu as $s): ?>
            <option value="<?php echo (int) $s['id']; ?>"><?php echo e($s['nama'] . ($s['kelas_nama'] !== null ? ' - ' . $s['kelas_nama'] : '') . ' (' . e((string) $s['identitas']) . ')'); ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="h-11 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-1.5 shrink-0">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Hubungkan
          </button>
        </form>
      </div>

      <div class="flex justify-end pt-1">
        <button type="button" onclick="tutupModal('modal-anak')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Selesai</button>
      </div>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-wali',
  cari: '#cari-wali',
  kolomNoSort: [3, 4],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('wali-aksi').value = 'tambah';
  document.getElementById('wali-id').value = '0';
  document.getElementById('modal-wali-judul').innerHTML = '<i data-lucide="user-plus" class="w-4 h-4 text-pink-600"></i> Tambah Akun Orang Tua';
  ['wali-nama', 'wali-username', 'wali-password', 'wali-wa'].forEach(function (id) {
    document.getElementById(id).value = '';
  });
  document.getElementById('wali-password').required = true;
  document.getElementById('wali-anak-tambah').classList.remove('hidden');
  bukaModal('modal-wali');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('wali-aksi').value = 'edit';
  document.getElementById('wali-id').value = tr.dataset.id;
  document.getElementById('modal-wali-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Akun: ' + tr.dataset.nama;
  document.getElementById('wali-nama').value = tr.dataset.nama;
  document.getElementById('wali-username').value = tr.dataset.username;
  document.getElementById('wali-password').value = '';
  document.getElementById('wali-password').required = false;
  document.getElementById('wali-wa').value = tr.dataset.wa;
  document.getElementById('wali-anak-tambah').classList.add('hidden');
  bukaModal('modal-wali');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal kelola anak ---------- */
function bukaKelolaAnak(tr) {
  if (!tr) { return; }
  var waliId = tr.dataset.id;
  var nama   = tr.dataset.nama;
  var anak   = [];
  try { anak = JSON.parse(tr.dataset.anak || '[]'); } catch (e) { anak = []; }

  document.getElementById('anak-wali-id').value = waliId;
  document.getElementById('anak-wali-id-post').value = waliId;
  document.getElementById('anak-judul-nama').textContent = 'Anak dari: ' + nama;

  var kotak = document.getElementById('anak-daftar');
  if (!anak.length) {
    kotak.innerHTML = '<p class="text-xs text-slate-400 text-center py-3">Belum ada anak terhubung. Gunakan form di bawah.</p>';
  } else {
    var html = '';
    anak.forEach(function (a) {
      html += '<div class="flex items-center justify-between gap-2 rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5">'
            + '<div><p class="text-xs font-extrabold text-slate-700">' + a.nama + '</p>'
            + '<p class="text-[10px] text-slate-400 font-semibold">' + a.kelas + (a.no_wa ? ' &bull; ' + a.no_wa : '') + '</p></div>'
            + '<form method="POST" action="wali.php" onsubmit="return confirm(\'Lepas hubungan anak ini?\');">'
            + '<input type="hidden" name="aksi" value="lepas_anak">'
            + '<input type="hidden" name="relasi_id" value="' + a.relasi_id + '">'
            + '<button type="submit" class="h-8 px-2.5 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[10px] font-extrabold inline-flex items-center gap-1 hover:bg-rose-500/25 transition">'
            + '<i data-lucide="unlink" class="w-3 h-3"></i> Lepas</button></form></div>';
    });
    kotak.innerHTML = html;
  }
  bukaModal('modal-anak');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
