<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/bk_catatan.php
 * CATATAN KASUS PRIVAT TERENKRIPSI (AES-256-CBC):
 *   - Isi catatan dienkripsi sebelum masuk database
 *   - HANYA Guru BK pemilik catatan (bkuks_catatan.guru_id ==
 *     admin_id yang login) yang dapat membuka isi
 *   - Role admin melihat daftar, tetapi isi tampil TERKUNCI
 *     (privasi kode etik BK) + metadata non-sensitif saja
 *   - Catatan hanya untuk sesi berstatus Berlangsung/Selesai
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus Guru BK ---------- */
if (!boleh(array('admin', 'bk'))) {
    flash_err('Khusus Guru BK.');
    header('Location: dashboard.php');
    exit;
}

/* ---------- Kunci enkripsi catatan BK ---------- */
if (!defined('BK_KUNCI')) {
    define('BK_KUNCI', 'BK-Portal-Sekolah-2025-KunciRahasia');
}

function bk_enkripsi($teks) {
    $iv = random_bytes(16);
    return base64_encode($iv) . '::' . base64_encode(openssl_encrypt($teks, 'aes-256-cbc', BK_KUNCI, OPENSSL_RAW_DATA, $iv));
}

function bk_dekripsi($data) {
    $bagian = explode('::', (string) $data);
    if (count($bagian) !== 2) { return ''; }
    $hasil = openssl_decrypt($bagian[1], 'aes-256-cbc', BK_KUNCI, OPENSSL_RAW_DATA, base64_decode($bagian[0]));
    return ($hasil === false) ? '' : $hasil;
}

/* ---------- Badge status sesi ---------- */
function badge_status_sesi($status) {
    if ($status === 'Menunggu')    { return badge_pill('Menunggu', 'amber'); }
    if ($status === 'Berlangsung') { return badge_pill('Berlangsung', 'sky'); }
    if ($status === 'Selesai')     { return badge_pill('Selesai', 'emerald'); }
    if ($status === 'Batal')       { return badge_pill('Batal', 'slate'); }
    return badge_pill((string) $status, 'slate');
}

/* ============================================================
 * PROSES POST: SIMPAN / EDIT CATATAN
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi        = isset($_POST['aksi']) ? trim((string) $_POST['aksi']) : '';
    $sesi_id_p   = isset($_POST['sesi_id']) ? (int) $_POST['sesi_id'] : 0;
    $isi         = isset($_POST['isi']) ? trim((string) $_POST['isi']) : '';

    if ($aksi === 'simpan_catatan' || $aksi === 'edit_catatan') {

        /* Validasi sesi */
        $stmt = mysqli_prepare($koneksi, "SELECT id, status, guru_id FROM bkuks_sesi WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $sesi_id_p);
        mysqli_stmt_execute($stmt);
        $sesiP = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$sesiP) {
            flash_err('Sesi tidak ditemukan.');
        } elseif (!in_array($sesiP['status'], array('Berlangsung', 'Selesai'), true)) {
            flash_err('Catatan hanya dapat dibuat untuk sesi berstatus Berlangsung / Selesai.');
        } elseif ($isi === '') {
            flash_err('Isi catatan tidak boleh kosong.');
        } elseif ($aksi === 'simpan_catatan') {
            /* Buat catatan baru: hanya role bk yang menangani sesi */
            if ($admin_role !== 'bk') {
                flash_err('Hanya Guru BK yang dapat membuat catatan kasus.');
            } elseif (!($sesiP['guru_id'] === null || (int) $sesiP['guru_id'] === $admin_id)) {
                flash_err('Hanya Guru BK yang menangani sesi ini yang dapat membuat catatan.');
            } else {
                $stmtC = mysqli_prepare($koneksi, "SELECT id FROM bkuks_catatan WHERE sesi_id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtC, 'i', $sesi_id_p);
                mysqli_stmt_execute($stmtC);
                $sudah = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtC));

                if ($sudah) {
                    flash_err('Catatan untuk sesi ini sudah ada. Gunakan tombol Edit untuk mengubahnya.');
                } else {
                    $terenkripsi = bk_enkripsi($isi);
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO bkuks_catatan (sesi_id, guru_id, isi) VALUES (?, ?, ?)");
                    mysqli_stmt_bind_param($ins, 'iis', $sesi_id_p, $admin_id, $terenkripsi);
                    if (mysqli_stmt_execute($ins)) {
                        flash_ok('Catatan kasus tersimpan <b>terenkripsi (AES-256-CBC)</b> dan hanya dapat dibuka oleh Anda sebagai pemilik.');
                    } else {
                        flash_err('Gagal menyimpan catatan.');
                    }
                }
            }
        } else {
            /* Edit catatan: hanya pemilik catatan */
            $terenkripsi = bk_enkripsi($isi);
            $upd = mysqli_prepare($koneksi,
                "UPDATE bkuks_catatan SET isi = ?, updated_at = NOW() WHERE sesi_id = ? AND guru_id = ?");
            mysqli_stmt_bind_param($upd, 'sii', $terenkripsi, $sesi_id_p, $admin_id);
            if (mysqli_stmt_execute($upd) && mysqli_stmt_affected_rows($upd) > 0) {
                flash_ok('Catatan kasus berhasil diperbarui dan disimpan ulang terenkripsi.');
            } else {
                flash_err('Hanya pemilik catatan yang dapat mengubah isinya.');
            }
        }
        header('Location: bk_catatan.php?sesi=' . $sesi_id_p);
        exit;
    }

    header('Location: bk_catatan.php');
    exit;
}

/* ============================================================
 * GET: DETAIL SESI + CATATAN
 * ============================================================ */
$sesi_id = isset($_GET['sesi']) ? (int) $_GET['sesi'] : 0;

$sesi = null;
if ($sesi_id > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT s.id, s.tanggal, s.jam, s.status, s.sumber, s.keluhan, s.guru_id,
                u.nama AS siswa_nama, u.identitas, kl.nama AS kelas_nama,
                a.nama AS guru_nama
         FROM bkuks_sesi s
         JOIN users u ON u.id = s.user_id
         LEFT JOIN kelas kl ON kl.id = u.kelas_id
         LEFT JOIN admins a ON a.id = s.guru_id
         WHERE s.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $sesi_id);
    mysqli_stmt_execute($stmt);
    $sesi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$status_sesi_ok = ($sesi && ($sesi['status'] === 'Berlangsung' || $sesi['status'] === 'Selesai'));

$catatan = null;
if ($status_sesi_ok) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT c.id, c.guru_id, c.isi, c.created_at, c.updated_at, a.nama AS pemilik_nama
         FROM bkuks_catatan c
         LEFT JOIN admins a ON a.id = c.guru_id
         WHERE c.sesi_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $sesi_id);
    mysqli_stmt_execute($stmt);
    $catatan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

$pemilik     = ($catatan && (int) $catatan['guru_id'] === $admin_id);
$boleh_buat  = ($sesi && $status_sesi_ok && !$catatan && $admin_role === 'bk'
                && ($sesi['guru_id'] === null || (int) $sesi['guru_id'] === $admin_id));
$isi_terbuka = $pemilik ? bk_dekripsi($catatan['isi']) : '';

/* ============================================================
 * DATA: DAFTAR SESI + STATUS CATATAN (tabel bawah)
 * ============================================================ */
$where  = array();
$types  = '';
$params = array();
if ($admin_role !== 'admin') {
    $where[]  = '(s.guru_id = ? OR s.guru_id IS NULL)';
    $types   .= 'i';
    $params[] = $admin_id;
}
$sqlWhere = (count($where) > 0) ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT s.id, s.tanggal, s.jam, s.status, s.sumber,
               u.nama AS siswa_nama, kl.nama AS kelas_nama,
               a.nama AS guru_nama,
               c.id AS catatan_id, c.guru_id AS catatan_guru_id, c.updated_at AS catatan_updated
        FROM bkuks_sesi s
        JOIN users u ON u.id = s.user_id
        LEFT JOIN kelas kl ON kl.id = u.kelas_id
        LEFT JOIN admins a ON a.id = s.guru_id
        LEFT JOIN bkuks_catatan c ON c.sesi_id = s.id
        $sqlWhere
        ORDER BY s.tanggal DESC, s.jam DESC
        LIMIT 200";

$stmt = mysqli_prepare($koneksi, $sql);
if ($stmt && count($params) > 0) {
    $refs = array($stmt, $types);
    foreach ($params as $kunci => $nilai) { $refs[] = &$params[$kunci]; }
    call_user_func_array('mysqli_stmt_bind_param', $refs);
}
if ($stmt) { mysqli_stmt_execute($stmt); $res = mysqli_stmt_get_result($stmt); } else { $res = false; }

$sesi_list = array();
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $sesi_list[] = $row; } }

$aktif    = 'bkcatatan';
$judul    = 'Catatan Kasus Privat';
$subjudul = 'Catatan konseling terenkripsi - hanya Guru BK pemilik yang dapat membuka';
require '_header.php';
?>

<!-- ================= BANNER PRIVASI ================= -->
<div class="glass rounded-2xl p-5 mb-5 border-l-4 !border-l-violet-500">
  <div class="flex items-start gap-3">
    <div class="w-10 h-10 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="lock" class="w-5 h-5 text-violet-600"></i>
    </div>
    <div>
      <h2 class="font-extrabold text-sm text-slate-800 flex items-center gap-2 flex-wrap">
        Privasi Kode Etik BK
        <span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10">AES-256-CBC</span>
      </h2>
      <p class="text-xs text-slate-500 font-medium mt-1 leading-relaxed">
        Isi catatan kasus <b>tersimpan terenkripsi</b> di database dan hanya dapat dibuka oleh <b>Guru BK pemilik catatan</b>.
        Administrator dapat melihat daftar catatan, tetapi <b>tidak dapat membuka isinya</b> — sesuai kode etik
        Bimbingan &amp; Konseling untuk melindungi kerahasiaan konseli.
      </p>
    </div>
  </div>
</div>

<?php if ($sesi_id > 0 && !$sesi): ?>
<!-- ================= SESI TIDAK DITEMUKAN ================= -->
<div class="glass rounded-2xl p-7 mb-5 text-center">
  <i data-lucide="search-x" class="w-9 h-9 text-slate-300 mx-auto"></i>
  <p class="font-extrabold text-slate-700 mt-3">Sesi tidak ditemukan</p>
  <p class="text-xs text-slate-500 font-semibold mt-1">Pilih sesi dari daftar di bawah untuk mengelola catatan kasusnya.</p>
</div>

<?php elseif ($sesi && !$status_sesi_ok): ?>
<!-- ================= STATUS SESI BELUM BOLEH ================= -->
<div class="glass rounded-2xl p-7 mb-5 text-center">
  <i data-lucide="shield-off" class="w-9 h-9 text-amber-400 mx-auto"></i>
  <p class="font-extrabold text-slate-700 mt-3">Catatan belum dapat dibuat</p>
  <p class="text-xs text-slate-500 font-semibold mt-1">
    Catatan kasus hanya untuk sesi berstatus <b>Berlangsung</b> atau <b>Selesai</b>.
    Status sesi ini: <?php echo badge_status_sesi($sesi['status']); ?>
  </p>
</div>

<?php elseif ($sesi): ?>
<!-- ================= META SESI ================= -->
<div class="glass rounded-2xl p-5 mb-5">
  <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div class="flex items-center gap-3">
      <div class="w-10 h-10 rounded-xl btn-glossy flex items-center justify-center shrink-0">
        <i data-lucide="messages-square" class="w-5 h-5 text-white"></i>
      </div>
      <div>
        <p class="text-sm font-extrabold text-slate-800"><?php echo e($sesi['siswa_nama']); ?></p>
        <p class="text-[11px] text-slate-500 font-semibold">
          <?php echo e($sesi['kelas_nama'] !== null && $sesi['kelas_nama'] !== '' ? $sesi['kelas_nama'] : '-'); ?>
          <?php echo ($sesi['identitas'] !== null && $sesi['identitas'] !== '') ? ' &bull; <span class="font-mono">' . e($sesi['identitas']) . '</span>' : ''; ?>
        </p>
      </div>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
      <?php echo badge_status_sesi($sesi['status']); ?>
      <?php echo badge_pill($sesi['sumber'], $sesi['sumber'] === 'Early Warning' ? 'rose' : (($sesi['sumber'] === 'Mandiri') ? 'sky' : 'slate')); ?>
    </div>
  </div>
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Jadwal Sesi</p>
      <p class="font-bold text-slate-700 mt-0.5"><?php echo e(tgl_id($sesi['tanggal'], false)); ?> &bull; <?php echo e($sesi['jam'] !== null && $sesi['jam'] !== '' ? substr((string) $sesi['jam'], 0, 5) : '-'); ?></p>
    </div>
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Guru BK</p>
      <p class="font-bold text-slate-700 mt-0.5"><?php echo e($sesi['guru_nama'] !== null && $sesi['guru_nama'] !== '' ? $sesi['guru_nama'] : 'Belum ditentukan'); ?></p>
    </div>
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Keluhan Awal</p>
      <p class="font-bold text-slate-700 mt-0.5 truncate" title="<?php echo e($sesi['keluhan']); ?>"><?php echo e($sesi['keluhan'] !== null && $sesi['keluhan'] !== '' ? $sesi['keluhan'] : '-'); ?></p>
    </div>
  </div>
</div>

<?php if ($catatan && $pemilik): ?>
<!-- ================= ISI CATATAN (PEMILIK) ================= -->
<div class="glass rounded-2xl p-5 mb-5 border-l-4 !border-l-emerald-500">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
    <h3 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="lock-open" class="w-4 h-4 text-emerald-600"></i> Isi Catatan Kasus
      <span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">Anda pemilik catatan</span>
    </h3>
    <button type="button" onclick="toggleEditCatatan()" class="h-9 px-3.5 rounded-xl bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-indigo-500/25 transition">
      <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Edit Catatan
    </button>
  </div>

  <div class="rounded-xl bg-slate-50 border border-slate-200 px-4 py-3 text-sm text-slate-700 leading-relaxed whitespace-pre-wrap"><?php echo e($isi_terbuka); ?></div>
  <p class="text-[10px] text-slate-400 font-semibold mt-2 flex items-center gap-1.5">
    <i data-lucide="shield-check" class="w-3 h-3 text-emerald-500"></i>
    Terakhir diubah: <?php echo e(format_tanggal($catatan['updated_at'])); ?> &bull; terenkripsi di database
  </p>

  <form method="POST" action="bk_catatan.php" id="form-edit" class="hidden mt-4 space-y-3">
    <input type="hidden" name="aksi" value="edit_catatan">
    <input type="hidden" name="sesi_id" value="<?php echo (int) $sesi['id']; ?>">
    <div>
      <label class="lbl">Ubah Isi Catatan</label>
      <textarea name="isi" rows="8" required class="inp resize-y"><?php echo e($isi_terbuka); ?></textarea>
    </div>
    <div class="flex gap-2">
      <button type="button" onclick="toggleEditCatatan()" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
      <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Perubahan
      </button>
    </div>
  </form>
</div>

<?php elseif ($catatan && !$pemilik): ?>
<!-- ================= TERKUNCI (BUKAN PEMILIK / ADMIN) ================= -->
<div class="glass rounded-2xl p-7 mb-5 text-center border-l-4 !border-l-violet-500">
  <div class="w-14 h-14 rounded-2xl bg-violet-500/10 border border-violet-400/30 flex items-center justify-center mx-auto">
    <i data-lucide="lock" class="w-7 h-7 text-violet-500"></i>
  </div>
  <p class="font-extrabold text-slate-800 mt-3 flex items-center justify-center gap-2 flex-wrap">
    TERKUNCI
    <span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10">Privasi Kode Etik BK</span>
  </p>
  <p class="text-xs text-slate-500 font-semibold mt-1.5 max-w-md mx-auto leading-relaxed">
    Isi catatan terenkripsi — hanya Guru BK pemilik yang dapat membuka.
  </p>
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-5 text-left">
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Pemilik Catatan</p>
      <p class="text-xs font-bold text-slate-700 mt-0.5"><?php echo e($catatan['pemilik_nama'] !== null && $catatan['pemilik_nama'] !== '' ? $catatan['pemilik_nama'] : 'Guru BK'); ?></p>
    </div>
    <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Terakhir Diubah</p>
      <p class="text-xs font-bold text-slate-700 mt-0.5"><?php echo e(format_tanggal($catatan['updated_at'])); ?></p>
    </div>
  </div>
</div>

<?php elseif ($boleh_buat): ?>
<!-- ================= FORM CATATAN BARU ================= -->
<div class="glass rounded-2xl p-5 mb-5 border-l-4 !border-l-emerald-500">
  <h3 class="font-extrabold text-sm flex items-center gap-2 mb-1">
    <i data-lucide="file-lock-2" class="w-4 h-4 text-emerald-600"></i> Tulis Catatan Kasus
  </h3>
  <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
    Catatan akan <b>dienkripsi AES-256-CBC</b> sebelum disimpan dan hanya dapat dibuka oleh Anda (Guru BK pemilik).
  </p>
  <form method="POST" action="bk_catatan.php" class="space-y-3">
    <input type="hidden" name="aksi" value="simpan_catatan">
    <input type="hidden" name="sesi_id" value="<?php echo (int) $sesi['id']; ?>">
    <div>
      <label class="lbl">Isi Catatan Kasus *</label>
      <textarea name="isi" rows="8" required class="inp resize-y"
                placeholder="mis. Hasil konseling, masalah utama, rencana tindak lanjut, kesepakatan bersama konseli..."></textarea>
    </div>
    <div class="flex justify-end">
      <button type="submit" class="h-11 px-6 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Catatan (Terenkripsi)
      </button>
    </div>
  </form>
</div>

<?php else: ?>
<!-- ================= CATATAN BELUM ADA ================= -->
<div class="glass rounded-2xl p-7 mb-5 text-center">
  <i data-lucide="file-lock-2" class="w-9 h-9 text-slate-300 mx-auto"></i>
  <p class="font-extrabold text-slate-700 mt-3">Catatan belum dibuat</p>
  <p class="text-xs text-slate-500 font-semibold mt-1 max-w-md mx-auto leading-relaxed">
    <?php if ($admin_role === 'admin'): ?>
    Administrator tidak dapat membuat catatan kasus — menunggu Guru BK yang menangani sesi ini.
    <?php else: ?>
    Hanya Guru BK yang menangani sesi ini yang dapat membuat catatan kasusnya.
    <?php endif; ?>
  </p>
</div>
<?php endif; ?>

<?php endif; ?>

<!-- ================= DAFTAR SESI + STATUS CATATAN ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="folder-lock" class="w-4 h-4 text-violet-500"></i> Daftar Sesi &amp; Status Catatan
      <span class="badge border-violet-300 text-violet-600 bg-violet-50"><?php echo count($sesi_list); ?> sesi</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-catatan" type="text" placeholder="Cari siswa / guru BK..."
             class="w-48 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-violet-400/60 transition-all">
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[880px]" id="tabel-catatan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Guru BK</th>
          <th class="px-3 py-3 font-extrabold">Status Sesi</th>
          <th class="px-3 py-3 font-extrabold">Catatan</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($sesi_list) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada sesi konseling.</td></tr>
        <?php endif; ?>
        <?php foreach ($sesi_list as $s):
            $punya_catatan = ($s['catatan_id'] !== null);
            $buka_boleh    = ($admin_role === 'bk' && ($s['status'] === 'Berlangsung' || $s['status'] === 'Selesai')
                              && (!$punya_catatan || (int) $s['catatan_guru_id'] === $admin_id));
        ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition <?php echo ($sesi_id === (int) $s['id']) ? '!bg-violet-50' : ''; ?>">
          <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs" data-nilai="<?php echo e(tgl_id($s['tanggal'], false)); ?>">
            <?php echo e(tgl_id($s['tanggal'], false)); ?>
            <span class="block text-[10px] text-slate-400 font-semibold"><?php echo e($s['jam'] !== null && $s['jam'] !== '' ? substr((string) $s['jam'], 0, 5) : '-'); ?></span>
          </td>
          <td class="px-3 py-3 font-bold text-slate-800 text-xs">
            <?php echo e($s['siswa_nama']); ?>
            <span class="block text-[10px] text-slate-400 font-semibold"><?php echo e($s['kelas_nama'] !== null && $s['kelas_nama'] !== '' ? $s['kelas_nama'] : '-'); ?></span>
          </td>
          <td class="px-3 py-3 text-slate-600 text-xs font-semibold"><?php echo e($s['guru_nama'] !== null && $s['guru_nama'] !== '' ? $s['guru_nama'] : 'Belum ditentukan'); ?></td>
          <td class="px-3 py-3"><?php echo badge_status_sesi($s['status']); ?></td>
          <td class="px-3 py-3">
            <?php if ($punya_catatan): ?>
            <span class="badge border-violet-400/40 text-violet-600 bg-violet-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Ada</span>
            <span class="block text-[10px] text-slate-400 font-semibold mt-1"><?php echo e(format_tanggal($s['catatan_updated'])); ?></span>
            <?php elseif ($s['status'] === 'Berlangsung' || $s['status'] === 'Selesai'): ?>
            <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Belum ada</span>
            <?php else: ?>
            <span class="text-[10px] text-slate-400 font-semibold">-</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <?php if ($buka_boleh): ?>
              <a href="bk_catatan.php?sesi=<?php echo (int) $s['id']; ?>" title="Buka / buat catatan"
                 class="h-8 px-3 rounded-lg bg-violet-500/10 border border-violet-400/30 text-violet-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-violet-500/25 transition">
                <i data-lucide="<?php echo $punya_catatan ? 'lock-open' : 'file-pen'; ?>" class="w-3.5 h-3.5"></i>
                <?php echo $punya_catatan ? 'Buka' : 'Buat'; ?>
              </a>
              <?php elseif ($punya_catatan): ?>
              <span class="badge border-slate-300 text-slate-500 bg-slate-50"><i data-lucide="lock" class="w-3 h-3"></i> Terkunci</span>
              <?php else: ?>
              <span class="text-[10px] text-slate-400 font-semibold">-</span>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-catatan',
  cari: '#cari-catatan',
  kolomNoSort: [5],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* Tampilkan / sembunyikan form edit catatan (pemilik) */
function toggleEditCatatan() {
  var f = document.getElementById('form-edit');
  if (!f) return;
  f.classList.toggle('hidden');
  if (!f.classList.contains('hidden')) {
    f.querySelector('textarea').focus();
  }
}
</script>

<?php require '_footer.php'; ?>
