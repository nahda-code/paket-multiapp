# BACA INI DULU — Portal Sekolah: 5 Aplikasi + Portal Orang Tua (Satu Database)

Paket ini berisi **5 aplikasi sekolah lengkap** dalam **satu folder induk** dengan
**satu file index portal** dan **satu database bersama (db_sarpras)**.

```
htdocs/
  paket-multiapp/            <- FOLDER INDUK (nama boleh diganti)
    index.php                <- FILE PORTAL: pintu masuk semua aplikasi
    koneksi.php              <- SATU-SATUNYA file koneksi (kredensial + helper SEMUA aplikasi)
    .htaccess                <- proteksi koneksi.php & file .sql dari browser
    database.sql             <- IMPORT SEKALI untuk semua aplikasi
    BACA-INI-DULU.md         <- file ini
    presensi/                <- 1. E-Presensi & Kedisiplinan (kiosk gerbang)
    siakad/                  <- 2. SIAKAD & Monitoring Capaian
    perpustakaan/            <- 3. E-Perpustakaan (OPAC + e-book)
    sarpras/                 <- 4. Sarpras, Inventaris & Lab
    bk-uks/                  <- 5. E-Konseling (BK) & UKS
```

> Menambah aplikasi baru = **buat folder baru** di samping folder aplikasi lain
> (sama seperti pola di atas) dan muat `koneksi.php` pusat di folder induk —
> **tanpa file koneksi di folder aplikasi** — beri awalan tabel baru (mis.
> `ekskul_`), tambahkan satu entri identitas di `$APP_DAFTAR` pada
> `koneksi.php`, lalu tambahkan satu blok kartu di `index.php` portal.

---

## 1. Pemasangan (XAMPP / Laragon) — 3 langkah

1. **Salin folder** `paket-multiapp` ke `htdocs/` (atau folder web Anda).
   Nama folder induk boleh diganti — semua tautan antar-aplikasi relatif.
2. **Import database** sekali saja: buka `phpMyAdmin` → tab **Import** → pilih
   `database.sql` yang ada di **root folder portal** (bukan di dalam folder aplikasi).
3. Buka `http://localhost/paket-multiapp/` → **PORTAL** tampil → pilih aplikasi.

> **Memperbarui database lama:** jalankan `upgrade-v3.sql` melalui phpMyAdmin
> sebelum memakai fitur akun orang tua otomatis. Instalasi baru yang mengimpor
> `database.sql` tidak perlu menjalankan upgrade ini.

> **Ganti host/user/password/nama database** (mis. saat pindah komputer,
> ganti password MySQL, atau pindah ke hosting)? Cukup sunting blok
> **"KREDENSIAL DATABASE"** di bagian atas file **`koneksi.php`** di
> folder induk — **semua aplikasi langsung ikut** (lihat bagian 23).

## 2. Akun login bawaan (satu akun untuk semua aplikasi)

Login di panel admin aplikasi mana pun (`/admin`), otomatis berlaku ke aplikasi lain
(sesi sama, sesuai peran). Semua akun bawah ini **password: `admin123`** — SEGERA GANTI.

| Username   | Peran              | Aplikasi yang bisa dibuka |
|------------|--------------------|---------------------------|
| `admin`    | Administrator      | **Semua aplikasi**        |
| `kesiswaan`| Admin Kesiswaan    | E-Presensi                |
| `kurikulum`| Waka Kurikulum     | SIAKAD                    |
| `pustakawan`| Pustakawan        | E-Perpustakaan            |
| `sarpras`  | Waka Sarpras       | E-Sarpras (semua ruangan) |
| `kabeng`   | Kabeng Lab         | E-Sarpras (hanya lab yang diampu) |
| `toolman`  | Toolman Lab        | E-Sarpras (hanya lab yang diampu) |
| `bk`       | Guru BK            | BK-UKS                    |
| `uks`      | Petugas UKS        | BK-UKS                    |
| `guru`     | Guru (Ahmad Fauzi) | E-Presensi + SIAKAD       |
| `dewi`     | Guru (Dewi Lestari)| E-Presensi + SIAKAD       |
| `wali`     | Orang tua demo     | **Portal Orang Tua** (`orangtua/`, pencapaian anak) + Portal Wali presensi — password: `wali123` |
| NISN siswa | Siswa              | Booking BK (`bk-uks/booking.php`) & layanan perpus — password = kode kartu (mis. `SIS-0001`) |

## 3. Alamat-alamat penting

| Halaman | URL |
|---|---|
| Portal (semua aplikasi) | `http://localhost/paket-multiapp/` |
| **Layar Pemantauan Publik (REAL-TIME, tanpa login)** | `/paket-multiapp/monitor/` |
| — Kehadiran siswa, guru & jurnal mengajar hari ini | bagian "Kehadiran & Jurnal Mengajar Guru" |
| **Lapor Kejadian Siswa (semua staf, kecuali siswa)** | `/paket-multiapp/lapor/` |
| **Portal Orang Tua (pencapaian anak, tanpa nilai)** | `/paket-multiapp/orangtua/` |
| Kiosk gerbang (publik; alat scan USB **atau kamera HP**) | `/paket-multiapp/presensi/` |
| Admin E-Presensi | `/paket-multiapp/presensi/admin` |
| Portal orang tua — ajukan izin | `/paket-multiapp/presensi/portal_ortu.php` |
| Admin SIAKAD | `/paket-multiapp/siakad/admin` |
| OPAC perpustakaan (publik) | `/paket-multiapp/perpustakaan/` |
| Layanan mandiri siswa (perpus) | `/paket-multiapp/perpustakaan/mandiri.php` |
| Admin Perpustakaan | `/paket-multiapp/perpustakaan/admin` |
| Katalog publik sarpras | `/paket-multiapp/sarpras/` |
| Lapor kerusakan via HP (publik) | `/paket-multiapp/sarpras/lapor.php` |
| Admin E-Sarpras | `/paket-multiapp/sarpras/admin` |
| Booking BK siswa (publik login siswa) | `/paket-multiapp/bk-uks/booking.php` |
| Admin BK-UKS | `/paket-multiapp/bk-uks/admin` |

## 4. Tempat pengelolaan pengguna = TERPISAH per jenis (satu kali input, dikenali semua aplikasi)

Sesuai kebijakan pemisahan, setiap jenis pengguna punya **menu pembuatan &
pengeditannya sendiri** di aplikasi E-Presensi (semuanya masuk tabel yang sama,
jadi data tetap dikenali oleh semua aplikasi):

| Jenis pengguna | Menu (E-Presensi) | Tabel |
|---|---|---|
| **Siswa** | Data Siswa (khusus siswa: kelas, NISN, medis, kontak darurat) | `users` jenis `Siswa` |
| **Guru** | Data Guru (NIP, mapel/jabatan) | `users` jenis `Guru` |
| **Staf & Waka** (non-admin) | Staf & Waka (nomor induk, jabatan) | `users` jenis `Staf` |
| **Staf sistem / Waka** (login admin) | Akun Staf Sistem (admin, kesiswaan, kurikulum, pustakawan, sarpras, kabeng, toolman, bk, uks, guru) | `admins` |
| **Orang tua/wali** | Akun Orang Tua (bisa multi-anak, reset password) | `wali` + `wali_anak` |

Saat menambahkan siswa, isi **Nama Orang Tua/Wali** dan **No. WA Orang
Tua/Wali** pada bagian kontak darurat agar sistem otomatis menghubungkan akun
wali. Nomor yang sudah mempunyai akun akan memakai akun tersebut; akun baru
menggunakan username NISN dan kata sandi sementara acak yang wajib diganti
saat login pertama. Catat dan berikan kata sandi sementara kepada orang tua
secara pribadi. Jika data kontak orang tua belum diisi, akun wali tidak dibuat.

Menu **Import Excel/CSV** tetap satu pintu untuk impor massal siswa/guru/staf.
Setiap warga otomatis mendapat:

- **Kode kartu barcode Code128** — memakai NISN/NIP bila diisi, bila tidak:
  `SIS-0001` / `GUR-0001` / `STF-0001`.
- Kartu cetak CR80 **HORIZONTAL** (85,6 x 54 mm, 8 kartu/lembar A4):
  **E-Presensi → Cetak Kartu Barcode**.
- Siswa: akun login (username = NISN, password = kode kartu) untuk booking BK
  & layanan perpustakaan mandiri.
- Guru: opsional dibuatkan akun staff (role `guru`) saat import.
- Kolom medis (golongan darah, penyakit, alergi, kontak darurat) → dipakai kartu
  peringatan UKS saat scan.

Data yang sama langsung dipakai: absensi, peminjaman sarpras, sirkulasi perpus,
kunjungan UKS, konseling, jurnal & penilaian.

## 5. Notifikasi WhatsApp otomatis (opsional)

Diisi **HANYA di satu tempat**: **E-Presensi → Pengaturan & WA**
(khusus peran `admin`). Sejak v2.5 salinan menu pengaturan di aplikasi lain
dihapus — sekolah memakai **satu nomor WA pengirim** untuk semua aplikasi,
jadi cukup diatur sekali; pengaturan tersimpan di tabel `settings` bersama
dan berlaku ke semua aplikasi:

- **Fonnte**: URL `https://api.fonnte.com/send` + token dari dashboard Fonnte
  (gateway sejenis seperti Fontee juga didukung).
- **Gateway sederhana**: URL dengan placeholder, contoh:
  `http://server-wa.local/kirim?target={target}&message={message}&key={token}`
- Ada tombol **Uji Kirim** ke nomor sendiri dan **Riwayat WA** (tabel `wa_log`)
  yang mencatat semua WA keluar dari semua aplikasi beserta statusnya.

Fitur WA otomatis: pengingat keterlambatan barang (dashboard + cron), bukti
peminjaman/pengembalian sarpras & perpustakaan, pemberitahuan orang tua saat
anak dipulangkan sakit dari UKS, serta **alur WA poin kedisiplinan** (bagian 12).

**Cron pengingat terlambat (opsional):** panggil sekali per 5 menit:
`php /path/htdocs/paket-multiapp/sarpras/api/cek_jatuh_tempo.php?token=portal-cron`
(token diatur di Pengaturan). Tanpa cron, dashboard admin tetap mengirim otomatis
saat dibuka.

## 6. Alat scan barcode (PANDA 1D RJ333 / scanner USB mode keyboard)

- Semua layar scan (kiosk gerbang, sirkulasi perpus, transaksi sarpras, poin,
  UKS, buku tamu, audit) menangkap alat scan otomatis (alat bekerja seperti
  keyboard: ketik kode + Enter).
- Kamera HP dipakai di: **Layar Kiosk gerbang** (mode "Kamera HP", scan
  berkelanjutan + jeda 2,5 detik) dan **Scan Mobile E-Presensi** (html5-qrcode).
- **Akses kamera langsung** (video hidup) membutuhkan `localhost` atau HTTPS
  (kebijakan Secure Context browser — tidak terkait kode aplikasi).
- **Tanpa HTTPS, Scan Mobile tetap bisa dipakai lewat 3 jalur:**
  1. **Foto & Pindai** — foto kartu lewat aplikasi kamera HP, barcode dipindai
     otomatis dari foto (jalan di semua HP, termasuk iPhone, tanpa SSL);
  2. **Input Manual / Alat Scan USB** — scanner mode keyboard, jalan di HTTP;
  3. Aktifkan SSL di panel hosting (aaPanel: Website → situs → SSL → tempel
     sertifikat, bisa self-signed → Force HTTPS), atau pada Android Chrome
     buka `chrome://flags` → *Insecure origins treated as secure* → isi alamat
     server → Relaunch.
- Pustaka `presensi/assets/html5-qrcode.min.js` sudah disertakan secara lokal,
  sehingga halaman scan tetap berfungsi tanpa koneksi internet; bila file
  hilang, halaman otomatis memuat dari CDN.

### 6a. PANDA 1D RJ333 tidak memindai? Periksa urut berikut

Aplikasi sekarang mengenali semua konfigurasi akhiran umum: **Enter (default),
Tab, CR+LF, dan tanpa akhiran sama sekali** (otomatis dikirim setelah kode selesai
diketik). Jika alat tetap tidak berjalan:

1. **Alat masih di mode HID-POS (bukan keyboard).** Buka buku manual PANDA,
   scan kode pengaturan **"USB Keyboard / HID-KBW"**. Cirinya: saat alat dipakai
   di Notepad/Word, alat "mengetik" kode + Enter — kalau di Notepad pun tidak
   muncul apa-apa, berarti mode alatnya salah (bukan masalah aplikasi).
2. **Tes dasar di Notepad dulu**, baru ke halaman scan. Semua layar scan
   menerima alat tanpa perlu klik kolom apa pun.
3. **Jeda antar karakter alat di-set lambat**: aplikasi menoleransi jeda s.d.
   250 ms antar tombol; jika diatur lebih lambat dari itu, matikan setting
   "intercharacter delay" pada alat.
4. **Kartu tidak dikenali tapi bunyi beep "salah"**: alat berjalan, tetapi
   isi barcode tidak cocok dengan **Kode Kartu** di menu Cetak Kartu Barcode
   — pastikan barcode pada kartu dicetak dari aplikasi (Code128, isi = kode
   kartu), bukan barcode buatan lain.
5. **Kabel/USB**: colok langsung ke komputer (bukan lewat hub), coba port lain.
6. **Kualitas cetak barcode** (penyebab paling sering "alat hidup tapi barcode
   tidak terbaca"): sejak v2.8 barcode pada kartu digambar **besar di baris
   bawah kartu** (lebar modul ±0,3-0,4 mm + ruang kosong/quiet zone ≥2,5 mm)
   sehingga mudah dipindai scanner 1D kelas PANDA. Agar hasil cetak tetap
   sempurna:
   - Di dialog cetak, pilih skala **100% / "Actual size"** — JANGAN "Fit to
     page"/"Sesuaikan halaman", karena mengecilkan barcode sampai tidak
     terbaca;
   - Printer laser lebih tajam daripada inkjet (tinta mudah melebar); cetak
     ulang kartu lama yang barcode-nya sudah pudar/bergaris tipis;
   - Kartu laminasi jangan menutupi barcode dengan plastik berwarna/dof.

## 7. Urutan pemakaian pertama (disarankan)

1. Login `admin` → **E-Presensi → Identitas Sekolah** (satu-satunya tempat
   pengaturan identitas) → isi nama, NPSN, alamat, kontak, kepala sekolah &
   unggah logo sekolah. Lalu **Pengaturan & WA** → isi token Fonnte (satu
   nomor WA untuk semua aplikasi) + ambang poin.
2. E-Presensi → **Tahun Ajaran** (pastikan ada yang aktif).
3. **Data Siswa / Data Guru / Staf & Waka** → input manual per menu, atau
   **Import Excel/CSV** untuk data asli sekolah Anda. Guru yang diisi
   **username & password**-nya di menu Data Guru **otomatis mendapat akun
   login sistem peran Guru** (tanpa perlu diatur di Akun Staf Sistem; edit
   dan hapus datanya pun ikut menyinkronkan akun sistemnya).
   **Akun Staf Sistem** → klik **Tambah Akun**: nama **dipilih dari Data
   Guru / Staf & Waka yang sudah ada** (bukan diketik), lalu tentukan
   perannya (untuk guru otomatis terpilih peran Guru, bisa diubah).
   **Akun Orang Tua** → buat akun portal orang tua + hubungkan anaknya.
4. **Kelas & Rombel** → buat kelas, tempatkan siswa.
5. SIAKAD → **Wali Kelas** (menu Waka Kurikulum) → tetapkan wali tiap rombel.
6. **Jam Operasional & Libur** → sesuaikan jam masuk/pulang per hari.
7. **Cetak Kartu Barcode** → centang warga → cetak CR80 → tempel kartu.
8. SIAKAD → **Mata Pelajaran** (isi **JP per minggu** tiap mapel) →
   **Slot Waktu JP** → **Beban Mengajar** (JP terisi otomatis dari mapel,
   boleh diubah per kelas) → **Generate Jadwal Otomatis**.
9. Sarpras → **Ruangan & Lab** → tetapkan kabeng/toolman per lab → daftar aset
   → cetak **Stiker Mini 3x1,5 cm** + **KIR**.
10. Perpustakaan → daftar buku + eksemplar → cetak **Stiker 40x20 mm**.
11. BK-UKS → stok obat → antrean early warning otomatis dari poin presensi.

## 8. Database: tabel & pembagian

Satu database `db_sarpras` berisi:

- **Tabel bersama**: `users` (warga sekolah), `admins` (akun staff), `wali` +
  `wali_anak` (orang tua), `tahun_ajaran`, `kelas`, `kelas_anggota` (riwayat kelas),
  `ruangan`, `settings`, `wa_log` (riwayat WA semua aplikasi), `dapodik_log`
  (riwayat sinkronisasi Dapodik). Kolom `dapodik_id` pada `users`, `kelas`, dan
  `siakad_mapel` menyimpan UUID Dapodik untuk pencocokan saat sinkron.
- **Aplikasi 1** (`presensi_`): `presensi_jam`, `presensi_libur`, `presensi_log`,
  `presensi_aturan`, `presensi_poin`, `presensi_izin`, `presensi_poin_wa`
  (penanda tahap WA poin), `presensi_edit_log` (jejak edit data presensi).
- **Aplikasi 2** (`siakad_`): `siakad_mapel`, `siakad_slot`, `siakad_penugasan`,
  `siakad_blokir`, `siakad_jadwal`, `siakad_jurnal`, `siakad_cp`, `siakad_tp`,
  `siakad_nilai`, `siakad_deskripsi`, `siakad_portofolio`, `siakad_catatan_wali`
  (catatan pembinaan wali kelas).
- **Aplikasi 3** (`perpus_`): `perpus_buku`, `perpus_eksemplar`, `perpus_pinjam`,
  `perpus_perpanjangan`, `perpus_tamu`, `perpus_surat`.
- **Aplikasi 4**: `items`, `transactions`, `transaction_details`, `sarpras_pc`,
  `sarpras_servis`, `sarpras_bahan`, `sarpras_bahan_log`, `sarpras_booking`,
  `sarpras_tiket`, `sarpras_audit`.
- **Aplikasi 5** (`bkuks_`): `bkuks_uks`, `bkuks_obat`, `bkuks_sesi`,
  `bkuks_catatan` (terenkripsi), `bkuks_karier`, `bkuks_surat_panggilan`,
  `bkuks_keputusan` (keputusan BK setelah konseling).

**Aturan aman multi-aplikasi:** jangan DROP tabel aplikasi lain dari dalam kode;
tabel baru WAJIB diberi awalan nama aplikasi; backup database secara berkala
(phpMyAdmin → Export).

## 9. Data demo

Paket diisi data contoh (siswa/guru/wali demo, buku, aset, obat, aturan poin,
jadwal slot JP, penugasan) supaya semua layar langsung bisa dicoba. Hapus data
demo dari masing-masing menu setelah data asli diimpor.

## 10. Tampilan & fitur baru (v2.1)

- **Portal = landing page**: hero animasi partikel, teks gradien, mockup HP
  kiosk, statistik live beranimasi hitung, marquee fitur, kartu aplikasi
  muncul berurutan saat scroll, tombol ke-atas & progres scroll.
- **Sidebar baru di semua aplikasi**: tema gelap glossy, badge notifikasi,
  bisa **diciutkan** jadi rel ikon (tombol chevron; posisi tersimpan), drawer
  + backdrop di HP. Halaman admin kini bersih: menu pengguna/dropdown dihapus.
- **Pengaturan ukuran tampilan**: tombol Kecil / Sedang / Besar di kanan atas
  (topbar) — tersimpan di browser dan berlaku di semua aplikasi termasuk
  halaman login. Ukuran default: Sedang (tampak ringkas/kecil).
- **Login**: info username & password default dihapus dari halaman login.
- **Kiosk gerbang bisa dari HP**: pilih mode "Kamera HP" — kamera belakang
  menjadi pemindai barcode berkelanjutan (jeda 2,5 detik antar kartu, kartu
  sama dalam 8 detik diabaikan), lengkap getar & bunyi konfirmasi.
- **Kartu anggota CR80 kini horizontal** (85,6 x 54 mm): 8 kartu per lembar
  A4 portrait, foto kiri + barcode kanan.
- **Stiker barang sarpras**: selain cetak langsung, tersedia tombol
  **Unduh PDF** (jsPDF, layout A4 presisi) dan **Unduh Word** (.doc).
- **Semua tabel data besar memakai data tables**: pencarian instan, sort,
  pagination (10/25/50/100/Semua) — termasuk matriks penilaian SIAKAD.

## 11. Identitas sekolah — satu pengaturan untuk SEMUA aplikasi (v2.2)

Diisi sekali lewat **E-Presensi → Identitas Sekolah** (sejak v2.5 satu-satunya
tempat pengaturan identitas; salinan menu di aplikasi lain dihapus; khusus
peran `admin`):

- **Data**: nama sekolah, NPSN, jenjang, alamat, telepon/WhatsApp, email resmi,
  website, motto, nama & NIP kepala sekolah, dan **logo sekolah** (gambar
  otomatis diperkecil ke 280 px dan disimpan di database, sehingga aman
  dipakai lintas aplikasi tanpa masalah jalur file).
- **Penyimpanan**: tabel `settings` bersama (`nama_sekolah`, `sekolah_npsn`,
  `sekolah_alamat`, `sekolah_logo`, dll.). Mengubah dari aplikasi mana pun
  otomatis berlaku di semua aplikasi lain.
- Untuk database lama yang kolomnya masih kecil, kolom `settings.setting_value`
  **otomatis diperbesar ke MEDIUMTEXT** saat halaman identitas dibuka.

Hasilnya langsung tampil di:

| Lokasi | Yang berubah |
|---|---|
| Portal landing page | Logo di navbar, nama sekolah, motto, alamat di footer |
| Sidebar & login semua aplikasi | Logo menggantikan ikon + nama sekolah di bawah nama aplikasi |
| Kiosk gerbang presensi | Logo + nama sekolah di layar utama |
| Kartu anggota CR80 (presensi) | Logo kecil di kepala kartu |
| Surat bebas pustaka & panggilan BK | Kop surat berlogo + alamat + telepon + email |
| KIR ruangan (sarpras) | Logo di kop KIR |
| OPAC publik (perpustakaan) | Logo di navbar katalog |

## 12. Alur WA poin kedisiplinan, keputusan BK & portal guru (v2.3)

### A. Alur WA otomatis saat poin siswa naik (dikirim dari E-Presensi)

Setiap kali poin pelanggaran dicatat, sistem mengecek total poin siswa
(bernilai negatif). WA dikirim **SEKALI per tahap per siswa** (tabel
`presensi_poin_wa`), bisa dimatikan lewat setting `wa_poin_aktif`:

| Tahap | Ambang (setting) | Penerima WA | Isi pesan |
|---|---|---|---|
| 1. Pembinaan awal | `ew_wali` (default -15, sekitar 5-10 poin di atas ambang BK) | **Wali kelas** (nomor WA diakun guru pengampu kelas) | Mohon lakukan pembinaan di tingkat kelas dulu |
| 2. Ambang BK / SP1 | `ew_sp1` (default -25) | **Guru BK** + **siswa** + **orang tua** | Pemberitahuan masuk antrean BK — orang tua **TIDAK diminta datang** |
| 3. Ambang berat / SP2 | `ew_sp2` (default -50) | Guru BK + orang tua | Poin kategori berat, pendampingan intensif |

Nomor WA diambil dari: akun guru BK (`admins.no_wa`, cadangan `wa_bk_nomor`),
siswa (`users.no_wa`), orang tua (`wali.no_wa` via `wali_anak`, cadangan
kontak darurat siswa), wali kelas (akun guru yang diisi pada kelas).

### B. Keputusan BK setelah konseling — aplikasi BK & UKS

Menu **Konseling BK → Keputusan & Panggilan** (peran Guru BK). Setelah siswa
dikonseling, BK memilih:

- **[Panggil Orang Tua]** → Surat Panggilan resmi dibuat (nomor otomatis
  `B-001/BK/…`), **WA undangan dikirim ke orang tua**, siswa keluar dari
  antrean, dan surat dapat diunduh **Word (.doc)** untuk disunting
  (kop dari Identitas Sekolah, blok tanda tangan Guru BK + Mengetahui
  Kepala Sekolah) — file `cetak_surat_word.php`.
- **[Pembinaan Tanpa Panggilan]** → catatan keputusan tersimpan, WA ringan
  "pembinaan telah dilaksanakan, orang tua belum perlu datang" dikirim.

Semua keputusan tercatat di `bkuks_keputusan` (poin, keputusan, konselor,
waktu, catatan) dan tampil di riwayat dengan tombol unduh Word / cetak.

### C. Edit data presensi oleh admin — aplikasi E-Presensi

Menu **Presensi Harian → Edit Data Presensi** (peran `admin` / `kesiswaan`):
pilih tanggal & kelas, ubah **status harian (H/S/I/A), jam datang, jam
pulang, ketepatan, telat (menit)** pada data yang sudah tercatat. Setiap
perubahan masuk **Riwayat Edit** (`presensi_edit_log`: apa yang berubah,
oleh siapa, kapan) dan langsung mempengaruhi rekap & laporan.

### D. Portal Guru & Wali Kelas — aplikasi SIAKAD

Guru (wali kelas & guru mata pelajaran) login lewat halaman admin SIAKAD
yang sama dengan akun peran `guru` (dibuat kurikulum; seed: `guru` / `dewi`,
password `admin123`). Menu sidebar otomatis dipringkas ke tugas guru:

| Menu | Fungsi |
|---|---|
| Beranda Guru | Jadwal mengajar hari ini, aksi cepat, jurnal terakhir |
| Jadwal Mengajar Saya | Jadwal mingguan pribadi (filter guru) |
| Jurnal Mengajar | Isi jurnal + absensi otomatis dari kiosk presensi (hanya kelas-mapel yang diajar) |
| CP & TP / Penilaian / Deskripsi e-Rapor / Portofolio | Input sesuai tugas guru mapel (otomatis terbatas penugasan guru itu) |
| Anak Didik & Catatan | **Khusus wali kelas**: poin pelanggaran & prestasi, presensi hari ini, rekap H/S/I/A bulan berjalan, status antrean/keputusan BK anak didik + **catatan pembinaan wali** (tabel `siakad_catatan_wali`) |

### E. Upgrade database lama

**Sejak v2.5 tidak wajib lagi**: setiap halaman aplikasi menjalankan
**migrasi otomatis** (`pastikan_skema_v2()` di `config/koneksi.php`) yang
membuat tabel baru (`wa_log`, `presensi_poin_wa`, `presensi_edit_log`,
`bkuks_keputusan`, `siakad_catatan_wali`) dan kolom baru
(`users.counseling_flag`, `users.poin_*`, `kelas.wali_id`,
`siakad_mapel.jp_mingguan`, dst.) bila database lama belum memilikinya —
**inilah solusi bila menu Keputusan & Panggilan BK sempat gagal dibuka**
pada database lama. File `upgrade-v2.sql` tetap tersedia bila ingin
memutakhirkan sekali secara manual.

### F. Portal Orang Tua — pencapaian anak TANPA angka nilai (v2.4)

Alamat: **`/paket-multiapp/orangtua/`** (akun wali — `wali` / `wali123`, multi-anak).
Juga tersedia tombolnya di landing page portal.

| Tab | Isi |
|---|---|
| **Pencapaian Belajar** | Per mata pelajaran: daftar Tujuan Pembelajaran dengan status **Sudah Mampu / Sedang Berlatih / Perlu Pendampingan** (dari skala BB-MB-BSH-SB) + catatan guru mapel + catatan pembinaan wali kelas. **Tidak ada angka nilai, skor, atau predikat huruf** — orang tua melihat "anak sudah bisa melakukan apa saja". |
| Presensi | Rekap H/S/I/A bulan berjalan + riwayat 60 hari (data tables). |
| Kedisiplinan | Poin pelanggaran & prestasi, riwayat, dan **tahap tindak lanjut sekolah** (pembinaan wali kelas / pendampingan BK / pendampingan intensif) yang juga dikirim via WA. |
| Portofolio | Karya digital anak dari SIAKAD (bisa dibuka dari HP). |
| Perpustakaan | Buku dipinjam, jatuh tempo, denda. |

Tombol **Cetak Laporan** membuka `orangtua/laporan.php`: laporan siap cetak A4 dengan
**kop sekolah otomatis** (logo, nama, alamat dari Identitas Sekolah), kalimat
"sudah mampu melakukan: ..." per mapel, "sedang berlatih: ...", catatan guru,
catatan wali kelas, serta tanda tangan orang tua + wali kelas + mengetahui
kepala sekolah — **seluruhnya bebas angka nilai**.

Portal ini juga memuat tombol **Ajukan Izin** yang menuju portal presensi
(`presensi/portal_ortu.php`) untuk pengajuan S/I/A + foto surat oleh orang tua.


## 13. Pembaruan v2.5 — pengaturan satu pintu, JP mapel, menu pengguna terpisah

- **Pengaturan WA & identitas sekolah satu pintu**: cukup di aplikasi
  **E-Presensi** (menu **Pengaturan & WA** dan **Identitas Sekolah**) karena
  sumber WA hanya **satu nomor pengirim** untuk semua aplikasi. Menambahkan
  salinan pengaturan di aplikasi lain dihapus; membuka file pengaturan lama di
  aplikasi lain akan dialihkan otomatis ke E-Presensi. (Sarpras tetap punya
  menu **Pengaturan Sarpras** untuk aturan denda/lama pinjam/cron.)
- **JP per mata pelajaran**: menu **Mata Pelajaran** (SIAKAD) kini punya kolom
  **JP per Minggu**. Saat menetapkan **Beban Mengajar**, JP otomatis terisi dari
  JP mapel (boleh ditimpa per kelas — di tabel tampil catatan "bawaan mapel: X JP").
  **Generate Jadwal Otomatis** menyusun jadwal **sebanyak JP mapel** (JP penugasan
  yang bernilai 0 otomatis mengikuti mapel).
- **Menu pengguna dipisah** (lihat bagian 4): Data Siswa, Data Guru,
  Staf & Waka, Akun Staf Sistem, dan Akun Orang Tua masing-masing punya
  halaman CRUD sendiri di sidebar E-Presensi; menu lama "Warga Sekolah"
  dialihkan ke Data Siswa.
- **Wali kelas ditetapkan dari SIAKAD**: menu **Wali Kelas** (peran
  Waka Kurikulum) untuk menetapkan/mengganti wali tiap rombel — berlaku otomatis
  di dasbor Anak Didik & Catatan, data rombel presensi, dan penerima WA pembinaan awal.
- **Kredensial Portal Orang Tua diperjelas**: halaman login `orangtua/`
  menampilkan kotak petunjuk **akun demo bawaan** (`wali` / `wali123`,
  terhubung ke anak demo) — bisa disembunyikan lewat setting
  `akun_demo_ortu = 0`. Akun orang tua asli dibuat/di-reset oleh sekolah di
  menu **Akun Orang Tua** (E-Presensi); admin dapat melihat username,
  mengatur password, dan menghubungkan beberapa anak ke satu akun wali.


## 14. Pembaruan v2.6 — Guru Wali Pendamping + perbaikan dasbor wali kelas

### A. Guru Wali Pendamping (baru — aplikasi SIAKAD)

Selain **wali kelas** (pembina satu rombel), setiap siswa kini dapat memiliki
**Guru Wali Pendamping** sesuai konsep guru wali pemerintah: **satu guru
membimbing beberapa siswa terpilih** (bukan satu rombel). Tugasnya:
pendampingan akademik & pembentukan karakter, pemantauan perkembangan
(poin, presensi, status BK), dan komunikasi dengan orang tua melalui
koordinasi Wali Kelas serta Guru BK.

| Tempat | Fungsi |
|---|---|
| Menu **Guru Wali Pendamping** (SIAKAD, peran Waka Kurikulum/Admin) | Menugaskan guru wali: pilih guru → pilih rombel sumber → centang siswa (bisa banyak sekaligus), mengisi fokus pendampingan, melihat **pembagian beban binaan**, melepas/memindahkan penugasan (satu siswa = satu guru wali; penugasan ulang otomatis memindahkan). |
| Menu **Siswa Binaan Saya** (SIAKAD, akun guru) | Dasbor guru wali: daftar siswa binaan + poin pelanggaran/prestasi, presensi hari ini, rekap H/S/I/A, status BK, riwayat poin terakhir, dan **catatan pembinaan guru wali** (tersimpan di `siakad_catatan_wali` dengan sumber `Guru Wali`). Admin/Kurikulum dapat memantau per guru. |
| Dasbor **Anak Didik & Catatan** (wali kelas) | Nama guru wali pendamping tampil pada tiap anak didik; catatan berlabel sumber (Wali Kelas / Guru Wali). |
| Aplikasi **BK & UKS** | Nama guru wali tampil di Antrean Early Warning dan di Keputusan & Panggilan Orang Tua sehingga Guru BK tahu mitra pendampingnya. |
| Notifikasi WA (semua aplikasi, diproses E-Presensi) | Setiap **pelanggaran/aktivitas poin** siswa binaan mengirim WA ke guru wali **layaknya wali kelas**: pembinaan awal (mendekati ambang BK), ambang SP1, dan ambang SP2. Bila guru wali = wali kelas, WA tidak dikirim ganda. |

Tabel baru: `guru_wali_siswa` (+ kolom `siakad_catatan_wali.sumber`).
Dibuat otomatis oleh migrasi `pastikan_skema_v2()`; tersedia juga di
`database.sql` dan `upgrade-v2.sql`.

### B. Perbaikan dasbor "Anak Didik & Catatan" (wali kelas)

Gejala lama: guru **sudah** ditetapkan sebagai wali kelas di menu **Wali
Kelas** (Waka Kurikulum) tetapi dasbornya tetap menampilkan "Anda belum
ditugaskan sebagai wali kelas". Diperbaiki dengan deteksi yang lebih tangguh:

1. Kelas diambil **tanpa menyaring tahun ajaran** (kelas TA aktif tampil duluan).
2. **Fallback adopsi akun ganda**: bila penugasan tersimpan pada akun lain
   dengan **nama sama** (kasus akun dibuat dua kali lewat menu Guru dan menu
   Akun Staf Sistem), kelas tetap ditampilkan disertai pemberitahuan agar
   admin merapikan akun.
3. Pesan kosong kini menjelaskan kemungkinan penyebab (akun ganda / TA lain).

Pendukung: dropdown wali pada menu **Wali Kelas** kini menampilkan
**username akun** agar akun bernama sama mudah dibedakan, dan menu tersebut
menambah tombol **Siswa** untuk melihat **daftar siswa rombel** (nama, NIS,
L/P, poin, WA, status) langsung dari SIAKAD.

## 15. Pembaruan v2.7 — Fasilitas Laporan Cetak seragam PDF / Word / Excel

Setiap modul yang membutuhkan laporan kini memiliki **Pusat Laporan** dengan
**pilihan format**: **PDF** (siap unduh & cetak), **Word** (.doc, bisa diedit)
dan **Excel** (.xls, untuk diolah/arsip). Ketiganya dibangun dari **satu mesin
laporan yang sama** (`config/laporan.php`, pustaka PDF bebas `config/fpdf/`),
sehingga **formatnya identik**: kop sekolah (logo, nama, alamat, kontak dari
menu Identitas Sekolah), judul + periode, tabel data berstriping, bagian
**Ringkasan**, **Catatan**, blok **tanda tangan** (pencetak di kiri, Kepala
Sekolah di kanan — otomatis dari pengaturan sekolah), serta footer
"Dicetak dari ... oleh ... | Halaman X/Y". Tabel besar otomatis pindah
halaman dengan kepala kolom yang diulang; laporan lebar otomatis mendatar.

### A. Pusat laporan per aplikasi

| Aplikasi | Menu | Isi laporan |
|---|---|---|
| **E-Presensi** | Laporan Cetak (PDF/Word/Excel) | Rekap presensi siswa (per kelas / per siswa lengkap dengan % kehadiran), presensi harian sekolah, rekap guru & staf, log pelanggaran & prestasi (poin), izin/status S-I-A + verifikasi. |
| **SIAKAD** | Laporan Cetak (Waka Kurikulum) | Daftar siswa per kelas, penetapan wali kelas, penugasan guru wali (ringkas/rinci), jadwal pelajaran per kelas, rekap penilaian (BB/MB/BSH/SB). |
| **SIAKAD (akun guru)** | Laporan Kelas & Laporan Binaan | **Wali Kelas**: perkembangan kelas yang diampu (kehadiran, poin, status BK, catatan terakhir). **Guru Wali**: daftar siswa binaan + fokus pendampingan — bukti pelaksanaan tugas pendampingan. |
| **BK & UKS** | Laporan Cetak | Log kunjungan UKS, stok obat & P3K (status restock/kedaluwarsa), sesi konseling BK, keputusan BK & panggilan orang tua, pemetaan karier. Isi konseling tetap **tidak dicetak** (rahasia). |
| **Perpustakaan** | Laporan Cetak | Sirkulasi peminjaman (+denda), katalog koleksi, daftar eksemplar, buku tamu, buku terpopuler. |
| **Sarpras** | Laporan Inventaris (PDF/Word/Excel) | Inventaris aset, peminjaman barang, booking ruangan, tiket kerusakan, audit stock opname, bahan habis pakai, riwayat servis. Menu Laporan & Pengingat WA tetap tersedia. |

### B. Cara pakai

1. Buka menu Laporan di aplikasi terkait, pilih **filter** (periode, kelas,
   status, kategori, ruangan, mode guru wali, tahun ajaran).
2. Klik tombol **PDF**, **Word**, atau **Excel** pada kartu laporan — berkas
   langsung terunduh dengan nama rapi (mis. `laporan_presensi_siswa_2026-12-06.pdf`).
3. Tombol **Cetak Laporan** juga tersedia di tempat kerja utama:
   menu **Wali Kelas** (Waka Kurikulum, saat melihat daftar siswa rombel),
   dasbor **Anak Didik & Catatan** (wali kelas), **Siswa Binaan Saya**
   (guru wali), **Daftar Siswa Binaan Guru Wali** (Waka Kurikulum),
   **Pencatatan Poin** dan **Rekapitulasi** (E-Presensi).

### C. Catatan teknis

- Ekspor CSV lama tetap ada (Rekap Presensi, Laporan Sarpras) sebagai
  pelengkap; laporan resmi memakai fasilitas baru ini.
- PDF memakai pustaka **FPDF 1.9** (lisensi permisif, disertakan di
  `config/fpdf/`) — tanpa Composer, tanpa ekstensi tambahan.
- Bagian kop & kepala sekolah mengikuti menu **Identitas Sekolah**
  (satu pengaturan untuk semua aplikasi).
- Server tanpa ekstensi **mbstring** tetap aman: tersedia polyfill
  otomatis di `config/koneksi.php`.
- Perbaikan bug: query notifikasi dasbor SIAKAD (alias `k` hilang pada
  `FROM kelas`) yang membuat halaman Waka Kurikulum menampilkan pesan
  error kini sudah dibereskan.

## 16. Pembaruan v2.8 — Layar Pemantauan baru + barcode kartu mudah discan

### A. Layar Pemantauan Publik (monitor/) desain baru & tidak pernah "mentok"

- Tampilan diganti total menjadi **dashboard TV gelap premium** (glassmorphism:
  bola cahaya melayang, kartu kaca, angka besar menyala, animasi halus).
- Isi layar: kehadiran siswa (ring persentase + 4 kartu status), kehadiran
  guru & staf, **status jurnal mengajar per guru** (hijau = jurnal lengkap,
  kuning = baru sebagian, merah = belum mengisi — guru yang paling perlu
  diperhatikan tampil paling atas), kehadiran per kelas, aktivitas
  perpustakaan/sarpras/UKS, jam besar + badge LIVE dengan penghitung mundur
  pembaruan berikutnya (data dimuat ulang tiap 20 detik).
- **Masalah "selalu Memuat data guru/kelas padahal database benar" sudah
  dibenahi total:**
  1. Koneksi database monitor kini dari **file koneksi.php pusat** di
     folder induk — satu file koneksi untuk SEMUA aplikasi (tidak ada
     lagi file koneksi di folder monitor/aplikasi). Bila database gagal,
     layar monitor tetap menampilkan petunjuk perbaikan sendiri
     (mode lembut `$KONEK_LEMBUT`); ingin memakai koneksi berbeda khusus
     monitor? Ubah `$MON_DB_MANUAL = true` di file pusat.
  2. Bila database benar-benar gagal, layar **menampilkan banner merah dengan
     pesan kesalahan asli + langkah perbaikan** dan mencoba ulang tiap 8
     detik — tidak ada lagi tulisan "Memuat..." yang diam selamanya.
  3. Data JSON dilindungi dari warning PHP dan karakter rusak (respons tetap
     valid), fetch diberi timeout 12 detik + retry otomatis.

### B. Kartu presensi: barcode diperbesar agar scanner 1D (PANDA PRJ 333) mudah memindai

- Barcode Code128 kini digambar **besar memanjang di baris bawah kartu**
  (bukan menyempit di samping foto). Lebar modul ±0,3-0,4 mm dan ruang kosong
  (quiet zone) ≥2,5 mm — sesuai standar scan 1D; versi lama (modul ±0,24 mm,
  quiet zone ±0,4 mm) sering tidak terbaca scanner kelas PANDA PRJ 333.
- Sudah diuji: hasil render kartu berhasil didekode `SIS-0003 (CODE128)` oleh
  pembaca barcode standar.
- Saat mencetak pilih skala **100% (Actual size)**, jangan "Fit to page"
  (lihat bagian 6a butir 6).

## 17. Pembaruan v2.9 — Isi jurnal bisa dibuka dari akun Waka & layar monitor

### A. Akun Waka Kurikulum / Admin / Guru: tombol LIHAT isi jurnal (SIAKAD)

- Di menu **Jurnal Mengajar** setiap baris kini punya **tombol mata (lihat)**
  dan **topik yang bisa diklik** — membuka popup **"Isi Jurnal Mengajar"**
  berisi lengkap: tanggal + jam diisi, slot JP beserta jam pelajaran
  (mis. `Slot 3 - JP 3 (08:30-09:15)`), kelas, guru pengajar, topik,
  **materi/kegiatan penuh**, dan catatan guru.
- Akun **Waka Kurikulum & admin melihat semua jurnal guru**; akun guru hanya
  jurnal miliknya (tetap bisa membuka untuk membaca).
- Tabel dirampingkan agar kolom aksi terlihat tanpa geser di layar 1440px;
  popup ditutup dengan tombol X, klik latar, atau **Esc**.

### B. Layar Pemantauan (monitor/): jurnal hari ini bisa dibuka + diagnosa progress

- Seksi baru **"Jurnal Mengajar Hari Ini"**: kronologi jurnal yang ditulis
  guru (terbaru di depan) lengkap dengan jam diisi, guru, kelas, mapel, slot
  JP, dan cuplikan topik. **Klik kartu = popup isi lengkap jurnal** (topik,
  materi, catatan, slot). Chip pada kartu guru (bagian Kehadiran & Jurnal
  Mengajar) juga bisa diklik untuk membuka jurnal yang sama.
- Tombol **Layar Penuh** di pojok kanan atas (atau tekan **F**) untuk mode
  TV; data tetap memuat ulang otomatis tiap 20 detik.
- **Penyebab umum progress jurnal terlihat kosong padahal database benar**
  kini ikut diperbaiki:
  1. Pencocokan nama guru antara menu Pengguna (Presensi) dan akun guru
     SIAKAD kini **tahan beda penulisan gelar** — `Ahmad Fauzi, S.Kom`,
     `Ahmad Fauzi S.Kom`, dan `Ahmad Fauzi` kini dianggap orang yang sama.
  2. Bila progress tetap kosong, layar menampilkan **petunjuk diagnosa**
     dalam bahasa sederhana di kartu Status Jurnal: jadwal hari ini belum
     diatur di SIAKAD, belum ada akun berjenis Guru di menu Pengguna, atau
     nama guru tidak cocok antar aplikasi — lengkap dengan yang harus dilakukan.
  3. Feed jurnal tetap hidup walau pencocokan nama gagal, karena daftar
     jurnal dibaca langsung dari akun guru SIAKAD (tabel `admins`).

## 18. Pembaruan v3.0 — Lapor Kejadian Guru di Portal + Sinkronisasi Dapodik

### A. Menu Cepat Portal + "Lapor Kejadian Siswa" (E-Presensi)

- Portal kini punya strip **Menu Cepat** (di bawah kartu aplikasi) berisi tiga
  aksi sekali klik: **Lapor Kejadian Siswa**, **Sinkron Data Dapodik**, dan
  **Presensi Mobile (HP)**.
- Menu baru **Lapor Kejadian (Guru)** di E-Presensi (Kedisiplinan) untuk SEMUA
  guru: **scan kartu pelajar** (alat scan USB / ketik NISN), **pilih jenis
  kejadian** dari Aturan Poin (pelanggaran mengurangi poin, prestasi
  menambahkan poin), tulis kronologi, lalu **LAPORKAN**.
- **Tanggal kejadian dicatat sistem**: bawaan hari ini (WIB), boleh dimundur
  maksimal 30 hari untuk laporan menyusul; jam otomatis dari server.
- Laporan masuk ke riwayat poin yang sama (`presensi_poin`) sehingga
  **early warning BK (SP1/SP2), WhatsApp wali kelas/BK/ortu, dan laporan cetak**
  tetap berjalan otomatis. Riwayat bisa difilter "Semua Pelapor" atau
  "Laporan Saya".
- Pencatatan poin versi admin (menu **Pencatatan Poin (Scan)**) tetap ada;
  halaman guru sengaja dibuat lebih sederhana agar lapor <30 detik.

### B. Sinkronisasi Dapodik — pilih sumber data sekolah (E-Presensi + SIAKAD)

- Menu baru **Sinkron Dapodik** (E-Presensi › Data Master; Waka Kurikulum juga
  mendapat tautan di SIAKAD › Data Master). Halaman ini menjawab pertanyaan:
  *"data siswa/guru/mapel/jadwal diisi manual atau diambil dari Dapodik?"*
  — **dua pilihan tersedia, tinggal ganti mode**:
  1. **Pertama — Sistem Saat Ini (Manual)**: seperti sebelumnya, data diinput
     langsung (input per siswa, Import Excel/CSV, generator jadwal SIAKAD).
  2. **Kedua — Sinkron dari Dapodik**: data induk diambil dari Dapodik dan
     sistem menyesuaikan siswa, guru/staf, kelas, mapel, dan beban mengajar.
     Saat mode ini aktif, semua panel menampilkan **banner cyan pengingat**.
- **Dua cara menarik data**:
  - **2A. Impor File Ekspor Dapodik (direkomendasikan, selalu berhasil)**:
    buka aplikasi Dapodik → ekspor data ke Excel/CSV → unggah. Jenis data:
    *Peserta Didik* → siswa (+penempatan kelas), *PTK* → guru/staf (+opsi akun
    login username=NIP), *Rombongan Belajar* → kelas (+wali kelas dari nama
    PTK), *Mata Pelajaran* → mapel SIAKAD, *Pembelajaran* → beban mengajar
    (guru-mapel-kelas). Judul kolom dikenali longgar (nama, nisn, nip,
    jenis_kelamin, rombel/kelas, dst) — tersedia 5 template CSV.
  - **2B. API Server Dapodik (opsional, LAN sekolah)**: aplikasi Dapodik
    menjalankan web service lokal (umumnya `http://IP:5774`). Isi URL + token +
    NPSN, jalankan **Uji Koneksi**, lalu **Tarik** per jenis data. Jalur
    endpoint bisa disesuaikan bila versi Dapodik sekolah berbeda. API hanya
    terjangkau dari jaringan sekolah; bila tidak tersedia, tetap gunakan 2A.
- **Pencocokan data aman**: baris dicocokkan lewat UUID Dapodik (`dapodik_id`),
  lalu NISN/NIP, lalu nama — data poin kehadiran/kehadiran lama TIDAK ikut
  terhapus; opsi "Perbarui data yang sudah ada" mengatur perilaku update.
- **Jadwal per JP**: Dapodik tidak menyimpan jam belajar per slot, jadi hasil
  sinkron berupa beban mengajar (guru-mapel-rombel); jadwal per hari tetap
  digenerate di SIAKAD (**Beban Mengajar → Generate Jadwal Otomatis**).
- Setiap proses dicatat di **Riwayat Sinkronisasi** (tabel `dapodik_log`):
  jenis, sumber (File/API), jumlah tambah/ubah/lewati, waktu, petugas.
- Skema baru otomatis dibuat oleh `pastikan_skema_v2()`; database lama juga
  bisa diperbarui manual lewat `upgrade-v2.sql` (bagian v3.0 di akhir file).

## 19. Pembaruan v3.1 — Login scan kartu di semua aplikasi + Lapor Kejadian terbuka untuk semua staf

### A. Dua cara masuk: USERNAME & PASSWORD **atau** SCAN KARTU

Semua halaman login (E-Presensi, SIAKAD, Perpustakaan, E-Sarpras, BK-UKS, dan
Lapor Kejadian) kini punya **dua panel**: panel username + password yang lama,
dan panel baru **"Kode Kartu (scan pegawai / pelajar)"**. Alat scan USB mode
keyboard (termasuk PANDA 1D RJ333) menembak **di mana saja pada halaman login**
— kode kartu dikirim otomatis tanpa perlu klik kolom dulu. Tanpa alat scan:
ketik kode kartu / NISN / NIP di panel kartu lalu Enter.

Yang terjadi saat kartu ditembak:

| Kartu yang terbaca | Hasil |
|---|---|
| Kartu pegawai yang sudah diatur di **Akun Staf Sistem** (kolom Kode Kartu Login) | Langsung masuk panel admin sesuai peran (aturan aplikasi tetap berlaku: peran hanya bisa masuk aplikasi yang mengizinkannya) |
| Kartu siswa (`users` jenis Siswa) | Masuk layanan mandiri siswa aplikasi itu (Perpustakaan & Booking BK); di aplikasi lain muncul pesan "tidak menyediakan login siswa" |
| Kartu pegawai (`users` jenis Guru/Staf) yang namanya sama dengan akun staf sistem | Masuk sebagai akun staf sistem tersebut (nama akun selalu diambil dari Data Guru/Staf, jadi cocok otomatis) |
| Kartu belum terhubung akun / tidak dikenali | Pesan jelas + tetap bisa masuk dengan username & password |

### B. Lapor Kejadian Siswa kini MINI-APLIKASI untuk semua warga sekolah (kecuali siswa)

Folder baru **`lapor/`** di samping aplikasi lain. Menu Cepat di Portal
("Lapor Kejadian Siswa") membukanya. Yang berubah dari versi sebelumnya:

- **Siapa boleh melapor**: SEMUA peran staf sistem — administrator, kesiswaan,
  guru piket, kurikulum, **guru**, **pustakawan, sarpras, kabeng, toolman, BK,
  UKS** — hanya **siswa yang tidak boleh** (laporan untuk siswa, bukan oleh
  siswa). Sebelumnya hanya peran pengelola E-Presensi yang bisa membuka.
- Alur tidak berubah: **scan kartu pelajar → pilih jenis kejadian**
  (pelanggaran mengurangi poin / prestasi menambah poin) → **tanggal kejadian**
  bawaan hari ini dan boleh dimundur maks. 30 hari → simpan. Poin akumulasi,
  ambang SP1/SP2 ke antrean BK, dan WA notifikasi tetap berjalan.
- Riwayat laporan transparan: semua pelapor bisa melihat, ada filter
  **"Laporan Saya"**.
- Jenis kejadian (aturan poin) tetap dikelola di **E-Presensi → Aturan Poin**;
  satu database `db_sarpras`, jadi tidak ada input ganda.

### C. Menghubungkan kartu pegawai ke akun login (sekali saja)

Masuk **E-Presensi → Akun Staf Sistem** (peran admin), pilih akun, isi kolom
baru **"Kode Kartu Login"** — bisa menembak kartu fisik langsung di kolom itu,
mengisi NIP, atau kode `GUR-xxxx` / `STF-xxxx` pemiliknya. Kode harus unik
antar akun staf; **kosongkan** untuk menonaktifkan login kartu akun tersebut.
Tetap disarankan mengaktifkan password sebagai cadangan.

### D. Database

- Instalasi baru: cukup impor `database.sql` (tabel `admins` sudah memuat
  kolom `kode_kartu` + indeks unik).
- Database lama: jalankan `upgrade-v2.sql` (bagian 6 di akhir file) atau cukup
  buka aplikasi — `pastikan_skema_v2()` otomatis menambah kolom dan indeksnya.

---

## 20. Pembaruan v3.2 — Scan login pakai HP, Cek Kesesuaian Dapodik & sinkron Jadwal Pelajaran

### A. Scan kartu login sekarang BISA pakai HP (kamera)

Semua halaman login (6 aplikasi) kini punya **3 cara masuk lewat kartu**:

1. **Alat scan USB** (mode keyboard + Enter) — seperti sebelumnya.
2. **Tombol "Scan pakai HP"** — kamera belakang HP dipakai langsung untuk
   memindai barcode kartu, lalu sistem langsung login. Kamera langsung
   hanya jalan saat alamat dibuka lewat **HTTPS atau localhost**
   (kebijakan keamanan semua browser modern). Jika sekolah sudah pasang
   SSL di hosting/aaPanel, ini cara paling praktis.
3. **Tombol "Foto & Pindai"** — HP mengambil **foto kartu** (aplikasi
   kamera biasa), barcode di-decode dari foto. Cara ini **jalan di HTTP
   polos**, jadi selalu bisa dipakai di jaringan sekolah yang belum
   ber-SSL. Tips foto: dekat, terang, barcode penuh & tidak buram,
   kartu tidak miring.

File pendukung otomatis dibuat di `assets/` tiap aplikasi:
`kamera_kartu.js` (logika kamera) + `html5-qrcode.min.js` (pustaka,
juga tersedia versi lokal sehingga tetap jalan tanpa internet).
Fitur yang sama juga dipasang di halaman **Lapor Kejadian Siswa**
(E-Presensi & mini-aplikasi Lapor) — guru bisa melaporkan kejadian
dari HP: scan kartu siswa pakai kamera, pilih kejadian, simpan.

### B. Cek Kesesuaian Data dengan Dapodik (sebelum sinkron!)

Menu **E-Presensi → Sinkronisasi Dapodik** sekarang punya panel
**"3. Cek Kesesuaian Data dengan Dapodik (Baca Saja)"** yang menjawab
pertanyaan *"apakah data di aplikasi sudah sesuai dengan data di
Dapodik?"* **sebelum** ada data ditimpa:

- Pilih jenis data (Peserta Didik / PTK / Rombel / Mapel /
  Pembelajaran / Jadwal), berikan data Dapodik via **file ekspor**
  atau **API server Dapodik**, tekan **Cek Kesesuaian**.
- Sistem membandingkan **TANPA mengubah apa pun** dan menampilkan
  ringkasan + status per baris:
  - **Sesuai** — sudah ada di aplikasi dan isinya sama.
  - **Beda** — ada, tapi ada kolom yang berbeda (dirinci:
    mis. `nama "Budi" → "Budi Santoso"`, `kelas "X RPL 1" → "XI RPL 1"`).
  - **Baru** — belum ada di aplikasi, **akan DITAMBAHKAN** saat sinkron.
  - **Hanya di Aplikasi** — tidak ada di data Dapodik yang dicek;
    **tidak disentuh** (tidak pernah ada penghapusan otomatis).
- Baru setelah yakin, jalankan sinkron/impor jenis yang sama dengan
  centang **"Perbarui data yang sudah ada"** bila ingin menimpa.

Pencocokan memakai urutan: UUID Dapodik → NISN/NIP → nama/kode.

### C. Jadwal Pelajaran ikut disinkron dari Dapodik (kalau memang ada)

Jenis data baru **"Jadwal Pelajaran"** tersedia di Impor File (2A),
Tarik API (2B), dan Cek Kesesuaian (3):

- **Bila Dapodik/server sekolah menyediakan data jadwal** (kolom hari,
  jam_mulai/jam_selesai atau jam_ke, kelas, mapel, guru): slot langsung
  mengisi **siakad_jadwal** — dipetakan ke konfigurasi **Jam & Slot**
  SIAKAD (jam ke / jam mulai), tetap **anti bentrok** (guru yang sudah
  mengajar di slot lain dilewati), slot terisi tidak ditimpa tanpa
  centang "Perbarui". Endpoint API bisa diisi di pengaturan 2B kolom
  **Jadwal** (bawaan `/api/JadwalMengajar`, sesuaikan bila versi
  Dapodik sekolah berbeda).
- **Bila Dapodik TIDAK menyediakan** (umumnya begitu — Dapodik tidak
  menyimpan jadwal per hari/jam): halaman menampilkan pesan penjelasan
  dan alternatif yang selalu berhasil — sinkron **Pembelajaran**
  (guru-mapel-kelas + JP/minggu) lalu **Generate Jadwal Otomatis** di
  SIAKAD, atau unggah **file jadwal** berisi hari/jam/kelas/mapel/guru
  (contoh: Template Jadwal di panel 2A).

### D. Database

- Instalasi baru: cukup impor `database.sql` (sudah memuat pengaturan
  `dapodik_ep_jadwal`).
- Database lama: tidak ada tabel/kolom baru — cukup buka aplikasi
  (pengaturan dibuat otomatis) atau jalankan `upgrade-v2.sql`
  (bagian v3.2 di akhir file). File `kamera_kartu.js` &
  `html5-qrcode.min.js` otomatis tersedia di `assets/` tiap aplikasi.

## 21. Pembaruan v3.3 — Menu Cepat beres, ketik NAMA siswa di Lapor Kejadian, Validasi Izin di halaman Wali Kelas + WA otomatis

### A. Menu Cepat "Lapor Kejadian Siswa" kini benar-benar bisa dibuka

Penyebab lama: setelah login di aplikasi Lapor Kejadian, sistem
mengarahkan ke `dashboard.php` yang TIDAK ADA di aplikasi itu (404),
sehingga terasa "tidak bisa diakses lewat Menu Cepat". Sekarang:

- Login Lapor Kejadian selalu berakhir di `lapor_kejadian.php`
  (satu-satunya halaman aplikasi ini).
- Kartu Menu Cepat di Portal kini **sadar-sesi**:
  - Sudah login dengan peran yang diizinkan → klik = langsung ke
    halaman lapor / Dapodik / Presensi Mobile.
  - Belum login (atau akun siswa/wali) → klik = halaman LOGIN aplikasi
    terkait; setelah masuk, langsung dilanjutkan ke halamannya.

### B. Siswa tidak bawa kartu? Ketik NAMA / NISN di halaman Lapor

Kolom pencarian di `lapor/admin/lapor_kejadian.php` sekarang menerima
**tiga cara**: scan kartu, ketik NISN/NIS/kode kartu, atau **ketik
nama siswa**:

- Saat mengetik (minimal 3 huruf) muncul **daftar saran siswa** (nama,
  kelas, NISN, kode kartu, poin) — klik salah satu untuk memilih.
- Ketik lalu tekan Cari/Enter: dicocokkan berurutan kode kartu →
  NISN/NIS → nama mirip. Bila ada beberapa nama cocok, muncul
  **daftar kandidat** untuk dipilih (menghindari salah laporkan).
- API: `lapor/api/lookup.php` (mode `kode=` dan `nama=`).

### C. Validasi izin dari halaman Wali Kelas + notifikasi WhatsApp

- Menu baru di E-Presensi: **"Izin Kelas Binaan (Wali)"**
  (`presensi/admin/izin_wali.php`, peran guru/kesiswaan/kurikulum).
  - **Wali kelas (peran guru)** hanya melihat & memvalidasi izin siswa
    kelas binaannya (termasuk adopsi akun ganda bernama sama).
  - Admin/kesiswaan/kurikulum melihat seluruh pengajuan sekolah.
  - Aksi **Setujui** otomatis mengubah status harian siswa (S/I/A)
    pada tanggal pengajuan; **Tolak** tidak mengubah log.
  - Lonceng notifikasi di E-Presensi untuk wali kelas kini hanya
    menghitung izin kelas binaannya sendiri.
- **WA otomatis ke wali kelas**: setiap orang tua mengajukan izin lewat
  portal orang tua, wali kelas menerima WhatsApp berisi nama siswa,
  kelas, jenis izin (S/I/A), tanggal, pengaju, dan keterangan.
  Nomor diambil dari akun wali kelas (menu Akun Staf Sistem, kolom
  No. WhatsApp). Bisa dimatikan lewat Pengaturan & WA → setting
  `wa_izin_aktif = 0`.

### D. Database

Tidak ada tabel/kolom baru pada v3.3 — instalasi lama cukup salin
timpa file. Instalasi baru tetap cukup impor `database.sql`.

## 22. Pembaruan v3.4 — Titik Absen GPS (Geofencing): anti absen dari mana saja

### A. Masalah yang dijawab

Saat aplikasi di-hosting di internet dengan domain sendiri, layar kiosk
(`presensi/index.php`) bisa dibuka siapa saja. Tanpa proteksi, siswa bisa
"absen" dari rumah dengan mengetik kode kartunya. Sekarang presensi bisa
**dibatasi hanya di titik lokasi yang ditentukan admin, dengan radius
beberapa meter**, memanfaatkan GPS perangkat.

### B. Cara mengaktifkan (menu E-Presensi → "Titik Absen (GPS)")

1. **Buat titik absen**: klik lokasi gerbang di peta (OpenStreetMap,
   tanpa API key) atau tekan **Pakai Lokasi Saya** sambil berdiri di
   gerbang. Atur **radius** (10–5000 m, mis. 50 m). Contoh: *Gerbang
   Utama*, *Gerbang Belakang*.
2. **Aktifkan geofencing** di kartu Pengaturan (setting `geo_aktif`).
3. Selesai. Berlaku di layar kiosk **dan** halaman Scan Mobile (HP).

### C. Alur validasi (dihitung DI SERVER, bukan di browser)

- Perangkat mengirim **koordinat mentah** (lat/lng/akurasi) pada setiap
  scan. Server menghitung jarak (rumus Haversine) ke titik terdekat:
  dalam radius → **diterima**; di luar radius → **DITOLAK** dengan pesan
  jarak titik terdekat (badge merah **DI LUAR AREA** di layar kiosk).
- **Batas akurasi GPS** (default 150 m): koordinat dengan akurasi lebih
  buruk dianggap tidak valid (anti sinyal liar). `0` = tanpa batas.
- **Tanpa GPS?** Ada dua jalur aman:
  1. **Tautan Pemasangan Kios** (disarankan untuk komputer gerbang +
     alat scan USB): admin klik Salin → buka tautan itu SEKALI di
     perangkat gerbang. Token tersimpan di localStorage; scan dari
     perangkat itu diterima tanpa GPS dengan status **Kios Resmi**.
     Tombol "Buat Token Baru" mencabut akses perangkat lama.
  2. Kebijakan `geo_tanpa_gps = terima`: semua scan tanpa GPS diterima
     tetapi tercatat **Tanpa GPS** untuk audit (paling longgar).
  Bila keduanya tidak digunakan, scan tanpa GPS **ditolak** (default,
  paling aman — cocok bila kios adalah HP/tablet).
- **Geofencing aktif tapi belum ada titik**: scan diterima dengan status
  **Tanpa Titik** agar sekolah tidak terkunci — segera tambahkan titik.

### D. Audit & catatan privasi

- Menu Titik Absen menampilkan **Audit Lokasi Scan Terakhir** (12
  terbaru) beserta status (Dalam Radius / Tanpa GPS / Kios Resmi) dan
  jaraknya. Semua scan yang diterima menyimpan koordinat, jarak, dan
  titiknya di `presensi_log` (`geo_d_*` untuk datang, `geo_p_*` untuk
  pulang).
- Browser hanya memberi GPS pada **HTTPS / localhost** — pastikan
  hosting memakai HTTPS. Izin lokasi diminta sekali per perangkat.
- Catatan jujur: GPS di HP bisa dipalsukan oleh aplikasi mock-location.
  Geofencing menyaring absen "dari rumah secara umum", bukan cerdas
  anti-penipuan tingkat militer. Pasangan kuatnya: scan kartu fisik di
  kios gerbang (kartu tidak bisa dibawa rumah secara bersamaan) +
  pemeriksaan berkala halaman Audit.

### E. Database

Tabel & pengaturan baru dibuat **otomatis** saat aplikasi dibuka
(`pastikan_skema_v2()`): tabel `presensi_titik`, kolom `geo_d_*` /
`geo_p_*` pada `presensi_log`, settings `geo_aktif`, `geo_tanpa_gps`,
`geo_akurasi_maks`, `geo_token_kios`. Instalasi lama cukup salin-timpa
file (atau jalankan bagian V3.3 di `upgrade-v2.sql`); instalasi baru
cukup impor `database.sql`.

## 23. Pembaruan v3.5 — Koneksi database SATU FILE (`koneksi.php` di folder induk)

Dulu pengaturan database dan semua helper ditulis di **7 file
`config/koneksi.php`** (satu per aplikasi) + portal + monitor. Pindah
hosting, ganti password MySQL, atau menambah helper berarti menyunting
satu per satu — mudah ada yang terlewat dan satu aplikasi mati sendirian.

Sekarang **semua file `config/koneksi.php` di dalam folder aplikasi
DIHAPUS**. Yang tersisa hanya **SATU FILE**: `koneksi.php` di folder
induk (samping `index.php` portal).

### A. Cara pakai

- Ganti database/host/password? **Sunting blok "KREDENSIAL DATABASE" di
  bagian atas `koneksi.php` SAJA** — semua aplikasi (presensi, siakad,
  perpustakaan, sarpras, bk-uks, lapor, monitor, portal orangtua, dan
  halaman portal) **langsung ikut**, tanpa restart apa pun.
- Saat pindah ke hosting: isi host/user/password/nama database dari
  panel hosting ke blok itu. Contoh penuh ada di komentar dalam file.
- **Jangan buat lagi** file koneksi di dalam folder aplikasi baru —
  cukup `require_once __DIR__ . '/../koneksi.php';` (tambah `../`
  sesuai kedalaman folder).

### B. Cara kerjanya

- Semua halaman memuat file `koneksi.php` pusat; helper bersama (login
  multi-peran, WA/Fonnte, import CSV/XLSX, upload, kode otomatis,
  geofencing presensi, `mon_sambung_db()` monitor) kini didefinisikan
  **SEKALI** — tidak ada lagi duplikat yang bisa berbeda antar aplikasi.
- **Identitas aplikasi (`$APP`) otomatis**: file pusat mendeteksi folder
  pemanggil (presensi/siakad/perpustakaan/sarpras/bk-uks/lapor) dari
  path halaman yang dibuka, lalu mengisi nama, warna aksen, ikon,
  halaman siswa/wali, dan daftar peran dari daftar **`$APP_DAFTAR`** di
  file pusat. Menambah aplikasi baru = satu entri di `$APP_DAFTAR`.
- **Mode lembut**: portal dan layar monitor menetapkan `$KONEK_LEMBUT =
  true` sebelum memuat koneksi — bila database gagal, portal tetap
  terbuka (angka kosong + petunjuk import) dan monitor menampilkan
  petunjuk perbaikannya sendiri. Halaman aplikasi normal tetap menampilkan
  layar "Koneksi Database Gagal" yang ramah.
- Instalasi lama cukup salin-timpa seluruh folder paket; struktur
  database tidak berubah apa pun di pembaruan ini.

### C. Keamanan

- File `.htaccess` di folder induk **memblokir akses langsung** ke
  `koneksi.php`, `database.sql`, `upgrade-v2.sql`, dan file `.md`
  lewat browser (Apache / XAMPP / cPanel). Include dari PHP tidak
  terpengaruh. Di Nginx file PHP tetap aman karena tidak mencetak
  apa pun; blokir `*.sql` secara manual bila perlu.
- Satu kaidah yang dijaga: **jangan pindahkan** `koneksi.php` dari
  folder induk, dan jangan buat salinannya di dalam folder aplikasi.

## 24. Pembaruan v3.6 — Perbaikan "Tidak dapat menghubungi server" + titik absen

### A. Lapor Kejadian: ketik nama / scan selalu "Tidak dapat menghubungi server"

- **Penyebab**: halaman `lapor/admin/lapor_kejadian.php` memanggil
  `fetch('api/lookup.php')`. Karena halamannya berada di folder
  `admin/`, browser mencari `lapor/admin/api/lookup.php` — **tidak
  ada** (file sebenarnya di `lapor/api/lookup.php`) → HTTP 404 →
  JavaScript menampilkan pesan "Tidak dapat menghubungi server".
  Tidak ada hubungannya dengan koneksi internet atau database.
- **Diperbaiki**: semua pemanggilan fetch di halaman `admin/` kini
  memakai jalur benar `../api/...`:
  - `lapor/admin/lapor_kejadian.php` (cari nama + Cari/scan)
  - `presensi/admin/lapor_kejadian.php` dan `presensi/admin/poin_log.php`
  - `siakad/admin/jadwal_view.php` (pindah/hapus jadwal drag-drop)
- Saran nama saat mengetik di Lapor Kejadian kini muncul, dan tombol
  **Cari** / scan kartu langsung menampilkan kartu siswa.

### B. Presensi: ketik NISN kini diterima di Lapor Kejadian & Poin

- `presensi/api/lookup.php` dulu hanya cocok **kode kartu**. Padahal
  halamannya berjanji "ketik NISN lalu Enter". Sekarang bila kode kartu
  tidak ketemu, dicari **NISN/NIS (kolom identitas)** — siswa yang tidak
  membawa kartu tetap bisa diproses. Pesan gagal juga lebih membantu.

### C. PHP 8.1+ tidak lagi mati dengan "Fatal error: mysqli_sql_exception"

- PHP 8.1+ melempar **exception** setiap perintah SQL gagal, sehingga
  pemisah `if ($res)` di halaman tidak sempat bekerja dan halaman bisa
  mati putih. `koneksi.php` pusat kini memanggil
  `mysqli_report(MYSQLI_REPORT_OFF)` di awal — perintah yang gagal cukup
  mengembalikan `false` dan halaman menampilkan pesan yang ramah.
- Kolom tabel `presensi_titik` yang hilang (database buatan versi lama
  geofencing) kini **ditambahkan otomatis** oleh jaring pengaman skema —
  menyimpan titik absen tidak akan gagal "Unknown column" lagi.

### D. Cara memasang

- Salin-timpa seluruh folder paket ke htdocs (folder aplikasi +
  `koneksi.php` + `.htaccess`). Tidak ada perubahan struktur database;
  tabel/kolom baru dibuat otomatis saat halaman pertama dibuka.
- Setelah menimpa file, **tekan Ctrl+F5** di browser agar JavaScript
  lama tidak terpakai dari cache.

## 25. Pembaruan v3.7 — Presensi tanpa kartu (ketik NISN/nama) + WA orang tua

### A. Lapor Kejadian: hanya guru/staff, bukan siswa

- **Ya, benar** — halaman Lapor Kejadian sengaja hanya bisa dibuka
  **akun guru/staff/waka** (admin, kesiswaan, piket, kurikulum, guru,
  pustakawan, sarpras, kabeng, toolman, BK, UKS). **Siswa tidak bisa
  melapor** (mencegah siswa membuat laporan untuk dirinya/temannya).
- Jika jendela browser dibuka oleh siswa, menu cepat hanya menampilkan
  halaman masuk akun guru/staff. Laporan siswa yang tercatat tetap bisa
  dibaca semua pelapor di bagian Riwayat (transparan).

### B. Presensi tanpa kartu: ketik NISN / kode / NAMA siswa

- **Kiosk gerbang** (`presensi/index.php`): kolom input manual kini
  menerima **NISN, kode kartu, atau NAMA siswa**. Saat mengetik nama,
  **daftar saran siswa muncul otomatis** di bawah kolom — pilih salah
  satu, presensi langsung diproses (foto + nama + jam muncul seperti
  scan kartu).
- **Panel admin Presensi** (Pencatatan Poin `poin_log.php` dan Lapor
  Kejadian `lapor_kejadian.php`): sama — saran nama saat mengetik, dan
  pencarian kode yang gagal otomatis mencoba NISN/NIS lalu nama (bila
  lebih dari satu siswa cocok, muncul daftar pilihan agar tidak salah
  orang).
- Server (`api/kiosk_scan.php` & `api/lookup.php`) mengenal tiga cara:
  **kode kartu → NISN/NIS → nama mirip**; nama ambigu tidak diproses
  dan diminta memilih dari daftar saran (anti titip absen).

### C. WA otomatis ke orang tua saat anak presensi (BARU)

- Setiap presensi **DATANG / PULANG** siswa yang berhasil di kiosk atau
  scan mobile otomatis mengirim **WhatsApp ke orang tuanya**, berisi:
  nama anak + kelas, hari/tanggal, **jam kedatangan/kepulangan**, dan
  status (Tepat Waktu / Terlambat X menit).
- **Penerima** = semua akun **Orang Tua/Wali** yang terhubung ke siswa
  (menu **Wali** di aplikasi Presensi → kolom *Anak Terhubung*) dan
  memiliki **nomor WA** terisi. Guru/staff yang ikut scan tidak
  diberitahukan apa pun (tidak punya hubungan orang tua).
- **Sakelar**: menu **Pengaturan & WA** (aplikasi Presensi) → kotak
  "WA Presensi ke Orang Tua" — bisa dimatikan kapan saja. Bawaan:
  **aktif**.
- **Syarat berjalan**: URL + Token gateway WA (mis. Fonnte) terisi di
  menu yang sama. Bila gateway kosong, scan tetap berjalan normal
  tanpa WA (tidak ada pesan gagal yang menumpuk). Semua WA keluar
  tercatat di **Riwayat WA**.
- Tidak ada perubahan struktur database — memakai tabel `wali`,
  `wali_anak`, dan `wa_log` yang sudah ada.

### D. Cara memasang

- Salin-timpa folder paket, lalu **Ctrl+F5** di browser. Isi gateway WA
  + nomor WA orang tua (menu Wali), lakukan satu scan percobaan dan
  periksa Riwayat WA.


