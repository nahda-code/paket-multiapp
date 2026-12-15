<?php
/* ============================================================
 * SIAKAD - admin/deskripsi.php
 * ------------------------------------------------------------
 * GENERATOR DESKRIPSI e-RAPOR (siakad_deskripsi):
 *   - Filter GET: kelas + mapel + semester (default semester TA aktif).
 *   - Untuk tiap siswa: rekap siakad_nilai JOIN siakad_tp JOIN
 *     siakad_cp (mapel+kelas TA aktif) -> jumlah per skala, skala
 *     dominan, daftar TP BB/MB -> kalimat deskripsi otomatis.
 *   - Textarea per siswa (auto terisi, editable) + Simpan Semua
 *     (upsert) + Ekspor CSV (nama, identitas, deskripsi) +
 *     Generate Ulang (POST regenerate).
 *   - Role guru: kelas & mapel hanya yang ada penugasannya.
 * ============================================================ */
require_once '_init.php';

$adalahGuru = ($admin_role === 'guru');

$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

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
    if ($adalahGuru) {
        $sqlM = "SELECT DISTINCT m.id, m.kode, m.nama FROM siakad_mapel m
                 JOIN siakad_penugasan p ON p.mapel_id = m.id
                 WHERE p.tahun_ajaran_id = " . $taId . " AND p.guru_id = " . $admin_id . "
                 ORDER BY m.nama ASC";
    } else {
        $sqlM = "SELECT id, kode, nama FROM siakad_mapel ORDER BY nama ASC";
    }
    $rM = mysqli_query($koneksi, $sqlM);
    if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }
}

$kelasGet    = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$mapelGet    = (int) (isset($_GET['mapel']) ? $_GET['mapel'] : 0);
$semesterGet = (isset($_GET['semester']) && in_array($_GET['semester'], array('Ganjil', 'Genap'), true)) ? $_GET['semester'] : $taAktif['semester'];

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
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $kelasPost = (int) (isset($_POST['kelas']) ? $_POST['kelas'] : $kelasGet);
    $mapelPost = (int) (isset($_POST['mapel']) ? $_POST['mapel'] : $mapelGet);
    $semPost   = (isset($_POST['semester']) && in_array($_POST['semester'], array('Ganjil', 'Genap'), true)) ? $_POST['semester'] : $semesterGet;

    /* ---------- Generate Ulang: paksa textarea terisi hasil baru ----------
       Tombol bernama khusus (ulang_btn) di form yang sama dgn Simpan, agar
       tidak bentrok dengan hidden aksi=simpan. */
    if ($aksi === 'simpan' && isset($_POST['ulang_btn'])) {
        header('Location: deskripsi.php?kelas=' . $kelasPost . '&mapel=' . $mapelPost . '&semester=' . $semPost . '&ulang=1');
        exit;
    }

    /* ---------- Simpan Semua (upsert siakad_deskripsi) ---------- */
    if ($aksi === 'simpan') {
        /* Role guru: kombinasi kelas+mapel wajib ada di penugasannya sendiri */
        if ($adalahGuru && $kelasPost > 0 && $mapelPost > 0) {
            $qO = mysqli_prepare($koneksi,
                "SELECT id FROM siakad_penugasan
                 WHERE guru_id = ? AND kelas_id = ? AND mapel_id = ? AND tahun_ajaran_id = ? LIMIT 1");
            mysqli_stmt_bind_param($qO, 'iiii', $admin_id, $kelasPost, $mapelPost, $taId);
            mysqli_stmt_execute($qO);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qO))) {
                flash_err('Anda tidak memiliki penugasan pada kombinasi kelas &amp; mapel tersebut.');
                header('Location: deskripsi.php?kelas=' . $kelasPost . '&mapel=' . $mapelPost . '&semester=' . $semPost);
                exit;
            }
        }

        $teksPost = (isset($_POST['teks']) && is_array($_POST['teks'])) ? $_POST['teks'] : array();

        $userSah = array();
        $qU = mysqli_prepare($koneksi, "SELECT user_id FROM kelas_anggota WHERE kelas_id = ? AND is_current = 1");
        mysqli_stmt_bind_param($qU, 'i', $kelasPost);
        mysqli_stmt_execute($qU);
        $rU = mysqli_stmt_get_result($qU);
        while ($row = mysqli_fetch_assoc($rU)) { $userSah[(int) $row['user_id']] = true; }

        if ($taId <= 0 || $kelasPost <= 0 || $mapelPost <= 0) {
            flash_err('Filter tidak valid.');
        } else {
            $simpan = 0;
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_deskripsi (user_id, mapel_id, tahun_ajaran_id, semester, teks)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE teks = VALUES(teks)");
            foreach ($teksPost as $userId => $teks) {
                $userId = (int) $userId;
                $teks   = trim((string) $teks);
                if (!isset($userSah[$userId]) || $teks === '') { continue; }
                mysqli_stmt_bind_param($ins, 'iiiis', $userId, $mapelPost, $taId, $semPost, $teks);
                if (mysqli_stmt_execute($ins)) { $simpan++; }
            }
            if ($simpan > 0) {
                flash_ok('Deskripsi rapor tersimpan: <b>' . $simpan . '</b> siswa (' . e($namaKelasPilih . ' - ' . $namaMapelPilih . ', ' . $semPost) . '). Salin teks ke e-Rapor pemerintah bila perlu.');
            } else {
                flash_err('Tidak ada deskripsi yang disimpan (teks kosong / filter tidak valid).');
            }
        }
        header('Location: deskripsi.php?kelas=' . $kelasPost . '&mapel=' . $mapelPost . '&semester=' . $semPost);
        exit;
    }

    header('Location: deskripsi.php?kelas=' . $kelasPost . '&mapel=' . $mapelPost . '&semester=' . $semPost);
    exit;
}

/* ============================================================
 * DATA: TP + SISWA + NILAI + DESKRIPSI TERSIMPAN
 * ============================================================ */
$daftar_tp = array();
if ($taId > 0 && $kelasGet > 0 && $mapelGet > 0) {
    $qT = mysqli_prepare($koneksi,
        "SELECT t.id, t.deskripsi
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

/* Nilai per siswa: [user_id][skala] => count */
$rekapNilai = array();
if (count($daftar_tp) > 0 && count($daftar_siswa) > 0) {
    $idsTp = array(); $idsU = array();
    foreach ($daftar_tp as $t) { $idsTp[] = (int) $t['id']; }
    foreach ($daftar_siswa as $s) { $idsU[] = (int) $s['id']; }
    $rN = mysqli_query($koneksi,
        "SELECT user_id, skala, COUNT(*) AS jml FROM siakad_nilai
         WHERE tp_id IN (" . implode(',', $idsTp) . ") AND user_id IN (" . implode(',', $idsU) . ")
         GROUP BY user_id, skala");
    if ($rN) {
        while ($row = mysqli_fetch_assoc($rN)) {
            $uid = (int) $row['user_id'];
            if (!isset($rekapNilai[$uid])) { $rekapNilai[$uid] = array('BB' => 0, 'MB' => 0, 'BSH' => 0, 'SB' => 0); }
            if (isset($rekapNilai[$uid][$row['skala']])) { $rekapNilai[$uid][$row['skala']] = (int) $row['jml']; }
        }
    }
}

/* Deskripsi tersimpan */
$teksTersimpan = array();
$ulang = (isset($_GET['ulang']) && $_GET['ulang'] == 1);
if (!$ulang && count($daftar_siswa) > 0 && $mapelGet > 0) {
    $idsU = array();
    foreach ($daftar_siswa as $s) { $idsU[] = (int) $s['id']; }
    $rD = mysqli_query($koneksi,
        "SELECT user_id, teks FROM siakad_deskripsi
         WHERE mapel_id = " . $mapelGet . " AND tahun_ajaran_id = " . $taId . " AND semester = '" . ($semesterGet === 'Genap' ? 'Genap' : 'Ganjil') . "'
           AND user_id IN (" . implode(',', $idsU) . ")");
    if ($rD) {
        while ($row = mysqli_fetch_assoc($rD)) { $teksTersimpan[(int) $row['user_id']] = $row['teks']; }
    }
}

/* ============================================================
 * GENERATOR KALIMAT DESKRIPSI
 * ============================================================ */
function buat_deskripsi($nama, $mapelNama, $m, $jumlah) {
    $totalNilai = $jumlah['BB'] + $jumlah['MB'] + $jumlah['BSH'] + $jumlah['SB'];

    if ($m === 0) {
        return 'Ananda ' . $nama . ' belum memiliki tujuan pembelajaran pada mata pelajaran ' . $mapelNama . ' semester ini.';
    }
    if ($totalNilai === 0) {
        return 'Ananda ' . $nama . ' belum memiliki data penilaian pada mata pelajaran ' . $mapelNama . ' semester ini. Penilaian akan muncul setelah guru mengisi skala BB/MB/BSH/SB.';
    }

    /* Dominan: jumlah terbanyak; seri -> ambil yang lebih baik */
    $urutanDominan = array('SB', 'BSH', 'MB', 'BB');
    $dominan = 'BSH'; $maks = -1;
    foreach ($urutanDominan as $sk) {
        if ($jumlah[$sk] > $maks) { $dominan = $sk; $maks = $jumlah[$sk]; }
    }

    if ($dominan === 'SB') {
        $t = 'Ananda ' . $nama . ' menunjukkan penguasaan yang sangat baik dalam mata pelajaran ' . $mapelNama . '; ' . $jumlah['SB'] . ' dari ' . $m . ' tujuan pembelajaran mencapai Sangat Berkembang.';
    } elseif ($dominan === 'BSH') {
        $t = 'Ananda ' . $nama . ' menunjukkan penguasaan yang baik dalam mata pelajaran ' . $mapelNama . '; ' . $jumlah['BSH'] . ' dari ' . $m . ' tujuan pembelajaran berkembang sesuai harapan.';
    } elseif ($dominan === 'MB') {
        $t = 'Ananda ' . $nama . ' mulai berkembang dalam mata pelajaran ' . $mapelNama . ' dan memerlukan penguatan rutin; ' . $jumlah['MB'] . ' dari ' . $m . ' tujuan pembelajaran berada pada tahap Mulai Berkembang.';
    } else {
        $t = 'Ananda ' . $nama . ' membutuhkan bimbingan intensif dalam mata pelajaran ' . $mapelNama . '; ' . $jumlah['BB'] . ' dari ' . $m . ' tujuan pembelajaran masih pada tahap Belum Berkembang.';
    }

    $perluBimbingan = $jumlah['BB'] + $jumlah['MB'];
    if ($perluBimbingan > 0 && $dominan !== 'BB') {
        $t .= ' Perlu pendampingan pada ' . $perluBimbingan . ' tujuan pembelajaran.';
    }
    return $t;
}

/* Susun teks tampil: tersimpan (bila ada & bukan ulang) atau hasil generator */
$teksTampil = array();
$jumlahBaru = 0;
foreach ($daftar_siswa as $si) {
    $uid = (int) $si['id'];
    if (!$ulang && isset($teksTersimpan[$uid]) && trim($teksTersimpan[$uid]) !== '') {
        $teksTampil[$uid] = $teksTersimpan[$uid];
    } else {
        $jumlah = isset($rekapNilai[$uid]) ? $rekapNilai[$uid] : array('BB' => 0, 'MB' => 0, 'BSH' => 0, 'SB' => 0);
        $teksTampil[$uid] = buat_deskripsi($si['nama'], $namaMapelPilih !== '' ? $namaMapelPilih : 'mata pelajaran ini', count($daftar_tp), $jumlah);
        $jumlahBaru++;
    }
}

/* ============================================================
 * EKSPOR CSV (nama, identitas, deskripsi) - sebelum output HTML
 * ============================================================ */
if (isset($_GET['export']) && $_GET['export'] === 'csv' && $kelasGet > 0 && $mapelGet > 0) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="deskripsi_rapor_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaKelasPilih) . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', $namaMapelPilih) . '_' . $semesterGet . '_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, array('nama', 'identitas', 'deskripsi'), ';');
    foreach ($daftar_siswa as $si) {
        fputcsv($out, array(
            $si['nama'],
            ($si['identitas'] !== null ? $si['identitas'] : '-'),
            (isset($teksTampil[(int) $si['id']]) ? $teksTampil[(int) $si['id']] : ''),
        ), ';');
    }
    fclose($out);
    exit;
}

$aktif    = 'deskripsi';
$judul    = 'Deskripsi e-Rapor';
$subjudul = 'Generator deskripsi capaian siswa otomatis dari penilaian BB/MB/BSH/SB - siap salin ke e-Rapor pemerintah';
require_once '_header.php';
?>

<div class="grid grid-cols-1 gap-5">

  <!-- ================= FILTER + AKSI ================= -->
  <div class="glass rounded-2xl p-4 sm:p-5 no-print">
    <div class="flex flex-wrap items-center gap-3">
      <form method="GET" action="deskripsi.php" class="flex items-center gap-2 flex-wrap">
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

      <div class="flex items-center gap-2 ml-auto flex-wrap">
        <a href="deskripsi.php?kelas=<?php echo $kelasGet; ?>&mapel=<?php echo $mapelGet; ?>&semester=<?php echo e($semesterGet); ?>&export=csv"
           class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-extrabold text-slate-700">
          <i data-lucide="download" class="w-4 h-4 text-emerald-600"></i> Ekspor CSV
        </a>
        <button type="button" onclick="window.print()" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-extrabold text-slate-700">
          <i data-lucide="printer" class="w-4 h-4 text-sky-600"></i> Cetak
        </button>
      </div>
    </div>
    <p class="text-[11px] text-slate-400 font-semibold mt-2">
      Menampilkan: <b class="text-slate-600"><?php echo e(($namaKelasPilih !== '' ? $namaKelasPilih : '-') . ' - ' . ($namaMapelPilih !== '' ? $namaMapelPilih : '-') . ' (' . $semesterGet . ')'); ?></b>
      &bull; <?php echo count($daftar_tp); ?> TP &bull; <?php echo count($daftar_siswa); ?> siswa
      <?php if ($ulang): ?>&bull; <span class="text-violet-600 font-extrabold">mode generate ulang (perubahan manual belum disimpan akan digantikan hasil baru)</span><?php endif; ?>
    </p>
  </div>

  <?php if ($kelasGet <= 0 || $mapelGet <= 0): ?>
  <div class="glass rounded-2xl p-8 text-center">
    <i data-lucide="hand-pointer" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-sm text-slate-400 font-bold mt-3">
      <?php echo $adalahGuru ? 'Anda belum memiliki penugasan mengajar. Hubungi Waka Kurikulum.' : 'Pilih kelas dan mapel terlebih dahulu.'; ?>
    </p>
  </div>
  <?php else: ?>

  <!-- Kartu info -->
  <div class="glass rounded-2xl p-4 sm:p-5 border-l-4 !border-l-violet-500 no-print">
    <div class="flex items-start gap-3">
      <div class="w-9 h-9 rounded-xl bg-violet-500/10 border border-violet-400/30 flex items-center justify-center shrink-0">
        <i data-lucide="copy" class="w-4 h-4 text-violet-600"></i>
      </div>
      <div>
        <p class="text-xs font-extrabold text-slate-700">Salin ke e-Rapor pemerintah</p>
        <p class="text-[11px] text-slate-500 font-semibold leading-relaxed mt-0.5">
          Teks deskripsi di bawah dibuat otomatis dari rekap penilaian BB/MB/BSH/SB tiap siswa dan boleh diedit langsung.
          Setelah disimpan, salin (copy) tiap teks ke kolom deskripsi mata pelajaran pada aplikasi e-Rapor pemerintah,
          atau gunakan <b>Ekspor CSV</b> untuk diimpor massal. Tekan <b>Generate Ulang</b> untuk menimpa semua teks dengan hasil generator terbaru.
        </p>
      </div>
    </div>
  </div>

  <form method="POST" action="deskripsi.php" id="form-deskripsi">
    <input type="hidden" name="aksi" value="simpan">
    <input type="hidden" name="kelas" value="<?php echo $kelasGet; ?>">
    <input type="hidden" name="mapel" value="<?php echo $mapelGet; ?>">
    <input type="hidden" name="semester" value="<?php echo e($semesterGet); ?>">

    <!-- Daftar siswa -->
    <div class="glass rounded-2xl p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
        <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
          <i data-lucide="file-text" class="w-5 h-5 text-sky-600"></i> Deskripsi per Siswa
          <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_siswa); ?> siswa</span>
          <?php if ($jumlahBaru > 0): ?>
          <span class="badge border-violet-300 text-violet-700 bg-violet-50"><?php echo $jumlahBaru; ?> teks baru dari generator</span>
          <?php endif; ?>
        </h2>
        <div class="flex items-center gap-2 no-print">
          <button type="submit" name="ulang_btn" value="1"
                  onclick="return confirm('Generate ulang SEMUA deskripsi? Teks yang belum disimpan akan ditimpa hasil baru.');"
                  class="h-10 px-4 rounded-xl bg-violet-500/10 border border-violet-400/40 text-violet-700 text-xs font-extrabold glass-hover flex items-center gap-1.5">
            <i data-lucide="refresh-cw" class="w-4 h-4"></i> Generate Ulang
          </button>
          <button type="submit" class="h-10 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-1.5">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Semua
          </button>
        </div>
      </div>

      <?php if (count($daftar_siswa) === 0): ?>
      <p class="text-xs text-slate-400 font-bold text-center py-6">Belum ada siswa pada kelas ini.</p>
      <?php elseif (count($daftar_tp) === 0): ?>
      <p class="text-xs text-slate-400 font-bold text-center py-6">
        Belum ada TP pada semester ini - isi Bank CP &amp; TP dulu agar deskripsi bisa dihitung dari penilaian.
      </p>
      <?php else: ?>
      <table class="w-full" id="tabel-deskripsi">
        <tbody>
        <?php foreach ($daftar_siswa as $si): $uid = (int) $si['id'];
            $jumlah = isset($rekapNilai[$uid]) ? $rekapNilai[$uid] : array('BB' => 0, 'MB' => 0, 'BSH' => 0, 'SB' => 0);
            $totalNilai = $jumlah['BB'] + $jumlah['MB'] + $jumlah['BSH'] + $jumlah['SB'];
        ?>
        <tr><td class="align-top pb-3">
          <div class="rounded-xl border border-slate-200 bg-white/70 p-4">
          <div class="flex flex-wrap items-center gap-2 mb-2">
            <p class="text-xs font-extrabold text-slate-700"><?php echo e($si['nama']); ?></p>
            <span class="text-[10px] text-slate-400 font-semibold"><?php echo e($si['identitas'] !== null ? $si['identitas'] : '-'); ?></span>
            <div class="flex items-center gap-1.5 ml-auto">
              <span class="badge border-rose-300 text-rose-700 bg-rose-50">BB <?php echo $jumlah['BB']; ?></span>
              <span class="badge border-amber-300 text-amber-700 bg-amber-50">MB <?php echo $jumlah['MB']; ?></span>
              <span class="badge border-sky-300 text-sky-700 bg-sky-50">BSH <?php echo $jumlah['BSH']; ?></span>
              <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50">SB <?php echo $jumlah['SB']; ?></span>
              <?php if ($totalNilai === 0): ?>
              <span class="badge border-slate-300 text-slate-500 bg-slate-50">belum ada nilai</span>
              <?php endif; ?>
            </div>
          </div>
          <textarea name="teks[<?php echo $uid; ?>]" rows="3" class="inp text-[13px] !font-medium leading-relaxed"
                    placeholder="Deskripsi capaian siswa..."><?php echo e(isset($teksTampil[$uid]) ? $teksTampil[$uid] : ''); ?></textarea>
        </div>
        </td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </form>
  <?php endif; ?>
</div>

<style>
  @media print {
    #sidebar, header, .no-print, footer { display: none !important; }
    body { background: #fff !important; }
    #area-konten { padding-left: 0 !important; }
    .glass { box-shadow: none !important; background: #fff !important; }
    textarea.inp { border: none !important; resize: none; }
  }
</style>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-deskripsi',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});
</script>

<?php require_once '_footer.php'; ?>
