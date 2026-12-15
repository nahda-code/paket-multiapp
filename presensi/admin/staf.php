<?php
/* ============================================================
 * E-PRESENSI - admin/staf.php
 * DATA STAF & WAKA (menu terpisah - bukan bagian Warga Sekolah)
 * ------------------------------------------------------------
 * Khusus mengelola data STAF & WAKA: nomor induk, jabatan, no WA,
 * akun login, dan foto. Siswa dikelola di menu Data Siswa, guru di
 * menu Data Staf & Waka, akun staff sistem di menu Akun Staf Sistem,
 * akun orang tua di menu Akun Orang Tua - sesuai kebijakan
 * pemisahan tempat pembuatan & pengeditan setiap jenis pengguna.
 *   - kode_kartu = NIP bila diisi & unik, selain itu otomatis
 *     (STF-0001)
 *   - Foto dikompresi di browser (kompresFoto) lalu dikirim
 *     sebagai base64 dan disimpan ke uploads/foto/
 *   - DataTables: pencarian, sorting, pagination
 * ============================================================ */
require_once '_init.php';

/* ---------- Simpan foto hasil kompresi browser (dataURL base64) ---------- */
function simpan_foto_base64($b64) {
    if ($b64 === null || $b64 === '') { return null; }
    $bagian = explode(',', $b64, 2);
    if (count($bagian) < 2) { return null; }
    $bin = base64_decode($bagian[1]);
    if ($bin === false || strlen($bin) <= 0 || strlen($bin) > 300 * 1024) { return null; }
    $info = @getimagesizefromstring($bin);
    if ($info === false) { return null; }
    $dir = dirname(__DIR__) . '/uploads/foto';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
    if (file_put_contents($dir . '/' . $nama, $bin) === false) { return null; }
    return 'uploads/foto/' . $nama;
}

/* ---------- Inisial untuk lingkaran avatar ---------- */
function inisial_warga($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $a = isset($bagian[0]) ? mb_substr($bagian[0], 0, 1) : '?';
    $b = isset($bagian[1]) ? mb_substr($bagian[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- 1. Tambah guru ---------- */
    if ($aksi === 'tambah') {
        $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';

        if ($nama === '') {
            flash_err('Nama staf wajib diisi.');
        } else {
            $identitas = isset($_POST['identitas']) ? trim($_POST['identitas']) : '';
            $jk        = isset($_POST['jenis_kelamin']) ? trim($_POST['jenis_kelamin']) : '';
            $jabatan   = isset($_POST['jabatan']) ? trim($_POST['jabatan']) : '';
            $no_wa     = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
            $username  = isset($_POST['username']) ? trim($_POST['username']) : '';
            $password  = isset($_POST['password']) ? trim($_POST['password']) : '';
            $status    = isset($_POST['status_aktif']) ? trim($_POST['status_aktif']) : 'aktif';
            if (!in_array($status, array('aktif', 'lulus', 'mutasi', 'keluar'), true)) { $status = 'aktif'; }
            if (!in_array($jk, array('L', 'P'), true)) { $jk = ''; }

            /* kode_kartu: NIP bila diisi & unik, selain itu otomatis */
            $kode = '';
            if ($identitas !== '') {
                $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE kode_kartu = ? LIMIT 1");
                mysqli_stmt_bind_param($cek, 's', $identitas);
                mysqli_stmt_execute($cek);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) { $kode = $identitas; }
            }
            if ($kode === '') { $kode = kode_warga_otomatis('Staf'); }

            /* username unik */
            if ($username === '') { $username = ($identitas !== '') ? $identitas : ''; }
            if ($username !== '') {
                $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
                mysqli_stmt_bind_param($cek, 's', $username);
                mysqli_stmt_execute($cek);
                if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                    flash_err('Username <b>' . e($username) . '</b> sudah dipakai warga lain. Gunakan username berbeda.');
                    header('Location: staf.php'); exit;
                }
            } else {
                $username = null;
            }

            /* password bawaan = kode kartu (plaintext, auto-upgrade bcrypt saat login) */
            if ($password === '') { $password = $kode; }

            $foto = simpan_foto_base64(isset($_POST['foto_base64']) ? $_POST['foto_base64'] : '');

            $ins = mysqli_prepare($koneksi,
                "INSERT INTO users (kode_kartu, nama, identitas, jenis, jenis_kelamin, jabatan, no_wa, foto,
                                    username, password, status_aktif)
                 VALUES (?, ?, ?, 'Staf', ?, ?, ?, ?, ?, ?, ?)");
            $identitasNull = ($identitas !== '') ? $identitas : null;
            $jkNull        = ($jk !== '') ? $jk : null;
            $jabatanNull   = ($jabatan !== '') ? $jabatan : null;
            $waNull        = ($no_wa !== '') ? $no_wa : null;
            $fotoNull      = ($foto !== null) ? $foto : null;
            mysqli_stmt_bind_param($ins, 'ssssssssss',
                $kode, $nama, $identitasNull, $jkNull, $jabatanNull, $waNull, $fotoNull,
                $username, $password, $status);

            if (mysqli_stmt_execute($ins)) {
                flash_ok('Staf <b>' . e($nama) . '</b> tersimpan dengan kode kartu <b>' . e($kode) . '</b>. Cetak kartu barcodenya di menu <b>Cetak Kartu Barcode</b>.');
            } else {
                flash_err('Gagal menyimpan guru: ' . e(mysqli_stmt_error($ins)));
            }
        }
        header('Location: staf.php'); exit;
    }

    /* ---------- 2. Edit guru ---------- */
    if ($aksi === 'edit') {
        $id   = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';

        if ($id <= 0 || $nama === '') {
            flash_err('Data edit tidak lengkap (nama wajib diisi).');
            header('Location: staf.php'); exit;
        }

        $lama = mysqli_prepare($koneksi, "SELECT * FROM users WHERE id = ? AND jenis = 'Staf' LIMIT 1");
        mysqli_stmt_bind_param($lama, 'i', $id);
        mysqli_stmt_execute($lama);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($lama));
        if (!$lama) { flash_err('Data staf tidak ditemukan.'); header('Location: staf.php'); exit; }

        $identitas = isset($_POST['identitas']) ? trim($_POST['identitas']) : '';
        $jk        = isset($_POST['jenis_kelamin']) ? trim($_POST['jenis_kelamin']) : '';
        $jabatan   = isset($_POST['jabatan']) ? trim($_POST['jabatan']) : '';
        $no_wa     = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
        $username  = isset($_POST['username']) ? trim($_POST['username']) : '';
        $password  = isset($_POST['password']) ? trim($_POST['password']) : '';
        $status    = isset($_POST['status_aktif']) ? trim($_POST['status_aktif']) : 'aktif';
        if (!in_array($status, array('aktif', 'lulus', 'mutasi', 'keluar'), true)) { $status = 'aktif'; }
        if (!in_array($jk, array('L', 'P'), true)) { $jk = ''; }

        /* kode_kartu: pakai NIP baru bila unik di warga lain, selain itu kode lama dipertahankan */
        $kode = $lama['kode_kartu'];
        if ($identitas !== '' && $identitas !== $lama['kode_kartu']) {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE kode_kartu = ? AND id <> ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $identitas, $id);
            mysqli_stmt_execute($cek);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) { $kode = $identitas; }
        }

        /* username unik */
        $usernameBaru = ($username !== '') ? $username : (string) $lama['username'];
        if ($usernameBaru === '' && $identitas !== '') { $usernameBaru = $identitas; }
        if ($usernameBaru !== '') {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $usernameBaru, $id);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Username <b>' . e($usernameBaru) . '</b> sudah dipakai warga lain.');
                header('Location: staf.php'); exit;
            }
        } else {
            $usernameBaru = null;
        }

        /* password kosong = tidak diubah */
        $passBaru = ($password !== '') ? $password : (string) $lama['password'];

        /* foto baru bila diunggah, selain itu foto lama */
        $fotoBase64 = isset($_POST['foto_base64']) ? trim($_POST['foto_base64']) : '';
        $fotoBaru   = $lama['foto'];
        if ($fotoBase64 !== '') {
            $hasilFoto = simpan_foto_base64($fotoBase64);
            if ($hasilFoto !== null) {
                hapus_foto($lama['foto']);
                $fotoBaru = $hasilFoto;
            }
        }

        $upd = mysqli_prepare($koneksi,
            "UPDATE users SET kode_kartu = ?, nama = ?, identitas = ?, jenis_kelamin = ?, jabatan = ?,
                    no_wa = ?, foto = ?, username = ?, password = ?, status_aktif = ?
             WHERE id = ?");
        $identitasNull = ($identitas !== '') ? $identitas : null;
        $jkNull        = ($jk !== '') ? $jk : null;
        $jabatanNull   = ($jabatan !== '') ? $jabatan : null;
        $waNull        = ($no_wa !== '') ? $no_wa : null;
        $fotoNull      = ($fotoBaru !== null && $fotoBaru !== '') ? $fotoBaru : null;
        mysqli_stmt_bind_param($upd, 'ssssssssssi',
            $kode, $nama, $identitasNull, $jkNull, $jabatanNull, $waNull, $fotoNull,
            $usernameBaru, $passBaru, $status, $id);

        if (mysqli_stmt_execute($upd)) {
            flash_ok('Data guru <b>' . e($nama) . '</b> berhasil diperbarui.');
        } else {
            flash_err('Gagal memperbarui data guru: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: staf.php'); exit;
    }

    /* ---------- 3. Hapus guru ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $q = mysqli_prepare($koneksi, "SELECT nama, foto FROM users WHERE id = ? AND jenis = 'Staf' LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $warga = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$warga) {
            flash_err('Data staf tidak ditemukan.');
        } else {
            hapus_foto($warga['foto']);
            $del = mysqli_prepare($koneksi, "DELETE FROM users WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Staf <b>' . e($warga['nama']) . '</b> berhasil dihapus. Riwayat presensi tetap tersimpan.');
            } else {
                flash_err('Gagal menghapus data staf.');
            }
        }
        header('Location: staf.php'); exit;
    }

    header('Location: staf.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_guru = array();
$res = mysqli_query($koneksi,
    "SELECT u.* FROM users u WHERE u.jenis = 'Staf' ORDER BY u.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_guru[] = $r; }

$aktif    = 'staf';
$judul    = 'Data Staf & Waka';
$subjudul = 'Khusus data staf & waka: nomor induk, jabatan, kontak & akun presensi';
require_once '_header.php';
?>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="briefcase" class="w-5 h-5 text-slate-600"></i> Daftar Staf & Waka
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_guru); ?> guru</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <a href="cetak_kartu.php?jenis=Staf" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
        <i data-lucide="credit-card" class="w-3.5 h-3.5 text-violet-600"></i> Cetak Kartu Staf
      </a>
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Tambah Staf
      </button>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-staf" type="text" placeholder="Cari nama / NIP / mapel..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-slate-400/60 transition-all" />
      </div>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[860px]" id="tabel-staf">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Foto</th>
          <th class="px-3 py-3 font-extrabold">Kode Kartu</th>
          <th class="px-3 py-3 font-extrabold">Nama &amp; NIP</th>
          <th class="px-3 py-3 font-extrabold">Jabatan / Unit Kerja</th>
          <th class="px-3 py-3 font-extrabold">No WA</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_guru) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada data staf. Klik "Tambah Staf".</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_guru as $u): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $u['id']; ?>"
            data-kode="<?php echo e($u['kode_kartu']); ?>"
            data-nama="<?php echo e($u['nama']); ?>"
            data-jk="<?php echo e((string) $u['jenis_kelamin']); ?>"
            data-identitas="<?php echo e((string) $u['identitas']); ?>"
            data-jabatan="<?php echo e((string) $u['jabatan']); ?>"
            data-wa="<?php echo e((string) $u['no_wa']); ?>"
            data-username="<?php echo e((string) $u['username']); ?>"
            data-status="<?php echo e($u['status_aktif']); ?>"
            data-foto="<?php echo e((string) $u['foto']); ?>">
          <td class="px-3 py-3">
            <?php if ($u['foto']): ?>
            <img src="../<?php echo e($u['foto']); ?>" alt="foto" class="w-9 h-9 rounded-full object-cover ring-2 ring-white shadow">
            <?php else: ?>
            <span class="w-9 h-9 rounded-full flex items-center justify-center text-[11px] font-extrabold text-white shadow" style="background: linear-gradient(180deg, #818cf8, #4f46e5);"><?php echo e(inisial_warga($u['nama'])); ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 font-bold text-emerald-700 whitespace-nowrap" data-nilai="<?php echo e($u['kode_kartu']); ?>"><?php echo e($u['kode_kartu']); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($u['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e((string) $u['identitas'] !== '' ? 'No. Induk ' . $u['identitas'] : '-'); ?></p>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600" data-nilai="<?php echo e(((string) $u['jabatan'] !== '') ? $u['jabatan'] : '-'); ?>"><?php echo e(((string) $u['jabatan'] !== '') ? $u['jabatan'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600" data-nilai="<?php echo e((string) $u['no_wa']); ?>"><?php echo e((string) $u['no_wa'] !== '' ? $u['no_wa'] : '-'); ?></td>
          <td class="px-3 py-3"><?php echo badge_status_warga($u['status_aktif']); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Edit data guru" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-slate-500/10 border border-slate-400/30 text-slate-600 flex items-center justify-center hover:bg-slate-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="staf.php" onsubmit="return confirm('Yakin hapus guru ini?');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                <button type="submit" title="Hapus guru" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

<!-- ================= MODAL FORM GURU (tambah/edit) ================= -->
<div id="modal-staf" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-staf')">
  <div class="modal-kartu !max-w-xl">
    <div class="modal-kepala">
      <h3 id="modal-staf-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-plus" class="w-4 h-4 text-slate-600"></i> Tambah Staf
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-staf')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="staf.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="staf-aksi" value="tambah">
        <input type="hidden" name="id" id="staf-id" value="0">
        <input type="hidden" name="foto_base64" id="foto-base64" value="">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="sm:col-span-2">
            <label class="lbl">Nama Lengkap (beserta gelar) *</label>
            <input type="text" name="nama" id="staf-nama" required class="inp" placeholder="mis. Dewi Lestari, S.Pd">
          </div>
          <div>
            <label class="lbl">Jenis Kelamin</label>
            <select name="jenis_kelamin" id="staf-jk" class="inp">
              <option value="">- tidak diisi -</option>
              <option value="L">Laki-laki (L)</option>
              <option value="P">Perempuan (P)</option>
            </select>
          </div>
          <div>
            <label class="lbl">NIP / No. Induk Staf</label>
            <input type="text" name="identitas" id="staf-identitas" class="inp" placeholder="kosongkan bila tidak ada">
            <p class="text-[10px] text-slate-400 mt-1">Bila diisi &amp; unik, dipakai sebagai kode kartu (barcode).</p>
          </div>
          <div class="sm:col-span-2">
            <label class="lbl">Jabatan / Unit Kerja</label>
            <input type="text" name="jabatan" id="staf-jabatan" class="inp" placeholder="mis. Waka Kesiswaan / Kepala Lab RPL">
          </div>
          <div>
            <label class="lbl">No. WhatsApp</label>
            <input type="text" name="no_wa" id="staf-wa" class="inp" placeholder="08xxxxxxxxxx">
          </div>
          <div>
            <label class="lbl">Status</label>
            <select name="status_aktif" id="staf-status" class="inp">
              <option value="aktif">Aktif</option>
              <option value="mutasi">Mutasi</option>
              <option value="keluar">Keluar</option>
            </select>
          </div>
          <div>
            <label class="lbl">Username Akun</label>
            <input type="text" name="username" id="staf-username" class="inp" placeholder="default: NIP / kode kartu">
          </div>
          <div>
            <label class="lbl">Password Akun</label>
            <input type="text" name="password" id="staf-password" class="inp" placeholder="kosong = bawaan kode kartu">
          </div>
          <div class="sm:col-span-2">
            <label class="lbl">Foto Profil</label>
            <div class="flex items-center gap-3">
              <input type="file" id="staf-foto" accept="image/*"
                     class="flex-1 text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-slate-500/15 file:border file:border-slate-400/40 file:text-slate-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
              <img id="foto-preview" alt="pratinjau foto" class="hidden w-14 h-14 rounded-full object-cover ring-2 ring-white shadow">
              <button type="button" id="foto-hapus" onclick="hapusFotoPreview()" class="hidden w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center" title="Buang foto terpilih">
                <i data-lucide="x" class="w-4 h-4"></i>
              </button>
            </div>
            <p class="text-[10px] text-slate-400 mt-1">Foto otomatis dikompresi di browser (maks 250 KB) sebelum dikirim.</p>
          </div>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-staf')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Staf
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-staf',
  cari: '#cari-staf',
  kolomNoSort: [0, 6],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Foto: kompresi di browser ---------- */
document.getElementById('staf-foto').addEventListener('change', function () {
  var file = this.files && this.files[0] ? this.files[0] : null;
  if (!file) { return; }
  kompresFoto(file, function (dataURL) {
    if (!dataURL) { pesanToast('Foto tidak dapat diproses.', 'salah'); return; }
    document.getElementById('foto-base64').value = dataURL;
    var p = document.getElementById('foto-preview');
    p.src = dataURL;
    p.classList.remove('hidden');
    document.getElementById('foto-hapus').classList.remove('hidden');
  });
});
function hapusFotoPreview() {
  document.getElementById('foto-base64').value = '';
  document.getElementById('foto-preview').classList.add('hidden');
  document.getElementById('foto-hapus').classList.add('hidden');
  document.getElementById('staf-foto').value = '';
}

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('staf-aksi').value = 'tambah';
  document.getElementById('staf-id').value = '0';
  document.getElementById('modal-staf-judul').innerHTML = '<i data-lucide="user-plus" class="w-4 h-4 text-slate-600"></i> Tambah Staf';
  ['staf-nama', 'staf-identitas', 'staf-jabatan', 'staf-wa', 'staf-username', 'staf-password'].forEach(function (id) {
    document.getElementById(id).value = '';
  });
  document.getElementById('staf-jk').value = '';
  document.getElementById('staf-status').value = 'aktif';
  document.getElementById('foto-base64').value = '';
  document.getElementById('foto-preview').classList.add('hidden');
  document.getElementById('foto-hapus').classList.add('hidden');
  document.getElementById('staf-foto').value = '';
  bukaModal('modal-staf');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('staf-aksi').value = 'edit';
  document.getElementById('staf-id').value = tr.dataset.id;
  document.getElementById('modal-staf-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-slate-600"></i> Edit Staf: ' + tr.dataset.nama;
  document.getElementById('staf-nama').value = tr.dataset.nama;
  document.getElementById('staf-jk').value = tr.dataset.jk;
  document.getElementById('staf-identitas').value = tr.dataset.identitas;
  document.getElementById('staf-jabatan').value = tr.dataset.jabatan;
  document.getElementById('staf-wa').value = tr.dataset.wa;
  document.getElementById('staf-username').value = tr.dataset.username;
  document.getElementById('staf-password').value = '';
  document.getElementById('staf-status').value = tr.dataset.status;
  document.getElementById('foto-base64').value = '';
  var p = document.getElementById('foto-preview');
  document.getElementById('staf-foto').value = '';
  document.getElementById('foto-hapus').classList.add('hidden');
  if (tr.dataset.foto) {
    p.src = '../' + tr.dataset.foto;
    p.classList.remove('hidden');
  } else {
    p.classList.add('hidden');
  }
  bukaModal('modal-staf');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
