<?php
/* ============================================================
 * E-Perpustakaan - admin/buku.php
 * CRUD MASTER BUKU & E-BOOK:
 *   - Tambah / edit koleksi (judul, penulis, penerbit, tahun,
 *     isbn, kategori, rak, tipe Fisik/E-Book, sinopsis)
 *   - Sampul: dikompres di browser (kompresFoto -> base64),
 *     server decode (maks 300 KB) lalu simpan ke uploads/sampul/
 *   - File E-Book PDF (maks 10 MB) disimpan ke uploads/ebook/
 *   - Hapus buku: diblokir bila masih ada pinjaman aktif;
 *     file sampul & e-book ikut dihapus dari disk (hapus_foto)
 *   - Kartu eksemplar dikelola di menu Eksemplar (BK-0001 dst)
 * ============================================================ */
require_once '_init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    /* ---------- Simpan (tambah / edit) buku ---------- */
    if ($aksi === 'simpan_buku') {
        $id       = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $judul    = isset($_POST['judul']) ? trim($_POST['judul']) : '';
        $penulis  = isset($_POST['penulis']) ? trim($_POST['penulis']) : '';
        $penerbit = isset($_POST['penerbit']) ? trim($_POST['penerbit']) : '';
        $tahun    = isset($_POST['tahun']) ? trim($_POST['tahun']) : '';
        $isbn     = isset($_POST['isbn']) ? trim($_POST['isbn']) : '';
        $kategori = isset($_POST['kategori']) ? trim($_POST['kategori']) : '';
        $rak      = isset($_POST['rak']) ? trim($_POST['rak']) : '';
        $tipe     = (isset($_POST['tipe']) && in_array($_POST['tipe'], array('Fisik', 'E-Book'), true)) ? $_POST['tipe'] : 'Fisik';
        $sinopsis = isset($_POST['sinopsis']) ? trim($_POST['sinopsis']) : '';
        if ($tahun !== '' && !preg_match('/^\d{4}$/', $tahun)) { $tahun = ''; }

        if ($judul === '') {
            flash_err('Judul buku wajib diisi.');
        } else {
            /* Data lama (mode edit) */
            $lama = null;
            if ($id > 0) {
                $q = mysqli_prepare($koneksi, "SELECT sampul, file_ebook FROM perpus_buku WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($q, 'i', $id);
                mysqli_stmt_execute($q);
                $lama = mysqli_fetch_assoc(mysqli_stmt_get_result($q));
                if (!$lama) {
                    flash_err('Buku tidak ditemukan.');
                    header('Location: buku.php'); exit;
                }
            }

            $sampulLama  = $lama ? (string) $lama['sampul'] : '';
            $ebookLama   = $lama ? (string) $lama['file_ebook'] : '';
            $sampulBaru  = null;
            $ebookBaru   = null;
            $pesanGagal  = '';

            /* ---------- 1. Sampul (base64 hasil kompresFoto di browser) ---------- */
            $b64 = isset($_POST['sampul_base64']) ? trim($_POST['sampul_base64']) : '';
            if ($b64 !== '') {
                $bagian = explode(',', $b64);
                $bin    = (isset($bagian[1]) && $bagian[1] !== '') ? base64_decode($bagian[1], true) : false;
                if ($bin === false || $bin === '') {
                    $pesanGagal = 'Data sampul tidak valid, coba pilih gambar lagi.';
                } elseif (strlen($bin) > 300 * 1024) {
                    $pesanGagal = 'Sampul terlalu besar (maksimal 300 KB setelah kompresi).';
                } else {
                    $info = @getimagesizefromstring($bin);
                    if ($info === false || !isset($info['mime']) || strpos((string) $info['mime'], 'image/') !== 0) {
                        $pesanGagal = 'Sampul bukan berkas gambar yang valid.';
                    } else {
                        $dir = __DIR__ . '/../uploads/sampul';
                        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
                        $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.jpg';
                        if (@file_put_contents($dir . '/' . $nama, $bin) !== false) {
                            $sampulBaru = 'uploads/sampul/' . $nama;
                        } else {
                            $pesanGagal = 'Gagal menyimpan sampul ke folder uploads/sampul.';
                        }
                    }
                }
            }

            /* ---------- 2. File E-Book PDF (upload biasa, maks 10 MB) ---------- */
            if ($pesanGagal === '' && $tipe === 'E-Book' && isset($_FILES['file_ebook']) && $_FILES['file_ebook']['error'] === UPLOAD_ERR_OK) {
                if ($_FILES['file_ebook']['size'] <= 0 || $_FILES['file_ebook']['size'] > 10 * 1024 * 1024) {
                    $pesanGagal = 'Ukuran file E-Book harus kurang dari 10 MB.';
                } else {
                    $ekstensi = strtolower(pathinfo($_FILES['file_ebook']['name'], PATHINFO_EXTENSION));
                    $mime     = isset($_FILES['file_ebook']['type']) ? $_FILES['file_ebook']['type'] : '';
                    if ($mime !== 'application/pdf' && $ekstensi !== 'pdf') {
                        $pesanGagal = 'File E-Book harus berformat PDF.';
                    } else {
                        $dir = __DIR__ . '/../uploads/ebook';
                        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
                        $nama = date('Ymd') . '-' . bin2hex(random_bytes(5)) . '.pdf';
                        if (move_uploaded_file($_FILES['file_ebook']['tmp_name'], $dir . '/' . $nama)) {
                            $ebookBaru = 'uploads/ebook/' . $nama;
                        } else {
                            $pesanGagal = 'Gagal menyimpan file E-Book ke folder uploads/ebook.';
                        }
                    }
                }
            }

            if ($pesanGagal !== '') {
                flash_err($pesanGagal);
            } else {
                $sampulFinal = ($sampulBaru !== null) ? $sampulBaru : $sampulLama;
                $ebookFinal  = ($ebookBaru  !== null) ? $ebookBaru  : $ebookLama;

                if ($id > 0) {
                    $upd = mysqli_prepare($koneksi,
                        "UPDATE perpus_buku SET judul = ?, penulis = ?, penerbit = ?, tahun = ?, isbn = ?, kategori = ?, rak = ?, sampul = ?, tipe = ?, file_ebook = ?, sinopsis = ? WHERE id = ?");
                    mysqli_stmt_bind_param($upd, 'sssssssssssi', $judul, $penulis, $penerbit, $tahun, $isbn, $kategori, $rak, $sampulFinal, $tipe, $ebookFinal, $sinopsis, $id);
                    $okSimpan = mysqli_stmt_execute($upd);
                    $pesanSukses = 'Buku <b>' . htmlspecialchars($judul) . '</b> berhasil diperbarui.';
                } else {
                    $ins = mysqli_prepare($koneksi,
                        "INSERT INTO perpus_buku (judul, penulis, penerbit, tahun, isbn, kategori, rak, sampul, tipe, file_ebook, sinopsis) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    mysqli_stmt_bind_param($ins, 'sssssssssss', $judul, $penulis, $penerbit, $tahun, $isbn, $kategori, $rak, $sampulFinal, $tipe, $ebookFinal, $sinopsis);
                    $okSimpan = mysqli_stmt_execute($ins);
                    $pesanSukses = 'Buku <b>' . htmlspecialchars($judul) . '</b> berhasil ditambahkan. Tambahkan eksemplarnya di menu <b>Eksemplar</b>.';
                }

                if ($okSimpan) {
                    /* Hapus file lama yang sudah digantikan */
                    if ($sampulBaru !== null && $sampulLama !== '') { hapus_foto($sampulLama); }
                    if ($ebookBaru  !== null && $ebookLama  !== '') { hapus_foto($ebookLama); }
                    flash_ok($pesanSukses);
                } else {
                    if ($sampulBaru !== null) { hapus_foto($sampulBaru); }
                    if ($ebookBaru  !== null) { hapus_foto($ebookBaru); }
                    flash_err('Gagal menyimpan data buku ke database.');
                }
            }
        }
        header('Location: buku.php'); exit;
    }

    /* ---------- Hapus buku ---------- */
    if ($aksi === 'hapus_buku') {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

        $q = mysqli_prepare($koneksi, "SELECT judul, sampul, file_ebook FROM perpus_buku WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $id);
        mysqli_stmt_execute($q);
        $buku = mysqli_fetch_assoc(mysqli_stmt_get_result($q));

        if (!$buku) {
            flash_err('Buku tidak ditemukan.');
        } else {
            /* Cek pinjaman aktif pada eksemplar buku ini */
            $c = mysqli_prepare($koneksi,
                "SELECT COUNT(*) AS c FROM perpus_pinjam p JOIN perpus_eksemplar e ON e.id = p.eksemplar_id WHERE e.buku_id = ? AND p.status = 'Dipinjam'");
            mysqli_stmt_bind_param($c, 'i', $id);
            mysqli_stmt_execute($c);
            $aktif = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($c))['c'];

            if ($aktif > 0) {
                flash_err('Buku <b>' . htmlspecialchars($buku['judul']) . '</b> masih memiliki <b>' . $aktif . '</b> pinjaman aktif. Terima pengembaliannya dulu sebelum menghapus.');
            } else {
                /* Hapus seluruh eksemplar buku ini, lalu bukunya */
                $delE = mysqli_prepare($koneksi, "DELETE FROM perpus_eksemplar WHERE buku_id = ?");
                mysqli_stmt_bind_param($delE, 'i', $id);
                mysqli_stmt_execute($delE);

                $delB = mysqli_prepare($koneksi, "DELETE FROM perpus_buku WHERE id = ?");
                mysqli_stmt_bind_param($delB, 'i', $id);
                $okHapus = mysqli_stmt_execute($delB);

                if ($okHapus) {
                    hapus_foto($buku['sampul']);
                    hapus_foto($buku['file_ebook']);
                    flash_ok('Buku <b>' . htmlspecialchars($buku['judul']) . '</b> beserta seluruh eksemplarnya berhasil dihapus.');
                } else {
                    flash_err('Gagal menghapus buku.');
                }
            }
        }
        header('Location: buku.php'); exit;
    }

    header('Location: buku.php'); exit;
}

/* ---------- Data buku + jumlah eksemplar ---------- */
$daftar_buku = array();
$res = mysqli_query($koneksi,
    "SELECT b.*,
        (SELECT COUNT(*) FROM perpus_eksemplar e WHERE e.buku_id = b.id) AS jml_eks,
        (SELECT COUNT(*) FROM perpus_eksemplar e WHERE e.buku_id = b.id AND e.status = 'Tersedia') AS jml_tersedia
     FROM perpus_buku b
     ORDER BY b.judul ASC");
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $daftar_buku[] = $r; } }

$aktif    = 'buku';
$judul    = 'Master Buku & E-Book';
$subjudul = 'Kelola katalog: buku fisik, E-Book PDF, sampul, dan kategori rak';
require '_header.php';
?>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

  <!-- ================= TABEL BUKU ================= -->
  <div class="glass rounded-2xl p-5 sm:p-6 xl:col-span-2 order-2 xl:order-1">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <h2 class="font-extrabold flex items-center gap-2">
        <i data-lucide="library" class="w-5 h-5 text-sky-600"></i> Daftar Koleksi
        <span class="badge border-slate-300 text-slate-600 bg-slate-50"><?php echo count($daftar_buku); ?> judul</span>
      </h2>
      <div class="flex items-center gap-2">
        <button type="button" onclick="bukaFormTambah()" class="h-10 px-4 btn-glossy rounded-xl text-xs font-extrabold flex items-center gap-2">
          <i data-lucide="plus" class="w-4 h-4"></i> Tambah Buku
        </button>
        <div class="relative">
          <i data-lucide="search" class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400"></i>
          <input id="cari-buku" type="text" placeholder="Cari judul / penulis / kategori..."
                 class="w-44 sm:w-56 h-10 pl-10 pr-3 rounded-xl bg-slate-50 border border-slate-200 text-xs placeholder-slate-400 focus:border-sky-400/60 transition-all" />
        </div>
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm min-w-[820px]" id="tabel-buku">
        <thead>
          <tr class="text-[10px] uppercase tracking-wider text-slate-500">
            <th class="px-3 py-3 font-extrabold">Sampul</th>
            <th class="px-3 py-3 font-extrabold">Judul</th>
            <th class="px-3 py-3 font-extrabold">Penulis</th>
            <th class="px-3 py-3 font-extrabold">Kategori</th>
            <th class="px-3 py-3 font-extrabold">Rak</th>
            <th class="px-3 py-3 font-extrabold">Tipe</th>
            <th class="px-3 py-3 font-extrabold">Eksemplar</th>
            <th class="px-3 py-3 font-extrabold text-right">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (count($daftar_buku) === 0): ?>
          <tr class="ta-baris-kosong"><td colspan="8" class="px-3 py-8 text-center text-slate-400">Belum ada buku. Klik Tambah Buku untuk mulai mengisi katalog.</td></tr>
          <?php endif; ?>
          <?php foreach ($daftar_buku as $b): ?>
          <tr class="border-t border-slate-200 hover:bg-slate-50 transition">
            <td class="px-3 py-3">
              <?php if ($b['sampul'] !== null && $b['sampul'] !== ''): ?>
              <img src="../<?php echo e($b['sampul']); ?>" alt="Sampul" class="w-10 h-10 object-cover rounded-lg border border-slate-200" />
              <?php else: ?>
              <div class="w-10 h-10 rounded-lg bg-amber-500/10 border border-amber-400/30 flex items-center justify-center">
                <i data-lucide="book" class="w-4 h-4 text-amber-600"></i>
              </div>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3">
              <p class="font-bold text-slate-800 leading-snug max-w-[260px] truncate" title="<?php echo e($b['judul']); ?>"><?php echo e($b['judul']); ?></p>
              <p class="text-[10px] text-slate-400 font-semibold"><?php echo $b['tahun'] !== null && $b['tahun'] !== '' ? e($b['tahun']) : 'tanpa tahun'; ?></p>
            </td>
            <td class="px-3 py-3 text-slate-600 font-semibold text-xs"><?php echo $b['penulis'] !== '' ? e($b['penulis']) : '-'; ?></td>
            <td class="px-3 py-3 text-slate-600 text-xs"><?php echo ($b['kategori'] !== null && $b['kategori'] !== '') ? e($b['kategori']) : '-'; ?></td>
            <td class="px-3 py-3 text-slate-600 text-xs font-bold"><?php echo ($b['rak'] !== null && $b['rak'] !== '') ? e($b['rak']) : '-'; ?></td>
            <td class="px-3 py-3" data-nilai="<?php echo e($b['tipe']); ?>">
              <?php if ($b['tipe'] === 'E-Book'): ?>
                <?php echo badge_pill('E-Book', 'amber'); ?>
              <?php else: ?>
                <?php echo badge_pill('Fisik', 'slate'); ?>
              <?php endif; ?>
            </td>
            <td class="px-3 py-3" data-nilai="<?php echo (int) $b['jml_tersedia']; ?>">
              <span class="text-xs font-extrabold text-emerald-600"><?php echo (int) $b['jml_tersedia']; ?> tersedia</span>
              <span class="text-[10px] text-slate-400 font-semibold block">dari <?php echo (int) $b['jml_eks']; ?> eksemplar</span>
            </td>
            <td class="px-3 py-3">
              <div class="flex items-center justify-end gap-2">
                <a href="eksemplar.php?buku=<?php echo (int) $b['id']; ?>" title="Kelola eksemplar buku ini"
                   class="w-8 h-8 rounded-lg bg-violet-500/10 border border-violet-400/30 text-violet-600 flex items-center justify-center hover:bg-violet-500/25 transition">
                  <i data-lucide="copy" class="w-4 h-4"></i>
                </a>
                <button type="button" title="Edit buku"
                        onclick='bukaFormEdit(<?php echo json_encode(array(
                            'id' => (int) $b['id'], 'judul' => $b['judul'], 'penulis' => $b['penulis'],
                            'penerbit' => (string) $b['penerbit'], 'tahun' => (string) $b['tahun'],
                            'isbn' => (string) $b['isbn'], 'kategori' => (string) $b['kategori'],
                            'rak' => (string) $b['rak'], 'tipe' => $b['tipe'],
                            'sampul' => (string) $b['sampul'], 'ebook' => (string) $b['file_ebook'],
                            'sinopsis' => (string) $b['sinopsis'],
                        ), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                        class="w-8 h-8 rounded-lg bg-sky-500/10 border border-sky-400/30 text-sky-600 flex items-center justify-center hover:bg-sky-500/25 transition">
                  <i data-lucide="pencil" class="w-4 h-4"></i>
                </button>
                <form method="POST" action="buku.php" onsubmit="return confirm('Yakin hapus buku ini beserta SEMUA eksemplarnya?');">
                  <input type="hidden" name="aksi" value="hapus_buku">
                  <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                  <button type="submit" title="Hapus buku"
                          class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-400/30 text-rose-600 flex items-center justify-center hover:bg-rose-500/25 transition">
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

  <!-- ================= KARTU INFO OPAC ================= -->
  <div class="space-y-5 order-1 xl:order-2">
    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-1">
        <i data-lucide="globe" class="w-5 h-5 text-fuchsia-500"></i> Katalog Publik (OPAC)
      </h2>
      <p class="text-xs text-slate-500 font-medium mb-4 leading-relaxed">
        Seluruh koleksi yang Anda kelola di sini otomatis tampil di <b>OPAC</b> (katalog daring publik).
        Siswa dapat mencari judul, melihat lokasi rak, ketersediaan eksemplar, dan membaca E-Book
        langsung tanpa login.
      </p>
      <div class="space-y-2.5">
        <a href="../opac.php" target="_blank" rel="noopener" class="w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
          <i data-lucide="external-link" class="w-4 h-4 text-fuchsia-500"></i> Buka OPAC Publik
        </a>
        <a href="eksemplar.php" class="w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
          <i data-lucide="copy" class="w-4 h-4 text-violet-600"></i> Kelola Eksemplar (BK-0001)
        </a>
        <a href="cetak_stiker.php" class="w-full h-11 rounded-xl glass glass-hover flex items-center justify-center gap-2 text-xs font-bold text-slate-700">
          <i data-lucide="printer" class="w-4 h-4 text-cyan-600"></i> Cetak Stiker Barcode
        </a>
      </div>
    </div>

    <div class="glass rounded-2xl p-5 sm:p-6">
      <h2 class="font-extrabold flex items-center gap-2 mb-3">
        <i data-lucide="lightbulb" class="w-5 h-5 text-amber-500"></i> Panduan Singkat
      </h2>
      <ul class="text-[11px] text-slate-600 font-medium space-y-2.5 leading-relaxed">
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Sampul dikompres otomatis di browser (maks 300 KB) sebelum dikirim.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> E-Book hanya menerima file PDF, ukuran maksimal 10 MB.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Buku yang masih dipinjam tidak dapat dihapus.</li>
        <li class="flex gap-2"><i data-lucide="check" class="w-3.5 h-3.5 text-emerald-500 shrink-0 mt-0.5"></i> Isi <b>Rak</b> agar tercetak pada stiker barcode eksemplar.</li>
      </ul>
    </div>
  </div>
</div>

<!-- ================= MODAL FORM BUKU (TAMBAH / EDIT) ================= -->
<div id="modal-buku" class="modal-overlay" onclick="if(event.target===this) tutupModal('modal-buku')">
  <div class="modal-kartu" style="max-width:640px">
    <div class="modal-kepala">
      <h3 id="judul-modal-buku" class="font-extrabold flex items-center gap-2 text-sm">
        <i data-lucide="book-plus" class="w-4 h-4 text-sky-600"></i> Tambah Buku
      </h3>
      <button type="button" class="modal-tutup" onclick="tutupModal('modal-buku')"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
    <form method="POST" action="buku.php" enctype="multipart/form-data" autocomplete="off">
      <div class="modal-isi space-y-3.5">
        <input type="hidden" name="aksi" value="simpan_buku">
        <input type="hidden" name="id" id="buku-id" value="0">
        <input type="hidden" name="sampul_base64" id="buku-sampul-base64" value="">

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div class="sm:col-span-2">
            <label class="lbl">Judul Buku *</label>
            <input type="text" name="judul" id="buku-judul" required placeholder="mis. Pemrograman Web Dasar" class="inp" />
          </div>
          <div>
            <label class="lbl">Tahun</label>
            <input type="text" name="tahun" id="buku-tahun" maxlength="4" placeholder="2024" class="inp" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="lbl">Penulis</label>
            <input type="text" name="penulis" id="buku-penulis" placeholder="mis. Ahmad Syafii" class="inp" />
          </div>
          <div>
            <label class="lbl">Penerbit</label>
            <input type="text" name="penerbit" id="buku-penerbit" placeholder="mis. Informatika Mediatama" class="inp" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label class="lbl">ISBN</label>
            <input type="text" name="isbn" id="buku-isbn" placeholder="978-602-..." class="inp" />
          </div>
          <div>
            <label class="lbl">Kategori</label>
            <input type="text" name="kategori" id="buku-kategori" placeholder="mis. Komputer" class="inp" />
          </div>
          <div>
            <label class="lbl">Rak</label>
            <input type="text" name="rak" id="buku-rak" placeholder="mis. A-01" class="inp" />
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="lbl">Tipe Koleksi</label>
            <select name="tipe" id="buku-tipe" class="inp" onchange="toggleBlokEbook()">
              <option value="Fisik">Fisik (buku cetak)</option>
              <option value="E-Book">E-Book (PDF online)</option>
            </select>
          </div>
          <div>
            <label class="lbl">Sampul (JPG/PNG, dikompres otomatis)</label>
            <input type="file" id="buku-sampul" accept="image/*" class="inp !py-2 !h-auto" />
          </div>
        </div>

        <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
          <img id="buku-sampul-preview" src="" alt="Pratinjau sampul" class="hidden w-14 h-14 object-cover rounded-lg border border-slate-200" />
          <div class="w-14 h-14 rounded-lg bg-amber-500/10 border border-amber-400/30 flex items-center justify-center shrink-0" id="buku-sampul-ikon">
            <i data-lucide="image" class="w-5 h-5 text-amber-600"></i>
          </div>
          <p id="buku-sampul-ket" class="text-[11px] text-slate-500 font-semibold leading-snug">
            Belum ada sampul. Pilih gambar untuk mengunggah (kompres otomatis maks 250 KB).
          </p>
        </div>

        <div id="blok-ebook" class="hidden rounded-xl border border-amber-400/30 bg-amber-500/[0.07] px-4 py-3 space-y-2">
          <label class="lbl !mb-1">File E-Book (PDF, maks 10 MB)</label>
          <input type="file" name="file_ebook" id="buku-ebook" accept=".pdf,application/pdf" class="inp !py-2 !h-auto" />
          <p id="buku-ebook-ket" class="text-[11px] text-slate-500 font-semibold"></p>
        </div>

        <div>
          <label class="lbl">Sinopsis</label>
          <textarea name="sinopsis" id="buku-sinopsis" rows="3" placeholder="Ringkasan isi buku (tampil di OPAC)..." class="inp"></textarea>
        </div>

        <div class="flex gap-2 pt-1">
          <button type="button" onclick="tutupModal('modal-buku')" class="h-11 px-4 rounded-xl glass glass-hover text-xs font-bold text-slate-700">Batal</button>
          <button type="submit" class="flex-1 h-11 btn-glossy rounded-xl text-sm font-extrabold flex items-center justify-center gap-2">
            <i data-lucide="save" class="w-4 h-4"></i> Simpan Buku
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<script src="../assets/tabel.js"></script>
<script>
initTabel({
  tabel: '#tabel-buku',
  cari: '#cari-buku',
  kolomNoSort: [0, 7],
  perHalaman: [10, 25, 50, 100, 0],
  awal: 10
});

/* ---------- Tampilkan / sembunyikan blok upload E-Book ---------- */
function toggleBlokEbook() {
  var tipe = document.getElementById('buku-tipe').value;
  document.getElementById('blok-ebook').classList.toggle('hidden', tipe !== 'E-Book');
}

/* ---------- Reset pratinjau sampul ---------- */
function resetSampulPreview(sampulLama) {
  var img = document.getElementById('buku-sampul-preview');
  var ikon = document.getElementById('buku-sampul-ikon');
  var ket = document.getElementById('buku-sampul-ket');
  document.getElementById('buku-sampul-base64').value = '';
  document.getElementById('buku-sampul').value = '';
  if (sampulLama && sampulLama !== '') {
    img.src = '../' + sampulLama;
    img.classList.remove('hidden');
    ikon.classList.add('hidden');
    ket.textContent = 'Sampul saat ini (biarkan kolom gambar kosong bila tidak ingin mengganti).';
  } else {
    img.src = '';
    img.classList.add('hidden');
    ikon.classList.remove('hidden');
    ket.textContent = 'Belum ada sampul. Pilih gambar untuk mengunggah (kompres otomatis maks 250 KB).';
  }
}

/* ---------- Kompresi sampul di browser lalu simpan base64 ---------- */
document.getElementById('buku-sampul').addEventListener('change', function () {
  var file = this.files[0];
  if (!file) { return; }
  kompresFoto(file, function (dataURL) {
    if (!dataURL) {
      pesanToast('Gambar sampul tidak dapat diproses, coba file lain.', 'salah');
      return;
    }
    document.getElementById('buku-sampul-base64').value = dataURL;
    var img = document.getElementById('buku-sampul-preview');
    img.src = dataURL;
    img.classList.remove('hidden');
    document.getElementById('buku-sampul-ikon').classList.add('hidden');
    document.getElementById('buku-sampul-ket').textContent = 'Sampul baru siap dikirim saat tombol Simpan ditekan.';
  }, 250);
});

/* ---------- Form tambah ---------- */
function bukaFormTambah() {
  document.getElementById('judul-modal-buku').innerHTML = '<i data-lucide="book-plus" class="w-4 h-4 text-sky-600"></i> Tambah Buku';
  document.getElementById('buku-id').value = '0';
  document.getElementById('buku-judul').value = '';
  document.getElementById('buku-penulis').value = '';
  document.getElementById('buku-penerbit').value = '';
  document.getElementById('buku-tahun').value = '';
  document.getElementById('buku-isbn').value = '';
  document.getElementById('buku-kategori').value = '';
  document.getElementById('buku-rak').value = '';
  document.getElementById('buku-tipe').value = 'Fisik';
  document.getElementById('buku-sinopsis').value = '';
  document.getElementById('buku-ebook').value = '';
  document.getElementById('buku-ebook-ket').textContent = '';
  toggleBlokEbook();
  resetSampulPreview('');
  bukaModal('modal-buku');
  if (window.lucide) { lucide.createIcons(); }
}

/* ---------- Form edit ---------- */
function bukaFormEdit(d) {
  document.getElementById('judul-modal-buku').innerHTML = '<i data-lucide="pencil" class="w-4 h-4 text-sky-600"></i> Edit Buku';
  document.getElementById('buku-id').value = d.id;
  document.getElementById('buku-judul').value = d.judul;
  document.getElementById('buku-penulis').value = d.penulis;
  document.getElementById('buku-penerbit').value = d.penerbit;
  document.getElementById('buku-tahun').value = d.tahun;
  document.getElementById('buku-isbn').value = d.isbn;
  document.getElementById('buku-kategori').value = d.kategori;
  document.getElementById('buku-rak').value = d.rak;
  document.getElementById('buku-tipe').value = d.tipe;
  document.getElementById('buku-sinopsis').value = d.sinopsis;
  document.getElementById('buku-ebook').value = '';
  if (d.ebook && d.ebook !== '') {
    document.getElementById('buku-ebook-ket').innerHTML =
      'File saat ini: <a href="../' + d.ebook + '" target="_blank" rel="noopener" class="text-amber-600 font-extrabold underline">lihat / unduh PDF</a>. Biarkan kosong bila tidak ingin mengganti.';
  } else {
    document.getElementById('buku-ebook-ket').textContent = 'Belum ada file E-Book untuk buku ini.';
  }
  toggleBlokEbook();
  resetSampulPreview(d.sampul);
  bukaModal('modal-buku');
  if (window.lucide) { lucide.createIcons(); }
}
</script>

<?php require '_footer.php'; ?>
