<?php
/* ============================================================
 * E-PRESENSI - admin/siswa.php
 * DATA SISWA (menu terpisah - bukan bagian Warga Sekolah)
 * ------------------------------------------------------------
 * Khusus mengelola data SISWA: kelas, NISN, data kesehatan,
 * kontak darurat, akun login, dan foto. Guru & staf dikelola di
 * menu terpisah (guru.php / staf.php) sesuai kebijakan pemisahan
 * tempat pembuatan & pengeditan setiap jenis pengguna.
 *   - kode_kartu = NISN bila diisi & unik, selain itu otomatis
 *     (SIS-0001)
 *   - Siswa + kelas -> sinkron kelas_anggota (is_current)
 *   - Foto dikompresi di browser (kompresFoto) lalu dikirim
 *     sebagai base64 dan disimpan ke uploads/foto/
 *   - DataTables: pencarian, sorting, pagination
 * ============================================================ */
require_once '_init.php';

/* ---------- Simpan foto hasil kompresi browser (dataURL base64) ---------- */
function simpan_foto_base64($b64) {
    if ($b64 === null || $b64 === '') { return null; }
    $bagian = explode(',', $b64, 2);
    if (count($bagian) < 2) { return null; }
    $bin = base64_decode($bagian[1]);
    if ($bin === false || strlen($bin) <= 0 || strlen($bin) > 300 * 1024) { return null; }
    $info = @getimagesizefromstring($bin);
    if ($info === false) { return null; }
    $dir = dirname(__DIR__) . '/uploads/foto';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
    if (file_put_contents($dir . '/' . $nama, $bin) === false) { return null; }
    return 'uploads/foto/' . $nama;
}

/* ---------- Sinkron keanggotaan kelas (riwayat is_current) ---------- */
function sinkron_kelas_anggota($user_id, $kelas_id, $ta_id) {
    global $koneksi;
    mysqli_query($koneksi, "UPDATE kelas_anggota SET is_current = 0 WHERE user_id = " . (int) $user_id . " AND is_current = 1");
    $stmt = mysqli_prepare($koneksi,
        "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
         VALUES (?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE is_current = 1, tahun_ajaran_id = VALUES(tahun_ajaran_id)");
    mysqli_stmt_bind_param($stmt, 'iii', $kelas_id, $user_id, $ta_id);
    return mysqli_stmt_execute($stmt);
}

/* ---------- Inisial untuk lingkaran avatar ---------- */
function inisial_warga($nama) {
    $bagian = preg_split('/\s+/', trim((string) $nama));
    $a = isset($bagian[0]) ? mb_substr($bagian[0], 0, 1) : '?';
    $b = isset($bagian[1]) ? mb_substr($bagian[1], 0, 1) : '';
    return mb_strtoupper($a . $b);
}

/* ---------- Tahun ajaran aktif (untuk dropdown kelas & sinkron) ---------- */
$ta_aktif_id = 0;
$q = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($q && ($r = mysqli_fetch_assoc($q))) { $ta_aktif_id = (int) $r['id']; }

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- 1. Tambah siswa ---------- */
    if ($aksi === 'tambah') {
        $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';
        $jenis = 'Siswa';

        if ($nama === '') {
            flash_err('Nama siswa wajib diisi.');
        } else {
            $identitas    = isset($_POST['identitas']) ? trim($_POST['identitas']) : '';
            $jk           = isset($_POST['jenis_kelamin']) ? trim($_POST['jenis_kelamin']) : '';
            $no_wa        = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
            $username     = isset($_POST['username']) ? trim($_POST['username']) : '';
            $password     = isset($_POST['password']) ? trim($_POST['password']) : '';
            $gol_darah    = isset($_POST['gol_darah']) ? trim($_POST['gol_darah']) : '';
            $penyakit     = isset($_POST['penyakit']) ? trim($_POST['penyakit']) : '';
            $alergi       = isset($_POST['alergi']) ? trim($_POST['alergi']) : '';
            $darurat_nama = isset($_POST['darurat_nama']) ? trim($_POST['darurat_nama']) : '';
            $darurat_no   = isset($_POST['darurat_no']) ? trim($_POST['darurat_no']) : '';
            $status       = isset($_POST['status_aktif']) ? trim($_POST['status_aktif']) : 'aktif';
            if (!in_array($status, array('aktif', 'lulus', 'mutasi', 'keluar'), true)) { $status = 'aktif'; }
            if (!in_array($jk, array('L', 'P'), true)) { $jk = ''; }
            if (!in_array($gol_darah, array('A', 'B', 'AB', 'O'), true)) { $gol_darah = ''; }
            $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);

            /* Akun orang tua dibuat bila nama dan nomor WA kontak orang tua diisi */
            $akunWaliDiminta = ($darurat_nama !== '' || $darurat_no !== '');
            $waliIdTerkait = 0;
            $waliUsernameLogin = '';
            $waliPasswordSementara = '';
            $waliAkunBaru = false;
            $noWaWali = '';
            if ($akunWaliDiminta) {
                if ($darurat_nama === '' || $darurat_no === '' || !preg_match('/^\d{10}$/', $identitas)) {
                    flash_err('Untuk membuat akun orang tua, isi nama orang tua, nomor WhatsApp, dan NISN 10 digit.');
                    header('Location: siswa.php'); exit;
                }

                $noWaWali = nomor_wa($darurat_no);
                if (!preg_match('/^62\d{8,13}$/', $noWaWali)) {
                    flash_err('Nomor WhatsApp orang tua tidak valid. Periksa kembali nomor yang dimasukkan.');
                    header('Location: siswa.php'); exit;
                }

                $cekNisn = mysqli_prepare($koneksi, "SELECT id FROM users WHERE identitas = ? AND jenis = 'Siswa' LIMIT 1");
                if (!$cekNisn) {
                    flash_err('Gagal memeriksa NISN siswa: ' . e(mysqli_error($koneksi)));
                    header('Location: siswa.php'); exit;
                }
                mysqli_stmt_bind_param($cekNisn, 's', $identitas);
                if (!mysqli_stmt_execute($cekNisn)) {
                    flash_err('Gagal memeriksa NISN siswa: ' . e(mysqli_stmt_error($cekNisn)));
                    header('Location: siswa.php'); exit;
                }
                if (mysqli_fetch_assoc(mysqli_stmt_get_result($cekNisn))) {
                    flash_err('NISN tersebut sudah digunakan siswa lain. Pastikan NISN unik sebelum membuat akun orang tua.');
                    header('Location: siswa.php'); exit;
                }

                /* Nomor dinormalisasi agar format 08..., +62..., dan 62... cocok */
                $resWali = mysqli_query($koneksi, "SELECT id, username, no_wa FROM wali WHERE no_wa IS NOT NULL AND no_wa <> ''");
                if (!$resWali) {
                    flash_err('Gagal memeriksa akun orang tua: ' . e(mysqli_error($koneksi)));
                    header('Location: siswa.php'); exit;
                }
                while ($waliAda = mysqli_fetch_assoc($resWali)) {
                    if (nomor_wa($waliAda['no_wa']) === $noWaWali) {
                        if ($waliIdTerkait > 0) {
                            flash_err('Nomor WhatsApp ini terhubung ke lebih dari satu akun orang tua. Rapikan akun di menu Akun Orang Tua terlebih dahulu.');
                            header('Location: siswa.php'); exit;
                        }
                        $waliIdTerkait = (int) $waliAda['id'];
                        $waliUsernameLogin = (string) $waliAda['username'];
                    }
                }
                mysqli_free_result($resWali);

                if ($waliIdTerkait === 0) {
                    $cekUsernameWali = mysqli_prepare($koneksi, "SELECT id FROM wali WHERE username = ? LIMIT 1");
                    if (!$cekUsernameWali) {
                        flash_err('Gagal memeriksa username akun orang tua: ' . e(mysqli_error($koneksi)));
                        header('Location: siswa.php'); exit;
                    }
                    mysqli_stmt_bind_param($cekUsernameWali, 's', $identitas);
                    if (!mysqli_stmt_execute($cekUsernameWali)) {
                        flash_err('Gagal memeriksa username akun orang tua: ' . e(mysqli_stmt_error($cekUsernameWali)));
                        header('Location: siswa.php'); exit;
                    }
                    if (mysqli_fetch_assoc(mysqli_stmt_get_result($cekUsernameWali))) {
                        flash_err('NISN ini sudah menjadi username akun orang tua lain. Periksa menu Akun Orang Tua sebelum melanjutkan.');
                        header('Location: siswa.php'); exit;
                    }
                    $waliUsernameLogin = $identitas;
                    $waliPasswordSementara = bin2hex(random_bytes(6));
                    $waliAkunBaru = true;
                }
            }

            /* kode_kartu: NISN bila diisi & unik, selain itu otomatis */
            $kode = '';
            if ($identitas !== '') {
                $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE kode_kartu = ? LIMIT 1");
                mysqli_stmt_bind_param($cek, 's', $identitas);
                mysqli_stmt_execute($cek);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) { $kode = $identitas; }
            }
            if ($kode === '') { $kode = kode_warga_otomatis('Siswa'); }

            /* username unik */
            if ($username === '') { $username = ($identitas !== '') ? $identitas : ''; }
            if ($username !== '') {
                $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
                mysqli_stmt_bind_param($cek, 's', $username);
                mysqli_stmt_execute($cek);
                if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                    flash_err('Username <b>' . e($username) . '</b> sudah dipakai warga lain. Gunakan username berbeda.');
                    header('Location: siswa.php'); exit;
                }
            } else {
                $username = null;
            }

            /* password bawaan = kode kartu (plaintext, auto-upgrade bcrypt saat login) */
            if ($password === '') { $password = $kode; }

            $foto = simpan_foto_base64(isset($_POST['foto_base64']) ? $_POST['foto_base64'] : '');

            if (!mysqli_begin_transaction($koneksi)) {
                flash_err('Tidak dapat memulai penyimpanan siswa. Silakan coba kembali.');
                header('Location: siswa.php'); exit;
            }
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO users (kode_kartu, nama, identitas, jenis, jenis_kelamin, kelas_id, no_wa, foto,
                                    username, password, gol_darah, penyakit, alergi, darurat_nama, darurat_no, status_aktif)
                 VALUES (?, ?, ?, 'Siswa', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$ins) {
                mysqli_rollback($koneksi);
                flash_err('Gagal menyiapkan penyimpanan siswa: ' . e(mysqli_error($koneksi)));
                header('Location: siswa.php'); exit;
            }
            $identitasNull = ($identitas !== '') ? $identitas : null;
            $jkNull        = ($jk !== '') ? $jk : null;
            $kelasNull     = ($kelas_id > 0) ? $kelas_id : null;
            $waNull        = ($no_wa !== '') ? $no_wa : null;
            $fotoNull      = ($foto !== null) ? $foto : null;
            $golNull       = ($gol_darah !== '') ? $gol_darah : null;
            $penyNull      = ($penyakit !== '') ? $penyakit : null;
            $aleNull       = ($alergi !== '') ? $alergi : null;
            $darNamaNull   = ($darurat_nama !== '') ? $darurat_nama : null;
            $darNoNull     = ($darurat_no !== '') ? $darurat_no : null;
            mysqli_stmt_bind_param($ins, 'ssssissssssssss',
                $kode, $nama, $identitasNull, $jkNull, $kelasNull, $waNull, $fotoNull,
                $username, $password, $golNull, $penyNull, $aleNull, $darNamaNull, $darNoNull, $status);

            $simpanBerhasil = mysqli_stmt_execute($ins);
            $pesanGagalSimpan = $simpanBerhasil ? '' : mysqli_stmt_error($ins);
            $uid = $simpanBerhasil ? (int) mysqli_insert_id($koneksi) : 0;
            if ($simpanBerhasil && $kelas_id > 0 && $ta_aktif_id > 0 && !sinkron_kelas_anggota($uid, $kelas_id, $ta_aktif_id)) {
                $simpanBerhasil = false;
                $pesanGagalSimpan = 'Gagal menyimpan keanggotaan kelas siswa.';
            }

            if ($simpanBerhasil && $akunWaliDiminta) {
                if ($waliAkunBaru) {
                    $hashWali = password_hash($waliPasswordSementara, PASSWORD_DEFAULT);
                    $insWali = mysqli_prepare($koneksi,
                        "INSERT INTO wali (nama, username, password, no_wa, password_reset_required)
                         VALUES (?, ?, ?, ?, 1)");
                    if (!$insWali) {
                        $simpanBerhasil = false;
                        $pesanGagalSimpan = 'Gagal menyiapkan akun orang tua: ' . mysqli_error($koneksi);
                    } else {
                        mysqli_stmt_bind_param($insWali, 'ssss', $darurat_nama, $waliUsernameLogin, $hashWali, $noWaWali);
                    }
                    if ($simpanBerhasil && mysqli_stmt_execute($insWali)) {
                        $waliIdTerkait = (int) mysqli_insert_id($koneksi);
                    } elseif ($simpanBerhasil) {
                        $simpanBerhasil = false;
                        $pesanGagalSimpan = 'Gagal membuat akun orang tua: ' . mysqli_stmt_error($insWali);
                    }
                }

                if ($simpanBerhasil) {
                    $hubungkan = mysqli_prepare($koneksi, "INSERT INTO wali_anak (wali_id, user_id) VALUES (?, ?)");
                    if (!$hubungkan) {
                        $simpanBerhasil = false;
                        $pesanGagalSimpan = 'Gagal menyiapkan hubungan akun orang tua: ' . mysqli_error($koneksi);
                    } else {
                        mysqli_stmt_bind_param($hubungkan, 'ii', $waliIdTerkait, $uid);
                        if (!mysqli_stmt_execute($hubungkan)) {
                            $simpanBerhasil = false;
                            $pesanGagalSimpan = 'Gagal menghubungkan akun orang tua ke siswa: ' . mysqli_stmt_error($hubungkan);
                        }
                    }
                }
            }

            if ($simpanBerhasil && mysqli_commit($koneksi)) {
                $pesan = 'Siswa <b>' . e($nama) . '</b> tersimpan dengan kode kartu <b>' . e($kode) . '</b>. Cetak kartu barcodenya di menu <b>Cetak Kartu Barcode</b>.';
                if ($akunWaliDiminta && $waliAkunBaru) {
                    $pesan .= '<br>Akun orang tua dibuat. Username: <b>' . e($waliUsernameLogin) . '</b> &bull; Kata sandi sementara: <code>' . e($waliPasswordSementara) . '</code>. Berikan secara pribadi; orang tua wajib menggantinya saat login pertama.';
                } elseif ($akunWaliDiminta) {
                    $pesan .= '<br>Anak sudah dihubungkan ke akun orang tua yang ada (username: <b>' . e($waliUsernameLogin) . '</b>).';
                } else {
                    $pesan .= '<br>Akun orang tua belum dibuat. Isi nama dan nomor WhatsApp orang tua saat menambahkan siswa untuk membuatnya otomatis.';
                }
                flash_ok($pesan);
            } else {
                mysqli_rollback($koneksi);
                $awalanGagal = $akunWaliDiminta ? 'Gagal menyimpan data siswa dan akun orang tua: ' : 'Gagal menyimpan siswa: ';
                flash_err($awalanGagal . e($pesanGagalSimpan !== '' ? $pesanGagalSimpan : mysqli_error($koneksi)));
            }
        }
        header('Location: siswa.php'); exit;
    }

    /* ---------- 2. Edit siswa ---------- */
    if ($aksi === 'edit') {
        $id   = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $nama = isset($_POST['nama']) ? trim($_POST['nama']) : '';

        if ($id <= 0 || $nama === '') {
            flash_err('Data edit tidak lengkap (nama wajib diisi).');
            header('Location: siswa.php'); exit;
        }

        $lama = mysqli_prepare($koneksi, "SELECT * FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
        mysqli_stmt_bind_param($lama, 'i', $id);
        mysqli_stmt_execute($lama);
        $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($lama));
        if (!$lama) { flash_err('Data siswa tidak ditemukan.'); header('Location: siswa.php'); exit; }

        $identitas    = isset($_POST['identitas']) ? trim($_POST['identitas']) : '';
        $jk           = isset($_POST['jenis_kelamin']) ? trim($_POST['jenis_kelamin']) : '';
        $no_wa        = isset($_POST['no_wa']) ? trim($_POST['no_wa']) : '';
        $username     = isset($_POST['username']) ? trim($_POST['username']) : '';
        $password     = isset($_POST['password']) ? trim($_POST['password']) : '';
        $gol_darah    = isset($_POST['gol_darah']) ? trim($_POST['gol_darah']) : '';
        $penyakit     = isset($_POST['penyakit']) ? trim($_POST['penyakit']) : '';
        $alergi       = isset($_POST['alergi']) ? trim($_POST['alergi']) : '';
        $darurat_nama = isset($_POST['darurat_nama']) ? trim($_POST['darurat_nama']) : '';
        $darurat_no   = isset($_POST['darurat_no']) ? trim($_POST['darurat_no']) : '';
        $status       = isset($_POST['status_aktif']) ? trim($_POST['status_aktif']) : 'aktif';
        if (!in_array($status, array('aktif', 'lulus', 'mutasi', 'keluar'), true)) { $status = 'aktif'; }
        if (!in_array($jk, array('L', 'P'), true)) { $jk = ''; }
        if (!in_array($gol_darah, array('A', 'B', 'AB', 'O'), true)) { $gol_darah = ''; }
        $kelas_id = (int) (isset($_POST['kelas_id']) ? $_POST['kelas_id'] : 0);

        /* kode_kartu: pakai NISN baru bila unik di warga lain, selain itu kode lama dipertahankan */
        $kode = $lama['kode_kartu'];
        if ($identitas !== '' && $identitas !== $lama['kode_kartu']) {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE kode_kartu = ? AND id <> ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $identitas, $id);
            mysqli_stmt_execute($cek);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) { $kode = $identitas; }
        }

        /* username unik */
        $usernameBaru = ($username !== '') ? $username : (string) $lama['username'];
        if ($usernameBaru === '' && $identitas !== '') { $usernameBaru = $identitas; }
        if ($usernameBaru !== '') {
            $cek = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1");
            mysqli_stmt_bind_param($cek, 'si', $usernameBaru, $id);
            mysqli_stmt_execute($cek);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($cek))) {
                flash_err('Username <b>' . e($usernameBaru) . '</b> sudah dipakai warga lain.');
                header('Location: siswa.php'); exit;
            }
        } else {
            $usernameBaru = null;
        }

        /* password kosong = tidak diubah */
        $passBaru = ($password !== '') ? $password : (string) $lama['password'];

        /* foto baru bila diunggah, selain itu foto lama */
        $fotoBase64 = isset($_POST['foto_base64']) ? trim($_POST['foto_base64']) : '';
        $fotoBaru   = $lama['foto'];
        if ($fotoBase64 !== '') {
            $hasilFoto = simpan_foto_base64($fotoBase64);
            if ($hasilFoto !== null) {
                hapus_foto($lama['foto']);
                $fotoBaru = $hasilFoto;
            }
        }

        $upd = mysqli_prepare($koneksi,
            "UPDATE users SET kode_kartu = ?, nama = ?, identitas = ?, jenis_kelamin = ?, kelas_id = ?,
                    no_wa = ?, foto = ?, username = ?, password = ?, gol_darah = ?, penyakit = ?,
                    alergi = ?, darurat_nama = ?, darurat_no = ?, status_aktif = ?
             WHERE id = ?");
        $identitasNull = ($identitas !== '') ? $identitas : null;
        $jkNull        = ($jk !== '') ? $jk : null;
        $kelasNull     = ($kelas_id > 0) ? $kelas_id : null;
        $waNull        = ($no_wa !== '') ? $no_wa : null;
        $fotoNull      = ($fotoBaru !== null && $fotoBaru !== '') ? $fotoBaru : null;
        $golNull       = ($gol_darah !== '') ? $gol_darah : null;
        $penyNull      = ($penyakit !== '') ? $penyakit : null;
        $aleNull       = ($alergi !== '') ? $alergi : null;
        $darNamaNull   = ($darurat_nama !== '') ? $darurat_nama : null;
        $darNoNull     = ($darurat_no !== '') ? $darurat_no : null;
        mysqli_stmt_bind_param($upd, 'ssssissssssssssi',
            $kode, $nama, $identitasNull, $jkNull, $kelasNull, $waNull, $fotoNull,
            $usernameBaru, $passBaru, $golNull, $penyNull, $aleNull, $darNamaNull, $darNoNull, $status, $id);

        if (mysqli_stmt_execute($upd)) {
            if ($kelas_id > 0 && $ta_aktif_id > 0) {
                sinkron_kelas_anggota($id, $kelas_id, $ta_aktif_id);
            }
            flash_ok('Data siswa <b>' . e($nama) . '</b> berhasil diperbarui.');
        } else {
            flash_err('Gagal memperbarui data siswa: ' . e(mysqli_stmt_error($upd)));
        }
        header('Location: siswa.php'); exit;
    }

    /* ---------- 3. Hapus siswa ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $q = mysqli_prepare($koneksi, "SELECT nama, foto FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $warga = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$warga) {
            flash_err('Data siswa tidak ditemukan.');
        } else {
            mysqli_query($koneksi, "DELETE FROM kelas_anggota WHERE user_id = " . $id);
            hapus_foto($warga['foto']);
            $del = mysqli_prepare($koneksi, "DELETE FROM users WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Siswa <b>' . e($warga['nama']) . '</b> beserta keanggotaan kelasnya berhasil dihapus. Riwayat presensi tetap tersimpan.');
            } else {
                flash_err('Gagal menghapus data siswa.');
            }
        }
        header('Location: siswa.php'); exit;
    }

    header('Location: siswa.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$daftar_siswa = array();
$res = mysqli_query($koneksi,
    "SELECT u.*, k.nama AS kelas_nama
     FROM users u
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE u.jenis = 'Siswa'
     ORDER BY k.nama ASC, u.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_siswa[] = $r; }

$daftar_kelas = array();
if ($ta_aktif_id > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = ? ORDER BY nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $ta_aktif_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }
}

$aktif    = 'siswa';
$judul    = 'Data Siswa';
$subjudul = 'Khusus data siswa: kelas, NISN, kesehatan, kontak darurat & akun presensi';
require_once '_header.php';
?>

<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="graduation-cap" class="w-5 h-5 text-fuchsia-600"></i> Daftar Siswa
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_siswa); ?> siswa</span>
    </h2>
    <div class="flex flex-wrap items-center gap-2">
      <a href="import_warga.php" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
        <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-pink-600"></i> Import Excel/CSV
      </a>
      <a href="cetak_kartu.php?jenis=Siswa" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-bold text-slate-700">
        <i data-lucide="credit-card" class="w-3.5 h-3.5 text-violet-600"></i> Cetak Kartu Siswa
      </a>
      <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
        <i data-lucide="user-plus" class="w-4 h-4"></i> Tambah Siswa
      </button>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-siswa" type="text" placeholder="Cari nama / NISN / kelas..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-fuchsia-400/60 transition-all" />
      </div>
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[900px]" id="tabel-siswa">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Foto</th>
          <th class="px-3 py-3 font-extrabold">Kode Kartu</th>
          <th class="px-3 py-3 font-extrabold">Nama &amp; NISN</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">No WA</th>
          <th class="px-3 py-3 font-extrabold">Poin</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($daftar_siswa) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Belum ada data siswa. Klik "Tambah Siswa" atau gunakan Import Excel/CSV.</td></tr>
        <?php endif; ?>
        <?php foreach ($daftar_siswa as $u): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $u['id']; ?>"
            data-kode="<?php echo e($u['kode_kartu']); ?>"
            data-nama="<?php echo e($u['nama']); ?>"
            data-jk="<?php echo e((string) $u['jenis_kelamin']); ?>"
            data-identitas="<?php echo e((string) $u['identitas']); ?>"
            data-kelas="<?php echo e((string) $u['kelas_id']); ?>"
            data-wa="<?php echo e((string) $u['no_wa']); ?>"
            data-username="<?php echo e((string) $u['username']); ?>"
            data-gol="<?php echo e((string) $u['gol_darah']); ?>"
            data-penyakit="<?php echo e((string) $u['penyakit']); ?>"
            data-alergi="<?php echo e((string) $u['alergi']); ?>"
            data-daruratnama="<?php echo e((string) $u['darurat_nama']); ?>"
            data-daruratno="<?php echo e((string) $u['darurat_no']); ?>"
            data-status="<?php echo e($u['status_aktif']); ?>"
            data-foto="<?php echo e((string) $u['foto']); ?>">
          <td class="px-3 py-3">
            <?php if ($u['foto']): ?>
            <img src="../<?php echo e($u['foto']); ?>" alt="foto" class="w-9 h-9 rounded-full object-cover ring-2 ring-white shadow">
            <?php else: ?>
            <span class="w-9 h-9 rounded-full flex items-center justify-center text-[11px] font-extrabold text-white shadow" style="background: linear-gradient(180deg, #34d399, #059669);"><?php echo e(inisial_warga($u['nama'])); ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3 font-bold text-emerald-700 whitespace-nowrap" data-nilai="<?php echo e($u['kode_kartu']); ?>"><?php echo e($u['kode_kartu']); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($u['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e((string) $u['identitas'] !== '' ? 'NISN ' . $u['identitas'] : '-'); ?></p>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600" data-nilai="<?php echo e(($u['kelas_nama'] !== null && $u['kelas_nama'] !== '') ? $u['kelas_nama'] : '-'); ?>"><?php echo e(($u['kelas_nama'] !== null && $u['kelas_nama'] !== '') ? $u['kelas_nama'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs text-slate-600" data-nilai="<?php echo e((string) $u['no_wa']); ?>"><?php echo e((string) $u['no_wa'] !== '' ? $u['no_wa'] : '-'); ?></td>
          <td class="px-3 py-3 whitespace-nowrap" data-nilai="<?php echo (int) $u['poin_pelanggaran'] + (int) $u['poin_prestasi']; ?>">
            <span class="text-xs font-extrabold text-rose-600"><?php echo (int) $u['poin_pelanggaran'] !== 0 ? e((string) $u['poin_pelanggaran']) : '0'; ?></span>
            <span class="text-slate-300 mx-0.5">/</span>
            <span class="text-xs font-extrabold text-emerald-600"><?php echo (int) $u['poin_prestasi'] !== 0 ? '+' . (int) $u['poin_prestasi'] : '+0'; ?></span>
          </td>
          <td class="px-3 py-3"><?php echo badge_status_warga($u['status_aktif']); ?></td>
          <td class="px-3 py-3">
            <div class="flex items-center justify-end gap-2">
              <button type="button" title="Edit data siswa" onclick="bukaFormEdit(this.closest('tr'))"
                      class="w-8 h-8 rounded-lg bg-indigo-500/10 border border-indigo-400/30 text-indigo-600 flex items-center justify-center hover:bg-indigo-500/25 transition">
                <i data-lucide="pencil" class="w-4 h-4"></i>
              </button>
              <form method="POST" action="siswa.php" onsubmit="return confirm('Yakin hapus siswa ini beserta keanggotaan kelasnya?');">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                <button type="submit" title="Hapus siswa" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                  <i data-lucide="trash-2" class="w-4 h-4"></i>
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

<!-- ================= MODAL FORM SISWA (tambah/edit) ================= -->
<div id="modal-siswa" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-siswa')">
  <div class="modal-kartu !max-w-2xl">
    <div class="modal-kepala">
      <h3 id="modal-siswa-judul" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="user-plus" class="w-4 h-4 text-fuchsia-600"></i> Tambah Siswa
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-siswa')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="siswa.php" autocomplete="off">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" id="siswa-aksi" value="tambah">
        <input type="hidden" name="id" id="siswa-id" value="0">
        <input type="hidden" name="foto_base64" id="foto-base64" value="">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="sm:col-span-2">
            <label class="lbl">Nama Lengkap *</label>
            <input type="text" name="nama" id="siswa-nama" required class="inp" placeholder="mis. Budi Santoso">
          </div>
          <div>
            <label class="lbl">Jenis Kelamin</label>
            <select name="jenis_kelamin" id="siswa-jk" class="inp">
              <option value="">- tidak diisi -</option>
              <option value="L">Laki-laki (L)</option>
              <option value="P">Perempuan (P)</option>
            </select>
          </div>
          <div>
            <label class="lbl">NISN</label>
            <input type="text" name="identitas" id="siswa-identitas" class="inp" placeholder="kosongkan bila tidak ada">
            <p class="text-[10px] text-slate-400 mt-1">Bila diisi &amp; unik, dipakai sebagai kode kartu (barcode).</p>
          </div>
          <div>
            <label class="lbl">Kelas <span class="text-emerald-600">(tahun ajaran aktif)</span></label>
            <select name="kelas_id" id="siswa-kelas" class="inp">
              <option value="0">- tanpa kelas -</option>
              <?php foreach ($daftar_kelas as $k): ?>
              <option value="<?php echo (int) $k['id']; ?>"><?php echo e($k['nama']); ?> (Tingkat <?php echo e($k['tingkat']); ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="lbl">No. WhatsApp</label>
            <input type="text" name="no_wa" id="siswa-wa" class="inp" placeholder="08xxxxxxxxxx">
          </div>
          <div>
            <label class="lbl">Username Akun</label>
            <input type="text" name="username" id="siswa-username" class="inp" placeholder="default: NISN / kode kartu">
          </div>
          <div>
            <label class="lbl">Password Akun</label>
            <input type="text" name="password" id="siswa-password" class="inp" placeholder="kosong = bawaan kode kartu">
          </div>
          <div>
            <label class="lbl">Golongan Darah</label>
            <select name="gol_darah" id="siswa-gol" class="inp">
              <option value="">- tidak diisi -</option>
              <option value="A">A</option>
              <option value="B">B</option>
              <option value="AB">AB</option>
              <option value="O">O</option>
            </select>
          </div>
          <div>
            <label class="lbl">Status Siswa</label>
            <select name="status_aktif" id="siswa-status" class="inp">
              <option value="aktif">Aktif</option>
              <option value="lulus">Lulus</option>
              <option value="mutasi">Mutasi</option>
              <option value="keluar">Keluar</option>
            </select>
          </div>
          <div class="sm:col-span-2">
            <label class="lbl">Riwayat Penyakit</label>
            <input type="text" name="penyakit" id="siswa-penyakit" class="inp" placeholder="mis. asma, maag (kosongkan bila tidak ada)">
          </div>
          <div>
            <label class="lbl">Alergi</label>
            <input type="text" name="alergi" id="siswa-alergi" class="inp" placeholder="mis. antibiotik, debu">
          </div>
          <div>
            <label class="lbl">Nama Orang Tua/Wali (untuk akun portal)</label>
            <input type="text" name="darurat_nama" id="siswa-daruratnama" class="inp" placeholder="mis. Ibu Rina">
          </div>
          <div>
            <label class="lbl">No. WhatsApp Orang Tua/Wali</label>
            <input type="tel" inputmode="tel" name="darurat_no" id="siswa-daruratno" class="inp" placeholder="08xxxxxxxxxx">
          </div>
          <div id="wali-akun-info" class="sm:col-span-2 rounded-xl border border-emerald-200 bg-emerald-50/80 px-3 py-2.5 flex items-start gap-2">
            <i data-lucide="key-round" class="w-4 h-4 shrink-0 text-emerald-600 mt-0.5"></i>
            <p class="text-[10px] leading-relaxed text-emerald-800">
              Isi nama dan WhatsApp orang tua serta NISN 10 digit untuk membuat akun portal otomatis. Akun orang tua yang memakai nomor sama akan digunakan kembali. Kata sandi sementara ditampilkan sekali setelah disimpan dan wajib diganti saat login pertama.
            </p>
          </div>
          <div class="sm:col-span-2">
            <label class="lbl">Foto Profil</label>
            <div class="flex items-center gap-3">
              <input type="file" id="siswa-foto" accept="image/*"
                     class="flex-1 text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-fuchsia-500/15 file:border file:border-fuchsia-400/40 file:text-fuchsia-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
              <img id="foto-preview" alt="pratinjau foto" class="hidden w-14 h-14 rounded-full object-cover ring-2 ring-white shadow">
              <button type="button" id="foto-hapus" onclick="hapusFotoPreview()" class="hidden w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center" title="Buang foto terpilih">
                <i data-lucide="x" class="w-4 h-4"></i>
              </button>
            </div>
            <p class="text-[10px] text-slate-400 mt-1">Foto otomatis dikompresi di browser (maks 250 KB) sebelum dikirim.</p>
          </div>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-siswa')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Siswa
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-siswa',
  cari: '#cari-siswa',
  kolomNoSort: [0, 7],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Foto: kompresi di browser ---------- */
document.getElementById('siswa-foto').addEventListener('change', function () {
  var file = this.files && this.files[0] ? this.files[0] : null;
  if (!file) { return; }
  kompresFoto(file, function (dataURL) {
    if (!dataURL) { pesanToast('Foto tidak dapat diproses.', 'salah'); return; }
    document.getElementById('foto-base64').value = dataURL;
    var p = document.getElementById('foto-preview');
    p.src = dataURL;
    p.classList.remove('hidden');
    document.getElementById('foto-hapus').classList.remove('hidden');
  });
});
function hapusFotoPreview() {
  document.getElementById('foto-base64').value = '';
  document.getElementById('foto-preview').classList.add('hidden');
  document.getElementById('foto-hapus').classList.add('hidden');
  document.getElementById('siswa-foto').value = '';
}

/* ---------- Modal tambah ---------- */
function bukaFormTambah() {
  document.getElementById('siswa-aksi').value = 'tambah';
  document.getElementById('siswa-id').value = '0';
  document.getElementById('wali-akun-info').classList.remove('hidden');
  document.getElementById('modal-siswa-judul').innerHTML = '<i data-lucide="user-plus" class="w-4 h-4 text-fuchsia-600"></i> Tambah Siswa';
  ['siswa-nama', 'siswa-identitas', 'siswa-wa', 'siswa-username', 'siswa-password', 'siswa-penyakit', 'siswa-alergi', 'siswa-daruratnama', 'siswa-daruratno'].forEach(function (id) {
    document.getElementById(id).value = '';
  });
  document.getElementById('siswa-jk').value = '';
  document.getElementById('siswa-kelas').value = '0';
  document.getElementById('siswa-gol').value = '';
  document.getElementById('siswa-status').value = 'aktif';
  document.getElementById('foto-base64').value = '';
  document.getElementById('foto-preview').classList.add('hidden');
  document.getElementById('foto-hapus').classList.add('hidden');
  document.getElementById('siswa-foto').value = '';
  bukaModal('modal-siswa');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Modal edit (ambil data dari atribut baris) ---------- */
function bukaFormEdit(tr) {
  if (!tr) { return; }
  document.getElementById('siswa-aksi').value = 'edit';
  document.getElementById('siswa-id').value = tr.dataset.id;
  document.getElementById('wali-akun-info').classList.add('hidden');
  document.getElementById('modal-siswa-judul').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-indigo-600"></i> Edit Siswa: ' + tr.dataset.nama;
  document.getElementById('siswa-nama').value = tr.dataset.nama;
  document.getElementById('siswa-jk').value = tr.dataset.jk;
  document.getElementById('siswa-identitas').value = tr.dataset.identitas;
  document.getElementById('siswa-kelas').value = tr.dataset.kelas || '0';
  document.getElementById('siswa-wa').value = tr.dataset.wa;
  document.getElementById('siswa-username').value = tr.dataset.username;
  document.getElementById('siswa-password').value = '';
  document.getElementById('siswa-gol').value = tr.dataset.gol;
  document.getElementById('siswa-penyakit').value = tr.dataset.penyakit;
  document.getElementById('siswa-alergi').value = tr.dataset.alergi;
  document.getElementById('siswa-daruratnama').value = tr.dataset.daruratnama;
  document.getElementById('siswa-daruratno').value = tr.dataset.daruratno;
  document.getElementById('siswa-status').value = tr.dataset.status;
  document.getElementById('foto-base64').value = '';
  var p = document.getElementById('foto-preview');
  document.getElementById('siswa-foto').value = '';
  document.getElementById('foto-hapus').classList.add('hidden');
  if (tr.dataset.foto) {
    p.src = '../' + tr.dataset.foto;
    p.classList.remove('hidden');
  } else {
    p.classList.add('hidden');
  }
  bukaModal('modal-siswa');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
