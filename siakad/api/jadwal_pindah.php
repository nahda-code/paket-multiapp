<?php
/* ============================================================
 * SIAKAD - api/jadwal_pindah.php
 * ------------------------------------------------------------
 * Endpoint JSON untuk drag & drop jadwal di admin/jadwal_view.php.
 *   POST {id, hari, urutan}  -> pindahkan jadwal ke slot lain
 *        (validasi anti-bentrok: kelas, guru, blokir, ruang khusus)
 *   POST {hapus:1, id}       -> hapus baris jadwal
 * Jawaban selalu JSON: {ok:true} atau {ok:false, pesan:'...'}
 * ============================================================ */
require_once '../admin/_init.php';

/* Semua peran yang boleh membuka Lihat Jadwal boleh memindahkan
   kartu jadwal (admin / kurikulum / guru). */
if (!boleh(array('admin', 'kurikulum', 'guru'))) {
    json_out(array('ok' => false, 'pesan' => 'Peran Anda tidak diizinkan mengubah jadwal.'));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(array('ok' => false, 'pesan' => 'Metode harus POST.'));
}

$aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

/* ============================================================
 * AKSI HAPUS
 * ============================================================ */
if ($aksi === 'hapus') {
    $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
    if ($id <= 0) {
        json_out(array('ok' => false, 'pesan' => 'ID jadwal tidak valid.'));
    }
    $del = mysqli_prepare($koneksi, "DELETE FROM siakad_jadwal WHERE id = ?");
    mysqli_stmt_bind_param($del, 'i', $id);
    if (mysqli_stmt_execute($del) && mysqli_stmt_affected_rows($del) > 0) {
        json_out(array('ok' => true));
    }
    json_out(array('ok' => false, 'pesan' => 'Jadwal tidak ditemukan / gagal dihapus.'));
}

/* ============================================================
 * AKSI PINDAH (default)
 * ============================================================ */
$id     = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
$hari   = (int) (isset($_POST['hari']) ? $_POST['hari'] : 0);
$urutan = (int) (isset($_POST['urutan']) ? $_POST['urutan'] : 0);

if ($id <= 0 || $hari < 1 || $hari > 6 || $urutan <= 0) {
    json_out(array('ok' => false, 'pesan' => 'Data pindah tidak lengkap.'));
}

/* ---------- 1. Jadwal sumber harus ada ---------- */
$q = mysqli_prepare($koneksi,
    "SELECT id, tahun_ajaran_id, kelas_id, hari, urutan, mapel_id, guru_id
     FROM siakad_jadwal WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($q, 'i', $id);
mysqli_stmt_execute($q);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($q));
if (!$row) {
    json_out(array('ok' => false, 'pesan' => 'Jadwal tidak ditemukan.'));
}
if ((int) $row['hari'] === $hari && (int) $row['urutan'] === $urutan) {
    json_out(array('ok' => false, 'pesan' => 'Kartu sudah berada di slot tersebut.'));
}

/* ---------- 2. Slot tujuan harus slot Pelajaran aktif ---------- */
$qs = mysqli_prepare($koneksi,
    "SELECT id, tipe, aktif FROM siakad_slot WHERE hari = ? AND urutan = ? LIMIT 1");
mysqli_stmt_bind_param($qs, 'ii', $hari, $urutan);
mysqli_stmt_execute($qs);
$slot = mysqli_fetch_assoc(mysqli_stmt_get_result($qs));
if (!$slot) {
    json_out(array('ok' => false, 'pesan' => 'Slot tujuan tidak ada pada konfigurasi jam.'));
}
if ($slot['tipe'] !== 'Pelajaran') {
    json_out(array('ok' => false, 'pesan' => 'Slot tujuan bukan jam pelajaran (istirahat/upacara/sholat).'));
}
if ((int) $slot['aktif'] !== 1) {
    json_out(array('ok' => false, 'pesan' => 'Slot tujuan sedang tidak aktif.'));
}

/* ---------- 3. Slot tujuan harus kosong untuk kelas ini ---------- */
$qk = mysqli_prepare($koneksi,
    "SELECT id FROM siakad_jadwal WHERE kelas_id = ? AND hari = ? AND urutan = ? AND id != ? LIMIT 1");
mysqli_stmt_bind_param($qk, 'iiii', $row['kelas_id'], $hari, $urutan, $id);
mysqli_stmt_execute($qk);
if (mysqli_fetch_assoc(mysqli_stmt_get_result($qk))) {
    json_out(array('ok' => false, 'pesan' => 'Slot tujuan sudah terisi jadwal kelas ini.'));
}

/* ---------- 4. Guru harus bebas di slot tujuan ---------- */
$qg = mysqli_prepare($koneksi,
    "SELECT k.nama AS kelas FROM siakad_jadwal j JOIN kelas k ON k.id = j.kelas_id
     WHERE j.guru_id = ? AND j.hari = ? AND j.urutan = ? AND j.id != ? LIMIT 1");
mysqli_stmt_bind_param($qg, 'iiii', $row['guru_id'], $hari, $urutan, $id);
mysqli_stmt_execute($qg);
$bentrok = mysqli_fetch_assoc(mysqli_stmt_get_result($qg));
if ($bentrok) {
    json_out(array('ok' => false, 'pesan' => 'Guru bentrok: sudah mengajar di ' . $bentrok['kelas'] . ' pada slot tersebut.'));
}

/* ---------- 5. Blokir waktu guru ---------- */
$qb = mysqli_prepare($koneksi,
    "SELECT id FROM siakad_blokir WHERE guru_id = ? AND hari = ? AND urutan = ? LIMIT 1");
mysqli_stmt_bind_param($qb, 'iii', $row['guru_id'], $hari, $urutan);
mysqli_stmt_execute($qb);
if (mysqli_fetch_assoc(mysqli_stmt_get_result($qb))) {
    json_out(array('ok' => false, 'pesan' => 'Guru memblokir waktu tersebut (tidak bisa mengajar).'));
}

/* ---------- 6. Ruang khusus mapel tidak boleh dipakai kelas lain ---------- */
$ruangBaru = null;
$qm = mysqli_prepare($koneksi,
    "SELECT butuh_ruang, ruangan_id FROM siakad_mapel WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($qm, 'i', $row['mapel_id']);
mysqli_stmt_execute($qm);
$m = mysqli_fetch_assoc(mysqli_stmt_get_result($qm));
if ($m && (int) $m['butuh_ruang'] === 1) {
    if ($m['ruangan_id'] === null) {
        json_out(array('ok' => false, 'pesan' => 'Mapel butuh ruang khusus tetapi ruangan belum ditentukan di menu Mata Pelajaran.'));
    }
    $ruangInt = (int) $m['ruangan_id'];
    $qr = mysqli_prepare($koneksi,
        "SELECT k.nama AS kelas FROM siakad_jadwal j JOIN kelas k ON k.id = j.kelas_id
         WHERE j.ruangan_id = ? AND j.hari = ? AND j.urutan = ? AND j.id != ? LIMIT 1");
    mysqli_stmt_bind_param($qr, 'iiii', $ruangInt, $hari, $urutan, $id);
    mysqli_stmt_execute($qr);
    $pakai = mysqli_fetch_assoc(mysqli_stmt_get_result($qr));
    if ($pakai) {
        json_out(array('ok' => false, 'pesan' => 'Ruang khusus bentrok: dipakai ' . $pakai['kelas'] . ' pada slot tersebut.'));
    }
    $ruangBaru = $ruangInt;
}

/* ---------- 7. Semua lolos -> simpan ---------- */
$upd = mysqli_prepare($koneksi, "UPDATE siakad_jadwal SET hari = ?, urutan = ?, ruangan_id = ? WHERE id = ?");
mysqli_stmt_bind_param($upd, 'iiii', $hari, $urutan, $ruangBaru, $id);
if (mysqli_stmt_execute($upd)) {
    json_out(array('ok' => true));
}
json_out(array('ok' => false, 'pesan' => 'Gagal menyimpan perpindahan jadwal.'));
