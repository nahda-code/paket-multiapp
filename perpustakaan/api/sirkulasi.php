<?php
/* ============================================================
 * E-Perpustakaan - api/sirkulasi.php
 * Endpoint AJAX (GET + POST) untuk halaman SIRKULASI SCAN KILAT
 * (admin/sirkulasi.php). Output selalu JSON (json_out).
 *
 * DILINDUNGI SESSION: hanya admin/petugas yang sudah login.
 *
 * Parameter:
 *   ?aksi=cek_member&kode=XXX                  -> validasi kartu anggota
 *   ?aksi=cek_buku&kode=XXX                    -> validasi eksemplar buku
 *   POST aksi=pinjam     {member_id, kode[]}  -> simpan peminjaman
 *   POST aksi=kembali    {eksemplar_id}       -> simpan pengembalian
 * ============================================================ */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
session_start();

/* ---------- Lindungi endpoint: wajib login admin ---------- */
if (!isset($_SESSION['admin_id'])) {
    echo json_encode(array('ok' => false, 'pesan' => 'Sesi admin berakhir. Silakan login ulang.', 'sesi_habis' => true));
    exit;
}

require_once __DIR__ . '/../../koneksi.php';

$aksi = isset($_REQUEST['aksi']) ? trim($_REQUEST['aksi']) : '';

/* ---------- Identitas member: sub = kelas / jabatan ---------- */
function sub_member($row) {
    if ($row['jenis'] === 'Siswa' && isset($row['kelas_nama']) && $row['kelas_nama'] !== null && $row['kelas_nama'] !== '') {
        return $row['kelas_nama'];
    }
    if ($row['jenis'] !== 'Siswa' && isset($row['jabatan']) && $row['jabatan'] !== null && $row['jabatan'] !== '') {
        return $row['jabatan'];
    }
    return ($row['identitas'] !== null && $row['identitas'] !== '') ? $row['identitas'] : '-';
}

/* ---------- Ambil data member + hitungan pinjaman ---------- */
function data_member($user) {
    global $koneksi;
    $uid = (int) $user['id'];

    $qA = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM perpus_pinjam WHERE user_id = $uid AND status = 'Dipinjam'");
    $aktif = $qA ? (int) mysqli_fetch_assoc($qA)['c'] : 0;

    $qT = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM perpus_pinjam WHERE user_id = $uid AND status = 'Dipinjam' AND jatuh_tempo < CURDATE()");
    $terlambat = $qT ? (int) mysqli_fetch_assoc($qT)['c'] : 0;

    $blokir = ((int) get_setting('perpus_blokir_terlambat', '1') === 1 && $terlambat > 0);
    $maks   = max(1, (int) get_setting('perpus_maks_pinjam', '3'));

    return array(
        'id'        => $uid,
        'nama'      => $user['nama'],
        'jenis'     => $user['jenis'],
        'sub'       => sub_member($user),
        'foto'      => ($user['foto'] !== null && $user['foto'] !== '') ? $user['foto'] : '',
        'identitas' => ($user['identitas'] !== null && $user['identitas'] !== '') ? $user['identitas'] : '-',
        'no_wa'     => ($user['no_wa'] !== null && $user['no_wa'] !== '') ? $user['no_wa'] : '',
        'aktif'     => $aktif,
        'terlambat' => $terlambat,
        'blokir'    => $blokir,
        'maks'      => $maks,
    );
}

/* ============================================================
 * 1. aksi=cek_member - validasi kartu anggota (siswa/guru/staf)
 * ============================================================ */
if ($aksi === 'cek_member') {
    $kode = isset($_REQUEST['kode']) ? trim($_REQUEST['kode']) : '';
    if ($kode === '') {
        json_out(array('ok' => false, 'pesan' => 'Kode kartu kosong. Scan kartu anggota terlebih dahulu.'));
    }

    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis, u.jabatan, u.foto, u.no_wa, k.nama AS kelas_nama
         FROM users u LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.kode_kartu = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$user) {
        json_out(array('ok' => false, 'pesan' => 'Kartu tidak dikenali. Gunakan kartu anggota perpustakaan yang terdaftar.'));
    }

    $m = data_member($user);
    json_out(array('ok' => true, 'member' => $m));
}

/* ============================================================
 * 2. aksi=cek_buku - validasi kode eksemplar (pinjam / kembali)
 * ============================================================ */
if ($aksi === 'cek_buku') {
    $kode = isset($_REQUEST['kode']) ? trim($_REQUEST['kode']) : '';
    if ($kode === '') {
        json_out(array('ok' => false, 'pesan' => 'Kode eksemplar kosong. Scan stiker barcode buku.'));
    }

    $stmt = mysqli_prepare($koneksi,
        "SELECT e.id, e.kode, e.status, b.id AS buku_id, b.judul, IFNULL(NULLIF(b.rak, ''), '-') AS rak
         FROM perpus_eksemplar e
         JOIN perpus_buku b ON b.id = e.buku_id
         WHERE e.kode = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $kode);
    mysqli_stmt_execute($stmt);
    $eks = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$eks) {
        json_out(array('ok' => false, 'pesan' => 'Kode eksemplar tidak dikenali. Periksa stiker barcode buku.'));
    }

    /* Cari pinjaman aktif pada eksemplar ini (untuk mode pengembalian) */
    $pinjaman = null;
    $stmt2 = mysqli_prepare($koneksi,
        "SELECT p.id, p.jatuh_tempo, u.id AS member_id, u.nama
         FROM perpus_pinjam p
         JOIN users u ON u.id = p.user_id
         WHERE p.eksemplar_id = ? AND p.status = 'Dipinjam'
         ORDER BY p.id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt2, 'i', $eks['id']);
    mysqli_stmt_execute($stmt2);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt2));
    if ($row) {
        $pinjaman = array(
            'id'          => (int) $row['id'],
            'member_id'   => (int) $row['member_id'],
            'nama'        => $row['nama'],
            'jatuh_tempo' => $row['jatuh_tempo'],
            'terlambat'   => hari_terlambat($row['jatuh_tempo']),
        );
    }

    $eksData = array(
        'id'      => (int) $eks['id'],
        'kode'    => $eks['kode'],
        'status'  => $eks['status'],
        'judul'   => $eks['judul'],
        'buku_id' => (int) $eks['buku_id'],
        'rak'     => $eks['rak'],
    );
    json_out(array('ok' => true, 'eksemplar' => $eksData, 'pinjaman' => $pinjaman));
}

/* ============================================================
 * 3. aksi=pinjam - simpan peminjaman (FormData: member_id, kode[])
 * ============================================================ */
if ($aksi === 'pinjam') {
    $memberId = isset($_POST['member_id']) ? (int) $_POST['member_id'] : 0;
    $kodeList = isset($_POST['kode']) && is_array($_POST['kode']) ? $_POST['kode'] : array();

    if ($memberId <= 0) {
        json_out(array('ok' => false, 'pesan' => 'Member belum di-scan. Scan kartu anggota terlebih dahulu.'));
    }
    if (count($kodeList) === 0) {
        json_out(array('ok' => false, 'pesan' => 'Belum ada buku dalam daftar peminjaman.'));
    }

    /* Validasi ulang member */
    $stmt = mysqli_prepare($koneksi,
        "SELECT u.id, u.nama, u.identitas, u.jenis, u.jabatan, u.foto, u.no_wa, k.nama AS kelas_nama
         FROM users u LEFT JOIN kelas k ON k.id = u.kelas_id
         WHERE u.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $memberId);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!$user) {
        json_out(array('ok' => false, 'pesan' => 'Member tidak ditemukan.'));
    }

    $m = data_member($user);
    if ($m['blokir']) {
        json_out(array('ok' => false, 'pesan' => 'Member TERBLOKIR: masih ada ' . $m['terlambat'] . ' pinjaman terlambat. Terima pengembaliannya dulu.'));
    }

    $lama = max(1, (int) get_setting('perpus_lama_pinjam', '7'));
    $sisa = $m['maks'] - $m['aktif'];
    if ($sisa <= 0) {
        json_out(array('ok' => false, 'pesan' => $m['nama'] . ' sudah mencapai batas maksimal ' . $m['maks'] . ' buku.'));
    }

    $jatuhTempo  = date('Y-m-d', strtotime('+' . $lama . ' day'));
    $tempoTampil = tgl_id($jatuhTempo, false);

    $berhasil = array();
    $gagal    = array();
    $diproses = array(); /* kode yang sudah masuk daftar request ini */

    foreach ($kodeList as $kode) {
        $kode = trim((string) $kode);
        if ($kode === '') { continue; }

        if (count($berhasil) >= $sisa) {
            $gagal[] = array('kode' => $kode, 'alasan' => 'Kuota pinjam habis (maks ' . $m['maks'] . ' buku)');
            continue;
        }
        if (in_array($kode, $diproses, true)) {
            $gagal[] = array('kode' => $kode, 'alasan' => 'Kode sama muncul dua kali di daftar');
            continue;
        }
        $diproses[] = $kode;

        $stmtE = mysqli_prepare($koneksi,
            "SELECT e.id, e.status, b.judul
             FROM perpus_eksemplar e
             JOIN perpus_buku b ON b.id = e.buku_id
             WHERE e.kode = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtE, 's', $kode);
        mysqli_stmt_execute($stmtE);
        $eks = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtE));

        if (!$eks) {
            $gagal[] = array('kode' => $kode, 'alasan' => 'Kode eksemplar tidak dikenali');
            continue;
        }
        if ($eks['status'] !== 'Tersedia') {
            $gagal[] = array('kode' => $kode, 'alasan' => 'Status eksemplar ' . $eks['status'] . ' (bukan Tersedia)');
            continue;
        }

        $eksId = (int) $eks['id'];
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO perpus_pinjam (eksemplar_id, user_id, tgl_pinjam, jatuh_tempo, status, perpanjangan_ke)
             VALUES (?, ?, NOW(), ?, 'Dipinjam', 0)");
        mysqli_stmt_bind_param($ins, 'iis', $eksId, $memberId, $jatuhTempo);
        if (!mysqli_stmt_execute($ins)) {
            $gagal[] = array('kode' => $kode, 'alasan' => 'Gagal menyimpan ke database');
            continue;
        }

        $upd = mysqli_prepare($koneksi, "UPDATE perpus_eksemplar SET status = 'Dipinjam' WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'i', $eksId);
        mysqli_stmt_execute($upd);

        $berhasil[] = array('kode' => $kode, 'judul' => $eks['judul'], 'tempo' => $tempoTampil);
    }

    /* ---------- Notifikasi WhatsApp (opsional, abaikan kegagalan) ---------- */
    if (count($berhasil) > 0 && $m['no_wa'] !== '' && get_setting('wa_notif_pinjam', '1') === '1') {
        $daftar = '';
        foreach ($berhasil as $b) { $daftar .= '- ' . $b['judul'] . ' (' . $b['kode'] . ")\n"; }
        $pesan = "Assalamualaikum Wr. Wb.\n\nKepada Yth. " . $m['nama'] . ",\n\n" .
            "*BUKTI PEMINJAMAN PERPUSTAKAAN*\n" . get_setting('nama_sekolah', 'Sekolah Nusantara') . "\n\n" .
            "Tanggal pinjam : " . tgl_id(date('Y-m-d')) . "\n" .
            "Jumlah buku    : " . count($berhasil) . "\n" . $daftar .
            "\nBatas pengembalian: *" . $tempoTampil . "* (lama pinjam " . $lama . " hari).\n" .
            "Terlambat dikenakan denda " . format_rupiah(get_setting('perpus_denda_hari', '500')) . "/hari.\n\nTerima kasih.\nPustakawan";
        $pesanGagalWa = '';
        if (kirim_wa_gateway($m['no_wa'], $pesan, $pesanGagalWa)) {
            foreach ($berhasil as $b) {
                $uW = mysqli_prepare($koneksi,
                    "UPDATE perpus_pinjam SET notifikasi_wa = 1, waktu_notifikasi = NOW()
                     WHERE eksemplar_id = (SELECT id FROM perpus_eksemplar WHERE kode = ?) AND status = 'Dipinjam'");
                mysqli_stmt_bind_param($uW, 's', $b['kode']);
                mysqli_stmt_execute($uW);
            }
        }
    }

    json_out(array(
        'ok'      => true,
        'jumlah'  => count($berhasil),
        'gagal'   => $gagal,
        'member'  => array('nama' => $m['nama'], 'sub' => $m['sub'], 'jenis' => $m['jenis']),
        'daftar'  => $berhasil,
        'tempo'   => $tempoTampil,
        'tanggal' => tgl_id(date('Y-m-d')),
    ));
}

/* ============================================================
 * 4. aksi=kembali - simpan pengembalian (FormData: eksemplar_id)
 * ============================================================ */
if ($aksi === 'kembali') {
    $eksId = isset($_POST['eksemplar_id']) ? (int) $_POST['eksemplar_id'] : 0;
    if ($eksId <= 0) {
        json_out(array('ok' => false, 'pesan' => 'Eksemplar tidak valid.'));
    }

    $stmt = mysqli_prepare($koneksi,
        "SELECT p.id, p.jatuh_tempo, b.judul, e.kode, u.nama, u.no_wa, u.jenis, u.identitas
         FROM perpus_pinjam p
         JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
         JOIN perpus_buku b ON b.id = e.buku_id
         JOIN users u ON u.id = p.user_id
         WHERE p.eksemplar_id = ? AND p.status = 'Dipinjam'
         ORDER BY p.id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $eksId);
    mysqli_stmt_execute($stmt);
    $pinjam = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$pinjam) {
        json_out(array('ok' => false, 'pesan' => 'Tidak ada pinjaman aktif untuk eksemplar ini.'));
    }

    /* Terlambat & denda: perhitungan mengikuti perpus_denda_hari di settings */
    $telat     = hari_terlambat($pinjam['jatuh_tempo']);
    $dendaHari = max(0, (int) get_setting('perpus_denda_hari', '500'));
    $denda     = $telat * $dendaHari;
    $pinjamId  = (int) $pinjam['id'];

    $upd = mysqli_prepare($koneksi,
        "UPDATE perpus_pinjam SET status = 'Kembali', tgl_kembali = NOW(), terlambat_hari = ?, denda = ? WHERE id = ?");
    mysqli_stmt_bind_param($upd, 'idi', $telat, $denda, $pinjamId);
    if (!mysqli_stmt_execute($upd)) {
        json_out(array('ok' => false, 'pesan' => 'Gagal menyimpan pengembalian ke database.'));
    }

    $upd2 = mysqli_prepare($koneksi, "UPDATE perpus_eksemplar SET status = 'Tersedia' WHERE id = ?");
    mysqli_stmt_bind_param($upd2, 'i', $eksId);
    mysqli_stmt_execute($upd2);

    /* ---------- Notifikasi WhatsApp pengembalian (opsional) ---------- */
    if ($pinjam['no_wa'] !== null && $pinjam['no_wa'] !== '' && get_setting('wa_notif_kembali', '1') === '1') {
        $teksDenda = ($denda > 0)
            ? "\nDenda keterlambatan: *" . format_rupiah($denda) . "* (" . $telat . " hari terlambat).\n"
            : "\nTepat waktu - tanpa denda.\n";
        $pesan = "Assalamualaikum Wr. Wb.\n\nKepada Yth. " . $pinjam['nama'] . ",\n\n" .
            "*BUKTI PENGEMBALIAN PERPUSTAKAAN*\n" . get_setting('nama_sekolah', 'Sekolah Nusantara') . "\n\n" .
            "Buku : " . $pinjam['judul'] . " (" . $pinjam['kode'] . ")\n" .
            "Waktu kembali : " . format_tanggal(date('Y-m-d H:i:s')) . "\n" . $teksDenda .
            "Terima kasih.\nPustakawan";
        $pesanGagalWa = '';
        if (kirim_wa_gateway($pinjam['no_wa'], $pesan, $pesanGagalWa)) {
            $uW = mysqli_prepare($koneksi,
                "UPDATE perpus_pinjam SET notifikasi_wa = 1, waktu_notifikasi = NOW() WHERE id = ?");
            mysqli_stmt_bind_param($uW, 'i', $pinjamId);
            mysqli_stmt_execute($uW);
        }
    }

    json_out(array(
        'ok'             => true,
        'terlambat_hari' => $telat,
        'denda'          => $denda,
        'judul'          => $pinjam['judul'],
        'kode'           => $pinjam['kode'],
        'nama'           => $pinjam['nama'],
        'sub'            => ($pinjam['identitas'] !== null && $pinjam['identitas'] !== '') ? $pinjam['identitas'] : $pinjam['jenis'],
        'waktu_kembali'  => format_tanggal(date('Y-m-d H:i:s')),
        'tempo'          => tgl_id($pinjam['jatuh_tempo'], false),
    ));
}

json_out(array('ok' => false, 'pesan' => 'Aksi tidak dikenal.'));
