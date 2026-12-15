<?php
/* ============================================================
 * SIAKAD - admin/portofolio.php
 * ------------------------------------------------------------
 * PORTOFOLIO KARYA DIGITAL SISWA (siakad_portofolio):
 *   - Form: kelas -> siswa (tergantung kelas via JS), mapel
 *     opsional, judul, deskripsi, foto.
 *   - Foto dikompres di browser (assets/app.js -> kompresFoto,
 *     <= 250 KB) lalu dikirim sebagai hidden base64; server
 *     decode + validasi getimagesizefromstring + maks 300 KB,
 *     simpan ke ../uploads/portofolio/.
 *   - Galeri DataTable: thumbnail, judul, siswa, mapel, tanggal,
 *     aksi Lihat (modal gambar + deskripsi) / Hapus (unlink aman
 *     + DELETE).
 * Semua peran aplikasi boleh (admin / kurikulum / guru).
 * ============================================================ */
require_once '_init.php';

$taAktif = array('id' => 0, 'nama' => 'Belum diatur', 'semester' => 'Ganjil');
$rTA = mysqli_query($koneksi, "SELECT id, nama, semester FROM tahun_ajaran WHERE aktif = 1 ORDER BY id DESC LIMIT 1");
if ($rTA && ($rowTA = mysqli_fetch_assoc($rTA))) { $taAktif = $rowTA; }
$taId = (int) $taAktif['id'];

/* ============================================================
 * AKSI POST (PRG + flash)
 * ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Simpan portofolio ---------- */
    if ($aksi === 'simpan') {
        $userId    = (int) (isset($_POST['user_id']) ? $_POST['user_id'] : 0);
        $mapelId   = (int) (isset($_POST['mapel_id']) ? $_POST['mapel_id'] : 0);
        $judul     = trim(isset($_POST['judul']) ? $_POST['judul'] : '');
        $deskripsi = trim(isset($_POST['deskripsi']) ? $_POST['deskripsi'] : '');
        $b64       = trim(isset($_POST['foto_b64']) ? (string) $_POST['foto_b64'] : '');

        if ($judul === '') {
            flash_err('Judul karya wajib diisi.');
            header('Location: portofolio.php');
            exit;
        }
        if (strlen($judul) > 150) { $judul = substr($judul, 0, 150); }
        if (strlen($deskripsi) > 255) { $deskripsi = substr($deskripsi, 0, 255); }

        /* siswa harus ada */
        $siswa = null;
        $qS = mysqli_prepare($koneksi, "SELECT id, nama FROM users WHERE id = ? AND jenis = 'Siswa' LIMIT 1");
        mysqli_stmt_bind_param($qS, 'i', $userId);
        mysqli_stmt_execute($qS);
        $siswa = mysqli_fetch_assoc(mysqli_stmt_get_result($qS));
        if (!$siswa) {
            flash_err('Siswa tidak ditemukan.');
            header('Location: portofolio.php');
            exit;
        }

        /* mapel opsional */
        $mapelDb = null;
        if ($mapelId > 0) {
            $qM = mysqli_prepare($koneksi, "SELECT id FROM siakad_mapel WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($qM, 'i', $mapelId);
            mysqli_stmt_execute($qM);
            if (mysqli_fetch_assoc(mysqli_stmt_get_result($qM))) { $mapelDb = $mapelId; }
        }

        /* decode foto base64 hasil kompresi browser */
        if ($b64 === '' || strpos($b64, 'data:image/') !== 0) {
            flash_err('Foto karya belum dipilih / gagal dikompres di browser.');
            header('Location: portofolio.php');
            exit;
        }
        $potongan = explode(',', $b64, 2);
        if (count($potongan) < 2) {
            flash_err('Format foto tidak dikenali.');
            header('Location: portofolio.php');
            exit;
        }
        $bin  = base64_decode($potongan[1], true);
        $info = ($bin !== false && $bin !== '') ? @getimagesizefromstring($bin) : false;
        if ($info === false) {
            flash_err('Isi foto tidak valid (bukan gambar).');
            header('Location: portofolio.php');
            exit;
        }
        if (strlen($bin) > 300 * 1024) {
            flash_err('Ukuran foto melebihi 300 KB setelah kompresi. Coba foto yang lebih kecil.');
            header('Location: portofolio.php');
            exit;
        }

        /* simpan file ke uploads/portofolio */
        $dir = dirname(__DIR__) . '/uploads/portofolio';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
        $path = $dir . '/' . $nama;
        if (@file_put_contents($path, $bin) === false) {
            flash_err('Gagal menyimpan file foto ke folder uploads/portofolio.');
            header('Location: portofolio.php');
            exit;
        }

        $fileDb = 'uploads/portofolio/' . $nama;
        $ins = mysqli_prepare($koneksi,
            "INSERT INTO siakad_portofolio (user_id, mapel_id, judul, deskripsi, file, admin_id)
             VALUES (?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($ins, 'iisssi', $userId, $mapelDb, $judul, $deskripsi, $fileDb, $admin_id);
        if (mysqli_stmt_execute($ins)) {
            flash_ok('Karya <b>' . e($judul) . '</b> milik ' . e($siswa['nama']) . ' berhasil ditambahkan ke portofolio.');
        } else {
            @unlink($path);
            flash_err('Gagal menyimpan portofolio ke database.');
        }
        header('Location: portofolio.php');
        exit;
    }

    /* ---------- Hapus portofolio ---------- */
    if ($aksi === 'hapus') {
        $id = (int) (isset($_POST['id']) ? $_POST['id'] : 0);
        $row = null;
        $q = mysqli_prepare($koneksi, "SELECT id, judul, file FROM siakad_portofolio WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$row) {
            flash_err('Karya portofolio tidak ditemukan.');
        } else {
            /* unlink aman lewat helper hapus_foto (cek path di dalam folder aplikasi) */
            hapus_foto($row['file']);
            $del = mysqli_prepare($koneksi, "DELETE FROM siakad_portofolio WHERE id = ?");
            mysqli_stmt_bind_param($del, 'i', $id);
            if (mysqli_stmt_execute($del)) {
                flash_ok('Karya <b>' . e($row['judul']) . '</b> berhasil dihapus dari portofolio.');
            } else {
                flash_err('Gagal menghapus data portofolio.');
            }
        }
        header('Location: portofolio.php');
        exit;
    }

    header('Location: portofolio.php');
    exit;
}

/* ============================================================
 * DATA MASTER + GALERI
 * ============================================================ */
$daftar_kelas = array();
$siswaPerKelas = array();
if ($taId > 0) {
    $rK = mysqli_query($koneksi, "SELECT id, nama FROM kelas WHERE tahun_ajaran_id = " . $taId . " ORDER BY nama ASC");
    if ($rK) { while ($row = mysqli_fetch_assoc($rK)) { $daftar_kelas[] = $row; } }

    $rSi = mysqli_query($koneksi,
        "SELECT ka.kelas_id, u.id, u.nama
         FROM kelas_anggota ka
         JOIN users u ON u.id = ka.user_id AND u.jenis = 'Siswa'
         WHERE ka.is_current = 1 AND ka.kelas_id IN (SELECT id FROM kelas WHERE tahun_ajaran_id = " . $taId . ")
         ORDER BY u.nama ASC");
    if ($rSi) {
        while ($row = mysqli_fetch_assoc($rSi)) {
            $siswaPerKelas[(int) $row['kelas_id']][] = array('id' => (int) $row['id'], 'nama' => $row['nama']);
        }
    }
}

$daftar_mapel = array();
$rM = mysqli_query($koneksi, "SELECT id, kode, nama, warna FROM siakad_mapel ORDER BY nama ASC");
if ($rM) { while ($row = mysqli_fetch_assoc($rM)) { $daftar_mapel[] = $row; } }

$galeri = array();
$rG = mysqli_query($koneksi,
    "SELECT p.id, p.judul, p.deskripsi, p.file, p.created_at,
            u.id AS user_id, u.nama AS siswa, u.identitas,
            m.nama AS mapel, m.kode AS mapel_kode, m.warna,
            a.nama AS admin
     FROM siakad_portofolio p
     JOIN users u        ON u.id = p.user_id
     LEFT JOIN siakad_mapel m ON m.id = p.mapel_id
     LEFT JOIN admins a  ON a.id = p.admin_id
     ORDER BY p.created_at DESC, p.id DESC
     LIMIT 300");
if ($rG) { while ($row = mysqli_fetch_assoc($rG)) { $galeri[] = $row; } }

$aktif    = 'portofolio';
$judul    = 'Portofolio Karya';
$subjudul = 'Karya digital siswa: foto karya terkompresi otomatis di browser (<= 250 KB) + galeri publikasi';
require_once '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= FORM UPLOAD ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6">
    <h2 class="font-extrabold flex items-center gap-2 mb-1">
      <i data-lucide="folder-open" class="w-5 h-5 text-cyan-600"></i> Tambah Karya
    </h2>
    <p class="text-xs text-slate-500 font-medium mb-4">Foto dikompres otomatis di browser hingga &le; 250 KB sebelum dikirim.</p>

    <form method="POST" action="portofolio.php" id="form-porto" autocomplete="off">
      <input type="hidden" name="aksi" value="simpan">
      <input type="hidden" name="foto_b64" id="foto-b64">
      <input type="hidden" name="kelas_pilih" id="kelas-pilih">

      <div class="space-y-3">
        <div>
          <label class="lbl">Kelas (TA aktif)</label>
          <select name="kelas" id="f-kelas" class="inp" required>
            <option value="">Pilih kelas</option>
            <?php foreach ($daftar_kelas as $k): ?>
            <option value="<?php echo (int) $k['id']; ?>"><?php echo e($k['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label class="lbl">Siswa</label>
          <select name="user_id" id="f-siswa" class="inp" required disabled>
            <option value="">Pilih kelas dulu</option>
          </select>
        </div>

        <div>
          <label class="lbl">Mapel (opsional)</label>
          <select name="mapel_id" class="inp">
            <option value="0">Tanpa mapel</option>
            <?php foreach ($daftar_mapel as $mp): ?>
            <option value="<?php echo (int) $mp['id']; ?>"><?php echo e($mp['kode'] . ' - ' . $mp['nama']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label class="lbl">Judul Karya</label>
          <input type="text" name="judul" required maxlength="150" placeholder="mis. Robot Line Follower Mini" class="inp" />
        </div>

        <div>
          <label class="lbl">Deskripsi (opsional)</label>
          <textarea name="deskripsi" rows="2" maxlength="255" placeholder="Ceritakan karya siswa secara singkat..." class="inp"></textarea>
        </div>

        <div>
          <label class="lbl">Foto Karya</label>
          <input type="file" id="f-foto" accept="image/*" required
                 class="w-full text-xs file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-cyan-500/10 file:text-cyan-700 file:font-extrabold file:cursor-pointer" />
          <div id="preview-wrap" class="hidden mt-3">
            <img id="preview-foto" alt="Pratinjau karya" class="w-full max-h-56 object-cover rounded-xl border border-slate-200" />
            <p class="text-[10px] text-slate-400 font-bold mt-1.5 flex items-center gap-1">
              <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-500"></i>
              <span id="info-kompres">Siap dikirim</span>
            </p>
          </div>
        </div>

        <button type="submit" id="btn-simpan" class="w-full h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
          <i data-lucide="upload-cloud" class="w-4 h-4"></i> Unggah Karya
        </button>
      </div>
    </form>

    <!-- Kartu info kompresi -->
    <div class="mt-4 rounded-xl border border-cyan-200 bg-cyan-500/5 p-3.5">
      <p class="text-[11px] font-extrabold text-cyan-700 flex items-center gap-1.5 mb-1">
        <i data-lucide="image-down" class="w-4 h-4"></i> Kompresi otomatis di browser
      </p>
      <p class="text-[10.5px] text-slate-500 font-semibold leading-relaxed">
        Foto asli apa pun ukurannya akan diperkecil &amp; dijadikan JPEG &le; 250 KB oleh browser sebelum diunggah -
        hemat kuota dan cepat. Server tetap memvalidasi gambar &amp; batas 300 KB.
      </p>
    </div>
  </div>

  <!-- ================= GALERI ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="images" class="w-5 h-5 text-cyan-600"></i> Galeri Karya
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($galeri); ?> karya</span>
      </h2>
      <div class="relative">
        <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
        <input id="cari-porto" type="text" placeholder="Cari judul / siswa / mapel..."
               class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-cyan-400/60 transition-all" />
      </div>
    </div>

    <div class="overflow-x-auto">
      <table id="tabel-porto" class="w-full text-sm min-w-[700px]">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold w-16">Foto</th>
            <th class="px-3 py-3 font-extrabold">Judul</th>
            <th class="px-3 py-3 font-extrabold">Siswa</th>
            <th class="px-3 py-3 font-extrabold">Mapel</th>
            <th class="px-3 py-3 font-extrabold">Tanggal</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($galeri) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="6" class="px-3 py-8 text-center text-slate-400">Belum ada karya pada portofolio.</td></tr>
          <?php endif; ?>
          <?php foreach ($galeri as $p):
              $wr = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $p['warna']) ? $p['warna'] : '#6366F1';
              $srcFile = '../' . $p['file'];
              $dataJson = json_encode(array(
                  'judul' => $p['judul'], 'deskripsi' => ($p['deskripsi'] === null ? '' : $p['deskripsi']),
                  'siswa' => $p['siswa'], 'mapel' => ($p['mapel'] === null ? '-' : $p['mapel']),
                  'admin' => ($p['admin'] === null ? '-' : $p['admin']), 'file' => $srcFile,
              ), JSON_HEX_APOS | JSON_HEX_QUOT);
          ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-2.5">
              <img src="<?php echo e($srcFile); ?>" alt="<?php echo e($p['judul']); ?>"
                   class="w-12 h-12 rounded-lg object-cover border border-slate-200 bg-slate-100"
                   onerror="this.src='data:image/svg+xml;utf8,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2248%22 height=%2248%22%3E%3Crect width=%2248%22 height=%2248%22 fill=%22%23e2e8f0%22/%3E%3C/svg%3E'" />
            </td>
            <td class="px-3 py-2.5">
              <p class="text-xs font-extrabold text-slate-700"><?php echo e($p['judul']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold truncate max-w-[220px]"><?php echo e($p['deskripsi'] !== null ? $p['deskripsi'] : ''); ?></p>
            </td>
            <td class="px-3 py-2.5">
              <p class="text-xs font-bold text-slate-700"><?php echo e($p['siswa']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo e($p['identitas'] !== null ? $p['identitas'] : '-'); ?></p>
            </td>
            <td class="px-3 py-2.5">
              <?php if ($p['mapel'] !== null): ?>
              <span class="badge" style="background:<?php echo e($wr); ?>1A; color:<?php echo e($wr); ?>; border-color:<?php echo e($wr); ?>55"><?php echo e($p['mapel']); ?></span>
              <?php else: ?>
              <span class="text-xs text-slate-400 font-semibold">-</span>
              <?php endif; ?>
            </td>
            <td class="px-3 py-2.5 text-xs font-semibold text-slate-500 whitespace-nowrap"><?php echo e(format_tanggal($p['created_at'], false)); ?></td>
            <td class="px-3 py-2.5">
              <div class="flex items-center justify-end gap-2">
                <button type="button" title="Lihat karya" data-lihat='<?php echo e($dataJson); ?>'
                        class="lihat-karya w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                  <i data-lucide="eye" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="portofolio.php" onsubmit="return confirm('Yakin hapus karya ini? File fotonya juga dihapus.');">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                  <button type="submit" title="Hapus karya" class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ================= MODAL LIHAT KARYA ================= -->
<div id="modal-lihat" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-lihat')">
  <div class="modal-kartu !max-w-xl">
    <div class="modal-kepala">
      <h3 class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="eye" class="w-4 h-4 text-sky-600"></i> <span id="lihat-judul">Karya</span>
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-lihat')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <div class="modal-isi space-y-3">
      <img id="lihat-gambar" src="" alt="Foto karya" class="w-full rounded-xl border border-slate-200 max-h-[46vh] object-contain bg-slate-50" />
      <p id="lihat-deskripsi" class="text-xs text-slate-600 font-semibold leading-relaxed"></p>
      <div class="flex flex-wrap gap-2 pt-1">
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><i data-lucide="user-round" class="w-3 h-3"></i> <span id="lihat-siswa"></span></span>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><i data-lucide="book-marked" class="w-3 h-3"></i> <span id="lihat-mapel"></span></span>
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><i data-lucide="cloud-upload" class="w-3 h-3"></i> Unggah: <span id="lihat-admin"></span></span>
      </div>
      <a id="lihat-buka" href="#" target="_blank" rel="noopener"
         class="inline-flex items-center gap-1.5 h-9 px-3 rounded-lg glass glass-hover text-[11px] font-extrabold text-slate-700">
        <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Buka gambar ukuran penuh
      </a>
    </div>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({ tabel: '#tabel-porto', cari: '#cari-porto', kolomNoSort: [0, 5], awal: 10 });

/* ---------- Siswa tergantung kelas ---------- */
var siswaPerKelas = <?php echo json_encode($siswaPerKelas); ?>;
var selKelas = document.getElementById('f-kelas');
var selSiswa = document.getElementById('f-siswa');

function isiSiswa() {
  var kid = parseInt(selKelas.value, 10);
  selSiswa.innerHTML = '';
  document.getElementById('kelas-pilih').value = selKelas.value;
  if (!kid || !siswaPerKelas[kid] || siswaPerKelas[kid].length === 0) {
    selSiswa.innerHTML = '<option value="">Tidak ada siswa / pilih kelas dulu</option>';
    selSiswa.disabled = true;
    return;
  }
  selSiswa.disabled = false;
  selSiswa.innerHTML = '<option value="">Pilih siswa</option>';
  siswaPerKelas[kid].forEach(function (s) {
    var opt = document.createElement('option');
    opt.value = s.id;
    opt.textContent = s.nama;
    selSiswa.appendChild(opt);
  });
}
selKelas.addEventListener('change', isiSiswa);

/* ---------- Kompres foto di browser (app.js -> kompresFoto) ---------- */
var inputFoto = document.getElementById('f-foto');
inputFoto.addEventListener('change', function () {
  var file = inputFoto.files && inputFoto.files[0] ? inputFoto.files[0] : null;
  if (!file) { return; }
  pesanToast('Mengompres foto...', '');
  kompresFoto(file, function (dataURL) {
    if (!dataURL) {
      pesanToast('Gagal membaca foto.', 'salah');
      inputFoto.value = '';
      return;
    }
    document.getElementById('foto-b64').value = dataURL;
    var ukuranKB = Math.round((dataURL.length - 'data:image/jpeg;base64,'.length) * 0.75 / 1024);
    document.getElementById('preview-wrap').classList.remove('hidden');
    document.getElementById('preview-foto').src = dataURL;
    document.getElementById('info-kompres').textContent = 'Siap dikirim - ' + ukuranKB + ' KB (JPEG terkompres)';
    pesanToast('Foto siap: ' + ukuranKB + ' KB.', 'ok');
  }, 250);
});

/* Validasi ringan sebelum kirim */
document.getElementById('form-porto').addEventListener('submit', function (e) {
  if (document.getElementById('foto-b64').value === '') {
    e.preventDefault();
    pesanToast('Pilih foto karya terlebih dahulu (menunggu kompresi).', 'salah');
  }
});

/* ---------- Modal lihat karya ---------- */
document.querySelectorAll('.lihat-karya').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var d = JSON.parse(btn.getAttribute('data-lihat'));
    document.getElementById('lihat-judul').textContent = d.judul;
    document.getElementById('lihat-gambar').src = d.file;
    document.getElementById('lihat-deskripsi').textContent = d.deskripsi !== '' ? d.deskripsi : '(Tanpa deskripsi)';
    document.getElementById('lihat-siswa').textContent = d.siswa;
    document.getElementById('lihat-mapel').textContent = d.mapel;
    document.getElementById('lihat-admin').textContent = d.admin;
    document.getElementById('lihat-buka').href = d.file;
    bukaModal('modal-lihat');
  });
});
</script>

<?php require_once '_footer.php'; ?>
