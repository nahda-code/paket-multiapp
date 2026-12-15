<?php
/* ============================================================
 * E-Perpustakaan - admin/perpanjangan.php
 * Persetujuan PERPANJANGAN MANDIRI yang diajukan siswa/guru
 * lewat halaman mandiri.php:
 *   - Tab status (Menunggu / Disetujui / Ditolak / Semua, GET)
 *   - [Setujui]: hanya bila perpus_pinjam.perpanjangan_ke < 1
 *     (maksimal 1x perpanjangan). Jatuh tempo digeser +7 hari.
 *   - [Tolak]: modal catatan -> status Ditolak + catatan.
 *   - Kartu info alur pengajuan mandiri siswa.
 * ============================================================ */
require_once '_init.php';

/* ---------- POST: setujui / tolak ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';
    $id   = isset($_POST['id']) ? (int) $_POST['id'] : 0;

    if ($aksi === 'setujui' && $id > 0) {
        /* Ambil pengajuan + pinjaman terkait */
        $stmt = mysqli_prepare($koneksi,
            "SELECT pp.id, pp.status, pp.pinjam_id, p.perpanjangan_ke, u.nama, b.judul
             FROM perpus_perpanjangan pp
             JOIN perpus_pinjam p ON p.id = pp.pinjam_id
             JOIN users u ON u.id = p.user_id
             JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
             JOIN perpus_buku b ON b.id = e.buku_id
             WHERE pp.id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $pp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$pp) {
            flash_err('Pengajuan perpanjangan tidak ditemukan.');
        } elseif ($pp['status'] !== 'Menunggu') {
            flash_err('Pengajuan ini sudah diproses sebelumnya.');
        } elseif ((int) $pp['perpanjangan_ke'] >= 1) {
            flash_err('Pinjaman <b>' . htmlspecialchars($pp['judul']) . '</b> atas nama <b>' . htmlspecialchars($pp['nama']) .
                      '</b> sudah melewati batas <b>maksimal 1x perpanjangan</b>. Pengajuan tidak dapat disetujui.');
        } else {
            /* Geser jatuh tempo +7 hari dan tandai sudah perpanjang */
            $updP = mysqli_prepare($koneksi,
                "UPDATE perpus_pinjam SET jatuh_tempo = DATE_ADD(jatuh_tempo, INTERVAL 7 DAY), perpanjangan_ke = perpanjangan_ke + 1 WHERE id = ?");
            mysqli_stmt_bind_param($updP, 'i', $pp['pinjam_id']);
            mysqli_stmt_execute($updP);

            $updS = mysqli_prepare($koneksi,
                "UPDATE perpus_perpanjangan SET status = 'Disetujui', admin_id = ? WHERE id = ?");
            mysqli_stmt_bind_param($updS, 'ii', $admin_id, $id);
            mysqli_stmt_execute($updS);

            flash_ok('Perpanjangan <b>' . htmlspecialchars($pp['judul']) . '</b> atas nama <b>' . htmlspecialchars($pp['nama']) .
                     '</b> disetujui. Jatuh tempo digeser +7 hari.');
        }
        header('Location: perpanjangan.php'); exit;
    }

    if ($aksi === 'tolak' && $id > 0) {
        $catatan = isset($_POST['catatan']) ? trim($_POST['catatan']) : '';
        if ($catatan === '') { $catatan = 'Ditolak oleh pustakawan.'; }

        $stmt = mysqli_prepare($koneksi, "SELECT id, status FROM perpus_perpanjangan WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $pp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if (!$pp) {
            flash_err('Pengajuan perpanjangan tidak ditemukan.');
        } elseif ($pp['status'] !== 'Menunggu') {
            flash_err('Pengajuan ini sudah diproses sebelumnya.');
        } else {
            $upd = mysqli_prepare($koneksi,
                "UPDATE perpus_perpanjangan SET status = 'Ditolak', catatan = ?, admin_id = ? WHERE id = ?");
            mysqli_stmt_bind_param($upd, 'sii', $catatan, $admin_id, $id);
            mysqli_stmt_execute($upd);
            flash_ok('Pengajuan perpanjangan ditolak. Catatan: ' . htmlspecialchars($catatan));
        }
        header('Location: perpanjangan.php'); exit;
    }

    header('Location: perpanjangan.php'); exit;
}

/* ---------- Filter tab status (GET) ---------- */
$tab = isset($_GET['tab']) ? $_GET['tab'] : 'menunggu';
if (!in_array($tab, array('menunggu', 'disetujui', 'ditolak', 'semua'), true)) { $tab = 'menunggu'; }

$wTab = "WHERE pp.status = 'Menunggu'";
if ($tab === 'disetujui') { $wTab = "WHERE pp.status = 'Disetujui'"; }
if ($tab === 'ditolak')   { $wTab = "WHERE pp.status = 'Ditolak'"; }
if ($tab === 'semua')     { $wTab = ''; }

/* ---------- Daftar pengajuan ---------- */
$daftar = array();
$res = mysqli_query($koneksi,
    "SELECT pp.id, pp.status, pp.catatan, pp.created_at,
            p.jatuh_tempo, p.perpanjangan_ke,
            u.nama, u.identitas, u.jenis, u.jabatan, k.nama AS kelas_nama,
            e.kode, b.judul
     FROM perpus_perpanjangan pp
     JOIN perpus_pinjam p ON p.id = pp.pinjam_id
     JOIN users u ON u.id = p.user_id
     LEFT JOIN kelas k ON k.id = u.kelas_id
     JOIN perpus_eksemplar e ON e.id = p.eksemplar_id
     JOIN perpus_buku b ON b.id = e.buku_id
     $wTab
     ORDER BY pp.created_at DESC
     LIMIT 300");
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $daftar[] = $r; } }

$jumlahMenunggu = 0;
$qM = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM perpus_perpanjangan WHERE status = 'Menunggu'");
if ($qM) { $jumlahMenunggu = (int) mysqli_fetch_assoc($qM)['c']; }

function badge_status_perpanjangan($status) {
    if ($status === 'Menunggu')  { return badge_pill('Menunggu', 'amber'); }
    if ($status === 'Disetujui') { return badge_pill('Disetujui', 'emerald'); }
    if ($status === 'Ditolak')   { return badge_pill('Ditolak', 'rose'); }
    return badge_pill($status, 'slate');
}

function sub_perpanjangan($r) {
    if ($r['jenis'] === 'Siswa' && $r['kelas_nama'] !== null && $r['kelas_nama'] !== '') { return $r['kelas_nama']; }
    if ($r['jenis'] !== 'Siswa' && $r['jabatan'] !== null && $r['jabatan'] !== '')       { return $r['jabatan']; }
    return ($r['identitas'] !== null && $r['identitas'] !== '') ? $r['identitas'] : '-';
}

function badge_tempo_perpanjangan($jatuh_tempo) {
    if ($jatuh_tempo === null || $jatuh_tempo === '' || $jatuh_tempo === '0000-00-00') {
        return '<span class="badge border-slate-300 text-slate-600 bg-slate-50">-</span>';
    }
    $selisih = (int) floor((strtotime(date('Y-m-d')) - strtotime($jatuh_tempo)) / 86400);
    if ($selisih > 0) {
        return '<span class="badge border-rose-400/40 text-rose-600 bg-rose-400/10"><span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>Terlambat ' . $selisih . ' hr</span>';
    }
    return '<span class="badge border-emerald-400/40 text-emerald-600 bg-emerald-400/10">' . tgl_id($jatuh_tempo, false) . '</span>';
}

$aktif    = 'perpanjangan';
$judul    = 'Perpanjangan Mandiri';
$subjudul = 'Persetujuan pengajuan perpanjangan pinjaman dari halaman Layanan Mandiri siswa/guru';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= DAFTAR PENGAJUAN ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="timer" class="w-5 h-5 text-amber-500"></i> Daftar Pengajuan
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar); ?> pengajuan</span>
        <?php if ($jumlahMenunggu > 0): ?>
        <span class="badge border-amber-400/50 text-amber-600 bg-amber-400/10"><?php echo $jumlahMenunggu; ?> menunggu</span>
        <?php endif; ?>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-perpanjangan" type="text" placeholder="Cari nama / kode / judul..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-amber-400/60 transition-all" />
      </div>
    </div>

    <!-- Tab status -->
    <div class="flex flex-wrap gap-2 mb-4">
      <?php
      $tabs = array(
        'menunggu'  => array('Menunggu',  'amber',   'clock'),
        'disetujui' => array('Disetujui', 'emerald', 'check-circle-2'),
        'ditolak'   => array('Ditolak',   'rose',    'x-circle'),
        'semua'     => array('Semua',     'slate',   'list'),
      );
      foreach ($tabs as $id => $t):
        $warnaKelas = array(
          'amber'   => 'bg-amber-500/10 text-amber-600 border-amber-400/40',
          'emerald' => 'bg-emerald-500/10 text-emerald-600 border-emerald-400/40',
          'rose'    => 'bg-rose-500/10 text-rose-600 border-rose-400/40',
          'slate'   => 'bg-slate-500/10 text-slate-600 border-slate-400/40',
        );
      ?>
      <a href="perpanjangan.php?tab=<?php echo $id; ?>"
         class="h-9 px-3.5 rounded-xl text-xs font-extrabold inline-flex items-center gap-1.5 border transition
                <?php echo $tab === $id
                    ? 'btn-glossy !border-transparent'
                    : $warnaKelas[$t[1]] . ' hover:brightness-105'; ?>">
        <i data-lucide="<?php echo $t[2]; ?>" class="w-3.5 h-3.5"></i> <?php echo $t[0]; ?>
      </a>
      <?php endforeach; ?>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[860px]" id="tabel-perpanjangan">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Diajukan</th>
            <th class="px-3 py-3 font-extrabold">Pemohon</th>
            <th class="px-3 py-3 font-extrabold">Buku</th>
            <th class="px-3 py-3 font-extrabold">Jatuh Tempo</th>
            <th class="px-3 py-3 font-extrabold">Perpanjangan Ke</th>
            <th class="px-3 py-3 font-extrabold">Status</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="7" class="px-3 py-8 text-center text-slate-400">Tidak ada pengajuan perpanjangan pada tab ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar as $d): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3 text-xs text-slate-500 font-semibold whitespace-nowrap"><?php echo format_tanggal($d['created_at']); ?></td>
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800"><?php echo e($d['nama']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e(sub_perpanjangan($d)); ?> (<?php echo e($d['jenis']); ?>)</p>
            </td>
            <td class="px-3 py-3">
              <p class="font-bold text-slate-700 max-w-[220px] truncate" title="<?php echo e($d['judul']); ?>"><?php echo e($d['judul']); ?></p>
              <p class="text-[10px] text-amber-700 font-extrabold"><?php echo e($d['kode']); ?></p>
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo e($d['jatuh_tempo']); ?>"><?php echo badge_tempo_perpanjangan($d['jatuh_tempo']); ?></td>
            <td class="px-3 py-3 text-center font-extrabold <?php echo (int) $d['perpanjangan_ke'] >= 1 ? 'text-rose-600' : 'text-slate-600'; ?>"
                data-nilai="<?php echo (int) $d['perpanjangan_ke']; ?>">
              <?php echo (int) $d['perpanjangan_ke']; ?>x
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo e($d['status']); ?>">
              <?php echo badge_status_perpanjangan($d['status']); ?>
              <?php if ($d['status'] === 'Ditolak' && $d['catatan'] !== null && $d['catatan'] !== ''): ?>
              <p class="text-[10px] text-slate-400 font-semibold mt-1 max-w-[160px] truncate" title="<?php echo e($d['catatan']); ?>"><?php echo e($d['catatan']); ?></p>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3">
              <?php if ($d['status'] === 'Menunggu'): ?>
              <div class="flex items-center justify-end gap-2">
                <?php if ((int) $d['perpanjangan_ke'] < 1): ?>
                <form method="POST" action="perpanjangan.php" onsubmit="return confirm('Setujui perpanjangan buku ini? Jatuh tempo digeser +7 hari.');">
                  <input type="hidden" name="aksi" value="setujui">
                  <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                  <button type="submit" class="h-8 px-3 rounded-lg bg-emerald-500/10 border border-emerald-400/40 text-emerald-600 text-[11px] font-extrabold hover:bg-emerald-500/25 transition inline-flex items-center gap-1">
                    <i data-lucide="check" class="w-3 h-3"></i> Setujui
                  </button>
                </form>
                <?php else: ?>
                <span class="text-[10px] font-bold text-rose-500">Batas 1x tercapai</span>
                <?php endif; ?>
                <button type="button" onclick='bukaModalTolak(<?php echo json_encode(array(
                    'id' => (int) $d['id'], 'nama' => $d['nama'], 'judul' => $d['judul'],
                ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                        class="h-8 px-3 rounded-lg bg-rose-500/10 border border-rose-400/40 text-rose-600 text-[11px] font-extrabold hover:bg-rose-500/25 transition inline-flex items-center gap-1">
                  <i data-lucide="x" class="w-3 h-3"></i> Tolak
                </button>
              </div>
              <?php else: ?>
              <p class="text-[10px] text-slate-300 text-right">-</p>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- ================= KARTU INFO ALUR MANDIRI ================= -->
  <div class="space-y-5">
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-1">
        <i data-lucide="smartphone" class="w-5 h-5 text-sky-500"></i> Alur Pengajuan Mandiri
      </h2>
      <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
        Pengajuan masuk otomatis dari halaman <b>Layanan Mandiri</b> (mandiri.php) yang diakses siswa/guru sendiri.
      </p>
      <div class="space-y-3">
        <div class="flex items-start gap-3 rounded-xl border border-sky-400/30 bg-sky-500/[0.07] px-4 py-3">
          <span class="w-6 h-6 rounded-lg bg-sky-500 text-white text-[11px] font-extrabold flex items-center justify-center shrink-0">1</span>
          <p class="text-[11px] font-semibold text-slate-600 leading-relaxed">Siswa membuka <b>mandiri.php</b>, login dengan akun siswa, lalu menekan tombol <b>Ajukan Perpanjangan</b> pada pinjaman yang aktif.</p>
        </div>
        <div class="flex items-start gap-3 rounded-xl border border-amber-400/30 bg-amber-500/[0.07] px-4 py-3">
          <span class="w-6 h-6 rounded-lg bg-amber-500 text-white text-[11px] font-extrabold flex items-center justify-center shrink-0">2</span>
          <p class="text-[11px] font-semibold text-slate-600 leading-relaxed">Pengajuan berstatus <b>Menunggu</b> muncul di halaman ini (lonceng notifikasi ikut menghitung).</p>
        </div>
        <div class="flex items-start gap-3 rounded-xl border border-emerald-400/30 bg-emerald-500/[0.07] px-4 py-3">
          <span class="w-6 h-6 rounded-lg bg-emerald-500 text-white text-[11px] font-extrabold flex items-center justify-center shrink-0">3</span>
          <p class="text-[11px] font-semibold text-slate-600 leading-relaxed">Pustakawan menekan <b>Setujui</b> (jatuh tempo +7 hari, maksimal 1x per pinjaman) atau <b>Tolak</b> beserta catatan.</p>
        </div>
        <div class="flex items-start gap-3 rounded-xl border border-violet-400/30 bg-violet-500/[0.07] px-4 py-3">
          <span class="w-6 h-6 rounded-lg bg-violet-500 text-white text-[11px] font-extrabold flex items-center justify-center shrink-0">4</span>
          <p class="text-[11px] font-semibold text-slate-600 leading-relaxed">Siswa melihat hasil persetujuan (badge status) langsung di halaman mandiri miliknya.</p>
        </div>
      </div>
    </div>

    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3">
        <i data-lucide="shield-alert" class="w-5 h-5 text-rose-500"></i> Aturan Perpanjangan
      </h2>
      <ul class="text-[11px] text-slate-600 font-medium space-y-2.5 leading-relaxed">
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Maksimal <b>1x perpanjangan</b> per pinjaman (kolom "Perpanjangan Ke").</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Disetujui = jatuh tempo digeser <b>+7 hari</b> dari jatuh tempo lama.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Pengajuan hanya bisa dibuat saat pinjaman masih berstatus <b>Dipinjam</b>.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Buku yang sudah terlambat tetap dapat diajukan; putusan ada di pustakawan.</li>
      </ul>
    </div>
  </div>
</div>

<!-- ================= MODAL TOLAK ================= -->
<div id="modal-tolak" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-tolak')">
  <div class="modal-kartu" style="max-width:440px">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="x-circle" class="w-4 h-4 text-rose-600"></i> Tolak Perpanjangan
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-tolak')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="perpanjangan.php">
      <div class="modal-isi space-y-3.5">
        <input type="hidden" name="aksi" value="tolak">
        <input type="hidden" name="id" id="tolak-id" value="0">
        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
          <p class="text-xs font-bold text-slate-700" id="tolak-nama">-</p>
          <p class="text-[11px] text-slate-500 font-semibold mt-0.5" id="tolak-judul">-</p>
        </div>
        <div>
          <label class="lbl">Catatan Penolakan</label>
          <textarea name="catatan" id="tolak-catatan" rows="3" class="inp" placeholder="mis. Buku sedang dibutuhkan untuk koleksi wajib / silakan kembalikan dulu..."></textarea>
          <p class="text-[10px] text-slate-400 font-semibold mt-1">Catatan tampil di halaman mandiri pemohon.</p>
        </div>
        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-tolak')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 rounded-xl bg-gradient-to-b from-rose-500 to-rose-600 text-white text-sm font-extrabold shadow-lg shadow-rose-500/30 flex items-center justify-center gap-2 hover:brightness-110 transition">
            <i data-lucide="x" class="w-4 h-4"></i> Tolak Pengajuan
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-perpanjangan', cari: '#cari-perpanjangan', kolomNoSort: [6], perHalaman: [10, 25, 50, 0], awal: 10 });

/* ---------- Modal tolak ---------- */
function bukaModalTolak(d) {
  document.getElementById('tolak-id').value = d.id;
  document.getElementById('tolak-nama').textContent = 'Pemohon: ' + d.nama;
  document.getElementById('tolak-judul').textContent = 'Buku: ' + d.judul;
  document.getElementById('tolak-catatan').value = '';
  bukaModal('modal-tolak');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
