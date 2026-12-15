<?php
/* ============================================================
 * SIAKAD - admin/promotions.php
 * ------------------------------------------------------------
 * KENAIKAN KELAS & KELULUSAN MASSAL (riwayat aman):
 *   1. Pilih tahun ajaran sumber (default TA aktif) -> kartu
 *      kelas pada TA itu -> klik kelas.
 *   2. Daftar siswa kelas (kelas_anggota is_current=1) dengan
 *      checkbox + pilih semua.
 *   3. Panel tujuan: naik ke kelas pada TA tujuan, ATAU
 *      LULUSKAN (status_aktif = lulus, kelas_id dikosongkan).
 *   Riwayat kelas_anggota lama TIDAK dihapus: baris lama hanya
 *   ditandai is_current = 0, lalu dibuat baris penempatan baru.
 * Hanya admin & Waka Kurikulum.
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'kurikulum'))) {
    flash_err('Hanya Waka Kurikulum dan Administrator yang boleh memproses kenaikan &amp; kelulusan siswa.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * AKSI POST: proses kenaikan / kelulusan
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'proses') {
        $taSumber    = (int) (isset($_POST['ta_sumber']) ? $_POST['ta_sumber'] : 0);
        $mode        = isset($_POST['mode']) && $_POST['mode'] === 'lulus' ? 'lulus' : 'naik';
        $taTujuan    = (int) (isset($_POST['ta_tujuan']) ? $_POST['ta_tujuan'] : 0);
        $kelasTujuan = (int) (isset($_POST['kelas_tujuan']) ? $_POST['kelas_tujuan'] : 0);
        $siswaPilih  = isset($_POST['siswa']) && is_array($_POST['siswa']) ? array_map('intval', $_POST['siswa']) : array();

        $valid = true;
        if ($taSumber <= 0) { flash_err('Tahun ajaran sumber tidak valid.'); $valid = false; }
        if ($taTujuan <= 0 || $taTujuan === $taSumber) { flash_err('Tahun ajaran tujuan wajib dipilih dan berbeda dari TA sumber.'); $valid = false; }
        if (count($siswaPilih) === 0) { flash_err('Tidak ada siswa yang dicentang.'); $valid = false; }
        if ($mode === 'naik' && $kelasTujuan <= 0) { flash_err('Kelas tujuan wajib dipilih untuk kenaikan kelas.'); $valid = false; }

        if ($mode === 'naik' && $kelasTujuan > 0) {
            /* kelas tujuan harus milik TA tujuan */
            $qK = mysqli_prepare($koneksi, "SELECT id, nama FROM kelas WHERE id = ? AND tahun_ajaran_id = ? LIMIT 1");
            mysqli_stmt_bind_param($qK, 'ii', $kelasTujuan, $taTujuan);
            mysqli_stmt_execute($qK);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qK))) {
                flash_err('Kelas tujuan tidak ditemukan pada tahun ajaran tujuan.');
                $valid = false;
            }
        }

        if ($valid) {
            $naik = 0; $lulus = 0; $gagal = 0;
            foreach ($siswaPilih as $uid) {
                if ($uid <= 0) { continue; }

                /* 1. tandai penempatan lama sebagai riwayat */
                $upd = mysqli_prepare($koneksi,
                    "UPDATE kelas_anggota SET is_current = 0 WHERE user_id = ? AND tahun_ajaran_id = ?");
                mysqli_stmt_bind_param($upd, 'ii', $uid, $taSumber);
                mysqli_stmt_execute($upd);

                if ($mode === 'naik') {
                    /* 2. bukan kelulusan: tempatkan di kelas tujuan (riwayat lama tetap) */
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
                         VALUES (?, ?, ?, 1)
                         ON DUPLICATE KEY UPDATE is_current = 1");
                    mysqli_stmt_bind_param($ins, 'iii', $kelasTujuan, $uid, $taTujuan);
                    $ok1 = mysqli_stmt_execute($ins);

                    $updU = mysqli_prepare($koneksi, "UPDATE users SET kelas_id = ? WHERE id = ?");
                    mysqli_stmt_bind_param($updU, 'ii', $kelasTujuan, $uid);
                    $ok2 = mysqli_stmt_execute($updU);

                    if ($ok1 && $ok2) { $naik++; } else { $gagal++; }
                } else {
                    /* kelulusan: siswa selesai sekolah */
                    $updL = mysqli_prepare($koneksi,
                        "UPDATE users SET status_aktif = 'lulus', kelas_id = NULL WHERE id = ?");
                    mysqli_stmt_bind_param($updL, 'i', $uid);
                    if (mysqli_stmt_execute($updL)) { $lulus++; } else { $gagal++; }
                }
            }

            if ($mode === 'naik') {
                flash_ok('Kenaikan kelas selesai: <b>' . $naik . ' siswa</b> dinaikkan, ' . $lulus . ' diluluskan, ' . $gagal . ' gagal. Riwayat penempatan lama tetap tersimpan.');
            } else {
                flash_ok('Kelulusan selesai: <b>' . $lulus . ' siswa</b> dinyatakan LULUS (status keluar dari kelas aktif), ' . $naik . ' dinaikkan, ' . $gagal . ' gagal.');
            }
        }
        header('Location: promotions.php?ta=' . $taSumber . (isset($_POST['kelas_sumber']) ? '&kelas=' . (int) $_POST['kelas_sumber'] : ''));
        exit;
    }

    header('Location: promotions.php');
    exit;
}

/* ============================================================
 * DATA: tahun ajaran, kelas, siswa
 * ============================================================ */
$daftar_ta = array();
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester, aktif FROM tahun_ajaran ORDER BY nama DESC, semester ASC");
if ($rTA) { while ($row = mysqli_fetch_assoc($rTA)) { $daftar_ta[] = $row; } }

$taSumber = (int) (isset($_GET['ta']) ? $_GET['ta'] : 0);
if ($taSumber <= 0) {
    $rA = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
    $taSumber = ($rA && ($barisA = mysqli_fetch_assoc($rA))) ? (int) $barisA['id'] : 0;
}

$daftar_kelas_sumber = array();
if ($taSumber > 0) {
    $qK = mysqli_prepare($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = ? ORDER BY nama ASC");
    mysqli_stmt_bind_param($qK, 'i', $taSumber);
    mysqli_stmt_execute($qK);
    $rK = mysqli_stmt_get_result($qK);
    while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas_sumber[] = $row; }
}

$kelasSumber = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$kelasSumberRow = null;
foreach ($daftar_kelas_sumber as $kls) {
    if ((int) $kls['id'] === $kelasSumber) { $kelasSumberRow = $kls; break; }
}
if ($kelasSumberRow === null) { $kelasSumber = 0; }

/* siswa kelas sumber (is_current) + kelas asal (nama) */
$daftar_siswa = array();
if ($kelasSumber > 0) {
    $qS = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, u.status_aktif, k2.nama AS kelas_asal
         FROM kelas_anggota ka
         JOIN users u ON u.id = ka.user_id
         LEFT JOIN kelas k2 ON k2.id = ka.kelas_id
         WHERE ka.kelas_id = ? AND ka.tahun_ajaran_id = ? AND ka.is_current = 1
         ORDER BY u.nama ASC");
    mysqli_stmt_bind_param($qS, 'ii', $kelasSumber, $taSumber);
    mysqli_stmt_execute($qS);
    $rS = mysqli_stmt_get_result($qS);
    while ($row = mysqli_fetch_assoc($rS)) { $daftar_siswa[] = $row; }
}

/* TA tujuan = semua TA kecuali sumber; kelas tujuan = kelas TA tujuan */
$daftar_ta_tujuan = array();
foreach ($daftar_ta as $t) {
    if ((int) $t['id'] !== $taSumber) { $daftar_ta_tujuan[] = $t; }
}
$taTujuanDipilih = (int) (isset($_GET['ta_tujuan']) ? $_GET['ta_tujuan'] : 0);
$daftar_kelas_tujuan = array();
if ($taTujuanDipilih > 0) {
    $qKT = mysqli_prepare($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = ? ORDER BY nama ASC");
    mysqli_stmt_bind_param($qKT, 'i', $taTujuanDipilih);
    mysqli_stmt_execute($qKT);
    $rKT = mysqli_stmt_get_result($qKT);
    while ($row = mysqli_fetch_assoc($rKT)) { $daftar_kelas_tujuan[] = $row; }
}

$aktif    = 'promotions';
$judul    = 'Kenaikan &amp; Kelulusan';
$subjudul = 'Proses naik kelas / kelulusan massal antar tahun ajaran, riwayat penempatan tidak dihapus';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- LANGKAH 1: TA sumber + kelas -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1 text-sm sm:text-base">
      <span class="w-7 h-7 rounded-lg btn-glossy flex items-center justify-center text-xs font-extrabold">1</span>
      Pilih Tahun Ajaran Sumber
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Default: tahun ajaran aktif. Klik kartu kelas untuk membuka daftar siswanya.</p>

    <form method="GET" action="promotions.php" class="space-y-3">
      <div>
        <label class="lbl">Tahun Ajaran Sumber</label>
        <select name="ta" onchange="this.form.submit()" class="inp">
          <?php foreach ($daftar_ta as $t): ?>
          <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === $taSumber ? 'selected' : ''; ?>>
            <?php echo e($t['nama'] . ' - ' . $t['semester'] . ($t['aktif'] == 1 ? ' (aktif)' : '')); ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <noscript><button type="submit" class="btn-glossy w-full h-10 rounded-xl text-xs font-extrabold">Tampilkan Kelas</button></noscript>
    </form>

    <div class="grid grid-cols-2 gap-2.5 mt-4">
      <?php if (count($daftar_kelas_sumber) === 0): ?>
      <p class="col-span-2 text-xs text-slate-400 font-semibold text-center py-6">Belum ada kelas pada TA ini.</p>
      <?php endif; ?>
      <?php foreach ($daftar_kelas_sumber as $kls): ?>
      <a href="promotions.php?ta=<?php echo $taSumber; ?>&amp;kelas=<?php echo (int) $kls['id']; ?>"
         class="rounded-xl border p-3.5 text-center glass-hover <?php echo (int) $kls['id'] === $kelasSumber ? 'border-violet-400 bg-violet-500/10 shadow-lg shadow-violet-500/10' : 'border-slate-200 bg-white/70'; ?>">
        <i data-lucide="users" class="w-4 h-4 mx-auto <?php echo (int) $kls['id'] === $kelasSumber ? 'text-violet-600' : 'text-slate-400'; ?>"></i>
        <p class="text-xs font-extrabold mt-1.5 <?php echo (int) $kls['id'] === $kelasSumber ? 'text-violet-700' : 'text-slate-600'; ?>"><?php echo e($kls['nama']); ?></p>
        <p class="text-[9px] font-bold text-slate-400 uppercase">Tingkat <?php echo e($kls['tingkat']); ?></p>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Kartu peringatan penjelasan alur -->
    <div class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-4">
      <p class="text-[11px] font-extrabold text-amber-700 flex items-center gap-1.5 mb-1.5">
        <i data-lucide="alert-triangle" class="w-4 h-4"></i> Cara Kerja Proses Ini
      </p>
      <ul class="text-[11px] text-amber-700 font-semibold leading-relaxed list-disc pl-4 space-y-1">
        <li>Penempatan lama pada TA sumber hanya ditandai <b>is_current = 0</b> (riwayat aman, tidak dihapus).</li>
        <li><b>Kenaikan:</b> dibuat baris penempatan baru pada TA tujuan + kelas tujuan, dan <b>users.kelas_id</b> diperbarui.</li>
        <li><b>Kelulusan:</b> <b>users.status_aktif</b> menjadi <b>lulus</b> dan <b>kelas_id</b> dikosongkan.</li>
        <li>Centang pilih semua dulu bila seluruh kelas naik/lulus, lalu hilangkan centang siswa tinggal kelas.</li>
      </ul>
    </div>
  </div>

  <!-- LANGKAH 2: daftar siswa -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <span class="w-7 h-7 rounded-lg btn-glossy flex items-center justify-center text-xs font-extrabold">2</span>
        Siswa Kelas <?php echo e($kelasSumberRow !== null ? $kelasSumberRow['nama'] : '(pilih kelas dulu)'); ?>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_siswa); ?> siswa</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-siswa-promo" type="text" placeholder="Cari nama / NISN..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-fuchsia-400/60 transition-all" />
      </div>
    </div>

    <?php if ($kelasSumber === 0): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-white/60 px-4 py-10 text-center">
      <i data-lucide="mouse-pointer-click" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <p class="text-sm font-bold text-slate-500 mt-2">Pilih salah satu kelas pada panel kiri.</p>
    </div>
    <?php else: ?>
    <form method="POST" action="promotions.php" id="form-promosi">
      <input type="hidden" name="aksi" value="proses">
      <input type="hidden" name="ta_sumber" value="<?php echo $taSumber; ?>">
      <input type="hidden" name="kelas_sumber" value="<?php echo $kelasSumber; ?>">

      <div class="overflow-x-auto">
        <table id="tabel-siswa-promo" class="w-full text-sm min-w-[640px]">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-500">
              <th class="px-3 py-3 font-extrabold w-10">
                <input type="checkbox" id="cek-semua" class="w-4 h-4 rounded accent-fuchsia-600" title="Pilih semua">
              </th>
              <th class="px-3 py-3 font-extrabold">Nama Siswa</th>
              <th class="px-3 py-3 font-extrabold">NISN</th>
              <th class="px-3 py-3 font-extrabold">JK</th>
              <th class="px-3 py-3 font-extrabold">Kelas Asal</th>
              <th class="px-3 py-3 font-extrabold">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($daftar_siswa) === 0): ?>
            <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada siswa pada kelas ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_siswa as $sw): ?>
            <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
              <td class="px-3 py-3">
                <input type="checkbox" name="siswa[]" value="<?php echo (int) $sw['id']; ?>" class="cek-siswa w-4 h-4 rounded accent-fuchsia-600">
              </td>
              <td class="px-3 py-3 font-bold text-slate-800"><?php echo e($sw['nama']); ?></td>
              <td class="px-3 py-3 font-semibold text-slate-500" data-nilai="<?php echo e((string) $sw['identitas']); ?>"><?php echo e($sw['identitas'] !== null && $sw['identitas'] !== '' ? $sw['identitas'] : '-'); ?></td>
              <td class="px-3 py-3" data-nilai="<?php echo e((string) $sw['jenis_kelamin']); ?>">
                <?php echo $sw['jenis_kelamin'] === 'P' ? badge_pill('Perempuan', 'pink') : badge_pill('Laki-laki', 'sky'); ?>
              </td>
              <td class="px-3 py-3 text-slate-600 font-semibold"><?php echo e($sw['kelas_asal'] !== null ? $sw['kelas_asal'] : '-'); ?></td>
              <td class="px-3 py-3"><?php echo badge_status_warga($sw['status_aktif']); ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- LANGKAH 3: panel tujuan -->
      <div class="mt-5 rounded-2xl border border-fuchsia-200 bg-fuchsia-500/5 p-4 sm:p-5">
        <h3 class="font-extrabold flex items-center gap-2 text-sm mb-3">
          <span class="w-7 h-7 rounded-lg btn-glossy flex items-center justify-center text-xs font-extrabold">3</span>
          Tentukan Tujuan untuk Siswa yang Dicentang
        </h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div class="space-y-3">
            <label class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white/80 px-4 py-3 cursor-pointer">
              <input type="radio" name="mode" value="naik" checked class="w-4 h-4 accent-fuchsia-600">
              <span class="text-xs font-extrabold text-slate-700">Naik ke kelas tujuan (kenaikan kelas)</span>
            </label>
            <label class="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 cursor-pointer">
              <input type="radio" name="mode" value="lulus" class="w-4 h-4 accent-rose-600">
              <span class="text-xs font-extrabold text-rose-700">LULUSKAN / Keluar (status Lulus, kelas dikosongkan)</span>
            </label>
          </div>
          <div class="space-y-3">
            <div>
              <label class="lbl">Tahun Ajaran Tujuan</label>
              <select name="ta_tujuan" id="ta-tujuan" class="inp">
                <option value="0">Pilih TA tujuan</option>
                <?php foreach ($daftar_ta_tujuan as $t): ?>
                <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === $taTujuanDipilih ? 'selected' : ''; ?>>
                  <?php echo e($t['nama'] . ' - ' . $t['semester']); ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="lbl">Kelas Tujuan</label>
              <select name="kelas_tujuan" id="kelas-tujuan" class="inp">
                <option value="0">Pilih kelas tujuan</option>
                <?php foreach ($daftar_kelas_tujuan as $kls): ?>
                <option value="<?php echo (int) $kls['id']; ?>"><?php echo e($kls['nama'] . ' (Tingkat ' . $kls['tingkat'] . ')'); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>
        <button type="submit" class="mt-4 w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2"
                onclick="return pastikanProses();">
          <i data-lucide="chevrons-up" class="w-4 h-4"></i> Proses Kenaikan / Kelulusan
        </button>
        <p class="text-[10px] text-slate-400 font-semibold mt-2 text-center">
          Siswa yang tidak dicentang tetap berada di kelas asalnya (tidak berubah).
        </p>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-siswa-promo', cari: '#cari-siswa-promo', kolomNoSort: [0], awal: 25 });

/* ---------- Pilih semua siswa ---------- */
document.getElementById('cek-semua').addEventListener('change', function () {
  var tercentang = this.checked;
  document.querySelectorAll('.cek-siswa').forEach(function (cb) { cb.checked = tercentang; });
});

/* ---------- Ganti TA tujuan -> muat kelas tujuan via GET ---------- */
document.getElementById('ta-tujuan').addEventListener('change', function () {
  var ta = this.value;
  if (!ta || ta === '0') { return; }
  var url = new URL(window.location.href);
  url.searchParams.set('ta_tujuan', ta);
  window.location.href = url.toString();
});

/* ---------- Konfirmasi sebelum proses ---------- */
function pastikanProses() {
  var jumlah = document.querySelectorAll('.cek-siswa:checked').length;
  if (jumlah === 0) {
    pesanToast('Centang minimal satu siswa terlebih dahulu.', 'salah');
    return false;
  }
  var mode = '';
  var radio = document.querySelectorAll('input[name="mode"]');
  radio.forEach(function (r) { if (r.checked) { mode = r.value; } });
  if (mode === 'naik') {
    var kelas = document.getElementById('kelas-tujuan').value;
    if (kelas === '0') {
      pesanToast('Pilih kelas tujuan terlebih dahulu.', 'salah');
      return false;
    }
    return confirm('Naikkan ' + jumlah + ' siswa ke kelas tujuan? Penempatan lama tetap tersimpan sebagai riwayat.');
  }
  return confirm('LULUSKAN ' + jumlah + ' siswa? Status mereka menjadi Lulus dan kelas aktif dikosongkan.');
}
</script>

<?php require_once '_footer.php'; ?>
