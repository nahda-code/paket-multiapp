<?php
/* ============================================================
 * SIAKAD - admin/jadwal_view.php
 * ------------------------------------------------------------
 * LIHAT JADWAL dual-view (per KELAS / per GURU) + drag-drop:
 *   - Grid baris = slot (urutan, label, jam, tipe) hari 1-6,
 *     kolom = hari Senin-Sabtu.
 *   - Kartu jadwal draggable; sel kosong bertipe Pelajaran =
 *     target drop. Drop -> api/jadwal_pindah.php (validasi
 *     anti-bentrok kelas/guru/blokir/ruang di server).
 *   - Tombol hapus kecil di kartu, Ekspor CSV, Cetak/PDF.
 * Semua peran boleh melihat (admin / kurikulum / guru).
 * ============================================================ */
require_once '_init.php';

$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

$view     = (isset($_GET['view']) && $_GET['view'] === 'guru') ? 'guru' : 'kelas';
$kelasGet = (int) (isset($_GET['kelas']) ? $_GET['kelas'] : 0);
$guruGet  = (int) (isset($_GET['guru']) ? $_GET['guru'] : 0);

/* ---------- Daftar kelas TA aktif ---------- */
$daftar_kelas = array();
if ($taId > 0) {
    $rK = mysqli_query($koneksi, "SELECT id, nama, tingkat FROM kelas WHERE tahun_ajaran_id = " . $taId . " ORDER BY nama ASC");
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; } }
}

/* ---------- Daftar guru yang punya penugasan pada TA aktif ---------- */
$daftar_guru = array();
if ($taId > 0) {
    $rG = mysqli_query($koneksi,
        "SELECT DISTINCT a.id, a.nama
         FROM siakad_penugasan p JOIN admins a ON a.id = p.guru_id
         WHERE p.tahun_ajaran_id = " . $taId . "
         ORDER BY a.nama ASC");
    if ($rG) { while ($row = mysqli_fetch_assoc($rG)) { $daftar_guru[] = $row; } }
}

/* ---------- Resolusi filter terpilih ---------- */
if ($view === 'kelas') {
    if ($kelasGet <= 0 && count($daftar_kelas) > 0) { $kelasGet = (int) $daftar_kelas[0]['id']; }
    $kelasValid = false;
    foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelasGet) { $kelasValid = true; break; } }
    if (!$kelasValid) { $kelasGet = 0; }
    $guruGet = 0;
} else {
    if ($guruGet <= 0 && count($daftar_guru) > 0) { $guruGet = (int) $daftar_guru[0]['id']; }
    $guruValid = false;
    foreach ($daftar_guru as $g) { if ((int) $g['id'] === $guruGet) { $guruValid = true; break; } }
    if (!$guruValid) { $guruGet = 0; }
    $kelasGet = 0;
}

$namaKelasTerpilih = '';
$namaGuruTerpilih  = '';

/* ============================================================
 * EKSPOR CSV (sebelum output HTML)
 * ============================================================ */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="jadwal_' . $view . '_' . date('Ymd_His') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, array('Hari', 'Urutan', 'Label Slot', 'Jam', 'Mata Pelajaran', 'Guru', 'Kelas', 'Ruangan'), ';');

    $where = "j.tahun_ajaran_id = " . $taId;
    if ($view === 'kelas' && $kelasGet > 0) { $where .= " AND j.kelas_id = " . $kelasGet; }
    if ($view === 'guru'  && $guruGet > 0)  { $where .= " AND j.guru_id = " . $guruGet; }

    $rCsv = mysqli_query($koneksi,
        "SELECT j.hari, j.urutan, k.nama AS kelas, m.nama AS mapel, m.kode AS mapel_kode,
                a.nama AS guru, r.nama AS ruangan, s.label, s.jam_mulai, s.jam_selesai
         FROM siakad_jadwal j
         JOIN kelas k         ON k.id = j.kelas_id
         JOIN siakad_mapel m  ON m.id = j.mapel_id
         JOIN admins a        ON a.id = j.guru_id
         LEFT JOIN ruangan r  ON r.id = j.ruangan_id
         LEFT JOIN siakad_slot s ON s.hari = j.hari AND s.urutan = j.urutan
         WHERE " . $where . "
         ORDER BY j.hari ASC, j.urutan ASC, k.nama ASC");
    if ($rCsv) {
        while ($row = mysqli_fetch_assoc($rCsv)) {
            fputcsv($out, array(
                nama_hari($row['hari']),
                $row['urutan'],
                (string) $row['label'],
                ($row['jam_mulai'] !== null ? substr($row['jam_mulai'], 0, 5) . '-' . substr($row['jam_selesai'], 0, 5) : ''),
                $row['mapel'] . ' (' . $row['mapel_kode'] . ')',
                (string) $row['guru'],
                (string) $row['kelas'],
                ($row['ruangan'] !== null ? $row['ruangan'] : '-'),
            ), ';');
        }
    }
    fclose($out);
    exit;
}

/* ============================================================
 * DATA SLOT (baris grid) + JADWAL TERPILIH
 * ============================================================ */
/* Slot per hari per urutan */
$slotDef = array();
$urutanSemua = array();
$rS = mysqli_query($koneksi,
    "SELECT hari, urutan, label, jam_mulai, jam_selesai, tipe, aktif
     FROM siakad_slot WHERE hari BETWEEN 1 AND 6 ORDER BY hari ASC, urutan ASC");
if ($rS) {
    while ($row = mysqli_fetch_assoc($rS)) {
        $h = (int) $row['hari']; $u = (int) $row['urutan'];
        $slotDef[$h][$u] = $row;
        if (!in_array($u, $urutanSemua, true)) { $urutanSemua[] = $u; }
    }
}
sort($urutanSemua);

/* Info header baris (label/jam contoh pertama utk urutan tsb) */
$urutanInfo = array();
foreach ($slotDef as $h => $barisHari) {
    foreach ($barisHari as $u => $sl) {
        if (!isset($urutanInfo[$u])) {
            $urutanInfo[$u] = array('label' => $sl['label'], 'jam' => substr($sl['jam_mulai'], 0, 5) . '-' . substr($sl['jam_selesai'], 0, 5));
        }
    }
}

/* Jadwal terpilih */
$jadwal = array(); /* [hari][urutan] => baris */
if ($taId > 0) {
    $cond  = "j.tahun_ajaran_id = " . $taId;
    $cond .= $view === 'kelas' ? " AND j.kelas_id = " . $kelasGet : " AND j.guru_id = " . $guruGet;
    $rJ = mysqli_query($koneksi,
        "SELECT j.id, j.hari, j.urutan, j.kelas_id, j.guru_id,
                m.nama AS mapel, m.kode AS mapel_kode, m.warna, m.butuh_ruang,
                a.nama AS guru, k.nama AS kelas, r.nama AS ruangan
         FROM siakad_jadwal j
         JOIN siakad_mapel m ON m.id = j.mapel_id
         JOIN admins a       ON a.id = j.guru_id
         JOIN kelas k        ON k.id = j.kelas_id
         LEFT JOIN ruangan r ON r.id = j.ruangan_id
         WHERE " . $cond);
    if ($rJ) {
        while ($row = mysqli_fetch_assoc($rJ)) {
            $jadwal[(int) $row['hari']][(int) $row['urutan']] = $row;
        }
    }
}
if ($view === 'kelas' && $kelasGet > 0) {
    foreach ($daftar_kelas as $k) { if ((int) $k['id'] === $kelasGet) { $namaKelasTerpilih = $k['nama']; break; } }
}
if ($view === 'guru' && $guruGet > 0) {
    foreach ($daftar_guru as $g) { if ((int) $g['id'] === $guruGet) { $namaGuruTerpilih = $g['nama']; break; } }
}

$aktif    = 'jadwalview';
$judul    = 'Lihat Jadwal';
$subjudul = 'Jadwal mingguan ' . ($view === 'kelas' ? 'per kelas' : 'per guru') . ' - drag kartu untuk memindahkan (anti-bentrok otomatis)';
require_once '_header.php';
?>

<style>
  /* ---------- Kartu jadwal & sel drop ---------- */
  .kartu-jadwal { cursor: grab; }
  .kartu-jadwal:active { cursor: grabbing; }
  .kartu-jadwal.drag-aktif { opacity: .45; transform: scale(.96); }
  .slot-drop { border: 1px dashed #cbd5e1; transition: background .15s ease, border-color .15s ease; }
  .slot-drop.drop-hover { background: rgba(139,92,246,.14) !important; border-color: rgba(139,92,246,.7) !important; }
  @media print {
    #sidebar, header, .no-print, footer { display: none !important; }
    body { background: #fff !important; }
    #area-konten { padding-left: 0 !important; }
    .glass { box-shadow: none !important; background: #fff !important; border: 1px solid #e2e8f0 !important; }
  }
</style>

<!-- Filter + aksi -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5 no-print">
  <div class="flex flex-wrap items-center gap-3">
    <!-- Toggle view -->
    <div class="flex rounded-xl bg-slate-100 p-1">
      <a href="jadwal_view.php?view=kelas" class="px-4 h-9 rounded-lg text-xs font-extrabold flex items-center gap-1.5 <?php echo $view === 'kelas' ? 'btn-glossy' : 'text-slate-500 hover:text-slate-800'; ?>">
        <i data-lucide="school" class="w-4 h-4"></i> Per Kelas
      </a>
      <a href="jadwal_view.php?view=guru" class="px-4 h-9 rounded-lg text-xs font-extrabold flex items-center gap-1.5 <?php echo $view === 'guru' ? 'btn-glossy' : 'text-slate-500 hover:text-slate-800'; ?>">
        <i data-lucide="user-round" class="w-4 h-4"></i> Per Guru
      </a>
    </div>

    <form method="GET" action="jadwal_view.php" class="flex items-center gap-2 flex-wrap">
      <input type="hidden" name="view" value="<?php echo e($view); ?>">
      <?php if ($view === 'kelas'): ?>
      <select name="kelas" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 min-w-[180px]">
        <?php if (count($daftar_kelas) === 0): ?><option value="">Belum ada kelas</option><?php endif; ?>
        <?php foreach ($daftar_kelas as $k): ?>
        <option value="<?php echo (int) $k['id']; ?>" <?php echo (int) $k['id'] === $kelasGet ? 'selected' : ''; ?>>
          <?php echo e($k['nama']); ?> (Kelas <?php echo e($k['tingkat']); ?>)
        </option>
        <?php endforeach; ?>
      </select>
      <?php else: ?>
      <select name="guru" onchange="this.form.submit()" class="h-10 px-3 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 min-w-[180px]">
        <?php if (count($daftar_guru) === 0): ?><option value="">Belum ada guru bertugas</option><?php endif; ?>
        <?php foreach ($daftar_guru as $g): ?>
        <option value="<?php echo (int) $g['id']; ?>" <?php echo (int) $g['id'] === $guruGet ? 'selected' : ''; ?>><?php echo e($g['nama']); ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>
      <noscript><button type="submit" class="h-10 px-3 rounded-xl glass text-xs font-bold">Ganti</button></noscript>
    </form>

    <div class="ml-auto flex items-center gap-2 flex-wrap">
      <span class="badge border-violet-300 text-violet-600 bg-violet-50">
        <i data-lucide="calendar-days" class="w-3 h-3"></i> TA <?php echo e($taAktif['nama'] . ' - ' . $taAktif['semester']); ?>
      </span>
      <a href="jadwal_view.php?view=<?php echo e($view); ?>&<?php echo $view === 'kelas' ? 'kelas=' . $kelasGet : 'guru=' . $guruGet; ?>&export=csv"
         class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-extrabold text-slate-700">
        <i data-lucide="download" class="w-4 h-4 text-emerald-600"></i> Ekspor CSV
      </a>
      <button type="button" onclick="window.print()" class="h-10 px-3 rounded-xl glass glass-hover flex items-center gap-1.5 text-[11px] font-extrabold text-slate-700">
        <i data-lucide="printer" class="w-4 h-4 text-sky-600"></i> Cetak / PDF
      </button>
    </div>
  </div>
  <p class="text-[11px] text-slate-400 font-semibold mt-2.5 flex items-center gap-1.5">
    <i data-lucide="info" class="w-3.5 h-3.5"></i>
    Tarik kartu jadwal ke sel kosong lain untuk memindah - sistem otomatis menolak bila guru/slot/ruang bentrok.
    Kartu bisa dihapus lewat tombol merah kecil di pojoknya.
    <?php if ($view === 'kelas' && $namaKelasTerpilih !== ''): ?> Sekarang menampilkan: <b class="text-slate-600"><?php echo e($namaKelasTerpilih); ?></b>.<?php endif; ?>
    <?php if ($view === 'guru' && $namaGuruTerpilih !== ''): ?> Sekarang menampilkan: <b class="text-slate-600"><?php echo e($namaGuruTerpilih); ?></b>.<?php endif; ?>
  </p>
</div>

<!-- Grid jadwal -->
<div class="glass rounded-2xl p-4 sm:p-6">
  <?php if ($taId <= 0 || ($view === 'kelas' && $kelasGet <= 0) || ($view === 'guru' && $guruGet <= 0)): ?>
  <div class="py-12 text-center">
    <i data-lucide="calendar-x-2" class="w-10 h-10 text-slate-300 mx-auto"></i>
    <p class="text-sm text-slate-400 font-bold mt-3">Tidak ada <?php echo $view === 'kelas' ? 'kelas' : 'guru bertugas'; ?> yang bisa ditampilkan pada tahun ajaran aktif.</p>
  </div>
  <?php else: ?>
  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[980px]" id="tabel-jadwal-grid">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-2 py-3 font-extrabold w-[150px] bg-slate-50/80 rounded-tl-xl">Slot / Jam</th>
          <?php for ($h = 1; $h <= 6; $h++): ?>
          <th class="px-2 py-3 font-extrabold text-center <?php echo $h === 6 ? 'rounded-tr-xl' : ''; ?> <?php echo (int) date('N') === $h ? 'text-violet-700 bg-violet-50/60' : 'bg-slate-50/80'; ?>">
            <?php echo e(nama_hari($h)); ?><?php echo (int) date('N') === $h ? ' - hari ini' : ''; ?>
          </th>
          <?php endfor; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($urutanSemua as $u): $info = isset($urutanInfo[$u]) ? $urutanInfo[$u] : array('label' => 'Slot ' . $u, 'jam' => ''); ?>
        <tr class="border-t border-slate-200">
          <td class="px-2 py-2 bg-slate-50/80 align-middle">
            <p class="text-[11px] font-extrabold text-slate-700 leading-tight">JP <?php echo $u; ?></p>
            <p class="text-[10px] text-slate-400 font-semibold leading-tight"><?php echo e($info['label']); ?></p>
            <p class="text-[10px] text-slate-400 leading-tight"><?php echo e($info['jam']); ?></p>
          </td>
          <?php for ($h = 1; $h <= 6; $h++): ?>
            <?php
            $sl = isset($slotDef[$h][$u]) ? $slotDef[$h][$u] : null;
            $isi = isset($jadwal[$h][$u]) ? $jadwal[$h][$u] : null;
            if ($sl === null): ?>
            <td class="px-2 py-2 bg-slate-100/50 border border-slate-100 rounded-lg m-1"></td>
            <?php elseif ($sl['tipe'] !== 'Pelajaran'): ?>
            <td class="px-2 py-2 text-center">
              <span class="inline-block w-full rounded-lg bg-slate-200/70 border border-slate-300 text-slate-500 text-[10px] font-extrabold px-2 py-2 uppercase tracking-wide">
                <?php echo e($sl['label']); ?><br><?php echo e(substr($sl['jam_mulai'], 0, 5)); ?>
              </span>
            </td>
            <?php elseif ((int) $sl['aktif'] !== 1): ?>
            <td class="px-2 py-2 text-center">
              <span class="inline-block w-full rounded-lg bg-slate-100 border border-slate-200 text-slate-400 text-[10px] font-bold px-2 py-2">Non-aktif</span>
            </td>
            <?php elseif ($isi !== null): $wr = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $isi['warna']) ? $isi['warna'] : '#6366F1'; ?>
            <td class="px-1 py-1 align-top">
              <div class="kartu-jadwal rounded-xl px-2.5 py-2 text-white shadow-md relative"
                   draggable="true" data-id="<?php echo (int) $isi['id']; ?>" data-hari="<?php echo $h; ?>" data-urutan="<?php echo $u; ?>"
                   style="background: linear-gradient(180deg, rgba(255,255,255,.28) 0%, rgba(255,255,255,0) 55%), <?php echo e($wr); ?>;">
                <button type="button" title="Hapus jadwal ini" data-hapus="<?php echo (int) $isi['id']; ?>"
                        class="hapus-kartu absolute top-1 right-1 w-5 h-5 rounded-md bg-black/25 text-white flex items-center justify-center hover:bg-rose-600 transition">
                  <i data-lucide="x" class="w-3 h-3"></i>
                </button>
                <p class="text-[11px] font-extrabold leading-tight pr-4 truncate"><?php echo e($isi['mapel']); ?></p>
                <p class="text-[9.5px] font-bold opacity-90 leading-tight truncate">
                  <?php echo $view === 'kelas' ? e($isi['guru']) : e($isi['kelas']); ?>
                  <?php if ($isi['ruangan'] !== null && $isi['ruangan'] !== ''): ?>
                  &bull; <?php echo e($isi['ruangan']); ?>
                  <?php elseif ((int) $isi['butuh_ruang'] === 1): ?>
                  &bull; <span class="opacity-75">Ruang?</span>
                  <?php endif; ?>
                </p>
              </div>
            </td>
            <?php else: ?>
            <td class="px-1 py-1">
              <div class="slot-drop rounded-xl h-[52px] flex items-center justify-center text-slate-300 text-[10px] font-bold hover:bg-violet-50/50"
                   data-hari="<?php echo $h; ?>" data-urutan="<?php echo $u; ?>">
                kosong
              </div>
            </td>
            <?php endif; ?>
          <?php endfor; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (count($urutanSemua) === 0): ?>
        <tr><td colspan="7" class="px-3 py-10 text-center text-slate-400 text-sm font-semibold">
          Belum ada slot waktu. Atur dulu di menu <b>Slot Waktu JP</b>.
        </td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<script src="../assets/tabel.js"></script>
<script>
/* Grid jadwal memakai initTabel (cari + pagination) */
initTabel({
  tabel: '#tabel-jadwal-grid',
  kolomNoSort: [],
  perHalaman: [10, 25, 50, 100],
  awal: 10
});
(function () {
  /* Delegasi event di dokumen supaya listener tidak dobel saat DOM pindah */
  var nodeDrag = null;

  document.addEventListener('dragstart', function (e) {
    var kartu = e.target.closest ? e.target.closest('.kartu-jadwal') : null;
    if (!kartu) { return; }
    nodeDrag = kartu;
    e.dataTransfer.setData('text/plain', kartu.getAttribute('data-id'));
    e.dataTransfer.effectAllowed = 'move';
    kartu.classList.add('drag-aktif');
  });

  document.addEventListener('dragend', function () {
    if (nodeDrag) { nodeDrag.classList.remove('drag-aktif'); }
    nodeDrag = null;
    document.querySelectorAll('.slot-drop.drop-hover').forEach(function (c) { c.classList.remove('drop-hover'); });
  });

  document.addEventListener('dragover', function (e) {
    var sel = e.target.closest ? e.target.closest('.slot-drop') : null;
    if (!sel) { return; }
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    sel.classList.add('drop-hover');
  });

  document.addEventListener('dragleave', function (e) {
    var sel = e.target.closest ? e.target.closest('.slot-drop') : null;
    if (sel) { sel.classList.remove('drop-hover'); }
  });

  document.addEventListener('drop', function (e) {
    var sel = e.target.closest ? e.target.closest('.slot-drop') : null;
    if (!sel) { return; }
    e.preventDefault();
    sel.classList.remove('drop-hover');
    var id = e.dataTransfer.getData('text/plain');
    if (!id) { return; }
    var fd = new FormData();
    fd.append('id', id);
    fd.append('hari', sel.getAttribute('data-hari'));
    fd.append('urutan', sel.getAttribute('data-urutan'));
    fetch('../api/jadwal_pindah.php', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ok) {
          var kartu = document.querySelector('.kartu-jadwal[data-id="' + id + '"]');
          if (kartu) {
            kartu.setAttribute('data-hari', sel.getAttribute('data-hari'));
            kartu.setAttribute('data-urutan', sel.getAttribute('data-urutan'));
            var td = sel.parentNode;
            td.innerHTML = '';
            td.appendChild(kartu);
            pesanToast('Jadwal berhasil dipindah.', 'ok');
          }
        } else {
          pesanToast(j.pesan || 'Perpindahan ditolak.', 'salah');
        }
      })
      .catch(function () { pesanToast('Kesalahan jaringan.', 'salah'); });
  });

  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('.hapus-kartu') : null;
    if (!btn) { return; }
    e.preventDefault();
    var id = btn.getAttribute('data-hapus');
    if (!confirm('Hapus jadwal ini dari slot?')) { return; }
    var fd = new FormData();
    fd.append('aksi', 'hapus');
    fd.append('id', id);
    fetch('../api/jadwal_pindah.php', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j.ok) {
          var kartu = document.querySelector('.kartu-jadwal[data-id="' + id + '"]');
          if (kartu) { kartu.remove(); }
          pesanToast('Jadwal dihapus.', 'ok');
        } else {
          pesanToast(j.pesan || 'Gagal menghapus jadwal.', 'salah');
        }
      })
      .catch(function () { pesanToast('Kesalahan jaringan.', 'salah'); });
  });
})();
if (window.lucide) { lucide.createIcons(); }
</script>

<?php require_once '_footer.php'; ?>
