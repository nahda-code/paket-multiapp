<?php
/* ============================================================
 * E-PRESENSI - admin/laporan.php
 * PUSAT LAPORAN SERAGAM (PDF / WORD / EXCEL)
 * ------------------------------------------------------------
 * Satu halaman untuk mencetak semua laporan Presensi dengan
 * FORMAT YANG SAMA (kop sekolah, tabel, ringkasan, catatan,
 * blok tanda tangan) lewat mesin config/laporan.php:
 *
 *   1. presensi_siswa  - Rekap Presensi Siswa (per siswa bila
 *                        kelas dipilih, per kelas bila Semua)
 *   2. presensi_harian - Presensi Harian Sekolah (per tanggal)
 *   3. presensi_guru   - Rekap Presensi Guru & Staf
 *   4. poin            - Log Pelanggaran & Prestasi (poin)
 *   5. izin            - Izin / Status S-I-A & verifikasinya
 *
 * Pemakaian: pilih filter (periode/kelas/...) lalu klik format
 * PDF, Word, atau Excel pada kartu laporan. Semua laporan bisa
 * diunduh & dicetak langsung.
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('admin', 'kesiswaan', 'piket'))) {
    flash_err('Menu Laporan khusus <b>Administrator, Admin Kesiswaan &amp; Guru Piket</b>.');
    header('Location: dashboard.php');
    exit;
}

/* ============================================================
 * Daftar jenis laporan
 * ============================================================ */
$JENIS = array(
    'presensi_siswa'  => array('nama' => 'Rekap Presensi Siswa',      'ikon' => 'graduation-cap', 'tile' => 'emerald',
                               'desc' => 'Hadir, terlambat, sakit, izin, alfa & persentase kehadiran. Pilih satu kelas untuk rekap per siswa, pilih Semua untuk rekap per rombel.'),
    'presensi_harian' => array('nama' => 'Presensi Harian Sekolah',   'ikon' => 'calendar-days', 'tile' => 'sky',
                               'desc' => 'Jumlah hadir tepat waktu, terlambat, sakit, izin & alfa untuk setiap tanggal pada periode terpilih.'),
    'presensi_guru'   => array('nama' => 'Rekap Presensi Guru & Staf','ikon' => 'presentation',  'tile' => 'indigo',
                               'desc' => 'Kehadiran seluruh guru & staf pada periode terpilih (hadir, terlambat, S, I, A).'),
    'poin'            => array('nama' => 'Log Pelanggaran & Prestasi','ikon' => 'scale',          'tile' => 'rose',
                               'desc' => 'Riwayat pencatatan poin: tanggal, siswa, aturan, nilai poin & catatan. Dapat difilter per jenis & kelas.'),
    'izin'            => array('nama' => 'Izin & Status S-I-A',       'ikon' => 'file-check',     'tile' => 'amber',
                               'desc' => 'Surat izin/sakit/alfa yang masuk, sumber pengajuan, serta status verifikasi wali kelas.'),
);

/* ============================================================
 * Filter bersama (GET)
 * ============================================================ */
$dari = isset($_GET['dari']) ? trim($_GET['dari']) : date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) { $dari = date('Y-m-01'); }
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) { $sampai = date('Y-m-t'); }
if (strtotime($sampai) < strtotime($dari)) { $bantu = $dari; $dari = $sampai; $sampai = $bantu; }

$kelas_id = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$jenis_poin = isset($_GET['jenis_poin']) ? trim($_GET['jenis_poin']) : '';
if (!in_array($jenis_poin, array('Pelanggaran', 'Prestasi'), true)) { $jenis_poin = ''; }
$status_izin = isset($_GET['status_izin']) ? trim($_GET['status_izin']) : '';
if (!in_array($status_izin, array('Menunggu', 'Disetujui', 'Ditolak'), true)) { $status_izin = ''; }

$jenis  = isset($_GET['jenis']) ? trim($_GET['jenis']) : '';
$format = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : '';

/* daftar kelas untuk filter */
$daftar_kelas = array();
$res = mysqli_query($koneksi,
    "SELECT k.id, k.nama, t.aktif FROM kelas k
     JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
     ORDER BY t.aktif DESC, k.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }

$periodeTeks = 'Periode: ' . tgl_id($dari, false) . ' s.d. ' . tgl_id($sampai, false);
$pencetakTeks = $admin_nama . ' (' . label_peran($admin_role) . ')';

/* ============================================================
 * CETAK: bila jenis + format valid -> bangun data & kirim
 * ============================================================ */
if ($jenis !== '' && isset($JENIS[$jenis]) && in_array($format, array('pdf', 'word', 'excel'), true)) {

    $kolom = array(); $baris = array(); $ringkasan = array();
    $subjudul = ''; $catatan = ''; $namaFile = 'laporan_' . $jenis;

    if ($jenis === 'presensi_siswa') {

        if ($kelas_id > 0) {
            /* ---------- Per siswa pada satu kelas ---------- */
            $namaKelas = '';
            foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelas_id) { $namaKelas = $k['nama']; break; } }
            $subjudul = 'Kelas ' . $namaKelas;

            $stmt = mysqli_prepare($koneksi,
                "SELECT u.identitas, u.nama, u.jenis_kelamin,
                        COUNT(pl.id) AS tercatat,
                        SUM(pl.status_harian = 'H' AND pl.status_datang = 'Tepat Waktu') AS h_tepat,
                        SUM(pl.status_harian = 'H' AND pl.status_datang = 'Terlambat') AS h_telat,
                        SUM(pl.status_harian = 'S') AS s,
                        SUM(pl.status_harian = 'I') AS i,
                        SUM(pl.status_harian = 'A') AS a
                 FROM kelas_anggota ka
                 JOIN users u ON u.id = ka.user_id
                 LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal BETWEEN ? AND ?
                 WHERE ka.kelas_id = ? AND ka.is_current = 1 AND u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
                 GROUP BY u.id ORDER BY u.nama ASC");
            mysqli_stmt_bind_param($stmt, 'ssi', $dari, $sampai, $kelas_id);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            $kolom = array(
                array('judul' => 'No',        'lebar' => 5,  'align' => 'C'),
                array('judul' => 'NIS/NISN',  'lebar' => 12, 'align' => 'C'),
                array('judul' => 'Nama Siswa','lebar' => 25, 'align' => 'L'),
                array('judul' => 'JK',        'lebar' => 6,  'align' => 'C'),
                array('judul' => 'Hadir',     'lebar' => 9,  'align' => 'C'),
                array('judul' => 'Terlambat', 'lebar' => 10, 'align' => 'C'),
                array('judul' => 'Sakit',     'lebar' => 8,  'align' => 'C'),
                array('judul' => 'Izin',      'lebar' => 8,  'align' => 'C'),
                array('judul' => 'Alfa',      'lebar' => 8,  'align' => 'C'),
                array('judul' => '% Kehadiran','lebar' => 12, 'align' => 'C'),
            );

            $totH = $totT = $totS = $totI = $totA = 0; $no = 0; $persenJml = 0; $persenN = 0;
            while ($r = mysqli_fetch_assoc($res)) {
                $no++;
                $h = (int) $r['h_tepat'] + (int) $r['h_telat'];
                $total = $h + (int) $r['s'] + (int) $r['i'] + (int) $r['a'];
                $persen = ($total > 0) ? round($h / $total * 100, 1) . '%' : '-';
                if ($total > 0) { $persenJml += (float) str_replace('%', '', $persen); $persenN++; }
                $totH += $h; $totT += (int) $r['h_telat']; $totS += (int) $r['s']; $totI += (int) $r['i']; $totA += (int) $r['a'];
                $baris[] = array($no, ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['nama'],
                                 ($r['jenis_kelamin'] === 'P' ? 'P' : 'L'), $h, (int) $r['h_telat'],
                                 (int) $r['s'], (int) $r['i'], (int) $r['a'], $persen);
            }
            $ringkasan = array(
                array('Jumlah Siswa', $no),
                array('Total Hadir (termasuk terlambat)', $totH . ' kali'),
                array('Total Terlambat', $totT . ' kali'),
                array('Total Sakit / Izin / Alfa', $totS . ' / ' . $totI . ' / ' . $totA),
                array('Rata-rata % Kehadiran', ($persenN > 0 ? round($persenJml / $persenN, 1) . '%' : '-')),
            );
            $catatan = 'Hadir dihitung dari scan gerbang & absensi kelas. Alfa tanpa keterangan perlu tindak lanjut wali kelas & guru wali pendamping.';
            $namaFile = 'laporan_presensi_siswa_' . ($namaKelas !== '' ? preg_replace('/[^A-Za-z0-9]+/', '_', $namaKelas) : 'kelas');

        } else {
            /* ---------- Per kelas (Semua Kelas) ---------- */
            $subjudul = 'Semua Rombel (Ringkasan per Kelas)';
            $stmt = mysqli_prepare($koneksi,
                "SELECT k.nama, k.tingkat,
                        SUM(pl.status_harian = 'H' AND pl.status_datang = 'Tepat Waktu') AS h_tepat,
                        SUM(pl.status_harian = 'H' AND pl.status_datang = 'Terlambat') AS h_telat,
                        SUM(pl.status_harian = 'S') AS s,
                        SUM(pl.status_harian = 'I') AS i,
                        SUM(pl.status_harian = 'A') AS a,
                        (SELECT COUNT(*) FROM kelas_anggota ka2 JOIN users u2 ON u2.id = ka2.user_id
                          WHERE ka2.kelas_id = k.id AND ka2.is_current = 1 AND u2.jenis = 'Siswa' AND u2.status_aktif = 'aktif') AS jml
                 FROM kelas k
                 LEFT JOIN kelas_anggota ka ON ka.kelas_id = k.id AND ka.is_current = 1
                 LEFT JOIN users u ON u.id = ka.user_id AND u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
                 LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal BETWEEN ? AND ?
                 WHERE k.tahun_ajaran_id = (SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1)
                 GROUP BY k.id ORDER BY k.nama ASC");
            mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            $kolom = array(
                array('judul' => 'No',    'lebar' => 6,  'align' => 'C'),
                array('judul' => 'Kelas', 'lebar' => 18, 'align' => 'L'),
                array('judul' => 'Tingkat','lebar' => 9, 'align' => 'C'),
                array('judul' => 'Siswa', 'lebar' => 9,  'align' => 'C'),
                array('judul' => 'Hadir', 'lebar' => 11, 'align' => 'C'),
                array('judul' => 'Terlambat','lebar' => 12, 'align' => 'C'),
                array('judul' => 'Sakit', 'lebar' => 10, 'align' => 'C'),
                array('judul' => 'Izin',  'lebar' => 10, 'align' => 'C'),
                array('judul' => 'Alfa',  'lebar' => 10, 'align' => 'C'),
            );
            $no = 0; $jmlSiswa = 0;
            while ($r = mysqli_fetch_assoc($res)) {
                $no++;
                $jmlSiswa += (int) $r['jml'];
                $baris[] = array($no, $r['nama'], $r['tingkat'], (int) $r['jml'],
                                 (int) $r['h_tepat'] + (int) $r['h_telat'], (int) $r['h_telat'],
                                 (int) $r['s'], (int) $r['i'], (int) $r['a']);
            }
            $ringkasan = array(
                array('Jumlah Rombel', $no),
                array('Jumlah Siswa Aktif', $jmlSiswa),
            );
            $catatan = 'Pilih satu kelas pada filter di atas untuk mendapatkan rekap presensi per siswa.';
        }
    }

    if ($jenis === 'presensi_harian') {
        $subjudul = 'Ringkasan Per Tanggal (Warga Sekolah)';
        $stmt = mysqli_prepare($koneksi,
            "SELECT pl.tanggal,
                    SUM(pl.status_datang = 'Tepat Waktu') AS tepat,
                    SUM(pl.status_datang = 'Terlambat') AS telat,
                    SUM(pl.status_harian = 'S') AS s,
                    SUM(pl.status_harian = 'I') AS i,
                    SUM(pl.status_harian = 'A') AS a,
                    COUNT(*) AS tercatat
             FROM presensi_log pl
             JOIN users u ON u.id = pl.user_id
             WHERE pl.tanggal BETWEEN ? AND ?
             GROUP BY pl.tanggal ORDER BY pl.tanggal ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',        'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Tanggal',   'lebar' => 20, 'align' => 'L'),
            array('judul' => 'Hari',      'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Tepat Waktu','lebar' => 13, 'align' => 'C'),
            array('judul' => 'Terlambat', 'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Sakit',     'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Izin',      'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Alfa',      'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Total Tercatat','lebar' => 13, 'align' => 'C'),
        );
        $no = 0; $jmlTepat = $jmlTelat = $jmlA = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $jmlTepat += (int) $r['tepat']; $jmlTelat += (int) $r['telat']; $jmlA += (int) $r['a'];
            $baris[] = array($no, tgl_id($r['tanggal'], false), nama_hari(date('N', strtotime($r['tanggal']))),
                             (int) $r['tepat'], (int) $r['telat'], (int) $r['s'], (int) $r['i'],
                             (int) $r['a'], (int) $r['tercatat']);
        }
        $ringkasan = array(
            array('Jumlah Tanggal Tercatat', $no),
            array('Total Datang Tepat Waktu', $jmlTepat . ' kali'),
            array('Total Terlambat', $jmlTelat . ' kali'),
            array('Total Alfa', $jmlA . ' kali'),
        );
        $catatan = 'Baris tanpa data presensi (belum scan & belum diabsen) tidak dihitung. Data diambil dari kiosk gerbang, scan HP, absensi kelas & UKS.';
    }

    if ($jenis === 'presensi_guru') {
        $subjudul = 'Seluruh Guru & Staf';
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.nama, u.identitas, u.jabatan,
                    SUM(pl.status_harian = 'H' AND pl.status_datang = 'Tepat Waktu') AS h_tepat,
                    SUM(pl.status_harian = 'H' AND pl.status_datang = 'Terlambat') AS h_telat,
                    SUM(pl.status_harian = 'S') AS s,
                    SUM(pl.status_harian = 'I') AS i,
                    SUM(pl.status_harian = 'A') AS a
             FROM users u
             LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal BETWEEN ? AND ?
             WHERE u.jenis IN ('Guru','Staf') AND u.status_aktif = 'aktif'
             GROUP BY u.id ORDER BY u.jenis ASC, u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',        'lebar' => 6,  'align' => 'C'),
            array('judul' => 'NIP/Identitas','lebar' => 17, 'align' => 'C'),
            array('judul' => 'Nama',      'lebar' => 24, 'align' => 'L'),
            array('judul' => 'Jabatan/Mapel','lebar' => 21, 'align' => 'L'),
            array('judul' => 'Hadir',     'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Terlambat', 'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Sakit',     'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Izin',      'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Alfa',      'lebar' => 8,  'align' => 'C'),
        );
        $no = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $baris[] = array($no, ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['nama'],
                             ($r['jabatan'] !== null && $r['jabatan'] !== '' ? $r['jabatan'] : '-'),
                             (int) $r['h_tepat'] + (int) $r['h_telat'], (int) $r['h_telat'],
                             (int) $r['s'], (int) $r['i'], (int) $r['a']);
        }
        $ringkasan = array(
            array('Jumlah Guru & Staf', $no),
            array('Hari Efektif Periode', max(1, round((strtotime($sampai) - strtotime($dari)) / 86400) + 1)),
        );
        $catatan = 'Kehadiran guru & staf dari scan gerbang/kiosk. Bila presensi pegawai tidak diwajibkan, angka akan kosong.';
    }

    if ($jenis === 'poin') {
        $subjudul = ($jenis_poin !== '' ? $jenis_poin . ' - ' : '') . 'Riwayat Pencatatan Poin'
                  . ($kelas_id > 0 ? ' - Kelas ' : '');
        if ($kelas_id > 0) {
            foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelas_id) { $subjudul .= $k['nama']; break; } }
        }

        $cond  = "pp.tanggal BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari, $sampai);
        if ($jenis_poin !== '') { $cond .= " AND pa.jenis = ?"; $types .= 's'; $vals[] = $jenis_poin; }
        if ($kelas_id > 0)     { $cond .= " AND u.kelas_id = ?"; $types .= 'i'; $vals[] = $kelas_id; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT pp.tanggal, pp.jam, pp.poin, pp.catatan, u.nama, u.identitas,
                    pa.jenis, pa.nama AS aturan, k.nama AS kelas_nama
             FROM presensi_poin pp
             JOIN users u ON u.id = pp.user_id
             JOIN presensi_aturan pa ON pa.id = pp.aturan_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             WHERE $cond
             ORDER BY pp.tanggal DESC, pp.jam DESC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 12, 'align' => 'L'),
            array('judul' => 'Jam',     'lebar' => 7,  'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 17, 'align' => 'L'),
            array('judul' => 'Kelas',   'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Jenis',   'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Aturan Pelanggaran / Prestasi','lebar' => 21, 'align' => 'L'),
            array('judul' => 'Poin',    'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Catatan', 'lebar' => 18, 'align' => 'L'),
        );
        $no = 0; $jmlMin = 0; $jmlPlus = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ((int) $r['poin'] < 0) { $jmlMin += abs((int) $r['poin']); } else { $jmlPlus += (int) $r['poin']; }
            $baris[] = array($no, tgl_id($r['tanggal'], false), substr($r['jam'], 0, 5), $r['nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'), $r['jenis'],
                             $r['aturan'], (int) $r['poin'], ($r['catatan'] !== null ? $r['catatan'] : '-'));
        }
        $ringkasan = array(
            array('Jumlah Peristiwa', $no),
            array('Total Poin Pelanggaran', '-' . $jmlMin),
            array('Total Poin Prestasi', '+' . $jmlPlus),
        );
        $catatan = 'Poin pelanggaran menipiskan akumulasi siswa; saat mendekati ambang BK, WA pembinaan otomatis dikirim ke wali kelas, guru wali pendamping & Guru BK.';
        $namaFile = 'laporan_poin_' . ($jenis_poin !== '' ? strtolower($jenis_poin) : 'semua');
    }

    if ($jenis === 'izin') {
        $subjudul = 'Pengajuan Izin / Sakit / Alfa'
                  . ($status_izin !== '' ? ' - Status ' . $status_izin : '');

        $cond  = "pi.tanggal BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari, $sampai);
        if ($status_izin !== '') { $cond .= " AND pi.status = ?"; $types .= 's'; $vals[] = $status_izin; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT pi.tanggal, pi.jenis, pi.keterangan, pi.sumber, pi.status, u.nama,
                    k.nama AS kelas_nama
             FROM presensi_izin pi
             JOIN users u ON u.id = pi.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             WHERE $cond
             ORDER BY pi.tanggal DESC, u.nama ASC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 15, 'align' => 'L'),
            array('judul' => 'Nama Siswa','lebar' => 21, 'align' => 'L'),
            array('judul' => 'Kelas',   'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Jenis',   'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Keterangan','lebar' => 22, 'align' => 'L'),
            array('judul' => 'Sumber',  'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Status',  'lebar' => 12, 'align' => 'C'),
        );
        $no = 0; $stOk = $stTunggu = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['status'] === 'Disetujui' || $r['status'] === 'Ditambahkan') { $stOk++; }
            if ($r['status'] === 'Menunggu') { $stTunggu++; }
            $baris[] = array($no, tgl_id($r['tanggal'], false), $r['nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'), $r['jenis'],
                             ($r['keterangan'] !== null ? $r['keterangan'] : '-'), $r['sumber'], $r['status']);
        }
        $ringkasan = array(
            array('Jumlah Pengajuan', $no),
            array('Disetujui / Ditambahkan', $stOk),
            array('Masih Menunggu Verifikasi', $stTunggu),
        );
        $catatan = 'Sumber "Orang Tua" masuk lewat portal orang tua; verifikasi dilakukan wali kelas pada menu Absensi Kelas.';
        $namaFile = 'laporan_izin' . ($status_izin !== '' ? '_' . strtolower($status_izin) : '');
    }

    laporan_kirim(array(
        'format'    => $format,
        'judul'     => $JENIS[$jenis]['nama'],
        'subjudul'  => $subjudul,
        'periode'   => $periodeTeks,
        'kolom'     => $kolom,
        'baris'     => $baris,
        'ringkasan' => $ringkasan,
        'catatan'   => $catatan,
        'orientasi' => 'L',
        'aplikasi'  => 'Aplikasi Presensi',
        'pencetak'  => $pencetakTeks,
        'nama_file' => $namaFile,
    ));
    exit;
}

/* ============================================================
 * TAMPILAN HUB: kartu laporan + filter
 * ============================================================ */
$aktif    = 'laporan';
$judul    = 'Laporan Cetak';
$subjudul = 'Cetak laporan Presensi dalam format PDF, Word, atau Excel dengan kop sekolah &amp; tanda tangan otomatis';
require_once '_header.php';

/* tautan kartu mempertahankan filter aktif */
$qsFilter = 'dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai)
          . '&kelas=' . $kelas_id
          . '&jenis_poin=' . urlencode($jenis_poin)
          . '&status_izin=' . urlencode($status_izin);
?>

<!-- ---------- Filter periode & kelas ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="filter" class="w-5 h-5 text-emerald-600"></i> Filter Laporan
    </h2>
    <?php tombol_laporan_format('laporan.php?jenis=presensi_siswa&' . $qsFilter, 'Cepat: Rekap Siswa'); ?>
  </div>
  <form method="GET" action="laporan.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Dari Tanggal</label>
      <input type="date" name="dari" value="<?php echo e($dari); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Sampai Tanggal</label>
      <input type="date" name="sampai" value="<?php echo e($sampai); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Kelas (untuk rekap siswa &amp; poin)</label>
      <select name="kelas" class="inp !h-10 !text-xs w-full">
        <option value="0">Semua Kelas</option>
        <?php foreach ($daftar_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>" <?php echo ($kelas_id === (int) $k['id']) ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Jenis Poin (untuk laporan poin)</label>
      <select name="jenis_poin" class="inp !h-10 !text-xs w-full">
        <option value="">Semua</option>
        <option value="Pelanggaran" <?php echo ($jenis_poin === 'Pelanggaran') ? 'selected' : ''; ?>>Pelanggaran</option>
        <option value="Prestasi" <?php echo ($jenis_poin === 'Prestasi') ? 'selected' : ''; ?>>Prestasi</option>
      </select>
    </div>
    <div class="flex items-end">
      <button type="submit" class="btn-glossy h-10 px-4 rounded-xl text-xs font-extrabold inline-flex items-center gap-2 w-full justify-center">
        <i data-lucide="check" class="w-4 h-4"></i> Terapkan Filter
      </button>
    </div>
  </form>
  <p class="text-[11px] text-slate-500 font-semibold mt-3">
    <i data-lucide="calendar" class="w-3.5 h-3.5 inline"></i>
    Periode aktif: <b class="text-slate-700"><?php echo e(tgl_id($dari, false)); ?> s.d. <?php echo e(tgl_id($sampai, false)); ?></b>
    &bull; status izin tambahan:
    <b class="text-slate-700"><?php echo ($status_izin !== '' ? e($status_izin) : 'semua status'); ?></b>
  </p>
</div>

<!-- ---------- Kartu laporan ---------- -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
  <?php foreach ($JENIS as $id => $j): ?>
  <div class="glass glass-hover rounded-2xl p-5 flex flex-col gap-3">
    <div class="flex items-start gap-3">
      <span class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 <?php
        $petaTile = array('emerald' => 'bg-emerald-500/10 border-emerald-400/25 text-emerald-600',
                          'sky' => 'bg-sky-500/10 border-sky-400/25 text-sky-600',
                          'indigo' => 'bg-indigo-500/10 border-indigo-400/25 text-indigo-600',
                          'rose' => 'bg-rose-500/10 border-rose-400/25 text-rose-600',
                          'amber' => 'bg-amber-500/10 border-amber-400/25 text-amber-600');
        echo isset($petaTile[$j['tile']]) ? $petaTile[$j['tile']] : $petaTile['emerald'];
      ?>">
        <i data-lucide="<?php echo e($j['ikon']); ?>" class="w-5 h-5"></i>
      </span>
      <div>
        <h3 class="font-extrabold text-slate-800 text-sm"><?php echo e($j['nama']); ?></h3>
        <p class="text-[11px] text-slate-500 font-semibold leading-relaxed mt-1"><?php echo e($j['desc']); ?></p>
      </div>
    </div>
    <div class="mt-auto pt-1">
      <?php tombol_laporan_format('laporan.php?jenis=' . $id . '&' . $qsFilter); ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- ---------- Info format ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mt-5 flex items-start gap-3 border border-emerald-200/70 bg-emerald-50/60">
  <span class="w-9 h-9 rounded-xl bg-emerald-500/10 border border-emerald-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="printer" class="w-4.5 h-4.5 text-emerald-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b>PDF</b> siap diunduh &amp; dicetak (kop sekolah + tanda tangan otomatis), <b>Word</b> (.doc) bisa diedit sebelum
    dijadikan dokumen resmi, <b>Excel</b> (.xls) cocok untuk diolah ulang / diarsipkan.
    Identitas sekolah pada kop diambil dari menu <b>Identitas Sekolah</b>; Kepala Sekolah pada blok tanda tangan
    diambil dari pengaturan yang sama.
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php require_once '_footer.php'; ?>
