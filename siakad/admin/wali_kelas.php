<?php
/* ============================================================
 * SIAKAD - admin/wali_kelas.php
 * PENETAPAN WALI KELAS (peran: admin, kurikulum)
 * ------------------------------------------------------------
 * Menu khusus Waka Kurikulum untuk menetapkan / mengganti /
 * mengosongkan wali kelas tiap rombel (kolom kelas.wali_id).
 *
 *   - Wali kelas diambil dari tabel admins (akun peran guru,
 *     kurikulum, atau admin) - data yang sama dipakai:
 *       * aplikasi SIAKAD  : dasbor "Anak Didik & Catatan"
 *                            (guru_wali.php) + catatan pembinaan
 *       * aplikasi Presensi: data rombel & rekap
 *       * alur WA poin     : WA pembinaan awal dikirim ke
 *                            nomor WA wali kelas
 *   - Satu guru boleh memegang lebih dari satu rombel.
 *   - DataTables: pencarian, sorting, pagination
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Penetapan wali kelas milik <b>Waka Kurikulum</b> &amp; Administrator.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi     = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
    $wali_id  = (int) (isset($_POST['wali_id']) ? $_POST['wali_id'] : 0);
    $taForm   = (int) (isset($_POST['ta']) ? $_POST['ta'] : 0);

    $balik = 'wali_kelas.php' . ($taForm > 0 ? '?ta=' . $taForm : '');

    if ($aksi === 'tetapkan') {
        if ($kelas_id <= 0) {
            flash_err('Kelas tidak valid.');
        } else {
            $qK = mysqli_prepare($koneksi, "SELECT nama FROM kelas WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($qK, 'i', $kelas_id);
            mysqli_stmt_execute($qK);
            $kelas = mysqli_fetch_assoc(mysqli_stmt_get_result($qK));

            if ($wali_id > 0) {
                $qW = mysqli_prepare($koneksi,
                    "SELECT nama, role FROM admins WHERE id = ? AND role IN ('guru','kurikulum','admin') LIMIT 1");
                mysqli_stmt_bind_param($qW, 'i', $wali_id);
                mysqli_stmt_execute($qW);
                $wali = mysqli_fetch_assoc(mysqli_stmt_get_result($qW));

                if (!$wali) {
                    flash_err('Wali harus akun staf/guru dari menu Akun Staf Sistem (peran guru/kurikulum/admin).');
                } else {
                    $upd = mysqli_prepare($koneksi, "UPDATE kelas SET wali_id = ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, 'ii', $wali_id, $kelas_id);
                    if (mysqli_stmt_execute($upd)) {
                        flash_ok('Wali kelas <b>' . e($kelas['nama']) . '</b> kini <b>' . e($wali['nama']) . '</b>. Dasbor Anak Didik &amp; WA pembinaan awal otomatis mengikuti.');
                    } else {
                        flash_err('Gagal menetapkan wali kelas.');
                    }
                }
            } else {
                $upd = mysqli_prepare($koneksi, "UPDATE kelas SET wali_id = NULL WHERE id = ?");
                mysqli_stmt_bind_param($upd, 'i', $kelas_id);
                if (mysqli_stmt_execute($upd)) {
                    flash_ok('Wali kelas <b>' . e($kelas['nama']) . '</b> dikosongkan.');
                } else {
                    flash_err('Gagal mengosongkan wali kelas.');
                }
            }
        }
        header('Location: ' . $balik); exit;
    }

    header('Location: ' . $balik); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* tahun ajaran + filter (sama pola dengan penugasan.php) */
$daftar_ta = array();
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester, aktif FROM tahun_ajaran ORDER BY id DESC");
while ($r = mysqli_fetch_assoc($rTA)) { $daftar_ta[] = $r; }

$taAktifId = 0;
foreach ($daftar_ta as $t) { if ((int) $t['aktif'] === 1) { $taAktifId = (int) $t['id']; break; } }

$taId = (int) (isset($_GET['ta']) ? $_GET['ta'] : 0);
if ($taId <= 0) { $taId = $taAktifId; }
if ($taId <= 0 && count($daftar_ta) > 0) { $taId = (int) $daftar_ta[0]['id']; }

$nama_ta = '';
foreach ($daftar_ta as $t) { if ((int) $t['id'] === $taId) { $nama_ta = $t['nama'] . ' - ' . $t['semester']; break; } }

/* daftar kelas + wali saat ini */
$daftar_kelas = array();
if ($taId > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT k.id, k.nama, k.tingkat, k.wali_id,
                a.nama AS wali_nama, a.role AS wali_role, a.no_wa AS wali_wa,
                (SELECT COUNT(*) FROM kelas_anggota ka JOIN users u ON u.id = ka.user_id
                  WHERE ka.kelas_id = k.id AND ka.is_current = 1 AND u.status_aktif = 'aktif') AS jml_siswa
         FROM kelas k
         LEFT JOIN admins a ON a.id = k.wali_id
         WHERE k.tahun_ajaran_id = ?
         ORDER BY k.tingkat ASC, k.nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $taId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }
}

/* kandidat wali (staf/guru dari tabel admins) - username
   ditampilkan agar akun dengan nama sama mudah dibedakan */
$kandidat = array();
$res = mysqli_query($koneksi,
    "SELECT id, nama, username, role, no_wa FROM admins WHERE role IN ('guru','kurikulum','admin') ORDER BY nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $kandidat[] = $r; }

/* ---------- Panel DAFTAR SISWA (?siswa=ID kelas) ----------
   Waka Kurikulum dapat melihat isi rombel langsung dari menu
   Wali Kelas tanpa harus membuka aplikasi Presensi. */
$roster_kelas = null;
$roster_siswa = array();
$roster_id = (int) (isset($_GET['siswa']) ? $_GET['siswa'] : 0);
if ($roster_id > 0) {
    foreach ($daftar_kelas as $k) {
        if ((int) $k['id'] === $roster_id) { $roster_kelas = $k; break; }
    }
    if ($roster_kelas) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.no_wa,
                    u.status_aktif, u.poin_pelanggaran, u.poin_prestasi
             FROM kelas_anggota ka
             JOIN users u ON u.id = ka.user_id
             WHERE ka.kelas_id = ? AND ka.is_current = 1 AND u.jenis = 'Siswa'
             ORDER BY u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'i', $roster_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) { $roster_siswa[] = $r; }
        mysqli_stmt_close($stmt);
    }
}

$aktif    = 'walikelas';
$judul    = 'Wali Kelas';
$subjudul = 'Penetapan wali kelas per rombel oleh Waka Kurikulum (berlaku di SIAKAD, Presensi &amp; WA pembinaan)';
require_once '_header.php';
?>

<!-- ---------- Info ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex items-start gap-3 border border-violet-200/70 bg-violet-50/60">
  <span class="w-9 h-9 rounded-xl bg-violet-500/10 border border-violet-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="info" class="w-4.5 h-4.5 text-violet-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    Wali kelas yang ditetapkan di sini otomatis: memunculkan menu <b>Anak Didik &amp; Catatan</b> pada akunnya di SIAKAD,
    ditampilkan di data rombel aplikasi Presensi, dan menjadi penerima <b>WA pembinaan awal</b> ketika poin anak didiknya
    mendekati ambang BK (dikirim dari aplikasi Presensi). Pastikan akun wali memiliki <b>nomor WhatsApp</b>
    (diatur di menu Akun Staf Sistem aplikasi Presensi).
  </div>
</div>

<?php if ($roster_kelas !== null): ?>
<!-- ---------- PANEL DAFTAR SISWA KELAS ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="users" class="w-5 h-5 text-violet-600"></i>
      Daftar Siswa Rombel <?php echo e($roster_kelas['nama']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($roster_siswa); ?> siswa</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <?php tombol_laporan_format('laporan.php?jenis=siswa_kelas&kelas=' . $roster_id . '&ta=' . $taId, 'Cetak Daftar Siswa'); ?>
      <a href="wali_kelas.php<?php echo ($taId > 0 ? '?ta=' . $taId : ''); ?>"
         class="h-9 px-3 rounded-xl glass glass-hover text-[11px] font-extrabold inline-flex items-center gap-1.5 text-slate-600">
        <i data-lucide="x" class="w-3.5 h-3.5"></i> Tutup Daftar
      </a>
    </div>
  </div>
  <p class="text-[11.5px] text-slate-500 font-semibold mb-4">
    Wali Kelas saat ini:
    <b class="text-slate-700"><?php echo ($roster_kelas['wali_nama'] !== null && $roster_kelas['wali_nama'] !== '') ? e($roster_kelas['wali_nama']) : 'belum ditetapkan'; ?></b>
    &bull; akun ini yang akan melihat rombel pada dasbor "Anak Didik &amp; Catatan" dan menerima WA pembinaan awal.
  </p>
  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[720px]" id="tabel-roster">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama Siswa</th>
          <th class="px-3 py-3 font-extrabold">NIS/NISN</th>
          <th class="px-3 py-3 font-extrabold">L/P</th>
          <th class="px-3 py-3 font-extrabold">Poin Pelanggaran</th>
          <th class="px-3 py-3 font-extrabold">Poin Prestasi</th>
          <th class="px-3 py-3 font-extrabold">WhatsApp</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($roster_siswa) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada siswa pada rombel ini. Tempatkan siswa lewat menu Kelas &amp; Rombel (aplikasi Presensi).</td></tr>
        <?php endif; ?>
        <?php foreach ($roster_siswa as $s): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($s['nama']); ?></td>
          <td class="px-3 py-3 text-xs font-mono font-semibold text-slate-500"><?php echo e((string) $s['identitas']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e((string) $s['jenis_kelamin']); ?>"><?php echo badge_pill(($s['jenis_kelamin'] === 'P') ? 'P' : 'L', ($s['jenis_kelamin'] === 'P') ? 'pink' : 'sky'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $s['poin_pelanggaran']; ?>"><span class="text-xs font-extrabold <?php echo (int) $s['poin_pelanggaran'] > 0 ? 'text-rose-600' : 'text-slate-400'; ?>"><?php echo (int) $s['poin_pelanggaran']; ?></span></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $s['poin_prestasi']; ?>"><span class="text-xs font-extrabold text-emerald-600">+<?php echo (int) $s['poin_prestasi']; ?></span></td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600"><?php echo ((string) $s['no_wa'] !== '') ? e((string) $s['no_wa']) : '<span class=\'text-slate-400\'>-</span>'; ?></td>
          <td class="px-3 py-3"><?php echo badge_status_warga($s['status_aktif']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="user-check" class="w-5 h-5 text-violet-600"></i> Rombel &amp; Wali Kelas
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_kelas); ?> rombel</span>
      <?php if ($nama_ta !== ''): ?><span class="badge border-violet-300 text-violet-700 bg-violet-50"><?php echo e($nama_ta); ?></span><?php endif; ?>
    </h2>
    <?php if (count($daftar_ta) > 1): ?>
    <div class="flex flex-wrap items-center gap-1.5">
      <?php foreach ($daftar_ta as $t): ?>
      <a href="wali_kelas.php?ta=<?php echo (int) $t['id']; ?>"
         class="h-9 px-3 rounded-xl text-[11px] font-extrabold inline-flex items-center gap-1.5 transition border <?php echo ((int) $t['id'] === $taId)
             ? 'bg-violet-500/10 border-violet-400/40 text-violet-700'
             : 'glass glass-hover text-slate-600'; ?>">
        <?php echo e($t['nama']); ?><?php echo ((int) $t['aktif'] === 1) ? ' <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>' : ''; ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[860px]" id="tabel-walikelas">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Tingkat</th>
          <th class="px-3 py-3 font-extrabold">Siswa Aktif</th>
          <th class="px-3 py-3 font-extrabold">Wali Kelas Saat Ini</th>
          <th class="px-3 py-3 font-extrabold text-right">Tetapkan Wali</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_kelas) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada rombel pada tahun ajaran ini. Buat kelas di aplikasi Presensi (menu Kelas &amp; Rombel).</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_kelas as $k): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $k['id']; ?>"
            data-nama="<?php echo e($k['nama']); ?>"
            data-tingkat="<?php echo e($k['tingkat']); ?>"
            data-jml="<?php echo (int) $k['jml_siswa']; ?>"
            data-wali_id="<?php echo (int) $k['wali_id']; ?>"
            data-wali_nama="<?php echo e(($k['wali_nama'] !== null && $k['wali_nama'] !== '') ? $k['wali_nama'] : ''); ?>">
          <td class="px-3 py-3 font-extrabold text-slate-800" data-nilai="<?php echo e($k['nama']); ?>"><?php echo e($k['nama']); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $k['tingkat']; ?>">
            <span class="badge border-cyan-300 text-cyan-700 bg-cyan-50">Tingkat <?php echo e($k['tingkat']); ?></span>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600" data-nilai="<?php echo (int) $k['jml_siswa']; ?>"><?php echo (int) $k['jml_siswa']; ?> siswa</td>
          <td class="px-3 py-3" data-nilai="<?php echo e(($k['wali_nama'] !== null && $k['wali_nama'] !== '') ? $k['wali_nama'] : '-'); ?>">
            <?php if ($k['wali_nama'] !== null && $k['wali_nama'] !== ''): ?>
            <p class="text-xs font-bold text-slate-700"><?php echo e($k['wali_nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e(label_peran($k['wali_role'])); ?><?php echo ((string) $k['wali_wa'] !== '') ? ' &bull; WA ' . e((string) $k['wali_wa']) : ' &bull; WA belum diisi'; ?></p>
            <?php else: ?>
            <span class="text-[11px] text-amber-600 font-bold">belum ditetapkan</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <a href="wali_kelas.php?siswa=<?php echo (int) $k['id']; ?><?php echo ($taId > 0 ? '&amp;ta=' . $taId : ''); ?>" title="Lihat daftar siswa rombel ini"
                 class="h-9 px-3 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-700 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-sky-500/25 transition">
                <i data-lucide="users" class="w-3.5 h-3.5"></i> Siswa
              </a>
              <select id="pilih-wali-<?php echo (int) $k['id']; ?>" class="inp !h-9 !text-[11px] w-48">
                <option value="0">- kosongkan wali -</option>
                <?php foreach ($kandidat as $c): ?>
                <?php $labelKandidat = $c['nama'] . ((string) $c['username'] !== '' ? ' (' . $c['username'] . ')' : '') . ' - ' . label_peran($c['role']); ?>
                <option value="<?php echo (int) $c['id']; ?>" <?php echo ((int) $k['wali_id'] === (int) $c['id']) ? 'selected' : ''; ?>>
                  <?php echo e($labelKandidat); ?>
                </option>
                <?php endforeach; ?>
              </select>
              <form method="POST" action="wali_kelas.php" onsubmit="return confirm('Terapkan wali kelas untuk rombel ini?');">
                <input type="hidden" name="aksi" value="tetapkan">
                <input type="hidden" name="ta" value="<?php echo $taId; ?>">
                <input type="hidden" name="kelas_id" value="<?php echo (int) $k['id']; ?>">
                <input type="hidden" name="wali_id" id="wali-terpilih-<?php echo (int) $k['id']; ?>" value="<?php echo (int) $k['wali_id']; ?>">
                <button type="submit" title="Simpan wali kelas"
                        class="h-9 px-3 rounded-lg bg-violet-500/10 border border-violet-400/30 text-violet-700 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-violet-500/25 transition">
                  <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan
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

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-walikelas',
  kolomNoSort: [4],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});
initTabel({
  tabel: '#tabel-roster',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 25
});

/* ---------- Sinkron pilihan dropdown ke input hidden per baris ---------- */
<?php foreach ($daftar_kelas as $k): ?>
(function () {
  var sel = document.getElementById('pilih-wali-<?php echo (int) $k['id']; ?>');
  var hid = document.getElementById('wali-terpilih-<?php echo (int) $k['id']; ?>');
  if (sel && hid) {
    sel.addEventListener('change', function () { hid.value = sel.value; });
  }
})();
<?php endforeach; ?>
</script>

<?php require_once '_footer.php'; ?>
