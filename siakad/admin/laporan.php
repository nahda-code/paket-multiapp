<?php
/* ============================================================
 * SIAKAD - admin/laporan.php
 * PUSAT LAPORAN SERAGAM (PDF / WORD / EXCEL)
 * ------------------------------------------------------------
 * Semua laporan Kurikulum dengan FORMAT SAMA lewat mesin
 * config/laporan.php (kop sekolah, tabel, ringkasan, catatan,
 * blok tanda tangan):
 *
 *   WAKA KURIKULUM / ADMIN:
 *   1. siswa_kelas - Daftar Siswa per Kelas (poin, WA, status)
 *   2. wali_kelas  - Penetapan Wali Kelas per rombel
 *   3. guru_wali   - Penugasan Guru Wali Pendamping
 *                    (ringkas per guru / rinci per siswa binaan)
 *   4. jadwal      - Jadwal Pelajaran per Kelas
 *   5. nilai       - Rekap Penilaian Kompetensi (BB-SB) per Kelas
 *
 *   WALI KELAS (akun guru):
 *   6. wali_saya   - Laporan Perkembangan Kelas Yang Diampu
 *                    (presensi, poin, status BK, catatan)
 *
 *   GURU WALI PENDAMPING (akun guru):
 *   7. binaan_saya - Laporan Siswa Binaan Saya
 *                    (presensi, poin, status BK, catatan binaan)
 *
 * Tugas Guru Wali mengacu kebijakan pemerintah (pendampingan
 * individu siswa); laporan ini menjadi bukti pembinaan.
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

/* ============================================================
 * Filter bersama (GET)
 * ============================================================ */
$dari = isset($_GET['dari']) ? trim($_GET['dari']) : date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) { $dari = date('Y-m-01'); }
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) { $sampai = date('Y-m-t'); }
if (strtotime($sampai) < strtotime($dari)) { $bantu = $dari; $dari = $sampai; $sampai = $bantu; }

$kelas_id = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$mode_gw  = (isset($_GET['mode']) && $_GET['mode'] === 'rinci') ? 'rinci' : 'ringkas';
$taId     = (int) (isset($_GET['ta']) ? $_GET['ta'] : 0);
if ($taId <= 0) {
    $rA = mysqli_query($koneksi, "SELECT id FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
    if ($rA && $r = mysqli_fetch_assoc($rA)) { $taId = (int) $r['id']; }
}

/* daftar kelas + guru binaan (untuk kartu guru) */
$daftar_kelas = array();
$res = mysqli_query($koneksi,
    "SELECT k.id, k.nama, k.tahun_ajaran_id, t.aktif FROM kelas k
     JOIN tahun_ajaran t ON t.id = k.tahun_ajaran_id
     ORDER BY t.aktif DESC, k.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_kelas[] = $r; }

$daftar_gw = array();
$res = mysqli_query($koneksi,
    "SELECT DISTINCT a.id, a.nama FROM guru_wali_siswa gw
     JOIN admins a ON a.id = gw.guru_id ORDER BY a.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_gw[] = $r; }

/* ---------- Peran: guru = laporan wali kelas / guru wali saja ---------- */
$isGuru = ($admin_role === 'guru');
$kelasWaliSaya = array();      /* rombel yang diampu sebagai wali kelas */
$sayaPunyaBinaan = false;      /* ada siswa binaan sebagai guru wali */

if ($isGuru) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT k.id, k.nama FROM kelas k
         WHERE k.wali_id = ?
         ORDER BY k.tahun_ajaran_id DESC, k.nama ASC");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) { $kelasWaliSaya[] = $r; }

    $stmt = mysqli_prepare($koneksi, "SELECT COUNT(*) AS c FROM guru_wali_siswa WHERE guru_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $sayaPunyaBinaan = ((int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'] > 0);
}

$JENIS = array();
if (!$isGuru) {
    $JENIS['siswa_kelas'] = array('nama' => 'Daftar Siswa per Kelas', 'ikon' => 'graduation-cap', 'tile' => 'sky',
        'desc' => 'NIS/NISN, jenis kelamin, WhatsApp, status & akumulasi poin seluruh siswa. Pilih kelas atau Semua.');
    $JENIS['wali_kelas'] = array('nama' => 'Penetapan Wali Kelas', 'ikon' => 'user-check', 'tile' => 'rose',
        'desc' => 'Rombel, jumlah siswa, wali kelas & nomor WA - bukti penetapan wali kelas oleh Waka Kurikulum.');
    $JENIS['guru_wali'] = array('nama' => 'Penugasan Guru Wali Pendamping', 'ikon' => 'user-round-check', 'tile' => 'cyan',
        'desc' => 'Ringkas: jumlah binaan per guru wali. Rinci: satu baris per siswa binaan beserta fokus pendampingannya.');
    $JENIS['jadwal'] = array('nama' => 'Jadwal Pelajaran per Kelas', 'ikon' => 'calendar-days', 'tile' => 'indigo',
        'desc' => 'Hari, jam, mapel, guru pengampu & ruangan sesuai hasil generate jadwal.');
    $JENIS['nilai'] = array('nama' => 'Rekap Penilaian per Kelas', 'ikon' => 'star', 'tile' => 'pink',
        'desc' => 'Capaian kompetensi siswa (BB/MB/BSH/SB) per mapel & tujuan pembelajaran.');
}
if ($isGuru && count($kelasWaliSaya) > 0) {
    $JENIS['wali_saya'] = array('nama' => 'Laporan Kelas Wali Kelas Saya', 'ikon' => 'heart-handshake', 'tile' => 'rose',
        'desc' => 'Perkembangan siswa kelas yang diampu: kehadiran periode terpilih, poin, status BK & catatan pembinaan terakhir.');
}
if ($isGuru && $sayaPunyaBinaan) {
    $JENIS['binaan_saya'] = array('nama' => 'Laporan Siswa Binaan Saya', 'ikon' => 'user-round-check', 'tile' => 'cyan',
        'desc' => 'Daftar siswa binaan sebagai Guru Wali Pendamping beserta kehadiran, poin, status BK & catatan pendampingan.');
}
if (count($JENIS) === 0) {
    $JENIS['kosong'] = array('nama' => 'Belum Ada Laporan untuk Peran Ini', 'ikon' => 'file-x', 'tile' => 'slate',
        'desc' => 'Laporan wali kelas muncul setelah Bapak/Ibu ditetapkan sebagai wali kelas; laporan siswa binaan muncul setelah Waka Kurikulum menugaskan siswa binaan pada menu Guru Wali Pendamping.');
}

$jenis  = isset($_GET['jenis']) ? trim($_GET['jenis']) : '';
$format = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : '';

$periodeTeks = 'Periode: ' . tgl_id($dari, false) . ' s.d. ' . tgl_id($sampai, false);
$pencetakTeks = $admin_nama . ' (' . label_peran($admin_role) . ')';

/* potong teks panjang untuk kolom catatan */
function potong_teks($teks, $maks = 90) {
    $teks = trim((string) $teks);
    if ($teks === '') { return '-'; }
    if (mb_strlen($teks) <= $maks) { return $teks; }
    return mb_substr($teks, 0, $maks - 1) . '…';
}

/* ============================================================
 * CETAK
 * ============================================================ */
if ($jenis !== '' && isset($JENIS[$jenis]) && $jenis !== 'kosong' && in_array($format, array('pdf', 'word', 'excel'), true)) {

    $kolom = array(); $baris = array(); $ringkasan = array();
    $subjudul = ''; $catatan = ''; $namaFile = 'laporan_' . $jenis;

    /* ---------- 1. Daftar Siswa per Kelas ---------- */
    if ($jenis === 'siswa_kelas') {
        $subjudul = $kelas_id > 0 ? '' : 'Semua Kelas';
        foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelas_id) { $subjudul = 'Kelas ' . $k['nama']; break; } }

        $cond  = $kelas_id > 0 ? "ka.kelas_id = ?" : "1=1";
        $types = $kelas_id > 0 ? 'i' : '';
        $vals  = $kelas_id > 0 ? array($kelas_id) : array();
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.identitas, u.nama, u.jenis_kelamin, u.no_wa, u.status_aktif,
                    u.poin_pelanggaran, u.poin_prestasi, k.nama AS kelas_nama
             FROM kelas_anggota ka
             JOIN users u ON u.id = ka.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             WHERE ka.is_current = 1 AND u.jenis = 'Siswa' AND $cond
             ORDER BY k.nama ASC, u.nama ASC");
        if ($kelas_id > 0) { mysqli_stmt_bind_param($stmt, 'i', $kelas_id); }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',       'lebar' => 5,  'align' => 'C'),
            array('judul' => 'NIS/NISN', 'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 24, 'align' => 'L'),
            array('judul' => 'JK',       'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Kelas',    'lebar' => 11, 'align' => 'C'),
            array('judul' => 'WhatsApp', 'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Poin Pelanggaran','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Poin Prestasi','lebar' => 8,  'align' => 'C'),
            array('judul' => 'Status',   'lebar' => 9,  'align' => 'C'),
        );
        $no = 0; $jmlL = $jmlP = 0; $jmlAktif = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['jenis_kelamin'] === 'L') { $jmlL++; } elseif ($r['jenis_kelamin'] === 'P') { $jmlP++; }
            if ($r['status_aktif'] === 'aktif') { $jmlAktif++; }
            $baris[] = array($no, ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['nama'],
                             ($r['jenis_kelamin'] === 'P' ? 'P' : 'L'),
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'),
                             ($r['no_wa'] !== null && $r['no_wa'] !== '' ? $r['no_wa'] : '-'),
                             (int) $r['poin_pelanggaran'], '+' . (int) $r['poin_prestasi'], ucfirst($r['status_aktif']));
        }
        $ringkasan = array(
            array('Jumlah Siswa', $no),
            array('Laki-laki / Perempuan', $jmlL . ' / ' . $jmlP),
            array('Status Aktif', $jmlAktif),
        );
        $catatan = 'Poin pelanggaran bernilai negatif (akumulasi); poin prestasi positif. Data poin diproses dari aplikasi Presensi.';
    }

    /* ---------- 2. Penetapan Wali Kelas ---------- */
    if ($jenis === 'wali_kelas') {
        $namaTa = '';
        foreach ($daftar_kelas as $k) { if ((int) $k['id'] > 0) {} }
        $rT = mysqli_query($koneksi, "SELECT nama, semester FROM tahun_ajaran WHERE id = " . $taId . " LIMIT 1");
        if ($rT && $r = mysqli_fetch_assoc($rT)) { $namaTa = $r['nama'] . ' - ' . $r['semester']; }
        $subjudul = 'Tahun Ajaran ' . ($namaTa !== '' ? $namaTa : $taId);

        $stmt = mysqli_prepare($koneksi,
            "SELECT k.nama, k.tingkat,
                    (SELECT COUNT(*) FROM kelas_anggota ka JOIN users u ON u.id = ka.user_id
                      WHERE ka.kelas_id = k.id AND ka.is_current = 1 AND u.jenis = 'Siswa' AND u.status_aktif = 'aktif') AS jml,
                    a.nama AS wali_nama, a.username AS wali_user, a.no_wa AS wali_wa
             FROM kelas k
             LEFT JOIN admins a ON a.id = k.wali_id
             WHERE k.tahun_ajaran_id = ?
             ORDER BY k.tingkat ASC, k.nama ASC");
        mysqli_stmt_bind_param($stmt, 'i', $taId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Kelas',   'lebar' => 16, 'align' => 'L'),
            array('judul' => 'Tingkat', 'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Jumlah Siswa','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Wali Kelas','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Akun',    'lebar' => 13, 'align' => 'C'),
            array('judul' => 'WhatsApp','lebar' => 14, 'align' => 'C'),
        );
        $no = 0; $jmlTetap = 0; $jmlSiswa = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $jmlSiswa += (int) $r['jml'];
            if ($r['wali_nama'] !== null) { $jmlTetap++; }
            $baris[] = array($no, $r['nama'], $r['tingkat'], (int) $r['jml'],
                             ($r['wali_nama'] !== null ? $r['wali_nama'] : 'BELUM DITETAPKAN'),
                             ($r['wali_user'] !== null ? $r['wali_user'] : '-'),
                             ($r['wali_wa'] !== null && $r['wali_wa'] !== '' ? $r['wali_wa'] : '-'));
        }
        $ringkasan = array(
            array('Jumlah Rombel', $no),
            array('Wali Kelas Sudah Ditentapkan', $jmlTetap),
            array('Wali Kelas Belum Ditentapkan', $no - $jmlTetap),
            array('Total Siswa Aktif', $jmlSiswa),
        );
        $catatan = 'Wali kelas menerima WA pembinaan awal otomatis saat poin siswa mendekati ambang BK; penetapan berlaku di SIAKAD, Presensi & alur BK.';
    }

    /* ---------- 3. Penugasan Guru Wali Pendamping ---------- */
    if ($jenis === 'guru_wali') {
        if ($mode_gw === 'rinci') {
            $subjudul = 'Rinci - Satu Baris per Siswa Binaan';
            $stmt = mysqli_prepare($koneksi,
                "SELECT a.nama AS guru_nama, u.nama AS siswa_nama, u.identitas, u.jenis_kelamin,
                        k.nama AS kelas_nama, gw.catatan_tugas, gw.tahun_ajaran_id
                 FROM guru_wali_siswa gw
                 JOIN admins a ON a.id = gw.guru_id
                 JOIN users u ON u.id = gw.user_id
                 LEFT JOIN kelas k ON k.id = u.kelas_id
                 ORDER BY a.nama ASC, u.nama ASC");
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            $kolom = array(
                array('judul' => 'No',       'lebar' => 5,  'align' => 'C'),
                array('judul' => 'Guru Wali','lebar' => 20, 'align' => 'L'),
                array('judul' => 'Nama Siswa','lebar' => 22, 'align' => 'L'),
                array('judul' => 'NIS/NISN', 'lebar' => 12, 'align' => 'C'),
                array('judul' => 'JK',       'lebar' => 5,  'align' => 'C'),
                array('judul' => 'Kelas',    'lebar' => 10, 'align' => 'C'),
                array('judul' => 'Fokus Pendampingan','lebar' => 26, 'align' => 'L'),
            );
            $no = 0; $jmlGuru = 0; $guruTerakhir = null;
            while ($r = mysqli_fetch_assoc($res)) {
                $no++;
                if ($guruTerakhir !== $r['guru_nama']) { $jmlGuru++; $guruTerakhir = $r['guru_nama']; }
                $baris[] = array($no, $r['guru_nama'], $r['siswa_nama'],
                                 ($r['identitas'] !== null ? $r['identitas'] : '-'),
                                 ($r['jenis_kelamin'] === 'P' ? 'P' : 'L'),
                                 ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'),
                                 potong_teks($r['catatan_tugas'], 60));
            }
            $ringkasan = array(
                array('Jumlah Guru Wali Pendamping', $jmlGuru),
                array('Jumlah Siswa Binaan', $no),
                array('Rasio Rata-rata', ($jmlGuru > 0 ? '~' . ceil($no / $jmlGuru) . ' siswa per guru wali' : '-')),
            );
            $catatan = 'Guru wali mendampingi siswa secara individual sesuai kebijakan pemerintah (pendampingan akademik & pembentukan karakter); penugasan dikelola Waka Kurikulum.';
            $namaFile = 'laporan_guru_wali_rinci';
        } else {
            $subjudul = 'Ringkas - Jumlah Binaan per Guru Wali';
            $stmt = mysqli_prepare($koneksi,
                "SELECT a.nama AS guru_nama, a.username, a.role, a.no_wa, COUNT(gw.id) AS jml,
                        GROUP_CONCAT(DISTINCT gw.catatan_tugas SEPARATOR '; ') AS fokus
                 FROM guru_wali_siswa gw
                 JOIN admins a ON a.id = gw.guru_id
                 GROUP BY gw.guru_id ORDER BY a.nama ASC");
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            $kolom = array(
                array('judul' => 'No',        'lebar' => 5,  'align' => 'C'),
                array('judul' => 'Nama Guru Wali','lebar' => 24, 'align' => 'L'),
                array('judul' => 'Akun',      'lebar' => 12, 'align' => 'C'),
                array('judul' => 'Peran',     'lebar' => 11, 'align' => 'C'),
                array('judul' => 'Jumlah Siswa Binaan','lebar' => 12, 'align' => 'C'),
                array('judul' => 'WhatsApp',  'lebar' => 13, 'align' => 'C'),
                array('judul' => 'Fokus Pendampingan','lebar' => 26, 'align' => 'L'),
            );
            $no = 0; $totalBinaan = 0;
            while ($r = mysqli_fetch_assoc($res)) {
                $no++;
                $totalBinaan += (int) $r['jml'];
                $baris[] = array($no, $r['guru_nama'], $r['username'], label_peran($r['role']),
                                 (int) $r['jml'],
                                 ($r['no_wa'] !== null && $r['no_wa'] !== '' ? $r['no_wa'] : '-'),
                                 potong_teks($r['fokus'], 70));
            }
            $ringkasan = array(
                array('Jumlah Guru Wali Pendamping', $no),
                array('Total Penugasan Siswa Binaan', $totalBinaan),
            );
            $catatan = 'Setiap pelanggaran/aktivitas siswa binaan otomatis dinotifikasikan (WA) ke guru wali layaknya wali kelas, sehingga guru wali ikut terlibat pada alur BK.';
            $namaFile = 'laporan_guru_wali_ringkas';
        }
    }

    /* ---------- 4. Jadwal Pelajaran per Kelas ---------- */
    if ($jenis === 'jadwal') {
        $subjudul = '';
        foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelas_id) { $subjudul = 'Kelas ' . $k['nama']; break; } }
        if ($subjudul === '') { $subjudul = 'Kelas Terpilih'; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT sj.hari, sl.label, sl.jam_mulai, sl.jam_selesai, sl.tipe,
                    m.nama AS mapel_nama, a.nama AS guru_nama, r.nama AS ruangan_nama
             FROM siakad_jadwal sj
             JOIN siakad_slot sl ON sl.hari = sj.hari AND sl.urutan = sj.urutan AND sl.aktif = 1
             JOIN siakad_mapel m ON m.id = sj.mapel_id
             JOIN admins a ON a.id = sj.guru_id
             LEFT JOIN ruangan r ON r.id = sj.ruangan_id
             WHERE sj.kelas_id = ? AND sj.tahun_ajaran_id = ?
             ORDER BY sj.hari ASC, sl.jam_mulai ASC");
        mysqli_stmt_bind_param($stmt, 'ii', $kelas_id, $taId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',   'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Hari', 'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Slot', 'lebar' => 15, 'align' => 'L'),
            array('judul' => 'Jam',  'lebar' => 13, 'align' => 'C'),
            array('judul' => 'Kegiatan / Mata Pelajaran','lebar' => 25, 'align' => 'L'),
            array('judul' => 'Guru Pengampu','lebar' => 20, 'align' => 'L'),
            array('judul' => 'Ruangan','lebar' => 12, 'align' => 'C'),
        );
        $namaHari = array(1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu');
        $no = 0; $jmlJP = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['tipe'] === 'Pelajaran') { $jmlJP++; }
            $baris[] = array($no, (isset($namaHari[(int) $r['hari']]) ? $namaHari[(int) $r['hari']] : $r['hari']),
                             $r['label'],
                             substr($r['jam_mulai'], 0, 5) . ' - ' . substr($r['jam_selesai'], 0, 5),
                             ($r['tipe'] === 'Pelajaran' ? $r['mapel_nama'] : $r['label'] . ' (non-pelajaran)'),
                             ($r['tipe'] === 'Pelajaran' ? $r['guru_nama'] : '-'),
                             ($r['ruangan_nama'] !== null ? $r['ruangan_nama'] : '-'));
        }
        $ringkasan = array(
            array('Total Slot Jadwal', $no),
            array('Slot Pelajaran (JP)', $jmlJP),
        );
        $catatan = 'Jadwal hasil generator anti-bentrok; perubahan manual pada menu Generate Jadwal otomatis tercermin di sini.';
    }

    /* ---------- 5. Rekap Penilaian per Kelas ---------- */
    if ($jenis === 'nilai') {
        $subjudul = '';
        foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelas_id) { $subjudul = 'Kelas ' . $k['nama']; break; } }
        if ($subjudul === '') { $subjudul = 'Kelas Terpilih'; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT u.nama AS siswa_nama, u.identitas, m.nama AS mapel_nama,
                    tp.deskripsi AS tp_deskripsi, n.skala, n.skor, n.catatan
             FROM siakad_nilai n
             JOIN siakad_tp tp ON tp.id = n.tp_id
             JOIN siakad_cp cp ON cp.id = tp.cp_id
             JOIN siakad_mapel m ON m.id = cp.mapel_id
             JOIN users u ON u.id = n.user_id
             WHERE cp.kelas_id = ? AND cp.tahun_ajaran_id = ?
             ORDER BY u.nama ASC, m.nama ASC, tp.id ASC");
        mysqli_stmt_bind_param($stmt, 'ii', $kelas_id, $taId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',    'lebar' => 5,  'align' => 'C'),
            array('judul' => 'NIS/NISN','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 18, 'align' => 'L'),
            array('judul' => 'Mapel', 'lebar' => 14, 'align' => 'L'),
            array('judul' => 'Tujuan Pembelajaran','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Skala', 'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Skor Formatif','lebar' => 9, 'align' => 'C'),
            array('judul' => 'Catatan','lebar' => 16, 'align' => 'L'),
        );
        $no = 0; $hitung = array('BB' => 0, 'MB' => 0, 'BSH' => 0, 'SB' => 0);
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if (isset($hitung[$r['skala']])) { $hitung[$r['skala']]++; }
            $baris[] = array($no, ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['siswa_nama'],
                             $r['mapel_nama'], potong_teks($r['tp_deskripsi'], 80), $r['skala'],
                             ($r['skor'] !== null ? $r['skor'] : '-'),
                             potong_teks($r['catatan'], 50));
        }
        $ringkasan = array(
            array('Total Penilaian Tercatat', $no),
            array('BB / MB / BSH / SB', $hitung['BB'] . ' / ' . $hitung['MB'] . ' / ' . $hitung['BSH'] . ' / ' . $hitung['SB']),
        );
        $catatan = 'BB = Belum Berkembang, MB = Mulai Berkembang, BSH = Berkembang Sesuai Harapan, SB = Berkembang Sangat Baik (Kurikulum Merdeka).';
    }

    /* ---------- 6. Laporan Kelas Wali Kelas Saya ---------- */
    if ($jenis === 'wali_saya') {
        $banyakKelas = count($kelasWaliSaya) > 1;
        $kolom = array(
            array('judul' => 'No',   'lebar' => 5,  'align' => 'C'),
        );
        if ($banyakKelas) { $kolom[] = array('judul' => 'Kelas', 'lebar' => 9, 'align' => 'C'); }
        $kolom = array_merge($kolom, array(
            array('judul' => 'NIS/NISN', 'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 19, 'align' => 'L'),
            array('judul' => 'Hadir', 'lebar' => 7,  'align' => 'C'),
            array('judul' => 'Terlambat','lebar' => 8,  'align' => 'C'),
            array('judul' => 'Sakit', 'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Izin',  'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Alfa',  'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Poin Pelanggaran','lebar' => 8,  'align' => 'C'),
            array('judul' => 'Poin Prestasi','lebar' => 7,  'align' => 'C'),
            array('judul' => 'BK',    'lebar' => 7,  'align' => 'C'),
            array('judul' => 'Catatan Pembinaan Terakhir','lebar' => 24, 'align' => 'L'),
        ));

        $idsWali = array();
        foreach ($kelasWaliSaya as $kw) { $idsWali[] = (int) $kw['id']; }
        $idsWali = implode(',', $idsWali);

        $stmt = mysqli_prepare($koneksi,
            "SELECT u.id, u.identitas, u.nama, u.jenis_kelamin, u.poin_pelanggaran, u.poin_prestasi,
                    u.counseling_flag, k.nama AS kelas_nama,
                    SUM(pl.status_harian = 'H' AND pl.status_datang = 'Tepat Waktu') AS h_tepat,
                    SUM(pl.status_harian = 'H' AND pl.status_datang = 'Terlambat') AS h_telat,
                    SUM(pl.status_harian = 'S') AS s,
                    SUM(pl.status_harian = 'I') AS i,
                    SUM(pl.status_harian = 'A') AS a,
                    (SELECT cw.isi FROM siakad_catatan_wali cw WHERE cw.user_id = u.id ORDER BY cw.created_at DESC LIMIT 1) AS catatan_akhir
             FROM kelas_anggota ka
             JOIN users u ON u.id = ka.user_id
             LEFT JOIN kelas k ON k.id = ka.kelas_id
             LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal BETWEEN ? AND ?
             WHERE ka.kelas_id IN ($idsWali) AND ka.is_current = 1 AND u.jenis = 'Siswa' AND u.status_aktif = 'aktif'
             GROUP BY u.id ORDER BY k.nama ASC, u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $no = 0; $jmlBK = 0; $totA = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ((int) $r['counseling_flag'] === 1) { $jmlBK++; }
            $totA += (int) $r['a'];
            $barisBaris = array($no);
            if ($banyakKelas) { $barisBaris[] = ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'); }
            $barisBaris = array_merge($barisBaris, array(
                ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['nama'],
                (int) $r['h_tepat'] + (int) $r['h_telat'], (int) $r['h_telat'],
                (int) $r['s'], (int) $r['i'], (int) $r['a'],
                (int) $r['poin_pelanggaran'], '+' . (int) $r['poin_prestasi'],
                ((int) $r['counseling_flag'] === 1 ? 'PERLU BK' : 'Aman'),
                potong_teks($r['catatan_akhir'], 80),
            ));
            $baris[] = $barisBaris;
        }
        $subjudul = 'Rombel: ' . implode(', ', array_map(function ($kw) { return $kw['nama']; }, $kelasWaliSaya));
        $ringkasan = array(
            array('Jumlah Anak Didik', $no),
            array('Siswa Berstatus Perlu Pendampingan BK', $jmlBK),
            array('Total Alfa pada Periode', $totA . ' kali'),
        );
        $catatan = 'Laporan pembinaan wali kelas; kehadiran dihitung dari presensi harian periode terpilih. Catatan pembinaan dapat ditambah pada dasbor Anak Didik & Catatan.';
        $namaFile = 'laporan_wali_kelas_saya';
    }

    /* ---------- 7. Laporan Siswa Binaan Saya (Guru Wali) ---------- */
    if ($jenis === 'binaan_saya') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT u.id, u.identitas, u.nama, u.poin_pelanggaran, u.poin_prestasi, u.counseling_flag,
                    k.nama AS kelas_nama, gw.catatan_tugas,
                    SUM(pl.status_harian = 'H' AND pl.status_datang = 'Tepat Waktu') AS h_tepat,
                    SUM(pl.status_harian = 'H' AND pl.status_datang = 'Terlambat') AS h_telat,
                    SUM(pl.status_harian = 'S') AS s,
                    SUM(pl.status_harian = 'I') AS i,
                    SUM(pl.status_harian = 'A') AS a,
                    (SELECT cw.isi FROM siakad_catatan_wali cw WHERE cw.user_id = u.id AND cw.sumber = 'Guru Wali'
                      ORDER BY cw.created_at DESC LIMIT 1) AS catatan_binaan
             FROM guru_wali_siswa gw
             JOIN users u ON u.id = gw.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             LEFT JOIN presensi_log pl ON pl.user_id = u.id AND pl.tanggal BETWEEN ? AND ?
             WHERE gw.guru_id = ?
             GROUP BY u.id ORDER BY k.nama ASC, u.nama ASC");
        mysqli_stmt_bind_param($stmt, 'ssi', $dari, $sampai, $admin_id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',        'lebar' => 5,  'align' => 'C'),
            array('judul' => 'NIS/NISN',  'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 19, 'align' => 'L'),
            array('judul' => 'Kelas',     'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Hadir',     'lebar' => 7,  'align' => 'C'),
            array('judul' => 'Terlambat', 'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Sakit',     'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Izin',      'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Alfa',      'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Poin Pelanggaran','lebar' => 8,  'align' => 'C'),
            array('judul' => 'BK',        'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Fokus / Catatan Pendampingan','lebar' => 24, 'align' => 'L'),
        );
        $no = 0; $jmlBK = 0; $totPoin = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ((int) $r['counseling_flag'] === 1) { $jmlBK++; }
            $totPoin += (int) $r['poin_pelanggaran'];
            $baris[] = array($no, ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'),
                             (int) $r['h_tepat'] + (int) $r['h_telat'], (int) $r['h_telat'],
                             (int) $r['s'], (int) $r['i'], (int) $r['a'],
                             (int) $r['poin_pelanggaran'],
                             ((int) $r['counseling_flag'] === 1 ? 'PERLU BK' : 'Aman'),
                             potong_teks(($r['catatan_binaan'] !== null && $r['catatan_binaan'] !== '') ? $r['catatan_binaan'] : $r['catatan_tugas'], 80));
        }
        $subjudul = 'Periode Pembinaan: ' . tgl_id($dari, false) . ' s.d. ' . tgl_id($sampai, false);
        $ringkasan = array(
            array('Jumlah Siswa Binaan', $no),
            array('Siswa Berstatus Perlu Pendampingan BK', $jmlBK),
            array('Total Akumulasi Poin Pelanggaran Binaan', $totPoin),
        );
        $catatan = 'Tugas guru wali (kebijakan pemerintah): pendampingan individu, pemantauan perkembangan & koordinasi dengan wali kelas/Guru BK. Setiap pelanggaran binaan otomatis menotifikasi guru wali.';
        $namaFile = 'laporan_siswa_binaan_saya';
    }

    laporan_kirim(array(
        'format'    => $format,
        'judul'     => $JENIS[$jenis]['nama'],
        'subjudul'  => $subjudul,
        'periode'   => in_array($jenis, array('wali_saya', 'binaan_saya'), true) ? $periodeTeks : '',
        'kolom'     => $kolom,
        'baris'     => $baris,
        'ringkasan' => $ringkasan,
        'catatan'   => $catatan,
        'orientasi' => 'L',
        'aplikasi'  => 'SIAKAD (Kurikulum)',
        'pencetak'  => $pencetakTeks,
        'nama_file' => $namaFile,
    ));
    exit;
}

/* ============================================================
 * TAMPILAN HUB
 * ============================================================ */
$aktif    = 'laporan';
$judul    = 'Laporan Cetak';
$subjudul = 'Cetak laporan Kurikulum / Wali Kelas / Guru Wali dalam format PDF, Word, atau Excel dengan kop sekolah otomatis';
require_once '_header.php';

$qsFilter = 'dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai)
          . '&kelas=' . $kelas_id
          . '&mode=' . $mode_gw
          . '&ta=' . $taId;
?>

<!-- ---------- Filter ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="filter" class="w-5 h-5 text-violet-600"></i> Filter Laporan
    </h2>
    <?php if (!$isGuru) { tombol_laporan_format('laporan.php?jenis=siswa_kelas&' . $qsFilter, 'Cepat: Daftar Siswa'); } ?>
  </div>
  <form method="GET" action="laporan.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    <?php if (!$isGuru): ?>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Kelas</label>
      <select name="kelas" class="inp !h-10 !text-xs w-full">
        <option value="0">Semua Kelas</option>
        <?php foreach ($daftar_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>" <?php echo ($kelas_id === (int) $k['id']) ? 'selected' : ''; ?>><?php echo e($k['nama']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Tahun Ajaran (wali kelas / jadwal / nilai)</label>
      <select name="ta" class="inp !h-10 !text-xs w-full">
        <?php
        $rTA = mysqli_query($koneksi, "SELECT id, nama, semester, aktif FROM tahun_ajaran ORDER BY id DESC");
        while ($t = mysqli_fetch_assoc($rTA)):
        ?>
        <option value="<?php echo (int) $t['id']; ?>" <?php echo ($taId === (int) $t['id']) ? 'selected' : ''; ?>><?php echo e($t['nama'] . ' - ' . $t['semester']); ?><?php echo ((int) $t['aktif'] === 1) ? ' (aktif)' : ''; ?></option>
        <?php endwhile; ?>
      </select>
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Mode Guru Wali</label>
      <select name="mode" class="inp !h-10 !text-xs w-full">
        <option value="ringkas" <?php echo ($mode_gw === 'ringkas') ? 'selected' : ''; ?>>Ringkas (per guru)</option>
        <option value="rinci" <?php echo ($mode_gw === 'rinci') ? 'selected' : ''; ?>>Rinci (per siswa binaan)</option>
      </select>
    </div>
    <?php endif; ?>
    <?php if ($isGuru): ?>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Dari Tanggal</label>
      <input type="date" name="dari" value="<?php echo e($dari); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Sampai Tanggal</label>
      <input type="date" name="sampai" value="<?php echo e($sampai); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <?php endif; ?>
    <div class="flex items-end">
      <button type="submit" class="btn-glossy h-10 px-4 rounded-xl text-xs font-extrabold inline-flex items-center gap-2 w-full justify-center">
        <i data-lucide="check" class="w-4 h-4"></i> Terapkan Filter
      </button>
    </div>
  </form>
  <p class="text-[11px] text-slate-500 font-semibold mt-3">
    <i data-lucide="calendar" class="w-3.5 h-3.5 inline"></i>
    Periode kehadiran: <b class="text-slate-700"><?php echo e(tgl_id($dari, false)); ?> s.d. <?php echo e(tgl_id($sampai, false)); ?></b>
    (dipakai laporan kelas wali kelas &amp; siswa binaan)
  </p>
</div>

<!-- ---------- Kartu laporan ---------- -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
  <?php foreach ($JENIS as $id => $j): ?>
  <div class="glass glass-hover rounded-2xl p-5 flex flex-col gap-3">
    <div class="flex items-start gap-3">
      <span class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 <?php
        $petaTile = array('sky' => 'bg-sky-500/10 border-sky-400/25 text-sky-600',
                          'rose' => 'bg-rose-500/10 border-rose-400/25 text-rose-600',
                          'cyan' => 'bg-cyan-500/10 border-cyan-400/25 text-cyan-600',
                          'indigo' => 'bg-indigo-500/10 border-indigo-400/25 text-indigo-600',
                          'pink' => 'bg-pink-500/10 border-pink-400/25 text-pink-600',
                          'slate' => 'bg-slate-500/10 border-slate-400/25 text-slate-600');
        echo isset($petaTile[$j['tile']]) ? $petaTile[$j['tile']] : $petaTile['sky'];
      ?>">
        <i data-lucide="<?php echo e($j['ikon']); ?>" class="w-5 h-5"></i>
      </span>
      <div>
        <h3 class="font-extrabold text-slate-800 text-sm"><?php echo e($j['nama']); ?></h3>
        <p class="text-[11px] text-slate-500 font-semibold leading-relaxed mt-1"><?php echo e($j['desc']); ?></p>
      </div>
    </div>
    <div class="mt-auto pt-1">
      <?php if ($id !== 'kosong') { tombol_laporan_format('laporan.php?jenis=' . $id . '&' . $qsFilter); } ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- ---------- Info ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mt-5 flex items-start gap-3 border border-violet-200/70 bg-violet-50/60">
  <span class="w-9 h-9 rounded-xl bg-violet-500/10 border border-violet-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="printer" class="w-4.5 h-4.5 text-violet-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    Ketiga format (PDF, Word, Excel) memakai <b>layout yang sama</b>: kop sekolah, judul, tabel data, ringkasan, catatan
    dan blok tanda tangan Waka Kurikulum/Wali Kelas + Kepala Sekolah. Laporan wali kelas &amp; guru wali cocok dilampirkan
    pada pembinaan siswa atau diarsipkan sebagai bukti pelaksanaan tugas pendampingan.
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php require_once '_footer.php'; ?>
