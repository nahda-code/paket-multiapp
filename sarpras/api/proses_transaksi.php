<?php
/* ============================================================
 * E-SARPRAS - api/proses_transaksi.php
 * Endpoint POST untuk menyimpan peminjaman & pengembalian dari
 * halaman STASIUN SCAN (admin/transaksi.php). Wajib login petugas.
 *
 * Input (JSON atau form POST):
 *   jenis = 'pinjam'  { member_id: int, kode: [INV-xxxx, ...] }
 *   jenis = 'kembali' { kode: [INV-xxxx, ...] }
 *
 * Proses (port dari kode lama yang terbukti):
 *   pinjam  : kunci & cek ulang item (Tersedia + bisa_dipinjam +
 *             scope ruangan) -> INSERT transactions (TRX otomatis,
 *             jatuh tempo otomatis) + details -> items jadi Dipinjam.
 *   kembali : cari transaksi aktif tiap kode -> bila SEMUA barang
 *             transaksi kembali, tutup transaksi (waktu_kembali NOW,
 *             denda otomatis) -> items jadi Tersedia.
 *   WA bukti opsional (settings wa_notif_pinjam / wa_notif_kembali)
 *   via WA Gateway - kegagalan tidak menggagalkan transaksi.
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

require_once __DIR__ . '/../../koneksi.php';

if (!isset($_SESSION['admin_id'])) {
    json_out(array('ok' => false, 'pesan' => 'Sesi petugas berakhir. Silakan login ulang.', 'sesi_habis' => true));
}

/* ---------- Scope ruangan ---------- */
function scope_ruangan_ids() {
    global $koneksi;
    $role = isset($_SESSION['admin_role']) ? $_SESSION['admin_role'] : 'admin';
    if ($role === 'admin' || $role === 'sarpras') { return array(); }
    $admin_id = (int) $_SESSION['admin_id'];
    $ids = array();
    $stmt = mysqli_prepare($koneksi, "SELECT id FROM ruangan WHERE pengelola_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $admin_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) { $ids[] = (int) $row['id']; }
    return $ids;
}

/* Rollback lalu kirim pesan error */
function gagal($pesan) {
    global $koneksi;
    mysqli_rollback($koneksi);
    json_out(array('ok' => false, 'pesan' => $pesan));
}

/* ---------- Ambil input JSON (fallback ke form POST) ---------- */
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$jenis = isset($input['jenis']) ? trim($input['jenis']) : '';
$member_id = isset($input['member_id']) ? (int) $input['member_id'] : 0;

/* Kode barang: terima array maupun string tunggal */
$kode_list = array();
if (isset($input['kode']) && is_array($input['kode'])) {
    foreach ($input['kode'] as $k) {
        $k = trim((string) $k);
        if ($k !== '') { $kode_list[] = $k; }
    }
} elseif (isset($input['kode'])) {
    $k = trim((string) $input['kode']);
    if ($k !== '') { $kode_list[] = $k; }
}
$kode_list = array_values(array_unique($kode_list));

if (($jenis !== 'pinjam' && $jenis !== 'kembali') || count($kode_list) === 0) {
    json_out(array('ok' => false, 'pesan' => 'Data transaksi tidak lengkap atau tidak valid.'));
}

$ids_scope = scope_ruangan_ids();

mysqli_begin_transaction($koneksi);

/* ============================================================
 * MODE PEMINJAMAN
 * ============================================================ */
if ($jenis === 'pinjam') {

    /* 1. Peminjam harus ada */
    $stmt = mysqli_prepare($koneksi, "SELECT id, nama, identitas, jenis, no_wa FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $member_id);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$user) {
        gagal('Peminjam tidak ditemukan. Sesi mungkin sudah kedaluwarsa.');
    }

    /* 2. Kunci & cek ulang semua barang masih valid */
    $barangStruk = array();
    $item_ok_ids = array();
    $gagal_list  = array();
    foreach ($kode_list as $kode) {
        $stmt = mysqli_prepare($koneksi,
            "SELECT id, status, bisa_dipinjam, nama_barang, kode_barang, ruangan_id
             FROM items WHERE kode_barang = ? LIMIT 1 FOR UPDATE");
        mysqli_stmt_bind_param($stmt, 's', $kode);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$row) {
            $gagal_list[] = array('kode' => $kode, 'pesan' => 'Kode tidak terdaftar di inventaris.');
            continue;
        }
        if (count($ids_scope) > 0 && !in_array((int) $row['ruangan_id'], $ids_scope, true)) {
            $gagal_list[] = array('kode' => $kode, 'pesan' => 'Di luar ruangan yang Anda ampu.');
            continue;
        }
        if ((int) $row['bisa_dipinjam'] !== 1) {
            $gagal_list[] = array('kode' => $kode, 'pesan' => $row['nama_barang'] . ' tidak boleh dipinjam (aset tetap).');
            continue;
        }
        if ($row['status'] !== 'Tersedia') {
            $gagal_list[] = array('kode' => $kode, 'pesan' => $row['nama_barang'] . ' sedang dipinjam / tidak tersedia.');
            continue;
        }
        $item_ok_ids[] = (int) $row['id'];
        $barangStruk[] = array('kode_barang' => $row['kode_barang'], 'nama_barang' => $row['nama_barang']);
    }

    if (count($item_ok_ids) === 0) {
        mysqli_rollback($koneksi);
        json_out(array(
            'ok'    => false,
            'pesan' => 'Tidak ada barang yang bisa dipinjam dari daftar scan.',
            'gagal' => $gagal_list,
        ));
    }

    /* 3. Catat transaksi induk: kode otomatis + jatuh tempo otomatis */
    $kodeTrx    = kode_transaksi_otomatis();
    $jatuhTempo = hitung_jatuh_tempo();
    $stmt = mysqli_prepare($koneksi,
        "INSERT INTO transactions (user_id, kode_transaksi, waktu_pinjam, jatuh_tempo, status) VALUES (?, ?, NOW(), ?, 'Dipinjam')");
    mysqli_stmt_bind_param($stmt, 'iss', $user['id'], $kodeTrx, $jatuhTempo);
    if (!mysqli_stmt_execute($stmt)) {
        gagal('Gagal menyimpan transaksi peminjaman.');
    }
    $trx_id = mysqli_insert_id($koneksi);

    /* 4. Simpan rincian + ubah status barang menjadi Dipinjam */
    foreach ($item_ok_ids as $id) {
        $stmt = mysqli_prepare($koneksi, "INSERT INTO transaction_details (transaction_id, item_id) VALUES (?, ?)");
        mysqli_stmt_bind_param($stmt, 'ii', $trx_id, $id);
        if (!mysqli_stmt_execute($stmt)) {
            gagal('Gagal menyimpan rincian barang.');
        }
        $stmt = mysqli_prepare($koneksi, "UPDATE items SET status = 'Dipinjam' WHERE id = ?");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        if (!mysqli_stmt_execute($stmt)) {
            gagal('Gagal memperbarui status barang.');
        }
    }

    mysqli_commit($koneksi);

    /* 5. WA bukti pinjam (opsional, fire-and-forget) */
    $waCatatan = '';
    if (get_setting('wa_notif_pinjam', '1') === '1') {
        $noWa = nomor_wa($user['no_wa']);
        if ($noWa !== '') {
            $barangTxt = '';
            foreach ($barangStruk as $nm) { $barangTxt .= '- ' . $nm['nama_barang'] . ' (' . $nm['kode_barang'] . ")\n"; }
            $pesanWa =
                "Assalamualaikum Wr. Wb.\n\n" .
                "Kepada Yth. " . $user['nama'] . " (" . $user['identitas'] . "),\n\n" .
                "*BUKTI PEMINJAMAN BARANG*\n" .
                get_setting('nama_sekolah', 'Sarpras Sekolah') . "\n\n" .
                "Transaksi " . $kodeTrx . " berhasil dicatat:\n\n" .
                $barangTxt . "\n" .
                "Waktu Pinjam  : " . date('d-m-Y H:i') . "\n" .
                "Batas Kembali : " . format_tanggal($jatuhTempo) . "\n\n" .
                "Mohon kembalikan barang sebelum batas waktu. Terima kasih.\n\n" .
                "Hormat kami,\nPetugas Sarpras";
            kirim_wa_gateway($noWa, $pesanWa);
        }
    }

    json_out(array(
        'ok'             => true,
        'pesan'          => 'Peminjaman ' . $user['nama'] . ' berhasil dicatat (' . count($item_ok_ids) . ' barang). Batas kembali: ' . format_tanggal($jatuhTempo) . '.' . $waCatatan,
        'kode_transaksi' => $kodeTrx,
        'jumlah'         => count($item_ok_ids),
        'gagal'          => $gagal_list,
        'struk'          => array(
            'mode'          => 'pinjam',
            'sekolah'       => get_setting('nama_sekolah', 'Sarpras Sekolah'),
            'kode'          => $kodeTrx,
            'nama'          => $user['nama'],
            'identitas'     => $user['identitas'],
            'jenis'         => $user['jenis'],
            'items'         => $barangStruk,
            'waktu_pinjam'  => date('d-m-Y H:i'),
            'jatuh_tempo'   => format_tanggal($jatuhTempo),
            'waktu_kembali' => '',
            'denda_tampil'  => '',
        ),
    ));
}

/* ============================================================
 * MODE PENGEMBALIAN
 * ============================================================ */

/* 1. Cari item + transaksi aktifnya untuk tiap kode */
$barangStruk   = array();
$trx_map       = array();   // kode -> transaksi_id
$gagal_list    = array();
$item_ok_ids   = array();

foreach ($kode_list as $kode) {
    $stmt = mysqli_prepare($koneksi,
        "SELECT i.id, i.nama_barang, i.kode_barang, i.ruangan_id, i.status
         FROM items i WHERE i.kode_barang = ? LIMIT 1 FOR UPDATE");
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$row) {
        $gagal_list[] = array('kode' => $kode, 'pesan' => 'Kode tidak terdaftar di inventaris.');
        continue;
    }
    if (count($ids_scope) > 0 && !in_array((int) $row['ruangan_id'], $ids_scope, true)) {
        $gagal_list[] = array('kode' => $kode, 'pesan' => 'Di luar ruangan yang Anda ampu.');
        continue;
    }
    if ($row['status'] !== 'Dipinjam') {
        $gagal_list[] = array('kode' => $kode, 'pesan' => $row['nama_barang'] . ' tidak sedang dipinjam.');
        continue;
    }

    $stmt2 = mysqli_prepare($koneksi,
        "SELECT t.id AS transaksi_id
         FROM transactions t
         JOIN transaction_details td ON td.transaction_id = t.id
         WHERE t.status = 'Dipinjam' AND td.item_id = ?
         ORDER BY t.waktu_pinjam DESC LIMIT 1 FOR UPDATE");
    mysqli_stmt_bind_param($stmt2, 'i', $row['id']);
    mysqli_stmt_execute($stmt2);
    $trx = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    if (!$trx) {
        $gagal_list[] = array('kode' => $kode, 'pesan' => $row['nama_barang'] . ' tidak punya transaksi aktif.');
        continue;
    }

    $trx_map[$kode] = (int) $trx['transaksi_id'];
    $item_ok_ids[]  = (int) $row['id'];
    $barangStruk[]  = array('kode_barang' => $row['kode_barang'], 'nama_barang' => $row['nama_barang']);
}

if (count($item_ok_ids) === 0) {
    mysqli_rollback($koneksi);
    json_out(array('ok' => false, 'pesan' => 'Tidak ada barang yang bisa dikembalikan dari daftar scan.', 'gagal' => $gagal_list));
}

/* 2. Tutup transaksi HANYA bila semua barangnya ikut dikembalikan */
$trx_ditutup  = 0;
$trx_sebagian = 0;
$total_denda  = 0.0;
$kode_ditutup = array();
$hari_telat   = 0;

foreach (array_unique(array_values($trx_map)) as $trx_id) {
    $resAll = mysqli_query($koneksi, "SELECT COUNT(*) FROM transaction_details WHERE transaction_id = " . (int) $trx_id);
    $totalDetail = (int) mysqli_fetch_row($resAll)[0];

    $daftarId = implode(',', array_map('intval', $item_ok_ids));
    $resBack = mysqli_query($koneksi,
        "SELECT COUNT(*) FROM transaction_details
         WHERE transaction_id = " . (int) $trx_id . " AND item_id IN (" . $daftarId . ")");
    $kembaliDetail = (int) mysqli_fetch_row($resBack)[0];

    if ($kembaliDetail >= $totalDetail) {
        /* Semua barang transaksi ini kembali -> tutup transaksi + denda otomatis */
        $resT = mysqli_query($koneksi,
            "SELECT kode_transaksi, jatuh_tempo FROM transactions WHERE id = " . (int) $trx_id . " LIMIT 1");
        $infoT = ($resT && mysqli_num_rows($resT) > 0) ? mysqli_fetch_assoc($resT) : null;
        $nilaiDenda = (!empty($infoT['jatuh_tempo'])) ? hitung_denda($infoT['jatuh_tempo']) : 0;
        $nilaiDendaSql = number_format($nilaiDenda, 2, '.', '');

        $stmt = mysqli_prepare($koneksi,
            "UPDATE transactions SET waktu_kembali = NOW(), status = 'Kembali', denda = ?, denda_status = 0
             WHERE id = ? AND status = 'Dipinjam'");
        mysqli_stmt_bind_param($stmt, 'di', $nilaiDendaSql, $trx_id);
        if (!mysqli_stmt_execute($stmt)) {
            gagal('Gagal memperbarui transaksi pengembalian.');
        }
        $trx_ditutup++;
        $total_denda += (float) $nilaiDenda;
        $kode_ditutup[] = !empty($infoT['kode_transaksi']) ? $infoT['kode_transaksi'] : ('#' . $trx_id);
        if ($nilaiDenda > 0) {
            $hari_telat = max($hari_telat, hari_terlambat($infoT['jatuh_tempo']));
        }
    } else {
        /* Sebagian -> hapus rincian yang kembali, transaksi tetap Dipinjam */
        $daftarId = implode(',', array_map('intval', $item_ok_ids));
        $del = mysqli_prepare($koneksi,
            "DELETE FROM transaction_details WHERE transaction_id = ? AND item_id IN (" . $daftarId . ")");
        mysqli_stmt_bind_param($del, 'i', $trx_id);
        if (!mysqli_stmt_execute($del)) {
            gagal('Gagal memperbarui rincian pengembalian sebagian.');
        }
        $trx_sebagian++;
    }
}

/* 3. Status semua barang yang dikembalikan -> Tersedia */
foreach ($item_ok_ids as $id) {
    $stmt = mysqli_prepare($koneksi, "UPDATE items SET status = 'Tersedia' WHERE id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    if (!mysqli_stmt_execute($stmt)) {
        gagal('Gagal memperbarui status barang.');
    }
}

mysqli_commit($koneksi);

/* 4. WA konfirmasi pengembalian (opsional, fire-and-forget) */
$waCatatan = '';
if (get_setting('wa_notif_kembali', '1') === '1') {
    /* Peminjam diambil dari salah satu transaksi yang ditutup/dikembalikan */
    $trxPertama = reset($trx_map);
    $user = null;
    if ($trxPertama) {
        $resU = mysqli_query($koneksi,
            "SELECT u.nama, u.identitas, u.no_wa FROM transactions t JOIN users u ON u.id = t.user_id WHERE t.id = " . (int) $trxPertama . " LIMIT 1");
        $user = $resU ? mysqli_fetch_assoc($resU) : null;
    }
    if ($user && nomor_wa($user['no_wa']) !== '') {
        $barangTxt = '';
        foreach ($barangStruk as $nm) { $barangTxt .= '- ' . $nm['nama_barang'] . ' (' . $nm['kode_barang'] . ")\n"; }
        $pesanWa =
            "Assalamualaikum Wr. Wb.\n\n" .
            "Kepada Yth. " . $user['nama'] . " (" . $user['identitas'] . "),\n\n" .
            "*PENGEMBALIAN BARANG TERCATAT*\n" .
            get_setting('nama_sekolah', 'Sarpras Sekolah') . "\n\n" .
            $barangTxt . "\n" .
            "Waktu Kembali : " . date('d-m-Y H:i') . "\n" .
            ($total_denda > 0
                ? "Terlambat     : " . $hari_telat . " hari\nDenda         : " . format_rupiah($total_denda) . " (mohon diselesaikan ke petugas sarpras)\n\n"
                : "\n") .
            "Terima kasih telah mengembalikan barang.\n\n" .
            "Hormat kami,\nPetugas Sarpras";
        kirim_wa_gateway(nomor_wa($user['no_wa']), $pesanWa);
    }
}

$pesan = 'Pengembalian berhasil dicatat (' . count($item_ok_ids) . ' barang). Terima kasih!';
if ($total_denda > 0) {
    $pesan .= ' Terlambat ' . $hari_telat . ' hari - DENDA ' . format_rupiah($total_denda) . ' otomatis tercatat (tandai lunas di menu Laporan).';
}
if ($trx_ditutup > 0 && $trx_sebagian > 0) {
    $pesan .= ' Catatan: ' . $trx_sebagian . ' transaksi masih menunggu barang lainnya dikembalikan.';
}

json_out(array(
    'ok'             => true,
    'pesan'          => $pesan,
    'jumlah'         => count($item_ok_ids),
    'terlambat_hari' => $hari_telat,
    'denda'          => $total_denda,
    'gagal'          => $gagal_list,
    'struk'          => array(
        'mode'          => 'kembali',
        'sekolah'       => get_setting('nama_sekolah', 'Sarpras Sekolah'),
        'kode'          => (count($kode_ditutup) > 0) ? implode(', ', $kode_ditutup) : 'kembali sebagian',
        'nama'          => isset($user['nama']) ? $user['nama'] : '-',
        'identitas'     => isset($user['identitas']) ? $user['identitas'] : '',
        'jenis'         => '',
        'items'         => $barangStruk,
        'waktu_pinjam'  => '',
        'jatuh_tempo'   => '',
        'waktu_kembali' => date('d-m-Y H:i'),
        'denda_tampil'  => ($total_denda > 0) ? format_rupiah($total_denda) : '',
    ),
));
