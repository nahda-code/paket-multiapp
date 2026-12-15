<?php
/* ============================================================
 * E-PRESENSI - admin/izin.php
 * VERIFIKASI IZIN ONLINE (pengajuan dari portal orang tua):
 *   - Tab status: Menunggu (default) / Disetujui / Ditambahkan /
 *     Ditolak / Semua
 *   - Aksi bila status Menunggu:
 *       Setujui -> upsert presensi_log tanggal tersebut
 *       (status_harian = jenis izin) + izin jadi "Disetujui"
 *       Tolak   -> izin jadi "Ditolak" (log tidak berubah)
 *   - Foto surat (thumb) dibuka besar lewat modal
 *   - Kartu info alur portal orang tua
 * ============================================================ */
require_once '_init.php';

/* ---------- Validasi tab status ---------- */
$status_tab = isset($_GET['status']) ? trim($_GET['status']) : 'Menunggu';
if (!in_array($status_tab, array('Menunggu', 'Disetujui', 'Ditambahkan', 'Ditolak', 'Semua'), true)) {
    $status_tab = 'Menunggu';
}

/* ============================================================
 * AKSI POST (pola POST-Redirect-GET + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $id   = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
    $kembali = 'izin.php?status=' . urlencode($status_tab);

    if ($aksi === 'setujui' || $aksi === 'tolak') {
        $stmt = mysqli_prepare($koneksi,
            "SELECT i.id, i.user_id, i.tanggal, i.jenis, i.status, u.nama
             FROM presensi_izin i
             JOIN users u ON u.id = i.user_id
             WHERE i.id = ?
             LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $izin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$izin) {
            flash_err('Data izin tidak ditemukan.');
            header('Location: ' . $kembali); exit;
        }
        if ($izin['status'] !== 'Menunggu') {
            flash_err('Pengajuan ini sudah diproses sebelumnya (status: <b>' . e($izin['status']) . '</b>).');
            header('Location: ' . $kembali); exit;
        }

        if ($aksi === 'tolak') {
            $upd = mysqli_prepare($koneksi,
                "UPDATE presensi_izin SET status = 'Ditolak', admin_id = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'ii', $admin_id, $id);
            mysqli_stmt_execute($upd);
            flash_ok('Pengajuan izin <b>' . e($izin['nama']) . '</b> tanggal ' . tgl_id($izin['tanggal'], false) . ' <b>DITOLAK</b>. Status harian siswa tidak berubah.');
            header('Location: ' . $kembali); exit;
        }

        /* ---------- SETUJUI: upsert log + ubah status izin ---------- */
        $stmt = mysqli_prepare($koneksi, "SELECT id FROM presensi_log WHERE user_id = ? AND tanggal = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'is', $izin['user_id'], $izin['tanggal']);
        mysqli_stmt_execute($stmt);
        $log = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($log) {
            /* Log sudah ada (mis. hasil scan): hanya status_harian yang diganti */
            $upd = mysqli_prepare($koneksi, "UPDATE presensi_log SET status_harian = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'si', $izin['jenis'], $log['id']);
            mysqli_stmt_execute($upd);
        } else {
            $insLog = mysqli_prepare($koneksi,
                "INSERT INTO presensi_log (user_id, tanggal, status_harian, sumber)
                 VALUES (?, ?, ?, 'Manual')");
            mysqli_stmt_bind_param($insLog, 'iss', $izin['user_id'], $izin['tanggal'], $izin['jenis']);
            mysqli_stmt_execute($insLog);
        }

        $upd = mysqli_prepare($koneksi,
            "UPDATE presensi_izin SET status = 'Disetujui', admin_id = ? WHERE id = ?");
        mysqli_stmt_bind_param($upd, 'ii', $admin_id, $id);
        mysqli_stmt_execute($upd);

        $labelJenis = ($izin['jenis'] === 'S') ? 'Sakit (S)' : (($izin['jenis'] === 'I') ? 'Izin (I)' : 'Alpa (A)');
        flash_ok('Pengajuan izin <b>' . e($izin['nama']) . '</b> tanggal ' . tgl_id($izin['tanggal'], false) . ' <b>DISETUJUI</b>. Status harian siswa otomatis menjadi <b>' . $labelJenis . '</b>.');
        header('Location: ' . $kembali); exit;
    }

    header('Location: ' . $kembali); exit;
}

/* ============================================================
 * DATA UNTUK TAMPILAN
 * ============================================================ */
$izin_list = array();
if ($status_tab === 'Semua') {
    $res = mysqli_query($koneksi,
        "SELECT i.*, u.nama, u.identitas, u.foto AS foto_siswa, u.kelas_id, k.nama AS kelas_nama,
                ad.nama AS verifikator
         FROM presensi_izin i
         JOIN users u ON u.id = i.user_id
         LEFT JOIN kelas k ON k.id = u.kelas_id
         LEFT JOIN admins ad ON ad.id = i.admin_id
         ORDER BY FIELD(i.status, 'Menunggu', 'Ditambahkan', 'Disetujui', 'Ditolak'), i.tanggal DESC, i.id DESC
         LIMIT 300");
} else {
    $stmt = mysqli_prepare($koneksi,
        "SELECT i.*, u.nama, u.identitas, u.foto AS foto_siswa, u.kelas_id, k.nama AS kelas_nama,
                ad.nama AS verifikator
         FROM presensi_izin i
         JOIN users u ON u.id = i.user_id
         LEFT JOIN kelas k ON k.id = u.kelas_id
         LEFT JOIN admins ad ON ad.id = i.admin_id
         WHERE i.status = ?
         ORDER BY i.tanggal DESC, i.id DESC
         LIMIT 300");
    mysqli_stmt_bind_param($stmt, 's', $status_tab);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
}
while ($r = mysqli_fetch_assoc($res)) { $izin_list[] = $r; }

/* Badge jenis izin */
function badge_jenis_izin($jenis) {
    if ($jenis === 'S') { return badge_pill('Sakit (S)', 'amber'); }
    if ($jenis === 'I') { return badge_pill('Izin (I)', 'sky'); }
    return badge_pill('Alpa (A)', 'rose');
}

/* Badge status pengajuan */
function badge_status_izin($status) {
    if ($status === 'Menunggu')   { return badge_pill('Menunggu', 'amber'); }
    if ($status === 'Disetujui')  { return badge_pill('Disetujui', 'emerald'); }
    if ($status === 'Ditambahkan'){ return badge_pill('Ditambahkan', 'sky'); }
    return badge_pill('Ditolak', 'rose');
}

$tab_definisi = array(
    'Menunggu'    => array('label' => 'Menunggu',    'ikon' => 'hourglass'),
    'Disetujui'   => array('label' => 'Disetujui',   'ikon' => 'check-circle-2'),
    'Ditambahkan' => array('label' => 'Ditambahkan', 'ikon' => 'clipboard-check'),
    'Ditolak'     => array('label' => 'Ditolak',     'ikon' => 'x-circle'),
    'Semua'       => array('label' => 'Semua',       'ikon' => 'layers'),
);

$aktif    = 'izin';
$judul    = 'Izin Online & Verifikasi';
$subjudul = 'Verifikasi pengajuan izin siswa dari portal orang tua - ' . $status_tab;
require_once '_header.php';
?>

<!-- ---------- KARTU INFO ALUR PORTAL ORANG TUA ---------- -->
<div class="glass rounded-2xl p-4 sm:p-5 mb-5">
  <div class="flex flex-wrap items-start gap-3">
    <span class="w-10 h-10 rounded-xl bg-sky-500/10 border border-sky-500/25 flex items-center justify-center shrink-0">
      <i data-lucide="route" class="w-5 h-5 text-sky-600"></i>
    </span>
    <div class="flex-1 min-w-[240px]">
      <p class="text-xs font-extrabold text-slate-800">Alur Pengajuan Izin Online</p>
      <p class="text-[11px] text-slate-500 font-semibold mt-1 leading-relaxed">
        1. Orang tua mengajukan lewat <b>portal_ortu.php</b> (akun wali) lengkap dengan foto surat &rarr;
        2. Pengajuan masuk tab <b>Menunggu</b> + lonceng notifikasi &rarr;
        3. Wali kelas / kesiswaan menyetujui &rarr; 4. Status harian siswa pada tanggal itu otomatis menjadi S / I / A dan pengajuan berpindah ke tab <b>Disetujui</b>.
      </p>
    </div>
  </div>
</div>

<!-- ---------- TAB STATUS ---------- -->
<div class="glass rounded-2xl p-2 mb-5 flex flex-wrap gap-1.5">
  <?php foreach ($tab_definisi as $kunci => $t): ?>
  <a href="izin.php?status=<?php echo urlencode($kunci); ?>"
     class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-extrabold transition <?php echo $status_tab === $kunci ? 'btn-glossy' : 'hover:bg-slate-100 text-slate-600'; ?>">
    <i data-lucide="<?php echo $t['ikon']; ?>" class="w-3.5 h-3.5"></i> <?php echo $t['label']; ?>
  </a>
  <?php endforeach; ?>
</div>

<!-- ---------- TABEL IZIN ---------- -->
<div class="glass rounded-2xl p-5 sm:p-6">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <h2 class="font-extrabold flex items-center gap-2 text-slate-800">
      <i data-lucide="file-check" class="w-5 h-5 text-sky-600"></i> Daftar Pengajuan
      <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($izin_list); ?> pengajuan</span>
    </h2>
    <div class="relative">
      <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
      <input id="cari-izin" type="text" placeholder="Cari nama / kelas / catatan..."
             class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-sky-400/60 transition-all" />
    </div>
  </div>

  <div class="overflow-x-auto">
    <table class="w-full text-sm min-w-[980px]" id="tabel-izin">
      <thead>
        <tr class="text-[10px] uppercase tracking-wider text-slate-500">
          <th class="px-3 py-3 font-extrabold">Tanggal</th>
          <th class="px-3 py-3 font-extrabold">Nama</th>
          <th class="px-3 py-3 font-extrabold">Jenis</th>
          <th class="px-3 py-3 font-extrabold">Sumber</th>
          <th class="px-3 py-3 font-extrabold">Keterangan</th>
          <th class="px-3 py-3 font-extrabold">Foto Surat</th>
          <th class="px-3 py-3 font-extrabold">Status</th>
          <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (count($izin_list) === 0): ?>
        <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Tidak ada pengajuan izin pada tab ini.</td></tr>
        <?php endif; ?>
        <?php foreach ($izin_list as $i): ?>
        <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
          <td class="px-3 py-3 font-bold text-slate-700 whitespace-nowrap" data-nilai="<?php echo e($i['tanggal']); ?>">
            <?php echo e(tgl_id($i['tanggal'], false)); ?>
            <span class="block text-[9px] text-slate-400 font-semibold">diajukan <?php echo e(format_tanggal($i['created_at'])); ?></span>
          </td>
          <td class="px-3 py-3">
            <p class="font-bold text-slate-800 leading-tight"><?php echo e($i['nama']); ?></p>
            <p class="text-[10px] text-slate-400 font-semibold"><?php echo e(($i['kelas_nama'] !== null && $i['kelas_nama'] !== '') ? $i['kelas_nama'] : (string) $i['identitas']); ?></p>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($i['jenis']); ?>"><?php echo badge_jenis_izin($i['jenis']); ?></td>
          <td class="px-3 py-3"><span class="text-[11px] font-bold text-slate-500"><?php echo e($i['sumber']); ?></span></td>
          <td class="px-3 py-3 text-xs text-slate-600 max-w-[240px]"><?php echo e((string) $i['keterangan'] !== '' ? $i['keterangan'] : '-'); ?></td>
          <td class="px-3 py-3">
            <?php if ((string) $i['foto'] !== ''): ?>
            <img src="../<?php echo e($i['foto']); ?>" alt="foto surat" onclick="bukaFoto(this.src)"
                 class="w-11 h-11 rounded-xl object-cover ring-2 ring-white shadow cursor-pointer hover:ring-emerald-300 transition">
            <?php else: ?>
            <span class="text-[10px] text-slate-400 font-semibold">-</span>
            <?php endif; ?>
          </td>
          <td class="px-3 py-3" data-nilai="<?php echo e($i['status']); ?>"><?php echo badge_status_izin($i['status']); ?></td>
          <td class="px-3 py-3">
            <?php if ($i['status'] === 'Menunggu'): ?>
            <div class="flex items-center justify-end gap-2">
              <form method="POST" action="izin.php" onsubmit="return confirm('Setujui izin ini? Status harian siswa pada tanggal itu akan diubah otomatis.');">
                <input type="hidden" name="aksi" value="setujui">
                <input type="hidden" name="id" value="<?php echo (int) $i['id']; ?>">
                <button type="submit" title="Setujui pengajuan"
                        class="h-8 px-2.5 rounded-lg bg-emerald-500/10 border border-emerald-400/30 text-emerald-700 text-[11px] font-extrabold flex items-center gap-1 hover:bg-emerald-500/25 transition">
                  <i data-lucide="check" class="w-3.5 h-3.5"></i> Setujui
                </button>
              </form>
              <form method="POST" action="izin.php" onsubmit="return confirm('Tolak pengajuan izin ini?');">
                <input type="hidden" name="aksi" value="tolak">
                <input type="hidden" name="id" value="<?php echo (int) $i['id']; ?>">
                <button type="submit" title="Tolak pengajuan"
                        class="h-8 px-2.5 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-700 text-[11px] font-extrabold flex items-center gap-1 hover:bg-rose-500/25 transition">
                  <i data-lucide="x" class="w-3.5 h-3.5"></i> Tolak
                </button>
              </form>
            </div>
            <?php else: ?>
            <p class="text-[10px] text-slate-400 font-semibold text-right">
              oleh: <?php echo ($i['verifikator'] !== null && $i['verifikator'] !== '') ? e($i['verifikator']) : '-'; ?>
            </p>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ================= MODAL FOTO SURAT ================= -->
<div id="modal-foto" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-foto')">
  <div class="modal-kartu !max-w-lg">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="image" class="w-4 h-4 text-sky-600"></i> Foto Surat Keterangan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-foto')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi">
      <img id="modal-foto-img" src="" alt="foto surat" class="w-full rounded-xl border border-slate-200">
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-izin',
  cari: '#cari-izin',
  kolomNoSort: [5, 7],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Foto surat besar lewat modal ---------- */
function bukaFoto(src) {
  document.getElementById('modal-foto-img').src = src;
  bukaModal('modal-foto');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require_once '_footer.php'; ?>
