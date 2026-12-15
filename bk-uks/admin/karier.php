<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/karier.php
 * PEMETAAN KARIER KELAS AKHIR:
 *   - Kartu rekap 3 pilihan: Kuliah / Bekerja / Wirausaha
 *   - Sumber siswa: kelas tingkat '12' (TA aktif) atau nama
 *     kelas 'XII%'; bila tidak ada -> semua siswa aktif
 *   - Form besar "Simpan Semua": satu baris per siswa dengan
 *     select rencana + keterangan -> upsert bkuks_karier
 *     (INSERT ... ON DUPLICATE KEY UPDATE)
 *   - Tabel memakai initTabel; kolom Rencana & Keterangan
 *     (berisi form input) dikecualikan dari sortir
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus Guru BK ---------- */
if (!boleh(array('admin', 'bk'))) {
    flash_err('Khusus Guru BK.');
    header('Location: dashboard.php');
    exit;
}

$daftar_rencana = array('Kuliah', 'Bekerja', 'Wirausaha');

/* ============================================================
 * PROSES POST: SIMPAN SEMUA (upsert per baris)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'simpan_semua') {
    $rencana_post = (isset($_POST['rencana']) && is_array($_POST['rencana'])) ? $_POST['rencana'] : array();
    $ket_post     = (isset($_POST['ket']) && is_array($_POST['ket'])) ? $_POST['ket'] : array();

    $tersimpan = 0;
    foreach ($rencana_post as $uid => $r) {
        $uid = (int) $uid;
        $r   = (string) $r;
        /* Rencana kosong / tidak valid -> lewati (tidak mengubah data lama) */
        if ($uid <= 0 || !in_array($r, $daftar_rencana, true)) { continue; }

        $ketVal = isset($ket_post[$uid]) ? trim((string) $ket_post[$uid]) : '';

        $stmt = mysqli_prepare($koneksi,
            "INSERT INTO bkuks_karier (user_id, rencana, keterangan)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE rencana = VALUES(rencana), keterangan = VALUES(keterangan), updated_at = NOW()");
        mysqli_stmt_bind_param($stmt, 'iss', $uid, $r, $ketVal);
        if (mysqli_stmt_execute($stmt)) { $tersimpan++; }
    }

    if ($tersimpan > 0) {
        flash_ok('Rencana karier untuk <b>' . $tersimpan . '</b> siswa berhasil disimpan.');
    } else {
        flash_err('Tidak ada rencana yang dipilih - tidak ada data yang berubah.');
    }
    header('Location: karier.php');
    exit;
}

/* ---------- Kartu rekap (COUNT dari bkuks_karier) ---------- */
$rekap = array('Kuliah' => 0, 'Bekerja' => 0, 'Wirausaha' => 0);
$res = mysqli_query($koneksi, "SELECT rencana, COUNT(*) AS c FROM bkuks_karier GROUP BY rencana");
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        if (isset($rekap[$row['rencana']])) { $rekap[$row['rencana']] = (int) $row['c']; }
    }
}

/* ============================================================
 * DATA: SISWA KELAS AKHIR (tingkat 12 TA aktif / nama XII%)
 * ============================================================ */
$id_ta_aktif = 0;
$res = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($res && ($row = mysqli_fetch_assoc($res))) { $id_ta_aktif = (int) $row['id']; }

$siswa    = array();
$pakai_fallback = false;

if ($id_ta_aktif > 0) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, k.nama AS kelas_nama,
                kr.rencana, kr.keterangan, kr.updated_at
         FROM users u
         JOIN kelas k ON k.id = u.kelas_id
         LEFT JOIN bkuks_karier kr ON kr.user_id = u.id
         WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
           AND k.tahun_ajaran_id = ?
           AND (k.tingkat = '12' OR k.nama LIKE 'XII%')
         ORDER BY k.nama ASC, u.nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $id_ta_aktif);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $siswa[] = $row; }
}

/* Bila tidak ada kelas 12, pakai semua siswa aktif */
if (count($siswa) === 0) {
    $pakai_fallback = true;
    $res = mysqli_query($koneksi,
        "SELECT u.id, u.nama, u.identitas, k.nama AS kelas_nama,
                kr.rencana, kr.keterangan, kr.updated_at
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         LEFT JOIN bkuks_karier kr ON kr.user_id = u.id
         WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
         ORDER BY k.nama ASC, u.nama ASC");
    if ($res) { while ($row = mysqli_fetch_assoc($res)) { $siswa[] = $row; } }
}

$aktif    = 'karier';
$judul    = 'Pemetaan Karier';
$subjudul = 'Rencana lanjutan siswa kelas akhir: Kuliah / Bekerja / Wirausaha';
require '_header.php';
?>

<!-- ================= KARTU REKAP ================= -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
  <div class="glass rounded-2xl px-4 py-4 flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl bg-indigo-500/10 border border-indigo-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="graduation-cap" class="w-5 h-5 text-indigo-600"></i>
    </div>
    <div>
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Kuliah</p>
      <p class="text-2xl font-extrabold text-indigo-600 mt-0.5"><?php echo $rekap['Kuliah']; ?></p>
      <p class="text-[10px] text-slate-400 font-semibold">siswa memilih melanjutkan studi</p>
    </div>
  </div>
  <div class="glass rounded-2xl px-4 py-4 flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl bg-amber-500/10 border border-amber-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="briefcase" class="w-5 h-5 text-amber-600"></i>
    </div>
    <div>
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Bekerja</p>
      <p class="text-2xl font-extrabold text-amber-600 mt-0.5"><?php echo $rekap['Bekerja']; ?></p>
      <p class="text-[10px] text-slate-400 font-semibold">siswa memilih langsung bekerja</p>
    </div>
  </div>
  <div class="glass rounded-2xl px-4 py-4 flex items-center gap-3">
    <div class="w-11 h-11 rounded-xl bg-cyan-500/10 border border-cyan-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="store" class="w-5 h-5 text-cyan-600"></i>
    </div>
    <div>
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Wirausaha</p>
      <p class="text-2xl font-extrabold text-cyan-600 mt-0.5"><?php echo $rekap['Wirausaha']; ?></p>
      <p class="text-[10px] text-slate-400 font-semibold">siswa memilih membangun usaha</p>
    </div>
  </div>
</div>

<!-- ================= FORM PEMETAAN ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-1">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="compass" class="w-4 h-4 text-sky-500"></i> Form Pemetaan Karier
      <span class="badge border-sky-300 text-sky-600 bg-sky-50"><?php echo count($siswa); ?> siswa</span>
    </h2>
    <?php if ($pakai_fallback): ?>
    <span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><i data-lucide="info" class="w-3 h-3"></i> Belum ada kelas tingkat 12 - menampilkan semua siswa aktif</span>
    <?php endif; ?>
  </div>
  <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
    Pilih rencana lanjutan tiap siswa lalu tekan <b>Simpan Semua</b>. Baris dengan pilihan kosong dilewati (data lama tidak berubah).
  </p>

  <?php if (count($siswa) === 0): ?>
  <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-8 text-center">
    <i data-lucide="users" class="w-8 h-8 text-slate-300 mx-auto"></i>
    <p class="text-xs text-slate-400 font-semibold mt-2">Belum ada data siswa untuk dipetakan.</p>
  </div>
  <?php else: ?>
  <form method="POST" action="karier.php">
    <input type="hidden" name="aksi" value="simpan_semua">
    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[820px]" id="tabel-karier">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Siswa</th>
            <th class="px-3 py-3 font-extrabold">Kelas</th>
            <th class="px-3 py-3 font-extrabold">Rencana</th>
            <th class="px-3 py-3 font-extrabold">Keterangan</th>
            <th class="px-3 py-3 font-extrabold">Terakhir Diubah</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($siswa as $s): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50/70 transition">
            <td class="px-3 py-2.5 font-bold text-slate-800 text-xs whitespace-nowrap">
              <?php echo e($s['nama']); ?>
              <span class="block text-[10px] text-slate-400 font-semibold font-mono"><?php echo e($s['identitas'] !== null && $s['identitas'] !== '' ? $s['identitas'] : '-'); ?></span>
            </td>
            <td class="px-3 py-2.5 text-slate-600 text-xs font-semibold whitespace-nowrap"><?php echo e($s['kelas_nama'] !== null && $s['kelas_nama'] !== '' ? $s['kelas_nama'] : '-'); ?></td>
            <td class="px-3 py-2.5">
              <select name="rencana[<?php echo (int) $s['id']; ?>]" class="inp !h-10 text-xs">
                <option value="">- Belum dipilih -</option>
                <?php foreach ($daftar_rencana as $r): ?>
                <option value="<?php echo e($r); ?>" <?php echo ($s['rencana'] === $r) ? 'selected' : ''; ?>><?php echo e($r); ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td class="px-3 py-2.5">
              <input type="text" name="ket[<?php echo (int) $s['id']; ?>]" value="<?php echo e($s['keterangan'] !== null ? $s['keterangan'] : ''); ?>"
                     placeholder="mis. Target PTN / bidang kerja / jenis usaha" class="inp !h-10 text-xs">
            </td>
            <td class="px-3 py-2.5 text-slate-500 text-xs font-semibold whitespace-nowrap">
              <?php echo e(format_tanggal($s['updated_at'])); ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="flex flex-wrap justify-end gap-2 pt-4">
      <button type="submit" class="h-11 px-6 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4 text-white"></i> Simpan Semua
      </button>
    </div>
  </form>
  <?php endif; ?>
</div>

<script src="../assets/tabel.js"></script>
<script>
/* Kolom Rencana & Keterangan berisi form input -> tidak bisa disortir.
   Baris di luar halaman aktif tetap terkirim saat Simpan Semua. */
initTabel({
  tabel: '#tabel-karier',
  kolomNoSort: [2, 3],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});
if (window.lucide) { lucide.createIcons(); }
</script>

<?php require '_footer.php'; ?>
