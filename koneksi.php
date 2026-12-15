<?php
/* ============================================================
 * PORTAL SEKOLAH - koneksi.php  (FILE KONEKSI TUNGGAL)
 * ============================================================
 * SATU-SATUNYA FILE KONEKSI DATABASE UNTUK SEMUA APLIKASI.
 * Semua halaman presensi, siakad, perpustakaan, sarpras, bk-uks,
 * lapor, monitor, portal orangtua, dan halaman portal memuat file
 * ini - TIDAK ADA lagi file koneksi di dalam folder aplikasi.
 *
 * Isi file:
 *   - KREDENSIAL DATABASE (host/user/password/nama db): sunting
 *     langsung blok "KREDENSIAL DATABASE" di bawah - semua
 *     aplikasi langsung ikut, tidak perlu sunting satu per satu.
 *   - Zona waktu + koneksi mysqli prosedural ($koneksi)
 *   - IDENTITAS APLIKASI ($APP) - otomatis sesuai folder pemanggil
 *   - Helper pengaturan (settings), kode otomatis, tanggal, rupiah
 *   - Helper LOGIN MULTI-PERAN (admins, users, wali) dengan
 *     auto-upgrade password plaintext -> hash bcrypt
 *   - Helper IMPORT CSV & XLSX (tanpa library tambahan)
 *   - Helper UPLOAD FOTO (validasi tipe & ukuran)
 *   - Helper WHATSAPP (Fonnte / gateway kompatibel) + pengingat
 *     keterlambatan otomatis E-Sarpras
 *   - GEOFENCING presensi (titik absen GPS / Haversine)
 *   - Koneksi layar pemantauan (mon_sambung_db) yang tidak pernah
 *     "gagal sendirian"
 * ============================================================ */

/* ---------- Zona waktu (ubah sesuai daerah bila perlu) ---------- */
date_default_timezone_set('Asia/Jakarta'); // WIB | WITA: Asia/Makassar | WIT: Asia/Jayapura

/* ---------- KREDENSIAL DATABASE: SATU-SATUNYA TEMPAT ----------
 * Sunting nilai di bawah untuk mengubah database SEMUA aplikasi
 * (pindah komputer, ganti password MySQL, atau pindah hosting).
 * Contoh saat aplikasi sudah di-hosting (mis. cPanel):
 *   DB_HOST -> 'localhost'  (hampir selalu localhost)
 *   DB_USER -> 'namacpanel_dbuser'
 *   DB_PASS -> 'passwordHostingAnda'
 *   DB_NAME -> 'namacpanel_db_sarpras'                            */
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'db_sarpras');

/* ---------- Mode laporan mysqli: TANPA EXCEPTION ----------
 * PHP 8.1+ secara bawaan melempar EXCEPTION setiap perintah SQL
 * gagal (tabel/kolom belum ada, dsb.), sehingga pemisah "if ($res)"
 * di semua halaman tidak pernah bekerja dan halaman mati dengan
 * "Fatal error: Uncaught mysqli_sql_exception". Baris ini
 * mengembalikan perilaku klasik: perintah gagal cukup mengembalikan
 * false, lalu pemisah di halaman menampilkan pesan yang ramah.
 * Jaring pengaman skema (pastikan_skema_v2) jadi benar-benar aman.
 * ============================================================ */
mysqli_report(MYSQLI_REPORT_OFF);

/* ============================================================
 * IDENTITAS APLIKASI - OTOMATIS SESUAI FOLDER PEMANGGIL
 * ------------------------------------------------------------
 * Semua halaman memuat file pusat ini, jadi identitas ($APP)
 * dipilih OTOMATIS dari nama folder aplikasi pemanggil (folder
 * tepat di bawah folder induk). Menambah aplikasi baru = buat
 * folder baru + satu entri di $APP_DAFTAR di sini. Bila folder
 * belum terdaftar (monitor/orangtua/portal), dipakai identitas
 * netral - aman untuk semua halaman.
 * ============================================================ */
$APP_DAFTAR = array(
    'presensi' => array(
        'nama'    => 'E-Presensi & Kedisiplinan',
        'folder'  => 'presensi',
        'aksen'   => '#10B981',
        'aksen2'  => '#059669',
        'ikon'    => 'scan-line',
        'halaman_siswa' => '',
        'halaman_wali'  => '../portal_ortu.php',
        'roles'   => array('kesiswaan', 'piket', 'guru', 'kurikulum'),
    ),
    'siakad' => array(
        'nama'    => 'SIAKAD & Monitoring Capaian',
        'folder'  => 'siakad',
        'aksen'   => '#8B5CF6',
        'aksen2'  => '#7C3AED',
        'ikon'    => 'book-open',
        'halaman_siswa' => '',
        'halaman_wali'  => '',
        'roles'   => array('kurikulum', 'guru'),
    ),
    'perpustakaan' => array(
        'nama'    => 'E-Perpustakaan Sekolah',
        'folder'  => 'perpustakaan',
        'aksen'   => '#F59E0B',
        'aksen2'  => '#D97706',
        'ikon'    => 'library',
        'halaman_siswa' => '../mandiri.php',
        'halaman_wali'  => '',
        'roles'   => array('pustakawan', 'guru'),
    ),
    'sarpras' => array(
        'nama'    => 'E-Sarpras & Inventaris Lab',
        'folder'  => 'sarpras',
        'aksen'   => '#06B6D4',
        'aksen2'  => '#0891B2',
        'ikon'    => 'boxes',
        'halaman_siswa' => '',
        'halaman_wali'  => '',
        'roles'   => array('sarpras', 'kabeng', 'toolman'),
    ),
    'bk-uks' => array(
        'nama'    => 'E-Konseling (BK) & UKS',
        'folder'  => 'bk-uks',
        'aksen'   => '#F43F5E',
        'aksen2'  => '#E11D48',
        'ikon'    => 'heart-pulse',
        'halaman_siswa' => '../booking.php',
        'halaman_wali'  => '',
        'roles'   => array('bk', 'uks'),
    ),
    'lapor' => array(
        'nama'    => 'Lapor Kejadian Siswa',
        'folder'  => 'lapor',
        'aksen'   => '#EC4899',
        'aksen2'  => '#DB2777',
        'ikon'    => 'megaphone',
        'halaman_siswa' => '',
        'halaman_wali'  => '',
        /* Terbuka untuk SEMUA peran warga sekolah (staf sistem), HANYA
           siswa yang tidak berada di sini: siswa tidak boleh melapor. */
        'roles'   => array('kesiswaan', 'piket', 'kurikulum', 'guru', 'pustakawan',
                           'sarpras', 'kabeng', 'toolman', 'bk', 'uks'),
    ),
);

/* Tentukan folder aplikasi pemanggil dari path skrip yang dieksekusi */
$app_folder = '';
if (isset($_SERVER['SCRIPT_FILENAME']) && $_SERVER['SCRIPT_FILENAME'] !== '') {
    $konek_skrip = realpath($_SERVER['SCRIPT_FILENAME']);
    if ($konek_skrip !== false) {
        $konek_dir = dirname($konek_skrip);
        for ($konek_i = 0; $konek_i < 6; $konek_i++) {
            if (dirname($konek_dir) === __DIR__) { $app_folder = basename($konek_dir); break; }
            $konek_atas = dirname($konek_dir);
            if ($konek_atas === $konek_dir) { break; }
            $konek_dir = $konek_atas;
        }
        unset($konek_i, $konek_dir, $konek_atas, $konek_skrip);
    }
}

if ($app_folder !== '' && isset($APP_DAFTAR[$app_folder])) {
    $APP = $APP_DAFTAR[$app_folder];
} else {
    $APP = array(
        'nama'    => 'Portal Sekolah',
        'folder'  => ($app_folder !== '' ? $app_folder : 'portal'),
        'aksen'   => '#3B82F6',
        'aksen2'  => '#2563EB',
        'ikon'    => 'layout-grid',
        'halaman_siswa' => '',
        'halaman_wali'  => '',
        'roles'   => array(),
    );
}
unset($app_folder, $APP_DAFTAR);

/* ---------- Koneksi mysqli prosedural ----------
 * MODE LEMBUT: halaman yang menetapkan $KONEK_LEMBUT = true SEBELUM
 * memuat file ini (portal & layar monitor) tetap hidup walau database
 * gagal - masing-masing menampilkan pesan/petunjuknya sendiri.
 * Halaman aplikasi normal tetap menampilkan layar "Koneksi Database
 * Gagal" yang ramah.                                                 */
$koneksi = false;
$KONEK_GAGAL_PESAN = '';
try {
    $koneksi = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
} catch (Throwable $e) {
    /* menangkap mysqli_sql_exception (gagal koneksi) maupun Error
     * (mis. ekstensi mysqli tidak aktif) agar mode lembut bekerja */
    $KONEK_GAGAL_PESAN = $e->getMessage();
}
if (!$koneksi && !(isset($KONEK_LEMBUT) && $KONEK_LEMBUT)) {
    $pesan_db = ($KONEK_GAGAL_PESAN !== '') ? $KONEK_GAGAL_PESAN : (string) mysqli_connect_error();
    die('<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Koneksi Gagal</title></head>'
        . '<body style="font-family:sans-serif;background:#f3f5fb;color:#1e293b;display:grid;place-items:center;min-height:100vh;margin:0">'
        . '<div style="text-align:center;max-width:520px;padding:20px">'
        . '<h1 style="font-size:20px">Koneksi Database Gagal</h1>'
        . '<p style="font-size:13px;color:#64748b">' . htmlspecialchars($pesan_db) . '</p>'
        . '<p style="font-size:13px;color:#64748b">Pastikan MySQL berjalan dan database <b>db_sarpras</b> sudah diimpor '
        . 'dari file <b>database.sql</b> di folder induk portal, lalu muat ulang halaman ini.</p>'
        . '</div></body></html>');
}

if ($koneksi) {
    mysqli_set_charset($koneksi, 'utf8mb4');

    /* Sinkronkan zona waktu MySQL dengan PHP agar NOW() MySQL sama
       dengan waktu PHP (mencegah selisih jam pada presensi & jatuh tempo). */
    mysqli_query($koneksi, "SET time_zone = '" . date('P') . "'");

    /* Jaring pengaman bila database belum lengkap diimpor: pastikan
       tabel settings ada + pengaturan bawaan terisi (tanpa menimpa). */
    mysqli_query($koneksi,
        "CREATE TABLE IF NOT EXISTS settings (
            setting_key   VARCHAR(60)  NOT NULL,
            setting_value VARCHAR(250) NOT NULL DEFAULT '',
            PRIMARY KEY (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

$SETTING_BAWAAN = array(
    'nama_sekolah'        => 'Sekolah Nusantara',
    'lama_pinjam_hari'    => '1',
    'notifikasi_otomatis' => '1',
    'wa_gateway_url'      => '',
    'wa_gateway_token'    => '',
    'cron_token'          => 'portal-cron',
    'tarif_denda'         => '0',
    'wa_notif_pinjam'     => '1',
    'wa_notif_kembali'    => '1',
    /* Sinkronisasi data Dapodik (presensi/admin/dapodik.php) */
    'sumber_data'         => 'manual',  /* manual = sistem saat ini | dapodik = sinkron */
    'dapodik_url'         => '',
    'dapodik_token'       => '',
    'dapodik_npsn'        => '',
    'dapodik_ep_jadwal'   => '/api/JadwalMengajar',  /* endpoint jadwal pelajaran (bila server Dapodik menyediakan) */
    /* GEOFENCING presensi (presensi/admin/titik_absen.php) */
    'geo_aktif'           => '0',       /* 1 = presensi hanya diterima dalam radius titik absen GPS */
    'geo_tanpa_gps'       => 'tolak',   /* tolak = wajib koordinat | terima = diterima & tercatat 'Tanpa GPS' */
    'geo_akurasi_maks'    => '150',     /* koordinat dengan akurasi (meter) lebih buruk dari ini dianggap tidak valid; 0 = tanpa batas */
    'geo_token_kios'      => '',        /* token perangkat kios gerbang resmi (boleh presensi tanpa GPS) */
    /* NOTIFIKASI WA orang tua saat anak presensi datang/pulang */
    'wa_notif_presensi'   => '1',       /* 1 = WA otomatis ke orang tua (akun Wali terhubung) setiap scan presensi */
);
if ($koneksi) {
    foreach ($SETTING_BAWAAN as $kunciBawaan => $nilaiBawaan) {
        mysqli_query($koneksi,
            "INSERT INTO settings (setting_key, setting_value) VALUES ('$kunciBawaan', '$nilaiBawaan')
             ON DUPLICATE KEY UPDATE setting_key = setting_key");
    }
}


/* ============================================================
 * JARING PENGAMAN SKEMA V2 (migrasi otomatis)
 * ------------------------------------------------------------
 * Database yang diimpor dari versi LAMA (tanpa menjalankan
 * upgrade-v2.sql) otomatis dilengkapi di sini: tabel WA/riwayat,
 * penanda tahap WA poin, log edit presensi, keputusan BK,
 * catatan wali kelas, dan kolom-kolom baru. Semua perintah aman
 * dijalankan berulang (CREATE IF NOT EXISTS + cek metadata).
 * ============================================================ */
function pastikan_skema_v2() {
    static $sudah = false;
    if ($sudah) { return; }
    $sudah = true;
    global $koneksi;

    /* ---------- Tabel-tabel versi 2 ---------- */
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS wa_log (
        id          INT(11)      NOT NULL AUTO_INCREMENT,
        aplikasi    VARCHAR(20)  NOT NULL DEFAULT '',
        jenis       VARCHAR(40)  NOT NULL DEFAULT '',
        tujuan_nama VARCHAR(120) DEFAULT NULL,
        tujuan_no   VARCHAR(20)  DEFAULT NULL,
        pesan       TEXT,
        status      ENUM('terkirim','gagal') NOT NULL DEFAULT 'terkirim',
        waktu       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_wa_waktu (waktu)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS presensi_poin_wa (
        id         INT(11)      NOT NULL AUTO_INCREMENT,
        user_id    INT(11)      NOT NULL,
        tahap      ENUM('wali','bk_sp1','bk_sp2') NOT NULL,
        poin_total INT(11)      NOT NULL DEFAULT 0,
        kirim_pada DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uk_poin_wa (user_id, tahap)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS presensi_edit_log (
        id        INT(11)      NOT NULL AUTO_INCREMENT,
        log_id    INT(11)      NOT NULL,
        ringkasan VARCHAR(255) NOT NULL,
        admin_id  INT(11)      DEFAULT NULL,
        waktu     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_pedit_log (log_id)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS bkuks_keputusan (
        id          INT(11)      NOT NULL AUTO_INCREMENT,
        user_id     INT(11)      NOT NULL,
        poin_total  INT(11)      NOT NULL DEFAULT 0,
        keputusan   ENUM('panggil','dibina') NOT NULL,
        catatan     TEXT,
        konselor_id INT(11)      DEFAULT NULL,
        surat_id    INT(11)      DEFAULT NULL,
        created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_kep_user (user_id)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS siakad_catatan_wali (
        id            INT(11)      NOT NULL AUTO_INCREMENT,
        kelas_id      INT(11)      NOT NULL,
        user_id       INT(11)      NOT NULL,
        jenis         ENUM('Bimbingan','Peringatan','Perkembangan','Lainnya') NOT NULL DEFAULT 'Bimbingan',
        isi           TEXT         NOT NULL,
        tindak_lanjut VARCHAR(255) DEFAULT NULL,
        wali_id       INT(11)      DEFAULT NULL,
        sumber        VARCHAR(20)  NOT NULL DEFAULT 'Wali Kelas' COMMENT 'Wali Kelas | Guru Wali',
        created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_cat_wali_user (user_id), KEY idx_cat_wali_kelas (kelas_id)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS guru_wali_siswa (
        id              INT(11)      NOT NULL AUTO_INCREMENT,
        guru_id         INT(11)      NOT NULL COMMENT 'admins.id guru wali pendamping',
        user_id         INT(11)      NOT NULL COMMENT 'users.id siswa binaan (satu guru wali per siswa)',
        tahun_ajaran_id INT(11)      DEFAULT NULL,
        catatan_tugas   VARCHAR(255) DEFAULT NULL COMMENT 'fokus pendampingan, opsional',
        created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uk_gw_user (user_id),
        KEY idx_gw_guru (guru_id)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS dapodik_log (
        id            INT(11)     NOT NULL AUTO_INCREMENT,
        jenis         VARCHAR(60) NOT NULL DEFAULT '',
        sumber        ENUM('file','api') NOT NULL DEFAULT 'file',
        jumlah_tambah INT(11)     NOT NULL DEFAULT 0,
        jumlah_update INT(11)     NOT NULL DEFAULT 0,
        jumlah_lewati INT(11)     NOT NULL DEFAULT 0,
        file_nama     VARCHAR(255) DEFAULT NULL,
        admin_id      INT(11)     DEFAULT NULL,
        created_at    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_dapodik_log_waktu (created_at)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    /* ---------- Titik absen GPS (geofencing presensi) ---------- */
    mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS presensi_titik (
        id           INT(11)       NOT NULL AUTO_INCREMENT,
        nama         VARCHAR(100)  NOT NULL,
        deskripsi    VARCHAR(255)  DEFAULT NULL,
        latitude     DECIMAL(10,7) NOT NULL DEFAULT 0,
        longitude    DECIMAL(10,7) NOT NULL DEFAULT 0,
        radius_meter INT(11)       NOT NULL DEFAULT 50,
        aktif        TINYINT(1)    NOT NULL DEFAULT 1,
        admin_id     INT(11)       DEFAULT NULL,
        created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    /* ---------- Kolom yang mungkin belum ada di database lama ---------- */
    $kolom_v2 = array(
        array('users', 'counseling_flag',
              "ALTER TABLE users ADD COLUMN counseling_flag TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = masuk antrean pendampingan BK'"),
        array('users', 'poin_pelanggaran',
              "ALTER TABLE users ADD COLUMN poin_pelanggaran INT(11) NOT NULL DEFAULT 0 COMMENT 'akumulasi poin minus (nilai negatif)'"),
        array('users', 'poin_prestasi',
              "ALTER TABLE users ADD COLUMN poin_prestasi INT(11) NOT NULL DEFAULT 0 COMMENT 'akumulasi poin plus'"),
        array('kelas', 'wali_id',
              "ALTER TABLE kelas ADD COLUMN wali_id INT(11) DEFAULT NULL COMMENT 'admins.id wali kelas'"),
        array('siakad_mapel', 'jp_mingguan',
              "ALTER TABLE siakad_mapel ADD COLUMN jp_mingguan INT(11) NOT NULL DEFAULT 2 COMMENT 'JP per minggu (beban jadwal bawaan mapel)'"),
        array('siakad_penugasan', 'jp_per_minggu',
              "ALTER TABLE siakad_penugasan ADD COLUMN jp_per_minggu INT(11) NOT NULL DEFAULT 2 COMMENT 'JP per minggu (bisa beda dari bawaan mapel)'"),
        array('siakad_catatan_wali', 'sumber',
              "ALTER TABLE siakad_catatan_wali ADD COLUMN sumber VARCHAR(20) NOT NULL DEFAULT 'Wali Kelas' COMMENT 'Wali Kelas | Guru Wali'"),
        array('users', 'dapodik_id',
              "ALTER TABLE users ADD COLUMN dapodik_id VARCHAR(64) DEFAULT NULL COMMENT 'UUID baris data di Dapodik (pencocokan sinkron)'"),
        array('kelas', 'dapodik_id',
              "ALTER TABLE kelas ADD COLUMN dapodik_id VARCHAR(64) DEFAULT NULL COMMENT 'UUID rombongan belajar di Dapodik'"),
        array('siakad_mapel', 'dapodik_id',
              "ALTER TABLE siakad_mapel ADD COLUMN dapodik_id VARCHAR(64) DEFAULT NULL COMMENT 'UUID mata pelajaran di Dapodik'"),
        array('admins', 'kode_kartu',
              "ALTER TABLE admins ADD COLUMN kode_kartu VARCHAR(50) DEFAULT NULL COMMENT 'kode kartu pegawai untuk login scan barcode (Code128)'"),
        /* Kolom geofencing scan DATANG */
        array('presensi_log', 'geo_d_lat',
              "ALTER TABLE presensi_log ADD COLUMN geo_d_lat DECIMAL(10,7) DEFAULT NULL COMMENT 'latitude GPS saat scan datang'"),
        array('presensi_log', 'geo_d_lng',
              "ALTER TABLE presensi_log ADD COLUMN geo_d_lng DECIMAL(10,7) DEFAULT NULL COMMENT 'longitude GPS saat scan datang'"),
        array('presensi_log', 'geo_d_akurasi',
              "ALTER TABLE presensi_log ADD COLUMN geo_d_akurasi SMALLINT DEFAULT NULL COMMENT 'akurasi GPS scan datang (meter)'"),
        array('presensi_log', 'geo_d_jarak',
              "ALTER TABLE presensi_log ADD COLUMN geo_d_jarak SMALLINT DEFAULT NULL COMMENT 'jarak ke titik absen saat scan datang (meter)'"),
        array('presensi_log', 'geo_d_titik_id',
              "ALTER TABLE presensi_log ADD COLUMN geo_d_titik_id INT(11) DEFAULT NULL COMMENT 'titik absen yang cocok saat scan datang'"),
        array('presensi_log', 'geo_d_status',
              "ALTER TABLE presensi_log ADD COLUMN geo_d_status VARCHAR(20) DEFAULT NULL COMMENT 'Dalam Radius / Tanpa GPS / Kios Resmi / Tanpa Titik'"),
        /* Kolom geofencing scan PULANG */
        array('presensi_log', 'geo_p_lat',
              "ALTER TABLE presensi_log ADD COLUMN geo_p_lat DECIMAL(10,7) DEFAULT NULL COMMENT 'latitude GPS saat scan pulang'"),
        array('presensi_log', 'geo_p_lng',
              "ALTER TABLE presensi_log ADD COLUMN geo_p_lng DECIMAL(10,7) DEFAULT NULL COMMENT 'longitude GPS saat scan pulang'"),
        array('presensi_log', 'geo_p_akurasi',
              "ALTER TABLE presensi_log ADD COLUMN geo_p_akurasi SMALLINT DEFAULT NULL COMMENT 'akurasi GPS scan pulang (meter)'"),
        array('presensi_log', 'geo_p_jarak',
              "ALTER TABLE presensi_log ADD COLUMN geo_p_jarak SMALLINT DEFAULT NULL COMMENT 'jarak ke titik absen saat scan pulang (meter)'"),
        array('presensi_log', 'geo_p_titik_id',
              "ALTER TABLE presensi_log ADD COLUMN geo_p_titik_id INT(11) DEFAULT NULL COMMENT 'titik absen yang cocok saat scan pulang'"),
        array('presensi_log', 'geo_p_status',
              "ALTER TABLE presensi_log ADD COLUMN geo_p_status VARCHAR(20) DEFAULT NULL COMMENT 'Dalam Radius / Tanpa GPS / Kios Resmi / Tanpa Titik'"),
        /* Kolom titik absen bila tabel presensi_titik dibuat versi lama
           (sebelum ada kolom deskripsi/admin_id) supaya simpan titik
           tidak pernah gagal "Unknown column" */
        array('presensi_titik', 'deskripsi',
              "ALTER TABLE presensi_titik ADD COLUMN deskripsi VARCHAR(255) DEFAULT NULL"),
        array('presensi_titik', 'latitude',
              "ALTER TABLE presensi_titik ADD COLUMN latitude DECIMAL(10,7) NOT NULL DEFAULT 0"),
        array('presensi_titik', 'longitude',
              "ALTER TABLE presensi_titik ADD COLUMN longitude DECIMAL(10,7) NOT NULL DEFAULT 0"),
        array('presensi_titik', 'radius_meter',
              "ALTER TABLE presensi_titik ADD COLUMN radius_meter INT(11) NOT NULL DEFAULT 50"),
        array('presensi_titik', 'aktif',
              "ALTER TABLE presensi_titik ADD COLUMN aktif TINYINT(1) NOT NULL DEFAULT 1"),
        array('presensi_titik', 'admin_id',
              "ALTER TABLE presensi_titik ADD COLUMN admin_id INT(11) DEFAULT NULL"),
    );
    foreach ($kolom_v2 as $k) {
        $tb  = $k[0];
        $cl  = $k[1];
        $sql = $k[2];
        $res = mysqli_query($koneksi,
            "SHOW COLUMNS FROM `" . $tb . "` LIKE '" . $cl . "'");
        if ($res && mysqli_num_rows($res) === 0) {
            mysqli_query($koneksi, $sql);
        }
    }

    /* ---------- Indeks unik kode kartu login staf (bila belum ada) ---------- */
    $res = mysqli_query($koneksi,
        "SHOW INDEX FROM admins WHERE Key_name = 'uk_admins_kode_kartu'");
    if ($res && mysqli_num_rows($res) === 0) {
        mysqli_query($koneksi,
            "ALTER TABLE admins ADD UNIQUE KEY uk_admins_kode_kartu (kode_kartu)");
    }

    /* ---------- setting_value harus MEDIUMTEXT (logo base64) ---------- */
    $res = mysqli_query($koneksi,
        "SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'settings'
           AND COLUMN_NAME = 'setting_value'");
    if ($res && ($baris = mysqli_fetch_assoc($res)) &&
        strtolower($baris['DATA_TYPE']) !== 'mediumtext') {
        mysqli_query($koneksi, "ALTER TABLE settings MODIFY setting_value MEDIUMTEXT NOT NULL");
    }
}
if ($koneksi) { pastikan_skema_v2(); }

/* ============================================================
 * HELPER DASAR
 * ============================================================ */

/* Escape output HTML (dipakai saat echo data dinamis) */
function e($teks) {
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

/* ============================================================
 * POLYFILL mbstring RINGAN
 * Bila server tidak memiliki ekstensi mbstring (beberapa paket
 * PHP/XAMPP), fungsi mb_* yang dipakai aplikasi tetap tersedia
 * lewat fallback UTF-8 aman (preg_split //u).
 * Bila ekstensi mbstring ada, blok ini tidak menimpa apa pun.
 * ============================================================ */
if (!function_exists('mb_strlen')) {
    function mb_partisi($teks) {
        $teks = (string) $teks;
        $pecah = @preg_split('//u', $teks, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($pecah)) { $pecah = str_split($teks); }
        return $pecah;
    }
    function mb_strlen($teks, $encoding = null) { return count(mb_partisi($teks)); }
    function mb_substr($teks, $mulai, $panjang = null, $encoding = null) {
        $pecah = mb_partisi($teks);
        $potong = ($panjang === null) ? array_slice($pecah, (int) $mulai) : array_slice($pecah, (int) $mulai, (int) $panjang);
        return implode('', $potong);
    }
    function mb_strtoupper($teks, $encoding = null) { return strtoupper((string) $teks); }
    function mb_strtolower($teks, $encoding = null) { return strtolower((string) $teks); }
    function mb_convert_encoding($teks, $ke, $dari = null) { return (string) $teks; }
}

/* Ambil satu nilai pengaturan, kembalikan default bila belum ada */
function get_setting($kunci, $default = '') {
    global $koneksi;
    $stmt = mysqli_prepare($koneksi, "SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
    if (!$stmt) { return $default; }
    mysqli_stmt_bind_param($stmt, 's', $kunci);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    return ($row && $row['setting_value'] !== '') ? $row['setting_value'] : $default;
}

/* Simpan / perbarui satu nilai pengaturan */
function simpan_setting($kunci, $nilai) {
    global $koneksi;
    $stmt = mysqli_prepare($koneksi,
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    if (!$stmt) { return false; }
    mysqli_stmt_bind_param($stmt, 'ss', $kunci, $nilai);
    return mysqli_stmt_execute($stmt);
}

/* ============================================================
 * IDENTITAS SEKOLAH (dipakai BERSAMA semua aplikasi + portal)
 * ------------------------------------------------------------
 * Disimpan di tabel settings dengan kunci:
 *   nama_sekolah, sekolah_npsn, sekolah_jenjang, sekolah_alamat,
 *   sekolah_telepon, sekolah_email, sekolah_website,
 *   sekolah_kepala, sekolah_kepala_nip, sekolah_motto,
 *   sekolah_logo  -> data-URL base64 (tampil di aplikasi mana pun
 *                    tanpa masalah jalur file)
 * Diubah lewat menu admin "Identitas Sekolah" di aplikasi mana
 * pun; perubahan otomatis berlaku di Portal & semua aplikasi.
 * ============================================================ */
function identitas_sekolah($segarkan = false) {
    static $cache = null;
    if ($cache !== null && !$segarkan) { return $cache; }
    $data = array(
        'nama_sekolah'       => 'Sekolah Nusantara',
        'sekolah_npsn'       => '',
        'sekolah_jenjang'    => '',
        'sekolah_alamat'     => '',
        'sekolah_telepon'    => '',
        'sekolah_email'      => '',
        'sekolah_website'    => '',
        'sekolah_kepala'     => '',
        'sekolah_kepala_nip' => '',
        'sekolah_motto'      => '',
        'sekolah_logo'       => '',
    );
    global $koneksi;
    if ($koneksi) {
        $q = mysqli_query($koneksi,
            "SELECT setting_key, setting_value FROM settings
             WHERE setting_key = 'nama_sekolah' OR setting_key LIKE 'sekolah\\_%'");
        if ($q) {
            while ($r = mysqli_fetch_assoc($q)) {
                if (isset($data[$r['setting_key']]) && $r['setting_value'] !== '') {
                    $data[$r['setting_key']] = $r['setting_value'];
                }
            }
        }
    }
    $cache = $data;
    return $cache;
}

/* Besarkan kolom settings.setting_value menjadi MEDIUMTEXT supaya
   logo base64 (data-URL) muat. Aman dipanggil berulang-ulang. */
function pastikan_kolom_identitas() {
    global $koneksi;
    if (!$koneksi) { return false; }
    return (bool) @mysqli_query($koneksi,
        "ALTER TABLE settings MODIFY setting_value MEDIUMTEXT NOT NULL");
}

/* Akhiri script dengan jawaban JSON (dipakai semua api/) */
function json_out($data) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

/* Nama hari dalam bahasa Indonesia: 1=Senin ... 6=Sabtu, 0/7=Minggu */
function nama_hari($nomor) {
    $daftar = array(1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu', 0 => 'Minggu');
    $nomor = (int) $nomor;
    return isset($daftar[$nomor]) ? $daftar[$nomor] : '';
}

/* Tanggal format Indonesia panjang: Senin, 05-12-2025 */
function tgl_id($tanggal, $dengan_hari = true) {
    if ($tanggal === null || $tanggal === '' || $tanggal === '0000-00-00') { return '-'; }
    $ts = strtotime($tanggal);
    if ($ts === false) { return '-'; }
    $teks = date('d-m-Y', $ts);
    return $dengan_hari ? nama_hari(date('N', $ts)) . ', ' . $teks : $teks;
}

/* Tanggal-waktu format Indonesia pendek (d-m-Y H:i) */
function format_tanggal($dt, $dengan_jam = true) {
    if ($dt === null || $dt === '' || $dt === '0000-00-00 00:00:00') { return '-'; }
    return date('d-m-Y' . ($dengan_jam ? ' H:i' : ''), strtotime($dt));
}

/* Format rupiah sederhana: 15000 -> "Rp 15.000" */
function format_rupiah($angka) {
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/* ============================================================
 * KODE OTOMATIS
 * Semua kode dibuat SISTEM (bukan diketik petugas). Sistem mencari
 * angka terbesar pada kode berawalan sama lalu menaikkan satu:
 *   Warga  : SIS-0001 (siswa), GUR-0001 (guru), STF-0001 (staf)
 *   Aset   : INV-0001 | Transaksi : TRX-0001 | Tiket : TKT-0001
 *   Buku   : BK-0001  (nomor eksemplar perpustakaan)
 * Bila identitas (NISN/NIP) diisi saat import/CRUD, kode kartu
 * warga memakai nilai tersebut langsung (barcode berbasis NISN/NIP).
 * ============================================================ */
function kode_otomatis($tabel, $kolom, $prefix, $panjang = 4) {
    global $koneksi;
    $tabel  = str_replace('`', '', $tabel);
    $kolom  = str_replace('`', '', $kolom);
    $prefix = str_replace(array("'", '-', ' '), '', $prefix);

    $maks = 0;
    $res  = mysqli_query($koneksi, "SELECT `$kolom` FROM `$tabel` WHERE `$kolom` LIKE '$prefix-%'");
    if ($res) {
        while ($row = mysqli_fetch_row($res)) {
            $bagian = explode('-', (string) $row[0]);
            $akhir  = end($bagian);
            if (preg_match('/^\d+$/', $akhir)) {
                $maks = max($maks, (int) $akhir);
            }
        }
    }
    return $prefix . '-' . str_pad($maks + 1, $panjang, '0', STR_PAD_LEFT);
}

function kode_warga_otomatis($jenis) {
    if ($jenis === 'Guru') { return kode_otomatis('users', 'kode_kartu', 'GUR'); }
    if ($jenis === 'Staf') { return kode_otomatis('users', 'kode_kartu', 'STF'); }
    return kode_otomatis('users', 'kode_kartu', 'SIS');
}
function kode_barang_otomatis()    { return kode_otomatis('items', 'kode_barang', 'INV'); }
function kode_transaksi_otomatis() { return kode_otomatis('transactions', 'kode_transaksi', 'TRX'); }
function kode_tiket_otomatis()     { return kode_otomatis('sarpras_tiket', 'kode', 'TKT'); }
function kode_buku_otomatis()      { return kode_otomatis('perpus_eksemplar', 'kode', 'BK'); }

/* ============================================================
 * LOGIN MULTI-PERAN + AUTO-UPGRADE PASSWORD
 * Tiga sumber akun:
 *   admins : akun STAFF (admin, kesiswaan, piket, kurikulum, guru,
 *            pustakawan, sarpras, kabeng, toolman, bk, uks)
 *   users  : akun SISWA (untuk booking BK mandiri & layanan perpus)
 *   wali   : akun ORANG TUA (portal wali multi-anak)
 * Password seed lama boleh plaintext; saat login benar, sistem
 * otomatis menyimpan versi password_hash() (bcrypt). Hash bcrypt
 * lama tetap diverifikasi normal.
 * ============================================================ */
function cek_password($plain, $stored, $tabel, $id, $kolom = 'password') {
    global $koneksi;
    if ($stored === null || $stored === '') { return false; }
    if (preg_match('/^\$2[axy]\$/', $stored)) {
        return password_verify($plain, $stored);
    }
    if (hash_equals((string) $stored, (string) $plain)) {
        $hashBaru = password_hash($plain, PASSWORD_DEFAULT);
        $tabel = str_replace('`', '', $tabel);
        $kolom = str_replace('`', '', $kolom);
        $stmt = mysqli_prepare($koneksi, "UPDATE `$tabel` SET `$kolom` = ? WHERE id = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'si', $hashBaru, $id);
            mysqli_stmt_execute($stmt);
        }
        return true;
    }
    return false;
}

/* ============================================================
 * LOGIN SCAN KARTU (barcode Code128 hasil tembakan scanner)
 * ------------------------------------------------------------
 * Mencocokkan kode kartu dengan akun login. Urutan pencarian:
 *   1. admins.kode_kartu  -> akun STAF SISTEM (admin/guru/staff).
 *      Kode ini diisi Administrator lewat menu "Akun Staf Sistem"
 *      (kolom Kode Kartu Login), boleh sama dengan kartu fisik
 *      pegawai (GUR-xxxx / STF-xxxx / NIP) karena kartu orangnya.
 *   2. users.kode_kartu   -> kartu warga sekolah:
 *      - jenis Siswa     -> akun SISWA (layanan mandiri aplikasi)
 *      - jenis Guru/Staf -> dicocokkan ke akun STAF SISTEM bernama
 *        sama (admins.nama), karena nama akun selalu diambil dari
 *        Data Guru / Staf saat akun dibuat.
 * Respons: array('tipe'=>'staf'|'siswa'|null, 'row'=>..., 'pesan'=>...)
 * ============================================================ */
function cari_akun_kartu($kode) {
    global $koneksi;
    $kode = trim((string) $kode);

    if ($kode === '') {
        return array('tipe' => null, 'row' => null,
            'pesan' => 'Kode kartu kosong. Tembak kartu dengan alat scan atau ketik kodenya lalu Enter.');
    }

    /* ---------- 1. Kartu yang sudah dihubungkan ke akun staf ---------- */
    $stmt = mysqli_prepare($koneksi,
        "SELECT id, username, nama, role FROM admins WHERE kode_kartu = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $kode);
        mysqli_stmt_execute($stmt);
        $staf = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($staf) {
            return array('tipe' => 'staf', 'row' => $staf, 'pesan' => '');
        }
    }

    /* ---------- 2. Kartu warga sekolah (tabel users) ---------- */
    $stmt = mysqli_prepare($koneksi,
        "SELECT id, kode_kartu, nama, identitas, jenis FROM users WHERE kode_kartu = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $kode);
        mysqli_stmt_execute($stmt);
        $warga = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($warga) {
            if ($warga['jenis'] === 'Siswa') {
                return array('tipe' => 'siswa', 'row' => $warga, 'pesan' => '');
            }
            /* Kartu pegawai: cari akun staf sistem dengan nama sama */
            $stmt2 = mysqli_prepare($koneksi,
                "SELECT id, username, nama, role FROM admins WHERE nama = ? LIMIT 1");
            if ($stmt2) {
                mysqli_stmt_bind_param($stmt2, 's', $warga['nama']);
                mysqli_stmt_execute($stmt2);
                $staf2 = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
                if ($staf2) {
                    return array('tipe' => 'staf', 'row' => $staf2, 'pesan' => '');
                }
            }
            return array('tipe' => null, 'row' => null,
                'pesan' => 'Kartu terbaca atas nama ' . e($warga['nama']) . ', tetapi akun login sistemnya '
                         . 'belum dihubungkan ke kartu ini. Minta Administrator mengisi kolom Kode Kartu Login di menu '
                         . 'Akun Staf Sistem, atau masuk dengan username &amp; password.');
        }
    }

    return array('tipe' => null, 'row' => null,
        'pesan' => 'Kartu tidak dikenali (tidak ada akun login dengan kode tersebut). '
                 . 'Gunakan username & password, atau hubungi Administrator.');
}

/* ============================================================
 * GEOFENCING PRESENSI - TITIK ABSEN GPS
 * ------------------------------------------------------------
 * Saat setting geo_aktif = 1, scan presensi (datang & pulang)
 * HANYA diterima bila koordinat GPS perangkat berada di dalam
 * radius salah satu titik absen aktif (tabel presensi_titik)
 * yang dikelola Administrator di menu "Titik Absen (GPS)".
 *
 * Alur validasi (geo_validasi_scan):
 *   1. Koordinat GPS tersedia & akurasi <= geo_akurasi_maks
 *      -> hitung jarak (rumus Haversine) ke tiap titik;
 *      titik terdekat menentukan: dalam radius = TERIMA,
 *      di luar radius = TOLAK (tip 'geo').
 *   2. Tanpa koordinat valid (GPS ditolak/tidak ada/akurasi
 *      buruk) -> diterima HANYA bila:
 *      - membawa token kios resmi (perangkat gerbang yang
 *        dipasang admin via tautan ?kios=..., status
 *        'Kios Resmi'), ATAU
 *      - setting geo_tanpa_gps = 'terima' (status 'Tanpa GPS',
 *        tetap tercatat untuk audit).
 *      Selain itu TOLAK (tip 'gps').
 *   3. Geofencing aktif tapi belum ada titik -> diterima dengan
 *      status 'Tanpa Titik' agar sekolah tidak terkunci seluruhnya
 *      sebelum admin sempat mengisi titik.
 *
 * Semua keputusan kalkulasi dilakukan DI SERVER; angka dari
 * browser hanya input (tidak bisa mengaku "dalam radius").
 * ============================================================ */

/* Apakah geofencing presensi aktif? */
function geo_aktif() {
    return get_setting('geo_aktif', '0') === '1';
}

/* Daftar titik absen aktif: array( array('id'=>..,'nama'=>..,
   'latitude'=>..,'longitude'=>..,'radius_meter'=>..), ... ) */
function geo_daftar_titik($hanya_aktif = true) {
    global $koneksi;
    $hasil = array();
    if (!$koneksi) { return $hasil; }
    $res = mysqli_query($koneksi,
        "SELECT id, nama, latitude, longitude, radius_meter
         FROM presensi_titik" . ($hanya_aktif ? " WHERE aktif = 1" : "") . "
         ORDER BY nama ASC");
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $hasil[] = array(
                'id'           => (int) $r['id'],
                'nama'         => $r['nama'],
                'latitude'     => (float) $r['latitude'],
                'longitude'    => (float) $r['longitude'],
                'radius_meter' => (int) $r['radius_meter'],
            );
        }
    }
    return $hasil;
}

/* Jarak dua koordinat (meter) dengan rumus Haversine */
function geo_haversine($lat1, $lng1, $lat2, $lng2) {
    $R  = 6371000.0; /* radius bumi (meter) */
    $radLat1 = deg2rad((float) $lat1);
    $radLat2 = deg2rad((float) $lat2);
    $dLat    = deg2rad((float) $lat2 - (float) $lat1);
    $dLng    = deg2rad((float) $lng2 - (float) $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2)
       + cos($radLat1) * cos($radLat2) * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
    return $R * $c;
}

/* Validasi satu scan terhadap titik absen.
   $lat/$lng  : koordinat dari perangkat (NULL bila tidak ada)
   $akurasi   : akurasi GPS perangkat dalam meter (NULL bila tidak ada)
   $token     : token kios dari localStorage perangkat ('' bila tidak ada)
   Kembalikan: array('ok','status','titik_id','titik_nama','jarak',
                     'radius','pesan') */
function geo_validasi_scan($lat, $lng, $akurasi, $token) {
    $hasil = array(
        'ok' => false, 'status' => '', 'titik_id' => null, 'titik_nama' => '',
        'jarak' => null, 'radius' => null, 'pesan' => '',
    );

    /* Geofencing nonaktif: terima apa adanya (tanpa jejak geo) */
    if (geo_aktif() !== true) {
        $hasil['ok'] = true;
        return $hasil;
    }

    $titik = geo_daftar_titik();
    if (count($titik) === 0) {
        /* Belum ada titik: jangan mengunci seluruh sekolah */
        $hasil['ok'] = true;
        $hasil['status'] = 'Tanpa Titik';
        $hasil['pesan'] = 'Geofencing aktif tetapi belum ada titik absen. '
            . 'Atur titik absen di menu admin "Titik Absen (GPS)".';
        return $hasil;
    }

    $akurasiMaks    = max(0, (int) get_setting('geo_akurasi_maks', '150'));
    $koordinatValid = ($lat !== null && $lng !== null)
        && ($akurasiMaks === 0 || $akurasi === null || (int) $akurasi <= $akurasiMaks);

    /* ---------- 1. Koordinat tersedia -> hitung jarak ---------- */
    if ($koordinatValid) {
        $terdekat = null;
        foreach ($titik as $t) {
            $jarak = geo_haversine($lat, $lng, $t['latitude'], $t['longitude']);
            if ($terdekat === null || $jarak < $terdekat['jarak']) {
                $terdekat = array('titik' => $t, 'jarak' => $jarak);
            }
        }
        $hasil['jarak']     = (int) round($terdekat['jarak']);
        $hasil['radius']    = (int) $terdekat['titik']['radius_meter'];
        $hasil['titik_nama'] = $terdekat['titik']['nama'];

        if ($terdekat['jarak'] <= (float) $terdekat['titik']['radius_meter']) {
            $hasil['ok']       = true;
            $hasil['status']   = 'Dalam Radius';
            $hasil['titik_id'] = (int) $terdekat['titik']['id'];
            $hasil['pesan']    = 'Lokasi terverifikasi di titik "' . $terdekat['titik']['nama']
                               . '" (jarak ' . $hasil['jarak'] . ' m).';
            return $hasil;
        }

        $hasil['status'] = 'Luar Radius';
        $hasil['pesan']  = 'Anda berada ' . $hasil['jarak'] . ' m dari titik terdekat "'
            . $terdekat['titik']['nama'] . '" (radius ' . $hasil['radius'] . ' m). '
            . 'Presensi hanya dapat dilakukan di titik yang ditentukan sekolah.';
        return $hasil;
    }

    /* ---------- 2. Tanpa koordinat valid ---------- */
    $tokenSet = trim((string) get_setting('geo_token_kios', ''));
    if ($tokenSet !== '' && is_string($token) && $token !== ''
        && hash_equals($tokenSet, trim((string) $token))) {
        $hasil['ok']     = true;
        $hasil['status'] = 'Kios Resmi';
        $hasil['pesan']  = 'Presensi diterima dari perangkat kios gerbang resmi.';
        return $hasil;
    }
    if (get_setting('geo_tanpa_gps', 'tolak') === 'terima') {
        $hasil['ok']     = true;
        $hasil['status'] = 'Tanpa GPS';
        $hasil['pesan']  = 'Presensi diterima tanpa koordinat GPS (tercatat untuk audit).';
        return $hasil;
    }

    $hasil['status'] = 'Tanpa GPS';
    $hasil['pesan']  = 'Lokasi GPS tidak tersedia (atau akurasinya buruk). Presensi hanya dapat '
        . 'dilakukan di titik absen yang ditentukan sekolah: izinkan akses lokasi pada browser '
        . 'perangkat Anda, atau gunakan kios gerbang resmi.';
    return $hasil;
}

/* Badge status geofencing untuk tabel audit (admin).
   Memakai badge_pill() dari admin/_init.php; aman dipanggil
   dari halaman mana pun karena fallback badge polos. */
function badge_geo_status($status) {
    if (!function_exists('badge_pill')) {
        return '<span class="badge border-slate-300 text-slate-600 bg-slate-50">' . htmlspecialchars((string) $status) . '</span>';
    }
    if ($status === 'Dalam Radius') { return badge_pill('Dalam Radius', 'emerald'); }
    if ($status === 'Kios Resmi')   { return badge_pill('Kios Resmi', 'cyan'); }
    if ($status === 'Tanpa GPS')    { return badge_pill('Tanpa GPS', 'amber'); }
    if ($status === 'Tanpa Titik')  { return badge_pill('Tanpa Titik', 'violet'); }
    if ($status === 'Luar Radius')  { return badge_pill('Luar Radius', 'rose'); }
    return badge_pill((string) $status, 'slate');
}

/* ============================================================
 * IMPORT CSV & XLSX (untuk import massal warga sekolah & TP)
 * baca_csv($path)  : baris pertama dianggap judul kolom.
 *   Mengembalikan array baris assoc. Pemisah otomatis ; atau ,
 * baca_xlsx($path) : membaca sheet pertama file .xlsx (zip+xml,
 *   tanpa library). Baris pertama dianggap judul kolom.
 * Keduanya mengembalikan array('ok'=>true,'data'=>[...]) atau
 * array('ok'=>false,'pesan'=>'...').
 * ============================================================ */
function baca_csv($path) {
    $isi = @file_get_contents($path);
    if ($isi === false) { return array('ok' => false, 'pesan' => 'File CSV tidak dapat dibaca.'); }
    /* Hilangkan BOM UTF-8 */
    $isi = preg_replace('/^\xEF\xBB\xBF/', '', $isi);
    $baris = preg_split('/\r\n|\r|\n/', $isi);
    /* Deteksi pemisah: ; lebih banyak dari , ? */
    $jumlahSemi = substr_count($isi, ';');
    $jumlahKoma = 0;
    foreach ($baris as $b) { $jumlahKoma += preg_match_all('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $b); }
    $pemisah = ($jumlahSemi >= $jumlahKoma) ? ';' : ',';

    $hasil = array();
    $header = null;
    foreach ($baris as $baris_i) {
        if (trim($baris_i) === '') { continue; }
        $sel = str_getcsv($baris_i, $pemisah, '"', '\\');
        if ($header === null) {
            $header = array_map(function ($h) { return strtolower(trim((string) $h)); }, $sel);
            continue;
        }
        $barisAssoc = array();
        foreach ($header as $i => $kol) {
            $barisAssoc[$kol] = isset($sel[$i]) ? trim((string) $sel[$i]) : '';
        }
        $hasil[] = $barisAssoc;
    }
    if ($header === null) { return array('ok' => false, 'pesan' => 'File CSV kosong.'); }
    return array('ok' => true, 'data' => $hasil);
}

function kolom_xlsx($ref) {
    /* "C5" -> indeks kolom 2 */
    preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
    if (!isset($m[1])) { return 0; }
    $kolom = 0;
    foreach (str_split($m[1]) as $huruf) {
        $kolom = $kolom * 26 + (ord($huruf) - 64);
    }
    return $kolom - 1;
}

function baca_xlsx($path) {
    if (!class_exists('ZipArchive')) {
        return array('ok' => false, 'pesan' => 'Ekstensi PHP ZipArchive tidak aktif. Gunakan file CSV sebagai gantinya (Excel: Save As -> CSV).');
    }
    $zip = new ZipArchive();
    $buka = $zip->open($path);
    if ($buka !== true) { return array('ok' => false, 'pesan' => 'File .xlsx tidak dapat dibuka. Pastikan format benar (Excel 2007+).'); }

    /* 1. Baca sharedStrings.xml (tabel teks bersama) */
    $stringBersama = array();
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $xml = @simplexml_load_string($ss);
        if ($xml !== false) {
            foreach ($xml->si as $si) {
                $teks = '';
                if (isset($si->t)) {
                    $teks = (string) $si->t;
                } else {
                    foreach ($si->r as $r) { $teks .= (string) $r->t; }
                }
                $stringBersama[] = $teks;
            }
        }
    }

    /* 2. Cari nama sheet pertama dari workbook.xml */
    $namaSheet = 'xl/worksheets/sheet1.xml';
    $wb = $zip->getFromName('xl/workbook.xml');
    if ($wb !== false) {
        $xmlWb = @simplexml_load_string($wb);
        if ($xmlWb !== false && isset($xmlWb->sheets->sheet)) {
            $sheetPertama = $xmlWb->sheets->sheet[0];
            $rid = (string) $sheetPertama->attributes('r', true)->id;
            if ($rid !== '') {
                foreach ($xmlWb->declarations ?: array() as $d) { /* no-op, jaga kompatibilitas */ }
                $rels = @simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
                if ($rels !== false) {
                    foreach ($rels->Relationship as $rel) {
                        if ((string) $rel->Id === $rid) {
                            $target = ltrim((string) $rel->Target, '/');
                            if (strpos($target, 'xl/') !== 0) { $target = 'xl/' . $target; }
                            $namaSheet = $target;
                            break;
                        }
                    }
                }
            }
        }
    }

    /* 3. Baca sheet */
    $sheet = $zip->getFromName($namaSheet);
    $zip->close();
    if ($sheet === false) { return array('ok' => false, 'pesan' => 'Sheet pertama tidak ditemukan dalam file .xlsx.'); }
    $xml = @simplexml_load_string($sheet);
    if ($xml === false) { return array('ok' => false, 'pesan' => 'Isi sheet .xlsx tidak dapat dibaca.'); }

    $barisData = array();
    foreach ($xml->sheetData->row as $row) {
        $selBaris = array();
        foreach ($row->c as $c) {
            $idx = kolom_xlsx((string) $c['r']);
            $tipe = (string) $c['t'];
            $nilai = '';
            if ($tipe === 's' && isset($c->v)) {
                $i = (int) $c->v;
                $nilai = isset($stringBersama[$i]) ? $stringBersama[$i] : '';
            } elseif ($tipe === 'inlineStr' && isset($c->is->t)) {
                $nilai = (string) $c->is->t;
            } elseif (isset($c->v)) {
                $nilai = (string) $c->v;
            }
            $selBaris[$idx] = trim($nilai);
        }
        if ($selBaris) {
            $maks = max(array_keys($selBaris));
            $lengkap = array();
            for ($i = 0; $i <= $maks; $i++) {
                $lengkap[$i] = isset($selBaris[$i]) ? $selBaris[$i] : '';
            }
            $barisData[] = $lengkap;
        }
    }
    if (count($barisData) === 0) { return array('ok' => false, 'pesan' => 'File .xlsx kosong.'); }

    $header = array_map(function ($h) { return strtolower(trim((string) $h)); }, $barisData[0]);
    $hasil = array();
    for ($i = 1; $i < count($barisData); $i++) {
        $barisAssoc = array();
        foreach ($header as $j => $kol) {
            $barisAssoc[$kol] = isset($barisData[$i][$j]) ? (string) $barisData[$i][$j] : '';
        }
        $hasil[] = $barisAssoc;
    }
    return array('ok' => true, 'data' => $hasil);
}

/* ============================================================
 * UPLOAD FOTO (validasi tipe gambar + ukuran maksimum)
 * Kompresi besar dilakukan di browser (assets/app.js -> kompresFoto)
 * agar ukuran file sampai server sudah <= 250 KB.
 * ============================================================ */
function simpan_foto($file, $subfolder, $maksKB = 400) {
    if (!isset($file) || !is_array($file) || $file['error'] !== UPLOAD_ERR_OK) { return null; }
    if ($file['size'] <= 0 || $file['size'] > $maksKB * 1024) { return null; }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) { return null; }
    $mime = isset($info['mime']) ? $info['mime'] : '';
    $boleh = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp');
    if (!isset($boleh[$mime])) { return null; }

    $dir = dirname(__DIR__) . '/uploads/' . $subfolder;
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.' . $boleh[$mime];
    $tujuan = $dir . '/' . $nama;
    if (!move_uploaded_file($file['tmp_name'], $tujuan)) { return null; }
    return 'uploads/' . $subfolder . '/' . $nama;
}

/* Hapus file foto lama (aman bila tidak ada) */
function hapus_foto($pathRelatif) {
    if ($pathRelatif === null || $pathRelatif === '') { return; }
    $path = dirname(__DIR__) . '/' . $pathRelatif;
    if (strpos(realpath(dirname($path)) . '', (string) realpath(dirname(__DIR__))) === 0 && is_file($path)) {
        @unlink($path);
    }
}

/* ============================================================
 * WHATSAPP: nomor, tautan wa.me, dan WA GATEWAY (opsional)
 * ============================================================ */

/* Rapikan nomor ke format internasional tanpa + (62812...) */
/* ============================================================
 * Helper WHATSAPP - RIWAYAT & ALUR POIN (dipakai semua aplikasi)
 * ------------------------------------------------------------
 * - wa_log                 : tabel riwayat semua WA keluar
 * - wa_log_tersedia()      : cek tabel wa_log ada (sekali per request)
 * - wa_catat()             : catat 1 baris riwayat WA
 * - nomor_wa_bk()          : nomor WA Guru BK (admins.role='bk',
 *                            fallback setting 'wa_bk_nomor')
 * - wa_orangtua_siswa()    : nomor WA orang tua siswa
 *                            (wali_anak -> wali.no_wa, fallback
 *                            users.darurat_no)
 * - guru_wali_dari_siswa() : daftar guru wali pendamping siswa
 *                            (tabel guru_wali_siswa)
 * - guru_wali_nama_siswa() : nama guru wali (untuk tampilan)
 * - kirim_wa_log()         : kirim_wa_gateway + catat riwayat
 * - poin_proses_wa_ambang(): WA OTOMATIS saat poin pelanggaran
 *   siswa melewati ambang (dipanggil dari presensi poin_log):
 *     tahap 'wali'   : WA Wali Kelas + GURU WALI pendamping
 *                      untuk pembinaan awal (sebelum ambang
 *                      tindakan BK, jarak diatur setting 'ew_wali')
 *     tahap 'bk_sp1' : WA Guru BK + Siswa + Orang Tua + Guru Wali
 *                      (pemberitahuan, TIDAK memanggil orang tua)
 *     tahap 'bk_sp2' : WA ulang saat mencapai ambang SP2
 *   Setiap tahap dikirim SEKALI per siswa (tabel presensi_poin_wa).
 * ============================================================ */

function wa_log_tersedia() {
    global $koneksi;
    static $siap = null;
    if ($siap === null) {
        if (!is_object($koneksi)) { $siap = false; return $siap; }
        $q = mysqli_query($koneksi,
            "SHOW TABLES LIKE 'wa_log'");
        $siap = ($q && mysqli_num_rows($q) > 0) ? true : false;
    }
    return $siap;
}

function wa_catat($aplikasi, $jenis, $nama, $no, $pesan, $status = 'terkirim') {
    global $koneksi;
    if (!wa_log_tersedia()) { return; }
    $stmt = mysqli_prepare($koneksi,
        "INSERT INTO wa_log (aplikasi, jenis, tujuan_nama, tujuan_no, pesan, status)
         VALUES (?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ssssss', $aplikasi, $jenis, $nama, $no, $pesan, $status);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function nomor_wa_bk() {
    global $koneksi;
    $no = '';
    $q = mysqli_query($koneksi,
        "SELECT nama, no_wa FROM admins
         WHERE role = 'bk' AND no_wa IS NOT NULL AND no_wa <> ''
         ORDER BY id ASC LIMIT 1");
    if ($q && mysqli_num_rows($q) > 0) {
        $r = mysqli_fetch_assoc($q);
        return array('nama' => $r['nama'], 'no' => nomor_wa($r['no_wa']));
    }
    $fallback = trim((string) get_setting('wa_bk_nomor', ''));
    if ($fallback !== '') {
        return array('nama' => 'Guru BK', 'no' => nomor_wa($fallback));
    }
    return array('nama' => 'Guru BK', 'no' => '');
}

function wa_orangtua_siswa($user_id, &$nama_wali = null) {
    global $koneksi;
    $stmt = mysqli_prepare($koneksi,
        "SELECT w.nama, w.no_wa
         FROM wali_anak wa
         JOIN wali w ON w.id = wa.wali_id
         WHERE wa.user_id = ? AND w.no_wa IS NOT NULL AND w.no_wa <> ''
         LIMIT 1");
    $nama_wali = null;
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($r) {
            $nama_wali = $r['nama'];
            return nomor_wa($r['no_wa']);
        }
    }
    /* Fallback: kontak darurat pada data siswa */
    $stmt = mysqli_prepare($koneksi,
        "SELECT darurat_nama, darurat_no FROM users WHERE id = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $user_id);
        mysqli_stmt_execute($stmt);
        $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($r && $r['darurat_no'] !== null && $r['darurat_no'] !== '') {
            $nama_wali = ($r['darurat_nama'] !== null && $r['darurat_nama'] !== '') ? $r['darurat_nama'] : 'Kontak Darurat';
            return nomor_wa($r['darurat_no']);
        }
    }
    return '';
}

/* ============================================================
 * GURU WALI PENDAMPING
 * ------------------------------------------------------------
 * Guru wali = guru pembimbing yang mendampingi SEJUMLAH siswa
 * tertentu (bukan per rombel seperti wali kelas). Tugasnya
 * mengikuti konsep guru wali pemerintah: pendampingan akademik
 * & karakter, pemantauan perkembangan, dan komunikasi dengan
 * orang tua. Penugasan dikelola Waka Kurikulum pada aplikasi
 * SIAKAD (menu Guru Wali, tabel guru_wali_siswa).
 * Setiap pelanggaran/aktivitas poin siswa binaan juga
 * dinotifikasikan ke guru wali, layaknya wali kelas.
 * ============================================================ */

/* Daftar guru wali pendamping seorang siswa ->
   array( array('id'=>..,'nama'=>..,'no_wa'=>..), ... ) */
function guru_wali_dari_siswa($user_id) {
    global $koneksi;
    $hasil = array();
    $q = mysqli_query($koneksi, "SHOW TABLES LIKE 'guru_wali_siswa'");
    if (!$q || mysqli_num_rows($q) === 0) { return $hasil; }
    $stmt = mysqli_prepare($koneksi,
        "SELECT a.id, a.nama, a.no_wa
         FROM guru_wali_siswa gw
         JOIN admins a ON a.id = gw.guru_id
         WHERE gw.user_id = ?
         ORDER BY a.nama ASC");
    if (!$stmt) { return $hasil; }
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $hasil[] = array(
            'id'    => (int) $r['id'],
            'nama'  => $r['nama'],
            'no_wa' => ($r['no_wa'] !== null && $r['no_wa'] !== '') ? nomor_wa($r['no_wa']) : '',
        );
    }
    mysqli_stmt_close($stmt);
    return $hasil;
}

/* Nama-nama guru wali siswa (untuk tampilan) -> string */
function guru_wali_nama_siswa($user_id) {
    $daftar = guru_wali_dari_siswa($user_id);
    $nama = array();
    foreach ($daftar as $g) { $nama[] = $g['nama']; }
    return count($nama) > 0 ? implode(', ', $nama) : '';
}

function kirim_wa_log($aplikasi, $jenis, $nama, $no, $pesan) {
    if ($no === null || $no === '') {
        wa_catat($aplikasi, $jenis, $nama, '-', $pesan, 'gagal');
        return false;
    }
    $gagal = null;
    $ok = kirim_wa_gateway($no, $pesan, $gagal);
    wa_catat($aplikasi, $jenis, $nama, $no, $pesan, $ok ? 'terkirim' : 'gagal');
    return $ok;
}

function poin_tahap_sudah($user_id, $tahap) {
    global $koneksi;
    if (!wa_log_tersedia()) { return false; }
    $q = mysqli_query($koneksi, "SHOW TABLES LIKE 'presensi_poin_wa'");
    if (!$q || mysqli_num_rows($q) === 0) { return false; }
    $stmt = mysqli_prepare($koneksi,
        "SELECT 1 FROM presensi_poin_wa WHERE user_id = ? AND tahap = ? LIMIT 1");
    if (!$stmt) { return false; }
    mysqli_stmt_bind_param($stmt, 'is', $user_id, $tahap);
    mysqli_stmt_execute($stmt);
    $ada = mysqli_num_rows(mysqli_stmt_get_result($stmt)) > 0;
    mysqli_stmt_close($stmt);
    return $ada;
}

function poin_tahap_tandai($user_id, $tahap, $poin_total) {
    global $koneksi;
    $q = mysqli_query($koneksi, "SHOW TABLES LIKE 'presensi_poin_wa'");
    if (!$q || mysqli_num_rows($q) === 0) { return; }
    $stmt = mysqli_prepare($koneksi,
        "INSERT IGNORE INTO presensi_poin_wa (user_id, tahap, poin_total) VALUES (?, ?, ?)");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'isi', $user_id, $tahap, $poin_total);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function poin_proses_wa_ambang($user_id, $total_pelanggaran) {
    global $koneksi;
    $total = (int) $total_pelanggaran;

    if ((int) get_setting('wa_poin_aktif', '1') !== 1) { return array(); }

    $sp1     = (int) get_setting('ew_sp1', '-25');
    $sp2     = (int) get_setting('ew_sp2', '-50');
    $ew_wali = (int) get_setting('ew_wali', '-15');

    /* Data siswa + kelas (wali_id) */
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.nama, u.no_wa, k.nama AS kelas_nama, k.wali_id
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.id = ? LIMIT 1");
    if (!$stmt) { return array(); }
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $d = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$d) { return array(); }

    $nama_siswa = $d['nama'];
    $kelas_nama = ($d['kelas_nama'] !== null && $d['kelas_nama'] !== '') ? $d['kelas_nama'] : '-';
    $info = array();

    /* ---------- Wali kelas (untuk WA tahap 'wali') ---------- */
    $nama_wali_kelas = null;
    $no_wali_kelas   = '';
    if ($d['wali_id'] !== null && (int) $d['wali_id'] > 0) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT nama, no_wa FROM admins WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $d['wali_id']);
        mysqli_stmt_execute($stmt);
        $wk = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($wk) {
            $nama_wali_kelas = $wk['nama'];
            $no_wali_kelas   = ($wk['no_wa'] !== null && $wk['no_wa'] !== '') ? nomor_wa($wk['no_wa']) : '';
        }
    }

    /* ---------- TAHAP 1: pembinaan awal oleh Wali Kelas ---------- */
    $tahapWaliBelum = !poin_tahap_sudah($user_id, 'wali'); /* dicek SEBELUM ditandai agar WA guru wali tidak ikut terlewat */
    if ($total <= $ew_wali && $total > $sp1
            && $tahapWaliBelum && $no_wali_kelas !== '') {
        $pesan = "Pemberitahuan Kedisiplinan\n\n"
            . "Assalamualaikum, Bapak/Ibu " . $nama_wali_kelas . ".\n\n"
            . "Ananda " . $nama_siswa . " (" . $kelas_nama . ") memiliki akumulasi poin pelanggaran "
            . $total . " poin.\n\n"
            . "Poin tersebut mendekati ambang tindakan Guru BK (" . $sp1 . " poin). "
            . "Mohon dilakukan pembinaan di tingkat kelas terlebih dahulu.\n\n"
            . "-- Sistem Portal Sekolah";
        $ok = kirim_wa_log('presensi', 'WA Wali Kelas', $nama_wali_kelas, $no_wali_kelas, $pesan);
        poin_tahap_tandai($user_id, 'wali', $total);
        $info[] = $ok
            ? 'WA pembinaan awal terkirim ke <b>Wali Kelas ' . e($nama_wali_kelas) . '</b>.'
            : 'WA pembinaan awal ke Wali Kelas <b>GAGAL</b> (cek pengaturan gateway WA).';
    }

    /* ---------- GURU WALI PENDAMPING: WA pembinaan awal ----------
       Bersamaan dengan tahap wali kelas: guru wali siswa binaan
       juga menerima pemberitahuan agar ikut membina (mirip wali
       kelas). Bila guru wali = wali kelas, tidak dikirim ulang. */
    if ($total <= $ew_wali && $total > $sp1 && $tahapWaliBelum) {
        foreach (guru_wali_dari_siswa($user_id) as $gw) {
            if ((int) $gw['id'] === (int) $d['wali_id']) { continue; }
            $pesan_gw = "Pemberitahuan Kedisiplinan\n\n"
                . "Assalamualaikum, Bapak/Ibu " . $gw['nama'] . " (Guru Wali).\n\n"
                . "Ananda binaan " . $nama_siswa . " (" . $kelas_nama . ") memiliki akumulasi poin pelanggaran "
                . $total . " poin.\n\n"
                . "Poin tersebut mendekati ambang tindakan Guru BK (" . $sp1 . " poin). "
                . "Sebagai Guru Wali, mohon lakukan pendampingan dan pembinaan awal\n"
                . "bersama Wali Kelas kelas " . $kelas_nama . ".\n\n"
                . "-- Sistem Portal Sekolah";
            $ok = kirim_wa_log('presensi', 'WA Guru Wali', $gw['nama'], $gw['no_wa'], $pesan_gw);
            $info[] = ($gw['no_wa'] === '')
                ? 'WA pembinaan awal ke Guru Wali <b>' . e($gw['nama']) . '</b> GAGAL (nomor WA akun belum diisi).'
                : ($ok ? 'WA pembinaan awal terkirim ke <b>Guru Wali ' . e($gw['nama']) . '</b>.'
                       : 'WA pembinaan awal ke Guru Wali <b>' . e($gw['nama']) . '</b> <b>GAGAL</b> (cek pengaturan gateway WA).');
        }
    }

    /* ---------- TAHAP 2: ambang tindakan BK (SP1) ---------- */
    if ($total <= $sp1 && !poin_tahap_sudah($user_id, 'bk_sp1')) {
        $bk = nomor_wa_bk();

        if ($bk['no'] !== '') {
            $pesan_bk = "Notifikasi Early Warning BK\n\n"
                . "Siswa: " . $nama_siswa . " (" . $kelas_nama . ")\n"
                . "Akumulasi poin pelanggaran: " . $total . " poin (ambang SP1: " . $sp1 . ").\n\n"
                . "Siswa telah masuk antrean pembinaan BK pada aplikasi Presensi & Kedisiplinan. "
                . "Silakan lakukan pendampingan/konseling, lalu tentukan keputusan pemanggilan orang tua "
                . "pada menu Panggilan Orang Tua (aplikasi BK & UKS).\n\n"
                . "-- Sistem Portal Sekolah";
            $ok = kirim_wa_log('presensi', 'WA Guru BK', $bk['nama'], $bk['no'], $pesan_bk);
            $info[] = $ok
                ? 'WA notifikasi terkirim ke <b>Guru BK (' . e($bk['nama']) . ')</b>.'
                : 'WA ke Guru BK <b>GAGAL</b> (cek pengaturan gateway WA).';
        }

        if ($d['no_wa'] !== null && $d['no_wa'] !== '') {
            $pesan_siswa = "Pemberitahuan Kedisiplinan\n\n"
                . "Ananda " . $nama_siswa . " (" . $kelas_nama . ") memiliki akumulasi poin pelanggaran "
                . $total . " poin.\n\n"
                . "Sekarang Anda masuk antrean pembinaan Guru BK. Mohon mengikuti sesi pendampingan "
                . "sesuai jadwal yang diinformasikan sekolah.\n\n"
                . "-- Sistem Portal Sekolah";
            $ok = kirim_wa_log('presensi', 'WA Siswa', $nama_siswa, nomor_wa($d['no_wa']), $pesan_siswa);
            $info[] = $ok ? 'WA pemberitahuan terkirim ke <b>siswa</b>.'
                          : 'WA ke siswa <b>gagal</b> (nomor tidak valid / gateway belum diatur).';
        }

        $nama_wali = null;
        $no_ortu   = wa_orangtua_siswa($user_id, $nama_wali);
        if ($no_ortu !== '') {
            $pesan_ortu = "Pemberitahuan Kedisiplinan\n\n"
                . "Assalamualaikum, Bapak/Ibu.\n\n"
                . "Kami memberitahukan bahwa ananda " . $nama_siswa . " (" . $kelas_nama . ") "
                . "memiliki akumulasi poin pelanggaran " . $total . " poin.\n\n"
                . "Saat ini sekolah sedang melakukan pembinaan melalui Guru BK. "
                . "Kedatangan orang tua BELUM diharuskan. Bila diperlukan, sekolah akan mengirimkan "
                . "surat undangan resmi setelah pembinaan awal dilakukan.\n\n"
                . "Mohon dukungan Bapak/Ibu untuk membimbing ananda di rumah.\n\n"
                . "-- Sistem Portal Sekolah";
            $ok = kirim_wa_log('presensi', 'WA Orang Tua', ($nama_wali !== null ? $nama_wali : 'Orang Tua'), $no_ortu, $pesan_ortu);
            $info[] = $ok ? 'WA pemberitahuan terkirim ke <b>orang tua/wali</b>.'
                          : 'WA ke orang tua <b>gagal</b> (nomor tidak valid / gateway belum diatur).';
        }

        /* Guru Wali pendamping ikut diberitahu saat ambang SP1 */
        foreach (guru_wali_dari_siswa($user_id) as $gw) {
            if ((int) $gw['id'] === (int) $d['wali_id']) { continue; }
            $pesan_gw = "Notifikasi Early Warning BK\n\n"
                . "Assalamualaikum, Bapak/Ibu " . $gw['nama'] . " (Guru Wali).\n\n"
                . "Ananda binaan " . $nama_siswa . " (" . $kelas_nama . ") mencapai akumulasi poin pelanggaran "
                . $total . " poin (ambang SP1: " . $sp1 . ").\n\n"
                . "Siswa telah masuk antrean pembinaan Guru BK. Sebagai Guru Wali pendamping,\n"
                . "mohon berikan pendampingan intensif kepada ananda dan koordinasi dengan\n"
                . "Wali Kelas serta Guru BK.\n\n"
                . "-- Sistem Portal Sekolah";
            kirim_wa_log('presensi', 'WA Guru Wali SP1', $gw['nama'], $gw['no_wa'], $pesan_gw);
            $info[] = 'WA notifikasi SP1 terkirim ke <b>Guru Wali ' . e($gw['nama']) . '</b>' . (($gw['no_wa'] === '') ? ' <b>GAGAL</b> (nomor belum diisi).' : '.');
        }

        poin_tahap_tandai($user_id, 'bk_sp1', $total);
    }

    /* ---------- TAHAP 3: ambang SP2 ---------- */
    if ($total <= $sp2 && !poin_tahap_sudah($user_id, 'bk_sp2')) {
        $bk = nomor_wa_bk();
        if ($bk['no'] !== '') {
            $pesan_bk = "Notifikasi Early Warning BK (SP2)\n\n"
                . "Siswa: " . $nama_siswa . " (" . $kelas_nama . ")\n"
                . "Akumulasi poin pelanggaran: " . $total . " poin (ambang SP2: " . $sp2 . ").\n\n"
                . "Poin siswa mencapai ambang berat. Prioritaskan pendampingan intensif "
                . "dan koordinasi dengan Wali Kelas.\n\n"
                . "-- Sistem Portal Sekolah";
            kirim_wa_log('presensi', 'WA Guru BK SP2', $bk['nama'], $bk['no'], $pesan_bk);
        }
        $nama_wali = null;
        $no_ortu   = wa_orangtua_siswa($user_id, $nama_wali);
        if ($no_ortu !== '') {
            $pesan_ortu = "Pemberitahuan Kedisiplinan\n\n"
                . "Assalamualaikum, Bapak/Ibu.\n\n"
                . "Poin pelanggaran ananda " . $nama_siswa . " (" . $kelas_nama . ") kini "
                . $total . " poin (kategori berat). Pembinaan oleh Guru BK terus dilakukan.\n\n"
                . "Kedatangan orang tua masih menunggu keputusan Guru BK setelah konseling. "
                . "Sekolah akan mengirimkan surat undangan resmi bila diperlukan.\n\n"
                . "-- Sistem Portal Sekolah";
            kirim_wa_log('presensi', 'WA Orang Tua SP2', ($nama_wali !== null ? $nama_wali : 'Orang Tua'), $no_ortu, $pesan_ortu);
        }

        /* Guru Wali pendamping ikut diberitahu saat ambang SP2 */
        foreach (guru_wali_dari_siswa($user_id) as $gw) {
            if ((int) $gw['id'] === (int) $d['wali_id']) { continue; }
            $pesan_gw = "Notifikasi Early Warning BK (SP2)\n\n"
                . "Assalamualaikum, Bapak/Ibu " . $gw['nama'] . " (Guru Wali).\n\n"
                . "Poin pelanggaran ananda binaan " . $nama_siswa . " (" . $kelas_nama . ") mencapai "
                . $total . " poin (ambang SP2: " . $sp2 . ", kategori berat).\n\n"
                . "Mohon pendampingan intensif dan koordinasi dengan Wali Kelas serta Guru BK.\n\n"
                . "-- Sistem Portal Sekolah";
            kirim_wa_log('presensi', 'WA Guru Wali SP2', $gw['nama'], $gw['no_wa'], $pesan_gw);
            $info[] = 'WA notifikasi SP2 terkirim ke <b>Guru Wali ' . e($gw['nama']) . '</b>' . (($gw['no_wa'] === '') ? ' <b>GAGAL</b> (nomor belum diisi).' : '.');
        }
        poin_tahap_tandai($user_id, 'bk_sp2', $total);
        $info[] = 'Total poin mencapai ambang <b>SP2</b> (' . $sp2 . ') - WA tambahan terkirim ke BK &amp; orang tua.';
    }

    return $info;
}

/* ============================================================
 * PRESENSI: WA OTOMATIS ke ORANG TUA saat anak scan presensi
 * ------------------------------------------------------------
 * Dipanggil api/kiosk_scan.php SETELAH presensi datang / pulang
 * BERHASIL dicatat. Penerima = semua akun ORANG TUA (tabel wali)
 * yang terhubung ke siswa (wali_anak) dan memiliki nomor WA.
 * Guru/staf tidak punya hubungan wali_anak -> otomatis dilewati.
 * Amankan total: bila dinonaktifkan / gateway belum dipasang /
 * siswa belum dihubungkan ke orang tua, fungsi pulang tanpa
 * kirim apa pun - scan tetap berjalan normal tanpa penundaan.
 * ============================================================ */
function presensi_wa_orangtua($user_id, $mode, $jam, $status_datang = '', $telat = 0) {
    global $koneksi;

    /* 1. Sakelar pengaturan (menu Pengaturan & WA - aplikasi Presensi) */
    if ((int) get_setting('wa_notif_presensi', '1') !== 1) { return; }

    /* 2. Gateway WA belum dipasang -> diam (jangan banjiri riwayat WA) */
    if (trim(get_setting('wa_gateway_url', '')) === '' || trim(get_setting('wa_gateway_token', '')) === '') { return; }

    /* 3. Data siswa; hanya jenis Siswa yang diberitahukan ke orang tua */
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.nama, u.identitas, u.no_wa, u.darurat_nama, u.darurat_no,
                k.nama AS kelas_nama
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.id = ? AND u.jenis = 'Siswa'
         LIMIT 1");
    if (!$stmt) { return; }
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$siswa) { return; }

    /* 4. Semua orang tua terhubung yang punya nomor WA */
    $stmt = mysqli_prepare($koneksi,
        "SELECT w.nama AS wali_nama, w.no_wa
         FROM wali_anak wa
         JOIN wali w ON w.id = wa.wali_id
         WHERE wa.user_id = ? AND w.no_wa IS NOT NULL AND w.no_wa <> ''");
    if (!$stmt) { return; }
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $res  = mysqli_stmt_get_result($stmt);
    $wali = array();
    while ($r = mysqli_fetch_assoc($res)) { $wali[] = $r; }
    mysqli_stmt_close($stmt);

    /* Fallback presensi hanya ke kontak darurat orang tua siswa,
       tidak ke nomor WhatsApp milik siswa. */
    $nomor_sudah_ada = array();
    foreach ($wali as $w) {
        $nomor_sudah_ada[nomor_wa($w['no_wa'])] = true;
    }

    $fallback_penerima = array();
    if ($siswa['darurat_no'] !== null && trim((string) $siswa['darurat_no']) !== '') {
        $fallback_penerima[] = array(
            'wali_nama' => ($siswa['darurat_nama'] !== null && trim((string) $siswa['darurat_nama']) !== '')
                ? $siswa['darurat_nama']
                : 'Kontak Darurat',
            'no_wa' => $siswa['darurat_no'],
        );
    }
    foreach ($fallback_penerima as $penerima) {
        $nomor_fallback = nomor_wa($penerima['no_wa']);
        if ($nomor_fallback !== '' && !isset($nomor_sudah_ada[$nomor_fallback])) {
            $wali[] = array('wali_nama' => $penerima['wali_nama'], 'no_wa' => $nomor_fallback);
            $nomor_sudah_ada[$nomor_fallback] = true;
        }
    }

    if (count($wali) === 0) { return; }

    $nama_siswa = $siswa['nama'];
    $kelas      = ($siswa['kelas_nama'] !== null && $siswa['kelas_nama'] !== '') ? $siswa['kelas_nama'] : '-';
    $sekolah    = get_setting('nama_sekolah', 'Sekolah');
    $tgl        = tgl_id(date('Y-m-d'), true);
    $jamStr     = date('H:i', strtotime($jam));

    if ($mode === 'datang') {
        $jenisWa  = 'WA Orang Tua (Datang)';
        $ket      = ($status_datang === 'Terlambat')
            ? 'Terlambat ' . (int) $telat . " menit"
            : 'Tepat Waktu';
        $pesan = "LAPOR KEDATANGAN SISWA\n\n"
            . "Assalamualaikum Wr. Wb., Bapak/Ibu " . $wali[0]['wali_nama'] . ",\n\n"
            . "Ananda " . $nama_siswa . " (" . $kelas . ") telah melakukan presensi DATANG di " . $sekolah . ".\n\n"
            . "Hari, tanggal : " . $tgl . "\n"
            . "Jam datang    : " . $jamStr . " WIB\n"
            . "Status        : " . $ket . "\n\n"
            . "Demikian laporan kehadiran ini. Terima kasih.\n\n"
            . "-- Sistem " . $sekolah;
    } else {
        $jenisWa = 'WA Orang Tua (Pulang)';
        $pesan = "LAPOR KEPULANGAN SISWA\n\n"
            . "Assalamualaikum Wr. Wb., Bapak/Ibu " . $wali[0]['wali_nama'] . ",\n\n"
            . "Ananda " . $nama_siswa . " (" . $kelas . ") telah melakukan presensi PULANG di " . $sekolah . ".\n\n"
            . "Hari, tanggal  : " . $tgl . "\n"
            . "Jam pulang     : " . $jamStr . " WIB\n\n"
            . "Terima kasih. Selamat jalan, hati-hati di jalan.\n\n"
            . "-- Sistem " . $sekolah;
    }

    /* 5. Kirim ke SETIAP orang tua terhubung (log otomatis di wa_log) */
    foreach ($wali as $w) {
        kirim_wa_log('presensi', $jenisWa, $nama_siswa . ' > ' . $w['wali_nama'], $w['no_wa'], $pesan);
    }
}

function nomor_wa($no) {
    $no = preg_replace('/\D/', '', (string) $no);
    if ($no === '') { return ''; }
    if (strpos($no, '62') === 0) { return $no; }
    if (strpos($no, '0') === 0)  { return '62' . substr($no, 1); }
    if (strpos($no, '8') === 0)  { return '62' . $no; }
    return $no;
}

/* Tautan wa.me dengan pesan (tombol pengingat manual satu klik) */
function tautan_wa($no, $pesan) {
    $no = nomor_wa($no);
    if ($no === '') { return ''; }
    return 'https://wa.me/' . $no . '?text=' . rawurlencode($pesan);
}

/*
 * Kirim pesan lewat WA GATEWAY bila diisi di menu Pengaturan (E-Sarpras).
 * Format standar FONNTE (kompatibel banyak gateway):
 *   POST {wa_gateway_url}
 *   Header Authorization: {wa_gateway_token}
 *   Body: target=<nomor>&message=<pesan>
 * Bila URL berisi {target} dan {message}, pesan dikirim via GET
 * (kompatibel gateway sederhana).
 */
function kirim_wa_gateway($no_tujuan, $pesan, &$pesan_gagal = null) {
    $url   = trim(get_setting('wa_gateway_url', ''));
    $token = trim(get_setting('wa_gateway_token', ''));
    $no    = nomor_wa($no_tujuan);

    if ($url === '' || $token === '') {
        $pesan_gagal = 'WA Gateway belum diisi di menu Pengaturan & WA (tersedia di semua aplikasi).';
        return false;
    }
    if ($no === '') {
        $pesan_gagal = 'Nomor WhatsApp penerima kosong.';
        return false;
    }

    /* Mode GET dengan placeholder {target} & {message} */
    if (strpos($url, '{target}') !== false) {
        $reqUrl = str_replace(
            array('{target}', '{message}', '{token}'),
            array($no, rawurlencode($pesan), $token),
            $url
        );
        $ctx = stream_context_create(array('http' => array(
            'method'  => 'GET',
            'timeout' => 15,
            'header'  => "Authorization: $token\r\n",
        )));
        $hasil = @file_get_contents($reqUrl, false, $ctx);
        return ($hasil !== false);
    }

    /* Mode POST standar (Fonnte) */
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query(array('target' => $no, 'message' => $pesan)),
            CURLOPT_HTTPHEADER     => array('Authorization: ' . $token),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
        ));
        $hasil = curl_exec($ch);
        $kode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err   = curl_error($ch);
        curl_close($ch);
        if ($hasil === false) { $pesan_gagal = 'cURL: ' . $err; return false; }
        if ($kode >= 200 && $kode < 300) { return true; }
        $pesan_gagal = 'Gateway menjawab HTTP ' . $kode . ': ' . substr((string) $hasil, 0, 120);
        return false;
    }

    /* Tanpa cURL: pakai stream context POST */
    $ctx = stream_context_create(array('http' => array(
        'method'  => 'POST',
        'timeout' => 15,
        'header'  => "Content-Type: application/x-www-form-urlencoded\r\nAuthorization: $token\r\n",
        'content' => http_build_query(array('target' => $no, 'message' => $pesan)),
    )));
    $hasil = @file_get_contents($url, false, $ctx);
    return ($hasil !== false);
}

/* ============================================================
 * E-SARPRAS: jatuh tempo otomatis + denda + pengingat WA
 * (helper warisan E-Sarpras; dipakai aplikasi sarpras dan cron)
 * ============================================================ */
function lama_pinjam_hari() {
    $hari = (int) get_setting('lama_pinjam_hari', '1');
    return ($hari < 1) ? 1 : $hari;
}

function hitung_jatuh_tempo($dari_waktu = null) {
    $dari = ($dari_waktu === null) ? time() : strtotime($dari_waktu);
    return date('Y-m-d H:i:s', strtotime('+' . lama_pinjam_hari() . ' day', $dari));
}

function hari_terlambat($jatuh_tempo) {
    if (!$jatuh_tempo) { return 0; }
    $selisih = time() - strtotime($jatuh_tempo);
    if ($selisih <= 0) { return 0; }
    return max(1, (int) floor($selisih / 86400));
}

function tarif_denda_hari() {
    return max(0, (int) get_setting('tarif_denda', '0'));
}

function hitung_denda($jatuh_tempo, $waktu_kembali = null) {
    $tarif = tarif_denda_hari();
    if ($tarif <= 0 || !$jatuh_tempo || $jatuh_tempo === '0000-00-00 00:00:00') { return 0; }
    $akhir = ($waktu_kembali !== null && $waktu_kembali !== '' && $waktu_kembali !== '0000-00-00 00:00:00')
        ? strtotime($waktu_kembali) : time();
    $lewat = $akhir - strtotime($jatuh_tempo);
    if ($lewat <= 0) { return 0; }
    return (float) (max(1, (int) floor($lewat / 86400)) * $tarif);
}

function sudah_terlambat($status, $jatuh_tempo) {
    return ($status === 'Dipinjam' && $jatuh_tempo !== null && strtotime($jatuh_tempo) < time());
}

/* Badge status transaksi: Kembali / Dipinjam / TERLAMBAT (merah) */
function badge_transaksi($status, $jatuh_tempo) {
    if ($status === 'Kembali') {
        return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>Kembali</span>';
    }
    if (sudah_terlambat($status, $jatuh_tempo)) {
        $hari = hari_terlambat($jatuh_tempo);
        return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>Terlambat ' . $hari . ' hari</span>';
    }
    return '<span class="badge border-amber-400/40 text-amber-600 bg-amber-400/10"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>Dipinjam</span>';
}

/* Pesan pengingat WA untuk SATU transaksi E-Sarpras */
function pesan_pengingat_wa($trx) {
    global $koneksi;

    $barangList = array();
    $d = mysqli_prepare($koneksi,
        "SELECT i.kode_barang, i.nama_barang FROM transaction_details td
         JOIN items i ON i.id = td.item_id
         WHERE td.transaction_id = ? ORDER BY i.nama_barang ASC");
    mysqli_stmt_bind_param($d, 'i', $trx['id']);
    mysqli_stmt_execute($d);
    $rd = mysqli_stmt_get_result($d);
    while ($b = mysqli_fetch_assoc($rd)) { $barangList[] = $b; }

    $barangTxt = '';
    foreach ($barangList as $b) { $barangTxt .= "- " . $b['nama_barang'] . " (" . $b['kode_barang'] . ")\n"; }
    if ($barangTxt === '') { $barangTxt = "- (rincian barang)\n"; }

    $nama = isset($trx['nama']) ? $trx['nama'] : '';
    $identitas = isset($trx['identitas']) ? $trx['identitas'] : '';
    $lewat = sudah_terlambat($trx['status'], $trx['jatuh_tempo']);
    $kode = isset($trx['kode_transaksi']) && $trx['kode_transaksi'] ? $trx['kode_transaksi'] : '-';

    $pesan =
        "Assalamualaikum Wr. Wb.\n\n" .
        "Kepada Yth. " . $nama . " (" . $identitas . "),\n\n" .
        "*PENGINGAT PENGEMBALIAN BARANG*\n" .
        get_setting('nama_sekolah', 'Sekolah Nusantara') . "\n\n" .
        "Transaksi " . $kode . " :\n\n" .
        $barangTxt . "\n" .
        "Waktu Pinjam    : " . format_tanggal($trx['waktu_pinjam']) . "\n" .
        ($trx['jatuh_tempo'] ? "Batas Kembali   : " . format_tanggal($trx['jatuh_tempo']) . "\n" : "") .
        ($lewat ? "Terlambat       : " . hari_terlambat($trx['jatuh_tempo']) . " hari\n" : "") . "\n" .
        "Mohon segera kembalikan barang ke ruang Sarpras sekolah.\n" .
        "Terima kasih.\n\n" .
        "Hormat kami,\nPetugas Sarpras";

    return $pesan;
}

/* ============================================================
 * PENGINGAT WA OTOMATIS TRANSAKSI TERLAMBAT (E-Sarpras)
 * Dipanggil dari dashboard sarpras + api/cek_jatuh_tempo.php (cron).
 * ============================================================ */
function proses_notifikasi_terlambat($coba_gateway = true) {
    global $koneksi;

    $statistik = array(
        'terlambat'     => 0,
        'terkirim'      => 0,
        'antrean'       => 0,
        'tanpa_wa'      => 0,
        'gateway_aktif' => false,
        'pesan_gagal'   => '',
    );

    $res = mysqli_query($koneksi,
        "SELECT t.id, t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo,
                u.nama, u.identitas, u.no_wa
         FROM transactions t
         JOIN users u ON u.id = t.user_id
         WHERE t.status = 'Dipinjam'
           AND t.jatuh_tempo IS NOT NULL
           AND t.jatuh_tempo < NOW()
           AND t.notifikasi_wa = 0
         ORDER BY t.jatuh_tempo ASC");

    if (!$res) { return $statistik; }

    $gateway_aktif  = (trim(get_setting('wa_gateway_url', '')) !== '' && trim(get_setting('wa_gateway_token', '')) !== '');
    $statistik['gateway_aktif'] = $gateway_aktif;
    $otomatis_aktif = (get_setting('notifikasi_otomatis', '1') === '1');
    $nama_sekolah   = get_setting('nama_sekolah', 'Sekolah Nusantara');

    while ($trx = mysqli_fetch_assoc($res)) {
        $statistik['terlambat']++;

        $barangList = array();
        $d = mysqli_prepare($koneksi,
            "SELECT i.kode_barang, i.nama_barang FROM transaction_details td
             JOIN items i ON i.id = td.item_id
             WHERE td.transaction_id = ? ORDER BY i.nama_barang ASC");
        mysqli_stmt_bind_param($d, 'i', $trx['id']);
        mysqli_stmt_execute($d);
        $rd = mysqli_stmt_get_result($d);
        while ($b = mysqli_fetch_assoc($rd)) { $barangList[] = $b; }

        $barangTxt = '';
        foreach ($barangList as $b) { $barangTxt .= '- ' . $b['nama_barang'] . ' (' . $b['kode_barang'] . ")\n"; }
        if ($barangTxt === '') { $barangTxt = "- (rincian barang)\n"; }

        $pesan =
            "Assalamualaikum Wr. Wb.\n\n" .
            "Kepada Yth. " . $trx['nama'] . " (" . $trx['identitas'] . "),\n\n" .
            "*PENGINGAT PENGEMBALIAN BARANG*\n" .
            $nama_sekolah . "\n\n" .
            "Transaksi " . $trx['kode_transaksi'] . " telah melewati batas waktu pengembalian:\n\n" .
            $barangTxt . "\n" .
            "Waktu Pinjam    : " . format_tanggal($trx['waktu_pinjam']) . "\n" .
            "Batas Kembali   : " . format_tanggal($trx['jatuh_tempo']) . "\n" .
            "Terlambat       : " . hari_terlambat($trx['jatuh_tempo']) . " hari\n\n" .
            "Mohon segera kembalikan barang ke ruang Sarpras sekolah.\n" .
            "Terima kasih.\n\n" .
            "Hormat kami,\nPetugas Sarpras";

        $noWa = nomor_wa($trx['no_wa']);
        if ($noWa === '') { $statistik['tanpa_wa']++; $statistik['antrean']++; continue; }

        if ($coba_gateway && $gateway_aktif && $otomatis_aktif) {
            $pesan_gagal = '';
            if (kirim_wa_gateway($noWa, $pesan, $pesan_gagal)) {
                $statistik['terkirim']++;
                mysqli_query($koneksi,
                    "UPDATE transactions SET notifikasi_wa = 1, waktu_notifikasi = NOW() WHERE id = " . (int) $trx['id']);
                continue;
            }
            $statistik['pesan_gagal'] = $pesan_gagal;
        }
        $statistik['antrean']++;
    }

    return $statistik;
}

/* ============================================================
 * LAYAR PEMANTAUAN (monitor/) - koneksi tahan-banting
 * ------------------------------------------------------------
 * mon_sambung_db() mengembalikan array(mysqli|false, pesan) dan
 * TIDAK pernah mematikan layar: halaman monitor menampilkan
 * petunjuk perbaikan sendiri bila database gagal. Kredensial
 * mengikuti DB_* DI ATAS (satu file koneksi untuk semua); nilai
 * manual di bawah hanya dipakai bila $MON_DB_MANUAL = true.
 * ============================================================ */
$MON_DB_MANUAL = false;              /* true = pakai nilai manual di bawah */
$MON_DB_HOST   = 'localhost';
$MON_DB_USER   = 'root';
$MON_DB_PASS   = '';
$MON_DB_NAME   = 'db_sarpras';
if (!$MON_DB_MANUAL) {
    $MON_DB_HOST = DB_HOST;
    $MON_DB_USER = DB_USER;
    $MON_DB_PASS = DB_PASS;
    $MON_DB_NAME = DB_NAME;
}

/* Mengembalikan array: koneksi (mysqli/false) + pesan (keterangan gagal) */
function mon_sambung_db() {
    global $MON_DB_HOST, $MON_DB_USER, $MON_DB_PASS, $MON_DB_NAME;
    $db = @mysqli_connect($MON_DB_HOST, $MON_DB_USER, $MON_DB_PASS, $MON_DB_NAME);
    if (!$db) {
        $pesan = mysqli_connect_error();
        /* Percobaan kedua: nilai cadangan bawaan (localhost/root/'') */
        if ($MON_DB_HOST !== 'localhost' || $MON_DB_USER !== 'root' || $MON_DB_PASS !== '') {
            $db2 = @mysqli_connect('localhost', 'root', '', $MON_DB_NAME);
            if ($db2) { return array($db2, ''); }
        }
        return array(false, $pesan);
    }
    return array($db, '');
}
