<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/surat_panggilan.php
 * SURAT PANGGILAN ORANG TUA/WALI:
 *   - Cari siswa (GET q) -> tombol "Buat Surat Panggilan"
 *   - Modal: tanggal panggilan (default besok) + alasan (template
 *     terisi otomatis dari poin kedisiplinan siswa)
 *   - Nomor surat otomatis: B-{urut3}/BK/{ROMAWI bulan}/{tahun}
 *     (urut = COUNT surat tahun berjalan + 1)
 *   - Mode cetak (GET cetak=ID): halaman A4 siap print (kop, nomor,
 *     isi alasan + poin, jadwal hadir, ttd Guru BK)
 *   - Riwayat surat di bawah dengan cetak ulang
 * ============================================================ */
require_once '_init.php';

/* ---------- Gerbang peran: khusus Guru BK ---------- */
if (!boleh(array('admin', 'bk'))) {
    flash_err('Khusus Guru BK.');
    header('Location: dashboard.php');
    exit;
}

$besok   = date('Y-m-d', strtotime('+1 day'));
$romawi  = array(1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
                 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII');

/* ============================================================
 * MODE CETAK (GET cetak=ID) - halaman A4 mandiri, lalu berhenti
 * ============================================================ */
if (isset($_GET['cetak'])) {
    $cetak_id = (int) $_GET['cetak'];
    $stmt = mysqli_prepare($koneksi,
        "SELECT sp.id, sp.nomor, sp.tanggal, sp.alasan, sp.poin_total, sp.created_at,
                u.nama, u.identitas, kl.nama AS kelas_nama
         FROM bkuks_surat_panggilan sp
         JOIN users u ON u.id = sp.user_id
         LEFT JOIN kelas kl ON kl.id = u.kelas_id
         WHERE sp.id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $cetak_id);
    mysqli_stmt_execute($stmt);
    $surat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

    if (!$surat) {
        flash_err('Surat panggilan tidak ditemukan.');
        header('Location: surat_panggilan.php');
        exit;
    }

    $identSurat   = identitas_sekolah();
    $nama_sekolah = $identSurat['nama_sekolah'];
    $alamatS      = $identSurat['sekolah_alamat'];
    $teleponS     = $identSurat['sekolah_telepon'];
    $logoS        = $identSurat['sekolah_logo'];
    $kelas_surat  = ($surat['kelas_nama'] !== null && $surat['kelas_nama'] !== '') ? $surat['kelas_nama'] : '-';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Cetak <?php echo e($surat['nomor']); ?> - <?php echo htmlspecialchars($APP['nama']); ?></title>
<style>
  @page { size: A4; margin: 2cm; }
  * { box-sizing: border-box; }
  body { font-family: Georgia, 'Times New Roman', serif; background: #eef2f7; margin: 0; padding: 24px 12px; color: #111827; }
  .kertas { max-width: 17cm; margin: 0 auto; background: #fff; padding: 2.2cm 2.4cm; box-shadow: 0 18px 50px -20px rgba(15,23,42,.35); }
  .garis-kop  { border: none; border-top: 3px solid #111827; margin: 8px 0 0; }
  .garis-kop2 { border: none; border-top: 1px solid #111827; margin: 2px 0 20px; }
  .btn-bar { display: flex; gap: 8px; max-width: 17cm; margin: 0 auto 14px; justify-content: flex-end; }
  .btn { padding: 9px 18px; border-radius: 10px; font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; font-weight: 800; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #334155; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
  .btn-utama { background: #e11d48; border-color: #e11d48; color: #fff; }
  .btn:hover { filter: brightness(.97); }
  @media print {
    body { background: #fff; padding: 0; }
    .kertas { box-shadow: none; max-width: none; padding: 0; }
    .btn-bar { display: none !important; }
  }
</style>
</head>
<body>

  <div class="btn-bar no-print">
    <a class="btn" href="surat_panggilan.php">&larr; Kembali</a>
    <button type="button" class="btn btn-utama" onclick="window.print()">Cetak Surat</button>
  </div>

  <div class="kertas">
    <!-- KOP SURAT -->
    <div style="text-align:center">
      <?php if ($logoS !== ''): ?><img src="<?php echo e($logoS); ?>" alt="Logo" style="width:64px;height:64px;object-fit:contain;margin-bottom:4px"><?php endif; ?>
      <div style="font-size:20pt;font-weight:700;letter-spacing:1px;text-transform:uppercase"><?php echo e($nama_sekolah); ?></div>
      <div style="font-size:12pt;font-weight:700;letter-spacing:4px;margin-top:4px">RUANG BIMBINGAN &amp; KONSELING</div>
      <?php if ($alamatS !== '' || $teleponS !== ''): ?>
      <div style="font-size:9.5pt;margin-top:4px;color:#374151"><?php echo e($alamatS); ?><?php echo ($teleponS !== '' && $alamatS !== '') ? ' &bull; ' : ''; ?><?php echo ($teleponS !== '') ? 'Telp. ' . e($teleponS) : ''; ?></div>
      <?php endif; ?>
    </div>
    <hr class="garis-kop">
    <hr class="garis-kop2">

    <!-- NOMOR & TANGGAL -->
    <table style="width:100%;font-size:11pt;border-collapse:collapse">
      <tr>
        <td style="width:100px;padding:2px 0">Nomor</td><td style="width:14px">:</td>
        <td><b><?php echo e($surat['nomor']); ?></b></td>
        <td style="width:110px">Tanggal Surat</td><td style="width:14px">:</td>
        <td><?php echo e(tgl_id($surat['created_at'], false)); ?></td>
      </tr>
    </table>

    <!-- JUDUL -->
    <h2 style="text-align:center;font-size:14pt;text-decoration:underline;margin:28px 0 26px;letter-spacing:1px">SURAT PANGGILAN ORANG TUA/WALI</h2>

    <!-- ISI -->
    <div style="font-size:11.5pt;line-height:1.75">
      <p style="margin:0">Yth. Bapak/Ibu Orang Tua/Wali dari</p>
      <p style="margin:0"><b><?php echo e($surat['nama']); ?></b><?php echo ($kelas_surat !== '-') ? ' &mdash; Kelas ' . e($kelas_surat) : ''; ?></p>
      <p style="margin:0 0 18px">di&nbsp;&nbsp;Tempat</p>

      <p style="margin:0 0 12px;text-align:justify">Dengan hormat,</p>
      <p style="margin:0 0 12px;text-align:justify"><?php echo nl2br(e($surat['alasan'])); ?></p>
      <p style="margin:0 0 12px;text-align:justify">
        Sebagai data pendamping, akumulasi poin kedisiplinan Ananda saat ini tercatat
        <b><?php echo e($surat['poin_total']); ?> poin</b>.
      </p>
      <p style="margin:0 0 12px;text-align:justify">
        Sehubungan dengan hal tersebut, kami mengharapkan kehadiran Bapak/Ibu di Ruang Bimbingan &amp; Konseling pada:
      </p>
      <p style="margin:0 0 14px;text-align:center">
        <b>Hari/Tanggal&nbsp;&nbsp;: <?php echo e(tgl_id($surat['tanggal'])); ?></b>
      </p>
      <p style="margin:0;text-align:justify">
        Demikian surat panggilan ini kami sampaikan. Atas perhatian dan kehadiran Bapak/Ibu, kami ucapkan terima kasih.
      </p>
    </div>

    <!-- TANDA TANGAN -->
    <div style="margin-top:36px;width:280px;margin-left:auto;text-align:center;font-size:11.5pt;line-height:1.6">
      <p style="margin:0">Hormat kami,</p>
      <p style="margin:0">Guru BK</p>
      <p style="margin:54px 0 0"><u><b><?php echo e($admin_nama); ?></b></u></p>
    </div>
  </div>

</body>
</html>
    <?php
    exit;
}

/* ============================================================
 * PROSES POST: BUAT SURAT PANGGILAN
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && $_POST['aksi'] === 'buat_surat') {
    $user_id = isset($_POST['user_id']) ? (int) $_POST['user_id']   : 0;
    $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
    $alasan  = isset($_POST['alasan'])  ? trim((string) $_POST['alasan'])  : '';
    $q_back  = isset($_POST['q'])       ? trim((string) $_POST['q'])       : '';

    $stmtU = mysqli_prepare($koneksi,
        "SELECT nama, poin_pelanggaran FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
    mysqli_stmt_bind_param($stmtU, 'i', $user_id);
    mysqli_stmt_execute($stmtU);
    $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtU));

    if (!$siswa) {
        flash_err('Siswa tidak ditemukan.');
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false) {
        flash_err('Tanggal panggilan tidak valid.');
    } elseif ($alasan === '') {
        flash_err('Alasan panggilan wajib diisi.');
    } else {
        /* Nomor surat otomatis: urut surat tahun berjalan + 1 */
        $resN = mysqli_query($koneksi,
            "SELECT COUNT(*) FROM bkuks_surat_panggilan WHERE YEAR(created_at) = YEAR(CURDATE())");
        $urut  = ($resN && ($rowN = mysqli_fetch_row($resN))) ? ((int) $rowN[0] + 1) : 1;
        $nomor = 'B-' . str_pad((string) $urut, 3, '0', STR_PAD_LEFT) . '/BK/' .
                 $romawi[(int) date('n')] . '/' . date('Y');

        $ins = mysqli_prepare($koneksi,
            "INSERT INTO bkuks_surat_panggilan (nomor, user_id, tanggal, alasan, poin_total, admin_id)
             VALUES (?, ?, ?, ?, ?, ?)");
        $poin_total = (int) $siswa['poin_pelanggaran'];
        mysqli_stmt_bind_param($ins, 'sissii', $nomor, $user_id, $tanggal, $alasan, $poin_total, $admin_id);
        if (mysqli_stmt_execute($ins)) {
            $id_baru = (int) mysqli_insert_id($koneksi);
            flash_ok('Surat panggilan <b>' . htmlspecialchars($nomor) . '</b> untuk <b>' . htmlspecialchars($siswa['nama']) . '</b> berhasil dibuat.');
            header('Location: surat_panggilan.php?cetak=' . $id_baru);
            exit;
        }
        flash_err('Gagal menyimpan surat panggilan.');
    }

    header('Location: surat_panggilan.php' . ($q_back !== '' ? '?q=' . urlencode($q_back) : ''));
    exit;
}

/* ============================================================
 * DATA: HASIL PENCARIAN SISWA (GET q)
 * ============================================================ */
$q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';

$sqlS = "SELECT u.id, u.nama, u.identitas, u.kode_kartu, u.poin_pelanggaran,
                kl.nama AS kelas_nama
         FROM users u
         LEFT JOIN kelas kl ON kl.id = u.kelas_id
         WHERE u.jenis = 'Siswa' AND u.status_aktif = 'aktif'";
$paramsS = array();
$typesS  = '';
if ($q !== '') {
    $sqlS .= " AND (u.nama LIKE ? OR u.identitas LIKE ? OR u.kode_kartu LIKE ?)";
    $like   = '%' . $q . '%';
    $typesS = 'sss';
    $paramsS = array($like, $like, $like);
}
$sqlS .= " ORDER BY u.poin_pelanggaran ASC, u.nama ASC LIMIT 50";

$stmt = mysqli_prepare($koneksi, $sqlS);
if ($stmt && count($paramsS) > 0) {
    $refs = array($stmt, $typesS);
    foreach ($paramsS as $kunci => $nilai) { $refs[] = &$paramsS[$kunci]; }
    call_user_func_array('mysqli_stmt_bind_param', $refs);
}
if ($stmt) { mysqli_stmt_execute($stmt); $res = mysqli_stmt_get_result($stmt); } else { $res = false; }

$hasil_siswa = array();
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $hasil_siswa[] = $row; } }

/* ---------- Riwayat surat panggilan ---------- */
$riwayat = array();
$res = mysqli_query($koneksi,
    "SELECT sp.id, sp.nomor, sp.tanggal, sp.poin_total, sp.created_at,
            u.nama, kl.nama AS kelas_nama
     FROM bkuks_surat_panggilan sp
     JOIN users u ON u.id = sp.user_id
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     ORDER BY sp.id DESC
     LIMIT 200");
if ($res) { while ($row = mysqli_fetch_assoc($res)) { $riwayat[] = $row; } }

$aktif    = 'suratpanggilan';
$judul    = 'Surat Panggilan Orang Tua';
$subjudul = 'Surat panggilan orang tua/wali dengan nomor otomatis & cetak A4';
require '_header.php';
?>

<!-- ================= CARI SISWA ================= -->
<div class="glass rounded-2xl p-5 mb-5">
  <form method="GET" action="surat_panggilan.php" class="flex flex-wrap gap-2 items-center" autocomplete="off">
    <div class="relative flex-1 min-w-[220px]">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input type="text" name="q" value="<?php echo e($q); ?>" placeholder="Cari siswa: nama / NISN / kode kartu lalu Enter"
             class="w-full h-11 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs font-semibold placeholder-slate-400 focus:border-amber-400/60 transition-all">
    </div>
    <button type="submit" class="h-11 px-5 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
      <i data-lucide="search" class="w-4 h-4 text-white"></i> Cari Siswa
    </button>
    <?php if ($q !== ''): ?>
    <a href="surat_panggilan.php" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700 flex items-center gap-1.5">
      <i data-lucide="x" class="w-3.5 h-3.5"></i> Reset
    </a>
    <?php endif; ?>
  </form>
</div>

<!-- ================= HASIL PENCARIAN ================= -->
<div class="glass rounded-2xl p-5 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="users" class="w-4 h-4 text-amber-500"></i> Daftar Siswa
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($hasil_siswa); ?> siswa</span>
      <?php if ($q !== ''): ?>
      <span class="badge border-amber-300 text-amber-600 bg-amber-50">kata kunci: "<?php echo e($q); ?>"</span>
      <?php endif; ?>
    </h2>
    <p class="text-[10px] text-slate-400 font-semibold">Diurutkan dari poin pelanggaran terbesar (paling perlu ditindak)</p>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[680px]" id="tabel-siswa">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Poin Pelanggaran</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($hasil_siswa) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Tidak ada siswa yang cocok. Coba kata kunci lain.</td></tr>
        <?php endif; ?>
        <?php foreach ($hasil_siswa as $h): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-800 text-xs">
            <?php echo e($h['nama']); ?>
            <span class="block text-[10px] text-slate-400 font-semibold font-mono"><?php echo e($h['identitas'] !== null && $h['identitas'] !== '' ? $h['identitas'] : $h['kode_kartu']); ?></span>
          </td>
          <td class="px-3 py-3 text-slate-600 text-xs font-semibold"><?php echo e($h['kelas_nama'] !== null && $h['kelas_nama'] !== '' ? $h['kelas_nama'] : '-'); ?></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($h['poin_pelanggaran']); ?>">
            <span class="text-xs font-extrabold text-rose-600"><?php echo e($h['poin_pelanggaran']); ?></span>
          </td>
          <td class="px-3 py-3">
            <div class="flex justify-end">
              <button type="button" title="Buat Surat Panggilan"
                      onclick='bukaSurat(<?php echo json_encode(array("id" => (int) $h["id"], "nama" => $h["nama"], "kelas" => ($h["kelas_nama"] !== null ? $h["kelas_nama"] : ""), "poin" => (int) $h["poin_pelanggaran"]), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                      class="h-8 px-3 rounded-lg bg-amber-500/10 border border-amber-400/30 text-amber-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-amber-500/25 transition">
                <i data-lucide="file-text" class="w-3.5 h-3.5"></i> Buat Surat Panggilan
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= RIWAYAT SURAT ================= -->
<div class="glass rounded-2xl p-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold text-sm flex items-center gap-2">
      <i data-lucide="archive" class="w-4 h-4 text-violet-500"></i> Riwayat Surat Panggilan
      <span class="badge border-violet-300 text-violet-600 bg-violet-50"><?php echo count($riwayat); ?> surat</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-riwayat" type="text" placeholder="Cari nomor / nama siswa..."
             class="w-48 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-violet-400/60 transition-all">
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[640px]" id="tabel-riwayat">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Nomor Surat</th>
          <th class="px-3 py-3 font-extrabold">Tanggal Surat</th>
          <th class="px-3 py-3 font-extrabold">Nama Siswa</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($riwayat) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Belum ada surat panggilan yang dibuat.</td></tr>
        <?php endif; ?>
        <?php foreach ($riwayat as $r): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-extrabold text-slate-700 text-xs font-mono"><?php echo e($r['nomor']); ?></td>
          <td class="px-3 py-3 whitespace-nowrap font-bold text-slate-600 text-xs" data-nilai="<?php echo e(tgl_id($r['created_at'], false)); ?>"><?php echo e(tgl_id($r['created_at'], false)); ?></td>
          <td class="px-3 py-3 font-bold text-slate-800 text-xs">
            <?php echo e($r['nama']); ?>
            <span class="block text-[10px] text-slate-400 font-semibold"><?php echo e($r['kelas_nama'] !== null && $r['kelas_nama'] !== '' ? $r['kelas_nama'] : '-'); ?></span>
          </td>
          <td class="px-3 py-3">
            <div class="flex justify-end">
              <a href="surat_panggilan.php?cetak=<?php echo (int) $r['id']; ?>" title="Cetak ulang surat"
                 class="h-8 px-3 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 text-[11px] font-extrabold flex items-center gap-1.5 hover:bg-sky-500/25 transition">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak Ulang
              </a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL BUAT SURAT ================= -->
<div id="modal-surat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-surat')">
  <div class="modal-kartu" style="max-width:560px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="file-text" class="w-4 h-4 text-amber-600"></i> Buat Surat Panggilan Orang Tua
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-surat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="surat_panggilan.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="buat_surat">
        <input type="hidden" name="q" value="<?php echo e($q); ?>">
        <input type="hidden" name="user_id" id="sp-user-id">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-amber-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="sp-siswa-nama">-</p>
        </div>

        <div>
          <label class="lbl">Tanggal Panggilan *</label>
          <input type="date" name="tanggal" id="sp-tanggal" required min="<?php echo e($besok); ?>" value="<?php echo e($besok); ?>" class="inp">
          <p class="text-[10px] text-slate-400 mt-1">Default besok - sesuaikan bila jadwalnya berbeda.</p>
        </div>

        <div>
          <label class="lbl">Alasan Panggilan *</label>
          <textarea name="alasan" id="sp-alasan" rows="5" required class="inp resize-y" placeholder="Alasan panggilan orang tua/wali..."></textarea>
          <p class="text-[10px] text-slate-400 mt-1">Template terisi otomatis dari poin kedisiplinan siswa - silakan sunting.</p>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-surat')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="file-check-2" class="w-4 h-4 text-white"></i> Buat &amp; Cetak Surat
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-siswa',
  kolomNoSort: [3],
  perHalaman: [10, 25, 50, 0],
  awal: 10
});
initTabel({
  tabel: '#tabel-riwayat',
  cari: '#cari-riwayat',
  kolomNoSort: [3],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* Buka modal surat dengan template alasan dari poin siswa */
function bukaSurat(data) {
  document.getElementById('sp-user-id').value    = data.id;
  document.getElementById('sp-siswa-nama').textContent = data.nama + (data.kelas ? ' - ' + data.kelas : '');
  document.getElementById('sp-tanggal').value    = '<?php echo e($besok); ?>';
  document.getElementById('sp-alasan').value     =
    'Berdasarkan akumulasi poin kedisiplinan sebesar ' + data.poin + ', kami mengundang Bapak/Ibu untuk hadir ke ruang BK pada tanggal panggilan di bawah guna membahas pembinaan dan tindak lanjut pendidikan Ananda ' + data.nama + '.';
  bukaModal('modal-surat');
}
</script>

<?php require '_footer.php'; ?>
