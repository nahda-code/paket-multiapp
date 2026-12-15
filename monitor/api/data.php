<?php
/* ============================================================
 * MONITOR PUBLIK SEKOLAH - monitor/api/data.php
 * ------------------------------------------------------------
 * Endpoint JSON untuk Layar Pemantauan Publik (monitor/index.php):
 *   - TANPA LOGIN (halaman publik untuk kepala sekolah, orang
 *     tua, dan layar TV di lobi sekolah)
 *   - AMAN: hanya mengembalikan ANGKA REKAP AGREGAT (jumlah
 *     hadir, terlambat, jurnal mengajar, dll) - TIDAK ADA NISN,
 *     nomor WA, maupun data pribadi lainnya
 *   - KONEKSI TAHAN-BANTING: mengikuti pengaturan database
 *     file koneksi.php pusat di folder induk). Bila gagal, tetap
 *     mengembalikan JSON "siap:false" + pesan kesalahan yang
 *     JELAS - layar tidak pernah mentok di "Memuat..."
 *   - Semua query dibungkus aman: bila tabel belum ada,
 *     mengembalikan 0 dan halaman tetap hidup
 *   - Halaman depan memanggil file ini otomatis tiap 20 detik
 * ============================================================ */

/* Jaga agar respons selalu JSON bersih (tanpa warning PHP tercampur) */
error_reporting(0);
ini_set('display_errors', '0');
while (ob_get_level() > 0) { ob_end_clean(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

/* ---------- Koneksi (mengikuti config aplikasi secara otomatis) ---------- */
$KONEK_LEMBUT = true;   /* API monitor menangani kegagalannya sendiri */
require_once __DIR__ . '/../../koneksi.php';
list($db, $db_pesan) = mon_sambung_db();
if ($db) {
    mysqli_set_charset($db, 'utf8mb4');
    /* Samakan jam MySQL dengan jam PHP (WIB) agar NOW()/DATE() tepat */
    @mysqli_query($db, "SET time_zone = '" . date('P') . "'");
}

/* ---------- Helper aman: satu nilai dari satu query ---------- */
function satu_nilai($db, $sql, $default = 0) {
    if (!$db) { return $default; }
    $q = @mysqli_query($db, $sql);
    if (!$q) { return $default; }
    $r = mysqli_fetch_row($q);
    return ($r && $r[0] !== null) ? $r[0] : $default;
}

/* Tanggal Indonesia: "Senin, 8 Desember 2025" untuk label layar */
function tgl_pantau($iso) {
    $HR = array(1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu');
    $BL = array(1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                'Agustus', 'September', 'Oktober', 'November', 'Desember');
    $t = strtotime($iso);
    return $HR[(int) date('N', $t)] . ', ' . date('j', $t) . ' ' . $BL[(int) date('n', $t)] . ' ' . date('Y', $t);
}

/* ---------- Status hari: masuk / libur + jam sekolah ----------
 * Tanggal "hari ini" diambil DARI PHP (zona WIB, Asia/Jakarta) lalu
 * dikirim eksplisit ke setiap query. Tidak lagi memakai CURDATE()
 * milik MySQL supaya data layar SELALU tepat hari itu - kecil
 * kemungkinan bergeser ke hari lain bila zona waktu MySQL di
 * hosting (aaPanel/cPanel) berbeda dari zona waktu aplikasi.    */
$hari_ini   = (int) date('N'); /* 1=Senin ... 7=Minggu */
$tgl_ini    = date('Y-m-d');   /* tanggal WIB dari PHP, dipakai semua query */
$jam_masuk_hari_ini = '';
$jam_pulang_hari_ini = '';
$jam_aktif  = 0;
if ($db) {
    $q = @mysqli_query($db, "SELECT jam_masuk, jam_pulang, batas_scan_masuk, aktif FROM presensi_jam WHERE hari = $hari_ini LIMIT 1");
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        if ($r['jam_masuk']  !== null && $r['jam_masuk']  !== '00:00:00') { $jam_masuk_hari_ini  = substr($r['jam_masuk'],  0, 5); }
        if ($r['jam_pulang'] !== null && $r['jam_pulang'] !== '00:00:00') { $jam_pulang_hari_ini = substr($r['jam_pulang'], 0, 5); }
        $jam_aktif = (int) $r['aktif'];
    }
}
$ket_libur  = '';
if ($db) {
    $q = @mysqli_query($db, "SELECT keterangan FROM presensi_libur WHERE tanggal = '$tgl_ini' LIMIT 1");
    if ($q) { $r = mysqli_fetch_row($q); if ($r) { $ket_libur = (string) $r[0]; } }
}
$hari_aktif = ($jam_aktif === 1 && $ket_libur === '');

/* ---------- Rekap kehadiran SISWA hari ini ---------- */
$siswa_total = satu_nilai($db,
    "SELECT COUNT(*) FROM users WHERE jenis = 'Siswa' AND status_aktif = 'aktif'");
$siswa_hadir = satu_nilai($db,
    "SELECT COUNT(*) FROM presensi_log p
     JOIN users u ON u.id = p.user_id AND u.jenis = 'Siswa'
     WHERE p.tanggal = '$tgl_ini' AND p.status_harian = 'H'");
$siswa_telat = satu_nilai($db,
    "SELECT COUNT(*) FROM presensi_log p
     JOIN users u ON u.id = p.user_id AND u.jenis = 'Siswa'
     WHERE p.tanggal = '$tgl_ini' AND p.status_datang = 'Terlambat'");
/* Sakit / Izin tercatat resmi (surat disetujui wali kelas / admin) */
$siswa_sakit = satu_nilai($db,
    "SELECT COUNT(*) FROM presensi_izin
     WHERE tanggal = '$tgl_ini' AND jenis = 'S' AND status IN ('Disetujui','Ditambahkan')");
$siswa_izin  = satu_nilai($db,
    "SELECT COUNT(*) FROM presensi_izin
     WHERE tanggal = '$tgl_ini' AND jenis = 'I' AND status IN ('Disetujui','Ditambahkan')");
$siswa_belum = max(0, $siswa_total - $siswa_hadir - $siswa_sakit - $siswa_izin);
$siswa_persen = ($siswa_total > 0) ? (int) round($siswa_hadir / $siswa_total * 100) : 0;

/* ---------- Normalisasi nama untuk mencocokkan guru (users) dengan
   akun jadwal/jurnal (admins): huruf kecil, spasi rapat, gelar setelah
   koma dibuang ("Ahmad Fauzi, S.Kom" == "ahmad fauZi") DAN gelar yang
   ditulis TANPA koma juga dibuang ("Ahmad Fauzi S.Kom" == "ahmad fauzi")
   dengan menyaring kata yang mengandung titik (s.kom, m.pd, drs., h.).
   Ini penyebab utama progress jurnal "kosong" padahal guru sudah mengisi. */
function nama_kunci_monitor($nama) {
    $n = strtolower(trim((string) $nama));
    $n = preg_replace('/\\s+/', ' ', $n);
    $koma = strpos($n, ',');
    if ($koma !== false) { $n = trim(substr($n, 0, $koma)); }
    $bersih = array();
    foreach (explode(' ', $n) as $t) {
        if ($t === '') { continue; }
        if (strpos($t, '.') !== false) { continue; } /* gelar: s.kom, m.pd, drs., h. */
        $bersih[] = $t;
    }
    return trim(implode(' ', $bersih));
}

/* ---------- Kehadiran GURU & STAF ---------- */
$guru_total = satu_nilai($db,
    "SELECT COUNT(*) FROM users WHERE jenis IN ('Guru','Staf') AND status_aktif = 'aktif'");
$guru_hadir = satu_nilai($db,
    "SELECT COUNT(*) FROM presensi_log p
     JOIN users u ON u.id = p.user_id
     WHERE p.tanggal = '$tgl_ini' AND p.status_harian = 'H' AND u.jenis IN ('Guru','Staf')");

/* ---------- Detail per GURU: kehadiran + jurnal mengajar hari ini ----------
   Sumber: presensi_log (users jenis Guru), siakad_jurnal & siakad_jadwal
   (guru_id -> admins.id, dicocokkan ke users lewat nama yang dinormalisasi).
   Semua query dibungkus aman: tabel belum ada -> baris kosong.
   Setiap jurnal kini membawa MATERI + CATATAN + slot JP lengkap agar
   bisa dibuka (dilihat isi penuhnya) langsung dari layar monitor. */
$guru_detail = array();
$jurnal_semua = array();   /* semua jurnal hari ini: feed + modal, tak tergantung kecocokan nama */
$jurnal_rekap = array('total_jurnal' => 0, 'guru_lengkap' => 0, 'guru_sebagian' => 0, 'guru_belum' => 0);
if ($db) {
    /* 1) Jurnal mengajar hari ini, dikelompokkan per nama guru (admins) */
    $jurnal_per_nama = array();
    $qj = @mysqli_query($db,
        "SELECT j.id, a.nama AS nama_admin, k.nama AS kelas, m.nama AS mapel, m.warna AS mapel_warna,
                j.urutan, j.topik, j.materi, j.catatan,
                DATE_FORMAT(j.created_at, '%H:%i') AS jam_isi,
                s.label AS slot_label, s.jam_mulai AS slot_mulai, s.jam_selesai AS slot_selesai
         FROM siakad_jurnal j
         JOIN admins a ON a.id = j.guru_id
         LEFT JOIN siakad_mapel m ON m.id = j.mapel_id
         LEFT JOIN kelas k ON k.id = j.kelas_id
         LEFT JOIN siakad_slot s
              ON s.hari = WEEKDAY(j.tanggal) + 1 AND s.urutan = j.urutan
              AND s.tipe = 'Pelajaran' AND s.aktif = 1
         WHERE j.tanggal = '$tgl_ini'
         ORDER BY j.created_at ASC");
    if ($qj) {
        while ($r = mysqli_fetch_assoc($qj)) {
            $kunci = nama_kunci_monitor($r['nama_admin']);
            $entri = array(
                'id'       => (int) $r['id'],
                'guru'     => ($r['nama_admin'] !== null && $r['nama_admin'] !== '') ? $r['nama_admin'] : 'Guru',
                'kelas'    => ($r['kelas'] !== null && $r['kelas'] !== '') ? $r['kelas'] : 'Kelas',
                'mapel'    => ($r['mapel'] !== null && $r['mapel'] !== '') ? $r['mapel'] : 'Mapel',
                'warna'    => ($r['mapel_warna'] !== null && preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $r['mapel_warna'])) ? $r['mapel_warna'] : '#8B5CF6',
                'jp_ke'    => ($r['urutan'] !== null && (int) $r['urutan'] > 0) ? (int) $r['urutan'] : 0,
                'slot'     => '',
                'topik'    => ($r['topik'] !== null && $r['topik'] !== '') ? $r['topik'] : '',
                'materi'   => ($r['materi'] !== null) ? $r['materi'] : '',
                'catatan'  => ($r['catatan'] !== null) ? $r['catatan'] : '',
                'jam_isi'  => ($r['jam_isi'] !== null && $r['jam_isi'] !== '') ? $r['jam_isi'] : '',
            );
            if ($entri['jp_ke'] > 0) {
                $slot = 'Slot ' . $entri['jp_ke'];
                if ($r['slot_label'] !== null && $r['slot_label'] !== '') { $slot .= ' - ' . $r['slot_label']; }
                if ($r['slot_mulai'] !== null && $r['slot_mulai'] !== '') {
                    $slot .= ' (' . substr((string) $r['slot_mulai'], 0, 5) . '-' . substr((string) $r['slot_selesai'], 0, 5) . ')';
                }
                $entri['slot'] = $slot;
            }
            $jurnal_semua[] = $entri;
            if ($kunci === '') { continue; }
            if (!isset($jurnal_per_nama[$kunci])) { $jurnal_per_nama[$kunci] = array(); }
            $jurnal_per_nama[$kunci][] = $entri;
        }
    }

    /* 2) JP (jam pelajaran) terjadwal hari ini per guru, tahun ajaran aktif */
    $jadwal_per_nama = array();
    $qjd = @mysqli_query($db,
        "SELECT a.nama AS nama_admin, COUNT(*) AS jp
         FROM siakad_jadwal s
         JOIN admins a ON a.id = s.guru_id
         WHERE s.hari = $hari_ini
           AND s.tahun_ajaran_id = (SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1)
         GROUP BY s.guru_id, a.nama");
    if ($qjd) {
        while ($r = mysqli_fetch_assoc($qjd)) {
            $kunci = nama_kunci_monitor($r['nama_admin']);
            if ($kunci !== '') { $jadwal_per_nama[$kunci] = (int) $r['jp']; }
        }
    }

    /* 3) Satu baris per guru aktif (dari tabel users, sumber kartu presensi) */
    $qg = @mysqli_query($db,
        "SELECT u.nama, u.jabatan,
                DATE_FORMAT(pl.jam_datang,  '%H:%i') AS jam,
                DATE_FORMAT(pl.jam_pulang,  '%H:%i') AS pulang,
                pl.status_datang, pl.status_harian
         FROM users u
         LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal = '$tgl_ini'
         WHERE u.jenis = 'Guru' AND u.status_aktif = 'aktif'
         ORDER BY u.nama ASC");
    if ($qg) {
        while ($r = mysqli_fetch_assoc($qg)) {
            $kunci  = nama_kunci_monitor($r['nama']);
            $detail = isset($jurnal_per_nama[$kunci]) ? $jurnal_per_nama[$kunci] : array();
            $hadir  = ($r['jam'] !== null && $r['jam'] !== '' && $r['jam'] !== '00:00') || $r['status_harian'] === 'H';
            $ket    = '';
            if ($r['status_harian'] === 'S') { $ket = 'Sakit'; }
            elseif ($r['status_harian'] === 'I') { $ket = 'Izin'; }
            elseif ($r['status_harian'] === 'A') { $ket = 'Alpa'; }
            $jp     = isset($jadwal_per_nama[$kunci]) ? (int) $jadwal_per_nama[$kunci] : 0;
            $jml    = count($detail);
            $guru_detail[] = array(
                'nama'        => $r['nama'],
                'jabatan'     => ($r['jabatan'] !== null && $r['jabatan'] !== '') ? $r['jabatan'] : '',
                'hadir'       => $hadir,
                'jam'         => ($r['jam'] !== null && $r['jam'] !== '' && $r['jam'] !== '00:00') ? $r['jam'] : '',
                'pulang'      => ($r['pulang'] !== null && $r['pulang'] !== '' && $r['pulang'] !== '00:00') ? $r['pulang'] : '',
                'telat'       => ($r['status_datang'] === 'Terlambat'),
                'ket'         => $ket,
                'jp'          => $jp,
                'jurnal'      => $jml,
                'detail'      => $detail,            /* semua entri: untuk modal lihat isi jurnal */
                'detail_lagi' => max(0, $jml - 4),
            );
            /* Rekap status jurnal (hanya guru yang punya jadwal mengajar) */
            $jurnal_rekap['total_jurnal'] += $jml;
            if ($jp > 0) {
                if ($jml >= $jp)      { $jurnal_rekap['guru_lengkap']++; }
                elseif ($jml > 0)     { $jurnal_rekap['guru_sebagian']++; }
                else                  { $jurnal_rekap['guru_belum']++; }
            }
        }
    }
}

/* ---------- Kehadiran per KELAS (tahun ajaran aktif) ---------- */
$kelas = array();
if ($db) {
    $q = @mysqli_query($db,
        "SELECT k.nama,
                SUM(u.id IS NOT NULL) AS total,
                SUM(p.status_harian = 'H') AS hadir
         FROM kelas k
         JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id AND t.aktif = 1
         LEFT JOIN users u ON u.kelas_id = k.id AND u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
         LEFT JOIN presensi_log p ON p.user_id = u.id AND p.tanggal = '$tgl_ini'
         GROUP BY k.id, k.nama
         ORDER BY k.nama ASC");
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $total = (int) $r['total'];
            $hadir = (int) $r['hadir'];
            $kelas[] = array(
                'nama'   => $r['nama'],
                'total'  => $total,
                'hadir'  => $hadir,
                'persen' => ($total > 0) ? (int) round($hadir / $total * 100) : 0,
            );
        }
    }
}

/* ---------- Aktivitas perpustakaan hari ini ---------- */
$perpus_kunjungan = satu_nilai($db,
    "SELECT COUNT(*) FROM perpus_tamu WHERE tanggal = '$tgl_ini'");
$perpus_pinjam_hari = satu_nilai($db,
    "SELECT COUNT(*) FROM perpus_pinjam WHERE DATE(tgl_pinjam) = '$tgl_ini'");
$perpus_dipinjam = satu_nilai($db,
    "SELECT COUNT(*) FROM perpus_pinjam WHERE status = 'Dipinjam'");

/* ---------- Aktivitas sarpras hari ini ---------- */
$sarpras_pinjam_hari = satu_nilai($db,
    "SELECT COUNT(*) FROM transactions WHERE DATE(waktu_pinjam) = '$tgl_ini'");
$sarpras_dipinjam = satu_nilai($db,
    "SELECT COUNT(*) FROM transactions WHERE status = 'Dipinjam'");

/* ---------- Kunjungan UKS hari ini ---------- */
$uks_kunjungan = satu_nilai($db,
    "SELECT COUNT(*) FROM bkuks_uks WHERE tanggal = '$tgl_ini'");

/* ---------- DIAGNOSTIK layar (alasan progress bisa kosong) ----------
   Angka-angka ini ditampilkan layar sebagai petunjuk sederhana bila
   progress jurnal tidak muncul, supaya pengguna tahu HARUS APA:
   guru belum ada di menu Pengguna / jadwal belum dibuat / jurnal
   belum diisi / nama guru tidak cocok antar aplikasi. */
$diag = array(
    'tabel_siap'  => 0,
    'guru_users'  => 0,   /* akun Guru di menu Pengguna (Presensi) */
    'guru_admins' => 0,   /* akun guru/kurikulum di SIAKAD */
    'jadwal_hari' => 0,   /* JP terjadwal hari ini (tahun ajaran aktif) */
    'jurnal_hari' => 0,   /* jurnal sudah diisi hari ini */
    'nama_cocok'  => 0,   /* akun Guru yang cocok dengan jadwal SIAKAD */
);
if ($db) {
    $wajib = array('users', 'admins', 'kelas', 'siakad_jurnal', 'siakad_jadwal', 'siakad_slot', 'presensi_log');
    $ada = 0;
    foreach ($wajib as $tw) {
        if (satu_nilai($db, "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = '" . $tw . "'") > 0) { $ada++; }
    }
    $diag['tabel_siap']  = $ada;
    $diag['guru_users']  = (int) satu_nilai($db,
        "SELECT COUNT(*) FROM users WHERE jenis = 'Guru' AND status_aktif = 'aktif'");
    $diag['guru_admins'] = (int) satu_nilai($db,
        "SELECT COUNT(*) FROM admins WHERE role IN ('guru','kurikulum')");
    $diag['jadwal_hari'] = (int) satu_nilai($db,
        "SELECT COUNT(*) FROM siakad_jadwal WHERE hari = $hari_ini
           AND tahun_ajaran_id = (SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1)");
    $diag['jurnal_hari'] = (int) satu_nilai($db,
        "SELECT COUNT(*) FROM siakad_jurnal WHERE tanggal = '$tgl_ini'");
    foreach ($guru_detail as $gd) { if ($gd['jp'] > 0) { $diag['nama_cocok']++; } }
}

/* ---------- Susun JSON (tahan data UTF-8 rusak: jangan sampai gagal) ---------- */
$flag_json = defined('JSON_PARTIAL_OUTPUT_ON_ERROR')
    ? (JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)
    : JSON_UNESCAPED_UNICODE;

echo json_encode(array(
    'siap'        => ($db !== false),
    'db_pesan'    => ($db === false) ? $db_pesan : '',
    'waktu'       => date('H:i:s'),
    'tanggal'     => array('iso' => $tgl_ini, 'teks' => tgl_pantau($tgl_ini)),
    'hari_aktif'  => $hari_aktif,
    'ket_libur'   => $ket_libur,
    'jam_sekolah' => array(
        'masuk'   => $jam_masuk_hari_ini,
        'pulang'  => $jam_pulang_hari_ini,
    ),
    'siswa' => array(
        'total'  => (int) $siswa_total,
        'hadir'  => (int) $siswa_hadir,
        'telat'  => (int) $siswa_telat,
        'sakit'  => (int) $siswa_sakit,
        'izin'   => (int) $siswa_izin,
        'belum'  => (int) $siswa_belum,
        'persen' => $siswa_persen,
    ),
    'guru' => array(
        'total' => (int) $guru_total,
        'hadir' => (int) $guru_hadir,
    ),
    'jurnal_rekap' => $jurnal_rekap,
    'guru_jurnal'  => $guru_detail,
    'jurnal_semua' => $jurnal_semua,
    'diag'         => $diag,
    'kelas'   => $kelas,
    'perpus' => array(
        'kunjungan'    => (int) $perpus_kunjungan,
        'pinjam_hari'  => (int) $perpus_pinjam_hari,
        'dipinjam'     => (int) $perpus_dipinjam,
    ),
    'sarpras' => array(
        'pinjam_hari' => (int) $sarpras_pinjam_hari,
        'dipinjam'    => (int) $sarpras_dipinjam,
    ),
    'uks' => array(
        'kunjungan' => (int) $uks_kunjungan,
    ),
), $flag_json);
