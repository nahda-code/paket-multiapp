<?php
/* ============================================================
 * SIAKAD - admin/jurnal.php
 * ------------------------------------------------------------
 * JURNAL MENGAJAR + SINKRON ABSENSI (siakad_jurnal):
 *   - Form: tanggal (default hari ini), kelas, mapel, urutan slot
 *     Pelajaran sesuai hari tanggal, guru (role guru = diri
 *     sendiri, readonly), topik, materi, catatan.
 *   - Panel ABSENSI otomatis read-only: siswa kelas_anggota
 *     is_current + status presensi_log tanggal itu (chip warna)
 *     + ringkasan jumlah. Sumber = aplikasi Presensi (kiosk).
 *   - Tabel daftar jurnal (role guru hanya miliknya) + Edit/Hapus.
 * Semua peran boleh; guru otomatis terfilter guru_id sendiri.
 * ============================================================ */
require_once '_init.php';

$adalahGuru = ($admin_role === 'guru');

$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

function badge_mapel_jur($nama, $warna) {
    $w = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $warna) ? $warna : '#6366F1';
    $teks = mb_strlen((string) $nama) > 15 ? mb_substr((string) $nama, 0, 13) . '...' : $nama;
    return '<span class="badge max-w-[120px] truncate" title="' . e($nama) . '" style="background:' . $w . '1A; color:' . $w . '; border-color:' . $w . '55">' . e($teks) . '</span>';
}

/* ============================================================
 * AKSI POST (PRG + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Simpan (INSERT) / Update (edit) ---------- */
    if ($aksi === 'simpan') {
        $tanggal = trim(isset($_POST['tanggal']) ? $_POST['tanggal'] : '');
        $kelasId = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $mapelId = (int) (isset($_POST['mapel_id']) ? $_POST['mapel_id'] : 0);
        $urutan  = (int) (isset($_POST['urutan']) ? $_POST['urutan'] : 0);
        $guruId  = $adalahGuru ? $admin_id : (int) (isset($_POST['guru_id']) ? $_POST['guru_id'] : 0);
        $topik   = trim(isset($_POST['topik']) ? $_POST['topik'] : '');
        $materi  = trim(isset($_POST['materi']) ? $_POST['materi'] : '');
        $catatan = trim(isset($_POST['catatan']) ? $_POST['catatan'] : '');
        $editId  = (int) (isset($_POST['edit_id']) ? $_POST['edit_id'] : 0);

        $kembali = 'jurnal.php?tanggal=' . urlencode($tanggal) . '&kelas=' . $kelasId;

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false) {
            flash_err('Tanggal tidak valid.');
        } elseif ($kelasId <= 0 || $mapelId <= 0) {
            flash_err('Kelas dan mapel wajib dipilih.');
        } elseif ($guruId <= 0) {
            flash_err('Guru pengajar wajib dipilih.');
        } elseif ($topik === '') {
            flash_err('Topik pembelajaran wajib diisi.');
        } else {
            /* urutan harus slot Pelajaran aktif pada hari tanggal tsb (0 = tidak diisi) */
            $hariTgl = (int) date('N', strtotime($tanggal));
            if ($hariTgl > 6) { $hariTgl = 6; }
            if ($urutan > 0) {
                $qS = mysqli_prepare($koneksi,
                    "SELECT id FROM siakad_slot WHERE hari = ? AND urutan = ? AND tipe = 'Pelajaran' AND aktif = 1 LIMIT 1");
                mysqli_stmt_bind_param($qS, 'ii', $hariTgl, $urutan);
                mysqli_stmt_execute($qS);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qS))) { $urutan = 0; }
            }
            $urutanDb = ($urutan > 0) ? $urutan : null;

            /* kelas & mapel harus ada */
            $adaRef = true;
            $qR = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($qR, 'i', $kelasId);
            mysqli_stmt_execute($qR);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qR))) { $adaRef = false; }
            if ($adaRef) {
                $qR2 = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($qR2, 'i', $mapelId);
                mysqli_stmt_execute($qR2);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($qR2))) { $adaRef = false; }
            }

            if (!$adaRef) {
                flash_err('Kelas atau mapel tidak ditemukan.');
            } elseif ($editId > 0) {
                /* ---------- UPDATE (guru hanya boleh miliknya) ---------- */
                $lama = null;
                $qL = mysqli_prepare($koneksi, "SELECT id, guru_id FROM siakad_jurnal WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($qL, 'i', $editId);
                mysqli_stmt_execute($qL);
                $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($qL));
                if (!$lama || ($adalahGuru && (int) $lama['guru_id'] !== $admin_id)) {
                    flash_err('Jurnal tidak ditemukan / bukan milik Anda.');
                } else {
                    $upd = mysqli_prepare($koneksi,
                        "UPDATE siakad_jurnal
                         SET tanggal = ?, kelas_id = ?, mapel_id = ?, guru_id = ?, urutan = ?, topik = ?, materi = ?, catatan = ?
                         WHERE id = ?");
                    mysqli_stmt_bind_param($upd, 'siiiisssi', $tanggal, $kelasId, $mapelId, $guruId, $urutanDb, $topik, $materi, $catatan, $editId);
                    if (mysqli_stmt_execute($upd)) {
                        flash_ok('Jurnal mengajar berhasil diperbarui.');
                    } else {
                        flash_err('Gagal memperbarui jurnal.');
                    }
                }
            } else {
                /* ---------- INSERT ---------- */
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO siakad_jurnal (tanggal, kelas_id, mapel_id, guru_id, urutan, topik, materi, catatan)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'siiiisss', $tanggal, $kelasId, $mapelId, $guruId, $urutanDb, $topik, $materi, $catatan);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Jurnal mengajar tanggal <b>' . e(tgl_id($tanggal)) . '</b> berhasil disimpan. Absensi siswa otomatis tersinkron dari log presensi.');
                } else {
                    flash_err('Gagal menyimpan jurnal.');
                }
            }
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- Hapus ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $lama = null;
        $qL = mysqli_prepare($koneksi, "SELECT id, guru_id FROM siakad_jurnal WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($qL, 'i', $id);
        mysqli_stmt_execute($qL);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($qL));
        if (!$lama || ($adalahGuru && (int) $lama['guru_id'] !== $admin_id)) {
            flash_err('Jurnal tidak ditemukan / bukan milik Anda.');
        } else {
            $del = mysqli_prepare($koneksi, "DELETE FROM siakad_jurnal WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Jurnal berhasil dihapus.');
            } else {
                flash_err('Gagal menghapus jurnal.');
            }
        }
        header('Location: jurnal.php');
        exit;
    }

    header('Location: jurnal.php');
    exit;
}

/* ============================================================
 * FILTER GET + DATA MASTER
 * ============================================================ */
$tanggalGet = isset($_GET['tanggal']) ? trim((string) $_GET['tanggal']) : date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalGet) || strtotime($tanggalGet) === false) {
    $tanggalGet = date('Y-m-d');
}
$kelasGet = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$editId   = (int) (isset($_GET['edit']) ? $_GET['edit'] : 0);

/* Filter daftar jurnal: 'hari' (default, hanya tanggal hari ini) atau 'semua'.
 * Cocok untuk pemantauan waka kurikulum: daftar tidak lagi menampilkan
 * jurnal hari-hari lalu kecuali "Semua tanggal" dipilih. */
$tampilGet = isset($_GET['tampil']) ? trim((string) $_GET['tampil']) : 'hari';
if (!in_array($tampilGet, array('hari', 'semua'), true)) { $tampilGet = 'hari'; }

$daftar_kelas = array();
if ($taId > 0) {
    $rK = mysqli_query($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = " . $taId . " ORDER BY nama ASC");
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; } }
}

$daftar_mapel = array();
$rM = mysqli_query($koneksi, "SELECT id, kode, nama, warna FROM siakad_mapel ORDER BY nama ASC");
if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }

/* Guru untuk select (admin/kurikulum). Role guru = diri sendiri. */
$daftar_guru = array();
if (!$adalahGuru) {
    $rG = mysqli_query($koneksi, "SELECT id, nama, role FROM admins WHERE role IN ('guru','kurikulum') ORDER BY nama ASC");
    if ($rG) { while ($row = mysqli_fetch_assoc($rG)) { $daftar_guru[] = $row; } }
}

/* Slot Pelajaran per hari untuk dropdown urutan (dipakai JS juga) */
$slotPerHari = array();
$slotPerHariJs = array();
$rS = mysqli_query($koneksi,
    "SELECT hari, urutan, label, jam_mulai, jam_selesai FROM siakad_slot
     WHERE tipe = 'Pelajaran' AND aktif = 1 AND hari BETWEEN 1 AND 6
     ORDER BY hari ASC, urutan ASC");
if ($rS) {
    while ($row = mysqli_fetch_assoc($rS)) {
        $h = (int) $row['hari'];
        $slotPerHari[$h][] = array('urutan' => (int) $row['urutan'], 'label' => $row['label'],
            'jam' => substr($row['jam_mulai'], 0, 5) . '-' . substr($row['jam_selesai'], 0, 5));
        $slotPerHariJs[] = array('hari' => $h, 'urutan' => (int) $row['urutan'], 'label' => $row['label'],
            'jam' => substr($row['jam_mulai'], 0, 5) . '-' . substr($row['jam_selesai'], 0, 5));
    }
}

/* ---------- Data edit (?edit=ID) ---------- */
$formTanggal = $tanggalGet;
$formKelas   = $kelasGet;
$formMapel   = 0;
$formUrutan  = 0;
$formGuru    = $adalahGuru ? $admin_id : 0;
$formTopik   = '';
$formMateri  = '';
$formCatatan = '';
$judulForm   = 'Tulis Jurnal';

if ($editId > 0) {
    $qE = mysqli_prepare($koneksi, "SELECT * FROM siakad_jurnal WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($qE, 'i', $editId);
    mysqli_stmt_execute($qE);
    $rowE = mysqli_fetch_assoc(mysqli_stmt_get_result($qE));
    if ($rowE && (!$adalahGuru || (int) $rowE['guru_id'] === $admin_id)) {
        $formTanggal = $rowE['tanggal'];
        $formKelas   = (int) $rowE['kelas_id'];
        $formMapel   = (int) $rowE['mapel_id'];
        $formUrutan  = ($rowE['urutan'] === null ? 0 : (int) $rowE['urutan']);
        $formGuru    = (int) $rowE['guru_id'];
        $formTopik   = $rowE['topik'];
        $formMateri  = ($rowE['materi'] === null ? '' : $rowE['materi']);
        $formCatatan = ($rowE['catatan'] === null ? '' : $rowE['catatan']);
        $judulForm   = 'Edit Jurnal';
    } else {
        $editId = 0;
    }
}

/* Hari dari tanggal form (Minggu 7 -> perlakukan 6) */
$hariForm = (int) date('N', strtotime($formTanggal));
if ($hariForm > 6) { $hariForm = 6; }

/* ============================================================
 * PANEL ABSENSI (read-only) bila kelas terpilih
 * ============================================================ */
$daftar_absensi = array();
$ringAbsen = array('H' => 0, 'S' => 0, 'I' => 0, 'A' => 0, 'belum' => 0);
if ($formKelas > 0) {
    $qA = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis_kelamin, p.status_harian
         FROM kelas_anggota ka
         JOIN users u ON u.id = ka.user_id
         LEFT JOIN presensi_log p ON p.user_id = ka.user_id AND p.tanggal = ?
         WHERE ka.kelas_id = ? AND ka.is_current = 1
         ORDER BY u.nama ASC");
    mysqli_stmt_bind_param($qA, 'si', $formTanggal, $formKelas);
    mysqli_stmt_execute($qA);
    $rA = mysqli_stmt_get_result($qA);
    while ($row = mysqli_fetch_assoc($rA)) {
        $st = ($row['status_harian'] === null || $row['status_harian'] === '') ? '' : $row['status_harian'];
        if ($st === 'H' || $st === 'S' || $st === 'I' || $st === 'A') { $ringAbsen[$st]++; }
        else { $ringAbsen['belum']++; $st = ''; }
        $daftar_absensi[] = array('nama' => $row['nama'], 'identitas' => $row['identitas'], 'jk' => $row['jenis_kelamin'], 'status' => $st);
    }
}

/* ============================================================
 * DAFTAR JURNAL (role guru hanya miliknya)
 * ============================================================ */
$daftar_jurnal = array();
$cond = " WHERE 1 " . ($adalahGuru ? " AND j.guru_id = " . $admin_id : "");
if ($tampilGet === 'hari') { $cond .= " AND j.tanggal = '" . date('Y-m-d') . "'"; }
if ($kelasGet > 0) { $cond .= " AND j.kelas_id = " . $kelasGet; }
$rJ = mysqli_query($koneksi,
    "SELECT j.id, j.tanggal, j.urutan, j.topik, j.materi, j.catatan, j.created_at,
            k.nama AS kelas, m.nama AS mapel, m.kode AS mapel_kode, m.warna,
            a.nama AS guru, s.label AS slot_label,
            s.jam_mulai AS slot_mulai, s.jam_selesai AS slot_selesai
     FROM siakad_jurnal j
     JOIN kelas k        ON k.id = j.kelas_id
     JOIN siakad_mapel m ON m.id = j.mapel_id
     JOIN admins a       ON a.id = j.guru_id
     LEFT JOIN siakad_slot s ON s.hari = WEEKDAY(j.tanggal) + 1 AND s.urutan = j.urutan AND s.tipe = 'Pelajaran' AND s.aktif = 1
     " . $cond . "
     ORDER BY j.tanggal DESC, j.id DESC
     LIMIT 200");
if ($rJ) { while ($row = mysqli_fetch_assoc($rJ)) { $daftar_jurnal[] = $row; } }

/* ---------- Data lengkap per jurnal untuk MODAL LIHAT ISI ----------
   Di-embed ke JSON di bawah; dipakai tombol lihat (akun admin/
   waka kurikulum melihat semua, guru melihat miliknya). */
$jurnalDataJson = array();
foreach ($daftar_jurnal as $jd) {
    $slotTeks = '';
    if ($jd['urutan'] !== null) {
        $slotTeks = 'Slot ' . (int) $jd['urutan'];
        if ($jd['slot_label'] !== null && $jd['slot_label'] !== '') { $slotTeks .= ' - ' . $jd['slot_label']; }
        if ($jd['slot_mulai'] !== null && $jd['slot_mulai'] !== '') {
            $slotTeks .= ' (' . substr($jd['slot_mulai'], 0, 5) . '-' . substr($jd['slot_selesai'], 0, 5) . ')';
        }
    } else {
        $slotTeks = 'Tanpa slot JP';
    }
    $jurnalDataJson[] = array(
        'id'       => (int) $jd['id'],
        'tanggal'  => tgl_id($jd['tanggal']),
        'slot'     => $slotTeks,
        'kelas'    => ($jd['kelas'] !== null ? $jd['kelas'] : '-'),
        'mapel'    => ($jd['mapel'] !== null ? $jd['mapel'] : '-'),
        'warna'    => ($jd['warna'] !== null ? $jd['warna'] : '#6366F1'),
        'guru'     => ($jd['guru'] !== null ? $jd['guru'] : '-'),
        'topik'    => $jd['topik'],
        'materi'   => ($jd['materi'] === null ? '' : $jd['materi']),
        'catatan'  => ($jd['catatan'] === null ? '' : $jd['catatan']),
        'jam_isi'  => ($jd['created_at'] !== null ? substr($jd['created_at'], 11, 5) : ''),
    );
}
unset($jd);

$aktif    = 'jurnal';
$judul    = 'Jurnal Mengajar';
$subjudul = 'Catatan KBM + sinkronisasi otomatis absensi siswa dari presensi harian';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= FORM JURNAL ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <div class="flex items-center justify-between gap-2 mb-1">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="notebook-pen" class="w-5 h-5 text-violet-600"></i> <?php echo e($judulForm); ?>
      </h2>
      <?php if ($editId > 0): ?>
      <a href="jurnal.php<?php echo ($tanggalGet !== date('Y-m-d') || $kelasGet > 0) ? '?tanggal=' . urlencode($tanggalGet) . '&kelas=' . $kelasGet : ''; ?>"
         class="text-[11px] font-extrabold text-slate-400 hover:text-violet-600">+ jurnal baru</a>
      <?php endif; ?>
    </div>
    <p class="text-xs text-slate-500 font-medium mb-4">
      Pilih slot JP sesuai hari - absensi kelas otomatis ditampilkan di bawah.
    </p>

    <form method="POST" action="jurnal.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="edit_id" value="<?php echo $editId; ?>">

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="lbl">Tanggal</label>
          <input type="date" name="tanggal" id="f-tanggal" value="<?php echo e($formTanggal); ?>" required class="inp" />
        </div>
        <div>
          <label class="lbl">Slot JP</label>
          <select name="urutan" id="f-urutan" class="inp">
            <option value="0">Tanpa slot</option>
            <?php foreach ((isset($slotPerHari[$hariForm]) ? $slotPerHari[$hariForm] : array()) as $sl): ?>
            <option value="<?php echo (int) $sl['urutan']; ?>" <?php echo (int) $sl['urutan'] === $formUrutan ? 'selected' : ''; ?>>
              <?php echo e($sl['label'] . ' (' . $sl['jam'] . ')'); ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div>
        <label class="lbl">Kelas</label>
        <select name="kelas_id" id="f-kelas" required class="inp">
          <option value="">Pilih kelas</option>
          <?php foreach ($daftar_kelas as $k): ?>
          <option value="<?php echo (int) $k['id']; ?>" <?php echo (int) $k['id'] === $formKelas ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="lbl">Mata Pelajaran</label>
        <select name="mapel_id" required class="inp">
          <option value="">Pilih mapel</option>
          <?php foreach ($daftar_mapel as $mp): ?>
          <option value="<?php echo (int) $mp['id']; ?>" <?php echo (int) $mp['id'] === $formMapel ? 'selected' : ''; ?>><?php echo e($mp['kode'] . ' - ' . $mp['nama']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="lbl">Guru Pengajar</label>
        <?php if ($adalahGuru): ?>
        <input type="hidden" name="guru_id" value="<?php echo $admin_id; ?>">
        <input type="text" value="<?php echo e($admin_nama); ?> (Anda)" readonly disabled class="inp !bg-slate-100 text-slate-500" />
        <?php else: ?>
        <select name="guru_id" required class="inp">
          <option value="">Pilih guru</option>
          <?php foreach ($daftar_guru as $g): ?>
          <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) $g['id'] === $formGuru ? 'selected' : ''; ?>><?php echo e($g['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <?php endif; ?>
      </div>

      <div>
        <label class="lbl">Topik Pembelajaran</label>
        <input type="text" name="topik" required maxlength="200" value="<?php echo e($formTopik); ?>" placeholder="mis. Sistem Bilangan Biner" class="inp" />
      </div>

      <div>
        <label class="lbl">Materi / Kegiatan</label>
        <textarea name="materi" rows="3" maxlength="2000" placeholder="Rincian materi, metode, dan kegiatan kelas..." class="inp"><?php echo e($formMateri); ?></textarea>
      </div>

      <div>
        <label class="lbl">Catatan</label>
        <input type="text" name="catatan" maxlength="255" value="<?php echo e($formCatatan); ?>" placeholder="mis. 2 siswa terlambat, PR hal 45" class="inp" />
      </div>

      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="save" class="w-4 h-4"></i> <?php echo $editId > 0 ? 'Simpan Perubahan' : 'Simpan Jurnal'; ?>
      </button>
    </form>
  </div>

  <!-- ================= PANEL ABSENSI + DAFTAR JURNAL ================= -->
  <div class="xl:col-span-2 space-y-5">

    <!-- Panel absensi otomatis -->
    <div class="glass rounded-2xl p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
          <i data-lucide="scan-face" class="w-5 h-5 text-cyan-600"></i>
          Absensi Otomatis (read-only)
          <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo e(tgl_id($formTanggal)); ?></span>
        </h2>
        <p class="text-[10px] text-slate-400 font-semibold">Sumber: presensi_log (scan kiosk / mobile / wali kelas)</p>
      </div>

      <?php if ($formKelas <= 0): ?>
      <div class="rounded-xl border border-dashed border-slate-300 bg-white/60 px-4 py-6 text-center">
        <i data-lucide="mouse-pointer-click" class="w-6 h-6 text-slate-300 mx-auto"></i>
        <p class="text-xs text-slate-400 font-bold mt-2">Pilih kelas pada form di samping untuk melihat absensi tanggal terpilih.</p>
      </div>
      <?php else: ?>
      <div class="flex flex-wrap gap-2 mb-4">
        <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50">Hadir (H): <?php echo $ringAbsen['H']; ?></span>
        <span class="badge border-amber-300 text-amber-700 bg-amber-50">Sakit (S): <?php echo $ringAbsen['S']; ?></span>
        <span class="badge border-sky-300 text-sky-700 bg-sky-50">Izin (I): <?php echo $ringAbsen['I']; ?></span>
        <span class="badge border-rose-300 text-rose-700 bg-rose-50">Alpa (A): <?php echo $ringAbsen['A']; ?></span>
        <span class="badge border-slate-300 text-slate-500 bg-slate-50">Belum scan: <?php echo $ringAbsen['belum']; ?></span>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
        <?php foreach ($daftar_absensi as $a): ?>
          <?php
          $chipCls = 'border-slate-300 text-slate-500 bg-slate-50';
          $chipTxt = 'Belum scan';
          if ($a['status'] === 'H') { $chipCls = 'border-emerald-400/60 text-emerald-700 bg-emerald-50'; $chipTxt = 'H'; }
          if ($a['status'] === 'S') { $chipCls = 'border-amber-400/60 text-amber-700 bg-amber-50';    $chipTxt = 'S'; }
          if ($a['status'] === 'I') { $chipCls = 'border-sky-400/60 text-sky-700 bg-sky-50';          $chipTxt = 'I'; }
          if ($a['status'] === 'A') { $chipCls = 'border-rose-400/60 text-rose-700 bg-rose-50';       $chipTxt = 'A'; }
          ?>
          <div class="flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white/70 px-3 py-2">
            <span class="w-7 h-7 rounded-lg bg-slate-100 border border-slate-200 flex items-center justify-center text-[10px] font-extrabold text-slate-500 shrink-0">
              <?php echo e($a['jk'] !== null && $a['jk'] !== '' ? $a['jk'] : '?'); ?>
            </span>
            <div class="min-w-0 flex-1">
              <p class="text-xs font-extrabold text-slate-700 truncate"><?php echo e($a['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($a['identitas'] !== null ? $a['identitas'] : '-'); ?></p>
            </div>
            <span class="badge <?php echo $chipCls; ?>"><?php echo e($chipTxt); ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (count($daftar_absensi) === 0): ?>
        <p class="text-xs text-slate-400 font-bold sm:col-span-2 lg:col-span-3 text-center py-3">
          Belum ada siswa terdaftar pada kelas ini.
        </p>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <!-- Daftar jurnal -->
    <div class="glass rounded-2xl p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
          <i data-lucide="list-checks" class="w-5 h-5 text-violet-600"></i> Daftar Jurnal
          <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_jurnal); ?> entri</span>
        </h2>
        <p class="text-[10px] font-bold text-slate-400 hidden sm:block">klik topik / tombol mata untuk melihat isi lengkap jurnal</p>
        <form method="GET" action="jurnal.php" class="flex items-center gap-2">
          <select name="tampil" onchange="this.form.submit()" title="Rentang tanggal daftar jurnal"
                  class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">
            <option value="hari" <?php echo $tampilGet === 'hari' ? 'selected' : ''; ?>>Hari ini saja</option>
            <option value="semua" <?php echo $tampilGet === 'semua' ? 'selected' : ''; ?>>Semua tanggal</option>
          </select>
          <select name="kelas" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700">
            <option value="0">Semua kelas</option>
            <?php foreach ($daftar_kelas as $k): ?>
            <option value="<?php echo (int) $k['id']; ?>" <?php echo (int) $k['id'] === $kelasGet ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
            <?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="h-10 px-3 rounded-xl glass text-xs font-bold">Ganti</button></noscript>
        </form>
      </div>

      <div class="overflow-x-auto">
        <table id="tabel-jurnal" class="w-full text-sm min-w-[640px]">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-500">
              <th class="px-2.5 py-3 font-extrabold">Tanggal</th>
              <th class="px-2.5 py-3 font-extrabold">Kelas</th>
              <th class="px-2.5 py-3 font-extrabold">Mapel</th>
              <th class="px-2.5 py-3 font-extrabold">Guru</th>
              <th class="px-2.5 py-3 font-extrabold">Topik</th>
              <th class="px-2.5 py-3 font-extrabold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($daftar_jurnal) === 0): ?>
            <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada jurnal mengajar.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar_jurnal as $j): ?>
            <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
              <td class="px-2.5 py-3 whitespace-nowrap" data-nilai="<?php echo e($j['tanggal']); ?>">
                <p class="text-xs font-extrabold text-slate-700"><?php echo e(date('d-m-Y', strtotime($j['tanggal']))); ?></p>
                <p class="text-[10px] text-slate-400 font-semibold"><?php echo $j['urutan'] !== null ? 'Slot ' . (int) $j['urutan'] . ($j['slot_label'] !== null ? ' - ' . e($j['slot_label']) : '') : '-'; ?></p>
              </td>
              <td class="px-2.5 py-3 font-bold text-slate-700 whitespace-nowrap"><?php echo e($j['kelas']); ?></td>
              <td class="px-2.5 py-3"><?php echo badge_mapel_jur($j['mapel'], $j['warna']); ?></td>
              <td class="px-2.5 py-3 text-slate-600 text-xs font-semibold max-w-[110px]"><span class="block truncate" title="<?php echo e($j['guru']); ?>"><?php echo e($j['guru']); ?></span></td>
              <td class="px-2.5 py-3 max-w-[175px]">
                <button type="button" data-lihat="<?php echo (int) $j['id']; ?>" title="Klik untuk melihat isi lengkap jurnal" class="text-left w-full group/judul">
                  <p class="text-xs font-bold text-slate-700 truncate group-hover/judul:text-violet-600 transition flex items-center gap-1">
                    <?php echo e($j['topik']); ?>
                    <i data-lucide="chevrons-right" class="w-3 h-3 text-slate-300 group-hover/judul:text-violet-500 shrink-0 transition"></i>
                  </p>
                </button>
                <?php if ($j['catatan'] !== null && $j['catatan'] !== ''): ?>
                <p class="text-[10px] text-slate-400 font-semibold truncate"><?php echo e($j['catatan']); ?></p>
                <?php endif; ?>
              </td>
              <td class="px-2.5 py-3">
                <div class="flex items-center justify-end gap-1">
                  <button type="button" data-lihat="<?php echo (int) $j['id']; ?>" title="Lihat isi jurnal"
                          class="w-7 h-7 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                    <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                  </button>
                  <a href="jurnal.php?edit=<?php echo (int) $j['id']; ?>&tanggal=<?php echo e($j['tanggal']); ?>&kelas=<?php echo $kelasGet; ?>&tampil=<?php echo e($tampilGet); ?>"
                     title="Edit jurnal" class="w-7 h-7 rounded-lg bg-violet-500/10 border border-violet-400/30 text-violet-600 flex items-center justify-center hover:bg-violet-500/25 transition">
                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                  </a>
                  <form method="POST" action="jurnal.php" onsubmit="return confirm('Yakin hapus jurnal ini?');">
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" value="<?php echo (int) $j['id']; ?>">
                    <button type="submit" title="Hapus jurnal" class="w-7 h-7 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                      <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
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
  </div>
</div>

<!-- ================= MODAL LIHAT ISI JURNAL ================= -->
<div id="modal-jurnal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
  <div id="mj-latar" class="absolute inset-0 bg-slate-900/55 backdrop-blur-sm"></div>
  <div class="relative w-full max-w-2xl max-h-[90vh] overflow-y-auto bg-white rounded-3xl shadow-2xl border border-slate-200">
    <div class="sticky top-0 z-10 bg-white/85 backdrop-blur-md px-6 pt-5 pb-4 border-b border-slate-100">
      <div class="flex items-start gap-3">
        <span class="w-11 h-11 rounded-2xl bg-violet-500/10 border border-violet-400/30 flex items-center justify-center shrink-0">
          <i data-lucide="notebook-text" class="w-5 h-5 text-violet-600"></i>
        </span>
        <div class="min-w-0 flex-1">
          <div class="flex items-center gap-2 flex-wrap">
            <span id="mj-mapel" class="badge" style="background:#6366F11A;color:#6366F1;border-color:#6366F155">-</span>
            <span id="mj-slot" class="badge border-slate-300 text-slate-600 bg-slate-50">-</span>
          </div>
          <p class="text-sm font-extrabold text-slate-800 mt-1.5">Isi Jurnal Mengajar</p>
          <p id="mj-tanggal" class="text-[11px] text-slate-500 font-semibold mt-0.5">-</p>
        </div>
        <button type="button" id="mj-tutup" title="Tutup"
                class="w-9 h-9 rounded-xl bg-slate-100 border border-slate-200 text-slate-500 flex items-center justify-center hover:bg-rose-500/10 hover:border-rose-300 hover:text-rose-600 transition shrink-0">
          <i data-lucide="x" class="w-4.5 h-4.5"></i>
        </button>
      </div>
      <div id="mj-garis" class="h-1 rounded-full mt-3" style="background:linear-gradient(90deg,#6366F1,#6366F100)"></div>
    </div>

    <div class="px-6 py-5 space-y-4">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div class="rounded-2xl bg-slate-50 border border-slate-200 px-4 py-3 flex items-center gap-3">
          <span class="w-9 h-9 rounded-xl bg-cyan-500/10 border border-cyan-400/30 flex items-center justify-center shrink-0">
            <i data-lucide="users" class="w-4 h-4 text-cyan-600"></i>
          </span>
          <div class="min-w-0">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Kelas</p>
            <p id="mj-kelas" class="text-sm font-extrabold text-slate-700 truncate">-</p>
          </div>
        </div>
        <div class="rounded-2xl bg-slate-50 border border-slate-200 px-4 py-3 flex items-center gap-3">
          <span class="w-9 h-9 rounded-xl bg-violet-500/10 border border-violet-400/30 flex items-center justify-center shrink-0">
            <i data-lucide="user-round" class="w-4 h-4 text-violet-600"></i>
          </span>
          <div class="min-w-0">
            <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Guru Pengajar</p>
            <p id="mj-guru" class="text-sm font-extrabold text-slate-700 truncate">-</p>
          </div>
        </div>
      </div>

      <div class="rounded-2xl bg-violet-500/[.06] border border-violet-400/25 px-4 py-3.5">
        <p class="text-[10px] font-extrabold text-violet-500 uppercase tracking-wider mb-1">Topik Pembelajaran</p>
        <p id="mj-topik" class="text-sm font-extrabold text-slate-800 leading-snug">-</p>
      </div>

      <div class="rounded-2xl bg-white border border-slate-200 px-4 py-3.5">
        <p class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
          <i data-lucide="book-open" class="w-3.5 h-3.5"></i> Materi / Kegiatan
        </p>
        <p id="mj-materi" class="text-sm text-slate-700 font-medium whitespace-pre-line leading-relaxed">-</p>
      </div>

      <div id="mj-katatan-wadah" class="rounded-2xl bg-amber-500/[.07] border border-amber-400/30 px-4 py-3.5">
        <p class="text-[10px] font-extrabold text-amber-600 uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
          <i data-lucide="clipboard-pen" class="w-3.5 h-3.5"></i> Catatan
        </p>
        <p id="mj-catatan" class="text-sm text-slate-700 font-medium leading-relaxed">-</p>
      </div>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-jurnal', kolomNoSort: [5], awal: 10 });

/* ============================================================
 * MODAL LIHAT ISI JURNAL
 * Tombol mata (data-lihat) membuka popup berisi jurnal lengkap:
 * topik, materi, catatan, slot JP, guru, kelas, mapel, jam diisi.
 * Bisa dipakai admin, waka kurikulum, dan guru (miliknya).
 * ============================================================ */
var dataJurnal = <?php echo json_encode($jurnalDataJson, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

function escapeJurnal(s) {
  return String(s == null ? '' : s)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function bukaJurnal(id) {
  var j = null;
  for (var i = 0; i < dataJurnal.length; i++) { if (dataJurnal[i].id === id) { j = dataJurnal[i]; break; } }
  if (!j) { return; }
  var warna = /^#[0-9A-Fa-f]{6}$/.test(j.warna) ? j.warna : '#6366F1';
  var el = document.getElementById('modal-jurnal');
  document.getElementById('mj-mapel').textContent = j.mapel;
  document.getElementById('mj-mapel').style.background = warna + '1A';
  document.getElementById('mj-mapel').style.color = warna;
  document.getElementById('mj-mapel').style.borderColor = warna + '55';
  document.getElementById('mj-garis').style.background = 'linear-gradient(90deg,' + warna + ',' + warna + '00)';
  document.getElementById('mj-tanggal').textContent = j.tanggal + (j.jam_isi ? '  •  diisi ' + j.jam_isi : '');
  document.getElementById('mj-slot').textContent = j.slot;
  document.getElementById('mj-kelas').textContent = j.kelas;
  document.getElementById('mj-guru').textContent = j.guru;
  document.getElementById('mj-topik').textContent = j.topik;
  var matEl = document.getElementById('mj-materi');
  matEl.textContent = j.materi !== '' ? j.materi : '(tidak diisi - hanya topik)';
  matEl.className = j.materi !== ''
    ? 'text-sm text-slate-700 font-medium whitespace-pre-line leading-relaxed'
    : 'text-sm text-slate-400 font-medium italic';
  var katEl = document.getElementById('mj-katatan-wadah');
  if (j.catatan !== '') {
    katEl.classList.remove('hidden');
    document.getElementById('mj-catatan').textContent = j.catatan;
  } else { katEl.classList.add('hidden'); }
  el.classList.remove('hidden');
  el.classList.add('flex');
  document.body.style.overflow = 'hidden';
}

function tutupJurnal() {
  var el = document.getElementById('modal-jurnal');
  el.classList.add('hidden');
  el.classList.remove('flex');
  document.body.style.overflow = '';
}

/* Klik tombol mata: pakai delegation agar tetap hidup setelah
   tabel.js memindahkan urutan baris (sort / pagination). */
document.getElementById('tabel-jurnal').addEventListener('click', function (ev) {
  var t = ev.target.closest('[data-lihat]');
  if (t) { bukaJurnal(parseInt(t.getAttribute('data-lihat'), 10)); }
});

/* Tutup: tombol X, klik latar, tombol ESC */
document.getElementById('mj-tutup').addEventListener('click', tutupJurnal);
document.getElementById('mj-latar').addEventListener('click', tutupJurnal);
document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { tutupJurnal(); } });

/* ---------- Slot JP mengikuti hari dari tanggal ---------- */
var slotPerHari = <?php echo json_encode($slotPerHariJs); ?>;
var slotTerpilih = <?php echo (int) $formUrutan; ?>;

function isiSlot() {
  var tgl = document.getElementById('f-tanggal').value;
  var sel = document.getElementById('f-urutan');
  var hari = 6;
  if (tgl) {
    var d = new Date(tgl + 'T00:00:00');
    var n = d.getDay(); /* 0=Minggu .. 6=Sabtu */
    hari = (n === 0) ? 6 : n; /* Minggu diperlakukan Sabtu per kebijakan slot */
  }
  var html = '<option value="0">Tanpa slot</option>';
  slotPerHari.forEach(function (s) {
    if (s.hari !== hari) { return; }
    var terpilih = (parseInt(s.urutan, 10) === slotTerpilih) ? ' selected' : '';
    html += '<option value="' + s.urutan + '"' + terpilih + '>' + s.label + ' (' + s.jam + ')</option>';
  });
  sel.innerHTML = html;
}

document.getElementById('f-tanggal').addEventListener('change', function () {
  slotTerpilih = 0;
  isiSlot();
});
</script>

<?php require_once '_footer.php'; ?>
