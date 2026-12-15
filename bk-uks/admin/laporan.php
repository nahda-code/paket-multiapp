<?php
/* ============================================================
 * E-KONSELING BK & UKS - admin/laporan.php
 * PUSAT LAPORAN SERAGAM (PDF / WORD / EXCEL)
 * ------------------------------------------------------------
 * Semua laporan BK/UKS dengan FORMAT SAMA lewat mesin
 * config/laporan.php (kop sekolah, tabel, ringkasan, catatan,
 * blok tanda tangan):
 *
 *   1. kunjungan - Log Kunjungan UKS (keluhan, tindakan, obat)
 *   2. obat      - Stok Obat & P3K (status stok & kedaluwarsa)
 *   3. bk_sesi   - Sesi Konseling BK (isinya tetap rahasia;
 *                  catatan kasus privat TIDAK ikut dicetak)
 *   4. panggilan - Keputusan BK & Panggilan Orang Tua
 *   5. karier    - Pemetaan Rencana Karier Siswa Kelas Akhir
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('admin', 'bk', 'uks'))) {
    flash_err('Menu Laporan khusus <b>Administrator, Guru BK &amp; Petugas UKS</b>.');
    header('Location: dashboard.php');
    exit;
}

$JENIS = array(
    'kunjungan' => array('nama' => 'Log Kunjungan UKS', 'ikon' => 'stethoscope', 'tile' => 'rose',
        'desc' => 'Keluhan, pemeriksaan awal (suhu/tensi), tindakan, obat yang diberikan & status akhir setiap kunjungan.'),
    'obat'      => array('nama' => 'Stok Obat & P3K', 'ikon' => 'pill', 'tile' => 'emerald',
        'desc' => 'Sisa stok, batas minimum, status kecukupan & tanggal kedaluwarsa seluruh obat.'),
    'bk_sesi'   => array('nama' => 'Sesi Konseling BK', 'ikon' => 'calendar-clock', 'tile' => 'indigo',
        'desc' => 'Jadwal & status sesi konseling (mandiri, early warning, manual) beserta guru BK penangan.'),
    'panggilan' => array('nama' => 'Keputusan BK & Panggilan Orang Tua', 'ikon' => 'phone-call', 'tile' => 'amber',
        'desc' => 'Keputusan pascakonseling (panggil orang tua / pembinaan), poin siswa & nomor surat panggilan.'),
    'karier'    => array('nama' => 'Pemetaan Rencana Karier', 'ikon' => 'compass', 'tile' => 'sky',
        'desc' => 'Rencana lanjutan siswa kelas akhir: kuliah, bekerja, atau wirausaha beserta keterangannya.'),
);

/* ============================================================
 * Filter (GET)
 * ============================================================ */
$dari = isset($_GET['dari']) ? trim($_GET['dari']) : date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) { $dari = date('Y-m-01'); }
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) { $sampai = date('Y-m-t'); }
if (strtotime($sampai) < strtotime($dari)) { $bantu = $dari; $dari = $sampai; $sampai = $bantu; }

$status_sesi = isset($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($status_sesi, array('Menunggu', 'Berlangsung', 'Selesai', 'Batal'), true)) { $status_sesi = ''; }

$jenis  = isset($_GET['jenis']) ? trim($_GET['jenis']) : '';
$format = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : '';

$periodeTeks = 'Periode: ' . tgl_id($dari, false) . ' s.d. ' . tgl_id($sampai, false);
$pencetakTeks = $admin_nama . ' (' . label_peran($admin_role) . ')';

/* ============================================================
 * CETAK
 * ============================================================ */
if ($jenis !== '' && isset($JENIS[$jenis]) && in_array($format, array('pdf', 'word', 'excel'), true)) {

    $kolom = array(); $baris = array(); $ringkasan = array();
    $subjudul = ''; $catatan = ''; $namaFile = 'laporan_' . $jenis;

    if ($jenis === 'kunjungan') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT bk.tanggal, bk.jam, bk.keluhan, bk.suhu, bk.tensi, bk.tindakan,
                    bk.status_akhir, bk.jumlah_obat, o.nama AS obat_nama,
                    u.nama AS siswa_nama, u.identitas, k.nama AS kelas_nama
             FROM bkuks_uks bk
             JOIN users u ON u.id = bk.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             LEFT JOIN bkuks_obat o ON o.id = bk.obat_id
             WHERE bk.tanggal BETWEEN ? AND ?
             ORDER BY bk.tanggal ASC, bk.jam ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 13, 'align' => 'L'),
            array('judul' => 'Jam',     'lebar' => 7,  'align' => 'C'),
            array('judul' => 'Nama',    'lebar' => 17, 'align' => 'L'),
            array('judul' => 'Kelas',   'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Keluhan', 'lebar' => 18, 'align' => 'L'),
            array('judul' => 'Suhu / Tensi','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Tindakan','lebar' => 15, 'align' => 'L'),
            array('judul' => 'Obat',    'lebar' => 14, 'align' => 'L'),
            array('judul' => 'Status Akhir','lebar' => 12, 'align' => 'C'),
        );
        $no = 0; $statusHitung = array();
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $stAkhir = $r['status_akhir'];
            $statusHitung[$stAkhir] = (isset($statusHitung[$stAkhir]) ? $statusHitung[$stAkhir] : 0) + 1;
            $baris[] = array($no, tgl_id($r['tanggal'], false), substr($r['jam'], 0, 5), $r['siswa_nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'),
                             ($r['keluhan'] !== '' ? $r['keluhan'] : '-'),
                             ($r['suhu'] !== null ? $r['suhu'] . ' C' : '-') . ' / ' . ($r['tensi'] !== null ? $r['tensi'] : '-'),
                             ($r['tindakan'] !== null && $r['tindakan'] !== '' ? $r['tindakan'] : '-'),
                             ($r['obat_nama'] !== null ? $r['obat_nama'] . ($r['jumlah_obat'] > 0 ? ' (' . $r['jumlah_obat'] . ')' : '') : '-'),
                             $stAkhir);
        }
        $ringkasan = array(
            array('Jumlah Kunjungan', $no),
        );
        foreach ($statusHitung as $st => $c) { $ringkasan[] = array('Status: ' . $st, $c . ' kali'); }
        $catatan = 'Siswa yang pulang sakit otomatis tercatat "S" pada presensi harian (integrasi UKS-Presensi).';
    }

    if ($jenis === 'obat') {
        $subjudul = 'Kondisi Stok Saat Ini';
        $res = mysqli_query($koneksi,
            "SELECT nama, satuan, stok, min_stok, kedaluwarsa FROM bkuks_obat ORDER BY nama ASC");
        $kolom = array(
            array('judul' => 'No',   'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Nama Obat / P3K', 'lebar' => 26, 'align' => 'L'),
            array('judul' => 'Satuan','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Stok', 'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Batas Minimum','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Status Stok','lebar' => 15, 'align' => 'C'),
            array('judul' => 'Kedaluwarsa','lebar' => 15, 'align' => 'C'),
        );
        $no = 0; $jmlKritis = 0; $jmlExpired = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $kritis = ((float) $r['stok'] <= (float) $r['min_stok']);
            $exp = $r['kedaluwarsa'] !== null && strtotime($r['kedaluwarsa']) < time();
            if ($kritis)  { $jmlKritis++; }
            if ($exp)     { $jmlExpired++; }
            $baris[] = array($no, $r['nama'], $r['satuan'], $r['stok'], $r['min_stok'],
                             ($kritis ? 'PERLU RESTOCK' : 'Cukup'),
                             ($r['kedaluwarsa'] !== null ? tgl_id($r['kedaluwarsa'], false) . ($exp ? ' (KEDALUWARSA)' : '') : '-'));
        }
        $ringkasan = array(
            array('Jumlah Item Obat', $no),
            array('Perlu Restock', $jmlKritis),
            array('Sudah Kedaluwarsa', $jmlExpired),
        );
        $catatan = 'Stok berkurang otomatis setiap pemberian obat pada kunjungan UKS. Batas minimum adalah ambang peringatan restock.';
    }

    if ($jenis === 'bk_sesi') {
        $subjudul = $status_sesi !== '' ? 'Status: ' . $status_sesi : 'Semua Status';

        $cond  = "bs.tanggal BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari, $sampai);
        if ($status_sesi !== '') { $cond .= " AND bs.status = ?"; $types .= 's'; $vals[] = $status_sesi; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT bs.tanggal, bs.jam, bs.status, bs.sumber, bs.keluhan,
                    u.nama AS siswa_nama, u.identitas, k.nama AS kelas_nama, a.nama AS guru_nama
             FROM bkuks_sesi bs
             JOIN users u ON u.id = bs.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             LEFT JOIN admins a ON a.id = bs.guru_id
             WHERE $cond
             ORDER BY bs.tanggal ASC, bs.jam ASC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 14, 'align' => 'L'),
            array('judul' => 'Jam',     'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 19, 'align' => 'L'),
            array('judul' => 'NIS/NISN','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Kelas',   'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Sumber Masuk','lebar' => 13, 'align' => 'C'),
            array('judul' => 'Status',  'lebar' => 11, 'align' => 'C'),
            array('judul' => 'Guru BK', 'lebar' => 18, 'align' => 'L'),
        );
        $no = 0; $stHitung = array();
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $stHitung[$r['status']] = (isset($stHitung[$r['status']]) ? $stHitung[$r['status']] : 0) + 1;
            $baris[] = array($no, tgl_id($r['tanggal'], false), ($r['jam'] !== null ? substr($r['jam'], 0, 5) : '-'),
                             $r['siswa_nama'], ($r['identitas'] !== null ? $r['identitas'] : '-'),
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'),
                             $r['sumber'], $r['status'],
                             ($r['guru_nama'] !== null ? $r['guru_nama'] : 'Belum ditugaskan'));
        }
        $ringkasan = array(
            array('Jumlah Sesi', $no),
        );
        foreach ($stHitung as $st => $c) { $ringkasan[] = array('Status: ' . $st, $c . ' sesi'); }
        $catatan = 'Isi konseling & catatan kasus bersifat RAHASIA dan tidak dicetak pada laporan ini (terkunci di menu Catatan Kasus Privat).';
    }

    if ($jenis === 'panggilan') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT kd.created_at, kd.poin_total, kd.keputusan, kd.catatan,
                    u.nama AS siswa_nama, u.identitas, u.poin_pelanggaran, k.nama AS kelas_nama,
                    sp.nomor AS nomor_surat, sp.tanggal AS tanggal_surat, a.nama AS konselor_nama
             FROM bkuks_keputusan kd
             JOIN users u ON u.id = kd.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             LEFT JOIN bkuks_surat_panggilan sp ON sp.id = kd.surat_id
             LEFT JOIN admins a ON a.id = kd.konselor_id
             WHERE kd.created_at BETWEEN ? AND ?
             ORDER BY kd.created_at ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 14, 'align' => 'L'),
            array('judul' => 'Nama Siswa','lebar' => 19, 'align' => 'L'),
            array('judul' => 'Kelas',   'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Poin Saat Itu','lebar' => 10, 'align' => 'C'),
            array('judul' => 'Keputusan','lebar' => 14, 'align' => 'C'),
            array('judul' => 'Nomor Surat Panggilan','lebar' => 17, 'align' => 'C'),
            array('judul' => 'Guru BK', 'lebar' => 16, 'align' => 'L'),
            array('judul' => 'Catatan', 'lebar' => 20, 'align' => 'L'),
        );
        $no = 0; $jmlPanggil = 0; $jmlBina = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['keputusan'] === 'panggil') { $jmlPanggil++; } else { $jmlBina++; }
            $baris[] = array($no, tgl_id($r['created_at'], false), $r['siswa_nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'),
                             (int) $r['poin_total'],
                             ($r['keputusan'] === 'panggil' ? 'PANGGIL ORANG TUA' : 'PEMBINAAN'),
                             ($r['nomor_surat'] !== null ? $r['nomor_surat'] : '-'),
                             ($r['konselor_nama'] !== null ? $r['konselor_nama'] : '-'),
                             ($r['catatan'] !== null ? mb_substr($r['catatan'], 0, 80) : '-'));
        }
        $ringkasan = array(
            array('Jumlah Keputusan', $no),
            array('Panggil Orang Tua', $jmlPanggil),
            array('Pembinaan Tanpa Panggilan', $jmlBina),
        );
        $catatan = 'Keputusan "panggil" otomatis menghasilkan surat undangan resmi (kop & tanda tangan Kepala Sekolah) serta WA ke orang tua.';
    }

    if ($jenis === 'karier') {
        $res = mysqli_query($koneksi,
            "SELECT kr.rencana, kr.keterangan, kr.updated_at, u.nama, u.identitas, k.nama AS kelas_nama
             FROM bkuks_karier kr
             JOIN users u ON u.id = kr.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             ORDER BY k.nama ASC, u.nama ASC");
        $kolom = array(
            array('judul' => 'No',    'lebar' => 5,  'align' => 'C'),
            array('judul' => 'NIS/NISN','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Nama Siswa','lebar' => 22, 'align' => 'L'),
            array('judul' => 'Kelas', 'lebar' => 10, 'align' => 'C'),
            array('judul' => 'Rencana','lebar' => 12, 'align' => 'C'),
            array('judul' => 'Keterangan','lebar' => 30, 'align' => 'L'),
            array('judul' => 'Diperbarui','lebar' => 15, 'align' => 'C'),
        );
        $no = 0; $hitung = array('Kuliah' => 0, 'Bekerja' => 0, 'Wirausaha' => 0);
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if (isset($hitung[$r['rencana']])) { $hitung[$r['rencana']]++; }
            $baris[] = array($no, ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : '-'), $r['rencana'],
                             ($r['keterangan'] !== null && $r['keterangan'] !== '' ? $r['keterangan'] : '-'),
                             tgl_id($r['updated_at'], false));
        }
        $ringkasan = array(
            array('Siswa Sudah Memetakan Rencana', $no),
            array('Kuliah / Bekerja / Wirausaha', $hitung['Kuliah'] . ' / ' . $hitung['Bekerja'] . ' / ' . $hitung['Wirausaha']),
        );
        $catatan = 'Pemetaan karier dilayankan untuk siswa kelas akhir sebagai bahan layanan informasi karier BK.';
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
        'aplikasi'  => 'Aplikasi BK & UKS',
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
$subjudul = 'Cetak laporan BK &amp; UKS dalam format PDF, Word, atau Excel dengan kop sekolah &amp; tanda tangan otomatis';
require_once '_header.php';

$qsFilter = 'dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai)
          . '&status=' . urlencode($status_sesi);
?>

<!-- ---------- Filter ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="filter" class="w-5 h-5 text-rose-600"></i> Filter Laporan
    </h2>
    <?php tombol_laporan_format('laporan.php?jenis=kunjungan&' . $qsFilter, 'Cepat: Kunjungan UKS'); ?>
  </div>
  <form method="GET" action="laporan.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Dari Tanggal</label>
      <input type="date" name="dari" value="<?php echo e($dari); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Sampai Tanggal</label>
      <input type="date" name="sampai" value="<?php echo e($sampai); ?>" class="inp !h-10 !text-xs w-full">
    </div>
    <div>
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Status Sesi BK</label>
      <select name="status" class="inp !h-10 !text-xs w-full">
        <option value="">Semua Status</option>
        <option value="Menunggu" <?php echo ($status_sesi === 'Menunggu') ? 'selected' : ''; ?>>Menunggu</option>
        <option value="Berlangsung" <?php echo ($status_sesi === 'Berlangsung') ? 'selected' : ''; ?>>Berlangsung</option>
        <option value="Selesai" <?php echo ($status_sesi === 'Selesai') ? 'selected' : ''; ?>>Selesai</option>
        <option value="Batal" <?php echo ($status_sesi === 'Batal') ? 'selected' : ''; ?>>Batal</option>
      </select>
    </div>
    <div class="flex items-end">
      <button type="submit" class="btn-glossy h-10 px-4 rounded-xl text-xs font-extrabold inline-flex items-center gap-2 w-full justify-center">
        <i data-lucide="check" class="w-4 h-4"></i> Terapkan Filter
      </button>
    </div>
  </form>
</div>

<!-- ---------- Kartu laporan ---------- -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
  <?php foreach ($JENIS as $id => $j): ?>
  <div class="glass glass-hover rounded-2xl p-5 flex flex-col gap-3">
    <div class="flex items-start gap-3">
      <span class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 <?php
        $petaTile = array('rose' => 'bg-rose-500/10 border-rose-400/25 text-rose-600',
                          'emerald' => 'bg-emerald-500/10 border-emerald-400/25 text-emerald-600',
                          'indigo' => 'bg-indigo-500/10 border-indigo-400/25 text-indigo-600',
                          'amber' => 'bg-amber-500/10 border-amber-400/25 text-amber-600',
                          'sky' => 'bg-sky-500/10 border-sky-400/25 text-sky-600');
        echo isset($petaTile[$j['tile']]) ? $petaTile[$j['tile']] : $petaTile['rose'];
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

<!-- ---------- Info kerahasiaan ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mt-5 flex items-start gap-3 border border-amber-200/70 bg-amber-50/60">
  <span class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="shield-alert" class="w-4.5 h-4.5 text-amber-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b>Kerahasiaan tetap dijaga:</b> isi konseling &amp; catatan kasus BK (terenkripsi) <b>tidak pernah ikut tercetak</b> pada
    laporan. Yang dicetak hanya jadwal, status, sumber masuk &amp; penangan resmi (keputusan/surat panggilan).
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php require_once '_footer.php'; ?>
