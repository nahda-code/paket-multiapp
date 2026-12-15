<?php
/* ============================================================
 * SIAKAD - admin/dashboard.php
 * ------------------------------------------------------------
 * Ringkasan harian SIAKAD:
 *  - Admin / Kurikulum : kartu statistik (kelas aktif, mapel,
 *    baris penugasan, jurnal hari ini), kartu aksi cepat dan
 *    tabel Monitoring KBM (20 jurnal terakhir).
 *  - Guru : jadwal mengajar hari ini miliknya (siakad_jadwal
 *    JOIN mapel/kelas) + daftar jurnal miliknya + aksi cepat.
 * ============================================================ */
require_once '_init.php';

/* ---------- Sanitasi warna hex dari database ---------- */
function warna_aman_dash($hex) {
    return preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $hex) ? $hex : '#6366F1';
}

/* ---------- Badge mapel berwarna ---------- */
function badge_mapel_dash($nama, $warna) {
    $w = warna_aman_dash($warna);
    return '<span class="badge" style="background:' . $w . '1A; color:' . $w . '; border-color:' . $w . '55">' . e($nama) . '</span>';
}

/* ---------- Tahun ajaran aktif ---------- */
$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA) {
    $rowTA = mysqli_fetch_assoc($rTA);
    if ($rowTA) { $taAktif = $rowTA; }
}
$taId = (int) $taAktif['id'];

$adalahGuru = ($admin_role === 'guru');
$hariIni    = (int) date('N'); /* 1=Senin ... 6=Sabtu, 7=Minggu */

$stat       = array('kelas' => 0, 'mapel' => 0, 'penugasan' => 0, 'jurnal_hari_ini' => 0);
$monitoring = array();
$jadwalGuru = array();
$jurnalGuru = array();

if ($adalahGuru) {
    /* ---------- GURU: jadwal mengajar hari ini ---------- */
    if ($hariIni >= 1 && $hariIni <= 6 && $taId > 0) {
        $qJ = mysqli_prepare($koneksi,
            "SELECT j.id, j.urutan, m.nama AS mapel, m.warna, k.nama AS kelas,
                    s.label, s.jam_mulai, s.jam_selesai, r.nama AS ruangan
             FROM siakad_jadwal j
             JOIN siakad_mapel m ON m.id = j.mapel_id
             JOIN kelas k ON k.id = j.kelas_id
             LEFT JOIN siakad_slot s ON s.hari = j.hari AND s.urutan = j.urutan
             LEFT JOIN ruangan r ON r.id = j.ruangan_id
             WHERE j.guru_id = ? AND j.hari = ? AND j.tahun_ajaran_id = ?
             ORDER BY j.urutan ASC");
        mysqli_stmt_bind_param($qJ, 'iii', $admin_id, $hariIni, $taId);
        mysqli_stmt_execute($qJ);
        $rJ = mysqli_stmt_get_result($qJ);
        while ($row = mysqli_fetch_assoc($rJ)) { $jadwalGuru[] = $row; }
    }

    /* ---------- GURU: jurnal miliknya (10 terakhir) ---------- */
    $qG = mysqli_prepare($koneksi,
        "SELECT j.id, j.tanggal, j.topik, j.materi, k.nama AS kelas, m.nama AS mapel, m.warna
         FROM siakad_jurnal j
         JOIN kelas k ON k.id = j.kelas_id
         JOIN siakad_mapel m ON m.id = j.mapel_id
         WHERE j.guru_id = ?
         ORDER BY j.tanggal DESC, j.id DESC
         LIMIT 10");
    mysqli_stmt_bind_param($qG, 'i', $admin_id);
    mysqli_stmt_execute($qG);
    $rG = mysqli_stmt_get_result($qG);
    while ($row = mysqli_fetch_assoc($rG)) { $jurnalGuru[] = $row; }

    /* ---------- GURU: jumlah kelas yang diwali (kartu aksi cepat) ---------- */
    $rW = mysqli_query($koneksi, "SELECT COUNT(*) FROM kelas WHERE wali_id = " . $admin_id);
    $punyaWali = ($rW && ($rw = mysqli_fetch_row($rW))) ? (int) $rw[0] : 0;
} else {
    /* ---------- ADMIN/KURIKULUM: statistik kartu ---------- */
    if ($taId > 0) {
        $r1 = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM kelas WHERE tahun_ajaran_id = " . $taId);
        if ($r1) { $baris1 = mysqli_fetch_assoc($r1); $stat['kelas'] = (int) $baris1['c']; }
        $r3 = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM siakad_penugasan WHERE tahun_ajaran_id = " . $taId);
        if ($r3) { $baris3 = mysqli_fetch_assoc($r3); $stat['penugasan'] = (int) $baris3['c']; }
    }
    $r2 = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM siakad_mapel");
    if ($r2) { $baris2 = mysqli_fetch_assoc($r2); $stat['mapel'] = (int) $baris2['c']; }
    $r4 = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM siakad_jurnal WHERE tanggal = CURDATE()");
    if ($r4) { $baris4 = mysqli_fetch_assoc($r4); $stat['jurnal_hari_ini'] = (int) $baris4['c']; }

    /* ---------- Monitoring KBM: 20 jurnal terakhir ---------- */
    $rM = mysqli_query($koneksi,
        "SELECT j.id, j.tanggal, j.topik, k.nama AS kelas, m.nama AS mapel, m.warna, a.nama AS guru
         FROM siakad_jurnal j
         JOIN kelas k ON k.id = j.kelas_id
         JOIN siakad_mapel m ON m.id = j.mapel_id
         JOIN admins a ON a.id = j.guru_id
         ORDER BY j.tanggal DESC, j.id DESC
         LIMIT 20");
    if ($rM) {
        while ($row = mysqli_fetch_assoc($rM)) { $monitoring[] = $row; }
    }
}

$aktif    = 'dashboard';
$judul    = 'Dashboard';
$subjudul = 'Ringkasan KBM, jadwal & capaian pembelajaran - ' . $taAktif['nama'] . ' (' . $taAktif['semester'] . ')';
require_once '_header.php';
?>

<?php if ($adalahGuru): ?>
<!-- ================= TAMPILAN GURU ================= -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">

  <!-- Jadwal mengajar hari ini -->
  <div class="glass rounded-2xl p-5 sm:p-6 lg:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <i data-lucide="calendar-days" class="w-5 h-5 text-violet-600"></i>
        Jadwal Mengajar Hari Ini
        <span class="badge border-violet-300 text-violet-600 bg-violet-50"><?php echo e(nama_hari($hariIni)); ?></span>
      </h2>
      <a href="jadwal_view.php?view=guru" class="text-[11px] font-extrabold text-violet-600 flex items-center gap-1 hover:underline">
        Lihat Jadwal Mingguan <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
      </a>
    </div>

    <?php if (count($jadwalGuru) === 0): ?>
    <div class="rounded-xl border border-dashed border-slate-300 bg-white/60 px-4 py-10 text-center">
      <i data-lucide="coffee" class="w-8 h-8 text-slate-300 mx-auto"></i>
      <p class="text-sm font-bold text-slate-500 mt-2">Tidak ada jadwal mengajar hari ini.</p>
      <p class="text-[11px] text-slate-400 font-medium mt-1">Waktu luang bisa dipakai untuk mengisi jurnal atau penilaian.</p>
    </div>
    <?php else: ?>
    <div class="space-y-2.5">
      <?php foreach ($jadwalGuru as $jg): ?>
      <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white/70 px-4 py-3 glass-hover">
        <div class="w-14 text-center rounded-lg bg-violet-500/10 border border-violet-400/30 py-1.5 shrink-0">
          <p class="text-[11px] font-extrabold text-violet-700"><?php echo e(substr((string) $jg['jam_mulai'], 0, 5)); ?></p>
          <p class="text-[9px] text-violet-500 font-bold"><?php echo e(substr((string) $jg['jam_selesai'], 0, 5)); ?></p>
        </div>
        <div class="flex-1 min-w-0">
          <p class="font-extrabold text-sm text-slate-800 flex items-center gap-2 flex-wrap">
            <span class="text-[10px] font-extrabold text-slate-400 uppercase"><?php echo e($jg['label'] !== null && $jg['label'] !== '' ? $jg['label'] : ('Slot ' . (int) $jg['urutan'])); ?></span>
            <?php echo badge_mapel_dash($jg['mapel'], $jg['warna']); ?>
          </p>
          <p class="text-[11px] text-slate-500 font-semibold mt-1">
            Kelas <?php echo e($jg['kelas']); ?><?php echo ($jg['ruangan'] !== null && $jg['ruangan'] !== '') ? ' - Ruang ' . e($jg['ruangan']) : ''; ?>
          </p>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Aksi cepat guru -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-4 text-sm sm:text-base">
      <i data-lucide="zap" class="w-5 h-5 text-amber-500"></i> Aksi Cepat
    </h2>
    <div class="grid grid-cols-2 gap-2.5">
      <a href="jurnal.php" class="rounded-xl border border-violet-200 bg-violet-500/10 px-3 py-4 text-center glass-hover">
        <i data-lucide="notebook-pen" class="w-5 h-5 text-violet-600 mx-auto"></i>
        <p class="text-[11px] font-extrabold text-violet-700 mt-1.5">Isi Jurnal</p>
      </a>
      <a href="penilaian.php" class="rounded-xl border border-pink-200 bg-pink-500/10 px-3 py-4 text-center glass-hover">
        <i data-lucide="star" class="w-5 h-5 text-pink-600 mx-auto"></i>
        <p class="text-[11px] font-extrabold text-pink-700 mt-1.5">Penilaian</p>
      </a>
      <a href="cp_tp.php" class="rounded-xl border border-emerald-200 bg-emerald-500/10 px-3 py-4 text-center glass-hover">
        <i data-lucide="target" class="w-5 h-5 text-emerald-600 mx-auto"></i>
        <p class="text-[11px] font-extrabold text-emerald-700 mt-1.5">CP &amp; TP</p>
      </a>
      <a href="portofolio.php" class="rounded-xl border border-cyan-200 bg-cyan-500/10 px-3 py-4 text-center glass-hover">
        <i data-lucide="folder-open" class="w-5 h-5 text-cyan-600 mx-auto"></i>
        <p class="text-[11px] font-extrabold text-cyan-700 mt-1.5">Portofolio</p>
      </a>
      <?php if (isset($punyaWali) && $punyaWali > 0): ?>
      <a href="guru_wali.php" class="rounded-xl border border-rose-200 bg-rose-500/10 px-3 py-4 text-center glass-hover">
        <i data-lucide="heart-handshake" class="w-5 h-5 text-rose-600 mx-auto"></i>
        <p class="text-[11px] font-extrabold text-rose-700 mt-1.5">Anak Didik Wali (<?php echo $punyaWali; ?>)</p>
      </a>
      <?php endif; ?>
    </div>
    <div class="mt-4 rounded-xl border border-slate-200 bg-white/70 p-3.5">
      <p class="text-[11px] font-bold text-slate-500 leading-relaxed">
        Absensi siswa pada panel Jurnal Mengajar dibaca otomatis dari hasil scan kiosk E-Presensi,
        jadi kamu tidak perlu mencatat kehadiran dua kali.
      </p>
    </div>
  </div>

  <!-- Jurnal milik guru -->
  <div class="glass rounded-2xl p-5 sm:p-6 lg:col-span-3">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <i data-lucide="notebook-pen" class="w-5 h-5 text-violet-600"></i> Jurnal Mengajar Terakhir
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($jurnalGuru); ?> jurnal</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-jurnal-guru" type="text" placeholder="Cari jurnal..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-violet-400/60 transition-all" />
      </div>
    </div>
    <div class="overflow-x-auto">
      <table id="tabel-jurnal-guru" class="w-full text-sm min-w-[620px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Tanggal</th>
            <th class="px-3 py-3 font-extrabold">Kelas</th>
            <th class="px-3 py-3 font-extrabold">Mapel</th>
            <th class="px-3 py-3 font-extrabold">Topik</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($jurnalGuru) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="4" class="px-3 py-8 text-center text-slate-400">Belum ada jurnal. Mulai isi lewat menu Jurnal Mengajar.</td></tr>
          <?php endif; ?>
          <?php foreach ($jurnalGuru as $jr): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 font-semibold whitespace-nowrap"><?php echo e(tgl_id($jr['tanggal'])); ?></td>
            <td class="px-3 py-3 font-bold"><?php echo e($jr['kelas']); ?></td>
            <td class="px-3 py-3"><?php echo badge_mapel_dash($jr['mapel'], $jr['warna']); ?></td>
            <td class="px-3 py-3 text-slate-600"><?php echo e($jr['topik'] !== '' ? $jr['topik'] : '-'); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-jurnal-guru', cari: '#cari-jurnal-guru', kolomNoSort: [], awal: 10 });
</script>

<?php else: ?>
<!-- ================= TAMPILAN ADMIN / KURIKULUM ================= -->
<div class="grid grid-cols-2 xl:grid-cols-4 gap-4 sm:gap-5">

  <!-- Kartu statistik -->
  <div class="glass rounded-2xl p-5 glass-hover">
    <div class="flex items-center gap-3">
      <div class="w-11 h-11 rounded-xl bg-indigo-500/10 border border-indigo-500/25 flex items-center justify-center shrink-0">
        <i data-lucide="school" class="w-5 h-5 text-indigo-600"></i>
      </div>
      <div class="min-w-0">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Kelas Aktif</p>
        <p class="text-2xl font-extrabold text-slate-800"><?php echo $stat['kelas']; ?></p>
      </div>
    </div>
    <p class="text-[10px] text-slate-400 font-semibold mt-2">Tahun ajaran <?php echo e($taAktif['nama']); ?></p>
  </div>

  <div class="glass rounded-2xl p-5 glass-hover">
    <div class="flex items-center gap-3">
      <div class="w-11 h-11 rounded-xl bg-cyan-500/10 border border-cyan-500/25 flex items-center justify-center shrink-0">
        <i data-lucide="book-marked" class="w-5 h-5 text-cyan-600"></i>
      </div>
      <div class="min-w-0">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Mata Pelajaran</p>
        <p class="text-2xl font-extrabold text-slate-800"><?php echo $stat['mapel']; ?></p>
      </div>
    </div>
    <p class="text-[10px] text-slate-400 font-semibold mt-2">Termasuk kelompok kejuruan &amp; P5</p>
  </div>

  <div class="glass rounded-2xl p-5 glass-hover">
    <div class="flex items-center gap-3">
      <div class="w-11 h-11 rounded-xl bg-violet-500/10 border border-violet-500/25 flex items-center justify-center shrink-0">
        <i data-lucide="briefcase" class="w-5 h-5 text-violet-600"></i>
      </div>
      <div class="min-w-0">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Baris Penugasan</p>
        <p class="text-2xl font-extrabold text-slate-800"><?php echo $stat['penugasan']; ?></p>
      </div>
    </div>
    <p class="text-[10px] text-slate-400 font-semibold mt-2">Beban mengajar guru per mapel/kelas</p>
  </div>

  <div class="glass rounded-2xl p-5 glass-hover">
    <div class="flex items-center gap-3">
      <div class="w-11 h-11 rounded-xl bg-emerald-500/10 border border-emerald-500/25 flex items-center justify-center shrink-0">
        <i data-lucide="notebook-pen" class="w-5 h-5 text-emerald-600"></i>
      </div>
      <div class="min-w-0">
        <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Jurnal Hari Ini</p>
        <p class="text-2xl font-extrabold text-slate-800"><?php echo $stat['jurnal_hari_ini']; ?></p>
      </div>
    </div>
    <p class="text-[10px] text-slate-400 font-semibold mt-2"><?php echo e(tgl_id(date('Y-m-d'))); ?></p>
  </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 mt-5">

  <!-- Monitoring KBM -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2 text-sm sm:text-base">
        <i data-lucide="activity" class="w-5 h-5 text-violet-600"></i> Monitoring KBM
        <span class="badge border-slate-300 text-slate-600 bg-slate-50">20 jurnal terakhir</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-monitoring" type="text" placeholder="Cari kelas / guru / topik..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-violet-400/60 transition-all" />
      </div>
    </div>
    <div class="overflow-x-auto">
      <table id="tabel-monitoring" class="w-full text-sm min-w-[640px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Tanggal</th>
            <th class="px-3 py-3 font-extrabold">Kelas</th>
            <th class="px-3 py-3 font-extrabold">Mapel</th>
            <th class="px-3 py-3 font-extrabold">Guru</th>
            <th class="px-3 py-3 font-extrabold">Topik</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($monitoring) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="5" class="px-3 py-8 text-center text-slate-400">Belum ada jurnal mengajar tercatat.</td></tr>
          <?php endif; ?>
          <?php foreach ($monitoring as $mrow): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 font-semibold whitespace-nowrap"><?php echo e(tgl_id($mrow['tanggal'])); ?></td>
            <td class="px-3 py-3 font-bold"><?php echo e($mrow['kelas']); ?></td>
            <td class="px-3 py-3"><?php echo badge_mapel_dash($mrow['mapel'], $mrow['warna']); ?></td>
            <td class="px-3 py-3 text-slate-600"><?php echo e($mrow['guru']); ?></td>
            <td class="px-3 py-3 text-slate-600"><?php echo e($mrow['topik'] !== '' ? $mrow['topik'] : '-'); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Aksi cepat -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1 text-sm sm:text-base">
      <i data-lucide="zap" class="w-5 h-5 text-amber-500"></i> Aksi Cepat
    </h2>
    <p class="text-[11px] text-slate-500 font-medium mb-4">Pintasan tugas rutin Waka Kurikulum.</p>
    <div class="space-y-2.5">
      <a href="jadwal_generate.php" class="flex items-center gap-3 rounded-xl border border-violet-200 bg-violet-500/10 px-4 py-3.5 glass-hover">
        <i data-lucide="wand-sparkles" class="w-5 h-5 text-violet-600 shrink-0"></i>
        <div class="min-w-0">
          <p class="text-xs font-extrabold text-violet-700">Generate Jadwal Otomatis</p>
          <p class="text-[10px] text-slate-500 font-semibold">Susun jadwal semua kelas tanpa bentrok</p>
        </div>
      </a>
      <a href="jurnal.php" class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-500/10 px-4 py-3.5 glass-hover">
        <i data-lucide="notebook-pen" class="w-5 h-5 text-emerald-600 shrink-0"></i>
        <div class="min-w-0">
          <p class="text-xs font-extrabold text-emerald-700">Isi Jurnal</p>
          <p class="text-[10px] text-slate-500 font-semibold">Jurnal mengajar + absensi otomatis</p>
        </div>
      </a>
      <a href="penilaian.php" class="flex items-center gap-3 rounded-xl border border-pink-200 bg-pink-500/10 px-4 py-3.5 glass-hover">
        <i data-lucide="star" class="w-5 h-5 text-pink-600 shrink-0"></i>
        <div class="min-w-0">
          <p class="text-xs font-extrabold text-pink-700">Penilaian</p>
          <p class="text-[10px] text-slate-500 font-semibold">Skala BB / MB / BSH / SB per TP</p>
        </div>
      </a>
      <a href="deskripsi.php" class="flex items-center gap-3 rounded-xl border border-sky-200 bg-sky-500/10 px-4 py-3.5 glass-hover">
        <i data-lucide="file-text" class="w-5 h-5 text-sky-600 shrink-0"></i>
        <div class="min-w-0">
          <p class="text-xs font-extrabold text-sky-700">Deskripsi e-Rapor</p>
          <p class="text-[10px] text-slate-500 font-semibold">Kalimat rapor otomatis dari nilai</p>
        </div>
      </a>
    </div>
    <div class="mt-4 rounded-xl border border-slate-200 bg-white/70 p-3.5">
      <p class="text-[11px] font-bold text-slate-500 leading-relaxed">
        Lonceng di pojok atas menampilkan kelas yang <b>belum mengisi jurnal hari ini</b>.
        Urutan kerja mingguan: atur slot JP &amp; penugasan, generate jadwal, lalu pantau KBM lewat jurnal.
      </p>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-monitoring', cari: '#cari-monitoring', kolomNoSort: [], awal: 10 });
</script>

<?php endif; ?>

<?php require_once '_footer.php'; ?>
