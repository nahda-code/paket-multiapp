<?php
/* ============================================================
 * E-PRESENSI - api/kiosk_scan.php
 * API pemrosesan SATU scan kartu (dipanggil kiosk gerbang,
 * scan mobile guru piket, dan panel lainnya).
 *
 * Input  : POST kode (isi barcode Code128 = users.kode_kartu)
 *          GET  mobile=1 (opsional -> sumber tercatat 'Mobile')
 * Output : JSON via json_out():
 *   Sukses  : { ok:true, tip:'ok'|'pulang', mode, nama, identitas,
 *               sub, foto, jam:'HH:MM:SS', status_datang,
 *               telat_menit, pesan, daftar:[5 scan terakhir] }
 *   Gagal   : { ok:false, tip:'salah'|'libur'|'nonaktif'|'info'|
 *               'batas'|'geo'|'gps', pesan, daftar:[...] }
 *
 * Input tambahan geofencing (opsional, dipakai bila geo_aktif):
 *          POST lat, lng  (koordinat GPS perangkat, desimal)
 *          POST acc       (akurasi GPS dalam meter)
 *          POST kios      (token kios gerbang resmi, localStorage)
 * Validasi jarak dihitung DI SERVER (rumus Haversine) terhadap
 * titik absen aktif tabel presensi_titik; di luar radius -> DITOLAK.
 *
 * Alur (maks. hemat query):
 *   1. Cek hari libur + jam operasional hari ini (1 query gabungan)
 *   1.5 Validasi titik absen GPS (geofencing, bila aktif)
 *   2. Cari warga by kode_kartu (1 query)
 *   3. Cek presensi_log hari ini (1 query)
 *   4. INSERT/UPDATE (1 query)
 *   5. Daftar 5 scan terakhir (1 query)
 * ============================================================ */
require_once __DIR__ . '/../../koneksi.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'tip' => 'salah', 'pesan' => 'Metode harus POST.'));
}

$kode    = isset($_POST['kode']) ? trim((string) $_POST['kode']) : '';
$mobile  = isset($_GET['mobile']) ? 'Mobile' : 'Kiosk';
$tanggal = date('Y-m-d');
$hari    = (int) date('N'); // 1=Senin ... 7=Minggu
$sekarangTs = time();
$jamSekarang = date('H:i:s');

/* ---------- Daftar 5 scan terakhir hari ini ---------- */
function daftar_terakhir($tanggal) {
    global $koneksi;
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.nama, pl.jam_datang, pl.jam_pulang, pl.status_datang, pl.status_harian
         FROM presensi_log pl
         JOIN users u ON u.id = pl.user_id
         WHERE pl.tanggal = ?
         ORDER BY COALESCE(pl.jam_pulang, pl.jam_datang, CONCAT(pl.tanggal, ' 00:00:00')) DESC, pl.id DESC
         LIMIT 5");
    mysqli_stmt_bind_param($stmt, 's', $tanggal);
    mysqli_stmt_execute($stmt);
    $res  = mysqli_stmt_get_result($stmt);
    $hasil = array();
    while ($r = mysqli_fetch_assoc($res)) {
        if ($r['jam_pulang'] !== null && $r['jam_pulang'] !== '') {
            $mode = 'Pulang';
            $jam  = date('H:i', strtotime($r['jam_pulang']));
        } elseif ($r['jam_datang'] !== null && $r['jam_datang'] !== '') {
            $mode = 'Datang';
            $jam  = date('H:i', strtotime($r['jam_datang']));
        } else {
            $mode = 'Catatan';
            $jam  = '-';
        }
        $status = ($r['status_harian'] === 'H' && $r['status_datang']) ? $r['status_datang'] : $r['status_harian'];
        $hasil[] = array('nama' => $r['nama'], 'jam' => $jam, 'mode' => $mode, 'status' => $status);
    }
    return $hasil;
}

/* ---------- 0. Validasi kode kosong ---------- */
if ($kode === '') {
    json_out(array('ok' => false, 'tip' => 'salah', 'pesan' => 'Kode kartu kosong.', 'daftar' => daftar_terakhir($tanggal)));
}

/* ---------- 1. Cek hari libur + jam operasional (satu query) ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT
        (SELECT keterangan FROM presensi_libur WHERE tanggal = ? LIMIT 1) AS libur,
        j.jam_masuk, j.toleransi_menit, j.batas_scan_masuk, j.jam_pulang, j.aktif
     FROM presensi_jam j
     WHERE j.hari = ?
     LIMIT 1");
mysqli_stmt_bind_param($stmt, 'si', $tanggal, $hari);
mysqli_stmt_execute($stmt);
$jamRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if ($jamRow && $jamRow['libur'] !== null && $jamRow['libur'] !== '') {
    json_out(array('ok' => false, 'tip' => 'libur', 'pesan' => 'Hari libur: ' . $jamRow['libur'], 'daftar' => daftar_terakhir($tanggal)));
}
if (!$jamRow || (int) $jamRow['aktif'] !== 1) {
    json_out(array('ok' => false, 'tip' => 'nonaktif', 'pesan' => 'Presensi tidak aktif hari ini.', 'daftar' => daftar_terakhir($tanggal)));
}

/* ---------- 1.5 Validasi titik absen GPS (geofencing) ----------
 * Bila geo_aktif, scan hanya diterima di dalam radius titik absen
 * (tabel presensi_titik) atau dari kios resmi. Keputusan dihitung
 * DI SERVER dari koordinat mentah, bukan dari klaim browser. */
$geoLat = isset($_POST['lat'])  && $_POST['lat']  !== '' ? (float) $_POST['lat'] : null;
$geoLng = isset($_POST['lng'])  && $_POST['lng']  !== '' ? (float) $_POST['lng'] : null;
$geoAcc = isset($_POST['acc'])  && $_POST['acc']  !== '' ? (int) round((float) $_POST['acc']) : null;
$geoTok = isset($_POST['kios']) ? trim((string) $_POST['kios']) : '';
$geo    = geo_validasi_scan($geoLat, $geoLng, $geoAcc, $geoTok);
if (!$geo['ok']) {
    json_out(array(
        'ok' => false,
        'tip' => ($geo['status'] === 'Tanpa GPS') ? 'gps' : 'geo',
        'pesan' => $geo['pesan'],
        'daftar' => daftar_terakhir($tanggal),
    ));
}

/* Nilai kolom geo untuk presensi_log (NULL bila tidak ada koordinat) */
$geoDbLat   = $geoLat;
$geoDbLng   = $geoLng;
$geoDbAcc   = $geoAcc;
$geoDbJarak = ($geo['status'] === 'Dalam Radius') ? (int) $geo['jarak'] : null;
$geoDbTitik = ($geo['status'] === 'Dalam Radius') ? (int) $geo['titik_id'] : null;
$geoDbStat  = ($geo['status'] !== '') ? $geo['status'] : null;
$geoCatatan = ($geo['status'] === 'Dalam Radius') ? ' Lokasi: "' . $geo['titik_nama'] . '" (jarak ' . $geo['jarak'] . ' m).' : '';

/* ---------- 2. Cari warga: KODE KARTU -> NISN/NIS -> NAMA ----------
 * Siswa tidak membawa kartu pun tetap bisa presensi: petugas dapat
 * mengetik NISN/NIS atau NAMA di kolom input kiosk (saran nama
 * muncul otomatis, tinggal pilih). Bila nama menghasilkan lebih
 * dari satu siswa, proses dihentikan dan diminta memilih dari
 * daftar saran supaya tidak salah memasukkan nama orang lain. */
$stmt = mysqli_prepare($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.jenis, u.jabatan, u.foto, k.nama AS kelas_nama
     FROM users u
     LEFT JOIN kelas k ON k.id = u.kelas_id
     WHERE u.kode_kartu = ?
     LIMIT 1");
mysqli_stmt_bind_param($stmt, 's', $kode);
mysqli_stmt_execute($stmt);
$warga = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$warga) {
    /* NISN/NIS (kolom identitas) */
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis, u.jabatan, u.foto, k.nama AS kelas_nama
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.identitas = ?
         LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $warga = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
}

if (!$warga) {
    /* NAMA mirip - diterima hanya bila persis satu hasil */
    $like = '%' . $kode . '%';
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis, u.jabatan, u.foto, k.nama AS kelas_nama
         FROM users u
         LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif' AND u.nama LIKE ?
         ORDER BY u.nama ASC
         LIMIT 2");
    mysqli_stmt_bind_param($stmt, 's', $like);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $cari = array();
    while ($r = mysqli_fetch_assoc($res)) { $cari[] = $r; }
    if (count($cari) === 1) {
        $warga = $cari[0];
    } elseif (count($cari) > 1) {
        json_out(array('ok' => false, 'tip' => 'salah',
            'pesan' => 'Ada ' . count($cari) . ' siswa dengan nama mirip "' . $kode . '". Ketik nama lebih lengkap, lalu pilih dari DAFTAR SARAN di bawah kolom input.',
            'daftar' => daftar_terakhir($tanggal)));
    }
}

if (!$warga) {
    json_out(array('ok' => false, 'tip' => 'salah', 'pesan' => 'Tidak dikenali. Scan kartu, atau ketik NISN / kode kartu / nama siswa.', 'daftar' => daftar_terakhir($tanggal)));
}

$sub = ($warga['kelas_nama'] !== null && $warga['kelas_nama'] !== '') ? $warga['kelas_nama']
     : (($warga['jabatan'] !== null && $warga['jabatan'] !== '') ? $warga['jabatan'] : $warga['jenis']);

/* ---------- 3. Cek presensi_log hari ini ---------- */
$stmt = mysqli_prepare($koneksi,
    "SELECT id, jam_datang, jam_pulang FROM presensi_log
     WHERE user_id = ? AND tanggal = ?
     LIMIT 1");
mysqli_stmt_bind_param($stmt, 'is', $warga['id'], $tanggal);
mysqli_stmt_execute($stmt);
$log = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

/* Mode: pulang bila sekarang sudah >= jam_pulang hari ini */
$mode = ($jamSekarang >= $jamRow['jam_pulang'] && $jamRow['jam_pulang'] !== '00:00:00') ? 'pulang' : 'datang';

/* Referensi waktu masuk = jam_masuk + toleransi_menit */
$tsMasuk    = strtotime($tanggal . ' ' . $jamRow['jam_masuk']);
$tsBatasIn  = strtotime($tanggal . ' ' . $jamRow['batas_scan_masuk']);
$telat      = max(0, (int) floor(($sekarangTs - $tsMasuk) / 60));
$statusDatang = ($sekarangTs <= ($tsMasuk + ((int) $jamRow['toleransi_menit']) * 60)) ? 'Tepat Waktu' : 'Terlambat';

if ($mode === 'datang') {

    /* Sudah scan masuk hari ini? */
    if ($log && $log['jam_datang'] !== null && $log['jam_datang'] !== '') {
        json_out(array(
            'ok' => false, 'tip' => 'info', 'mode' => 'datang',
            'pesan' => 'Sudah scan masuk pukul ' . date('H:i', strtotime($log['jam_datang'])),
            'daftar' => daftar_terakhir($tanggal),
        ));
    }

    /* Lewat batas scan masuk? (setelah jam ini masuk dicatat lewat UKS/wali kelas) */
    if (!$log && $jamRow['batas_scan_masuk'] !== '00:00:00' && $sekarangTs > $tsBatasIn) {
        json_out(array(
            'ok' => false, 'tip' => 'batas', 'mode' => 'datang',
            'pesan' => 'Lewat batas jam masuk (' . substr($jamRow['batas_scan_masuk'], 0, 5) . '). Silakan lapor ke UKS / wali kelas.',
            'daftar' => daftar_terakhir($tanggal),
        ));
    }

    if ($log) {
        /* Sudah ada baris hari ini tanpa jam_datang (mis. dari UKS) -> perbarui */
        $stmt = mysqli_prepare($koneksi,
            "UPDATE presensi_log
             SET jam_datang = NOW(), status_datang = ?, telat_menit = ?, status_harian = 'H', sumber = ?,
                 geo_d_lat = ?, geo_d_lng = ?, geo_d_akurasi = ?, geo_d_jarak = ?, geo_d_titik_id = ?, geo_d_status = ?
             WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'sisddiiisi', $statusDatang, $telat, $mobile,
            $geoDbLat, $geoDbLng, $geoDbAcc, $geoDbJarak, $geoDbTitik, $geoDbStat, $log['id']);
        mysqli_stmt_execute($stmt);
    } else {
        /* Baru: insert log kehadiran */
        $stmt = mysqli_prepare($koneksi,
            "INSERT INTO presensi_log (user_id, tanggal, jam_datang, status_datang, telat_menit, status_harian, sumber,
                                       geo_d_lat, geo_d_lng, geo_d_akurasi, geo_d_jarak, geo_d_titik_id, geo_d_status)
             VALUES (?, ?, NOW(), ?, ?, 'H', ?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'issisddiiis', $warga['id'], $tanggal, $statusDatang, $telat, $mobile,
            $geoDbLat, $geoDbLng, $geoDbAcc, $geoDbJarak, $geoDbTitik, $geoDbStat);
        mysqli_stmt_execute($stmt);
    }

    $pesan = ($statusDatang === 'Tepat Waktu')
        ? 'Presensi datang tercatat. Selamat belajar / bekerja!'
        : 'Presensi datang tercatat terlambat ' . $telat . ' menit.';
    $pesan .= $geoCatatan;

    /* WA otomatis ke orang tua siswa (aman: bila tidak aktif /
       gateway kosong / bukan siswa, langsung dilewati) */
    presensi_wa_orangtua($warga['id'], 'datang', $jamSekarang, $statusDatang, $telat);

    json_out(array(
        'ok' => true, 'tip' => 'ok', 'mode' => 'datang',
        'nama' => $warga['nama'], 'identitas' => $warga['identitas'],
        'sub' => $sub, 'foto' => $warga['foto'],
        'jam' => date('H:i:s'), 'status_datang' => $statusDatang,
        'telat_menit' => $telat, 'pesan' => $pesan,
        'daftar' => daftar_terakhir($tanggal),
    ));
}

/* ---------- 4. Mode pulang ---------- */
if (!$log || $log['jam_datang'] === null || $log['jam_datang'] === '') {
    json_out(array(
        'ok' => false, 'tip' => 'info', 'mode' => 'pulang',
        'pesan' => 'Belum scan datang hari ini',
        'daftar' => daftar_terakhir($tanggal),
    ));
}
if ($log['jam_pulang'] !== null && $log['jam_pulang'] !== '') {
    json_out(array(
        'ok' => false, 'tip' => 'info', 'mode' => 'pulang',
        'pesan' => 'Sudah scan pulang pukul ' . date('H:i', strtotime($log['jam_pulang'])),
        'daftar' => daftar_terakhir($tanggal),
    ));
}

$stmt = mysqli_prepare($koneksi,
    "UPDATE presensi_log
     SET jam_pulang = NOW(),
         geo_p_lat = ?, geo_p_lng = ?, geo_p_akurasi = ?, geo_p_jarak = ?, geo_p_titik_id = ?, geo_p_status = ?
     WHERE id = ?");
mysqli_stmt_bind_param($stmt, 'ddiiisi', $geoDbLat, $geoDbLng, $geoDbAcc, $geoDbJarak, $geoDbTitik, $geoDbStat, $log['id']);
mysqli_stmt_execute($stmt);

/* WA otomatis ke orang tua siswa (pulang) */
presensi_wa_orangtua($warga['id'], 'pulang', $jamSekarang);

json_out(array(
    'ok' => true, 'tip' => 'pulang', 'mode' => 'pulang',
    'nama' => $warga['nama'], 'identitas' => $warga['identitas'],
    'sub' => $sub, 'foto' => $warga['foto'],
    'jam' => date('H:i:s'), 'status_datang' => $statusDatang,
    'telat_menit' => $telat, 'pesan' => 'Presensi pulang tercatat. Selamat jalan & hati-hati di jalan!' . $geoCatatan,
    'daftar' => daftar_terakhir($tanggal),
));
