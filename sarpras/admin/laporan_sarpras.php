<?php
/* ============================================================
 * E-SARPRAS - admin/laporan_sarpras.php
 * PUSAT LAPORAN SERAGAM (PDF / WORD / EXCEL)
 * ------------------------------------------------------------
 * Semua laporan Sarpras dengan FORMAT SAMA lewat mesin
 * config/laporan.php (kop sekolah, tabel, ringkasan, catatan,
 * blok tanda tangan). Menu laporan.php (transaksi & pengingat
 * WA) tetap tersedia; halaman ini menambah laporan menyeluruh:
 *
 *   1. inventaris - Aset Inventaris (kondisi, lokasi, kategori)
 *   2. transaksi  - Peminjaman & Pengembalian Barang
 *   3. booking    - Booking/Reservasi Ruangan
 *   4. tiket      - Tiket Kerusakan & Penanganan
 *   5. audit      - Audit Stock Opname per sesi
 *   6. bahan      - Bahan Habis Pakai (stok & keterbatasan)
 *   7. servis     - Riwayat Servis / Maintenance Aset
 *
 * Scope kabeng/toolman: hanya barang/bahan pada ruangan yang
 * diampu (pola sama dengan menu lain).
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('admin', 'sarpras', 'kabeng', 'toolman'))) {
    flash_err('Menu Laporan khusus <b>Waka Sarpras, Kabeng &amp; Toolman</b>.');
    header('Location: dashboard.php');
    exit;
}

/* ---------- Scope ruangan diampu (kabeng/toolman) ---------- */
$ids_diampu = array();
if ($admin_role !== 'admin' && $admin_role !== 'sarpras') {
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $ids_diampu[] = (int) $row['id']; }
}

$JENIS = array(
    'inventaris' => array('nama' => 'Aset Inventaris Sekolah', 'ikon' => 'package', 'tile' => 'sky',
        'desc' => 'Kode, nama barang, kategori, ruangan, status & kondisi seluruh aset (dapat difilter kategori/ruangan/kondisi).'),
    'transaksi'  => array('nama' => 'Peminjaman & Pengembalian Barang', 'ikon' => 'scan-barcode', 'tile' => 'violet',
        'desc' => 'Kode transaksi, peminjam, barang dipinjam, jatuh tempo, status & denda keterlambatan.'),
    'booking'    => array('nama' => 'Booking & Reservasi Ruangan', 'ikon' => 'calendar-check', 'tile' => 'fuchsia',
        'desc' => 'Pemesanan ruangan/lab: tanggal, jam, pemesan, keperluan & status persetujuan.'),
    'tiket'      => array('nama' => 'Tiket Kerusakan', 'ikon' => 'wrench', 'tile' => 'amber',
        'desc' => 'Laporan kerusakan aset (TKT-XXXX), pelapor, deskripsi, status penanganan & hasilnya.'),
    'audit'      => array('nama' => 'Audit Stock Opname', 'ikon' => 'clipboard-list', 'tile' => 'pink',
        'desc' => 'Hasil opname per aset: tanggal audit, kondisi, sesi & catatan petugas.'),
    'bahan'      => array('nama' => 'Bahan Habis Pakai', 'ikon' => 'flask-conical', 'tile' => 'emerald',
        'desc' => 'Stok bahan praktikum, batas minimum, ruangan & status ketercukupan.'),
    'servis'     => array('nama' => 'Riwayat Servis Aset', 'ikon' => 'hammer', 'tile' => 'indigo',
        'desc' => 'Riwayat perbaikan: tanggal, aset, deskripsi kerusakan, teknisi & biaya.'),
);

/* ============================================================
 * Filter (GET)
 * ============================================================ */
$dari = isset($_GET['dari']) ? trim($_GET['dari']) : date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) { $dari = date('Y-m-01'); }
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) { $sampai = date('Y-m-t'); }
if (strtotime($sampai) < strtotime($dari)) { $bantu = $dari; $dari = $sampai; $sampai = $bantu; }

$status  = isset($_GET['status']) ? trim($_GET['status']) : '';
$kategori= isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
$ruangan_filter = (int) (isset($_GET['ruangan']) ? $_GET['ruangan'] : 0);
$sesi_audit = isset($_GET['sesi']) ? trim($_GET['sesi']) : '';

$jenis  = isset($_GET['jenis']) ? trim($_GET['jenis']) : '';
$format = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : '';

$periodeTeks = 'Periode: ' . tgl_id($dari, false) . ' s.d. ' . tgl_id($sampai, false);
$pencetakTeks = $admin_nama . ' (' . label_peran($admin_role) . ')';

/* daftar ruangan untuk filter */
$daftar_ruangan = array();
$res = mysqli_query($koneksi, "SELECT id, nama FROM ruangan ORDER BY nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_ruangan[] = $r; }

/* kondisi WHERE ruangan diampu untuk tabel berbasis items */
$condDiampu = (count($ids_diampu) > 0) ? " AND i.ruangan_id IN (" . implode(',', $ids_diampu) . ")" : '';

/* ============================================================
 * CETAK
 * ============================================================ */
if ($jenis !== '' && isset($JENIS[$jenis]) && in_array($format, array('pdf', 'word', 'excel'), true)) {

    $kolom = array(); $baris = array(); $ringkasan = array();
    $subjudul = ''; $catatan = ''; $namaFile = 'laporan_' . $jenis;

    if ($jenis === 'inventaris') {
        $subjudulBagian = array();
        if ($kategori !== '')      { $subjudulBagian[] = 'Kategori: ' . $kategori; }
        if ($ruangan_filter > 0)   { foreach ($daftar_ruangan as $r) { if ((int) $r['id'] === $ruangan_filter) { $subjudulBagian[] = 'Ruangan: ' . $r['nama']; } } }
        if ($status === 'Baik' || $status === 'Rusak Ringan' || $status === 'Rusak Berat') { $subjudulBagian[] = 'Kondisi: ' . $status; }
        $subjudul = count($subjudulBagian) > 0 ? implode(' | ', $subjudulBagian) : 'Seluruh Aset';

        $cond  = "1=1" . $condDiampu;
        $types = ''; $vals = array();
        if ($kategori !== '') { $cond .= " AND i.kategori = ?"; $types .= 's'; $vals[] = $kategori; }
        if ($ruangan_filter > 0) { $cond .= " AND i.ruangan_id = ?"; $types .= 'i'; $vals[] = $ruangan_filter; }
        if ($status === 'Baik' || $status === 'Rusak Ringan' || $status === 'Rusak Berat') {
            $cond .= " AND i.kondisi = ?"; $types .= 's'; $vals[] = $status;
        }

        $stmt = mysqli_prepare($koneksi,
            "SELECT i.kode_barang, i.nama_barang, i.kategori, i.status, i.kondisi,
                    i.tahun_perolehan, i.bisa_dipinjam, r.nama AS ruangan_nama
             FROM items i
             LEFT JOIN ruangan r ON r.id = i.ruangan_id
             WHERE $cond
             ORDER BY r.nama ASC, i.nama_barang ASC");
        if ($types !== '') { mysqli_stmt_bind_param($stmt, $types, ...$vals); }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Kode',    'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Nama Barang','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Kategori','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Ruangan', 'lebar' => 15, 'align' => 'L'),
            array('judul' => 'Status',  'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Kondisi', 'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Perolehan','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Dipinjamkan','lebar' => 10, 'align' => 'C'),
        );
        $no = 0; $kondHitung = array('Baik' => 0, 'Rusak Ringan' => 0, 'Rusak Berat' => 0);
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if (isset($kondHitung[$r['kondisi']])) { $kondHitung[$r['kondisi']]++; }
            $baris[] = array($no, $r['kode_barang'], $r['nama_barang'], $r['kategori'],
                             ($r['ruangan_nama'] !== null ? $r['ruangan_nama'] : '-'),
                             $r['status'], $r['kondisi'],
                             ($r['tahun_perolehan'] !== null ? $r['tahun_perolehan'] : '-'),
                             ((int) $r['bisa_dipinjam'] === 1 ? 'Ya' : 'Tidak'));
        }
        $ringkasan = array(
            array('Jumlah Aset', $no),
            array('Baik / Rusak Ringan / Rusak Berat', $kondHitung['Baik'] . ' / ' . $kondHitung['Rusak Ringan'] . ' / ' . $kondHitung['Rusak Berat']),
        );
        $catatan = 'Data inventaris berasal dari menu Aset Inventaris; stiker label barcode INV-XXXX tersedia di menu Stiker Mini.';
        $namaFile = 'laporan_inventaris';
    }

    if ($jenis === 'transaksi') {
        $subjudul = ($status === 'Dipinjam' || $status === 'Kembali') ? 'Status: ' . $status : 'Dipinjam & Kembali';

        $cond  = "t.waktu_pinjam BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari . ' 00:00:00', $sampai . ' 23:59:59');
        if ($status === 'Dipinjam' || $status === 'Kembali') { $cond .= " AND t.status = ?"; $types .= 's'; $vals[] = $status; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT t.kode_transaksi, t.waktu_pinjam, t.jatuh_tempo, t.waktu_kembali, t.status, t.denda, t.denda_status,
                    u.nama, u.identitas, u.jenis,
                    (SELECT GROUP_CONCAT(CONCAT(i2.nama_barang, ' (', i2.kode_barang, ')') SEPARATOR '; ')
                       FROM transaction_details td2 JOIN items i2 ON i2.id = td2.item_id
                      WHERE td2.transaction_id = t.id) AS daftar_barang
             FROM transactions t
             JOIN users u ON u.id = t.user_id
             WHERE $cond
             ORDER BY t.waktu_pinjam DESC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Kode',    'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Tgl Pinjam','lebar' => 13, 'align' => 'L'),
            array('judul' => 'Peminjam','lebar' => 16, 'align' => 'L'),
            array('judul' => 'Identitas','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Barang Dipinjam','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Batas Kembali','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Tgl Kembali','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Status',  'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Denda',   'lebar' => 9,  'align' => 'C'),
        );
        $no = 0; $jmlDipinjam = 0; $totDenda = 0.0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['status'] === 'Dipinjam') { $jmlDipinjam++; }
            $totDenda += (float) $r['denda'];
            $baris[] = array($no, ($r['kode_transaksi'] !== null ? $r['kode_transaksi'] : '-'),
                             format_tanggal($r['waktu_pinjam']), $r['nama'],
                             ($r['identitas'] !== null ? $r['identitas'] : '-'),
                             ($r['daftar_barang'] !== null ? $r['daftar_barang'] : '-'),
                             ($r['jatuh_tempo'] !== null ? format_tanggal($r['jatuh_tempo']) : '-'),
                             ($r['waktu_kembali'] !== null ? format_tanggal($r['waktu_kembali']) : '-'),
                             $r['status'], format_rupiah($r['denda']));
        }
        $ringkasan = array(
            array('Jumlah Transaksi', $no),
            array('Masih Dipinjam', $jmlDipinjam),
            array('Total Denda', format_rupiah($totDenda)),
        );
        $catatan = 'Denda per hari keterlambatan & pengingat WA otomatis diatur pada menu Laporan & Pengingat WA.';
        $namaFile = 'laporan_transaksi_barang';
    }

    if ($jenis === 'booking') {
        $subjudul = ($status !== '' && in_array($status, array('Menunggu', 'Disetujui', 'Ditolak'), true)) ? 'Status: ' . $status : 'Semua Status';

        $cond  = "b.tanggal BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari, $sampai);
        if ($status === 'Menunggu' || $status === 'Disetujui' || $status === 'Ditolak') { $cond .= " AND b.status = ?"; $types .= 's'; $vals[] = $status; }
        if ($ruangan_filter > 0) { $cond .= " AND b.ruangan_id = ?"; $types .= 'i'; $vals[] = $ruangan_filter; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT b.tanggal, b.jam_mulai, b.jam_selesai, b.keperluan, b.status, b.catatan_admin,
                    r.nama AS ruangan_nama, u.nama AS pemesan_nama, u.jenis, u.identitas
             FROM sarpras_booking b
             JOIN ruangan r ON r.id = b.ruangan_id
             JOIN users u ON u.id = b.user_id
             WHERE $cond
             ORDER BY b.tanggal ASC, b.jam_mulai ASC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 13, 'align' => 'L'),
            array('judul' => 'Jam',     'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Ruangan', 'lebar' => 16, 'align' => 'L'),
            array('judul' => 'Pemesan', 'lebar' => 17, 'align' => 'L'),
            array('judul' => 'Keperluan','lebar' => 22, 'align' => 'L'),
            array('judul' => 'Status',  'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Catatan Pengelola','lebar' => 16, 'align' => 'L'),
        );
        $no = 0; $stHitung = array('Menunggu' => 0, 'Disetujui' => 0, 'Ditolak' => 0);
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if (isset($stHitung[$r['status']])) { $stHitung[$r['status']]++; }
            $baris[] = array($no, tgl_id($r['tanggal'], false),
                             substr($r['jam_mulai'], 0, 5) . ' - ' . substr($r['jam_selesai'], 0, 5),
                             $r['ruangan_nama'], $r['pemesan_nama'],
                             ($r['keperluan'] !== '' ? $r['keperluan'] : '-'),
                             $r['status'],
                             ($r['catatan_admin'] !== null ? $r['catatan_admin'] : '-'));
        }
        $ringkasan = array(
            array('Jumlah Booking', $no),
            array('Menunggu / Disetujui / Ditolak', $stHitung['Menunggu'] . ' / ' . $stHitung['Disetujui'] . ' / ' . $stHitung['Ditolak']),
        );
        $catatan = 'Booking mandiri anti-bentrok; persetujuan oleh pengelola ruangan (kabeng) atau Waka Sarpras.';
    }

    if ($jenis === 'tiket') {
        $subjudul = ($status !== '' && in_array($status, array('Baru', 'Diproses', 'Selesai'), true)) ? 'Status: ' . $status : 'Semua Status';

        $cond  = "t.created_at BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari . ' 00:00:00', $sampai . ' 23:59:59');
        if ($status === 'Baru' || $status === 'Diproses' || $status === 'Selesai') { $cond .= " AND t.status = ?"; $types .= 's'; $vals[] = $status; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT t.kode, t.created_at, t.updated_at, t.status, t.deskripsi, t.penanganan,
                    t.nama_pelapor, u.nama AS pelapor_login,
                    i.nama_barang, i.kode_barang
             FROM sarpras_tiket t
             LEFT JOIN items i ON i.id = t.item_id
             LEFT JOIN users u ON u.id = t.user_id
             WHERE $cond
             ORDER BY t.created_at ASC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',    'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Kode',  'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Tanggal','lebar' => 13, 'align' => 'L'),
            array('judul' => 'Aset',  'lebar' => 18, 'align' => 'L'),
            array('judul' => 'Pelapor','lebar' => 14, 'align' => 'L'),
            array('judul' => 'Deskripsi Kerusakan','lebar' => 22, 'align' => 'L'),
            array('judul' => 'Status','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Penanganan','lebar' => 20, 'align' => 'L'),
        );
        $no = 0; $stHitung = array('Baru' => 0, 'Diproses' => 0, 'Selesai' => 0);
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if (isset($stHitung[$r['status']])) { $stHitung[$r['status']]++; }
            $pelapor = $r['pelapor_login'] !== null ? $r['pelapor_login'] : ($r['nama_pelapor'] !== '' ? $r['nama_pelapor'] : '-');
            $baris[] = array($no, $r['kode'], format_tanggal($r['created_at']),
                             ($r['nama_barang'] !== null ? $r['nama_barang'] . ' (' . $r['kode_barang'] . ')' : 'Aset umum'),
                             $pelapor, mb_substr($r['deskripsi'], 0, 100),
                             $r['status'],
                             ($r['penanganan'] !== null ? mb_substr($r['penanganan'], 0, 80) : '-'));
        }
        $ringkasan = array(
            array('Jumlah Tiket', $no),
            array('Baru / Diproses / Selesai', $stHitung['Baru'] . ' / ' . $stHitung['Diproses'] . ' / ' . $stHitung['Selesai']),
        );
        $catatan = 'Tiket masuk lewat scan stiker mini via HP (tanpa login) maupun aplikasi admin.';
    }

    if ($jenis === 'audit') {
        $subjudul = $sesi_audit !== '' ? 'Sesi: ' . $sesi_audit : 'Semua Sesi';

        $cond  = "1=1" . $condDiampu;
        $types = ''; $vals = array();
        if ($sesi_audit !== '') { $cond .= " AND a.sesi = ?"; $types .= 's'; $vals[] = $sesi_audit; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT a.tanggal, a.kondisi, a.sesi, a.catatan,
                    i.kode_barang, i.nama_barang, r.nama AS ruangan_nama, ad.nama AS petugas_nama
             FROM sarpras_audit a
             JOIN items i ON i.id = a.item_id
             LEFT JOIN ruangan r ON r.id = i.ruangan_id
             LEFT JOIN admins ad ON ad.id = a.admin_id
             WHERE $cond
             ORDER BY a.sesi DESC, a.tanggal DESC, i.nama_barang ASC");
        if ($types !== '') { mysqli_stmt_bind_param($stmt, $types, ...$vals); }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',    'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Kode',  'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Nama Barang','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Ruangan','lebar' => 15, 'align' => 'L'),
            array('judul' => 'Tanggal Audit','lebar' => 13, 'align' => 'C'),
            array('judul' => 'Kondisi','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Sesi',  'lebar' => 13, 'align' => 'C'),
            array('judul' => 'Petugas','lebar' => 14, 'align' => 'L'),
        );
        $no = 0; $kondHitung = array('Baik' => 0, 'Rusak Ringan' => 0, 'Rusak Berat' => 0);
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if (isset($kondHitung[$r['kondisi']])) { $kondHitung[$r['kondisi']]++; }
            $baris[] = array($no, $r['kode_barang'], $r['nama_barang'],
                             ($r['ruangan_nama'] !== null ? $r['ruangan_nama'] : '-'),
                             tgl_id($r['tanggal'], false), $r['kondisi'], $r['sesi'],
                             ($r['petugas_nama'] !== null ? $r['petugas_nama'] : '-'));
        }
        $ringkasan = array(
            array('Jumlah Aset Diaudit', $no),
            array('Baik / Rusak Ringan / Rusak Berat', $kondHitung['Baik'] . ' / ' . $kondHitung['Rusak Ringan'] . ' / ' . $kondHitung['Rusak Berat']),
        );
        $catatan = 'Audit dilakukan lewat scan barcode via HP; satu aset satu kali per sesi.';
    }

    if ($jenis === 'bahan') {
        $subjudul = 'Kondisi Stok Saat Ini';
        $stmt = mysqli_prepare($koneksi,
            "SELECT b.nama, b.satuan, b.stok, b.min_stok, r.nama AS ruangan_nama
             FROM sarpras_bahan b
             LEFT JOIN ruangan r ON r.id = b.ruangan_id
             WHERE 1=1" . (count($ids_diampu) > 0 ? " AND b.ruangan_id IN (" . implode(',', $ids_diampu) . ")" : "") . "
             ORDER BY b.nama ASC");
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',   'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Nama Bahan','lebar' => 28, 'align' => 'L'),
            array('judul' => 'Satuan','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Stok', 'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Batas Minimum','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Status','lebar' => 13, 'align' => 'C'),
            array('judul' => 'Ruangan','lebar' => 16, 'align' => 'L'),
        );
        $no = 0; $jmlKritis = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $kritis = ((float) $r['stok'] <= (float) $r['min_stok']);
            if ($kritis) { $jmlKritis++; }
            $baris[] = array($no, $r['nama'], $r['satuan'], $r['stok'], $r['min_stok'],
                             ($kritis ? 'PERLU RESTOCK' : 'Cukup'),
                             ($r['ruangan_nama'] !== null ? $r['ruangan_nama'] : '-'));
        }
        $ringkasan = array(
            array('Jumlah Item Bahan', $no),
            array('Perlu Restock', $jmlKritis),
        );
        $catatan = 'Stok bahan berkurang otomatis setiap pemakaian yang dicatat pada menu Bahan Habis Pakai.';
    }

    if ($jenis === 'servis') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT s.tanggal, s.deskripsi, s.teknisi, s.biaya,
                    i.kode_barang, i.nama_barang, r.nama AS ruangan_nama
             FROM sarpras_servis s
             JOIN items i ON i.id = s.item_id
             LEFT JOIN ruangan r ON r.id = i.ruangan_id
             WHERE s.tanggal BETWEEN ? AND ?" . $condDiampu . "
             ORDER BY s.tanggal ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',    'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tanggal','lebar' => 13, 'align' => 'L'),
            array('judul' => 'Aset',  'lebar' => 24, 'align' => 'L'),
            array('judul' => 'Ruangan','lebar' => 14, 'align' => 'L'),
            array('judul' => 'Deskripsi Servis','lebar' => 22, 'align' => 'L'),
            array('judul' => 'Teknisi','lebar' => 14, 'align' => 'L'),
            array('judul' => 'Biaya', 'lebar' => 12, 'align' => 'C'),
        );
        $no = 0; $totBiaya = 0.0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $totBiaya += (float) $r['biaya'];
            $baris[] = array($no, tgl_id($r['tanggal'], false),
                             $r['nama_barang'] . ' (' . $r['kode_barang'] . ')',
                             ($r['ruangan_nama'] !== null ? $r['ruangan_nama'] : '-'),
                             ($r['deskripsi'] !== '' ? $r['deskripsi'] : '-'),
                             ($r['teknisi'] !== null ? $r['teknisi'] : '-'),
                             format_rupiah($r['biaya']));
        }
        $ringkasan = array(
            array('Jumlah Servis', $no),
            array('Total Biaya', format_rupiah($totBiaya)),
        );
        $catatan = 'Riwayat servis dipakai sebagai dasar peremajaan aset & perhitungan penyusutan.';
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
        'aplikasi'  => 'Aplikasi Sarpras',
        'pencetak'  => $pencetakTeks,
        'nama_file' => $namaFile,
    ));
    exit;
}

/* ============================================================
 * TAMPILAN HUB
 * ============================================================ */
$aktif    = 'laporansarpras';
$judul    = 'Laporan Inventaris & Layanan';
$subjudul = 'Cetak laporan Sarpras dalam format PDF, Word, atau Excel dengan kop sekolah &amp; tanda tangan otomatis';
require_once '_header.php';

$qsFilter = 'dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai)
          . '&status=' . urlencode($status)
          . '&kategori=' . urlencode($kategori)
          . '&ruangan=' . $ruangan_filter
          . '&sesi=' . urlencode($sesi_audit);

/* daftar kategori aset untuk filter */
$daftar_kategori = array();
$res = mysqli_query($koneksi, "SELECT DISTINCT kategori FROM items ORDER BY kategori ASC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_kategori[] = $r['kategori']; }

/* daftar sesi audit untuk filter */
$daftar_sesi = array();
$res = mysqli_query($koneksi, "SELECT DISTINCT sesi FROM sarpras_audit ORDER BY sesi DESC");
while ($r = mysqli_fetch_assoc($res)) { $daftar_sesi[] = $r['sesi']; }
?>

<!-- ---------- Filter ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="filter" class="w-5 h-5 text-cyan-600"></i> Filter Laporan
    </h2>
    <?php tombol_laporan_format('laporan_sarpras.php?jenis=inventaris&' . $qsFilter, 'Cepat: Inventaris'); ?>
  </div>
  <form method="GET" action="laporan_sarpras.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Dari Tanggal</label>
      <input type="date" name="dari" value="<?php echo e($dari); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Sampai Tanggal</label>
      <input type="date" name="sampai" value="<?php echo e($sampai); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Status / Kondisi</label>
      <select name="status" class="inp !h-10 !text-xs w-full">
        <option value="">Semua</option>
        <option value="Dipinjam" <?php echo ($status === 'Dipinjam') ? 'selected' : ''; ?>>Dipinjam (transaksi)</option>
        <option value="Kembali" <?php echo ($status === 'Kembali') ? 'selected' : ''; ?>>Kembali (transaksi)</option>
        <option value="Menunggu" <?php echo ($status === 'Menunggu') ? 'selected' : ''; ?>>Menunggu (booking/tiket)</option>
        <option value="Disetujui" <?php echo ($status === 'Disetujui') ? 'selected' : ''; ?>>Disetujui</option>
        <option value="Ditolak" <?php echo ($status === 'Ditolak') ? 'selected' : ''; ?>>Ditolak</option>
        <option value="Baru" <?php echo ($status === 'Baru') ? 'selected' : ''; ?>>Baru (tiket)</option>
        <option value="Diproses" <?php echo ($status === 'Diproses') ? 'selected' : ''; ?>>Diproses (tiket)</option>
        <option value="Selesai" <?php echo ($status === 'Selesai') ? 'selected' : ''; ?>>Selesai</option>
        <option value="Baik" <?php echo ($status === 'Baik') ? 'selected' : ''; ?>>Kondisi Baik (inventaris)</option>
        <option value="Rusak Ringan" <?php echo ($status === 'Rusak Ringan') ? 'selected' : ''; ?>>Rusak Ringan</option>
        <option value="Rusak Berat" <?php echo ($status === 'Rusak Berat') ? 'selected' : ''; ?>>Rusak Berat</option>
      </select>
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Kategori Aset</label>
      <select name="kategori" class="inp !h-10 !text-xs w-full">
        <option value="">Semua Kategori</option>
        <?php foreach ($daftar_kategori as $kat): ?>
        <option value="<?php echo e($kat); ?>" <?php echo ($kategori === $kat) ? 'selected' : ''; ?>><?php echo e($kat); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Ruangan</label>
      <select name="ruangan" class="inp !h-10 !text-xs w-full">
        <option value="0">Semua Ruangan</option>
        <?php foreach ($daftar_ruangan as $r): ?>
        <option value="<?php echo (int) $r['id']; ?>" <?php echo ($ruangan_filter === (int) $r['id']) ? 'selected' : ''; ?>><?php echo e($r['nama']); ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="flex items-end">
      <button type="submit" class="btn-glossy h-10 px-4 rounded-xl text-xs font-extrabold inline-flex items-center gap-2 w-full justify-center">
        <i data-lucide="check" class="w-4 h-4"></i> Terapkan
      </button>
    </div>
  </form>
  <?php if (count($daftar_sesi) > 0): ?>
  <p class="text-[11px] text-slate-500 font-semibold mt-3">
    Sesi audit tersedia:
    <?php foreach ($daftar_sesi as $sesiN): ?>
    <a href="laporan_sarpras.php?<?php echo e($qsFilter); ?>&sesi=<?php echo e($sesiN); ?>"
       class="badge border-cyan-300 text-cyan-700 bg-cyan-50 hover:bg-cyan-100 transition"><?php echo e($sesiN); ?></a>
    <?php endforeach; ?>
  </p>
  <?php endif; ?>
</div>

<!-- ---------- Kartu laporan ---------- -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
  <?php foreach ($JENIS as $id => $j): ?>
  <div class="glass glass-hover rounded-2xl p-5 flex flex-col gap-3">
    <div class="flex items-start gap-3">
      <span class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 <?php
        $petaTile = array('sky' => 'bg-sky-500/10 border-sky-400/25 text-sky-600',
                          'violet' => 'bg-violet-500/10 border-violet-400/25 text-violet-600',
                          'fuchsia' => 'bg-fuchsia-500/10 border-fuchsia-400/25 text-fuchsia-600',
                          'amber' => 'bg-amber-500/10 border-amber-400/25 text-amber-600',
                          'pink' => 'bg-pink-500/10 border-pink-400/25 text-pink-600',
                          'emerald' => 'bg-emerald-500/10 border-emerald-400/25 text-emerald-600',
                          'indigo' => 'bg-indigo-500/10 border-indigo-400/25 text-indigo-600');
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
      <?php tombol_laporan_format('laporan_sarpras.php?jenis=' . $id . '&' . $qsFilter); ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- ---------- Info ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mt-5 flex items-start gap-3 border border-cyan-200/70 bg-cyan-50/60">
  <span class="w-9 h-9 rounded-xl bg-cyan-500/10 border border-cyan-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="printer" class="w-4.5 h-4.5 text-cyan-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    Laporan BKB/KIR ruangan (format KIR resmi) tetap tersedia pada menu <b>KIR Ruangan</b>.
    Laporan di halaman ini memakai <b>layout seragam</b> PDF/Word/Excel dengan kop sekolah &amp; tanda tangan otomatis.
    <?php if (count($ids_diampu) > 0): ?> Sebagai pengelola ruangan, laporan hanya mencakup <b><?php echo count($ids_diampu); ?> ruangan yang diampu</b>.<?php endif; ?>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php require_once '_footer.php'; ?>
