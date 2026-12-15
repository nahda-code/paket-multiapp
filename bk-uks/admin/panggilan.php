<?php
/* ============================================================
 * PORTAL SEKOLAH - APLIKASI 5 (BK-UKS) - admin/panggilan.php
 * KEPUTUSAN PEMANGGILAN ORANG TUA  (peran: admin, bk)
 * ------------------------------------------------------------
 * Alur (permintaan alur poin kedisiplinan):
 *   1. Siswa mencapai ambang poin -> masuk ANTREAN BK
 *      (counseling_flag=1; WA otomatis ke BK/siswa/orang tua
 *       dikirim dari aplikasi Presensi, hanya pemberitahuan).
 *   2. Guru BK melakukan konseling (menu Sesi Konseling).
 *   3. SETELAH konseling, HAK KEPUTUSAN di Guru BK di halaman ini:
 *        [Panggil Orang Tua]      -> buat Surat Panggilan resmi
 *                                    (nomor otomatis) + kirim WA
 *                                    undangan ke orang tua +
 *                                    tersedia unduh WORD (.doc)
 *        [Pembinaan Tanpa Panggilan] -> catat keputusan, tanpa surat
 *   4. Keputusan menonaktifkan antrean (counseling_flag=0) dan
 *      dicatat di bkuks_keputusan (jejak: poin, keputusan,
 *      konselor, waktu, catatan).
 * ============================================================ */
require_once '_init.php';

if (!boleh(array('admin', 'bk'))) {
    flash_err('Keputusan pemanggilan hanya milik peran <b>Guru BK</b>.');
    header('Location: dashboard.php');
    exit;
}

$romawi = array(1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
                7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII');

/* ============================================================
 * AKSI POST
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi    = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $user_id = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);

    /* Data siswa + poin */
    $stmt = mysqli_prepare($koneksi,
        "SELECT nama, poin_pelanggaran, counseling_flag FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$siswa) {
        flash_err('Siswa tidak ditemukan.');
        header('Location: panggilan.php'); exit;
    }

    /* ---------- Keputusan: PEMANGGILAN ORANG TUA ---------- */
    if ($aksi === 'panggil') {
        $tanggal = isset($_POST['tanggal']) ? trim((string) $_POST['tanggal']) : '';
        $alasan  = isset($_POST['alasan'])  ? trim((string) $_POST['alasan'])  : '';

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || strtotime($tanggal) === false) {
            flash_err('Tanggal panggilan tidak valid.');
            header('Location: panggilan.php'); exit;
        }
        if ($alasan === '') {
            flash_err('Alasan/isu konseling wajib diisi.');
            header('Location: panggilan.php'); exit;
        }

        /* Nomor surat otomatis (format sama dengan Surat Panggilan) */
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
        mysqli_stmt_execute($ins);
        $surat_id = (int) mysqli_insert_id($koneksi);

        /* Catat keputusan */
        $insK = mysqli_prepare($koneksi,
            "INSERT INTO bkuks_keputusan (user_id, poin_total, keputusan, catatan, konselor_id, surat_id)
             VALUES (?, ?, 'panggil', ?, ?, ?)");
        mysqli_stmt_bind_param($insK, 'iisii', $user_id, $poin_total, $alasan, $admin_id, $surat_id);
        mysqli_stmt_execute($insK);
        mysqli_stmt_close($insK);

        /* Keluarkan dari antrean BK */
        mysqli_query($koneksi, "UPDATE users SET counseling_flag = 0 WHERE id = " . $user_id);

        /* ---------- WA undangan resmi ke orang tua ---------- */
        $tanggal_indo = tgl_id($tanggal);
        $nama_wali = null;
        $no_ortu   = wa_orangtua_siswa($user_id, $nama_wali);
        $wa_info   = 'WA undangan tidak terkirim (nomor orang tua tidak tersedia).';

        if ($no_ortu !== '') {
            $pesan = "UNDANGAN KEDATANGAN KE SEKOLAH\n\n"
                . "Assalamualaikum, Bapak/Ibu.\n\n"
                . "Berdasarkan hasil pembinaan Guru BK, kami mengundang Bapak/Ibu (orang tua/wali dari "
                . $siswa['nama'] . ") untuk hadir ke sekolah:\n\n"
                . "Hari/Tanggal : " . $tanggal_indo . "\n"
                . "Tempat       : Ruang Bimbingan & Konseling\n"
                . "No. Surat    : " . $nomor . "\n\n"
                . "Agenda : pembahasan hasil konseling dan tindak lanjut kedisiplinan ananda.\n\n"
                . "Surat undangan resmi berformat Word sudah dapat diunduh dari aplikasi BK oleh Guru BK "
                . "dan disampaikan kepada Bapak/Ibu.\n\n"
                . "Mohon perkenan hadir tepat waktu. Terima kasih.\n\n"
                . "-- " . $APP['nama'] . " Portal Sekolah";
            $ok = kirim_wa_log('bk-uks', 'WA Undangan Orang Tua', ($nama_wali !== null ? $nama_wali : 'Orang Tua'), $no_ortu, $pesan);
            $wa_info = $ok
                ? 'WA undangan terkirim ke <b>orang tua/wali</b> (' . e($no_ortu) . ').'
                : 'WA undangan <b>GAGAL</b> terkirim (cek Pengaturan & WA). Surat resmi tetap tersedia.';
        }

        flash_ok('Keputusan <b>Pemanggilan Orang Tua</b> tercatat. Surat <b>' . e($nomor) . '</b> dibuat. ' . $wa_info);
        header('Location: cetak_surat_word.php?id=' . $surat_id);
        exit;
    }

    /* ---------- Keputusan: PEMBINAAN TANPA PANGGILAN ---------- */
    if ($aksi === 'dibina') {
        $catatan = isset($_POST['catatan']) ? trim((string) $_POST['catatan']) : '';

        $insK = mysqli_prepare($koneksi,
            "INSERT INTO bkuks_keputusan (user_id, poin_total, keputusan, catatan, konselor_id, surat_id)
             VALUES (?, ?, 'dibina', ?, ?, NULL)");
        $poin_total = (int) $siswa['poin_pelanggaran'];
        mysqli_stmt_bind_param($insK, 'iisi', $user_id, $poin_total, $catatan, $admin_id);
        mysqli_stmt_execute($insK);
        mysqli_stmt_close($insK);

        mysqli_query($koneksi, "UPDATE users SET counseling_flag = 0 WHERE id = " . $user_id);

        /* WA konfirmasi ringan ke orang tua (opsional, bukan undangan) */
        $nama_wali = null;
        $no_ortu   = wa_orangtua_siswa($user_id, $nama_wali);
        $wa_info   = '';
        if ($no_ortu !== '') {
            $pesan = "Informasi Pembinaan\n\n"
                . "Assalamualaikum, Bapak/Ibu.\n\n"
                . "Pembinaan ananda " . $siswa['nama'] . " oleh Guru BK telah dilaksanakan. "
                . "Saat ini kedatangan orang tua TIDAK diperlukan. Sekolah akan menginformasikan kembali "
                . "bila terjadi perkembangan yang memerlukan kerja sama Bapak/Ibu.\n\n"
                . "Terima kasih atas dukungan Bapak/Ibu.\n\n"
                . "-- " . $APP['nama'] . " Portal Sekolah";
            kirim_wa_log('bk-uks', 'WA Info Pembinaan', ($nama_wali !== null ? $nama_wali : 'Orang Tua'), $no_ortu, $pesan);
            $wa_info = ' WA info pembinaan dikirim ke orang tua.';
        }

        flash_ok('Keputusan <b>Pembinaan Tanpa Panggilan</b> tercatat untuk <b>' . e($siswa['nama']) . '</b>.' . $wa_info);
        header('Location: panggilan.php'); exit;
    }

    header('Location: panggilan.php'); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
/* 1. Antrean aktif: counseling_flag=1 (belum diputuskan) */
$antrean = array();
$res = mysqli_query($koneksi,
    "SELECT u.id, u.nama, u.identitas, u.poin_pelanggaran, u.poin_prestasi,
            kl.nama AS kelas_nama, kl.wali_id,
            (SELECT MAX(kirim_pada) FROM presensi_poin_wa pw WHERE pw.user_id = u.id) AS wa_terakhir,
            (SELECT COUNT(*) FROM bkuks_sesi s WHERE s.user_id = u.id) AS jml_sesi
     FROM users u
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     WHERE u.jenis = 'Siswa' AND u.counseling_flag = 1 AND u.status_aktif = 'aktif'
     ORDER BY u.poin_pelanggaran ASC, u.nama ASC");
while ($r = mysqli_fetch_assoc($res)) { $antrean[] = $r; }

/* 1b. Guru Wali pendamping tiap siswa antrean (mitra pembinaan
       yang juga menerima notifikasi WA seperti wali kelas) */
$guru_wali_map = array();
if (count($antrean) > 0) {
    $qT = mysqli_query($koneksi, "SHOW TABLES LIKE 'guru_wali_siswa'");
    if ($qT && mysqli_num_rows($qT) > 0) {
        $idsA = '';
        foreach ($antrean as $s) { $idsA .= ($idsA === '' ? '' : ',') . (int) $s['id']; }
        $resG = mysqli_query($koneksi,
            "SELECT gw.user_id, a.nama
             FROM guru_wali_siswa gw
             JOIN admins a ON a.id = gw.guru_id
             WHERE gw.user_id IN (" . $idsA . ")
             ORDER BY a.nama ASC");
        while ($rG = mysqli_fetch_assoc($resG)) { $guru_wali_map[(int) $rG['user_id']][] = $rG['nama']; }
    }
}

/* 2. Riwayat keputusan */
$riwayat = array();
$res = mysqli_query($koneksi,
    "SELECT bk.id, bk.keputusan, bk.poin_total, bk.catatan, bk.created_at,
            u.nama, kl.nama AS kelas_nama,
            a.nama AS konselor, sp.id AS surat_id, sp.nomor AS surat_nomor
     FROM bkuks_keputusan bk
     JOIN users u ON u.id = bk.user_id
     LEFT JOIN kelas kl ON kl.id = u.kelas_id
     LEFT JOIN admins a ON a.id = bk.konselor_id
     LEFT JOIN bkuks_surat_panggilan sp ON sp.id = bk.surat_id
     ORDER BY bk.id DESC
     LIMIT 100");
while ($r = mysqli_fetch_assoc($res)) { $riwayat[] = $r; }

$besok = date('Y-m-d', strtotime('+1 day'));

$aktif    = 'panggilan';
$judul    = 'Keputusan & Panggilan Orang Tua';
$subjudul = 'Hak keputusan Guru BK setelah konseling: panggil orang tua (surat + WA) atau pembinaan saja';
require '_header.php';
?>

<!-- ---------- Alur info ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 flex items-start gap-3 border border-amber-200/70 bg-amber-50/60">
  <span class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-400/25 flex items-center justify-center shrink-0">
    <i data-lucide="info" class="w-4.5 h-4.5 text-amber-600"></i>
  </span>
  <div class="text-[12px] text-slate-600 leading-relaxed">
    <b class="text-slate-800">Alur:</b> poin siswa melewati ambang &rarr; WA otomatis (BK + siswa + orang tua, hanya
    <b>pemberitahuan</b>) &rarr; konseling oleh BK &rarr; <b>di halaman inilah</b> Guru BK memutuskan
    <b>[Panggil Orang Tua]</b> (membuat Surat Panggilan resmi + WA undangan + unduh Word) atau
    <b>[Pembinaan Tanpa Panggilan]</b>.
  </div>
</div>

<!-- ---------- ANTREAN MENUNGGU KEPUTUSAN ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6 mb-5">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="phone-call" class="w-5 h-5 text-rose-600"></i> Antrean Menunggu Keputusan BK
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($antrean); ?> siswa</span>
    </h2>
    <a href="bk_antrean.php" class="text-[11px] font-bold text-rose-600 hover:text-rose-700 inline-flex items-center gap-1">
      <i data-lucide="shield-alert" class="w-3.5 h-3.5"></i> Buka Antrean Early Warning
    </a>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[900px]" id="tabel-antrean">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Kelas</th>
          <th class="px-3 py-3 font-extrabold">Poin</th>
          <th class="px-3 py-3 font-extrabold">Konseling</th>
          <th class="px-3 py-3 font-extrabold">WA Terakhir</th>
          <th class="px-3 py-3 font-extrabold text-right">Keputusan BK</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($antrean) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Tidak ada siswa yang menunggu keputusan. Antrean terisi otomatis ketika poin siswa mencapai ambang BK.</td></tr>
        <?php endif; ?>
        <?php foreach ($antrean as $a): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition"
            data-id="<?php echo (int) $a['id']; ?>"
            data-nama="<?php echo e($a['nama']); ?>"
            data-kelas="<?php echo e(($a['kelas_nama'] !== null && $a['kelas_nama'] !== '') ? $a['kelas_nama'] : '-'); ?>"
            data-poin="<?php echo (int) $a['poin_pelanggaran']; ?>"
            data-gw="<?php echo e(isset($guru_wali_map[(int) $a['id']]) ? implode(', ', $guru_wali_map[(int) $a['id']]) : ''); ?>">
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($a['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold font-mono"><?php echo e((string) $a['identitas']); ?></p>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600" data-nilai="<?php echo e(($a['kelas_nama'] !== null && $a['kelas_nama'] !== '') ? $a['kelas_nama'] : '-'); ?>"><?php echo e(($a['kelas_nama'] !== null && $a['kelas_nama'] !== '') ? $a['kelas_nama'] : '-'); ?>
            <?php if (isset($guru_wali_map[(int) $a['id']])): ?>
            <span class="block text-[10px] text-cyan-700 font-bold mt-0.5">Guru Wali: <?php echo e(implode(', ', $guru_wali_map[(int) $a['id']])); ?></span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $a['poin_pelanggaran']; ?>">
            <span class="text-xs font-extrabold text-rose-600"><?php echo (int) $a['poin_pelanggaran']; ?></span>
            <span class="text-[10px] text-emerald-600 font-bold ml-1">+<?php echo (int) $a['poin_prestasi']; ?></span>
          </td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-600" data-nilai="<?php echo (int) $a['jml_sesi']; ?>">
            <?php echo ((int) $a['jml_sesi'] > 0) ? badge_pill($a['jml_sesi'] . ' sesi', 'emerald') : '<span class="text-amber-600 font-bold">belum ada</span>'; ?>
          </td>
          <td class="px-3 py-3 text-[11px] font-semibold text-slate-500" data-nilai="<?php echo e((string) $a['wa_terakhir']); ?>">
            <?php echo (($a['wa_terakhir'] !== null && $a['wa_terakhir'] !== '') ? e(format_tanggal($a['wa_terakhir'])) : '-'); ?>
          </td>
          <td class="px-3 py-3">
            <div class="flex justify-end gap-2">
              <button type="button" title="Panggil orang tua (buat surat + WA undangan)"
                      onclick="bukaPanggil(this.closest('tr'))"
                      class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-rose-500/25 transition">
                <i data-lucide="mail-warning" class="w-3.5 h-3.5"></i> Panggil Orang Tua
              </button>
              <button type="button" title="Catat pembinaan tanpa pemanggilan"
                      onclick="bukaDibina(this.closest('tr'))"
                      class="h-8 px-3 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-600 text-[11px] font-extrabold inline-flex items-center gap-1.5 hover:bg-emerald-500/25 transition">
                <i data-lucide="hand-heart" class="w-3.5 h-3.5"></i> Pembinaan Saja
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ---------- RIWAYAT KEPUTUSAN ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="list-checks" class="w-5 h-5 text-violet-600"></i> Riwayat Keputusan BK
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($riwayat); ?> keputusan</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-keputusan" type="text" placeholder="Cari siswa / konselor..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-violet-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[860px]" id="tabel-keputusan">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Waktu</th>
          <th class="px-3 py-3 font-extrabold">Siswa</th>
          <th class="px-3 py-3 font-extrabold">Poin</th>
          <th class="px-3 py-3 font-extrabold">Keputusan</th>
          <th class="px-3 py-3 font-extrabold">Catatan</th>
          <th class="px-3 py-3 font-extrabold">Konselor</th>
          <th class="px-3 py-3 font-extrabold text-right">Dokumen</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($riwayat) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Belum ada keputusan BK.</td></tr>
        <?php endif; ?>
        <?php foreach ($riwayat as $r): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($r['created_at']); ?>"><?php echo e(format_tanggal($r['created_at'])); ?></td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($r['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e(($r['kelas_nama'] !== null && $r['kelas_nama'] !== '') ? $r['kelas_nama'] : '-'); ?></p>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo (int) $r['poin_total']; ?>"><span class="text-xs font-extrabold text-rose-600"><?php echo (int) $r['poin_total']; ?></span></td>
          <td class="px-3 py-3" data-nilai="<?php echo e($r['keputusan']); ?>">
            <?php echo ($r['keputusan'] === 'panggil') ? badge_pill('Panggil Orang Tua', 'rose') : badge_pill('Pembinaan Saja', 'emerald'); ?>
          </td>
          <td class="px-3 py-3 text-[11.5px] text-slate-600 max-w-[240px] truncate" title="<?php echo e((string) $r['catatan']); ?>"><?php echo e((string) $r['catatan'] !== '' ? $r['catatan'] : '-'); ?></td>
          <td class="px-3 py-3 text-xs font-semibold text-slate-500"><?php echo e(($r['konselor'] !== null && $r['konselor'] !== '') ? $r['konselor'] : '-'); ?></td>
          <td class="px-3 py-3">
            <div class="flex justify-end gap-1.5">
              <?php if ($r['surat_id'] !== null && (int) $r['surat_id'] > 0): ?>
              <a href="cetak_surat_word.php?id=<?php echo (int) $r['surat_id']; ?>" title="Unduh Word (.doc)"
                 class="h-8 px-2.5 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 text-[10.5px] font-extrabold inline-flex items-center gap-1 hover:bg-sky-500/25 transition">
                <i data-lucide="file-down" class="w-3.5 h-3.5"></i> Word
              </a>
              <a href="surat_panggilan.php?cetak=<?php echo (int) $r['surat_id']; ?>" target="_blank" rel="noopener" title="Cetak surat"
                 class="h-8 px-2.5 rounded-lg bg-slate-500/10 border border-slate-400/30 text-slate-600 text-[10.5px] font-extrabold inline-flex items-center gap-1 hover:bg-slate-500/25 transition">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
              </a>
              <?php else: ?>
              <span class="text-[10px] text-slate-400 font-semibold">tanpa surat</span>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL PANGGIL ORANG TUA ================= -->
<div id="modal-panggil" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-panggil')">
  <div class="modal-kartu" style="max-width:560px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="mail-warning" class="w-4 h-4 text-rose-600"></i> Keputusan: Panggil Orang Tua
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-panggil')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="panggilan.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="panggil">
        <input type="hidden" name="user_id" id="pg-user-id">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-rose-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="pg-siswa-nama">-</p>
        </div>

        <div>
          <label class="lbl">Tanggal Kedatangan Orang Tua *</label>
          <input type="date" name="tanggal" id="pg-tanggal" required min="<?php echo e($besok); ?>" value="<?php echo e($besok); ?>" class="inp">
        </div>

        <div>
          <label class="lbl">Isu / Hasil Konseling (isi surat) *</label>
          <textarea name="alasan" id="pg-alasan" rows="5" required class="inp resize-y" placeholder="Ringkasan hasil konseling dan alasan pemanggilan orang tua..."></textarea>
          <p class="text-[10px] text-slate-400 mt-1">Template terisi otomatis dari poin siswa - silakan sunting. Teks ini menjadi isi Surat Panggilan resmi.</p>
        </div>

        <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-3.5 py-2.5 flex items-start gap-2">
          <i data-lucide="message-circle-more" class="w-4 h-4 text-sky-600 shrink-0 mt-0.5"></i>
          <p class="text-[10.5px] text-sky-800 font-semibold leading-relaxed">
            Setelah disimpan: Surat Panggilan resmi dibuat (nomor otomatis), <b>WA undangan dikirim ke orang tua</b>,
            siswa keluar dari antrean BK, dan surat dapat diunduh <b>Word (.doc)</b> untuk diedit (kop &amp; tanda tangan).
          </p>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-panggil')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="file-check-2" class="w-4 h-4 text-white"></i> Panggil &amp; Buat Surat
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ================= MODAL PEMBINAAN TANPA PANGGILAN ================= -->
<div id="modal-dibina" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-dibina')">
  <div class="modal-kartu" style="max-width:540px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="hand-heart" class="w-4 h-4 text-emerald-600"></i> Keputusan: Pembinaan Tanpa Panggilan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-dibina')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="panggilan.php">
      <div class="modal-isi space-y-3">
        <input type="hidden" name="aksi" value="dibina">
        <input type="hidden" name="user_id" id="db-user-id">

        <div class="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-3 flex items-center gap-2.5">
          <i data-lucide="user-round" class="w-4 h-4 text-emerald-600 shrink-0"></i>
          <p class="text-xs font-extrabold text-slate-700" id="db-siswa-nama">-</p>
        </div>

        <div>
          <label class="lbl">Catatan Hasil Pembinaan</label>
          <textarea name="catatan" id="db-catatan" rows="4" class="inp resize-y" placeholder="mis. siswa menyadari kesalahan, komitmen perbaikan, dipantau 2 minggu..."></textarea>
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-3.5 py-2.5 flex items-start gap-2">
          <i data-lucide="message-circle-more" class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5"></i>
          <p class="text-[10.5px] text-emerald-800 font-semibold leading-relaxed">
            Siswa keluar dari antrean BK. Orang tua <b>tidak dipanggil</b>; WA ringan berupa
            informasi pembinaan akan dikirim ke orang tua.
          </p>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-dibina')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="check-check" class="w-4 h-4 text-white"></i> Simpan Keputusan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-antrean',
  kolomNoSort: [5],
  perHalaman: [10, 25, 50, 0],
  awal: 10
});
initTabel({
  tabel: '#tabel-keputusan',
  cari: '#cari-keputusan',
  kolomNoSort: [6],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});

function bukaPanggil(tr) {
  if (!tr) { return; }
  var d = tr.dataset;
  var tambahanGw = (d.gw && d.gw !== '') ? ' &bull; Guru Wali: ' + d.gw : '';
  document.getElementById('pg-user-id').value    = d.id;
  document.getElementById('pg-siswa-nama').textContent = d.nama + (d.kelas && d.kelas !== '-' ? ' - ' + d.kelas : '') + ' (poin ' + d.poin + ')' + tambahanGw;
  document.getElementById('pg-tanggal').value    = '<?php echo e($besok); ?>';
  document.getElementById('pg-alasan').value     =
    'Berdasarkan hasil konseling Guru BK terhadap Ananda ' + d.nama + ' dengan akumulasi poin kedisiplinan sebesar ' + d.poin + ', kami mengundang Bapak/Ibu untuk hadir ke Ruang Bimbingan & Konseling guna membahas hasil pembinaan dan menyepakati tindak lanjut pendidikan Ananda.';
  bukaModal('modal-panggil');
  if (window.lucide) { lucide.createIcons(); }
}

function bukaDibina(tr) {
  if (!tr) { return; }
  var d = tr.dataset;
  var tambahanGw = (d.gw && d.gw !== '') ? ' &bull; Guru Wali: ' + d.gw : '';
  document.getElementById('db-user-id').value    = d.id;
  document.getElementById('db-siswa-nama').textContent = d.nama + (d.kelas && d.kelas !== '-' ? ' - ' + d.kelas : '') + ' (poin ' + d.poin + ')' + tambahanGw;
  document.getElementById('db-catatan').value    = '';
  bukaModal('modal-dibina');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
