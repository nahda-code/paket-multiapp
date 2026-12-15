<?php
/* ============================================================
 * SIAKAD - admin/guru_wali_siswa.php
 * GURU WALI PENDAMPING (peran: admin, kurikulum)
 * ------------------------------------------------------------
 * Waka Kurikulum menetapkan GURU WALI pendamping untuk siswa
 * tertentu, selain wali kelas. Mengikuti konsep guru wali
 * pemerintah: satu guru membimbing beberapa siswa (bukan satu
 * rombel) - pendampingan akademik & karakter, pemantauan
 * perkembangan, serta komunikasi dengan orang tua.
 *
 *   - Tabel guru_wali_siswa: satu siswa = satu guru wali
 *     (penugasan ulang otomatis memindahkan pembinaan).
 *   - Siswa binaan otomatis muncul di dasbor "Siswa Binaan"
 *     guru (siswa_binaan.php) dan ikut terlibat di aplikasi
 *     BK & UKS.
 *   - Setiap pelanggaran/aktivitas poin siswa binaan juga
 *     dinotifikasikan (WA) ke guru wali, layaknya wali kelas
 *     (diproses aplikasi Presensi pada poin_proses_wa_ambang).
 *   - DataTables: pencarian, sorting, pagination
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Penugasan guru wali milik <b>Waka Kurikulum</b> &amp; Administrator.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $guru_id = (int) (isset($_POST['guru_id']) ? $_POST['guru_id'] : 0);
    $taForm  = (int) (isset($_POST['ta']) ? $_POST['ta'] : 0);
    $balik   = 'guru_wali_siswa.php' . ($taForm > 0 ? '?ta=' . $taForm : '');

    /* ---------- 1. Tugaskan guru wali pada siswa terpilih ---------- */
    if ($aksi === 'tugaskan') {
        $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $fokus    = isset($_POST['fokus']) ? trim((string) $_POST['fokus']) : '';
        $ids      = isset($_POST['user_ids']) && is_array($_POST['user_ids']) ? $_POST['user_ids'] : array();

        $qG = mysqli_prepare($koneksi,
            "SELECT nama, role FROM admins WHERE id = ? AND role IN ('guru','kurikulum') LIMIT 1");
        mysqli_stmt_bind_param($qG, 'i', $guru_id);
        mysqli_stmt_execute($qG);
        $guru = mysqli_fetch_assoc(mysqli_stmt_get_result($qG));
        mysqli_stmt_close($qG);

        if (!$guru) {
            flash_err('Guru wali harus akun berperan <b>Guru</b> (atau Waka Kurikulum) dari menu Akun Staf Sistem.');
        } elseif (count($ids) === 0) {
            flash_err('Pilih minimal satu siswa untuk ditugaskan.');
        } else {
            $baru = 0; $pindah = 0; $gagal = 0;
            $fokusNull = ($fokus !== '') ? $fokus : null;
            foreach ($ids as $uidRaw) {
                $uid = (int) $uidRaw;
                if ($uid <= 0) { continue; }

                /* Siswa harus aktif */
                $qS = mysqli_prepare($koneksi,
                    "SELECT nama FROM users WHERE id = ? AND jenis = 'Siswa' AND status_aktif = 'aktif' LIMIT 1");
                mysqli_stmt_bind_param($qS, 'i', $uid);
                mysqli_stmt_execute($qS);
                $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($qS));
                mysqli_stmt_close($qS);
                if (!$siswa) { $gagal++; continue; }

                /* Cek pembinaan lama (satu siswa satu guru wali) */
                $qC = mysqli_prepare($koneksi, "SELECT guru_id FROM guru_wali_siswa WHERE user_id = ? LIMIT 1");
                mysqli_stmt_bind_param($qC, 'i', $uid);
                mysqli_stmt_execute($qC);
                $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($qC));
                mysqli_stmt_close($qC);

                if ($lama && (int) $lama['guru_id'] === $guru_id) { continue; } /* sudah milik guru ini */

                $up = mysqli_prepare($koneksi,
                    "INSERT INTO guru_wali_siswa (guru_id, user_id, tahun_ajaran_id, catatan_tugas)
                     VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE guru_id = VALUES(guru_id),
                        tahun_ajaran_id = VALUES(tahun_ajaran_id),
                        catatan_tugas   = VALUES(catatan_tugas)");
                mysqli_stmt_bind_param($up, 'iiis', $guru_id, $uid, $taForm, $fokusNull);
                if (mysqli_stmt_execute($up)) {
                    if ($lama) { $pindah++; } else { $baru++; }
                } else {
                    $gagal++;
                }
                mysqli_stmt_close($up);
            }

            $pesan = 'Penugasan guru wali <b>' . e($guru['nama']) . '</b>: ';
            $bagian = array();
            if ($baru > 0)   { $bagian[] = '<b>' . $baru . '</b> siswa baru dibina'; }
            if ($pindah > 0) { $bagian[] = '<b>' . $pindah . '</b> siswa dipindahkan (sebelumnya guru wali lain)'; }
            if ($gagal > 0)  { $bagian[] = '<b>' . $gagal . '</b> gagal'; }
            $pesan .= count($bagian) > 0 ? implode(', ', $bagian) . '.' : 'tidak ada perubahan (semua sudah ditugaskan).';
            if ($baru > 0 || $pindah > 0) {
                $pesan .= ' Siswa binaan kini tampil pada dasbor <b>Siswa Binaan</b> guru dan menerima notifikasi pelanggaran seperti wali kelas.';
            }
            if ($baru > 0 || $pindah > 0) { flash_ok($pesan); } else { flash_err($pesan); }
        }
        header('Location: ' . $balik); exit;
    }

    /* ---------- 2. Lepas satu penugasan ---------- */
    if ($aksi === 'lepas') {
        $relasi_id = (int) (isset($_POST['relasi_id']) ? $_POST['relasi_id'] : 0);
        $stmt = mysqli_prepare($koneksi,
            "SELECT gw.id, u.nama AS siswa, a.nama AS guru
             FROM guru_wali_siswa gw
             JOIN users u ON u.id = gw.user_id
             JOIN admins a ON a.id = gw.guru_id
             WHERE gw.id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $relasi_id);
        mysqli_stmt_execute($stmt);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($lama) {
            $del = mysqli_prepare($koneksi, "DELETE FROM guru_wali_siswa WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $relasi_id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Siswa <b>' . e($lama['siswa']) . '</b> dilepas dari guru wali <b>' . e($lama['guru']) . '</b>.');
            } else {
                flash_err('Gagal melepas penugasan.');
            }
            mysqli_stmt_close($del);
        } else {
            flash_err('Data penugasan tidak ditemukan.');
        }
        header('Location: ' . $balik); exit;
    }

    /* ---------- 3. Lepas SEMUA siswa binaan seorang guru ---------- */
    if ($aksi === 'lepas_guru') {
        $qG = mysqli_prepare($koneksi, "SELECT nama FROM admins WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($qG, 'i', $guru_id);
        mysqli_stmt_execute($qG);
        $guru = mysqli_fetch_assoc(mysqli_stmt_get_result($qG));
        mysqli_stmt_close($qG);

        if ($guru) {
            $del = mysqli_prepare($koneksi, "DELETE FROM guru_wali_siswa WHERE guru_id = ?");
            mysqli_stmt_bind_param($del, 'i', $guru_id);
            if (mysqli_stmt_execute($del) && mysqli_stmt_affected_rows($del) > 0) {
                flash_ok('Semua siswa binaan guru wali <b>' . e($guru['nama']) . '</b> dilepas.');
            } else {
                flash_err('Tidak ada siswa binaan pada guru wali tersebut.');
            }
            mysqli_stmt_close($del);
        } else {
            flash_err('Guru wali tidak ditemukan.');
        }
        header('Location: ' . $balik); exit;
    }

    header('Location: ' . $balik); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* tahun ajaran + filter (sama pola dengan wali_kelas.php) */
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

/* kandidat guru wali: akun berperan guru (kurikulum juga boleh) */
$kandidat_guru = array();
$res = mysqli_query($koneksi,
    "SELECT id, nama, username, role, no_wa FROM admins
     WHERE role IN ('guru','kurikulum')
     ORDER BY nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $kandidat_guru[] = $r; }

/* daftar kelas (filter TA aktif) untuk pemilihan rombel */
$daftar_kelas = array();
if ($taId > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT k.id, k.nama, k.tingkat FROM kelas k WHERE k.tahun_ajaran_id = ? ORDER BY k.tingkat ASC, k.nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $taId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }
    mysqli_stmt_close($stmt);
}

/* semua penugasan guru wala saat ini */
$penugasan = array();
$guru_wala_stat = array(); /* [guru_id] = jumlah binaan */
$qT = mysqli_query($koneksi, "SHOW TABLES LIKE 'guru_wali_siswa'");
if ($qT && mysqli_num_rows($qT) > 0) {
    $res = mysqli_query($koneksi,
        "SELECT gw.id, gw.guru_id, gw.user_id, gw.catatan_tugas, gw.created_at,
                u.nama AS siswa, u.identitas, u.poin_pelanggaran, u.poin_prestasi,
                a.nama AS guru_nama, a.no_wa AS guru_wa,
                ka.kelas_id, kl.nama AS kelas_nama
         FROM guru_wali_siswa gw
         JOIN admins a ON a.id = gw.guru_id
         JOIN users u ON u.id = gw.user_id
         LEFT JOIN kelas_anggota ka ON ka.user_id = u.id AND ka.is_current = 1
         LEFT JOIN kelas kl ON kl.id = ka.kelas_id
         ORDER BY a.nama ASC, u.nama ASC");
    while ($r = mysqli_fetch_assoc($res)) {
        $penugasan[] = $r;
        $gid = (int) $r['guru_id'];
        if (!isset($guru_wala_stat[$gid])) {
            $guru_wala_stat[$gid] = array('nama' => $r['guru_nama'], 'wa' => $r['guru_wa'], 'jml' => 0);
        }
        $guru_wala_stat[$gid]['jml']++;
    }
}

/* ringkasan warga sekolah */
$jml_siswa_aktif = 0;
$res = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM users WHERE jenis = 'Siswa' AND status_aktif = 'aktif'");
if ($res && ($r = mysqli_fetch_assoc($res))) { $jml_siswa_aktif = (int) $r['c']; }
$jml_terbina = count($penugasan);
$jml_guru_wali = count($guru_wala_stat);

/* ---------- Mode FORM PENUGASAN (?guru=ID&kelas=ID) ---------- */
$form_guru  = null;
$form_kelas = null;
$form_siswa = array();
$fg = (int) (isset($_GET['guru']) ? $_GET['guru'] : 0);
$fk = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
if ($fg > 0 && $fk > 0) {
    foreach ($kandidat_guru as $g) { if ((int) $g['id'] === $fg) { $form_guru = $g; break; } }
    foreach ($daftar_kelas as $k)  { if ((int) $k['id'] === $fk) { $form_kelas = $k; break; } }

    if ($form_guru && $form_kelas) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.poin_pelanggaran,
                    gw.guru_id AS gw_guru_id, agw.nama AS guru_wali_lama
             FROM kelas_anggota ka
             JOIN users u ON u.id = ka.user_id
             LEFT JOIN guru_wali_siswa gw ON gw.user_id = u.id
             LEFT JOIN admins agw ON agw.id = gw.guru_id
             WHERE ka.kelas_id = ? AND ka.is_current = 1 AND u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
             ORDER BY u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'i', $fk);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) { $form_siswa[] = $r; }
        mysqli_stmt_close($stmt);
    }
}

$aktif    = 'guruwali';
$judul    = 'Guru Wali Pendamping';
$subjudul = 'Penetapan guru wali pendamping per siswa oleh Waka Kurikulum (terlibat otomatis di SIAKAD &amp; BK)';
require_once '_header.php';
?>

<!-- ---------- Info ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex items-start gap-3 border border-cyan-200/70 bg-cyan-50/60">
  <span class="w-9 h-9 rounded-xl bg-cyan-500/10 border border-cyan-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="user-round-check" class="w-4.5 h-4.5 text-cyan-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b class="text-slate-800">Guru Wali Pendamping</b> berbeda dari wali kelas: satu guru membimbing <b>beberapa siswa
    terpilih</b> (bukan satu rombel) sesuai konsep guru wali pemerintah - pendampingan akademik &amp; pembentukan karakter,
    pemantauan perkembangan, dan komunikasi dengan orang tua. Siswa binaan tampil pada dasbor <b>Siswa Binaan</b> di akun
    gurunya, dan saat terjadi <b>pelanggaran/aktivitas poin</b> guru wali menerima <b>notifikasi WA seperti wali kelas</b>
    (pembinaan awal, ambang SP1, ambang SP2) sehingga ikut terlibat di aplikasi BK &amp; UKS.
    Pastikan akun guru memiliki <b>nomor WhatsApp</b> (diatur di menu Akun Staf Sistem aplikasi Presensi).
  </div>
</div>

<!-- ---------- Ringkasan ---------- -->
<div class="grid grid-cols-2 xl:grid-cols-4 gap-4 mb-5">
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-cyan-500/10 border border-cyan-500/25 flex items-center justify-center"><i data-lucide="user-round-check" class="w-5 h-5 text-cyan-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Guru Wali Aktif</p><p class="text-xl font-extrabold text-slate-800"><?php echo $jml_guru_wali; ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center"><i data-lucide="users" class="w-5 h-5 text-violet-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Siswa Terbina</p><p class="text-xl font-extrabold text-slate-800"><?php echo $jml_terbina; ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center"><i data-lucide="user-round-x" class="w-5 h-5 text-amber-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Belum Punya Guru Wali</p><p class="text-xl font-extrabold text-slate-800"><?php echo max(0, $jml_siswa_aktif - $jml_terbina); ?></p></div>
  </div>
  <div class="glass rounded-2xl p-4 flex items-center gap-3">
    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center"><i data-lucide="graduation-cap" class="w-5 h-5 text-emerald-600"></i></div>
    <div><p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total Siswa Aktif</p><p class="text-xl font-extrabold text-slate-800"><?php echo $jml_siswa_aktif; ?></p></div>
  </div>
</div>

<?php if (count($guru_wala_stat) > 0): ?>
<!-- ---------- Pembagian beban per guru wali ---------- -->
<div class="glass rounded-2xl p-5 mb-5">
  <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3 text-sm">
    <i data-lucide="pie-chart" class="w-4.5 h-4.5 text-cyan-600"></i> Pembagian Beban Binaan
  </h2>
  <div class="flex flex-wrap gap-2">
    <?php foreach ($guru_wala_stat as $gid => $s): ?>
    <div class="flex items-center gap-2 h-9 pl-3 pr-1.5 rounded-xl bg-white border border-slate-200 text-[11px] font-bold text-slate-700">
      <span class="w-2 h-2 rounded-full bg-cyan-500"></span>
      <?php echo e($s['nama']); ?>
      <span class="badge border-cyan-300 text-cyan-700 bg-cyan-50"><?php echo (int) $s['jml']; ?> siswa</span>
      <form method="POST" action="guru_wali_siswa.php" onsubmit="return confirm('Lepas SEMUA siswa binaan milik <?php echo e($s['nama']); ?>?');">
        <input type="hidden" name="aksi" value="lepas_guru">
        <input type="hidden" name="guru_id" value="<?php echo (int) $gid; ?>">
        <input type="hidden" name="ta" value="<?php echo $taId; ?>">
        <button type="submit" title="Lepas semua binaan guru ini" class="w-7 h-7 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 inline-flex items-center justify-center hover:bg-rose-500/25 transition">
          <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
        </button>
      </form>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($form_guru !== null && $form_kelas !== null): ?>
<!-- ---------- FORM PENUGASAN (langkah 2) ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5 border border-cyan-300/60">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 text-sm">
      <i data-lucide="clipboard-check" class="w-5 h-5 text-cyan-600"></i>
      Tugaskan Siswa Binaan: <span class="text-cyan-700"><?php echo e($form_guru['nama']); ?></span>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50">Kelas <?php echo e($form_kelas['nama']); ?></span>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($form_siswa); ?> siswa</span>
    </h2>
    <a href="guru_wali_siswa.php<?php echo ($taId > 0 ? '?ta=' . $taId : ''); ?>"
       class="h-9 px-3 rounded-xl glass glass-hover text-[11px] font-extrabold inline-flex items-center gap-1.5 text-slate-600">
      <i data-lucide="x" class="w-3.5 h-3.5"></i> Batal
    </a>
  </div>

  <?php if (count($form_siswa) === 0): ?>
  <p class="text-xs text-slate-500 font-semibold py-4 text-center">Belum ada siswa aktif pada rombel ini. Tempatkan siswa lewat menu Kelas &amp; Rombel (aplikasi Presensi) terlebih dahulu.</p>
  <?php else: ?>
  <form method="POST" action="guru_wali_siswa.php">
    <input type="hidden" name="aksi" value="tugaskan">
    <input type="hidden" name="guru_id" value="<?php echo (int) $form_guru['id']; ?>">
    <input type="hidden" name="kelas_id" value="<?php echo (int) $form_kelas['id']; ?>">
    <input type="hidden" name="ta" value="<?php echo $taId; ?>">

    <div class="flex flex-wrap items-center gap-2 mb-3">
      <button type="button" onclick="pilihSemua(true)" class="h-8 px-3 rounded-lg bg-cyan-500/10 border border-cyan-400/30 text-cyan-700 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-cyan-500/25 transition">
        <i data-lucide="check-check" class="w-3.5 h-3.5"></i> Pilih Semua
      </button>
      <button type="button" onclick="pilihSemua(false)" class="h-8 px-3 rounded-lg bg-slate-500/10 border border-slate-400/30 text-slate-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-slate-500/25 transition">
        <i data-lucide="square" class="w-3.5 h-3.5"></i> Bersihkan Pilihan
      </button>
      <span class="text-[11px] text-slate-400 font-semibold">Siswa yang sudah memiliki guru wali lain akan <b>dipindahkan</b> ke guru ini bila dicentang.</span>
    </div>

    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-2 mb-4">
      <?php foreach ($form_siswa as $s):
          $uid = (int) $s['id'];
          $milikGuruIni = ((int) $s['gw_guru_id'] === (int) $form_guru['id']);
      ?>
      <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 cursor-pointer hover:border-cyan-400/60 transition <?php echo $milikGuruIni ? 'border-cyan-400/70 bg-cyan-50/60' : ''; ?>">
        <input type="checkbox" class="siswa-check mt-0.5 w-4 h-4 accent-cyan-600" name="user_ids[]" value="<?php echo $uid; ?>" <?php echo $milikGuruIni ? 'checked' : ''; ?>>
        <span class="min-w-0">
          <span class="block text-xs font-extrabold text-slate-800 leading-tight truncate"><?php echo e($s['nama']); ?></span>
          <span class="block text-[10px] text-slate-400 font-semibold font-mono"><?php echo e((string) $s['identitas']); ?></span>
          <?php if ((int) $s['gw_guru_id'] > 0): ?>
          <span class="inline-block mt-1 text-[9.5px] font-extrabold px-1.5 py-0.5 rounded-md border <?php echo $milikGuruIni ? 'border-cyan-300 text-cyan-700 bg-cyan-100/70' : 'border-amber-300 text-amber-700 bg-amber-50'; ?>">
            <?php echo $milikGuruIni ? 'sudah dibina guru ini' : 'kini: ' . e((string) $s['guru_wali_lama']); ?>
          </span>
          <?php endif; ?>
        </span>
      </label>
      <?php endforeach; ?>
    </div>

    <div class="grid sm:grid-cols-2 gap-3 mb-4">
      <div>
        <label class="lbl">Fokus Pendampingan (opsional)</label>
        <input type="text" name="fokus" maxlength="255" class="inp" placeholder="mis. perbaikan kehadiran, persiapan ujian, pembinaan karakter...">
      </div>
      <div class="flex items-end">
        <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Penugasan Guru Wali
        </button>
      </div>
    </div>
  </form>
  <?php endif; ?>
</div>
<?php else: ?>
<!-- ---------- FORM PENUGASAN (langkah 1) ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1 text-sm">
    <i data-lucide="clipboard-plus" class="w-5 h-5 text-cyan-600"></i> Tugaskan Guru Wali Baru
  </h2>
  <p class="text-[11.5px] text-slate-500 font-semibold mb-4">Pilih guru wali dan rombel sumber, lalu centang siswa yang akan dibina.</p>
  <?php if (count($kandidat_guru) === 0 || count($daftar_kelas) === 0): ?>
  <p class="text-xs text-amber-600 font-bold py-2">
    <?php echo (count($kandidat_guru) === 0) ? 'Belum ada akun berperan Guru di menu Akun Staf Sistem.' : 'Belum ada rombel pada tahun ajaran ini (buat kelas di aplikasi Presensi).'; ?>
  </p>
  <?php else: ?>
  <form method="GET" action="guru_wali_siswa.php" class="grid sm:grid-cols-3 gap-3 items-end">
    <?php if ($taId > 0): ?><input type="hidden" name="ta" value="<?php echo $taId; ?>"><?php endif; ?>
    <div>
      <label class="lbl">Guru Wali *</label>
      <select name="guru" required class="inp">
        <option value="">- pilih guru -</option>
        <?php foreach ($kandidat_guru as $g): ?>
        <option value="<?php echo (int) $g['id']; ?>">
          <?php echo e($g['nama'] . ((string) $g['username'] !== '' ? ' (' . $g['username'] . ')' : '') . ' - ' . label_peran($g['role'])); ?>
        </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="lbl">Rombel Sumber *</label>
      <select name="kelas" required class="inp">
        <option value="">- pilih kelas -</option>
        <?php foreach ($daftar_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>"><?php echo e($k['nama']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit" class="h-11 px-4 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
      <i data-lucide="arrow-right" class="w-4 h-4 text-white"></i> Lanjut Pilih Siswa
    </button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<!-- ---------- Tabel penugasan ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="list-checks" class="w-5 h-5 text-cyan-600"></i> Daftar Siswa Binaan Guru Wali
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($penugasan); ?> penugasan</span>
      <?php if ($nama_ta !== ''): ?><span class="badge border-cyan-300 text-cyan-700 bg-cyan-50"><?php echo e($nama_ta); ?></span><?php endif; ?>
    </h2>
    <?php if (count($daftar_ta) > 1): ?>
    <div class="flex flex-wrap items-center gap-1.5">
      <?php foreach ($daftar_ta as $t): ?>
      <a href="guru_wali_siswa.php?ta=<?php echo (int) $t['id']; ?>"
         class="h-9 px-3 rounded-xl text-[11px] font-extrabold inline-flex items-center gap-1.5 transition border <?php echo ((int) $t['id'] === $taId)
             ? 'bg-cyan-500/10 border-cyan-400/40 text-cyan-700'
             : 'glass glass-hover text-slate-600'; ?>">
        <?php echo e($t['nama']); ?><?php echo ((int) $t['aktif'] === 1) ? ' <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>' : ''; ?>
      </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="w-full sm:w-auto">
      <?php tombol_laporan_format('laporan.php?jenis=guru_wali&mode=rinci&ta=' . $taId, 'Cetak Daftar Binaan'); ?>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[900px]" id="tabel-penugasan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Siswa Binaan</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Guru Wali Pendamping</th>
          <th class="px-3 py-3 font-extrabold">Fokus Pendampingan</th>
          <th class="px-3 py-3 font-extrabold">Poin (pel/pre)</th>
          <th class="px-3 py-3 font-extrabold">Ditugaskan</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($penugasan) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada penugasan guru wali. Gunakan form <b>Tugaskan Guru Wali Baru</b> di atas.</td></tr>
        <?php endif; ?>
        <?php foreach ($penugasan as $p): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($p['siswa']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold font-mono"><?php echo e((string) $p['identitas']); ?></p>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e(($p['kelas_nama'] !== null && $p['kelas_nama'] !== '') ? $p['kelas_nama'] : '-'); ?>">
            <?php echo ($p['kelas_nama'] !== null && $p['kelas_nama'] !== '') ? badge_pill($p['kelas_nama'], 'violet') : '<span class="text-[11px] text-slate-400 font-semibold">tanpa rombel</span>'; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($p['guru_nama']); ?>">
            <p class="text-xs font-bold text-cyan-700"><?php echo e($p['guru_nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo ((string) $p['guru_wa'] !== '') ? 'WA ' . e((string) $p['guru_wa']) : 'WA belum diisi'; ?></p>
          </td>
          <td class="px-3 py-3 text-[11.5px] text-slate-600 max-w-[200px]"><?php echo ($p['catatan_tugas'] !== null && $p['catatan_tugas'] !== '') ? e($p['catatan_tugas']) : '-'; ?></td>
          <td class="px-3 py-3 whitespace-nowrap" data-nilai="<?php echo (int) $p['poin_pelanggaran']; ?>">
            <span class="text-xs font-extrabold <?php echo (int) $p['poin_pelanggaran'] > 0 ? 'text-rose-600' : 'text-slate-400'; ?>"><?php echo (int) $p['poin_pelanggaran']; ?></span>
            <span class="text-[10px] font-extrabold text-emerald-600 ml-1">+<?php echo (int) $p['poin_prestasi']; ?></span>
          </td>
          <td class="px-3 py-3 text-[11px] font-semibold text-slate-500 whitespace-nowrap" data-nilai="<?php echo e($p['created_at']); ?>"><?php echo e(format_tanggal($p['created_at'], false)); ?></td>
          <td class="px-3 py-3">
            <form method="POST" action="guru_wali_siswa.php" onsubmit="return confirm('Lepas <?php echo e($p['siswa']); ?> dari guru wali <?php echo e($p['guru_nama']); ?>?');">
              <input type="hidden" name="aksi" value="lepas">
              <input type="hidden" name="relasi_id" value="<?php echo (int) $p['id']; ?>">
              <input type="hidden" name="ta" value="<?php echo $taId; ?>">
              <button type="submit" title="Lepas penugasan" class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-rose-500/25 transition">
                <i data-lucide="user-round-minus" class="w-3.5 h-3.5"></i> Lepas
              </button>
            </form>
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
  tabel: '#tabel-penugasan',
  kolomNoSort: [6],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Pilih semua / bersihkan pada form penugasan ---------- */
function pilihSemua(status) {
  document.querySelectorAll('.siswa-check').forEach(function (c) { c.checked = status; });
}
</script>

<?php require_once '_footer.php'; ?>
