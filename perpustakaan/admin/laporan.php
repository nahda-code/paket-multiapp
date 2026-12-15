<?php
/* ============================================================
 * E-PERPUSTAKAAN - admin/laporan.php
 * PUSAT LAPORAN SERAGAM (PDF / WORD / EXCEL)
 * ------------------------------------------------------------
 * Semua laporan Perpustakaan dengan FORMAT SAMA lewat mesin
 * config/laporan.php (kop sekolah, tabel, ringkasan, catatan,
 * blok tanda tangan):
 *
 *   1. sirkulasi - Sirkulasi Peminjaman & Pengembalian (denda)
 *   2. koleksi   - Katalog Buku + jumlah eksemplar tersedia
 *   3. eksemplar - Daftar Eksemplar (status & kondisi fisik)
 *   4. tamu      - Buku Tamu Digital per periode
 *   5. populer   - Buku Terpopuler berdasarkan jumlah pinjam
 * ============================================================ */
require_once '_init.php';
require_once '../config/laporan.php';

if (!boleh(array('admin', 'pustakawan'))) {
    flash_err('Menu Laporan khusus <b>Administrator &amp; Pustakawan</b>.');
    header('Location: dashboard.php');
    exit;
}

$JENIS = array(
    'sirkulasi' => array('nama' => 'Sirkulasi Peminjaman', 'ikon' => 'scan-barcode', 'tile' => 'violet',
        'desc' => 'Tgl pinjam, buku, peminjam, jatuh tempo, pengembalian, keterlambatan & denda. Filter status Dipinjam/Kembali.'),
    'koleksi'   => array('nama' => 'Katalog Koleksi Buku', 'ikon' => 'book', 'tile' => 'sky',
        'desc' => 'Judul, penulis, penerbit, tahun, kategori, rak & jumlah eksemplar tersedia per judul.'),
    'eksemplar' => array('nama' => 'Daftar Eksemplar (BK-XXXX)', 'ikon' => 'copy', 'tile' => 'indigo',
        'desc' => 'Kode eksemplar, judul induk, status sirkulasi & kondisi fisik tiap copy.'),
    'tamu'      => array('nama' => 'Buku Tamu Digital', 'ikon' => 'door-open', 'tile' => 'emerald',
        'desc' => 'Kunjungan perpustakaan (scan kartu): tanggal, jam, nama, jenis & kelas/jabatan pengunjung.'),
    'populer'   => array('nama' => 'Buku Terpopuler', 'ikon' => 'flame', 'tile' => 'amber',
        'desc' => 'Peringkat judul berdasarkan jumlah transaksi peminjaman pada periode terpilih.'),
);

/* ============================================================
 * Filter (GET)
 * ============================================================ */
$dari = isset($_GET['dari']) ? trim($_GET['dari']) : date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) { $dari = date('Y-m-01'); }
$sampai = isset($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-t');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) { $sampai = date('Y-m-t'); }
if (strtotime($sampai) < strtotime($dari)) { $bantu = $dari; $dari = $sampai; $sampai = $bantu; }

$status_pinjam = isset($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($status_pinjam, array('Dipinjam', 'Kembali'), true)) { $status_pinjam = ''; }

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

    if ($jenis === 'sirkulasi') {
        $subjudul = $status_pinjam !== '' ? 'Status: ' . $status_pinjam : 'Dipinjam & Kembali';

        $cond  = "pp.tgl_pinjam BETWEEN ? AND ?";
        $types = 'ss'; $vals = array($dari . ' 00:00:00', $sampai . ' 23:59:59');
        if ($status_pinjam !== '') { $cond .= " AND pp.status = ?"; $types .= 's'; $vals[] = $status_pinjam; }

        $stmt = mysqli_prepare($koneksi,
            "SELECT pp.tgl_pinjam, pp.jatuh_tempo, pp.tgl_kembali, pp.status, pp.terlambat_hari,
                    pp.denda, pp.perpanjangan_ke, pe.kode, pb.judul, pb.penulis,
                    u.nama, u.identitas, u.jenis, k.nama AS kelas_nama
             FROM perpus_pinjam pp
             JOIN perpus_eksemplar pe ON pe.id = pp.eksemplar_id
             JOIN perpus_buku pb ON pb.id = pe.buku_id
             JOIN users u ON u.id = pp.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             WHERE $cond
             ORDER BY pp.tgl_pinjam DESC");
        mysqli_stmt_bind_param($stmt, $types, ...$vals);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',       'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Tgl Pinjam','lebar' => 12, 'align' => 'L'),
            array('judul' => 'Kode Eksemplar','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Judul Buku','lebar' => 22, 'align' => 'L'),
            array('judul' => 'Peminjam', 'lebar' => 16, 'align' => 'L'),
            array('judul' => 'Kelas/Jenis','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Jatuh Tempo','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Tgl Kembali','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Status',   'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Terlambat','lebar' => 8,  'align' => 'C'),
            array('judul' => 'Denda','lebar' => 9,  'align' => 'C'),
        );
        $no = 0; $jmlPinjam = 0; $jmlKembali = 0; $totDenda = 0.0; $jmlTelat = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['status'] === 'Dipinjam') { $jmlPinjam++; } else { $jmlKembali++; }
            $totDenda += (float) $r['denda'];
            if ((int) $r['terlambat_hari'] > 0) { $jmlTelat++; }
            $baris[] = array($no, tgl_id($r['tgl_pinjam'], false), $r['kode'], $r['judul'], $r['nama'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : $r['jenis']),
                             tgl_id($r['jatuh_tempo'], false),
                             ($r['tgl_kembali'] !== null ? tgl_id($r['tgl_kembali'], false) : '-'),
                             $r['status'],
                             ((int) $r['terlambat_hari'] > 0 ? $r['terlambat_hari'] . ' hari' : '-'),
                             format_rupiah($r['denda']));
        }
        $ringkasan = array(
            array('Jumlah Transaksi', $no),
            array('Masih Dipinjam', $jmlPinjam),
            array('Sudah Kembali', $jmlKembali),
            array('Pernah Terlambat', $jmlTelat . ' transaksi'),
            array('Total Denda', format_rupiah($totDenda)),
        );
        $catatan = 'Denda dihitung otomatis per hari keterlambatan sesuai tarif di Pengaturan Perpustakaan.';
        $namaFile = 'laporan_sirkulasi' . ($status_pinjam !== '' ? '_' . strtolower($status_pinjam) : '');
    }

    if ($jenis === 'koleksi') {
        $subjudul = 'Seluruh Judul & Ketersediaan';
        $res = mysqli_query($koneksi,
            "SELECT pb.judul, pb.penulis, pb.penerbit, pb.tahun, pb.kategori, pb.rak, pb.tipe,
                    COUNT(pe.id) AS jml,
                    SUM(pe.status = 'Tersedia') AS tersedia,
                    SUM(pe.status = 'Dipinjam') AS dipinjam,
                    SUM(pe.status IN ('Rusak','Hilang')) AS rusak
             FROM perpus_buku pb
             LEFT JOIN perpus_eksemplar pe ON pe.buku_id = pb.id
             GROUP BY pb.id ORDER BY pb.judul ASC");
        $kolom = array(
            array('judul' => 'No',     'lebar' => 5,  'align' => 'C'),
            array('judul' => 'Judul Buku','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Penulis','lebar' => 16, 'align' => 'L'),
            array('judul' => 'Penerbit','lebar' => 14, 'align' => 'L'),
            array('judul' => 'Tahun',  'lebar' => 7,  'align' => 'C'),
            array('judul' => 'Kategori','lebar' => 11, 'align' => 'C'),
            array('judul' => 'Rak',    'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Tipe',   'lebar' => 8,  'align' => 'C'),
            array('judul' => 'Eksemplar','lebar' => 9,  'align' => 'C'),
            array('judul' => 'Tersedia','lebar' => 8,  'align' => 'C'),
            array('judul' => 'Rusak/Hilang','lebar' => 9, 'align' => 'C'),
        );
        $no = 0; $totEks = 0; $totTersedia = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $totEks += (int) $r['jml'];
            $totTersedia += (int) $r['tersedia'];
            $baris[] = array($no, $r['judul'], $r['penulis'],
                             ($r['penerbit'] !== null ? $r['penerbit'] : '-'),
                             ($r['tahun'] !== null ? $r['tahun'] : '-'),
                             ($r['kategori'] !== null ? $r['kategori'] : '-'),
                             ($r['rak'] !== null ? $r['rak'] : '-'), $r['tipe'],
                             (int) $r['jml'], (int) $r['tersedia'],
                             (int) $r['rusak']);
        }
        $ringkasan = array(
            array('Jumlah Judul', $no),
            array('Total Eksemplar', $totEks),
            array('Sedang Tersedia', $totTersedia),
        );
        $catatan = 'E-Book tidak memiliki eksemplar fisik (dapat dibaca langsung lewat OPAC).';
    }

    if ($jenis === 'eksemplar') {
        $subjudul = 'Semua Eksemplar';
        $cond  = '';
        $types = ''; $vals = array();
        if ($status_pinjam !== '') { $cond = " WHERE pe.status = ?"; $types = 's'; $vals = array($status_pinjam); }

        $stmt = mysqli_prepare($koneksi,
            "SELECT pe.kode, pe.status, pe.kondisi, pb.judul
             FROM perpus_eksemplar pe
             JOIN perpus_buku pb ON pb.id = pe.buku_id" . $cond . "
             ORDER BY pe.kode ASC");
        if ($types !== '') { mysqli_stmt_bind_param($stmt, $types, ...$vals); }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',    'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Kode Eksemplar','lebar' => 14, 'align' => 'C'),
            array('judul' => 'Judul Buku','lebar' => 34, 'align' => 'L'),
            array('judul' => 'Status', 'lebar' => 12, 'align' => 'C'),
            array('judul' => 'Kondisi','lebar' => 15, 'align' => 'C'),
        );
        $no = 0; $stHitung = array();
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $stHitung[$r['status']] = (isset($stHitung[$r['status']]) ? $stHitung[$r['status']] : 0) + 1;
            $baris[] = array($no, $r['kode'], $r['judul'], $r['status'], $r['kondisi']);
        }
        $ringkasan = array(array('Jumlah Eksemplar', $no));
        foreach ($stHitung as $st => $c) { $ringkasan[] = array('Status: ' . $st, $c . ' eksemplar'); }
        $catatan = 'Kode eksemplar dipakai sebagai barcode pada stiker label & sirkulasi scan.';
        $namaFile = 'laporan_eksemplar';
    }

    if ($jenis === 'tamu') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT pt.tanggal, pt.jam, u.nama, u.identitas, u.jenis, k.nama AS kelas_nama, u.jabatan
             FROM perpus_tamu pt
             JOIN users u ON u.id = pt.user_id
             LEFT JOIN kelas k ON k.id = u.kelas_id
             WHERE pt.tanggal BETWEEN ? AND ?
             ORDER BY pt.tanggal ASC, pt.jam ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'No',      'lebar' => 6,  'align' => 'C'),
            array('judul' => 'Tanggal', 'lebar' => 15, 'align' => 'L'),
            array('judul' => 'Jam',     'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Nama Pengunjung','lebar' => 24, 'align' => 'L'),
            array('judul' => 'Identitas','lebar' => 14, 'align' => 'C'),
            array('judul' => 'Jenis',   'lebar' => 9,  'align' => 'C'),
            array('judul' => 'Kelas/Jabatan','lebar' => 16, 'align' => 'C'),
        );
        $no = 0; $jmlSiswa = 0; $jmlPegawai = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            if ($r['jenis'] === 'Siswa') { $jmlSiswa++; } else { $jmlPegawai++; }
            $baris[] = array($no, tgl_id($r['tanggal'], false), substr($r['jam'], 0, 5), $r['nama'],
                             ($r['identitas'] !== null ? $r['identitas'] : '-'), $r['jenis'],
                             ($r['kelas_nama'] !== null ? $r['kelas_nama'] : ($r['jabatan'] !== null ? $r['jabatan'] : '-')));
        }
        $ringkasan = array(
            array('Jumlah Kunjungan', $no),
            array('Siswa', $jmlSiswa),
            array('Guru / Staf', $jmlPegawai),
        );
        $catatan = 'Satu pengunjung dihitung sekali per hari (scan kartu di meja pintu masuk).';
    }

    if ($jenis === 'populer') {
        $subjudul = 'Peringkat Berdasarkan Jumlah Peminjaman';
        $stmt = mysqli_prepare($koneksi,
            "SELECT pb.judul, pb.penulis, pb.kategori, COUNT(pp.id) AS jml
             FROM perpus_pinjam pp
             JOIN perpus_eksemplar pe ON pe.id = pp.eksemplar_id
             JOIN perpus_buku pb ON pb.id = pe.buku_id
             WHERE pp.tgl_pinjam BETWEEN ? AND ?
             GROUP BY pb.id ORDER BY jml DESC, pb.judul ASC");
        mysqli_stmt_bind_param($stmt, 'ss', $dari, $sampai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);

        $kolom = array(
            array('judul' => 'Peringkat','lebar' => 10, 'align' => 'C'),
            array('judul' => 'Judul Buku','lebar' => 34, 'align' => 'L'),
            array('judul' => 'Penulis',  'lebar' => 22, 'align' => 'L'),
            array('judul' => 'Kategori', 'lebar' => 15, 'align' => 'C'),
            array('judul' => 'Jumlah Dipinjam','lebar' => 14, 'align' => 'C'),
        );
        $no = 0; $totTransaksi = 0;
        while ($r = mysqli_fetch_assoc($res)) {
            $no++;
            $totTransaksi += (int) $r['jml'];
            $baris[] = array($no, $r['judul'], $r['penulis'],
                             ($r['kategori'] !== null ? $r['kategori'] : '-'), (int) $r['jml']);
        }
        $ringkasan = array(
            array('Jumlah Judul Dipinjam', $no),
            array('Total Transaksi Peminjaman', $totTransaksi),
        );
        $catatan = 'Data dipakai sebagai dasar pengadaan koleksi unggulan & kegiatan literasi.';
        $namaFile = 'laporan_buku_populer';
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
        'aplikasi'  => 'Aplikasi Perpustakaan',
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
$subjudul = 'Cetak laporan Perpustakaan dalam format PDF, Word, atau Excel dengan kop sekolah &amp; tanda tangan otomatis';
require_once '_header.php';

$qsFilter = 'dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai)
          . '&status=' . urlencode($status_pinjam);
?>

<!-- ---------- Filter ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="filter" class="w-5 h-5 text-amber-600"></i> Filter Laporan
    </h2>
    <?php tombol_laporan_format('laporan.php?jenis=sirkulasi&' . $qsFilter, 'Cepat: Sirkulasi'); ?>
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
      <label class="text-[10px] uppercase tracking-wider text-slate-400 font-extrabold block mb-1">Status Sirkulasi</label>
      <select name="status" class="inp !h-10 !text-xs w-full">
        <option value="">Dipinjam & Kembali</option>
        <option value="Dipinjam" <?php echo ($status_pinjam === 'Dipinjam') ? 'selected' : ''; ?>>Dipinjam</option>
        <option value="Kembali" <?php echo ($status_pinjam === 'Kembali') ? 'selected' : ''; ?>>Kembali</option>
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
        $petaTile = array('violet' => 'bg-violet-500/10 border-violet-400/25 text-violet-600',
                          'sky' => 'bg-sky-500/10 border-sky-400/25 text-sky-600',
                          'indigo' => 'bg-indigo-500/10 border-indigo-400/25 text-indigo-600',
                          'emerald' => 'bg-emerald-500/10 border-emerald-400/25 text-emerald-600',
                          'amber' => 'bg-amber-500/10 border-amber-400/25 text-amber-600');
        echo isset($petaTile[$j['tile']]) ? $petaTile[$j['tile']] : $petaTile['violet'];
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

<!-- ---------- Info ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mt-5 flex items-start gap-3 border border-amber-200/70 bg-amber-50/60">
  <span class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="printer" class="w-4.5 h-4.5 text-amber-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    Laporan sirkulasi memuat denda otomatis; laporan buku populer membantu keputusan pengadaan koleksi.
    Semua berkas memakai <b>layout seragam</b> PDF/Word/Excel dengan kop sekolah dari menu Identitas Sekolah.
  </div>
</div>

<script src="../assets/tabel.js"></script>
<?php require_once '_footer.php'; ?>
