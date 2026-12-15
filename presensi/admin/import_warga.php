<?php
/* ============================================================
 * E-PRESENSI - admin/import_warga.php
 * IMPORT MASSAL WARGA SEKOLAH dari file Excel (.xlsx) / CSV.
 *   - Parser xlsx & csv memakai helper baca_xlsx / baca_csv
 *     dari koneksi.php pusat di folder induk (tanpa library tambahan)
 *   - Kolom diterima dengan alias longgar (huruf kecil):
 *     nama | jenis/tipe/status | identitas/nisn/nip | kelas |
 *     jabatan | no_wa/wa | jenis_kelamin/jk | gol_darah |
 *     penyakit | alergi | darurat_nama | darurat_no |
 *     username | password
 *   - Baris dengan NISN/NIP yang sudah ada dapat diperbarui
 *     (bila checkbox "perbarui" dicentang) atau dilewati
 *   - Opsi buat akun staff (tabel admins, role 'guru') untuk
 *     setiap baris berjenis Guru (password = kode kartu,
 *     plaintext; sistem auto-upgrade ke bcrypt saat login)
 *   - Hasil: ringkasan + tabel detail per baris (DataTables)
 *   - Template CSV bisa diunduh: ?template=1
 * ============================================================ */
require_once '_init.php';

/* ---------- Ambil nilai kolom dengan alias longgar ---------- */
function kolom_alias($baris, array $alias) {
    foreach ($alias as $a) {
        if (isset($baris[$a]) && trim((string) $baris[$a]) !== '') { return trim((string) $baris[$a]); }
    }
    return '';
}

/* ---------- Normalisasi jenis warga (penerimaan longgar) ---------- */
function normal_jenis($teks) {
    $t = strtolower(trim((string) $teks));
    if ($t === '') { return 'Siswa'; }
    if (strpos($t, 'gur') !== false) { return 'Guru'; }
    if (strpos($t, 'sta') !== false || strpos($t, 'tendik') !== false || strpos($t, 'pegawai') !== false) { return 'Staf'; }
    return 'Siswa';
}

/* ---------- Normalisasi jenis kelamin ---------- */
function normal_jk($teks) {
    $t = strtolower(trim((string) $teks));
    if ($t === '') { return ''; }
    if (strpos($t, 'p') === 0 || strpos($t, 'wanita') !== false || strpos($t, 'perempuan') !== false) { return 'P'; }
    if (strpos($t, 'l') === 0 || strpos($t, 'laki') !== false || strpos($t, 'cowok') !== false) { return 'L'; }
    return '';
}

/* ---------- Normalisasi golongan darah ---------- */
function normal_gol($teks) {
    $t = strtoupper(trim((string) $teks));
    return in_array($t, array('A', 'B', 'AB', 'O'), true) ? $t : '';
}

/* ---------- Cari kelas berdasar nama pada tahun ajaran aktif ---------- */
function cari_kelas_by_nama($nama_kelas, $ta_id) {
    global $koneksi;
    if ($nama_kelas === '' || $ta_id <= 0) { return 0; }
    $stmt = mysqli_prepare($koneksi,
        "SELECT id FROM kelas WHERE tahun_ajaran_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'is', $ta_id, $nama_kelas);
    mysqli_stmt_execute($stmt);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    return $r ? (int) $r['id'] : 0;
}

/* ---------- Tahun ajaran aktif ---------- */
$ta_aktif_id = 0;
$q = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($q && ($r = mysqli_fetch_assoc($q))) { $ta_aktif_id = (int) $r['id']; }

/* ============================================================
 * 1. UNDUH TEMPLATE CSV (?template=1)
 * ============================================================ */
if (isset($_GET['template'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="template_import_warga_presensi.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, array('nama', 'jenis', 'identitas', 'kelas', 'jabatan', 'no_wa', 'jenis_kelamin', 'gol_darah', 'penyakit', 'alergi', 'darurat_nama', 'darurat_no', 'username', 'password'), ',', '"', '\\');
    fputcsv($out, array('Budi Santoso', 'Siswa', '0091234501', 'X RPL 1', '', '081234567001', 'L', 'O', '', '', 'Ibu Rina', '081200000001', '', ''), ',', '"', '\\');
    fputcsv($out, array('Rina Amelia', 'siswa', '0091234504', 'X TKJ 1', '', '081234567004', 'P', 'B', 'Asma', 'Debu', 'Ibu Wati', '081200000004', '', ''), ',', '"', '\\');
    fputcsv($out, array('Ahmad Fauzi', 'guru', '198001012005011001', '', 'Guru Produktif RPL', '081234568001', 'L', '', '', '', '', '', '', ''), ',', '"', '\\');
    fclose($out);
    exit;
}

/* ============================================================
 * 2. PROSES IMPORT (POST multipart)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['aksi']) && $_POST['aksi'] === 'import')) {

    if (!isset($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
        flash_err('Upload gagal atau file belum dipilih. Pilih file .csv atau .xlsx terlebih dahulu.');
        header('Location: import_warga.php'); exit;
    }

    $ekstensi = strtolower(pathinfo($_FILES['file_import']['name'], PATHINFO_EXTENSION));
    if (!in_array($ekstensi, array('csv', 'xlsx'), true)) {
        flash_err('Format file tidak didukung (' . e($ekstensi) . '). Gunakan file .csv atau .xlsx.');
        header('Location: import_warga.php'); exit;
    }

    $hasilBaca = ($ekstensi === 'xlsx')
        ? baca_xlsx($_FILES['file_import']['tmp_name'])
        : baca_csv($_FILES['file_import']['tmp_name']);

    if (!$hasilBaca['ok']) {
        flash_err('File tidak dapat dibaca: ' . e($hasilBaca['pesan']));
        header('Location: import_warga.php'); exit;
    }

    $perbaruiAda  = isset($_POST['perbarui']);
    $buatAkunGuru = isset($_POST['buat_akun_guru']);
    $barisData    = $hasilBaca['data'];

    $nImpor   = 0;
    $nPerbaru = 0;
    $nLewati  = 0;
    $nStaff   = 0;
    $detail   = array();
    $no       = 0;

    foreach ($barisData as $baris) {
        $no++;

        $nama        = kolom_alias($baris, array('nama', 'nama_lengkap', 'name'));
        $jenisTeks   = kolom_alias($baris, array('jenis', 'tipe', 'status', 'kategori'));
        $identitas   = kolom_alias($baris, array('identitas', 'nisn', 'nip', 'nis'));
        $namaKelas   = kolom_alias($baris, array('kelas', 'rombel', 'kelas_nama'));
        $jabatan     = kolom_alias($baris, array('jabatan', 'mapel'));
        $noWa        = kolom_alias($baris, array('no_wa', 'wa', 'whatsapp', 'telp', 'hp'));
        $jk          = normal_jk(kolom_alias($baris, array('jenis_kelamin', 'jk', 'gender', 'kelamin')));
        $gol         = normal_gol(kolom_alias($baris, array('gol_darah', 'golongan_darah', 'darah')));
        $penyakit    = kolom_alias($baris, array('penyakit', 'riwayat_penyakit'));
        $alergi      = kolom_alias($baris, array('alergi'));
        $daruratNama = kolom_alias($baris, array('darurat_nama', 'kontak_darurat', 'ortu'));
        $daruratNo   = kolom_alias($baris, array('darurat_no', 'kontak_darurat_no', 'wa_ortu'));
        $usernameIn  = kolom_alias($baris, array('username', 'user'));
        $passwordIn  = kolom_alias($baris, array('password', 'pass'));

        /* Skip baris tanpa nama */
        if ($nama === '') {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama kosong.');
            continue;
        }

        $jenis = normal_jenis($jenisTeks);

        /* Cari data existing berdasar identitas (kolom identitas atau kode kartu) */
        $existing = null;
        if ($identitas !== '') {
            $cek = mysqli_prepare($koneksi, "SELECT * FROM users WHERE identitas = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $identitas);
            mysqli_stmt_execute($cek);
            $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));
            if (!$existing) {
                $cek2 = mysqli_prepare($koneksi, "SELECT * FROM users WHERE kode_kartu = ? LIMIT 1");
                mysqli_stmt_bind_param($cek2, 's', $identitas);
                mysqli_stmt_execute($cek2);
                $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($cek2));
            }
        }

        /* Kelas (untuk siswa): cari id kelas pada tahun ajaran aktif */
        $kelasIdDitemukan = ($jenis === 'Siswa') ? cari_kelas_by_nama($namaKelas, $ta_aktif_id) : 0;

        /* ---------- Baris sudah ada ---------- */
        if ($existing) {
            if (!$perbaruiAda) {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati', 'ket' => 'Identitas ' . $identitas . ' sudah terdaftar (opsi perbarui tidak dicentang).');
                continue;
            }

            /* UPDATE hanya field yang terisi pada baris import */
            $set   = array('nama = ?');
            $param = array($nama);
            $tipe  = 's';
            $tambahan = array(
                array('jenis', $jenis, 's'),
                array('jenis_kelamin', $jk, 's'),
                array('jabatan', $jabatan, 's'),
                array('no_wa', $noWa, 's'),
                array('gol_darah', $gol, 's'),
                array('penyakit', $penyakit, 's'),
                array('alergi', $alergi, 's'),
                array('darurat_nama', $daruratNama, 's'),
                array('darurat_no', $daruratNo, 's'),
                array('password', $passwordIn, 's'),
            );
            foreach ($tambahan as $t) {
                if ($t[1] !== '') { $set[] = $t[0] . ' = ?'; $param[] = $t[1]; $tipe .= $t[2]; }
            }
            $param[] = (int) $existing['id'];
            $tipe   .= 'i';

            $sql = 'UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?';
            $stmt = mysqli_prepare($koneksi, $sql);
            mysqli_stmt_bind_param($stmt, $tipe, ...$param);
            mysqli_stmt_execute($stmt);

            if ($kelasIdDitemukan > 0) {
                $updk = mysqli_prepare($koneksi, "UPDATE users SET kelas_id = ? WHERE id = ?");
                mysqli_stmt_bind_param($updk, 'ii', $kelasIdDitemukan, $existing['id']);
                mysqli_stmt_execute($updk);
                mysqli_query($koneksi, "UPDATE kelas_anggota SET is_current = 0 WHERE user_id = " . (int) $existing['id'] . " AND is_current = 1");
                $insk = mysqli_prepare($koneksi,
                    "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
                     VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE is_current = 1, tahun_ajaran_id = VALUES(tahun_ajaran_id)");
                mysqli_stmt_bind_param($insk, 'iii', $kelasIdDitemukan, $existing['id'], $ta_aktif_id);
                mysqli_stmt_execute($insk);
            }

            $nPerbaru++;
            $ket = 'Data diperbarui' . ($kelasIdDitemukan > 0 ? ', ditempatkan di kelas ' . $namaKelas : ($namaKelas !== '' ? ' (kelas "' . $namaKelas . '" tidak ditemukan)' : ''));
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Diperbarui', 'ket' => $ket);
            continue;
        }

        /* ---------- Baris baru: INSERT ---------- */
        $kode = '';
        if ($identitas !== '') {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE kode_kartu = ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 's', $identitas);
            mysqli_stmt_execute($cek);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) { $kode = $identitas; }
        }
        if ($kode === '') { $kode = kode_warga_otomatis($jenis); }

        $password = ($passwordIn !== '') ? $passwordIn : $kode;

        /* username = identitas bila ada; hindari tabrakan username unik */
        $username = ($usernameIn !== '') ? $usernameIn : (($identitas !== '') ? $identitas : $kode);
        $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($cek, 's', $username);
        mysqli_stmt_execute($cek);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
            $username = $kode;
            $cek2 = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
            mysqli_stmt_bind_param($cek2, 's', $username);
            mysqli_stmt_execute($cek2);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek2))) { $username = null; }
        }

        $identitasNull = ($identitas !== '') ? $identitas : null;
        $jkNull        = ($jk !== '') ? $jk : null;
        $jabatanNull   = ($jabatan !== '') ? $jabatan : null;
        $waNull        = ($noWa !== '') ? $noWa : null;
        $golNull       = ($gol !== '') ? $gol : null;
        $penyNull      = ($penyakit !== '') ? $penyakit : null;
        $aleNull       = ($alergi !== '') ? $alergi : null;
        $darNamaNull   = ($daruratNama !== '') ? $daruratNama : null;
        $darNoNull     = ($daruratNo !== '') ? $daruratNo : null;
        $kelasNull     = ($kelasIdDitemukan > 0) ? $kelasIdDitemukan : null;

        $ins = mysqli_prepare($koneksi,
            "INSERT INTO users (kode_kartu, nama, identitas, jenis, jenis_kelamin, kelas_id, jabatan, no_wa,
                                username, password, gol_darah, penyakit, alergi, darurat_nama, darurat_no, status_aktif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif')");
        mysqli_stmt_bind_param($ins, 'sssssisssssssss',
            $kode, $nama, $identitasNull, $jenis, $jkNull, $kelasNull, $jabatanNull, $waNull,
            $username, $password, $golNull, $penyNull, $aleNull, $darNamaNull, $darNoNull);

        if (mysqli_stmt_execute($ins)) {
            $uid = (int) mysqli_insert_id($koneksi);
            if ($kelasIdDitemukan > 0 && $ta_aktif_id > 0) {
                $insk = mysqli_prepare($koneksi,
                    "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
                     VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE is_current = 1, tahun_ajaran_id = VALUES(tahun_ajaran_id)");
                mysqli_stmt_bind_param($insk, 'iii', $kelasIdDitemukan, $uid, $ta_aktif_id);
                mysqli_stmt_execute($insk);
            }
            $nImpor++;
            $ket = 'Ditambahkan sebagai ' . $jenis . ', kode kartu ' . $kode
                 . ($kelasIdDitemukan > 0 ? ', kelas ' . $namaKelas : ($namaKelas !== '' ? ' (kelas "' . $namaKelas . '" tidak ditemukan)' : ''));
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Impor', 'ket' => $ket);

            /* Opsi: buat akun staff untuk guru */
            if ($jenis === 'Guru' && $buatAkunGuru) {
                $admUser = ($identitas !== '') ? $identitas : $kode;
                $cekA = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE username = ? LIMIT 1");
                mysqli_stmt_bind_param($cekA, 's', $admUser);
                mysqli_stmt_execute($cekA);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($cekA))) {
                    $insA = mysqli_prepare($koneksi, "INSERT INTO admins (username, password, nama, role) VALUES (?, ?, ?, 'guru')");
                    mysqli_stmt_bind_param($insA, 'sss', $admUser, $kode, $nama);
                    if (mysqli_stmt_execute($insA)) { $nStaff++; }
                }
            }
        } else {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati', 'ket' => 'Gagal disimpan: ' . mysqli_stmt_error($ins));
        }
    }

    $_SESSION['import_hasil'] = array(
        'impor'  => $nImpor,
        'perbarui' => $nPerbaru,
        'lewati' => $nLewati,
        'staff'  => $nStaff,
        'detail' => $detail,
        'total'  => count($barisData),
        'file'   => $_FILES['file_import']['name'],
    );

    $pesan = 'Import selesai dari <b>' . e($_FILES['file_import']['name']) . '</b>: <b>' . $nImpor . '</b> warga diimpor, <b>' . $nPerbaru . '</b> diperbarui, <b>' . $nLewati . '</b> dilewati.';
    if ($nStaff > 0) { $pesan .= ' Sebanyak <b>' . $nStaff . '</b> akun staff guru dibuat (username = NIP, password = kode kartu).'; }
    flash_ok($pesan);
    header('Location: import_warga.php?hasil=1');
    exit;
}

/* ============================================================
 * 3. DATA TAMPILAN
 * ============================================================ */
$hasilImport = null;
if (isset($_SESSION['import_hasil'])) {
    $hasilImport = $_SESSION['import_hasil'];
    unset($_SESSION['import_hasil']);
}

$aktif    = 'import';
$judul    = 'Import Warga Massal';
$subjudul = 'Impor data siswa/guru/staf dari file Excel (.xlsx) atau CSV';
require_once '_header.php';
?>

<?php if (is_array($hasilImport)): ?>
<!-- ---------- Ringkasan hasil import ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5 fade-in">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600"></i> Hasil Import: <?php echo e($hasilImport['file']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo (int) $hasilImport['total']; ?> baris dibaca</span>
    </h2>
  </div>
  <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
    <div class="rounded-2xl p-4 bg-emerald-500/10 border border-emerald-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Diimpor Baru</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?php echo (int) $hasilImport['impor']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-sky-500/10 border border-sky-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-700">Diperbarui</p>
      <p class="text-2xl font-extrabold text-sky-700 mt-1"><?php echo (int) $hasilImport['perbarui']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-amber-500/10 border border-amber-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">Dilewati</p>
      <p class="text-2xl font-extrabold text-amber-700 mt-1"><?php echo (int) $hasilImport['lewati']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-indigo-500/10 border border-indigo-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700">Akun Staff Guru</p>
      <p class="text-2xl font-extrabold text-indigo-700 mt-1"><?php echo (int) $hasilImport['staff']; ?></p>
    </div>
  </div>

  <div class="overflow-x-auto mt-4">
    <table class="w-full text-sm min-w-[560px]" id="tabel-hasil">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Baris</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Keterangan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($hasilImport['detail']) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-6 text-center text-slate-400">Tidak ada baris terbaca.</td></tr>
        <?php endif; ?>
        <?php foreach ($hasilImport['detail'] as $d): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-2.5 font-bold text-slate-500">#<?php echo (int) $d['no']; ?></td>
          <td class="px-3 py-2.5 font-bold text-slate-800"><?php echo e($d['nama']); ?></td>
          <td class="px-3 py-2.5" data-nilai="<?php echo e($d['status']); ?>"><?php
            if ($d['status'] === 'Impor')     { echo badge_pill('Impor', 'emerald'); }
            elseif ($d['status'] === 'Diperbarui') { echo badge_pill('Diperbarui', 'sky'); }
            else { echo badge_pill('Dilewati', 'amber'); }
          ?></td>
          <td class="px-3 py-2.5 text-xs text-slate-600"><?php echo e($d['ket']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ---------- Form import ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
      <i data-lucide="file-spreadsheet" class="w-5 h-5 text-pink-600"></i> Unggah File Import
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Format: <b>.xlsx</b> atau <b>.csv</b>. Baris pertama dianggap judul kolom.</p>

    <form method="POST" action="import_warga.php" enctype="multipart/form-data" class="space-y-4" autocomplete="off">
      <input type="hidden" name="aksi" value="import">
      <div>
        <label class="lbl">File Excel / CSV *</label>
        <input type="file" name="file_import" accept=".csv,.xlsx,text/csv" required
               class="w-full text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-pink-500/15 file:border file:border-pink-400/40 file:text-pink-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
      </div>
      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 cursor-pointer">
        <input type="checkbox" name="perbarui" class="mt-0.5 w-4 h-4 accent-emerald-600">
        <span class="text-xs font-semibold text-slate-600 leading-relaxed">Perbarui data bila NISN/NIP sudah ada (field kosong pada file tidak menimpa data lama)</span>
      </label>
      <label class="flex items-start gap-3 rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 cursor-pointer">
        <input type="checkbox" name="buat_akun_guru" class="mt-0.5 w-4 h-4 accent-emerald-600">
        <span class="text-xs font-semibold text-slate-600 leading-relaxed">Buat akun staff untuk guru (login panel, role <b>guru</b>; username = NIP, password = kode kartu)</span>
      </label>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="upload" class="w-4 h-4"></i> Mulai Import
      </button>
    </form>

    <div class="mt-5 pt-5 border-t border-slate-200 space-y-2.5">
      <a href="import_warga.php?template=1" class="w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
        <i data-lucide="download" class="w-4 h-4 text-emerald-600"></i> Unduh Template CSV
      </a>
      <a href="siswa.php" class="w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
        <i data-lucide="users" class="w-4 h-4 text-fuchsia-600"></i> Lihat Data Warga Sekolah
      </a>
    </div>
  </div>

  <!-- ---------- Panduan kolom ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
      <i data-lucide="list-checks" class="w-5 h-5 text-emerald-600"></i> Kolom yang Dikenali
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Judul kolom boleh memakai alias berikut (huruf besar/kecil diabaikan). Kolom yang tidak dikenal diabaikan.</p>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <?php
      $panduan = array(
        array('nama', 'Wajib. Baris tanpa nama dilewati.'),
        array('jenis / tipe / status', 'Siswa / Guru / Staf (longgar: "guru" atau "guru mapel" tetap dikenali).'),
        array('identitas / nisn / nip', 'Bila unik dipakai sebagai kode kartu (barcode).'),
        array('kelas', 'Nama kelas pada TAHUN AJARAN AKTIF, mis. X RPL 1.'),
        array('jabatan', 'Untuk guru/staf: mapel atau jabatan.'),
        array('no_wa / wa', 'Nomor WhatsApp (untuk notifikasi).'),
        array('jenis_kelamin / jk', 'L / P (longgar: laki-laki, perempuan).'),
        array('gol_darah', 'A / B / AB / O.'),
        array('penyakit, alergi', 'Info medis kartu UKS.'),
        array('darurat_nama, darurat_no', 'Kontak darurat orang tua.'),
        array('username', 'Bawaan: NISN/NIP bila kolom kosong.'),
        array('password', 'Bawaan: kode kartu bila kolom kosong (plaintext, auto-upgrade bcrypt).'),
      );
      foreach ($panduan as $p): ?>
      <div class="rounded-xl bg-white/70 border border-slate-100 px-4 py-3">
        <p class="text-xs font-extrabold text-slate-700"><?php echo e($p[0]); ?></p>
        <p class="text-[11px] text-slate-500 font-medium mt-0.5 leading-relaxed"><?php echo e($p[1]); ?></p>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="mt-5 rounded-xl bg-amber-50 border border-amber-300 px-4 py-3 flex items-start gap-2.5">
      <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
      <p class="text-[11px] text-amber-800 font-semibold leading-relaxed">
        Kelas dicocokkan lewat <b>nama kelas</b> pada tahun ajaran aktif. Pastikan kelas sudah dibuat di menu
        <b>Kelas &amp; Rombel</b> sebelum mengimpor siswa. Guru baru otomatis mendapat kode kartu GUR-xxxx bila NIP kosong.
      </p>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php if (is_array($hasilImport)): ?>
<script>
initTabel({
  tabel: '#tabel-hasil',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});
</script>
<?php endif; ?>

<?php require_once '_footer.php'; ?>
