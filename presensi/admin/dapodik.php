<?php
/* ============================================================
 * E-PRESENSI - admin/dapodik.php
 * PUSAT SINKRONISASI DATA DAPODIK (Kemendikbudristek)
 * ------------------------------------------------------------
 * DUA SUMBER DATA (pilihan di panel pertama):
 *   1. MODE MANUAL (bawaan)  : data dikelola langsung di aplikasi
 *      ini (input/import Excel-CSV) seperti sistem saat ini.
 *   2. MODE SINKRON DAPODIK  : data induk (siswa, guru/staf,
 *      kelas/rombel, mata pelajaran, beban mengajar) diambil
 *      dari Dapodik, lalu aplikasi menyesuaikan dirinya.
 *
 * DUA CARA MENARIK DATA DARI DAPODIK:
 *   A. UNGGAH FILE EKSPOR DAPODIK (.xlsx/.csv) - paling aman:
 *      buka aplikasi Dapodik -> menu cetak/data -> ekspor Excel,
 *      lalu unggah di tab "Impor File". Judul kolom dikenali
 *      longgar (nama/nisn/nip/jenis_kelamin/nama rombel/...).
 *   B. API SERVER DAPODIK (opsional, LAN sekolah): aplikasi
 *      Dapodik menjalankan web service lokal (umumnya port 5774).
 *      Isi URL server + token, jalankan "Uji Koneksi", lalu
 *      tarik per jenis data. Jalur endpoint bisa disesuaikan di
 *      kolom pengaturan bila versi Dapodik sekolah berbeda.
 *
 * PENYESUAIAN DATA (mapping):
 *   - Peserta Didik   -> users (jenis Siswa) + kelas_anggota
 *   - PTK             -> users (Guru/Staf) + opsi akun login
 *   - Rombongan Belajar -> kelas (tahun ajaran aktif) + wali kelas
 *   - Mata Pelajaran  -> siakad_mapel
 *   - Pembelajaran    -> siakad_penugasan (beban mengajar; jadwal
 *     per JP kemudian digenerate di menu Beban Mengajar & Generate)
 *   - Jadwal Pelajaran -> siakad_jadwal (BILA server/ekspor Dapodik
 *     sekolah menyediakan data hari & jam; banyak versi Dapodik
 *     tidak menyimpannya - halaman menjelaskan alternatifnya)
 * Setiap proses dicatat ke tabel dapodik_log dan bila mode
 * SINKRON DAPODIK aktif, semua aplikasi menampilkan banner
 * pengingat bahwa data induk dikelola lewat sinkronisasi.
 *
 * CEK KESESUAIAN (v3.2): sebelum sinkron, tombol "Cek Kesesuaian"
 * membaca data Dapodik (file/API) lalu membandingkan dengan data
 * aplikasi TANPA mengubah apa pun. Status per baris:
 *   SESUAI = sudah ada & isinya sama | BEDA = ada tapi ada kolom
 *   beda (dirinci) | BARU = akan ditambahkan saat sinkron |
 *   TIDAK ADA DI DAPODIK = hanya ada di aplikasi (tidak disentuh).
 * ============================================================ */
require_once '_init.php';

/* Gerbang halaman: admin, kesiswaan, kurikulum */
if (!boleh(array('kesiswaan', 'kurikulum'))) {
    flash_err('Menu Sinkronisasi Dapodik hanya untuk Admin & Kesiswaan/Kurikulum.');
    header('Location: dashboard.php'); exit;
}

/* ============================================================
 * HELPER PEMBANTU SINKRONISASI (prefix d_ agar unik)
 * ============================================================ */

/* Ambil nilai kolom dengan alias longgar (huruf kecil).
   Kunci kolom dibersihkan dari BOM UTF-8 (file Excel/CSV dari
   Dapodik sering menyertakan BOM pada judul kolom pertama). */
function d_alias($baris, array $alias) {
    $bersih = array();
    foreach ($baris as $k => $v) {
        $k = strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $k)));
        $bersih[$k] = $v;
    }
    foreach ($alias as $a) {
        $a = strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $a)));
        if (isset($bersih[$a]) && trim((string) $bersih[$a]) !== '') { return trim((string) $bersih[$a]); }
    }
    return '';
}

/* Normalisasi jenis kelamin */
function d_jk($teks) {
    $t = strtolower(trim((string) $teks));
    if ($t === '') { return ''; }
    if ($t[0] === 'p' || strpos($t, 'wanita') !== false || strpos($t, 'perempuan') !== false) { return 'P'; }
    if ($t[0] === 'l' || strpos($t, 'laki') !== false) { return 'L'; }
    return '';
}

/* Normalisasi tingkat: X/XI/XII atau 10/11/12 -> 10/11/12 */
function d_tingkat($teks) {
    $t = strtoupper(trim((string) $teks));
    if (preg_match('/^(10|11|12)/', $t, $m)) { return $m[1]; }
    if (strpos($t, 'XI') === 0 && strpos($t, 'XII') !== 0) { return '11'; }
    if (strpos($t, 'XII') === 0) { return '12'; }
    if (strpos($t, 'X') === 0) { return '10'; }
    return '';
}

/* Guru atau Tenaga Kependidikan -> jenis users */
function d_jenis_ptk($teks) {
    $t = strtolower(trim((string) $teks));
    $staf = array('tenaga administrasi', 'tendik', 'tenaga kependidikan', 'laboran',
                  'pustakawan', 'tata usaha', 'staf tu', 'operator', 'kepala tata usaha');
    foreach ($staf as $s) {
        if (strpos($t, $s) !== false) { return 'Staf'; }
    }
    return 'Guru';
}

/* Palet warna mapel acak (untuk badge jadwal) */
function d_warna_mapel() {
    $palet = array('#6366F1', '#EC4899', '#0EA5E9', '#8B5CF6', '#F59E0B',
                   '#10B981', '#06B6D4', '#F43F5E', '#14B8A6', '#A855F7');
    return $palet[array_rand($palet)];
}

/* Kode mapel otomatis dari nama (3 huruf inisial + angka unik bila bentrok) */
function d_kode_mapel($nama) {
    global $koneksi;
    $kata = preg_split('/\s+/', trim((string) $nama));
    $kode = '';
    foreach ($kata as $k) {
        if ($k !== '') { $kode .= strtoupper(mb_substr($k, 0, 1)); }
        if (strlen($kode) >= 4) { break; }
    }
    if ($kode === '') { $kode = 'MPL'; }
    $basis = $kode;
    $i = 1;
    while (true) {
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE kode = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $kode);
        mysqli_stmt_execute($stmt);
        if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) { return $kode; }
        $i++;
        $kode = $basis . $i;
    }
}

/* Cari kelas pada tahun ajaran aktif (nama tidak peka huruf besar).
   $buat = true -> buat bila belum ada (pakai tingkat bila diketahui). */
function d_cari_kelas($nama_kelas, $ta_id, $buat = false, $tingkat = '') {
    global $koneksi;
    $nama_kelas = trim((string) $nama_kelas);
    if ($nama_kelas === '' || $ta_id <= 0) { return 0; }
    $stmt = mysqli_prepare($koneksi,
        "SELECT id FROM kelas WHERE tahun_ajaran_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'is', $ta_id, $nama_kelas);
    mysqli_stmt_execute($stmt);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($r) { return (int) $r['id']; }
    if (!$buat) { return 0; }
    if ($tingkat === '') { $tingkat = '10'; }
    $ins = mysqli_prepare($koneksi,
        "INSERT INTO kelas (tahun_ajaran_id, nama, tingkat) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($ins, 'iss', $ta_id, $nama_kelas, $tingkat);
    mysqli_stmt_execute($ins);
    return (int) mysqli_insert_id($koneksi);
}

/* Cari mapel berdasar nama (longgar) atau kode */
function d_cari_mapel($nama, $kode = '') {
    global $koneksi;
    $nama = trim((string) $nama);
    $kode = trim((string) $kode);
    if ($nama !== '') {
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE LOWER(nama) = LOWER(?) LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $nama);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return (int) $r['id']; }
    }
    if ($kode !== '') {
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE kode = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $kode);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return (int) $r['id']; }
    }
    return 0;
}

/* Cari / buat mapel: kembalikan array(id, baru) */
function d_pastikan_mapel($nama, $kode, $dapodik_id = '') {
    global $koneksi;
    $id = d_cari_mapel($nama, $kode);
    if ($id > 0) { return array($id, false); }
    if (trim((string) $nama) === '') { return array(0, false); }
    if (trim((string) $kode) === '') { $kode = d_kode_mapel($nama); }
    $warna = d_warna_mapel();
    $dNull = ($dapodik_id !== '') ? $dapodik_id : null;
    $ins = mysqli_prepare($koneksi,
        "INSERT INTO siakad_mapel (kode, nama, kelompok, warna, jp_mingguan, dapodik_id) VALUES (?, ?, 'Umum', ?, 2, ?)");
    mysqli_stmt_bind_param($ins, 'ssss', $kode, $nama, $warna, $dNull);
    mysqli_stmt_execute($ins);
    return array((int) mysqli_insert_id($koneksi), true);
}

/* Cocokkan GURU ke akun login (admins.id) untuk penugasan/jadwal:
   1) admins.username = NIP; 2) users jenis Guru nama sama -> identitas -> admins;
   3) admins.nama = nama guru. Kembalikan 0 bila tidak ketemu. */
function d_cari_guru_admin($nama, $nip = '') {
    global $koneksi;
    $nama = trim((string) $nama);
    if ($nip !== '') {
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $nip);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return (int) $r['id']; }
    }
    if ($nama !== '') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT identitas FROM users WHERE jenis = 'Guru' AND LOWER(nama) = LOWER(?) AND identitas IS NOT NULL AND identitas <> '' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $nama);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r && $r['identitas'] !== null && $r['identitas'] !== '') {
            $ident = $r['identitas'];
            $stmt = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE username = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $ident);
            mysqli_stmt_execute($stmt);
            $r2 = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            if ($r2) { return (int) $r2['id']; }
        }
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE LOWER(nama) = LOWER(?) LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $nama);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return (int) $r['id']; }
    }
    return 0;
}

/* Pencocokan baris users yang sudah ada: dapodik_id -> identitas -> kode kartu */
function d_cari_user($dapodik_id, $identitas) {
    global $koneksi;
    if ($dapodik_id !== '') {
        $stmt = mysqli_prepare($koneksi, "SELECT * FROM users WHERE dapodik_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $dapodik_id);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return $r; }
    }
    if ($identitas !== '') {
        $stmt = mysqli_prepare($koneksi, "SELECT * FROM users WHERE identitas = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $identitas);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return $r; }
        $stmt = mysqli_prepare($koneksi, "SELECT * FROM users WHERE kode_kartu = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $identitas);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($r) { return $r; }
    }
    return null;
}

/* Catat log sinkronisasi */
function d_log($jenis, $sumber, $tambah, $ubah, $lewati, $file_nama) {
    global $koneksi, $admin_id;
    $ins = mysqli_prepare($koneksi,
        "INSERT INTO dapodik_log (jenis, sumber, jumlah_tambah, jumlah_update, jumlah_lewati, file_nama, admin_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)");
    $fNull = ($file_nama !== '') ? $file_nama : null;
    mysqli_stmt_bind_param($ins, 'ssiiisi', $jenis, $sumber, $tambah, $ubah, $lewati, $fNull, $admin_id);
    mysqli_stmt_execute($ins);
}

/* Simpan ringkasan hasil untuk ditampilkan setelah redirect */
function d_hasil($hasil) {
    $_SESSION['dapodik_hasil'] = $hasil;
}

/* ============================================================
 * PROSES: SISWA (Peserta Didik) & GURU/STAF (PTK)
 * $target = 'Siswa' | 'Guru' (PTK dipilah Guru/Staf otomatis)
 * ============================================================ */
function d_sinkron_warga(array $barisData, $target, $perbarui, $buatAkun, $ta_id, $sumber, $file_nama) {
    global $koneksi;
    $nTambah = 0; $nUbah = 0; $nLewati = 0; $nAkun = 0;
    $detail = array(); $no = 0;

    foreach ($barisData as $baris) {
        $no++;

        $nama      = d_alias($baris, array('nama', 'peserta_didik_nama', 'nama peserta didik', 'nama_lengkap', 'ptk_nama', 'nama ptk', 'name'));
        $identitas = d_alias($baris, array('nisn', 'nip', 'nis', 'niy', 'niptk', 'nip/niy', 'identitas'));
        $dapodikId = d_alias($baris, array('peserta_didik_id', 'ptk_id', 'ptk_induk', 'uuid'));
        $jk        = d_jk(d_alias($baris, array('jenis_kelamin', 'jenis kelamin', 'jk', 'gender', 'lp')));
        $kelasNama = d_alias($baris, array('rombel', 'kelas', 'nama kelas', 'nama rombel', 'kelas_str_in_induk', 'rombongan_belajar'));
        $tingkatT  = d_alias($baris, array('tingkat', 'tingkat_pendidikan', 'tingkat pendidikan'));
        $jabatan   = d_alias($baris, array('jabatan', 'jenis_ptk', 'jenis ptk', 'mapel', 'mata pelajaran diampu', 'status_kepegawaian'));
        $noWa      = d_alias($baris, array('no_hp', 'no_wa', 'telepon', 'handphone', 'hp', 'wa'));

        if ($nama === '') {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama kosong.');
            continue;
        }

        if ($target === 'Siswa') {
            $jenis  = 'Siswa';
            $kelasId = d_cari_kelas($kelasNama, $ta_id, true, d_tingkat($tingkatT));
        } else {
            $jenis  = d_jenis_ptk($jabatan);
            $kelasId = 0;
        }

        $existing = d_cari_user($dapodikId, $identitas);

        /* ---------- Baris sudah ada -> perbarui bila diminta ---------- */
        if ($existing) {
            if (!$perbarui) {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati',
                    'ket' => 'Sudah terdaftar (' . ($identitas !== '' ? $identitas : 'tanpa identitas') . ').');
                continue;
            }
            $set = array('nama = ?'); $param = array($nama); $tipe = 's';
            $tambahan = array(
                array('jenis', $jenis, 's'),
                array('jenis_kelamin', $jk, 's'),
                array('jabatan', ($target === 'Guru') ? $jabatan : null, 's'),
                array('no_wa', $noWa, 's'),
            );
            foreach ($tambahan as $t) {
                if ($t[1] !== null && $t[1] !== '') { $set[] = $t[0] . ' = ?'; $param[] = $t[1]; $tipe .= $t[2]; }
            }
            if ($dapodikId !== '') { $set[] = 'dapodik_id = ?'; $param[] = $dapodikId; $tipe .= 's'; }
            if ($identitas !== '' && ($existing['identitas'] === null || $existing['identitas'] === '')) {
                $set[] = 'identitas = ?'; $param[] = $identitas; $tipe .= 's';
            }
            $param[] = (int) $existing['id']; $tipe .= 'i';
            $stmt = mysqli_prepare($koneksi, 'UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?');
            mysqli_stmt_bind_param($stmt, $tipe, ...$param);
            mysqli_stmt_execute($stmt);

            if ($kelasId > 0) {
                $updk = mysqli_prepare($koneksi, "UPDATE users SET kelas_id = ? WHERE id = ?");
                mysqli_stmt_bind_param($updk, 'ii', $kelasId, $existing['id']);
                mysqli_stmt_execute($updk);
                mysqli_query($koneksi, "UPDATE kelas_anggota SET is_current = 0 WHERE user_id = " . (int) $existing['id'] . " AND is_current = 1");
                $insk = mysqli_prepare($koneksi,
                    "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
                     VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE is_current = 1, tahun_ajaran_id = VALUES(tahun_ajaran_id)");
                mysqli_stmt_bind_param($insk, 'iii', $kelasId, $existing['id'], $ta_id);
                mysqli_stmt_execute($insk);
            }

            $nUbah++;
            $ket = 'Diperbarui' . ($kelasId > 0 ? ', kelas ' . $kelasNama : '');
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Diperbarui', 'ket' => $ket);
            continue;
        }

        /* ---------- Baris baru ---------- */
        $kode = '';
        if ($identitas !== '') {
            $stmt = mysqli_prepare($koneksi, "SELECT id FROM users WHERE kode_kartu = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $identitas);
            mysqli_stmt_execute($stmt);
            if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) { $kode = $identitas; }
        }
        if ($kode === '') { $kode = kode_warga_otomatis($jenis); }

        $username = ($identitas !== '') ? $identitas : $kode;
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
            $username = $kode;
            $stmt = mysqli_prepare($koneksi, "SELECT id FROM users WHERE username = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $username);
            mysqli_stmt_execute($stmt);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) { $username = null; }
        }

        $identNull  = ($identitas !== '') ? $identitas : null;
        $jkNull     = ($jk !== '') ? $jk : null;
        $jabNull    = ($jabatan !== '' && $target === 'Guru') ? $jabatan : null;
        $waNull     = ($noWa !== '') ? $noWa : null;
        $kelasNull  = ($kelasId > 0) ? $kelasId : null;
        $dapNull    = ($dapodikId !== '') ? $dapodikId : null;
        $pass       = $kode;

        $ins = mysqli_prepare($koneksi,
            "INSERT INTO users (kode_kartu, nama, identitas, jenis, jenis_kelamin, kelas_id, jabatan, no_wa,
                                username, password, dapodik_id, status_aktif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'aktif')");
        mysqli_stmt_bind_param($ins, 'sssssisssss',
            $kode, $nama, $identNull, $jenis, $jkNull, $kelasNull, $jabNull, $waNull,
            $username, $pass, $dapNull);

        if (mysqli_stmt_execute($ins)) {
            $uid = (int) mysqli_insert_id($koneksi);
            if ($kelasId > 0) {
                $insk = mysqli_prepare($koneksi,
                    "INSERT INTO kelas_anggota (kelas_id, user_id, tahun_ajaran_id, is_current)
                     VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE is_current = 1, tahun_ajaran_id = VALUES(tahun_ajaran_id)");
                mysqli_stmt_bind_param($insk, 'iii', $kelasId, $uid, $ta_id);
                mysqli_stmt_execute($insk);
            }
            $nTambah++;
            $ket = 'Ditambahkan sebagai ' . $jenis . ', kode kartu ' . $kode . ($kelasId > 0 ? ', kelas ' . $kelasNama : '');
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Impor', 'ket' => $ket);

            /* Akun login guru (tabel admins, role guru; username = NIP) */
            if ($target === 'Guru' && $buatAkun && $jenis === 'Guru') {
                $admUser = ($identitas !== '') ? $identitas : $kode;
                $stmt = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE username = ? LIMIT 1");
                mysqli_stmt_bind_param($stmt, 's', $admUser);
                mysqli_stmt_execute($stmt);
                if (!mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))) {
                    $insA = mysqli_prepare($koneksi, "INSERT INTO admins (username, password, nama, role) VALUES (?, ?, ?, 'guru')");
                    mysqli_stmt_bind_param($insA, 'sss', $admUser, $kode, $nama);
                    if (mysqli_stmt_execute($insA)) { $nAkun++; }
                }
            }
        } else {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati', 'ket' => 'Gagal disimpan: ' . mysqli_stmt_error($ins));
        }
    }

    d_log(($target === 'Siswa') ? 'Peserta Didik' : 'PTK (Guru/Staf)', $sumber, $nTambah, $nUbah, $nLewati, $file_nama);
    d_hasil(array(
        'jenis' => ($target === 'Siswa') ? 'Siswa (Peserta Didik)' : 'Guru & Staf (PTK)',
        'file'  => $file_nama,
        'impor' => $nTambah, 'perbarui' => $nUbah, 'lewati' => $nLewati,
        'tambahan' => ($nAkun > 0 ? 'Sebanyak <b>' . $nAkun . '</b> akun login guru dibuat (username = NIP).' : ''),
        'detail' => $detail,
    ));
}

/* ============================================================
 * PROSES: KELAS / ROMBONGAN BELAJAR
 * ============================================================ */
function d_sinkron_kelas(array $barisData, $perbarui, $ta_id, $sumber, $file_nama) {
    global $koneksi;
    $nTambah = 0; $nUbah = 0; $nLewati = 0; $nWali = 0;
    $detail = array(); $no = 0;

    foreach ($barisData as $baris) {
        $no++;
        $nama      = d_alias($baris, array('nama', 'rombel', 'nama kelas', 'nama rombel', 'kelas_str_in_induk', 'rombongan_belajar', 'kelas'));
        $tingkat   = d_tingkat(d_alias($baris, array('tingkat', 'tingkat_pendidikan', 'tingkat pendidikan')));
        $dapodikId = d_alias($baris, array('rombongan_belajar_id', 'rombel_id', 'uuid'));
        $waliNama  = d_alias($baris, array('ptk_nama', 'wali kelas', 'walikelas', 'nama wali', 'wali_kelas'));

        if ($nama === '') {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama kelas kosong.');
            continue;
        }
        if ($tingkat === '') { $tingkat = '10'; }

        /* Cari kelas yang sudah ada pada tahun ajaran aktif */
        $stmt = mysqli_prepare($koneksi,
            "SELECT * FROM kelas WHERE tahun_ajaran_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'is', $ta_id, $nama);
        mysqli_stmt_execute($stmt);
        $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($ada) {
            if ($perbarui) {
                $stmt = mysqli_prepare($koneksi, "UPDATE kelas SET tingkat = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, 'si', $tingkat, $ada['id']);
                mysqli_stmt_execute($stmt);
                if ($dapodikId !== '') {
                    $stmt = mysqli_prepare($koneksi, "UPDATE kelas SET dapodik_id = ? WHERE id = ?");
                    mysqli_stmt_bind_param($stmt, 'si', $dapodikId, $ada['id']);
                    mysqli_stmt_execute($stmt);
                }
                $nUbah++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Diperbarui', 'ket' => 'Tingkat ' . $tingkat);
            } else {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati', 'ket' => 'Kelas sudah ada.');
            }
        } else {
            $dNull = ($dapodikId !== '') ? $dapodikId : null;
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO kelas (tahun_ajaran_id, nama, tingkat, dapodik_id) VALUES (?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'isss', $ta_id, $nama, $tingkat, $dNull);
            mysqli_stmt_execute($ins);
            $nTambah++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Impor', 'ket' => 'Kelas baru tingkat ' . $tingkat);
        }

        /* Wali kelas (opsional): cocokkan nama ke akun staff */
        if ($waliNama !== '') {
            $idWali = 0;
            $stmt = mysqli_prepare($koneksi, "SELECT id FROM admins WHERE LOWER(nama) = LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $waliNama);
            mysqli_stmt_execute($stmt);
            $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            if ($r) { $idWali = (int) $r['id']; }
            if ($idWali > 0) {
                $stmt = mysqli_prepare($koneksi,
                    "SELECT id FROM kelas WHERE tahun_ajaran_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
                mysqli_stmt_bind_param($stmt, 'is', $ta_id, $nama);
                mysqli_stmt_execute($stmt);
                $rK = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                if ($rK) {
                    $stmt = mysqli_prepare($koneksi, "UPDATE kelas SET wali_id = ? WHERE id = ?");
                    mysqli_stmt_bind_param($stmt, 'ii', $idWali, $rK['id']);
                    mysqli_stmt_execute($stmt);
                    $nWali++;
                }
            }
        }
    }

    d_log('Rombongan Belajar', $sumber, $nTambah, $nUbah, $nLewati, $file_nama);
    d_hasil(array(
        'jenis' => 'Kelas / Rombongan Belajar', 'file' => $file_nama,
        'impor' => $nTambah, 'perbarui' => $nUbah, 'lewati' => $nLewati,
        'tambahan' => ($nWali > 0 ? 'Sebanyak <b>' . $nWali . '</b> wali kelas dicocokkan dari nama PTK.' : ''),
        'detail' => $detail,
    ));
}

/* ============================================================
 * PROSES: MATA PELAJARAN
 * ============================================================ */
function d_sinkron_mapel(array $barisData, $perbarui, $sumber, $file_nama) {
    global $koneksi;
    $nTambah = 0; $nUbah = 0; $nLewati = 0;
    $detail = array(); $no = 0;

    foreach ($barisData as $baris) {
        $no++;
        $nama      = d_alias($baris, array('nama', 'mata pelajaran', 'nama mapel', 'mata_pelajaran_nama', 'nama_mata_pelajaran'));
        $kode      = d_alias($baris, array('kode', 'kode mapel', 'kode_mata_pelajaran'));
        $dapodikId = d_alias($baris, array('mata_pelajaran_id', 'mapel_id', 'uuid'));

        if ($nama === '') {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama mapel kosong.');
            continue;
        }

        /* Cocokkan mapel yang sudah ada (nama / kode / dapodik_id) */
        $ada = null;
        if ($dapodikId !== '') {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM siakad_mapel WHERE dapodik_id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $dapodikId);
            mysqli_stmt_execute($stmt);
            $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        }
        if (!$ada) {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM siakad_mapel WHERE LOWER(nama) = LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $nama);
            mysqli_stmt_execute($stmt);
            $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        }

        if ($ada) {
            if ($perbarui) {
                $stmt = mysqli_prepare($koneksi, "UPDATE siakad_mapel SET nama = ?" . ($kode !== '' ? ", kode = ?" : "") . ($dapodikId !== '' ? ", dapodik_id = ?" : "") . " WHERE id = ?");
                $param = array($nama); $tipe = 's';
                if ($kode !== '')       { $param[] = $kode;      $tipe .= 's'; }
                if ($dapodikId !== '')  { $param[] = $dapodikId; $tipe .= 's'; }
                $param[] = (int) $ada['id']; $tipe .= 'i';
                mysqli_stmt_bind_param($stmt, $tipe, ...$param);
                mysqli_stmt_execute($stmt);
                $nUbah++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Diperbarui', 'ket' => 'Kode ' . $ada['kode']);
            } else {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati', 'ket' => 'Mapel sudah ada (kode ' . $ada['kode'] . ').');
            }
        } else {
            list($idBaru, $baru) = d_pastikan_mapel($nama, $kode, $dapodikId);
            if ($idBaru > 0 && $baru) {
                $nTambah++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Impor', 'ket' => 'Mapel baru.');
            } else {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Dilewati', 'ket' => 'Gagal disimpan.');
            }
        }
    }

    d_log('Mata Pelajaran', $sumber, $nTambah, $nUbah, $nLewati, $file_nama);
    d_hasil(array(
        'jenis' => 'Mata Pelajaran', 'file' => $file_nama,
        'impor' => $nTambah, 'perbarui' => $nUbah, 'lewati' => $nLewati,
        'tambahan' => '', 'detail' => $detail,
    ));
}

/* ============================================================
 * PROSES: PEMBELAJARAN -> SIAKAD_PENUGASAN (beban mengajar)
 * ------------------------------------------------------------
 * Dapodik tidak menyimpan jam belajar per JP, jadi hasil
 * sinkron berupa penugasan guru-mapel-rombel. Jadwal per hari
 * digenerate di SIAKAD (Beban Mengajar -> Generate Jadwal).
 * ============================================================ */
function d_sinkron_pembelajaran(array $barisData, $perbarui, $ta_id, $sumber, $file_nama) {
    global $koneksi;
    $nTambah = 0; $nUbah = 0; $nLewati = 0;
    $detail = array(); $no = 0;

    foreach ($barisData as $baris) {
        $no++;
        $kelasNama = d_alias($baris, array('rombel', 'kelas', 'nama kelas', 'nama rombel', 'rombongan_belajar'));
        $mapelNama = d_alias($baris, array('mata pelajaran', 'mapel', 'nama mapel', 'mata_pelajaran'));
        $guruNama  = d_alias($baris, array('guru', 'ptk', 'nama guru', 'ptk_nama', 'pengampu'));
        $guruNip   = d_alias($baris, array('nip', 'niy', 'nip/niy'));
        $jp        = (int) d_alias($baris, array('jp', 'jam pelajaran', 'jp_mingguan', 'beban', 'beban_jp'));

        if ($mapelNama === '') {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom mata pelajaran kosong.');
            continue;
        }

        $guruId  = d_cari_guru_admin($guruNama, $guruNip);
        $kelasId = d_cari_kelas($kelasNama, $ta_id, true);
        $mapelId = 0;
        list($mapelId, $baru) = d_pastikan_mapel($mapelNama, '');

        if ($mapelId <= 0 || $kelasId <= 0 || $guruId <= 0) {
            $nLewati++;
            $ket = array();
            if ($mapelId <= 0) { $ket[] = 'mapel tidak terbaca'; }
            if ($kelasId <= 0) { $ket[] = 'kelas "' . $kelasNama . '" tidak ada'; }
            if ($guruId  <= 0) { $ket[] = 'guru "' . ($guruNama !== '' ? $guruNama : '-') . '" belum punya akun login'; }
            $detail[] = array('no' => $no, 'nama' => $mapelNama . ' - ' . $kelasNama, 'status' => 'Dilewati', 'ket' => ucfirst(implode(', ', $ket)) . '.');
            continue;
        }

        /* Cegah duplikat penugasan guru-mapel-kelas */
        $stmt = mysqli_prepare($koneksi,
            "SELECT id FROM siakad_penugasan WHERE tahun_ajaran_id = ? AND guru_id = ? AND mapel_id = ? AND kelas_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iiii', $ta_id, $guruId, $mapelId, $kelasId);
        mysqli_stmt_execute($stmt);
        $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($ada) {
            if ($perbarui && $jp > 0) {
                $stmt = mysqli_prepare($koneksi, "UPDATE siakad_penugasan SET jp_per_minggu = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, 'ii', $jp, $ada['id']);
                mysqli_stmt_execute($stmt);
                $nUbah++;
                $detail[] = array('no' => $no, 'nama' => $mapelNama . ' - ' . $kelasNama, 'status' => 'Diperbarui', 'ket' => 'JP ' . $jp . '/minggu');
            } else {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $mapelNama . ' - ' . $kelasNama, 'status' => 'Dilewati', 'ket' => 'Penugasan sudah ada.');
            }
        } else {
            $jpSimpan = ($jp > 0) ? $jp : 0;
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_penugasan (tahun_ajaran_id, guru_id, mapel_id, kelas_id, jp_per_minggu) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'iiiii', $ta_id, $guruId, $mapelId, $kelasId, $jpSimpan);
            mysqli_stmt_execute($ins);
            $nTambah++;
            $detail[] = array('no' => $no, 'nama' => $mapelNama . ' - ' . $kelasNama, 'status' => 'Impor', 'ket' => 'Guru pengampu tercatat.');
        }
    }

    d_log('Pembelajaran (Beban Mengajar)', $sumber, $nTambah, $nUbah, $nLewati, $file_nama);
    d_hasil(array(
        'jenis' => 'Pembelajaran (Beban Mengajar)', 'file' => $file_nama,
        'impor' => $nTambah, 'perbarui' => $nUbah, 'lewati' => $nLewati,
        'tambahan' => 'Jadwal per JP hari bisa digenerate di menu <b>Beban Mengajar</b> &amp; <b>Generate Jadwal Otomatis</b> (SIAKAD).',
        'detail' => $detail,
    ));
}

/* ============================================================
 * HELPER JADWAL PELAJARAN (hari, jam, slot JP)
 * ============================================================ */

/* Normalisasi jam "07:30", "7.30", "07:30:00" -> "07:30" */
function d_norm_jam($jam) {
    $jam = trim((string) $jam);
    if (preg_match('/^(\\d{1,2})[:.](\\d{2})/', $jam, $m)) { return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]); }
    return '';
}

/* Nama hari -> angka 1..7 (Senin..Minggu); terima "Senin", "Sen", 1-7, bahasa Inggris */
function d_parse_hari($teks) {
    $t = strtolower(trim((string) $teks));
    if ($t === '') { return 0; }
    if (preg_match('/^[1-7]$/', $t)) { return (int) $t; }
    $daftar = array(
        1 => array('senin', 'sen', 'monday', 'mon'),
        2 => array('selasa', 'sel', 'tuesday', 'tue'),
        3 => array('rabu', 'rab', 'wednesday', 'wed'),
        4 => array('kamis', 'kam', 'khamis', 'thursday', 'thu'),
        5 => array('jumat', 'jum', 'friday', 'fri'),
        6 => array('sabtu', 'sab', 'saturday', 'sat'),
        7 => array('minggu', 'min', 'ahad', 'sunday', 'sun'),
    );
    foreach ($daftar as $n => $sinonim) {
        foreach ($sinonim as $s) {
            if (strpos($t, $s) === 0) { return $n; }
        }
    }
    return 0;
}

/* Cari slot siakad_slot pada hari tsb dari jam mulai (ops. jam selesai).
   Kembalikan array(urutan, label) atau array(0,'') bila tidak ketemu. */
function d_cari_slot_jam($hari, $jamMulai, $jamSelesai) {
    global $koneksi;
    if ($hari <= 0 || $jamMulai === '') { return array(0, ''); }
    $stmt = mysqli_prepare($koneksi,
        "SELECT urutan, label, jam_mulai, jam_selesai FROM siakad_slot WHERE hari = ? AND aktif = 1 ORDER BY urutan");
    mysqli_stmt_bind_param($stmt, 'i', $hari);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $temu = array(0, '');
    while ($r = mysqli_fetch_assoc($res)) {
        $m = substr((string) $r['jam_mulai'], 0, 5);
        $s = substr((string) $r['jam_selesai'], 0, 5);
        if ($m === $jamMulai && ($jamSelesai === '' || $s === $jamSelesai)) {
            return array((int) $r['urutan'], (string) $r['label']);
        }
        if ($temu[0] === 0 && $m <= $jamMulai && $s > $jamMulai) {
            $temu = array((int) $r['urutan'], (string) $r['label']);
        }
    }
    return $temu;
}

/* Baca kolom jadwal dari satu baris (file ekspor / API) */
function d_baca_baris_jadwal($baris) {
    return array(
        'hari'        => d_parse_hari(d_alias($baris, array('hari', 'day', 'hari mengajar'))),
        'urutan'      => (int) d_alias($baris, array('jam_ke', 'urutan', 'jp_ke', 'slot', 'jam_pelajaran', 'jp')),
        'jam_mulai'   => d_norm_jam(d_alias($baris, array('jam_mulai', 'jam mulai', 'mulai', 'waktu_mulai', 'jam_from'))),
        'jam_selesai' => d_norm_jam(d_alias($baris, array('jam_selesai', 'jam selesai', 'selesai', 'waktu_selesai', 'jam_to'))),
        'kelas'       => trim((string) d_alias($baris, array('kelas', 'rombel', 'nama kelas', 'nama rombel', 'rombongan_belajar', 'kelas_str_in_induk'))),
        'mapel'       => trim((string) d_alias($baris, array('mapel', 'mata pelajaran', 'mata_pelajaran', 'nama mapel'))),
        'guru'        => trim((string) d_alias($baris, array('guru', 'ptk', 'nama guru', 'ptk_nama', 'pengampu'))),
        'nip'         => trim((string) d_alias($baris, array('nip', 'niy', 'nip/niy'))),
    );
}

/* ============================================================
 * PROSES: JADWAL PELAJARAN -> SIAKAD_JADWAL
 * ------------------------------------------------------------
 * Dipakai BILA Dapodik sekolah menyediakan data jadwal (hari &
 * jam/jam_ke). Slot dicocokkan ke konfigurasi "Jam & Slot" SIAKAD:
 *   - kolom jam_ke/urutan dipakai langsung bila ada;
 *   - bila tidak, jam_mulai (ops. jam_selesai) dipetakan ke slot
 *     siakad_slot pada hari yang sama.
 * Tulis hanya bila slot kelas kosong / perbarui dicentang; guru
 * yang sudah mengajar di slot lain DILEWATI (jadwal tetap 100%
 * bebas bentrok seperti hasil Generate Jadwal).
 * ============================================================ */
function d_sinkron_jadwal(array $barisData, $perbarui, $ta_id, $sumber, $file_nama) {
    global $koneksi;
    $nTambah = 0; $nUbah = 0; $nLewati = 0;
    $detail = array(); $no = 0;
    $namaHari = array(1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu');

    foreach ($barisData as $baris) {
        $no++;
        $b = d_baca_baris_jadwal($baris);
        $namaSingkat = trim($b['mapel'] . ' - ' . $b['kelas']);

        if ($b['mapel'] === '' || $b['kelas'] === '') {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => ($namaSingkat !== ' - ' ? $namaSingkat : '-'), 'status' => 'Dilewati',
                'ket' => 'Kolom kelas / mata pelajaran kosong.');
            continue;
        }
        if ($b['hari'] <= 0) {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati',
                'ket' => 'Kolom hari tidak terbaca (isi Senin..Minggu atau angka 1-7).');
            continue;
        }
        $urutan = $b['urutan'];
        $labelSlot = 'JP ' . $urutan;
        if ($urutan <= 0) {
            list($urutan, $labelSlot) = d_cari_slot_jam($b['hari'], $b['jam_mulai'], $b['jam_selesai']);
        }
        if ($urutan <= 0) {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati',
                'ket' => 'Jam pelajaran tidak terbaca: isi kolom jam_ke, atau jam_mulai/jam_selesai yang cocok dengan slot di menu Jam & Slot SIAKAD.');
            continue;
        }

        $kelasId = d_cari_kelas($b['kelas'], $ta_id, true);
        list($mapelId, $x) = d_pastikan_mapel($b['mapel'], '');
        $guruId = d_cari_guru_admin($b['guru'], $b['nip']);
        if ($kelasId <= 0 || $mapelId <= 0 || $guruId <= 0) {
            $nLewati++;
            $ket = array();
            if ($kelasId <= 0) { $ket[] = 'kelas "' . $b['kelas'] . '" tidak ada'; }
            if ($mapelId <= 0) { $ket[] = 'mapel tidak terbaca'; }
            if ($guruId <= 0)  { $ket[] = 'guru "' . ($b['guru'] !== '' ? $b['guru'] : '-') . '" belum punya akun login'; }
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati', 'ket' => ucfirst(implode(', ', $ket)) . '.');
            continue;
        }

        /* Anti bentrok: guru sudah mengajar di slot lain? */
        $stmt = mysqli_prepare($koneksi,
            "SELECT k.nama FROM siakad_jadwal j JOIN kelas k ON k.id = j.kelas_id
             WHERE j.guru_id = ? AND j.hari = ? AND j.urutan = ? AND j.kelas_id <> ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iiii', $guruId, $b['hari'], $urutan, $kelasId);
        mysqli_stmt_execute($stmt);
        $bentrok = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($bentrok) {
            $nLewati++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati',
                'ket' => 'Guru sudah mengajar di ' . $bentrok['nama'] . ' pada ' . $namaHari[$b['hari']] . ' ' . $labelSlot . ' (anti bentrok).');
            continue;
        }

        /* Slot kelas: sudah ada? */
        $stmt = mysqli_prepare($koneksi,
            "SELECT * FROM siakad_jadwal WHERE kelas_id = ? AND hari = ? AND urutan = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iii', $kelasId, $b['hari'], $urutan);
        mysqli_stmt_execute($stmt);
        $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($ada) {
            if ((int) $ada['mapel_id'] === $mapelId && (int) $ada['guru_id'] === $guruId) {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati',
                    'ket' => $namaHari[$b['hari']] . ' ' . $labelSlot . ': sudah sesuai.');
            } elseif ($perbarui) {
                $stmt = mysqli_prepare($koneksi,
                    "UPDATE siakad_jadwal SET mapel_id = ?, guru_id = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmt, 'iii', $mapelId, $guruId, $ada['id']);
                mysqli_stmt_execute($stmt);
                $nUbah++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Diperbarui',
                    'ket' => $namaHari[$b['hari']] . ' ' . $labelSlot . ' ditimpa isi barunya.');
            } else {
                $nLewati++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati',
                    'ket' => $namaHari[$b['hari']] . ' ' . $labelSlot . ' sudah terisi mapel lain - centang Perbarui bila ingin menimpa.');
            }
        } else {
            $ins = mysqli_prepare($koneksi,
                "INSERT INTO siakad_jadwal (tahun_ajaran_id, kelas_id, hari, urutan, mapel_id, guru_id) VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($ins, 'iiiiii', $ta_id, $kelasId, $b['hari'], $urutan, $mapelId, $guruId);
            mysqli_stmt_execute($ins);
            $nTambah++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Impor',
                'ket' => $namaHari[$b['hari']] . ' ' . $labelSlot . ' ditambahkan.');
        }
    }

    d_log('Jadwal Pelajaran', $sumber, $nTambah, $nUbah, $nLewati, $file_nama);
    d_hasil(array(
        'jenis' => 'Jadwal Pelajaran', 'file' => $file_nama,
        'impor' => $nTambah, 'perbarui' => $nUbah, 'lewati' => $nLewati,
        'tambahan' => 'Slot dipetakan dari konfigurasi <b>Jam &amp; Slot</b> SIAKAD (jam_ke / jam mulai). Ruangan tidak diubah; bisa diatur di menu Jadwal SIAKAD.',
        'detail' => $detail,
    ));
}

/* ============================================================
 * CEK KESESUAIAN DATA DENGAN DAPODIK (BACA SAJA)
 * ------------------------------------------------------------
 * Menjawab "apakah data di aplikasi sudah sesuai dengan Dapodik?"
 * baris Dapodik dicocokkan ke data aplikasi TANPA menulis.
 * ============================================================ */
function d_banding_selesai($judul, $sumberNama, $cocok, $beda, $baru, $hilang, $detail, $catatan = '') {
    $_SESSION['dapodik_banding'] = array(
        'judul' => $judul, 'sumber' => $sumberNama,
        'cocok' => $cocok, 'beda' => $beda, 'baru' => $baru, 'hilang' => $hilang,
        'detail' => $detail, 'catatan' => $catatan,
    );
    header('Location: dapodik.php#tab-cek'); exit;
}

/* Batasi tabel hasil agar halaman tetap ringan */
function d_banding_detail(array $detail) {
    if (count($detail) > 400) {
        return array(array_slice($detail, 0, 400), true);
    }
    return array($detail, false);
}

function d_banding_warga(array $barisData, $target, $ta_id, $sumberNama) {
    global $koneksi;
    $cocok = 0; $beda = 0; $baru = 0; $no = 0;
    $detail = array(); $match = array();

    foreach ($barisData as $baris) {
        $no++;
        $nama      = d_alias($baris, array('nama', 'peserta_didik_nama', 'nama peserta didik', 'nama_lengkap', 'ptk_nama', 'nama ptk', 'name'));
        $identitas = d_alias($baris, array('nisn', 'nip', 'nis', 'niy', 'niptk', 'nip/niy', 'identitas'));
        $dapodikId = d_alias($baris, array('peserta_didik_id', 'ptk_id', 'ptk_induk', 'uuid'));
        $jk        = d_jk(d_alias($baris, array('jenis_kelamin', 'jenis kelamin', 'jk', 'gender', 'lp')));
        $kelasNama = d_alias($baris, array('rombel', 'kelas', 'nama kelas', 'nama rombel', 'kelas_str_in_induk', 'rombongan_belajar'));
        $jabatan   = d_alias($baris, array('jabatan', 'jenis_ptk', 'jenis ptk', 'mapel', 'mata pelajaran diampu', 'status_kepegawaian'));

        if ($nama === '') {
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama kosong.');
            continue;
        }
        $existing = d_cari_user($dapodikId, $identitas);
        if (!$existing) {
            $baru++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Baru',
                'ket' => 'Belum ada di aplikasi - akan DITAMBAHKAN saat sinkron.');
            continue;
        }
        $match[(int) $existing['id']] = true;

        $diff = array();
        if (strcasecmp(trim((string) $existing['nama']), $nama) !== 0) {
            $diff[] = 'nama "' . $existing['nama'] . '" &rarr; "' . $nama . '"';
        }
        if ($jk !== '' && (string) $existing['jenis_kelamin'] !== $jk) {
            $diff[] = 'jenis kelamin "' . $existing['jenis_kelamin'] . '" &rarr; "' . $jk . '"';
        }
        if ($target === 'Siswa') {
            $kelasDapodik = d_cari_kelas($kelasNama, $ta_id, false);
            if ($kelasDapodik > 0 && (int) $existing['kelas_id'] !== $kelasDapodik) {
                $namaLama = '';
                if ((int) $existing['kelas_id'] > 0) {
                    $stmt = mysqli_prepare($koneksi, "SELECT nama FROM kelas WHERE id = ? LIMIT 1");
                    mysqli_stmt_bind_param($stmt, 'i', $existing['kelas_id']);
                    mysqli_stmt_execute($stmt);
                    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                    if ($r) { $namaLama = $r['nama']; }
                }
                $diff[] = 'kelas "' . ($namaLama !== '' ? $namaLama : '-') . '" &rarr; "' . $kelasNama . '"';
            }
        } else {
            $jenisDapodik = d_jenis_ptk($jabatan);
            if ($jenisDapodik !== '' && (string) $existing['jenis'] !== $jenisDapodik) {
                $diff[] = 'jenis "' . $existing['jenis'] . '" &rarr; "' . $jenisDapodik . '"';
            }
        }
        if ($dapodikId !== '' && (string) $existing['dapodik_id'] !== $dapodikId) {
            $diff[] = 'belum terhubung UUID Dapodik (diisi otomatis saat sinkron)';
        }

        if (count($diff) > 0) {
            $beda++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Beda', 'ket' => implode('; ', $diff) . '.');
        } else {
            $cocok++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Sesuai', 'ket' => 'Data sama.');
        }
    }

    /* Yang hanya ada di aplikasi (tidak dikirim Dapodik) */
    $hilang = 0; $contoh = 0; $totalLokal = 0;
    $jenisSql = ($target === 'Siswa') ? "jenis = 'Siswa'" : "jenis IN ('Guru','Staf')";
    $res = mysqli_query($koneksi,
        "SELECT id, nama, identitas FROM users WHERE $jenisSql AND status_aktif = 'aktif' ORDER BY nama");
    while ($r = mysqli_fetch_assoc($res)) {
        $totalLokal++;
        if (isset($match[(int) $r['id']])) { continue; }
        $hilang++;
        if ($contoh < 15) {
            $contoh++;
            $detail[] = array('no' => $contoh, 'nama' => $r['nama'], 'status' => 'Tidak Ada di Dapodik',
                'ket' => 'Hanya ada di aplikasi' . ($r['identitas'] !== null && $r['identitas'] !== '' ? ' (' . $r['identitas'] . ')' : '') . ' - tidak diubah.');
        }
    }
    list($detail, $terpotong) = d_banding_detail($detail);
    $catatan = 'Data aplikasi: <b>' . $totalLokal . '</b> ' . strtolower($target === 'Siswa' ? 'siswa' : 'guru/staf') . ' aktif; <b>' . $hilang . '</b> di antaranya tidak ada pada data Dapodik yang dicek (tidak dihapus/diubah).'
        . ($terpotong ? ' Tabel menampilkan 400 baris pertama.' : '');
    d_banding_selesai(($target === 'Siswa') ? 'Siswa (Peserta Didik)' : 'Guru & Staf (PTK)', $sumberNama, $cocok, $beda, $baru, $hilang, $detail, $catatan);
}

function d_banding_kelas(array $barisData, $ta_id, $sumberNama) {
    global $koneksi;
    $cocok = 0; $beda = 0; $baru = 0; $no = 0;
    $detail = array(); $match = array();

    foreach ($barisData as $baris) {
        $no++;
        $nama      = d_alias($baris, array('nama', 'rombel', 'nama kelas', 'nama rombel', 'kelas_str_in_induk', 'rombongan_belajar', 'kelas'));
        $tingkat   = d_tingkat(d_alias($baris, array('tingkat', 'tingkat_pendidikan', 'tingkat pendidikan')));
        $dapodikId = d_alias($baris, array('rombongan_belajar_id', 'rombel_id', 'uuid'));
        $waliNama  = d_alias($baris, array('ptk_nama', 'wali kelas', 'walikelas', 'nama wali', 'wali_kelas'));

        if ($nama === '') {
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama kelas kosong.');
            continue;
        }

        $ada = null;
        if ($dapodikId !== '') {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM kelas WHERE tahun_ajaran_id = ? AND dapodik_id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'is', $ta_id, $dapodikId);
            mysqli_stmt_execute($stmt);
            $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        }
        if (!$ada) {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM kelas WHERE tahun_ajaran_id = ? AND LOWER(nama) = LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'is', $ta_id, $nama);
            mysqli_stmt_execute($stmt);
            $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        }

        if (!$ada) {
            $baru++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Baru',
                'ket' => 'Kelas belum ada di aplikasi - akan DIBUAT saat sinkron.');
            continue;
        }
        $match[(int) $ada['id']] = true;

        if ($tingkat === '') { $tingkat = '10'; }
        $diff = array();
        $tingkatLokal = ($ada['tingkat'] !== null && $ada['tingkat'] !== '') ? (string) $ada['tingkat'] : '10';
        if ($tingkatLokal !== $tingkat) { $diff[] = 'tingkat ' . $tingkatLokal . ' &rarr; ' . $tingkat; }
        if ($dapodikId !== '' && (string) $ada['dapodik_id'] !== $dapodikId) { $diff[] = 'belum terhubung UUID Dapodik'; }
        if ($waliNama !== '') {
            $idWali = d_cari_guru_admin($waliNama);
            if ($idWali > 0 && (int) $ada['wali_id'] !== $idWali) {
                $diff[] = 'wali kelas berbeda (data Dapodik: ' . $waliNama . ')';
            } elseif ($idWali === 0 && (int) $ada['wali_id'] === 0) {
                $diff[] = 'wali kelas "' . $waliNama . '" belum punya akun login (sinkron PTK dulu)';
            }
        }

        if (count($diff) > 0) {
            $beda++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Beda', 'ket' => implode('; ', $diff) . '.');
        } else {
            $cocok++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Sesuai', 'ket' => 'Data sama.');
        }
    }

    $hilang = 0; $contoh = 0; $totalLokal = 0;
    $res = mysqli_query($koneksi, "SELECT id, nama FROM kelas WHERE tahun_ajaran_id = " . $ta_id . " ORDER BY nama");
    while ($r = mysqli_fetch_assoc($res)) {
        $totalLokal++;
        if (isset($match[(int) $r['id']])) { continue; }
        $hilang++;
        if ($contoh < 15) {
            $contoh++;
            $detail[] = array('no' => $contoh, 'nama' => $r['nama'], 'status' => 'Tidak Ada di Dapodik',
                'ket' => 'Hanya ada di aplikasi - tidak diubah.');
        }
    }
    list($detail, $terpotong) = d_banding_detail($detail);
    $catatan = 'Kelas tahun ajaran aktif di aplikasi: <b>' . $totalLokal . '</b>; <b>' . $hilang . '</b> tidak ada pada data Dapodik yang dicek (tidak dihapus/diubah).'
        . ($terpotong ? ' Tabel menampilkan 400 baris pertama.' : '');
    d_banding_selesai('Kelas / Rombongan Belajar', $sumberNama, $cocok, $beda, $baru, $hilang, $detail, $catatan);
}

function d_banding_mapel(array $barisData, $sumberNama) {
    global $koneksi;
    $cocok = 0; $beda = 0; $baru = 0; $no = 0;
    $detail = array(); $match = array();

    foreach ($barisData as $baris) {
        $no++;
        $nama      = d_alias($baris, array('nama', 'mata pelajaran', 'nama mapel', 'mata_pelajaran_nama', 'nama_mata_pelajaran'));
        $kode      = d_alias($baris, array('kode', 'kode mapel', 'kode_mata_pelajaran'));
        $dapodikId = d_alias($baris, array('mata_pelajaran_id', 'mapel_id', 'uuid'));

        if ($nama === '') {
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom nama mapel kosong.');
            continue;
        }

        $ada = null;
        if ($dapodikId !== '') {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM siakad_mapel WHERE dapodik_id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $dapodikId);
            mysqli_stmt_execute($stmt);
            $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        }
        if (!$ada) {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM siakad_mapel WHERE LOWER(nama) = LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($stmt, 's', $nama);
            mysqli_stmt_execute($stmt);
            $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        }

        if (!$ada) {
            $baru++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Baru',
                'ket' => 'Mapel belum ada di aplikasi - akan DIBUAT saat sinkron.');
            continue;
        }
        $match[(int) $ada['id']] = true;

        $diff = array();
        if (strcasecmp(trim((string) $ada['nama']), $nama) !== 0) {
            $diff[] = 'nama "' . $ada['nama'] . '" &rarr; "' . $nama . '"';
        }
        if ($kode !== '' && (string) $ada['kode'] !== $kode) {
            $diff[] = 'kode "' . $ada['kode'] . '" &rarr; "' . $kode . '"';
        }
        if ($dapodikId !== '' && (string) $ada['dapodik_id'] !== $dapodikId) { $diff[] = 'belum terhubung UUID Dapodik'; }

        if (count($diff) > 0) {
            $beda++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Beda', 'ket' => implode('; ', $diff) . '.');
        } else {
            $cocok++;
            $detail[] = array('no' => $no, 'nama' => $nama, 'status' => 'Sesuai', 'ket' => 'Data sama.');
        }
    }

    $hilang = 0; $contoh = 0; $totalLokal = 0;
    $res = mysqli_query($koneksi, "SELECT id, nama FROM siakad_mapel ORDER BY nama");
    while ($r = mysqli_fetch_assoc($res)) {
        $totalLokal++;
        if (isset($match[(int) $r['id']])) { continue; }
        $hilang++;
        if ($contoh < 15) {
            $contoh++;
            $detail[] = array('no' => $contoh, 'nama' => $r['nama'], 'status' => 'Tidak Ada di Dapodik',
                'ket' => 'Hanya ada di aplikasi - tidak diubah.');
        }
    }
    list($detail, $terpotong) = d_banding_detail($detail);
    $catatan = 'Mapel di aplikasi: <b>' . $totalLokal . '</b>; <b>' . $hilang . '</b> tidak ada pada data Dapodik yang dicek (tidak dihapus/diubah).'
        . ($terpotong ? ' Tabel menampilkan 400 baris pertama.' : '');
    d_banding_selesai('Mata Pelajaran', $sumberNama, $cocok, $beda, $baru, $hilang, $detail, $catatan);
}

function d_banding_pembelajaran(array $barisData, $ta_id, $sumberNama) {
    global $koneksi;
    $cocok = 0; $beda = 0; $baru = 0; $no = 0;
    $detail = array(); $match = array();

    foreach ($barisData as $baris) {
        $no++;
        $kelasNama = d_alias($baris, array('rombel', 'kelas', 'nama kelas', 'nama rombel', 'rombongan_belajar'));
        $mapelNama = d_alias($baris, array('mata pelajaran', 'mapel', 'nama mapel', 'mata_pelajaran'));
        $guruNama  = d_alias($baris, array('guru', 'ptk', 'nama guru', 'ptk_nama', 'pengampu'));
        $guruNip   = d_alias($baris, array('nip', 'niy', 'nip/niy'));
        $jp        = (int) d_alias($baris, array('jp', 'jam pelajaran', 'jp_mingguan', 'beban', 'beban_jp'));
        $namaSingkat = trim($mapelNama . ' - ' . $kelasNama);

        if ($mapelNama === '') {
            $detail[] = array('no' => $no, 'nama' => '-', 'status' => 'Dilewati', 'ket' => 'Kolom mata pelajaran kosong.');
            continue;
        }

        $guruId  = d_cari_guru_admin($guruNama, $guruNip);
        $kelasId = d_cari_kelas($kelasNama, $ta_id, false);
        $mapelId = d_cari_mapel($mapelNama);

        if ($guruId <= 0) {
            $beda++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Beda',
                'ket' => 'Guru "' . ($guruNama !== '' ? $guruNama : '-') . '" belum punya akun login - baris ini akan DILEWATI saat sinkron (sinkron PTK dulu).');
            continue;
        }
        if ($kelasId <= 0 || $mapelId <= 0) {
            $baru++;
            $ket = ($kelasId <= 0 ? 'kelas "' . $kelasNama . '"' : 'mapel "' . $mapelNama . '"') . ' akan DIBUAT saat sinkron.';
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Baru', 'ket' => $ket);
            continue;
        }

        $kunci = $guruId . '-' . $mapelId . '-' . $kelasId;
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, jp_per_minggu FROM siakad_penugasan WHERE tahun_ajaran_id = ? AND guru_id = ? AND mapel_id = ? AND kelas_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iiii', $ta_id, $guruId, $mapelId, $kelasId);
        mysqli_stmt_execute($stmt);
        $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($ada) {
            $match[$kunci] = true;
            if ($jp > 0 && (int) $ada['jp_per_minggu'] !== $jp) {
                $beda++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Beda',
                    'ket' => 'JP per minggu ' . (int) $ada['jp_per_minggu'] . ' &rarr; ' . $jp . '.');
            } else {
                $cocok++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Sesuai', 'ket' => 'Penugasan sama.');
            }
        } else {
            $baru++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Baru',
                'ket' => 'Penugasan belum ada di aplikasi - akan DITAMBAHKAN saat sinkron.');
        }
    }

    $hilang = 0; $contoh = 0; $totalLokal = 0;
    $res = mysqli_query($koneksi,
        "SELECT sp.id, ad.nama AS guru, mp.nama AS mapel, k.nama AS kelas
         FROM siakad_penugasan sp
         LEFT JOIN admins ad ON ad.id = sp.guru_id
         LEFT JOIN siakad_mapel mp ON mp.id = sp.mapel_id
         LEFT JOIN kelas k ON k.id = sp.kelas_id
         WHERE sp.tahun_ajaran_id = " . $ta_id);
    while ($r = mysqli_fetch_assoc($res)) {
        $totalLokal++;
        $kunci = '';
        /* cocokkan kembali lewat pencarian agar konsisten dengan di atas */
        $gId = d_cari_guru_admin((string) $r['guru']);
        $mId = d_cari_mapel((string) $r['mapel']);
        $kId = d_cari_kelas((string) $r['kelas'], $ta_id, false);
        $kunci = $gId . '-' . $mId . '-' . $kId;
        if (isset($match[$kunci])) { continue; }
        $hilang++;
        if ($contoh < 15) {
            $contoh++;
            $detail[] = array('no' => $contoh, 'nama' => $r['mapel'] . ' - ' . $r['kelas'], 'status' => 'Tidak Ada di Dapodik',
                'ket' => 'Penugasan ' . $r['guru'] . ' hanya ada di aplikasi - tidak diubah.');
        }
    }
    list($detail, $terpotong) = d_banding_detail($detail);
    $catatan = 'Beban mengajar di aplikasi: <b>' . $totalLokal . '</b> penugasan; <b>' . $hilang . '</b> tidak ada pada data Dapodik yang dicek (tidak dihapus/diubah).'
        . ($terpotong ? ' Tabel menampilkan 400 baris pertama.' : '');
    d_banding_selesai('Pembelajaran (Beban Mengajar)', $sumberNama, $cocok, $beda, $baru, $hilang, $detail, $catatan);
}

function d_banding_jadwal(array $barisData, $ta_id, $sumberNama) {
    global $koneksi;
    $cocok = 0; $beda = 0; $baru = 0; $no = 0;
    $detail = array(); $match = array();
    $namaHari = array(1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu');

    foreach ($barisData as $baris) {
        $no++;
        $b = d_baca_baris_jadwal($baris);
        $namaSingkat = trim($b['mapel'] . ' - ' . $b['kelas']);

        if ($b['mapel'] === '' || $b['kelas'] === '') {
            $detail[] = array('no' => $no, 'nama' => ($namaSingkat !== ' - ' ? $namaSingkat : '-'), 'status' => 'Dilewati', 'ket' => 'Kolom kelas / mata pelajaran kosong.');
            continue;
        }
        if ($b['hari'] <= 0) {
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati', 'ket' => 'Kolom hari tidak terbaca.');
            continue;
        }
        $urutan = $b['urutan'];
        $labelSlot = 'JP ' . $urutan;
        if ($urutan <= 0) {
            list($urutan, $labelSlot) = d_cari_slot_jam($b['hari'], $b['jam_mulai'], $b['jam_selesai']);
        }
        if ($urutan <= 0) {
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Dilewati',
                'ket' => 'Jam / jam_ke tidak terbaca - tidak bisa dicocokkan ke slot Jam & Slot SIAKAD.');
            continue;
        }
        $slotNama = $namaHari[$b['hari']] . ' ' . $labelSlot;

        $kelasId = d_cari_kelas($b['kelas'], $ta_id, false);
        $mapelId = d_cari_mapel($b['mapel']);
        $guruId  = d_cari_guru_admin($b['guru'], $b['nip']);
        if ($kelasId <= 0 || $mapelId <= 0 || $guruId <= 0) {
            $ket = array();
            if ($kelasId <= 0) { $ket[] = 'kelas "' . $b['kelas'] . '" belum ada (dibuat saat sinkron)'; }
            if ($mapelId <= 0) { $ket[] = 'mapel "' . $b['mapel'] . '" belum ada (dibuat saat sinkron)'; }
            if ($guruId <= 0)  { $ket[] = 'guru "' . ($b['guru'] !== '' ? $b['guru'] : '-') . '" belum punya akun (baris dilewati saat sinkron)'; }
            $beda++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Beda', 'ket' => ucfirst(implode('; ', $ket)) . '.');
            continue;
        }

        $kunci = $kelasId . '-' . $b['hari'] . '-' . $urutan;
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, mapel_id, guru_id FROM siakad_jadwal WHERE kelas_id = ? AND hari = ? AND urutan = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iii', $kelasId, $b['hari'], $urutan);
        mysqli_stmt_execute($stmt);
        $ada = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($ada) {
            $match[$kunci] = true;
            if ((int) $ada['mapel_id'] === $mapelId && (int) $ada['guru_id'] === $guruId) {
                $cocok++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Sesuai', 'ket' => $slotNama . ': sama.');
            } else {
                $beda++;
                $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Beda',
                    'ket' => $slotNama . ': mapel/guru berbeda - akan ditimpa bila "Perbarui" dicentang saat sinkron.');
            }
        } else {
            $baru++;
            $detail[] = array('no' => $no, 'nama' => $namaSingkat, 'status' => 'Baru',
                'ket' => $slotNama . ' kosong di aplikasi - akan DIISI saat sinkron.');
        }
    }

    $hilang = 0; $contoh = 0; $totalLokal = 0;
    $res = mysqli_query($koneksi,
        "SELECT j.hari, j.urutan, k.nama AS kelas, mp.nama AS mapel
         FROM siakad_jadwal j
         LEFT JOIN kelas k ON k.id = j.kelas_id
         LEFT JOIN siakad_mapel mp ON mp.id = j.mapel_id
         WHERE j.tahun_ajaran_id = " . $ta_id);
    while ($r = mysqli_fetch_assoc($res)) {
        $totalLokal++;
        /* kunci dari sisi lokal (tanpa pencarian ulang: id sudah benar) */
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM kelas WHERE nama = ? AND tahun_ajaran_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'si', $r['kelas'], $ta_id);
        mysqli_stmt_execute($stmt);
        $rK = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        $kunci = ($rK ? (int) $rK['id'] : 0) . '-' . (int) $r['hari'] . '-' . (int) $r['urutan'];
        if (isset($match[$kunci])) { continue; }
        $hilang++;
        if ($contoh < 15) {
            $contoh++;
            $detail[] = array('no' => $contoh, 'nama' => $r['mapel'] . ' - ' . $r['kelas'], 'status' => 'Tidak Ada di Dapodik',
                'ket' => 'Slot ' . (isset($namaHari[(int) $r['hari']]) ? $namaHari[(int) $r['hari']] : $r['hari']) . ' JP ' . $r['urutan'] . ' hanya ada di aplikasi - tidak diubah.');
        }
    }
    list($detail, $terpotong) = d_banding_detail($detail);
    $catatan = 'Jadwal di aplikasi: <b>' . $totalLokal . '</b> slot; <b>' . $hilang . '</b> slot tidak ada pada data Dapodik yang dicek (tidak dihapus/diubah).'
        . ($terpotong ? ' Tabel menampilkan 400 baris pertama.' : '');
    d_banding_selesai('Jadwal Pelajaran', $sumberNama, $cocok, $beda, $baru, $hilang, $detail, $catatan);
}

/* ============================================================
 * AMBIL DATA VIA API SERVER DAPODIK (opsional, LAN sekolah)
 * ------------------------------------------------------------
 * Aplikasi Dapodik menjalankan web service lokal. Jalur endpoint
 * dapat disesuaikan di panel pengaturan (default pola umum
 * Dapodik versi 2023+). Jawaban JSON diambil dari kunci
 * 'data' / 'rows' / 'list', atau langsung array.
 * ============================================================ */
function d_api_ambil($url, $endpoint, $token, &$pesan_gagal = null) {
    $urlFull = rtrim($url, '/') . '/' . ltrim($endpoint, '/');
    if (!function_exists('curl_init')) {
        $pesan_gagal = 'Ekstensi PHP cURL tidak aktif. Gunakan cara Impor File (ekspor Excel dari Dapodik).';
        return null;
    }
    $ch = curl_init($urlFull);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER     => array(
            'Accept: application/json',
            ($token !== '' ? 'Authorization: Bearer ' . $token : 'X-Dapodik-Client: portal-sekolah'),
        ),
    ));
    $jawaban = curl_exec($ch);
    $kode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($jawaban === false) {
        $pesan_gagal = 'Tidak dapat menghubungi server Dapodik (' . $err . '). Pastikan komputer sekolah menjalankan aplikasi Dapodik dan URL/IP benar.';
        return null;
    }
    if ($kode !== 200) {
        $pesan_gagal = 'Server Dapodik menjawab HTTP ' . $kode . '. Periksa token/kredensial atau jalur endpoint di pengaturan.';
        return null;
    }

    $json = json_decode($jawaban, true);
    if ($json === null) {
        $pesan_gagal = 'Jawaban server bukan JSON valid (mungkin halaman login). Cek jalur endpoint & autentikasi.';
        return null;
    }
    if (isset($json['data']) && is_array($json['data']))     { return $json['data']; }
    if (isset($json['rows']) && is_array($json['rows']))     { return $json['rows']; }
    if (isset($json['list']) && is_array($json['list']))     { return $json['list']; }
    if (is_array($json) && isset($json[0]))                  { return $json; }

    /* JSON object tunggal atau kunci tak dikenal -> bungkus */
    if (is_array($json) && count($json) > 0) {
        $hasil = array();
        foreach ($json as $k => $v) {
            if (is_array($v)) {
                foreach ($v as $row) { if (is_array($row)) { $hasil[] = $row; } }
            }
        }
        if (count($hasil) > 0) { return $hasil; }
    }
    $pesan_gagal = 'Format JSON tidak dikenali untuk sinkronisasi otomatis.';
    return null;
}

/* Normalisasi kunci array API (jadi lowercase) */
function d_norm_api_rows(array $rows) {
    $hasil = array();
    foreach ($rows as $row) {
        if (!is_array($row)) { continue; }
        $bersih = array();
        foreach ($row as $k => $v) {
            $bersih[strtolower(trim(str_replace(' ', '_', (string) $k)))] = is_scalar($v) ? trim((string) $v) : '';
        }
        if (count($bersih) > 0) { $hasil[] = $bersih; }
    }
    return $hasil;
}

/* ============================================================
 * TEMPLATE CSV PER JENIS DATA (?template=...)
 * ============================================================ */
if (isset($_GET['template'])) {
    $tpl = (string) $_GET['template'];
    $templates = array(
        'peserta_didik' => array('peserta_didik.csv', array('nama', 'nisn', 'nis', 'jenis_kelamin', 'kelas', 'tingkat', 'no_hp'),
            array(array('Budi Santoso', '0091234501', '1234', 'L', 'X RPL 1', '10', '081234567001'),
                  array('Siti Nurhaliza', '0091234502', '1235', 'P', 'X RPL 1', '10', '081234567002'))),
        'ptk' => array('ptk.csv', array('nama', 'nip', 'jenis_ptk', 'mapel', 'jenis_kelamin', 'no_hp'),
            array(array('Ahmad Fauzi, S.Kom', '198001012005011001', 'Guru Mata Pelajaran', 'Pemrograman Berorientasi Objek', 'L', '081234568001'),
                  array('Joko Susilo', '199004052015031003', 'Tenaga Administrasi', '', 'L', '081234569001'))),
        'kelas' => array('rombongan_belajar.csv', array('nama', 'tingkat', 'ptk_nama'),
            array(array('X RPL 1', '10', 'Ahmad Fauzi, S.Kom'),
                  array('XI TKJ 1', '11', ''))),
        'mapel' => array('mata_pelajaran.csv', array('kode', 'nama'),
            array(array('MAT', 'Matematika'), array('PBO', 'Pemrograman Berorientasi Objek'))),
        'pembelajaran' => array('pembelajaran.csv', array('rombel', 'mata pelajaran', 'guru', 'nip', 'jp'),
            array(array('X RPL 1', 'Matematika', 'Dewi Lestari, S.Pd', '198503152008012002', '4'),
                  array('X RPL 1', 'Pemrograman Berorientasi Objek', 'Ahmad Fauzi, S.Kom', '198001012005011001', '4'))),
        'jadwal' => array('jadwal.csv', array('hari', 'jam_mulai', 'jam_selesai', 'kelas', 'mapel', 'guru', 'nip'),
            array(array('Senin', '07:30', '08:15', 'X RPL 1', 'Matematika', 'Dewi Lestari, S.Pd', '198503152008012002'),
                  array('Senin', '08:15', '09:00', 'X RPL 1', 'Bahasa Indonesia', 'Siti Aminah, S.Pd', '198502102010012002'))),
    );
    if (!isset($templates[$tpl])) { header('Location: dapodik.php'); exit; }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="template_dapodik_' . $templates[$tpl][0] . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $templates[$tpl][1], ',', '"', '\\');
    foreach ($templates[$tpl][2] as $baris) { fputcsv($out, $baris, ',', '"', '\\'); }
    fclose($out);
    exit;
}

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Simpan mode sumber data ---------- */
    if ($aksi === 'mode') {
        $mode = (isset($_POST['mode']) && $_POST['mode'] === 'dapodik') ? 'dapodik' : 'manual';
        simpan_setting('sumber_data', $mode);
        flash_ok($mode === 'dapodik'
            ? 'Mode sumber data diubah ke <b>SINKRON DAPODIK</b>. Semua aplikasi menampilkan banner bahwa data induk dikelola lewat sinkronisasi Dapodik.'
            : 'Mode sumber data kembali ke <b>MANUAL (sistem saat ini)</b>. Data dikelola langsung dari aplikasi.');
        header('Location: dapodik.php'); exit;
    }

    /* ---------- Simpan pengaturan koneksi API ---------- */
    if ($aksi === 'simpan_api') {
        $url = isset($_POST['url']) ? rtrim(trim((string) $_POST['url']), '/') : '';
        $token = isset($_POST['token']) ? trim((string) $_POST['token']) : '';
        $npsn = isset($_POST['npsn']) ? trim((string) $_POST['npsn']) : '';
        $eps = array(
            'dapodik_ep_pd'     => isset($_POST['ep_pd']) ? trim((string) $_POST['ep_pd']) : '/api/PesertaDidik',
            'dapodik_ep_ptk'    => isset($_POST['ep_ptk']) ? trim((string) $_POST['ep_ptk']) : '/api/PtKaryawan',
            'dapodik_ep_rombel' => isset($_POST['ep_rombel']) ? trim((string) $_POST['ep_rombel']) : '/api/RombonganBelajar',
            'dapodik_ep_mapel'  => isset($_POST['ep_mapel']) ? trim((string) $_POST['ep_mapel']) : '/api/MataPelajaran',
            'dapodik_ep_pb'     => isset($_POST['ep_pb']) ? trim((string) $_POST['ep_pb']) : '/api/Pembelajaran',
            'dapodik_ep_jadwal' => isset($_POST['ep_jadwal']) ? trim((string) $_POST['ep_jadwal']) : '/api/JadwalMengajar',
        );
        simpan_setting('dapodik_url', $url);
        simpan_setting('dapodik_token', $token);
        simpan_setting('dapodik_npsn', $npsn);
        foreach ($eps as $k => $v) { simpan_setting($k, $v); }
        flash_ok('Pengaturan koneksi server Dapodik tersimpan.');
        header('Location: dapodik.php#tab-api'); exit;
    }

    /* ---------- Uji koneksi API server Dapodik ---------- */
    if ($aksi === 'uji') {
        $url = get_setting('dapodik_url', '');
        $token = get_setting('dapodik_token', '');
        if ($url === '') {
            flash_err('URL server Dapodik belum diisi.');
            header('Location: dapodik.php#tab-api'); exit;
        }
        if (!function_exists('curl_init')) {
            flash_err('Ekstensi PHP cURL tidak aktif di server ini. Gunakan cara Impor File (ekspor Excel dari Dapodik), atau aktifkan ekstensi cURL di pengaturan PHP (XAMPP: aktifkan extension=curl di php.ini).');
            header('Location: dapodik.php#tab-api'); exit;
        }
        $pesan = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => array('Accept: application/json', ($token !== '' ? 'Authorization: Bearer ' . $token : '')),
        ));
        $jawaban = curl_exec($ch);
        $kode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($jawaban === false) {
            flash_err('GAGAL terhubung: ' . e($err) . '. Pastikan aplikasi Dapodik berjalan di server sekolah dan alamat URL benar.');
        } else {
            $potongan = '';
            if (function_exists('mb_substr')) { $potongan = mb_substr(strip_tags((string) $jawaban), 0, 120); }
            else { $potongan = substr(strip_tags((string) $jawaban), 0, 120); }
            flash_ok('Server Dapodik menjawab <b>HTTP ' . $kode . '</b>. Cuplikan jawaban: <span class="font-mono">' . e($potongan) . '...</span> Bila berupa JSON, koneksi siap dipakai untuk tarik data.');
        }
        header('Location: dapodik.php#tab-api'); exit;
    }

    /* ---------- TARIK DATA VIA API ---------- */
    if ($aksi === 'tarik') {
        $jenis = isset($_POST['jenis_data']) ? (string) $_POST['jenis_data'] : '';
        $url = get_setting('dapodik_url', '');
        $token = get_setting('dapodik_token', '');
        $eps = array(
            'peserta_didik' => array(get_setting('dapodik_ep_pd', '/api/PesertaDidik'), 'Peserta Didik'),
            'ptk'           => array(get_setting('dapodik_ep_ptk', '/api/PtKaryawan'), 'PTK'),
            'kelas'         => array(get_setting('dapodik_ep_rombel', '/api/RombonganBelajar'), 'Rombongan Belajar'),
            'mapel'         => array(get_setting('dapodik_ep_mapel', '/api/MataPelajaran'), 'Mata Pelajaran'),
            'pembelajaran'  => array(get_setting('dapodik_ep_pb', '/api/Pembelajaran'), 'Pembelajaran'),
            'jadwal'        => array(get_setting('dapodik_ep_jadwal', '/api/JadwalMengajar'), 'Jadwal Pelajaran'),
        );
        if ($url === '' || !isset($eps[$jenis])) {
            flash_err('Atur URL server Dapodik dan pilih jenis data terlebih dahulu.');
            header('Location: dapodik.php#tab-api'); exit;
        }

        $pesan_gagal = '';
        $rows = d_api_ambil($url, $eps[$jenis][0], $token, $pesan_gagal);
        if ($rows === null) {
            flash_err('Tarik data ' . e($eps[$jenis][1]) . ' gagal: ' . e($pesan_gagal));
            header('Location: dapodik.php#tab-api'); exit;
        }
        $rows = d_norm_api_rows((array) $rows);
        if (count($rows) === 0) {
            flash_err('Server Dapodik tidak mengirim baris data (kosong). Cek endpoint/token.');
            header('Location: dapodik.php#tab-api'); exit;
        }

        $ta_id = (int) get_setting('ta_aktif_id', '0');
        if ($ta_id <= 0) {
            $q = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
            if ($q && ($r = mysqli_fetch_assoc($q))) { $ta_id = (int) $r['id']; }
        }
        $perbarui  = isset($_POST['perbarui']);
        $buatAkun  = isset($_POST['buat_akun']);
        $namaJenis = $eps[$jenis][1] . ' (API ' . parse_url($url, PHP_URL_HOST) . ')';

        if ($jenis === 'peserta_didik')  { d_sinkron_warga($rows, 'Siswa', $perbarui, false, $ta_id, 'api', $namaJenis); }
        if ($jenis === 'ptk')            { d_sinkron_warga($rows, 'Guru', $perbarui, $buatAkun, $ta_id, 'api', $namaJenis); }
        if ($jenis === 'kelas')          { d_sinkron_kelas($rows, $perbarui, $ta_id, 'api', $namaJenis); }
        if ($jenis === 'mapel')          { d_sinkron_mapel($rows, $perbarui, 'api', $namaJenis); }
        if ($jenis === 'pembelajaran')   { d_sinkron_pembelajaran($rows, $perbarui, $ta_id, 'api', $namaJenis); }
        if ($jenis === 'jadwal')         { d_sinkron_jadwal($rows, $perbarui, $ta_id, 'api', $namaJenis); }

        flash_ok('Tarik data <b>' . e($eps[$jenis][1]) . '</b> dari server Dapodik selesai (' . count($rows) . ' baris dibaca).');
        header('Location: dapodik.php'); exit;
    }

    /* ---------- IMPOR FILE EKSPOR DAPODIK ---------- */
    if ($aksi === 'import') {
        $jenis = isset($_POST['jenis_data']) ? (string) $_POST['jenis_data'] : '';
        if (!isset($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
            flash_err('Upload gagal atau file belum dipilih. Pilih file .csv atau .xlsx terlebih dahulu.');
            header('Location: dapodik.php'); exit;
        }
        $ekstensi = strtolower(pathinfo($_FILES['file_import']['name'], PATHINFO_EXTENSION));
        if (!in_array($ekstensi, array('csv', 'xlsx'), true)) {
            flash_err('Format file tidak didukung (' . e($ekstensi) . '). Gunakan file .csv atau .xlsx.');
            header('Location: dapodik.php'); exit;
        }
        $hasilBaca = ($ekstensi === 'xlsx')
            ? baca_xlsx($_FILES['file_import']['tmp_name'])
            : baca_csv($_FILES['file_import']['tmp_name']);
        if (!$hasilBaca['ok']) {
            flash_err('File tidak dapat dibaca: ' . e($hasilBaca['pesan']));
            header('Location: dapodik.php'); exit;
        }

        $ta_id = 0;
        $q = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
        if ($q && ($r = mysqli_fetch_assoc($q))) { $ta_id = (int) $r['id']; }

        $perbarui = isset($_POST['perbarui']);
        $buatAkun = isset($_POST['buat_akun']);
        $barisData = $hasilBaca['data'];
        $namaFile  = $_FILES['file_import']['name'];

        if ($jenis === 'peserta_didik')  { d_sinkron_warga($barisData, 'Siswa', $perbarui, false, $ta_id, 'file', $namaFile); }
        if ($jenis === 'ptk')            { d_sinkron_warga($barisData, 'Guru', $perbarui, $buatAkun, $ta_id, 'file', $namaFile); }
        if ($jenis === 'kelas')          { d_sinkron_kelas($barisData, $perbarui, $ta_id, 'file', $namaFile); }
        if ($jenis === 'mapel')          { d_sinkron_mapel($barisData, $perbarui, 'file', $namaFile); }
        if ($jenis === 'pembelajaran')   { d_sinkron_pembelajaran($barisData, $perbarui, $ta_id, 'file', $namaFile); }
        if ($jenis === 'jadwal')         { d_sinkron_jadwal($barisData, $perbarui, $ta_id, 'file', $namaFile); }

        flash_ok('Impor file <b>' . e($namaFile) . '</b> selesai (' . count($barisData) . ' baris dibaca).');
        header('Location: dapodik.php'); exit;
    }

    /* ---------- CEK KESESUAIAN DENGAN DAPODIK (BACA SAJA) ---------- */
    if ($aksi === 'banding' || $aksi === 'banding_api') {
        $jenis = isset($_POST['jenis_data']) ? (string) $_POST['jenis_data'] : '';
        $daftarCek = array(
            'peserta_didik' => 'Siswa (Peserta Didik)',
            'ptk'           => 'Guru & Staf (PTK)',
            'kelas'         => 'Kelas / Rombongan Belajar',
            'mapel'         => 'Mata Pelajaran',
            'pembelajaran'  => 'Pembelajaran (Beban Mengajar)',
            'jadwal'        => 'Jadwal Pelajaran',
        );
        if (!isset($daftarCek[$jenis])) {
            flash_err('Pilih jenis data yang ingin dicek kesesuaiannya.');
            header('Location: dapodik.php#tab-cek'); exit;
        }

        $barisData = null; $namaSumber = '';
        if ($aksi === 'banding') {
            if (!isset($_FILES['file_import']) || $_FILES['file_import']['error'] !== UPLOAD_ERR_OK) {
                flash_err('File ekspor belum dipilih. Pilih file .csv / .xlsx dari Dapodik.');
                header('Location: dapodik.php#tab-cek'); exit;
            }
            $ekstensi = strtolower(pathinfo($_FILES['file_import']['name'], PATHINFO_EXTENSION));
            if (!in_array($ekstensi, array('csv', 'xlsx'), true)) {
                flash_err('Format file tidak didukung (' . e($ekstensi) . '). Gunakan .csv atau .xlsx.');
                header('Location: dapodik.php#tab-cek'); exit;
            }
            $hasilBaca = ($ekstensi === 'xlsx')
                ? baca_xlsx($_FILES['file_import']['tmp_name'])
                : baca_csv($_FILES['file_import']['tmp_name']);
            if (!$hasilBaca['ok']) {
                flash_err('File tidak dapat dibaca: ' . e($hasilBaca['pesan']));
                header('Location: dapodik.php#tab-cek'); exit;
            }
            $barisData = $hasilBaca['data'];
            $namaSumber = 'file: ' . $_FILES['file_import']['name'];
        } else {
            $url = get_setting('dapodik_url', '');
            $token = get_setting('dapodik_token', '');
            $epsCek = array(
                'peserta_didik' => array(get_setting('dapodik_ep_pd', '/api/PesertaDidik'), 'Peserta Didik'),
                'ptk'           => array(get_setting('dapodik_ep_ptk', '/api/PtKaryawan'), 'PTK'),
                'kelas'         => array(get_setting('dapodik_ep_rombel', '/api/RombonganBelajar'), 'Rombongan Belajar'),
                'mapel'         => array(get_setting('dapodik_ep_mapel', '/api/MataPelajaran'), 'Mata Pelajaran'),
                'pembelajaran'  => array(get_setting('dapodik_ep_pb', '/api/Pembelajaran'), 'Pembelajaran'),
                'jadwal'        => array(get_setting('dapodik_ep_jadwal', '/api/JadwalMengajar'), 'Jadwal Pelajaran'),
            );
            if ($url === '') {
                flash_err('URL server Dapodik belum diisi di panel 2B. Isi &amp; simpan dulu, atau gunakan Cek Kesesuaian via file.');
                header('Location: dapodik.php#tab-cek'); exit;
            }
            if (!function_exists('curl_init')) {
                flash_err('Ekstensi PHP cURL tidak aktif. Gunakan Cek Kesesuaian via file ekspor.');
                header('Location: dapodik.php#tab-cek'); exit;
            }
            $pesanGagal = '';
            $rows = d_api_ambil($url, $epsCek[$jenis][0], $token, $pesanGagal);
            if ($rows === null) {
                flash_err('Cek ' . e($epsCek[$jenis][1]) . ' gagal: ' . e($pesanGagal));
                header('Location: dapodik.php#tab-cek'); exit;
            }
            $barisData = d_norm_api_rows((array) $rows);
            $namaSumber = 'API ' . (string) parse_url($url, PHP_URL_HOST);
        }

        if (count($barisData) === 0) {
            if ($jenis === 'jadwal') {
                flash_err('Dapodik tidak mengirim data jadwal pelajaran. Ini <b>WAJAR</b>: Dapodik umumnya <b>tidak menyimpan jadwal per hari/jam</b>. Alternatif: sinkron <b>Pembelajaran</b> lalu <b>Generate Jadwal Otomatis</b> di SIAKAD, atau unggah file jadwal (hari, jam, kelas, mapel, guru) di panel 2A jenis "Jadwal Pelajaran".');
            } else {
                flash_err('Data ' . e($daftarCek[$jenis]) . ' dari Dapodik kosong (0 baris). Cek file/endpoint.');
            }
            header('Location: dapodik.php#tab-cek'); exit;
        }

        $ta_id = (int) get_setting('ta_aktif_id', '0');
        if ($ta_id <= 0) {
            $q = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
            if ($q && ($r = mysqli_fetch_assoc($q))) { $ta_id = (int) $r['id']; }
        }

        if ($jenis === 'peserta_didik') { d_banding_warga($barisData, 'Siswa', $ta_id, $namaSumber); }
        if ($jenis === 'ptk')           { d_banding_warga($barisData, 'Guru', $ta_id, $namaSumber); }
        if ($jenis === 'kelas')         { d_banding_kelas($barisData, $ta_id, $namaSumber); }
        if ($jenis === 'mapel')         { d_banding_mapel($barisData, $namaSumber); }
        if ($jenis === 'pembelajaran')  { d_banding_pembelajaran($barisData, $ta_id, $namaSumber); }
        if ($jenis === 'jadwal')        { d_banding_jadwal($barisData, $ta_id, $namaSumber); }
        header('Location: dapodik.php#tab-cek'); exit;
    }

    header('Location: dapodik.php'); exit;
}

/* ============================================================
 * DATA TAMPILAN
 * ============================================================ */
$mode_data   = get_setting('sumber_data', 'manual');
$dp_url      = get_setting('dapodik_url', '');
$dp_token    = get_setting('dapodik_token', '');
$dp_npsn     = get_setting('dapodik_npsn', '');
$ep_pd       = get_setting('dapodik_ep_pd', '/api/PesertaDidik');
$ep_ptk      = get_setting('dapodik_ep_ptk', '/api/PtKaryawan');
$ep_rombel   = get_setting('dapodik_ep_rombel', '/api/RombonganBelajar');
$ep_mapel    = get_setting('dapodik_ep_mapel', '/api/MataPelajaran');
$ep_pb       = get_setting('dapodik_ep_pb', '/api/Pembelajaran');
$ep_jadwal   = get_setting('dapodik_ep_jadwal', '/api/JadwalMengajar');

/* Statistik data induk saat ini */
$stat = array('siswa' => 0, 'guru' => 0, 'staf' => 0, 'kelas' => 0, 'mapel' => 0, 'tugas' => 0);
$q = mysqli_query($koneksi, "SELECT jenis, COUNT(*) c FROM users WHERE status_aktif = 'aktif' GROUP BY jenis");
while ($r = mysqli_fetch_assoc($q)) {
    if ($r['jenis'] === 'Siswa') { $stat['siswa'] = (int) $r['c']; }
    if ($r['jenis'] === 'Guru')  { $stat['guru']  = (int) $r['c']; }
    if ($r['jenis'] === 'Staf')  { $stat['staf']  = (int) $r['c']; }
}
$q = mysqli_query($koneksi, "SELECT COUNT(*) c FROM kelas WHERE tahun_ajaran_id = (SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1)");
if ($q && ($r = mysqli_fetch_assoc($q))) { $stat['kelas'] = (int) $r['c']; }
$q = mysqli_query($koneksi, "SELECT COUNT(*) c FROM siakad_mapel");
if ($q && ($r = mysqli_fetch_assoc($q))) { $stat['mapel'] = (int) $r['c']; }
$q = mysqli_query($koneksi, "SELECT COUNT(*) c FROM siakad_penugasan WHERE tahun_ajaran_id = (SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1)");
if ($q && ($r = mysqli_fetch_assoc($q))) { $stat['tugas'] = (int) $r['c']; }

/* Riwayat log sinkron (8 terakhir) */
$log = array();
$q = mysqli_query($koneksi,
    "SELECT dl.*, ad.nama AS petugas
     FROM dapodik_log dl
     LEFT JOIN admins ad ON ad.id = dl.admin_id
     ORDER BY dl.created_at DESC, dl.id DESC LIMIT 8");
while ($r = mysqli_fetch_assoc($q)) { $log[] = $r; }

/* Terakhir sinkron per jenis (kartu status) */
$terakhir = array();
$q = mysqli_query($koneksi,
    "SELECT dl.jenis, dl.sumber, MAX(dl.created_at) AS waktu
     FROM dapodik_log dl GROUP BY dl.jenis ORDER BY waktu DESC");
while ($r = mysqli_fetch_assoc($q)) { $terakhir[$r['jenis']] = $r; }

/* Hasil sinkron terakhir (session) */
$hasilSync = null;
if (isset($_SESSION['dapodik_hasil'])) {
    $hasilSync = $_SESSION['dapodik_hasil'];
    unset($_SESSION['dapodik_hasil']);
}

/* Hasil cek kesesuaian terakhir (session, baca saja) */
$banding = null;
if (isset($_SESSION['dapodik_banding'])) {
    $banding = $_SESSION['dapodik_banding'];
    unset($_SESSION['dapodik_banding']);
}

$aktif    = 'dapodik';
$judul    = 'Sinkronisasi Dapodik';
$subjudul = 'Pilih sumber data: manual (sistem saat ini) atau sinkron Dapodik Kemendikbudristek';
require_once '_header.php';
?>

<?php if (is_array($hasilSync)): ?>
<!-- ---------- Ringkasan hasil sinkron ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5 fade-in">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600"></i> Hasil Sinkron: <?php echo e($hasilSync['jenis']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo e($hasilSync['file']); ?></span>
    </h2>
  </div>
  <div class="grid grid-cols-3 gap-4">
    <div class="rounded-2xl p-4 bg-emerald-500/10 border border-emerald-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Ditambahkan</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?php echo (int) $hasilSync['impor']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-sky-500/10 border border-sky-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-700">Diperbarui</p>
      <p class="text-2xl font-extrabold text-sky-700 mt-1"><?php echo (int) $hasilSync['perbarui']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-amber-500/10 border border-amber-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">Dilewati</p>
      <p class="text-2xl font-extrabold text-amber-700 mt-1"><?php echo (int) $hasilSync['lewati']; ?></p>
    </div>
  </div>
  <?php if (!empty($hasilSync['tambahan'])): ?>
  <p class="text-xs font-semibold text-slate-600 mt-3 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5"><?php echo $hasilSync['tambahan']; ?></p>
  <?php endif; ?>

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
        <?php if (count($hasilSync['detail']) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-6 text-center text-slate-400">Tidak ada baris terbaca.</td></tr>
        <?php endif; ?>
        <?php foreach ($hasilSync['detail'] as $d): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-2.5 font-bold text-slate-500">#<?php echo (int) $d['no']; ?></td>
          <td class="px-3 py-2.5 font-bold text-slate-800"><?php echo e($d['nama']); ?></td>
          <td class="px-3 py-2.5" data-nilai="<?php echo e($d['status']); ?>"><?php
            if ($d['status'] === 'Impor')          { echo badge_pill('Impor', 'emerald'); }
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

<?php if (is_array($banding)): ?>
<!-- ---------- Ringkasan hasil CEK KESESUAIAN (baca saja) ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5 fade-in" id="tab-cek-hasil">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="git-compare-arrows" class="w-5 h-5 text-violet-600"></i> Hasil Cek Kesesuaian: <?php echo e($banding['judul']); ?>
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo e($banding['sumber']); ?></span>
    </h2>
    <span class="badge border-emerald-400/40 text-emerald-700 bg-emerald-400/10">BACA SAJA - tidak mengubah data</span>
  </div>

  <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
    <div class="rounded-2xl p-4 bg-emerald-500/10 border border-emerald-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Sudah Sesuai</p>
      <p class="text-2xl font-extrabold text-emerald-700 mt-1"><?php echo (int) $banding['cocok']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-amber-500/10 border border-amber-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">Beda / Perlu Update</p>
      <p class="text-2xl font-extrabold text-amber-700 mt-1"><?php echo (int) $banding['beda']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-sky-500/10 border border-sky-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-700">Baru (Akan Ditambah)</p>
      <p class="text-2xl font-extrabold text-sky-700 mt-1"><?php echo (int) $banding['baru']; ?></p>
    </div>
    <div class="rounded-2xl p-4 bg-rose-500/10 border border-rose-400/30">
      <p class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700">Hanya di Aplikasi</p>
      <p class="text-2xl font-extrabold text-rose-700 mt-1"><?php echo (int) $banding['hilang']; ?></p>
    </div>
  </div>

  <?php if ((string) $banding['catatan'] !== ''): ?>
  <p class="text-xs font-semibold text-slate-600 mt-3 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5"><?php echo $banding['catatan']; ?></p>
  <?php endif; ?>

  <div class="overflow-x-auto mt-4">
    <table class="w-full text-sm min-w-[560px]" id="tabel-banding">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Baris</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold">Keterangan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($banding['detail']) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-6 text-center text-slate-400">Tidak ada baris terbaca.</td></tr>
        <?php endif; ?>
        <?php foreach ($banding['detail'] as $d): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-2.5 font-bold text-slate-500">#<?php echo (int) $d['no']; ?></td>
          <td class="px-3 py-2.5 font-bold text-slate-800"><?php echo e($d['nama']); ?></td>
          <td class="px-3 py-2.5" data-nilai="<?php echo e($d['status']); ?>"><?php
            if ($d['status'] === 'Sesuai')              { echo badge_pill('Sesuai', 'emerald'); }
            elseif ($d['status'] === 'Beda')            { echo badge_pill('Beda', 'amber'); }
            elseif ($d['status'] === 'Baru')            { echo badge_pill('Baru', 'sky'); }
            elseif ($d['status'] === 'Tidak Ada di Dapodik') { echo badge_pill('Hanya di Aplikasi', 'rose'); }
            else                                        { echo badge_pill('Dilewati', 'slate'); }
          ?></td>
          <td class="px-3 py-2.5 text-xs text-slate-600"><?php echo e($d['ket']); ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <p class="text-[11px] text-slate-500 font-semibold mt-3 leading-relaxed">
    Untuk MENERAPKAN hasil ini: centang <b>Perbarui data yang sudah ada</b> lalu jalankan sinkron/impor jenis yang sama di panel 2A / 2B. Baris berstatus <b>Sesuai</b> tidak diubah, <b>Hanya di Aplikasi</b> tidak dihapus.
  </p>
</div>
<?php endif; ?>

<!-- ---------- PILIHAN MODE SUMBER DATA ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
    <i data-lucide="git-branch" class="w-5 h-5 text-cyan-600"></i> 1. Mode Sumber Data
  </h2>
  <p class="text-xs text-slate-500 font-medium mb-4">Pilih dari mana data siswa, guru, kelas, mapel &amp; jadwal diisi. Mode berlaku untuk semua aplikasi (banner pengingat tampil di panel).</p>

  <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
    <form method="POST" action="dapodik.php" class="rounded-2xl border-2 p-5 transition <?php echo $mode_data === 'manual' ? 'border-emerald-400 bg-emerald-50/50' : 'border-slate-200 bg-white/60'; ?>">
      <input type="hidden" name="aksi" value="mode">
      <input type="hidden" name="mode" value="manual">
      <div class="flex items-center gap-2.5">
        <span class="w-9 h-9 rounded-xl bg-emerald-500/15 border border-emerald-400/30 flex items-center justify-center"><i data-lucide="keyboard" class="w-4.5 h-4.5 text-emerald-600"></i></span>
        <p class="font-extrabold text-slate-800 text-sm">Pertama: Sistem Saat Ini (Manual)</p>
        <?php if ($mode_data === 'manual'): ?><span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10 ml-auto">AKTIF</span><?php endif; ?>
      </div>
      <p class="text-[11px] text-slate-500 font-medium leading-relaxed mt-2.5">Data dikelola langsung di aplikasi: input per siswa, Import Excel/CSV, dan generator jadwal SIAKAD. Cocok untuk sekolah yang belum rutin memutakhirkan Dapodik.</p>
      <?php if ($mode_data !== 'manual'): ?>
      <button type="submit" class="w-full h-10 rounded-xl bg-emerald-500 text-white text-xs font-extrabold flex items-center justify-center gap-2 mt-3 hover:bg-emerald-600 transition">
        <i data-lucide="check" class="w-4 h-4"></i> Gunakan Mode Manual
      </button>
      <?php endif; ?>
    </form>

    <form method="POST" action="dapodik.php" class="rounded-2xl border-2 p-5 transition <?php echo $mode_data === 'dapodik' ? 'border-cyan-400 bg-cyan-50/50' : 'border-slate-200 bg-white/60'; ?>">
      <input type="hidden" name="aksi" value="mode">
      <input type="hidden" name="mode" value="dapodik">
      <div class="flex items-center gap-2.5">
        <span class="w-9 h-9 rounded-xl bg-cyan-500/15 border border-cyan-400/30 flex items-center justify-center"><i data-lucide="refresh-cw" class="w-4.5 h-4.5 text-cyan-600"></i></span>
        <p class="font-extrabold text-slate-800 text-sm">Kedua: Sinkron dari Dapodik</p>
        <?php if ($mode_data === 'dapodik'): ?><span class="badge border-cyan-400/40 text-cyan-600 bg-cyan-400/10 ml-auto">AKTIF</span><?php endif; ?>
      </div>
      <p class="text-[11px] text-slate-500 font-medium leading-relaxed mt-2.5">Data induk diambil dari Dapodik (file ekspor atau API server Dapodik sekolah). Sistem menyesuaikan siswa, guru/staf, kelas, mapel, dan beban mengajar otomatis dari hasil sinkron.</p>
      <?php if ($mode_data !== 'dapodik'): ?>
      <button type="submit" class="w-full h-10 rounded-xl bg-cyan-500 text-white text-xs font-extrabold flex items-center justify-center gap-2 mt-3 hover:bg-cyan-600 transition">
        <i data-lucide="refresh-cw" class="w-4 h-4"></i> Aktifkan Mode Sinkron Dapodik
      </button>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- ---------- STATISTIK DATA INDUK ---------- -->
<div class="grid grid-cols-2 md:grid-cols-6 gap-4 mb-5">
  <?php
  $kartuStat = array(
    array('Siswa Aktif', $stat['siswa'], 'graduation-cap', 'fuchsia'),
    array('Guru', $stat['guru'], 'presentation', 'indigo'),
    array('Staf', $stat['staf'], 'briefcase', 'slate'),
    array('Kelas Aktif', $stat['kelas'], 'school', 'cyan'),
    array('Mata Pelajaran', $stat['mapel'], 'book-marked', 'amber'),
    array('Beban Mengajar', $stat['tugas'], 'briefcase', 'emerald'),
  );
  foreach ($kartuStat as $k): ?>
  <div class="glass rounded-2xl p-4 text-center">
    <i data-lucide="<?php echo $k[2]; ?>" class="w-5 h-5 mx-auto text-slate-400"></i>
    <p class="text-2xl font-extrabold text-slate-800 mt-1.5"><?php echo (int) $k[1]; ?></p>
    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400"><?php echo $k[0]; ?></p>
  </div>
  <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

  <!-- ---------- TAB A: IMPOR FILE EKSPOR DAPODIK ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
      <i data-lucide="file-spreadsheet" class="w-5 h-5 text-pink-600"></i> 2A. Impor File Ekspor Dapodik (Direkomendasikan)
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Buka aplikasi <b>Dapodik</b> di sekolah &rarr; pilih menu data &rarr; <b>cetak/ekspor ke Excel</b>, lalu unggah di sini. Judul kolom dikenali longgar (nama, nisn, nip, jenis_kelamin, nama rombel, dst).</p>

    <form method="POST" action="dapodik.php" enctype="multipart/form-data" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="import">
      <div>
        <label class="lbl">Jenis Data *</label>
        <select name="jenis_data" class="inp" required>
          <option value="">- pilih jenis data Dapodik -</option>
          <option value="peserta_didik">Peserta Didik &rarr; Data Siswa (+ penempatan kelas)</option>
          <option value="ptk">PTK (Guru &amp; Tendik) &rarr; Data Guru/Staf (+ opsi akun login)</option>
          <option value="kelas">Rombongan Belajar &rarr; Kelas (&amp; wali kelas)</option>
          <option value="mapel">Mata Pelajaran &rarr; Mapel SIAKAD</option>
          <option value="pembelajaran">Pembelajaran &rarr; Beban Mengajar (guru-mapel-kelas)</option>
          <option value="jadwal">Jadwal Pelajaran &rarr; Jadwal SIAKAD (hari &amp; JP, bila ada)</option>
        </select>
      </div>
      <div>
        <label class="lbl">File Ekspor (.xlsx / .csv) *</label>
        <input type="file" name="file_import" accept=".csv,.xlsx,text/csv" required
               class="w-full text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-pink-500/15 file:border file:border-pink-400/40 file:text-pink-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <label class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 cursor-pointer">
          <input type="checkbox" name="perbarui" class="mt-0.5 w-4 h-4 accent-emerald-600">
          <span class="text-[11px] font-semibold text-slate-600 leading-relaxed">Perbarui data yang sudah ada (NISN/NIP cocok)</span>
        </label>
        <label class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 cursor-pointer">
          <input type="checkbox" name="buat_akun" class="mt-0.5 w-4 h-4 accent-emerald-600">
          <span class="text-[11px] font-semibold text-slate-600 leading-relaxed">Buat akun login guru (username = NIP)</span>
        </label>
      </div>
      <button type="submit" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
        <i data-lucide="upload" class="w-4 h-4"></i> Mulai Impor Dapodik
      </button>
    </form>

    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 mt-4 pt-4 border-t border-slate-200">
      <a href="dapodik.php?template=peserta_didik" class="h-10 rounded-xl glass glass-hover flex items-center justify-center gap-1.5 text-[10px] font-bold text-slate-700"><i data-lucide="download" class="w-3.5 h-3.5 text-emerald-600"></i> Template Siswa</a>
      <a href="dapodik.php?template=ptk" class="h-10 rounded-xl glass glass-hover flex items-center justify-center gap-1.5 text-[10px] font-bold text-slate-700"><i data-lucide="download" class="w-3.5 h-3.5 text-indigo-600"></i> Template PTK</a>
      <a href="dapodik.php?template=kelas" class="h-10 rounded-xl glass glass-hover flex items-center justify-center gap-1.5 text-[10px] font-bold text-slate-700"><i data-lucide="download" class="w-3.5 h-3.5 text-cyan-600"></i> Template Kelas</a>
      <a href="dapodik.php?template=mapel" class="h-10 rounded-xl glass glass-hover flex items-center justify-center gap-1.5 text-[10px] font-bold text-slate-700"><i data-lucide="download" class="w-3.5 h-3.5 text-amber-600"></i> Template Mapel</a>
      <a href="dapodik.php?template=pembelajaran" class="h-10 rounded-xl glass glass-hover flex items-center justify-center gap-1.5 text-[10px] font-bold text-slate-700"><i data-lucide="download" class="w-3.5 h-3.5 text-fuchsia-600"></i> Template Pembelajaran</a>
      <a href="dapodik.php?template=jadwal" class="h-10 rounded-xl glass glass-hover flex items-center justify-center gap-1.5 text-[10px] font-bold text-slate-700"><i data-lucide="download" class="w-3.5 h-3.5 text-violet-600"></i> Template Jadwal</a>
    </div>

    <div class="mt-4 rounded-xl bg-amber-50 border border-amber-300 px-4 py-3 flex items-start gap-2.5">
      <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
      <p class="text-[11px] text-amber-800 font-semibold leading-relaxed">
        Urutan yang disarankan saat pertama kali sinkron: <b>Rombongan Belajar</b> &rarr; <b>Mata Pelajaran</b> &rarr; <b>PTK</b> &rarr; <b>Peserta Didik</b> &rarr; <b>Pembelajaran</b>.
        Nama kelas dicocokkan ke tahun ajaran aktif; kelas belum ada otomatis dibuat. Dapodik <b>tidak menyimpan jam belajar per JP</b>: bila Dapodik sekolah menyediakan data jadwal (hari/jam) pakai jenis <b>Jadwal Pelajaran</b>; bila tidak, sinkron <b>Pembelajaran</b> lalu generate jadwal di menu <b>Beban Mengajar</b> &amp; <b>Generate Jadwal Otomatis</b> (SIAKAD).
        Gunakan panel <b>3. Cek Kesesuaian</b> untuk memverifikasi dulu apakah data aplikasi sudah sesuai dengan Dapodik sebelum menimpa apa pun.
      </p>
    </div>
  </div>

  <!-- ---------- TAB B: API SERVER DAPODIK ---------- -->
  <div class="glass rounded-2xl p-5 sm:p-6" id="tab-api">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
      <i data-lucide="server" class="w-5 h-5 text-cyan-600"></i> 2B. API Server Dapodik (Opsional, LAN Sekolah)
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Aplikasi Dapodik menjalankan <b>web service lokal</b> di komputer sekolah (umumnya <span class="font-mono">http://IP-komputer:5774</span>). Isi alamat &amp; token, uji koneksi, lalu tarik data per jenis. Jalur endpoint dapat disesuaikan bila versi Dapodik berbeda.</p>

    <form method="POST" action="dapodik.php" class="space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan_api">
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="lbl">URL Server Dapodik</label>
          <input type="text" name="url" value="<?php echo e($dp_url); ?>" placeholder="http://192.168.1.10:5774" class="inp font-mono text-xs">
        </div>
        <div>
          <label class="lbl">Token / Kredensial</label>
          <input type="text" name="token" value="<?php echo e($dp_token); ?>" placeholder="token web service (bila diwajibkan)" class="inp text-xs">
        </div>
        <div>
          <label class="lbl">NPSN Sekolah</label>
          <input type="text" name="npsn" value="<?php echo e($dp_npsn); ?>" placeholder="mis. 20100123" class="inp font-mono text-xs">
        </div>
        <div class="grid grid-cols-1 gap-2">
          <p class="lbl !mb-0">Jalur Endpoint</p>
          <input type="text" name="ep_pd" value="<?php echo e($ep_pd); ?>" class="inp font-mono text-[11px]" placeholder="Peserta Didik">
          <input type="text" name="ep_ptk" value="<?php echo e($ep_ptk); ?>" class="inp font-mono text-[11px]" placeholder="PTK">
          <input type="text" name="ep_rombel" value="<?php echo e($ep_rombel); ?>" class="inp font-mono text-[11px]" placeholder="Rombel">
          <input type="text" name="ep_mapel" value="<?php echo e($ep_mapel); ?>" class="inp font-mono text-[11px]" placeholder="Mapel">
          <input type="text" name="ep_pb" value="<?php echo e($ep_pb); ?>" class="inp font-mono text-[11px]" placeholder="Pembelajaran">
          <input type="text" name="ep_jadwal" value="<?php echo e($ep_jadwal); ?>" class="inp font-mono text-[11px]" placeholder="Jadwal (bila server menyediakan)">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <button type="submit" class="h-11 rounded-xl bg-cyan-500 text-white text-xs font-extrabold flex items-center justify-center gap-2 hover:bg-cyan-600 transition">
          <i data-lucide="save" class="w-4 h-4"></i> Simpan Pengaturan
        </button>
        <button type="submit" formaction="dapodik.php" onclick="this.form.aksi.value='uji'" class="h-11 rounded-xl glass glass-hover text-xs font-extrabold text-slate-700 flex items-center justify-center gap-2">
          <i data-lucide="plug-zap" class="w-4 h-4 text-emerald-600"></i> Uji Koneksi
        </button>
      </div>
    </form>

    <form method="POST" action="dapodik.php" class="mt-4 pt-4 border-t border-slate-200 space-y-3">
      <input type="hidden" name="aksi" value="tarik">
      <label class="lbl">Tarik Data dari Server Dapodik</label>
      <div class="flex gap-2">
        <select name="jenis_data" class="inp flex-1" required>
          <option value="">- pilih jenis data -</option>
          <option value="peserta_didik">Peserta Didik</option>
          <option value="ptk">PTK (Guru &amp; Tendik)</option>
          <option value="kelas">Rombongan Belajar</option>
          <option value="mapel">Mata Pelajaran</option>
          <option value="pembelajaran">Pembelajaran</option>
          <option value="jadwal">Jadwal Pelajaran (bila server Dapodik menyediakan)</option>
        </select>
        <button type="submit" class="h-11 px-5 rounded-xl bg-slate-800 text-white text-xs font-extrabold flex items-center gap-2 hover:bg-slate-700 transition shrink-0">
          <i data-lucide="cloud-download" class="w-4 h-4"></i> Tarik
        </button>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <label class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 cursor-pointer">
          <input type="checkbox" name="perbarui" class="mt-0.5 w-4 h-4 accent-emerald-600">
          <span class="text-[11px] font-semibold text-slate-600 leading-relaxed">Perbarui data yang sudah ada</span>
        </label>
        <label class="flex items-start gap-2.5 rounded-xl bg-slate-50 border border-slate-200 px-3 py-2.5 cursor-pointer">
          <input type="checkbox" name="buat_akun" class="mt-0.5 w-4 h-4 accent-emerald-600">
          <span class="text-[11px] font-semibold text-slate-600 leading-relaxed">Buat akun login guru (PTK)</span>
        </label>
      </div>
    </form>

    <div class="mt-4 rounded-xl bg-sky-50 border border-sky-300 px-4 py-3 flex items-start gap-2.5">
      <i data-lucide="shield-info" class="w-4 h-4 text-sky-600 shrink-0 mt-0.5"></i>
      <p class="text-[11px] text-sky-900 font-semibold leading-relaxed">
        API Dapodik hanya dapat dihubungi dari <b>jaringan sekolah</b> (komputer aplikasi ini harus satu LAN dengan server Dapodik).
        Bila koneksi gagal atau versi Dapodik sekolah berbeda, gunakan cara <b>2A Impor File</b> yang selalu berhasil.
      </p>
    </div>
  </div>
</div>

<!-- ---------- 3. CEK KESESUAIAN DATA DENGAN DAPODIK (BACA SAJA) ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mt-5" id="tab-cek">
  <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-1">
    <i data-lucide="git-compare-arrows" class="w-5 h-5 text-violet-600"></i> 3. Cek Kesesuaian Data dengan Dapodik (Baca Saja)
  </h2>
  <p class="text-xs text-slate-500 font-medium mb-4">Mau tahu apakah data di aplikasi <b>sudah sesuai</b> dengan Dapodik? Pilih jenis data, berikan data Dapodik (file ekspor atau API), lalu tekan <b>Cek Kesesuaian</b>. Sistem membandingkan TANPA mengubah data dan menampilkan status per baris: <span class="badge border-emerald-400/40 text-emerald-700 bg-emerald-400/10">Sesuai</span> <span class="badge border-amber-400/40 text-amber-700 bg-amber-400/10">Beda</span> <span class="badge border-sky-400/40 text-sky-700 bg-sky-400/10">Baru</span> <span class="badge border-rose-400/40 text-rose-700 bg-rose-400/10">Hanya di Aplikasi</span>.</p>

  <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    <form method="POST" action="dapodik.php" enctype="multipart/form-data" class="rounded-2xl border border-slate-200 bg-white/60 p-4 space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="banding">
      <p class="text-xs font-extrabold uppercase tracking-wider text-pink-600 flex items-center gap-1.5"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Cek via File Ekspor Dapodik</p>
      <div>
        <label class="lbl">Jenis Data *</label>
        <select name="jenis_data" class="inp" required>
          <option value="">- pilih jenis data -</option>
          <option value="peserta_didik">Peserta Didik (Siswa)</option>
          <option value="ptk">PTK (Guru &amp; Staf)</option>
          <option value="kelas">Rombongan Belajar (Kelas)</option>
          <option value="mapel">Mata Pelajaran</option>
          <option value="pembelajaran">Pembelajaran (Beban Mengajar)</option>
          <option value="jadwal">Jadwal Pelajaran (bila ada)</option>
        </select>
      </div>
      <div>
        <label class="lbl">File Ekspor (.xlsx / .csv) *</label>
        <input type="file" name="file_import" accept=".csv,.xlsx,text/csv" required
               class="w-full text-xs text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-violet-500/15 file:border file:border-violet-400/40 file:text-violet-700 file:font-bold file:cursor-pointer bg-slate-50 border border-slate-200 rounded-xl">
      </div>
      <button type="submit" class="w-full h-11 rounded-xl bg-violet-500 text-white text-xs font-extrabold flex items-center justify-center gap-2 hover:bg-violet-600 transition">
        <i data-lucide="git-compare-arrows" class="w-4 h-4"></i> Cek Kesesuaian (File)
      </button>
    </form>

    <form method="POST" action="dapodik.php" class="rounded-2xl border border-slate-200 bg-white/60 p-4 space-y-3" autocomplete="off">
      <input type="hidden" name="aksi" value="banding_api">
      <p class="text-xs font-extrabold uppercase tracking-wider text-cyan-600 flex items-center gap-1.5"><i data-lucide="server" class="w-4 h-4"></i> Cek via API Server Dapodik</p>
      <p class="text-[11px] text-slate-500 font-semibold leading-relaxed">Memakai URL &amp; token yang tersimpan di panel <b>2B</b> (dipastikan sudah "Uji Koneksi" berhasil). Data ditarik langsung dari server Dapodik sekolah lalu dibandingkan.</p>
      <div>
        <label class="lbl">Jenis Data *</label>
        <select name="jenis_data" class="inp" required>
          <option value="">- pilih jenis data -</option>
          <option value="peserta_didik">Peserta Didik (Siswa)</option>
          <option value="ptk">PTK (Guru &amp; Staf)</option>
          <option value="kelas">Rombongan Belajar (Kelas)</option>
          <option value="mapel">Mata Pelajaran</option>
          <option value="pembelajaran">Pembelajaran (Beban Mengajar)</option>
          <option value="jadwal">Jadwal Pelajaran (bila server menyediakan)</option>
        </select>
      </div>
      <button type="submit" class="w-full h-11 rounded-xl bg-cyan-500 text-white text-xs font-extrabold flex items-center justify-center gap-2 hover:bg-cyan-600 transition">
        <i data-lucide="git-compare-arrows" class="w-4 h-4"></i> Cek Kesesuaian (API)
      </button>
    </form>
  </div>

  <div class="mt-4 rounded-xl bg-violet-50 border border-violet-300 px-4 py-3 flex items-start gap-2.5">
    <i data-lucide="shield-check" class="w-4 h-4 text-violet-600 shrink-0 mt-0.5"></i>
    <p class="text-[11px] text-violet-900 font-semibold leading-relaxed">
      Pencocokan memakai urutan: <b>UUID Dapodik</b> &rarr; <b>NISN / NIP</b> &rarr; <b>nama</b> (kelas/mapel). Kolom yang dibandingkan: nama, jenis kelamin, kelas (siswa), jenis Guru/Staf, tingkat &amp; wali kelas, kode mapel, JP per minggu, dan slot jadwal (mapel &amp; guru per hari/JP). Tidak ada data yang dihapus - baris "Hanya di Aplikasi" hanya dilaporkan.
    </p>
  </div>
</div>

<!-- ---------- STATUS SINKRON + RIWAYAT ---------- -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mt-5">

  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="activity" class="w-5 h-5 text-emerald-600"></i> Status Sinkron Terakhir
    </h2>
    <?php if (count($terakhir) === 0): ?>
    <p class="text-xs text-slate-400 font-semibold py-6 text-center">Belum pernah sinkron. Impor file ekspor Dapodik atau tarik via API untuk memulai.</p>
    <?php else: ?>
    <div class="space-y-2.5">
      <?php foreach ($terakhir as $j => $t): ?>
      <div class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 border border-slate-200 px-4 py-2.5">
        <div class="flex items-center gap-2.5 min-w-0">
          <span class="w-2 h-2 rounded-full <?php echo $t['sumber'] === 'api' ? 'bg-cyan-500' : 'bg-emerald-500'; ?> shrink-0"></span>
          <div class="min-w-0">
            <p class="text-xs font-extrabold text-slate-700 truncate"><?php echo e($j); ?></p>
            <p class="text-[10px] font-semibold text-slate-400"><?php echo $t['sumber'] === 'api' ? 'Via API server Dapodik' : 'Via file ekspor'; ?></p>
          </div>
        </div>
        <p class="text-[10px] font-bold text-slate-500 whitespace-nowrap"><?php echo e(format_tanggal($t['waktu'])); ?></p>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800 mb-3">
      <i data-lucide="scroll-text" class="w-5 h-5 text-amber-600"></i> Riwayat Sinkronisasi
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($log); ?> aktivitas terakhir</span>
    </h2>
    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[420px]" id="tabel-log">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-2.5 font-extrabold">Waktu</th>
            <th class="px-3 py-2.5 font-extrabold">Jenis</th>
            <th class="px-3 py-2.5 font-extrabold">Sumber</th>
            <th class="px-3 py-2.5 font-extrabold">Tambah</th>
            <th class="px-3 py-2.5 font-extrabold">Ubah</th>
            <th class="px-3 py-2.5 font-extrabold">Lewati</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($log) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-6 text-center text-slate-400">Belum ada riwayat.</td></tr>
          <?php endif; ?>
          <?php foreach ($log as $l): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-2.5 text-xs font-bold text-slate-600 whitespace-nowrap"><?php echo e(format_tanggal($l['created_at'])); ?></td>
            <td class="px-3 py-2.5 text-xs font-extrabold text-slate-700"><?php echo e($l['jenis']); ?></td>
            <td class="px-3 py-2.5" data-nilai="<?php echo e($l['sumber']); ?>"><?php echo ($l['sumber'] === 'api') ? badge_pill('API', 'cyan') : badge_pill('File', 'emerald'); ?></td>
            <td class="px-3 py-2.5 text-xs font-extrabold text-emerald-600">+<?php echo (int) $l['jumlah_tambah']; ?></td>
            <td class="px-3 py-2.5 text-xs font-extrabold text-sky-600"><?php echo (int) $l['jumlah_update']; ?></td>
            <td class="px-3 py-2.5 text-xs font-extrabold text-amber-600"><?php echo (int) $l['jumlah_lewati']; ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php if (is_array($hasilSync) || is_array($banding)): ?>
<script>
<?php if (is_array($hasilSync)): ?>
initTabel({
  tabel: '#tabel-hasil',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});
<?php endif; ?>
<?php if (is_array($banding)): ?>
initTabel({
  tabel: '#tabel-banding',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});
<?php endif; ?>
</script>
<?php endif; ?>

<?php require_once '_footer.php'; ?>
