<?php
/* ============================================================
 * SIAKAD - admin/penilaian.php
 * ------------------------------------------------------------
 * PENILAIAN KOMPETENSI 4 SKALA KURIKULUM MERDEKA (siakad_nilai):
 *   - Filter GET: kelas + mapel + semester (default semester TA aktif).
 *   - Role guru: kelas & mapel hanya yang ada penugasannya
 *     (EXISTS siakad_penugasan guru_id sendiri).
 *   - Panel INPUT: daftar TP (mapel+kelas+semester) sebagai kolom
 *     tabel, baris = siswa kelas_anggota is_current; sel = select
 *     BB/MB/BSH/SB berwarna + skor kecil opsional; SATU form besar
 *     "Simpan Semua" (upsert INSERT ... ON DUPLICATE KEY UPDATE).
 *   - Tab REKAP: progress bar per siswa (bobot BB=25, MB=50,
 *     BSH=75, SB=100 -> rata-rata % dari TP), jumlah per skala,
 *     badge terlemah.
 * ============================================================ */
require_once '_init.php';

$adalahGuru = ($admin_role === 'guru');

$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

$SKALA = array('BB', 'MB', 'BSH', 'SB');
$BOBOT = array('BB' => 25, 'MB' => 50, 'BSH' => 75, 'SB' => 100);

/* Potong teks TP utk header kolom (aman UTF-8) */
function potong_tp($teks, $maks) {
    $teks = trim((string) $teks);
    if (function_exists('mb_strlen')) {
        return (mb_strlen($teks) > $maks) ? mb_substr($teks, 0, $maks) . '...' : $teks;
    }
    return (strlen($teks) > $maks) ? substr($teks, 0, $maks) . '...' : $teks;
}

/* ============================================================
 * OPSI FILTER (guru dibatasi penugasannya)
 * ============================================================ */
$daftar_kelas = array();
if ($taId > 0) {
    $sqlK = "SELECT k.id, k.nama FROM kelas k WHERE k.tahun_ajaran_id = " . $taId;
    if ($adalahGuru) {
        $sqlK .= " AND EXISTS (SELECT 1 FROM siakad_penugasan p
                   WHERE p.kelas_id = k.id AND p.guru_id = " . $admin_id . " AND p.tahun_ajaran_id = " . $taId . ")";
    }
    $sqlK .= " ORDER BY k.nama ASC";
    $rK = mysqli_query($koneksi, $sqlK);
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; } }
}

$daftar_mapel = array();
if ($taId > 0) {
    $sqlM = "SELECT DISTINCT m.id, m.kode, m.nama FROM siakad_mapel m
             JOIN siakad_penugasan p ON p.mapel_id = m.id
             WHERE p.tahun_ajaran_id = " . $taId;
    if (!$adalahGuru) {
        $sqlM = "SELECT id, kode, nama FROM siakad_mapel WHERE 1";
    } else {
        $sqlM .= " AND p.guru_id = " . $admin_id;
    }
    $sqlM .= " ORDER BY m.nama ASC";
    $rM = mysqli_query($koneksi, $sqlM);
    if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }
}

/* ============================================================
 * RESOLUSI FILTER GET
 * ============================================================ */
$kelasGet   = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$mapelGet   = (int) (isset($_GET['mapel']) ? $_GET['mapel'] : 0);
$semesterGet= (isset($_GET['semester']) && in_array($_GET['semester'], array('Ganjil', 'Genap'), true)) ? $_GET['semester'] : $taAktif['semester'];
$tabGet     = (isset($_GET['tab']) && $_GET['tab'] === 'rekap') ? 'rekap' : 'input';

$kelasValid = false;
foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelasGet) { $kelasValid = true; break; } }
if (!$kelasValid && count($daftar_kelas) > 0) { $kelasGet = (int) $daftar_kelas[0]['id']; } else { if (!$kelasValid) { $kelasGet = 0; } }

$mapelValid = false;
foreach ($daftar_mapel as $m) { if ((int) $m['id'] === $mapelGet) { $mapelValid = true; break; } }
if (!$mapelValid && count($daftar_mapel) > 0) { $mapelGet = (int) $daftar_mapel[0]['id']; } else { if (!$mapelValid) { $mapelGet = 0; } }

$namaKelasPilih = ''; $namaMapelPilih = '';
foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelasGet) { $namaKelasPilih = $k['nama']; break; } }
foreach ($daftar_mapel as $m) { if ((int) $m['id'] === $mapelGet) { $namaMapelPilih = $m['nama']; break; } }

/* ============================================================
 * AKSI POST: SIMPAN SEMUA NILAI (upsert)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'simpan_nilai') {
    $kelasPost = (int) (isset($_POST['kelas']) ? $_POST['kelas'] : 0);
    $mapelPost = (int) (isset($_POST['mapel']) ? $_POST['mapel'] : 0);
    $semPost   = (isset($_POST['semester']) && in_array($_POST['semester'], array('Ganjil', 'Genap'), true)) ? $_POST['semester'] : $taAktif['semester'];
    $kembali   = 'penilaian.php?kelas=' . $kelasPost . '&mapel=' . $mapelPost . '&semester=' . $semPost . '&tab=input';

    /* Role guru: kombinasi kelas+mapel wajib ada di penugasannya sendiri */
    if ($adalahGuru && $kelasPost > 0 && $mapelPost > 0) {
        $qO = mysqli_prepare($koneksi,
            "SELECT id FROM siakad_penugasan
             WHERE guru_id = ? AND kelas_id = ? AND mapel_id = ? AND tahun_ajaran_id = ? LIMIT 1");
        mysqli_stmt_bind_param($qO, 'iiii', $admin_id, $kelasPost, $mapelPost, $taId);
        mysqli_stmt_execute($qO);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qO))) {
            flash_err('Anda tidak memiliki penugasan pada kombinasi kelas &amp; mapel tersebut.');
            header('Location: ' . $kembali);
            exit;
        }
    }

    /* Validasi ulang TP & siswa milik kombinasi filter (anti manipulasi) */
    $tpSah = array();
    $qT = mysqli_prepare($koneksi,
        "SELECT t.id FROM siakad_tp t
         JOIN siakad_cp c ON c.id = t.cp_id
         WHERE c.mapel_id = ? AND c.kelas_id = ? AND c.tahun_ajaran_id = ? AND t.semester = ?");
    mysqli_stmt_bind_param($qT, 'iiis', $mapelPost, $kelasPost, $taId, $semPost);
    mysqli_stmt_execute($qT);
    $rT = mysqli_stmt_get_result($qT);
    while ($row = mysqli_fetch_assoc($rT)) { $tpSah[(int) $row['id']] = true; }

    $userSah = array();
    $qU = mysqli_prepare($koneksi,
        "SELECT ka.user_id FROM kelas_anggota ka WHERE ka.kelas_id = ? AND ka.is_current = 1");
    mysqli_stmt_bind_param($qU, 'i', $kelasPost);
    mysqli_stmt_execute($qU);
    $rU = mysqli_stmt_get_result($qU);
    while ($row = mysqli_fetch_assoc($rU)) { $userSah[(int) $row['user_id']] = true; }

    $nilaiPost = (isset($_POST['nilai']) && is_array($_POST['nilai'])) ? $_POST['nilai'] : array();
    $skorPost  = (isset($_POST['skor'])  && is_array($_POST['skor']))  ? $_POST['skor']  : array();

    if ($kelasPost <= 0 || $mapelPost <= 0 || count($tpSah) === 0) {
        flash_err('Filter tidak valid / belum ada TP untuk kombinasi mapel-kelas-semester ini.');
    } else {
        $simpan = 0;
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO siakad_nilai (tp_id, user_id, skala, skor)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE skala = VALUES(skala), skor = VALUES(skor)");
        foreach ($nilaiPost as $tpId => $perUser) {
            $tpId = (int) $tpId;
            if (!isset($tpSah[$tpId]) || !is_array($perUser)) { continue; }
            foreach ($perUser as $userId => $skala) {
                $userId = (int) $userId;
                $skala  = strtoupper(trim((string) $skala));
                if (!isset($userSah[$userId]) || !in_array($skala, $SKALA, true)) { continue; }

                /* skor opsional */
                $skorDb = null;
                $skorRaw = (isset($skorPost[$tpId][$userId])) ? trim((string) $skorPost[$tpId][$userId]) : '';
                if ($skorRaw !== '' && is_numeric($skorRaw)) { $skorDb = (float) $skorRaw; }

                mysqli_stmt_bind_param($ins, 'iisd', $tpId, $userId, $skala, $skorDb);
                if (mysqli_stmt_execute($ins)) { $simpan++; }
            }
        }
        if ($simpan > 0) {
            flash_ok('Penilaian tersimpan: <b>' . $simpan . '</b> sel diperbarui untuk ' . e($namaKelasPilih !== '' ? $namaKelasPilih : 'kelas') . ' - ' . e($namaMapelPilih !== '' ? $namaMapelPilih : 'mapel') . ' (' . e($semPost) . ').');
        } else {
            flash_err('Tidak ada sel penilaian yang diisi (pilih skala BB/MB/BSH/SB minimal satu).');
        }
    }
    header('Location: ' . $kembali);
    exit;
}

/* ============================================================
 * DATA PANEL (GET)
 * ============================================================ */
$daftar_tp = array();
if ($taId > 0 && $kelasGet > 0 && $mapelGet > 0) {
    $qT = mysqli_prepare($koneksi,
        "SELECT t.id, t.semester, t.deskripsi
         FROM siakad_tp t
         JOIN siakad_cp c ON c.id = t.cp_id
         WHERE c.mapel_id = ? AND c.kelas_id = ? AND c.tahun_ajaran_id = ? AND t.semester = ?
         ORDER BY t.id ASC");
    mysqli_stmt_bind_param($qT, 'iiis', $mapelGet, $kelasGet, $taId, $semesterGet);
    mysqli_stmt_execute($qT);
    $rT = mysqli_stmt_get_result($qT);
    while ($row = mysqli_fetch_assoc($rT)) { $daftar_tp[] = $row; }
}

$daftar_siswa = array();
if ($kelasGet > 0) {
    $qS = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas
         FROM kelas_anggota ka
         JOIN users u ON u.id = ka.user_id
         WHERE ka.kelas_id = ? AND ka.is_current = 1
         ORDER BY u.nama ASC");
    mysqli_stmt_bind_param($qS, 'i', $kelasGet);
    mysqli_stmt_execute($qS);
    $rS = mysqli_stmt_get_result($qS);
    while ($row = mysqli_fetch_assoc($rS)) { $daftar_siswa[] = $row; }
}

/* Nilai tersimpan: [user_id][tp_id] => row */
$nilaiAda = array();
if (count($daftar_tp) > 0 && count($daftar_siswa) > 0) {
    $idsTp = array(); $idsU = array();
    foreach ($daftar_tp as $t) { $idsTp[] = (int) $t['id']; }
    foreach ($daftar_siswa as $s) { $idsU[] = (int) $s['id']; }
    $rN = mysqli_query($koneksi,
        "SELECT tp_id, user_id, skala, skor FROM siakad_nilai
         WHERE tp_id IN (" . implode(',', $idsTp) . ") AND user_id IN (" . implode(',', $idsU) . ")");
    if ($rN) {
        while ($row = mysqli_fetch_assoc($rN)) {
            $nilaiAda[(int) $row['user_id']][(int) $row['tp_id']] = array('skala' => $row['skala'], 'skor' => $row['skor']);
        }
    }
}

/* Kelas warna select skala */
$kelasWarnaSkala = array(
    'BB'  => 'skala-bb',
    'MB'  => 'skala-mb',
    'BSH' => 'skala-bsh',
    'SB'  => 'skala-sb',
);

$aktif    = 'penilaian';
$judul    = 'Penilaian (BB-SB)';
$subjudul = 'Penilaian kompetensi Kurikulum Merdeka: BB / MB / BSH / SB + skor formatif opsional';
require_once '_header.php';
?>

<style>
  .skala-bb  { background: rgba(244,63,94,.12)  !important; color: #be123c !important; border-color: rgba(244,63,94,.45)  !important; font-weight: 800; }
  .skala-mb  { background: rgba(245,158,11,.14) !important; color: #b45309 !important; border-color: rgba(245,158,11,.45) !important; font-weight: 800; }
  .skala-bsh { background: rgba(14,165,233,.12) !important; color: #0369a1 !important; border-color: rgba(14,165,233,.45) !important; font-weight: 800; }
  .skala-sb  { background: rgba(16,185,129,.12) !important; color: #047857 !important; border-color: rgba(16,185,129,.45) !important; font-weight: 800; }
  .inp-nilai { height: 34px; padding: 0 6px; border-radius: 10px; border: 1px solid #dbe2ec; background: #fff; font-size: 12px; width: 100%; }
  .inp-skor  { height: 30px; padding: 0 5px; border-radius: 8px; border: 1px solid #e2e8f0; font-size: 11px; width: 52px; text-align: center; }
  @media print {
    #sidebar, header, .no-print, footer { display: none !important; }
    body { background: #fff !important; }
    #area-konten { padding-left: 0 !important; }
    .glass { box-shadow: none !important; background: #fff !important; }
  }
</style>

<div class="grid grid-cols-1 gap-5">

  <!-- ================= FILTER + TAB ================= -->
  <div class="glass rounded-2xl p-4 sm:p-5 no-print">
    <div class="flex flex-wrap items-center gap-3">
      <form method="GET" action="penilaian.php" class="flex items-center gap-2 flex-wrap">
        <input type="hidden" name="tab" value="<?php echo e($tabGet); ?>">
        <select name="kelas" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">
          <option value="0">Pilih kelas</option>
          <?php foreach ($daftar_kelas as $k): ?>
          <option value="<?php echo (int) $k['id']; ?>" <?php echo (int) $k['id'] === $kelasGet ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="mapel" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">
          <option value="0">Pilih mapel</option>
          <?php foreach ($daftar_mapel as $mp): ?>
          <option value="<?php echo (int) $mp['id']; ?>" <?php echo (int) $mp['id'] === $mapelGet ? 'selected' : ''; ?>><?php echo e($mp['kode'] . ' - ' . $mp['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="semester" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">
          <option value="Ganjil" <?php echo $semesterGet === 'Ganjil' ? 'selected' : ''; ?>>Semester Ganjil</option>
          <option value="Genap"  <?php echo $semesterGet === 'Genap'  ? 'selected' : ''; ?>>Semester Genap</option>
        </select>
        <noscript><button type="submit" class="h-10 px-3 rounded-xl glass text-xs font-bold">Terapkan</button></noscript>
      </form>

      <div class="flex rounded-xl bg-slate-100 p-1 ml-auto">
        <a href="penilaian.php?kelas=<?php echo $kelasGet; ?>&mapel=<?php echo $mapelGet; ?>&semester=<?php echo e($semesterGet); ?>&tab=input"
           class="px-4 h-9 rounded-lg text-xs font-extrabold flex items-center gap-1.5 <?php echo $tabGet === 'input' ? 'btn-glossy' : 'text-slate-500 hover:text-slate-800'; ?>">
          <i data-lucide="table-2" class="w-4 h-4"></i> Input Nilai
        </a>
        <a href="penilaian.php?kelas=<?php echo $kelasGet; ?>&mapel=<?php echo $mapelGet; ?>&semester=<?php echo e($semesterGet); ?>&tab=rekap"
           class="px-4 h-9 rounded-lg text-xs font-extrabold flex items-center gap-1.5 <?php echo $tabGet === 'rekap' ? 'btn-glossy' : 'text-slate-500 hover:text-slate-800'; ?>">
          <i data-lucide="chart-bar" class="w-4 h-4"></i> Rekap Kelas
        </a>
        <?php if ($tabGet === 'rekap'): ?>
        <button type="button" onclick="window.print()" class="px-4 h-9 rounded-lg glass glass-hover text-xs font-extrabold flex items-center gap-1.5 text-slate-700">
          <i data-lucide="printer" class="w-4 h-4 text-sky-600"></i> Cetak
        </button>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($namaKelasPilih !== '' || $namaMapelPilih !== ''): ?>
    <p class="text-[11px] text-slate-400 font-semibold mt-2">
      Menampilkan: <b class="text-slate-600"><?php echo e($namaKelasPilih . ' - ' . $namaMapelPilih . ' (' . $semesterGet . ')'); ?></b>
      &bull; TA aktif <?php echo e($taAktif['nama']); ?> &bull; <?php echo count($daftar_tp); ?> TP &bull; <?php echo count($daftar_siswa); ?> siswa
    </p>
    <?php endif; ?>
  </div>

  <?php if ($kelasGet <= 0 || $mapelGet <= 0): ?>
  <div class="glass rounded-2xl p-8 text-center">
    <i data-lucide="hand-pointer" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-sm text-slate-400 font-bold mt-3">
      <?php echo $adalahGuru ? 'Anda belum memiliki penugasan mengajar. Hubungi Waka Kurikulum.' : 'Pilih kelas dan mapel terlebih dahulu.'; ?>
    </p>
  </div>
  <?php elseif (count($daftar_tp) === 0): ?>
  <div class="glass rounded-2xl p-8 text-center">
    <i data-lucide="target" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-sm text-slate-400 font-bold mt-3">
      Belum ada Tujuan Pembelajaran untuk <b><?php echo e($namaMapelPilih . ' - ' . $namaKelasPilih . ' semester ' . $semesterGet); ?></b>.
    </p>
    <a href="cp_tp.php" class="inline-flex mt-3 h-10 px-4 rounded-xl bg-emerald-500/10 border border-emerald-400/40 text-emerald-700 text-xs font-extrabold items-center gap-1.5">
      <i data-lucide="target" class="w-4 h-4"></i> Isi di Bank CP &amp; TP
    </a>
  </div>
  <?php elseif (count($daftar_siswa) === 0): ?>
  <div class="glass rounded-2xl p-8 text-center">
    <i data-lucide="users" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-sm text-slate-400 font-bold mt-3">Belum ada siswa pada kelas ini.</p>
  </div>
  <?php elseif ($tabGet === 'input'): ?>

  <!-- ================= TAB INPUT NILAI ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <i data-lucide="table-2" class="w-5 h-5 text-pink-600"></i> Matriks Penilaian
      </h2>
      <div class="flex flex-wrap items-center gap-2 no-print">
        <span class="badge border-rose-300 text-rose-700 bg-rose-50">BB = Belum Berkembang</span>
        <span class="badge border-amber-300 text-amber-700 bg-amber-50">MB = Mulai Berkembang</span>
        <span class="badge border-sky-300 text-sky-700 bg-sky-50">BSH = Berkembang Sesuai Harapan</span>
        <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50">SB = Sangat Berkembang</span>
      </div>
    </div>

    <form method="POST" action="penilaian.php" id="form-nilai">
      <input type="hidden" name="aksi" value="simpan_nilai">
      <input type="hidden" name="kelas" value="<?php echo $kelasGet; ?>">
      <input type="hidden" name="mapel" value="<?php echo $mapelGet; ?>">
      <input type="hidden" name="semester" value="<?php echo e($semesterGet); ?>">

      <div class="flex flex-wrap items-center justify-between gap-2 mb-3 no-print">
        <p class="text-[11px] text-slate-400 font-semibold">
          Matriks memakai <b>data tables</b>: cari siswa, atur jumlah baris per halaman. Semua sel tetap tersimpan walau berpindah halaman.
        </p>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-nilai" type="text" placeholder="Cari nama siswa..."
                 class="inp !h-10 !w-56 pl-10 placeholder-slate-400" />
        </div>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-sm" id="tabel-nilai">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-500">
              <th class="px-3 py-3 font-extrabold min-w-[180px] bg-slate-50/80 rounded-tl-xl">Siswa</th>
              <?php foreach ($daftar_tp as $idx => $t): ?>
              <th class="px-2 py-3 font-extrabold text-center w-[110px]" title="<?php echo e($t['deskripsi']); ?>">
                <span class="block text-[9px] font-extrabold text-slate-400">TP <?php echo $idx + 1; ?></span>
                <span class="block text-[10px] leading-tight normal-case font-bold text-slate-600 line-clamp-2"><?php echo e(potong_tp($t['deskripsi'], 46)); ?></span>
              </th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($daftar_siswa as $si): ?>
            <tr class="border-t border-slate-200 hover:bg-slate-50/70 transition">
              <td class="px-3 py-2.5 bg-white/70">
                <p class="text-xs font-extrabold text-slate-700 truncate max-w-[170px]"><?php echo e($si['nama']); ?></p>
                <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($si['identitas'] !== null ? $si['identitas'] : '-'); ?></p>
              </td>
              <?php foreach ($daftar_tp as $t): $ada = isset($nilaiAda[$si['id']][$t['id']]) ? $nilaiAda[$si['id']][$t['id']] : null; ?>
              <td class="px-1.5 py-2 text-center">
                <?php $selKelas = ($ada !== null && isset($kelasWarnaSkala[$ada['skala']])) ? ' ' . $kelasWarnaSkala[$ada['skala']] : ''; ?>
                <select name="nilai[<?php echo (int) $t['id']; ?>][<?php echo (int) $si['id']; ?>]"
                        class="inp-nilai sel-skala<?php echo $selKelas; ?>">
                  <option value="">-</option>
                  <?php foreach ($SKALA as $sk): ?>
                  <option value="<?php echo $sk; ?>" <?php echo ($ada !== null && $ada['skala'] === $sk) ? 'selected' : ''; ?>><?php echo $sk; ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="number" step="0.1" min="0" max="100" placeholder="skor"
                       name="skor[<?php echo (int) $t['id']; ?>][<?php echo (int) $si['id']; ?>]"
                       value="<?php echo ($ada !== null && $ada['skor'] !== null) ? e($ada['skor']) : ''; ?>"
                       class="inp-skor mt-1" />
              </td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="flex flex-wrap items-center gap-3 mt-4">
        <button type="submit" class="h-12 px-6 btn-glossy rounded-xl text-sm font-extrabold flex items-center gap-2">
          <i data-lucide="save-all" class="w-4 h-4"></i> Simpan Semua
        </button>
        <p class="text-[11px] text-slate-400 font-semibold">
          Hanya sel dengan skala terpilih yang disimpan. Skor bersifat opsional (angka 0-100).
        </p>
      </div>
    </form>
  </div>

  <?php else: ?>

  <!-- ================= TAB REKAP KELAS ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <i data-lucide="chart-bar" class="w-5 h-5 text-pink-600"></i> Rekap Capaian Kelas
      </h2>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50 no-print">
        Bobot: BB 25 &bull; MB 50 &bull; BSH 75 &bull; SB 100
      </span>
    </div>

    <div class="space-y-3">
      <?php
      $rekapSkalaKelas = array('BB' => 0, 'MB' => 0, 'BSH' => 0, 'SB' => 0);
      $totalTp = count($daftar_tp);
      foreach ($daftar_siswa as $si):
          $jumlah = array('BB' => 0, 'MB' => 0, 'BSH' => 0, 'SB' => 0);
          $terNilai = 0; $totalBobot = 0;
          if (isset($nilaiAda[$si['id']])) {
              foreach ($daftar_tp as $t) {
                  if (isset($nilaiAda[$si['id']][$t['id']])) {
                      $sk = $nilaiAda[$si['id']][$t['id']]['skala'];
                      if (isset($jumlah[$sk])) {
                          $jumlah[$sk]++;
                          $rekapSkalaKelas[$sk]++;
                          $totalBobot += $BOBOT[$sk];
                          $terNilai++;
                      }
                  }
              }
          }
          $persen = $totalTp > 0 ? round($totalBobot / $totalTp) : 0;
          /* badge terlemah: skala terendah yang paling banyak */
          $terlemah = '';
          foreach ($SKALA as $sk) { if ($jumlah[$sk] > 0) { $terlemah = $sk; break; } }
      ?>
      <div class="rounded-xl border border-slate-200 bg-white/70 px-4 py-3">
        <div class="flex flex-wrap items-center gap-2 mb-2">
          <p class="text-xs font-extrabold text-slate-700"><?php echo e($si['nama']); ?></p>
          <span class="text-[10px] text-slate-400 font-semibold"><?php echo $terNilai; ?>/<?php echo $totalTp; ?> TP ternilai</span>
          <span class="ml-auto text-sm font-extrabold <?php echo $persen >= 75 ? 'text-emerald-600' : ($persen >= 50 ? 'text-amber-600' : 'text-rose-600'); ?>">
            <?php echo $persen; ?>%
          </span>
          <?php if ($terlemah !== ''): ?>
          <span class="badge <?php echo $terlemah === 'BB' ? 'border-rose-300 text-rose-700 bg-rose-50' : ($terlemah === 'MB' ? 'border-amber-300 text-amber-700 bg-amber-50' : ($terlemah === 'BSH' ? 'border-sky-300 text-sky-700 bg-sky-50' : 'border-emerald-300 text-emerald-700 bg-emerald-50')); ?>">
            Terlemah: <?php echo $terlemah; ?>
          </span>
          <?php endif; ?>
        </div>
        <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden mb-2">
          <div class="h-full rounded-full <?php echo $persen >= 75 ? 'bg-emerald-500' : ($persen >= 50 ? 'bg-amber-500' : 'bg-rose-500'); ?>" style="width: <?php echo min(100, $persen); ?>%"></div>
        </div>
        <div class="flex flex-wrap gap-1.5">
          <span class="badge border-rose-300 text-rose-700 bg-rose-50">BB: <?php echo $jumlah['BB']; ?></span>
          <span class="badge border-amber-300 text-amber-700 bg-amber-50">MB: <?php echo $jumlah['MB']; ?></span>
          <span class="badge border-sky-300 text-sky-700 bg-sky-50">BSH: <?php echo $jumlah['BSH']; ?></span>
          <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50">SB: <?php echo $jumlah['SB']; ?></span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Ringkasan kelas -->
    <div class="mt-5 rounded-xl border border-slate-300 bg-slate-50 p-4">
      <p class="text-[11px] font-extrabold text-slate-600 flex items-center gap-1.5 mb-2">
        <i data-lucide="school" class="w-4 h-4 text-slate-500"></i> Total seluruh siswa (<?php echo count($daftar_siswa); ?> siswa &times; <?php echo $totalTp; ?> TP)
      </p>
      <div class="flex flex-wrap gap-2">
        <span class="badge border-rose-300 text-rose-700 bg-rose-50">BB: <?php echo $rekapSkalaKelas['BB']; ?></span>
        <span class="badge border-amber-300 text-amber-700 bg-amber-50">MB: <?php echo $rekapSkalaKelas['MB']; ?></span>
        <span class="badge border-sky-300 text-sky-700 bg-sky-50">BSH: <?php echo $rekapSkalaKelas['BSH']; ?></span>
        <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50">SB: <?php echo $rekapSkalaKelas['SB']; ?></span>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<script src="../assets/tabel.js"></script>
<script>
/* Warna select skala mengikuti nilai terpilih */
document.querySelectorAll('.sel-skala').forEach(function (sel) {
  sel.addEventListener('change', function () {
    sel.classList.remove('skala-bb', 'skala-mb', 'skala-bsh', 'skala-sb');
    var v = sel.value;
    if (v === 'BB')  { sel.classList.add('skala-bb');  }
    if (v === 'MB')  { sel.classList.add('skala-mb');  }
    if (v === 'BSH') { sel.classList.add('skala-bsh'); }
    if (v === 'SB')  { sel.classList.add('skala-sb');  }
  });
});

/* Matriks penilaian memakai data tables (cari + pagination).
   Semua kolom tidak bisa disort agar urutan TP tetap; sel di baris
   tersembunyi tetap ikut tersimpan karena tetap berada di dalam form. */
(function () {
  var tabel = document.getElementById('tabel-nilai');
  if (!tabel) { return; }
  var jumlahKolom = tabel.rows.length && tabel.rows[0].cells.length ? tabel.rows[0].cells.length : 1;
  var noSort = [];
  for (var i = 0; i < jumlahKolom; i++) { noSort.push(i); }
  initTabel({
    tabel: '#tabel-nilai',
    cari: '#cari-nilai',
    kolomNoSort: noSort,
    perHalaman: [10, 25, 50, 100, 0],
    awal: 25
  });
})();
</script>

<?php require_once '_footer.php'; ?>
