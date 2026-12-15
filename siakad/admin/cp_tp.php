<?php
/* ============================================================
 * SIAKAD - admin/cp_tp.php
 * ------------------------------------------------------------
 * BANK CAPAIAN PEMBELAJARAN (CP) & TUJUAN PEMBELAJARAN (TP):
 *   - Filter GET: mapel + kelas (TA aktif).
 *   - Kartu per CP (deskripsi, badge jumlah TP, edit/hapus) dengan
 *     daftar TP di bawahnya (badge semester, edit/hapus).
 *   - IMPORT CSV/XLSX: kolom mapel_kode, kelas_nama, cp, tp,
 *     semester -> dipetakan ke siakad_mapel.kode & kelas.nama
 *     (TA aktif); CP deskripsi sama = dilewati. Hasil per baris
 *     ditampilkan (berhasil/skip).
 *   - CLONE: salin CP+TP dari tahun ajaran lain ke TA aktif
 *     (mengikuti filter mapel/kelas aktif atau semua).
 * Semua peran aplikasi boleh (admin / kurikulum / guru).
 * ============================================================ */
require_once '_init.php';

$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

$mapelGet = (int) (isset($_GET['mapel']) ? $_GET['mapel'] : 0);
$kelasGet = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$kembali  = 'cp_tp.php?mapel=' . $mapelGet . '&kelas=' . $kelasGet;

$SEMESTER_SAH = array('Ganjil', 'Genap');

/* ============================================================
 * AKSI POST (PRG + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Tambah CP ---------- */
    if ($aksi === 'tambah_cp') {
        $mapelId = (int) (isset($_POST['mapel_id']) ? $_POST['mapel_id'] : 0);
        $kelasId = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $desk    = trim(isset($_POST['deskripsi']) ? $_POST['deskripsi'] : '');
        if ($taId <= 0 || $mapelId <= 0 || $kelasId <= 0 || $desk === '') {
            flash_err('Mapel, kelas, dan deskripsi CP wajib diisi.');
        } else {
            $cek = mysqli_prepare($koneksi,
                "SELECT id FROM siakad_cp WHERE mapel_id = ? AND kelas_id = ? AND tahun_ajaran_id = ? AND deskripsi = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'iiis', $mapelId, $kelasId, $taId, $desk);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('CP dengan deskripsi yang sama sudah ada untuk mapel &amp; kelas tersebut.');
            } else {
                $ins = mysqli_prepare($koneksi,
                    "INSERT INTO siakad_cp (mapel_id, kelas_id, tahun_ajaran_id, deskripsi) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'iiis', $mapelId, $kelasId, $taId, $desk);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Capaian Pembelajaran baru berhasil ditambahkan.');
                } else {
                    flash_err('Gagal menyimpan CP.');
                }
            }
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- Edit CP ---------- */
    if ($aksi === 'edit_cp') {
        $id      = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $mapelId = (int) (isset($_POST['mapel_id']) ? $_POST['mapel_id'] : 0);
        $kelasId = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);
        $desk    = trim(isset($_POST['deskripsi']) ? $_POST['deskripsi'] : '');
        if ($id <= 0 || $mapelId <= 0 || $kelasId <= 0 || $desk === '') {
            flash_err('Data edit CP tidak lengkap.');
        } else {
            $cek = mysqli_prepare($koneksi,
                "SELECT id FROM siakad_cp WHERE mapel_id = ? AND kelas_id = ? AND tahun_ajaran_id = ? AND deskripsi = ? AND id != ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'iiisi', $mapelId, $kelasId, $taId, $desk, $id);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('CP dengan deskripsi yang sama sudah ada.');
            } else {
                $upd = mysqli_prepare($koneksi,
                    "UPDATE siakad_cp SET mapel_id = ?, kelas_id = ?, deskripsi = ? WHERE id = ? AND tahun_ajaran_id = ?");
                mysqli_stmt_bind_param($upd, 'iisii', $mapelId, $kelasId, $desk, $id, $taId);
                if (mysqli_stmt_execute($upd)) {
                    flash_ok('CP berhasil diperbarui.');
                } else {
                    flash_err('Gagal memperbarui CP.');
                }
            }
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- Hapus CP (+ TP di bawahnya) ---------- */
    if ($aksi === 'hapus_cp') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $del1 = mysqli_prepare($koneksi, "DELETE FROM siakad_tp WHERE cp_id = ?");
        mysqli_stmt_bind_param($del1, 'i', $id);
        mysqli_stmt_execute($del1);
        $del2 = mysqli_prepare($koneksi, "DELETE FROM siakad_cp WHERE id = ? AND tahun_ajaran_id = ?");
        mysqli_stmt_bind_param($del2, 'ii', $id, $taId);
        if (mysqli_stmt_execute($del2) && mysqli_stmt_affected_rows($del2) > 0) {
            flash_ok('CP beserta seluruh TP di bawahnya berhasil dihapus.');
        } else {
            flash_err('CP tidak ditemukan.');
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- Tambah TP ---------- */
    if ($aksi === 'tambah_tp') {
        $cpId  = (int) (isset($_POST['cp_id']) ? $_POST['cp_id'] : 0);
        $sem   = isset($_POST['semester']) && in_array($_POST['semester'], $SEMESTER_SAH, true) ? $_POST['semester'] : 'Ganjil';
        $desk  = trim(isset($_POST['deskripsi']) ? $_POST['deskripsi'] : '');
        if ($cpId <= 0 || $desk === '') {
            flash_err('CP tujuan dan deskripsi TP wajib diisi.');
        } else {
            $cek = mysqli_prepare($koneksi,
                "SELECT id FROM siakad_tp WHERE cp_id = ? AND semester = ? AND deskripsi = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'iss', $cpId, $sem, $desk);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('TP dengan deskripsi &amp; semester yang sama sudah ada pada CP ini.');
            } else {
                $ins = mysqli_prepare($koneksi, "INSERT INTO siakad_tp (cp_id, semester, deskripsi) VALUES (?, ?, ?)");
                mysqli_stmt_bind_param($ins, 'iss', $cpId, $sem, $desk);
                if (mysqli_stmt_execute($ins)) {
                    flash_ok('Tujuan Pembelajaran baru berhasil ditambahkan.');
                } else {
                    flash_err('Gagal menyimpan TP.');
                }
            }
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- Edit TP ---------- */
    if ($aksi === 'edit_tp') {
        $id   = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $sem  = isset($_POST['semester']) && in_array($_POST['semester'], $SEMESTER_SAH, true) ? $_POST['semester'] : 'Ganjil';
        $desk = trim(isset($_POST['deskripsi']) ? $_POST['deskripsi'] : '');
        if ($id <= 0 || $desk === '') {
            flash_err('Data edit TP tidak lengkap.');
        } else {
            $upd = mysqli_prepare($koneksi, "UPDATE siakad_tp SET semester = ?, deskripsi = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ssi', $sem, $desk, $id);
            if (mysqli_stmt_execute($upd)) {
                flash_ok('TP berhasil diperbarui.');
            } else {
                flash_err('Gagal memperbarui TP.');
            }
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- Hapus TP ---------- */
    if ($aksi === 'hapus_tp') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $del = mysqli_prepare($koneksi, "DELETE FROM siakad_tp WHERE id = ?");
        mysqli_stmt_bind_param($del, 'i', $id);
        if (mysqli_stmt_execute($del) && mysqli_stmt_affected_rows($del) > 0) {
            flash_ok('TP berhasil dihapus.');
        } else {
            flash_err('TP tidak ditemukan.');
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- IMPORT CSV / XLSX ---------- */
    if ($aksi === 'import') {
        $hasilBaris = array();
        $jmlOk = 0; $jmlSkip = 0; $jmlBaris = 0;

        if (!isset($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
            flash_err('File import belum dipilih / gagal diunggah.');
        } else {
            $namaFile = isset($_FILES['file_import']['name']) ? strtolower((string) $_FILES['file_import']['name']) : '';
            if (substr($namaFile, -5) === '.xlsx') {
                $baca = baca_xlsx($_FILES['file_import']['tmp_name']);
            } else {
                $baca = baca_csv($_FILES['file_import']['tmp_name']);
            }

            if (!$baca['ok']) {
                flash_err(e($baca['pesan']));
            } else {
                foreach ($baca['data'] as $i => $row) {
                    $no        = $i + 1;
                    $mapelKode = strtoupper(trim(isset($row['mapel_kode']) ? $row['mapel_kode'] : ''));
                    $kelasNama = trim(isset($row['kelas_nama']) ? $row['kelas_nama'] : '');
                    $cpTeks    = trim(isset($row['cp']) ? $row['cp'] : '');
                    $tpTeks    = trim(isset($row['tp']) ? $row['tp'] : '');
                    $sem       = ucfirst(strtolower(trim(isset($row['semester']) ? $row['semester'] : '')));
                    if ($sem === '') { $sem = 'Ganjil'; }
                    if (!in_array($sem, $SEMESTER_SAH, true)) { $sem = 'Ganjil'; }

                    $jmlBaris++;
                    $ket = '';

                    if ($mapelKode === '' || $cpTeks === '') {
                        $jmlSkip++;
                        $hasilBaris[] = array('no' => $no, 'mapel' => $mapelKode, 'kelas' => $kelasNama, 'ket' => 'SKIP: kode mapel / teks CP kosong');
                        continue;
                    }

                    /* maping mapel by kode & kelas by nama (TA aktif) */
                    $qM = mysqli_prepare($koneksi, "SELECT id, nama FROM siakad_mapel WHERE kode = ? LIMIT 1");
                    mysqli_stmt_bind_param($qM, 's', $mapelKode);
                    mysqli_stmt_execute($qM);
                    $mp = mysqli_fetch_assoc(mysqli_stmt_get_result($qM));

                    $qK = mysqli_prepare($koneksi, "SELECT id, nama FROM kelas WHERE nama = ? AND tahun_ajaran_id = ? LIMIT 1");
                    mysqli_stmt_bind_param($qK, 'si', $kelasNama, $taId);
                    mysqli_stmt_execute($qK);
                    $kl = mysqli_fetch_assoc(mysqli_stmt_get_result($qK));

                    if (!$mp || !$kl) {
                        $jmlSkip++;
                        $hasilBaris[] = array('no' => $no, 'mapel' => $mapelKode, 'kelas' => $kelasNama,
                            'ket' => 'SKIP: ' . (!$mp ? 'kode mapel tak dikenal' : 'kelas tak ditemukan di TA aktif'));
                        continue;
                    }

                    /* CP: skip bila deskripsi sama sudah ada, selain itu insert */
                    $qCp = mysqli_prepare($koneksi,
                        "SELECT id FROM siakad_cp WHERE mapel_id = ? AND kelas_id = ? AND tahun_ajaran_id = ? AND deskripsi = ? LIMIT 1");
                    mysqli_stmt_bind_param($qCp, 'iiis', $mp['id'], $kl['id'], $taId, $cpTeks);
                    mysqli_stmt_execute($qCp);
                    $cpAda = mysqli_fetch_assoc(mysqli_stmt_get_result($qCp));

                    if ($cpAda) {
                        $cpId = (int) $cpAda['id'];
                    } else {
                        $insCp = mysqli_prepare($koneksi,
                            "INSERT INTO siakad_cp (mapel_id, kelas_id, tahun_ajaran_id, deskripsi) VALUES (?, ?, ?, ?)");
                        mysqli_stmt_bind_param($insCp, 'iiis', $mp['id'], $kl['id'], $taId, $cpTeks);
                        if (!mysqli_stmt_execute($insCp)) {
                            $jmlSkip++;
                            $hasilBaris[] = array('no' => $no, 'mapel' => $mapelKode, 'kelas' => $kelasNama, 'ket' => 'SKIP: gagal insert CP');
                            continue;
                        }
                        $cpId = (int) mysqli_insert_id($koneksi);
                    }

                    /* TP: hindari dup deskripsi (bila kolom tp diisi) */
                    $tpKet = '';
                    if ($tpTeks !== '') {
                        $qTp = mysqli_prepare($koneksi,
                            "SELECT id FROM siakad_tp WHERE cp_id = ? AND semester = ? AND deskripsi = ? LIMIT 1");
                        mysqli_stmt_bind_param($qTp, 'iss', $cpId, $sem, $tpTeks);
                        mysqli_stmt_execute($qTp);
                        if (mysqli_fetch_assoc(mysqli_stmt_get_result($qTp))) {
                            $tpKet = ' (TP dilewati: sudah ada)';
                        } else {
                            $insTp = mysqli_prepare($koneksi, "INSERT INTO siakad_tp (cp_id, semester, deskripsi) VALUES (?, ?, ?)");
                            mysqli_stmt_bind_param($insTp, 'iss', $cpId, $sem, $tpTeks);
                            if (mysqli_stmt_execute($insTp)) {
                                $tpKet = ' (TP baru)';
                            } else {
                                $tpKet = ' (TP gagal)';
                            }
                        }
                    }

                    $jmlOk++;
                    $hasilBaris[] = array('no' => $no, 'mapel' => $mp['nama'], 'kelas' => $kl['nama'],
                        'ket' => ($cpAda ? 'OK: CP sudah ada, dipakai' : 'OK: CP baru') . $tpKet);
                }

                $_SESSION['cptp_import'] = array(
                    'baris' => $hasilBaris,
                    'ok'    => $jmlOk,
                    'skip'  => $jmlSkip,
                    'total' => $jmlBaris,
                    'nama'  => $namaFile,
                );
                flash_ok('Import selesai: <b>' . $jmlOk . '</b> baris berhasil, <b>' . $jmlSkip . '</b> dilewati dari total ' . $jmlBaris . ' baris. Detail ada di tabel hasil.');
            }
        }
        header('Location: ' . $kembali);
        exit;
    }

    /* ---------- CLONE CP+TP dari TA lain ---------- */
    if ($aksi === 'clone') {
        $taSumber = (int) (isset($_POST['ta_sumber']) ? $_POST['ta_sumber'] : 0);
        if ($taId <= 0) {
            flash_err('Tahun ajaran aktif belum tersedia.');
        } elseif ($taSumber <= 0 || $taSumber === $taId) {
            flash_err('Pilih tahun ajaran sumber yang berbeda dari TA aktif.');
        } else {
            $cond = " WHERE c.tahun_ajaran_id = " . $taSumber;
            if ($mapelGet > 0) { $cond .= " AND c.mapel_id = " . $mapelGet; }
            if ($kelasGet > 0) { $cond .= " AND c.kelas_id = " . $kelasGet; }

            $rC = mysqli_query($koneksi,
                "SELECT c.id, c.mapel_id, c.kelas_id, c.deskripsi
                 FROM siakad_cp c" . $cond . " ORDER BY c.id ASC");
            $cpOk = 0; $cpSkip = 0; $tpOk = 0; $tpSkip = 0;

            if ($rC) {
                while ($cp = mysqli_fetch_assoc($rC)) {
                    /* Cari CP sama di TA aktif (hindari dup deskripsi) */
                    $qCp = mysqli_prepare($koneksi,
                        "SELECT id FROM siakad_cp WHERE mapel_id = ? AND kelas_id = ? AND tahun_ajaran_id = ? AND deskripsi = ? LIMIT 1");
                    mysqli_stmt_bind_param($qCp, 'iiis', $cp['mapel_id'], $cp['kelas_id'], $taId, $cp['deskripsi']);
                    mysqli_stmt_execute($qCp);
                    $cpAda = mysqli_fetch_assoc(mysqli_stmt_get_result($qCp));

                    if ($cpAda) {
                        $cpIdBaru = (int) $cpAda['id'];
                        $cpSkip++;
                    } else {
                        $insCp = mysqli_prepare($koneksi,
                            "INSERT INTO siakad_cp (mapel_id, kelas_id, tahun_ajaran_id, deskripsi) VALUES (?, ?, ?, ?)");
                        mysqli_stmt_bind_param($insCp, 'iiis', $cp['mapel_id'], $cp['kelas_id'], $taId, $cp['deskripsi']);
                        if (!mysqli_stmt_execute($insCp)) { $cpSkip++; continue; }
                        $cpIdBaru = (int) mysqli_insert_id($koneksi);
                        $cpOk++;
                    }

                    /* Salin seluruh TP-nya */
                    $rTp = mysqli_query($koneksi, "SELECT semester, deskripsi FROM siakad_tp WHERE cp_id = " . (int) $cp['id']);
                    if ($rTp) {
                        while ($tp = mysqli_fetch_assoc($rTp)) {
                            $qTp = mysqli_prepare($koneksi,
                                "SELECT id FROM siakad_tp WHERE cp_id = ? AND semester = ? AND deskripsi = ? LIMIT 1");
                            mysqli_stmt_bind_param($qTp, 'iss', $cpIdBaru, $tp['semester'], $tp['deskripsi']);
                            mysqli_stmt_execute($qTp);
                            if (mysqli_fetch_assoc(mysqli_stmt_get_result($qTp))) {
                                $tpSkip++;
                                continue;
                            }
                            $insTp = mysqli_prepare($koneksi, "INSERT INTO siakad_tp (cp_id, semester, deskripsi) VALUES (?, ?, ?)");
                            mysqli_stmt_bind_param($insTp, 'iss', $cpIdBaru, $tp['semester'], $tp['deskripsi']);
                            if (mysqli_stmt_execute($insTp)) { $tpOk++; } else { $tpSkip++; }
                        }
                    }
                }
            }

            flash_ok('Clone selesai dari TA sumber: <b>' . $cpOk . '</b> CP baru dibuat (' . $cpSkip . ' dilewati karena sudah ada), '
                . '<b>' . $tpOk . '</b> TP disalin (' . $tpSkip . ' dilewati karena dup).');
        }
        header('Location: ' . $kembali);
        exit;
    }

    header('Location: ' . $kembali);
    exit;
}

/* ============================================================
 * DATA MASTER + DAFTAR CP/TP (GET)
 * ============================================================ */
$daftar_mapel = array();
$rM = mysqli_query($koneksi, "SELECT id, kode, nama FROM siakad_mapel ORDER BY nama ASC");
if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }

$daftar_kelas = array();
if ($taId > 0) {
    $rK = mysqli_query($koneksi, "SELECT id, nama FROM kelas WHERE tahun_ajaran_id = " . $taId . " ORDER BY nama ASC");
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; } }
}

$daftar_ta_lain = array();
$rTAL = mysqli_query($koneksi, "SELECT id, nama, semester, aktif FROM tahun_ajaran WHERE id != " . $taId . " ORDER BY nama DESC, semester ASC");
if ($rTAL) { while ($row = mysqli_fetch_assoc($rTAL)) { $daftar_ta_lain[] = $row; } }

$daftar_cp = array();
if ($taId > 0) {
    $cond = " WHERE c.tahun_ajaran_id = " . $taId;
    if ($mapelGet > 0) { $cond .= " AND c.mapel_id = " . $mapelGet; }
    if ($kelasGet > 0) { $cond .= " AND c.kelas_id = " . $kelasGet; }
    $rC = mysqli_query($koneksi,
        "SELECT c.id, c.deskripsi, c.mapel_id, c.kelas_id,
                m.nama AS mapel, m.kode AS mapel_kode, m.warna, k.nama AS kelas
         FROM siakad_cp c
         JOIN siakad_mapel m ON m.id = c.mapel_id
         JOIN kelas k        ON k.id = c.kelas_id
         " . $cond . "
         ORDER BY m.nama ASC, k.nama ASC, c.id ASC");
    if ($rC) { while ($row = mysqli_fetch_assoc($rC)) { $daftar_cp[] = $row; } }

    /* TP per CP */
    if (count($daftar_cp) > 0) {
        $idsCp = array();
        foreach ($daftar_cp as $c) { $idsCp[] = (int) $c['id']; }
        $rTp = mysqli_query($koneksi,
            "SELECT id, cp_id, semester, deskripsi FROM siakad_tp WHERE cp_id IN (" . implode(',', $idsCp) . ") ORDER BY id ASC");
        if ($rTp) {
            while ($tp = mysqli_fetch_assoc($rTp)) {
                foreach ($daftar_cp as $i => $c) {
                    if ((int) $c['id'] === (int) $tp['cp_id']) { $daftar_cp[$i]['tp'][] = $tp; break; }
                }
            }
        }
    }
}
foreach ($daftar_cp as $i => $c) {
    if (!isset($daftar_cp[$i]['tp'])) { $daftar_cp[$i]['tp'] = array(); }
}

/* Hasil import sebelumnya (PRG) */
$hasilImport = isset($_SESSION['cptp_import']) ? $_SESSION['cptp_import'] : null;
unset($_SESSION['cptp_import']);

$aktif    = 'cptp';
$judul    = 'Bank CP &amp; TP';
$subjudul = 'Capaian &amp; Tujuan Pembelajaran per mapel per kelas - dasar penilaian dan deskripsi rapor';
require_once '_header.php';
?>

<!-- ================= FILTER + IMPORT + CLONE ================= -->
<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- Filter + tambah CP -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-3 text-sm">
      <i data-lucide="target" class="w-5 h-5 text-emerald-600"></i> Tambah CP Baru
    </h2>
    <form method="POST" action="cp_tp.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="tambah_cp">
      <div>
        <label class="lbl">Mapel</label>
        <select name="mapel_id" required class="inp">
          <option value="">Pilih mapel</option>
          <?php foreach ($daftar_mapel as $mp): ?>
          <option value="<?php echo (int) $mp['id']; ?>" <?php echo (int) $mp['id'] === $mapelGet ? 'selected' : ''; ?>><?php echo e($mp['kode'] . ' - ' . $mp['nama']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">Kelas (TA aktif)</label>
        <select name="kelas_id" required class="inp">
          <option value="">Pilih kelas</option>
          <?php foreach ($daftar_kelas as $k): ?>
          <option value="<?php echo (int) $k['id']; ?>" <?php echo (int) $k['id'] === $kelasGet ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="lbl">Deskripsi Capaian Pembelajaran</label>
        <textarea name="deskripsi" rows="3" required placeholder="mis. Peserta didik mampu menerapkan operasi bilangan bulat..." class="inp"></textarea>
      </div>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="plus" class="w-4 h-4"></i> Simpan CP
      </button>
    </form>

    <!-- Import -->
    <div class="mt-5 pt-5 border-t border-slate-200">
      <h3 class="text-xs font-extrabold text-slate-700 flex items-center gap-1.5 mb-1">
        <i data-lucide="file-up" class="w-4 h-4 text-cyan-600"></i> Import CP &amp; TP (CSV / XLSX)
      </h3>
      <p class="text-[10px] text-slate-400 font-semibold mb-2.5 leading-relaxed">
        Kolom: <b>mapel_kode, kelas_nama, cp, tp, semester</b>. Mapel dicocokkan lewat kode, kelas lewat nama pada TA aktif.
        CP deskripsi sama otomatis dilewati.
      </p>
      <form method="POST" action="cp_tp.php" enctype="multipart/form-data" class="space-y-2">
        <input type="hidden" name="aksi" value="import">
        <input type="file" name="file_import" accept=".csv,.xlsx,text/csv" required
               class="w-full text-xs file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-cyan-500/10 file:text-cyan-700 file:font-extrabold file:cursor-pointer" />
        <button type="submit" class="w-full h-10 rounded-xl bg-cyan-500/10 border border-cyan-400/40 text-cyan-700 text-xs font-extrabold glass-hover">
          Proses Import
        </button>
      </form>
    </div>

    <!-- Clone -->
    <div class="mt-5 pt-5 border-t border-slate-200">
      <h3 class="text-xs font-extrabold text-slate-700 flex items-center gap-1.5 mb-1">
        <i data-lucide="copy-plus" class="w-4 h-4 text-violet-600"></i> Salin CP + TP dari TA Lain
      </h3>
      <p class="text-[10px] text-slate-400 font-semibold mb-2.5">
        Target mengikuti filter di atas (mapel/kelas terpilih) atau <b>semua CP</b> bila filter kosong.
      </p>
      <?php if (count($daftar_ta_lain) === 0): ?>
      <p class="text-[11px] text-slate-400 font-bold">Belum ada tahun ajaran lain.</p>
      <?php else: ?>
      <form method="POST" action="cp_tp.php" class="space-y-2" onsubmit="return confirm('Salin CP &amp; TP dari tahun ajaran sumber ke TA aktif (yang dup dilewati)?');">
        <input type="hidden" name="aksi" value="clone">
        <select name="ta_sumber" required class="inp !h-10 text-xs">
          <option value="">Pilih TA sumber</option>
          <?php foreach ($daftar_ta_lain as $t): ?>
          <option value="<?php echo (int) $t['id']; ?>">TA <?php echo e($t['nama'] . ' (' . $t['semester'] . ')' . ($t['aktif'] == 1 ? ' - aktif' : '')); ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="w-full h-10 rounded-xl bg-violet-500/10 border border-violet-400/40 text-violet-700 text-xs font-extrabold glass-hover">
          Jalankan Clone
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Hasil import + daftar CP/TP -->
  <div class="xl:col-span-2 space-y-5">

    <?php if ($hasilImport !== null && count($hasilImport['baris']) > 0): ?>
    <div class="fade-in glass rounded-2xl p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <h2 class="font-extrabold flex items-center gap-2 text-sm">
          <i data-lucide="clipboard-check" class="w-5 h-5 text-cyan-600"></i> Hasil Import
          <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo e($hasilImport['nama']); ?></span>
        </h2>
        <div class="flex items-center gap-2">
          <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50">Berhasil: <?php echo (int) $hasilImport['ok']; ?></span>
          <span class="badge border-amber-300 text-amber-700 bg-amber-50">Lewat: <?php echo (int) $hasilImport['skip']; ?></span>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table id="tabel-import" class="w-full text-sm min-w-[560px]">
          <thead>
            <tr class="text-[10px] uppercase tracking-wider text-slate-500">
              <th class="px-3 py-2.5 font-extrabold w-14">No</th>
              <th class="px-3 py-2.5 font-extrabold">Mapel</th>
              <th class="px-3 py-2.5 font-extrabold">Kelas</th>
              <th class="px-3 py-2.5 font-extrabold">Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($hasilImport['baris'] as $hb): ?>
            <tr class="border-t border-slate-200">
              <td class="px-3 py-2 text-slate-500 font-bold"><?php echo (int) $hb['no']; ?></td>
              <td class="px-3 py-2 font-bold text-slate-700"><?php echo e($hb['mapel'] !== '' ? $hb['mapel'] : '-'); ?></td>
              <td class="px-3 py-2 font-bold text-slate-700"><?php echo e($hb['kelas'] !== '' ? $hb['kelas'] : '-'); ?></td>
              <td class="px-3 py-2">
                <?php if (strpos($hb['ket'], 'SKIP') === 0): ?>
                <span class="text-[11px] font-bold text-amber-700"><?php echo e($hb['ket']); ?></span>
                <?php else: ?>
                <span class="text-[11px] font-bold text-emerald-700"><?php echo e($hb['ket']); ?></span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <script src="../assets/tabel.js"></script>
    <script>initTabel({ tabel: '#tabel-import', kolomNoSort: [0], awal: 10 });</script>
    <?php endif; ?>

    <!-- Filter bar -->
    <div class="glass rounded-2xl p-4 sm:p-5">
      <form method="GET" action="cp_tp.php" class="flex flex-wrap items-center gap-2.5">
        <span class="text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 flex items-center gap-1.5">
          <i data-lucide="filter" class="w-4 h-4 text-emerald-600"></i> Filter
        </span>
        <select name="mapel" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 min-w-[150px]">
          <option value="0">Semua mapel</option>
          <?php foreach ($daftar_mapel as $mp): ?>
          <option value="<?php echo (int) $mp['id']; ?>" <?php echo (int) $mp['id'] === $mapelGet ? 'selected' : ''; ?>><?php echo e($mp['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <select name="kelas" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 min-w-[130px]">
          <option value="0">Semua kelas</option>
          <?php foreach ($daftar_kelas as $k): ?>
          <option value="<?php echo (int) $k['id']; ?>" <?php echo (int) $k['id'] === $kelasGet ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
          <?php endforeach; ?>
        </select>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50 ml-auto">TA aktif: <?php echo e($taAktif['nama'] . ' - ' . $taAktif['semester']); ?></span>
        <noscript><button type="submit" class="h-10 px-3 rounded-xl glass text-xs font-bold">Terapkan</button></noscript>
      </form>
    </div>

    <!-- Daftar CP (kartu) + TP -->
    <?php if (count($daftar_cp) === 0): ?>
    <div class="glass rounded-2xl p-8 text-center">
      <i data-lucide="target" class="w-10 h-10 text-slate-300 mx-auto"></i>
      <p class="text-sm text-slate-400 font-bold mt-3">Belum ada CP untuk filter ini. Tambah manual, import, atau clone dari TA lain.</p>
    </div>
    <?php else: ?>
    <?php foreach ($daftar_cp as $c):
        $wr = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $c['warna']) ? $c['warna'] : '#6366F1';
        $jmlTp = count($c['tp']);
    ?>
    <div class="glass rounded-2xl p-5 sm:p-6">
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="flex items-start gap-3 min-w-0">
          <span class="w-9 h-9 rounded-xl flex items-center justify-center text-white text-[11px] font-extrabold shrink-0"
                style="background: linear-gradient(180deg, rgba(255,255,255,.30) 0%, rgba(255,255,255,0) 50%), <?php echo e($wr); ?>">
            <?php echo e(strtoupper(substr($c['mapel_kode'], 0, 3))); ?>
          </span>
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2 mb-1">
              <span class="badge" style="background:<?php echo e($wr); ?>1A; color:<?php echo e($wr); ?>; border-color:<?php echo e($wr); ?>55"><?php echo e($c['mapel']); ?></span>
              <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo e($c['kelas']); ?></span>
              <span class="badge border-emerald-300 text-emerald-700 bg-emerald-50"><?php echo $jmlTp; ?> TP</span>
            </div>
            <p class="text-sm font-bold text-slate-700 leading-snug"><?php echo e($c['deskripsi']); ?></p>
          </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <button type="button" title="Tambah TP di CP ini"
                  onclick='bukaTpBaru(<?php echo json_encode(array("id" => (int) $c["id"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>);'
                  class="h-9 px-3 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-700 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-emerald-500/25 transition">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i> TP
          </button>
          <button type="button" title="Edit CP"
                  onclick='bukaEditCp(<?php echo json_encode(array("id" => (int) $c["id"], "mapel" => (int) $c["mapel_id"], "kelas" => (int) $c["kelas_id"], "deskripsi" => $c["deskripsi"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>);'
                  class="w-9 h-9 rounded-lg bg-violet-500/10 border border-violet-400/30 text-violet-600 flex items-center justify-center hover:bg-violet-500/25 transition">
            <i data-lucide="pencil" class="w-4 h-4"></i>
          </button>
          <form method="POST" action="cp_tp.php" onsubmit="return confirm('Hapus CP ini BESERTA semua TP-nya?');">
            <input type="hidden" name="aksi" value="hapus_cp">
            <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
            <button type="submit" title="Hapus CP" class="w-9 h-9 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
              <i data-lucide="trash-2" class="w-4 h-4"></i>
            </button>
          </form>
        </div>
      </div>

      <!-- Daftar TP -->
      <?php if ($jmlTp > 0): ?>
      <div class="mt-4 space-y-2 border-t border-slate-200 pt-4">
        <?php foreach ($c['tp'] as $tp): ?>
        <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white/70 px-3.5 py-2.5">
          <span class="badge mt-0.5 <?php echo $tp['semester'] === 'Genap' ? 'border-sky-300 text-sky-700 bg-sky-50' : 'border-amber-300 text-amber-700 bg-amber-50'; ?> shrink-0">
            <?php echo e($tp['semester']); ?>
          </span>
          <p class="text-xs font-semibold text-slate-600 leading-snug flex-1"><?php echo e($tp['deskripsi']); ?></p>
          <div class="flex items-center gap-1.5 shrink-0">
            <button type="button" title="Edit TP"
                    onclick='bukaEditTp(<?php echo json_encode(array("id" => (int) $tp["id"], "semester" => $tp["semester"], "deskripsi" => $tp["deskripsi"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>);'
                    class="w-7 h-7 rounded-md bg-slate-100 border border-slate-200 text-slate-500 flex items-center justify-center hover:text-violet-600 hover:border-violet-300 transition">
              <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
            </button>
            <form method="POST" action="cp_tp.php" onsubmit="return confirm('Hapus TP ini?');">
              <input type="hidden" name="aksi" value="hapus_tp">
              <input type="hidden" name="id" value="<?php echo (int) $tp['id']; ?>">
              <button type="submit" title="Hapus TP" class="w-7 h-7 rounded-md bg-slate-100 border border-slate-200 text-slate-500 flex items-center justify-center hover:text-rose-600 hover:border-rose-300 transition">
                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
              </button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php else: ?>
      <p class="mt-3 text-[11px] text-slate-400 font-bold border-t border-slate-200 pt-3">Belum ada TP pada CP ini.</p>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<!-- ================= MODAL EDIT CP ================= -->
<div id="modal-edit-cp" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-edit-cp')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil" class="w-4 h-4 text-violet-600"></i> Edit CP
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-edit-cp')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="cp_tp.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="edit_cp">
        <input type="hidden" name="id" id="ecp-id">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="lbl">Mapel</label>
            <select name="mapel_id" id="ecp-mapel" class="inp">
              <?php foreach ($daftar_mapel as $mp): ?>
              <option value="<?php echo (int) $mp['id']; ?>"><?php echo e($mp['kode'] . ' - ' . $mp['nama']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="lbl">Kelas</label>
            <select name="kelas_id" id="ecp-kelas" class="inp">
              <?php foreach ($daftar_kelas as $k): ?>
              <option value="<?php echo (int) $k['id']; ?>"><?php echo e($k['nama']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div>
          <label class="lbl">Deskripsi CP</label>
          <textarea name="deskripsi" id="ecp-desk" rows="4" required class="inp"></textarea>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-edit-cp')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL TAMBAH TP ================= -->
<div id="modal-tp-baru" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-tp-baru')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="plus" class="w-4 h-4 text-emerald-600"></i> Tambah TP
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-tp-baru')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="cp_tp.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="tambah_tp">
        <input type="hidden" name="cp_id" id="tpb-cp">
        <div>
          <label class="lbl">Semester</label>
          <select name="semester" id="tpb-sem" class="inp">
            <option value="Ganjil">Ganjil</option>
            <option value="Genap">Genap</option>
          </select>
        </div>
        <div>
          <label class="lbl">Deskripsi Tujuan Pembelajaran</label>
          <textarea name="deskripsi" id="tpb-desk" rows="4" required placeholder="mis. Menyelesaikan persamaan linear satu variabel..." class="inp"></textarea>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-tp-baru')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan TP
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL EDIT TP ================= -->
<div id="modal-edit-tp" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-edit-tp')">
  <div class="modal-kartu">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="pencil" class="w-4 h-4 text-violet-600"></i> Edit TP
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-edit-tp')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="cp_tp.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="edit_tp">
        <input type="hidden" name="id" id="etp-id">
        <div>
          <label class="lbl">Semester</label>
          <select name="semester" id="etp-sem" class="inp">
            <option value="Ganjil">Ganjil</option>
            <option value="Genap">Genap</option>
          </select>
        </div>
        <div>
          <label class="lbl">Deskripsi TP</label>
          <textarea name="deskripsi" id="etp-desk" rows="4" required class="inp"></textarea>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-edit-tp')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function bukaEditCp(d) {
  document.getElementById('ecp-id').value    = d.id;
  document.getElementById('ecp-mapel').value = String(d.mapel);
  document.getElementById('ecp-kelas').value = String(d.kelas);
  document.getElementById('ecp-desk').value  = d.deskripsi;
  bukaModal('modal-edit-cp');
}
function bukaTpBaru(d) {
  document.getElementById('tpb-cp').value = d.id;
  document.getElementById('tpb-sem').value = 'Ganjil';
  document.getElementById('tpb-desk').value = '';
  bukaModal('modal-tp-baru');
}
function bukaEditTp(d) {
  document.getElementById('etp-id').value = d.id;
  document.getElementById('etp-sem').value = d.semester;
  document.getElementById('etp-desk').value = d.deskripsi;
  bukaModal('modal-edit-tp');
}
</script>

<?php require_once '_footer.php'; ?>
