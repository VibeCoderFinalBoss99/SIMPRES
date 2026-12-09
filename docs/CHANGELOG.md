# Riwayat Perubahan SIMPRES

Format: setiap versi berisi bagian **Ditambah**, **Diubah**, dan **Diperbaiki**. Diurutkan dari versi paling awal. Versi yang belum dirilis ditandai *rencana*.

## [0.1.0] – 11 November 2026 (Minggu 12)

### Ditambah
- Proyek Android Kotlin dengan layout XML (package `com.simpres.app`, Android 8.0 ke atas) dan Navigation Component.
- 29 layout halaman, termasuk Splash, Onboarding, Login, Lupa Kata Sandi, Beranda, Tentang Aplikasi, dialog keluar.
- Tema terang dan gelap, font Lexend, ikon, dan latar komponen (kartu, chip, tombol, input).
- BaseFragment, bottom navigation, dan pemeriksaan koneksi internet.
- Alur check-in dengan aturan radius 150 m (data contoh), halaman Di Luar Radius dan Tersimpan Offline.
- Dokumentasi screenshot tampilan di README.

### Diperbaiki
- Jarak ikon pada tombol dan menu, ditambah animasi ikon ringan.

## [0.2.0] – 18 November 2026 (Minggu 13)

### Ditambah – Basis data dan REST API
- ERD 10 tabel (`docs/diagram/erd_simpres.png`), flowchart absensi dan izin, serta skrip `docs/database/simpres.sql` (pegawai, lokasi kerja, shift, jadwal, absensi, izin, koreksi, tugas lapangan, notifikasi, token perangkat).
- Proyek Laravel di `backend/` dengan login token Laravel Sanctum.
- 32 endpoint REST API (`backend/API.md`): login, absensi, riwayat, izin, koreksi, tugas lapangan, jadwal, lokasi, notifikasi.
- Aturan validasi absensi di server: jarak Haversine maksimal radius lokasi (150 m), batas akurasi GPS, penolakan lokasi palsu,
  satu check-in per hari, check-out setelah check-in, status terlambat sesuai shift, pegawai berizin tidak perlu check-in.
- CRUD izin dan cuti (dengan lampiran foto), koreksi absensi, tugas lapangan (dengan foto), file tersimpan di storage private.

### Ditambah – Admin Web
- Dashboard: kartu ringkasan, grafik kehadiran 7 hari, daftar perlu ditinjau, aktivitas terbaru.
- Review & Persetujuan: daftar dan detail berdampingan, terima atau tolak dengan catatan, notifikasi ke pegawai.
- Data Pegawai, Lokasi Kerja (peta dan radius), Roster mingguan dan pengaturan per bulan, Rekap & Ekspor CSV.
- Audit Log: jejak keputusan, penambahan pegawai, perubahan lokasi dan konfigurasi, bisa diekspor CSV.
- Konfigurasi: batas akurasi GPS dan penolakan lokasi palsu langsung dipakai server.

### Ditambah – Aplikasi Android
- Aplikasi tersambung ke REST API: login, Beranda dengan data hari ini, check-in dengan GPS asli, check-out dengan tombol geser,
  riwayat per bulan, jadwal, ajukan dan batalkan izin, koreksi absensi, tugas lapangan dengan foto kamera, notifikasi, profil, keluar.
- Antrean offline: absensi tanpa internet disimpan di HP dan dikirim ulang saat online.
- Intro animasi Lottie di Splash dan onboarding 3 halaman dengan animasi.
- Panduan awal (coach mark) yang menyorot tombol penting saat pertama kali masuk Beranda, bisa diulang dari Profil.
- Logo SIMPRES (pin lokasi, tanda centang, cincin radius emas) sebagai ikon aplikasi dan di halaman Login serta Tentang Aplikasi.
- Pilihan mode tampilan Ikuti sistem / Terang / Gelap di Pengaturan, tersimpan di HP.

### Diubah
- Ikon aplikasi tidak lagi memakai latar hijau bawaan Android Studio.
- Warna ikon status bar mengikuti mode terang atau gelap.
- Tugas lapangan yang diterima admin dihitung hadir di rekap.
- Tombol "Geser untuk Check-out" kini benar-benar bisa digeser.

### Pengujian
- 133 test otomatis backend lulus (`php artisan test`).
- Alur aplikasi diuji di emulator: login, check-in, check-out, izin, riwayat, jadwal, notifikasi.
- Admin Web diuji di browser: semua halaman terbuka, persetujuan izin mengirim notifikasi ke aplikasi.

## [0.3.0] – 25 November 2026 (sedang berjalan, Minggu 14)

Minggu pengujian fitur dan perbaikan bug.

### Ditambah
- Lupa kata sandi lewat email: endpoint `POST /api/forgot-password` (cari akun lewat NIP atau email), email berbahasa
  Indonesia, halaman web `/reset-password` untuk membuat sandi baru. Semua login lama dikeluarkan setelah sandi diganti.
- Peta OpenStreetMap di halaman check-in dan di luar radius: radius 150 m, titik Puskesmas, posisi pegawai, bisa digeser dan di-zoom.
- Pilihan Cuti di formulir izin aplikasi (rentang tanggal, lampiran opsional).
- APK rilis bertanda tangan di GitHub Releases, dengan QR unduhan (`docs/qr_download_simpres.png`).
- Notifikasi HP seketika lewat Firebase Cloud Messaging untuk keputusan admin (izin, koreksi, tugas lapangan),
  dengan cadangan pengecekan berkala (WorkManager). Server: `PushNotifier` (FCM HTTP v1, tanpa package tambahan).
- Sinkronisasi otomatis antrean offline di latar belakang dengan WorkManager (`data/Background.kt`).
- Menu Koreksi Absensi di Profil.
- Skema fitur dan pengujian lengkap per peran (`docs/SKEMA_PENGUJIAN.md`) dan screenshot baru (`docs/screenshots/v0.3/`).

### Diperbaiki
- Halaman lupa kata sandi sebelumnya tidak mengirim apa pun dan menampilkan email contoh.
- Tulisan contoh desain dan slider check-out sempat muncul sebentar saat membuka Beranda.
- Layar "Pengajuan terkirim" menampilkan data contoh, sekarang data pengajuan yang baru dikirim.
- Formulir tugas lapangan menampilkan lokasi contoh, sekarang koordinat GPS asli dan nama lokasi wajib diisi.
- Absensi dari antrean offline tercatat `online` di server, sekarang `offline`.
- Server bisa diakses dari luar laptop (alamat dan tautan memakai HTTPS di belakang proxy).
- Halaman Koreksi Absensi tidak punya pintu masuk, sekarang ada menu Koreksi Absensi di Profil.
- Aplikasi crash saat menekan Ambil foto tugas lapangan (izin kamera belum diminta), sekarang izin diminta dulu.
- Peta kosong sebagian atau tidak muncul di jaringan lambat, sekarang tile diunduh paralel, utuh, dan dicoba ulang.
- Daftar lengkap 17 bug beserta penyebab dan perbaikannya: `docs/BUG_DAN_PERBAIKAN.md`.

### Pengujian
- 141 test otomatis backend lulus.
- Pengujian per peran (admin, pegawai non-shift, pegawai shift, petugas lapangan), notifikasi, dan integrasi direkam video
  dan difoto per langkah (`docs/videos/`, `docs/pengujian/`, `docs/HASIL_PENGUJIAN.md`). Semua langkah lulus.
- Admin Web diuji di browser: dashboard, pegawai, lokasi, roster, review, rekap, audit log, konfigurasi.

### Belum dikerjakan (lanjut ke 1.0.0)
- [ ] CameraX, token di Android Keystore, penguncian perangkat.
- [ ] Jam absensi offline sesuai jam di HP.
- [x] Hosting permanen dengan HTTPS (selesai: https://kelompok4.tkj3a.my.id).
- [ ] Token login terenkripsi dengan Android Keystore.
- [ ] Pengujian bersama pegawai Puskesmas dan evaluasi mitra.

## [1.0.0] – 2 Desember 2026 (rencana, Minggu 15)

### Ditambah
- [x] Backend dan Admin Web dipasang di hosting dengan HTTPS.
- [x] APK rilis untuk pegawai.
- [ ] Video demonstrasi dan laporan akhir PjBL.

### Diubah
- Akun contoh diganti akun asli pegawai, kata sandi awal dibuat oleh admin.

## [0.4.0] – 1 Desember 2026

### Ditambah
- Rekap Jam Kerja: laporan dipisah **Non-shift** dan **Shift**, berisi total jam kerja, jam kerja wajib, selisih, dan terlambat (bukan jumlah hari). Laporan Shift berisi jam kerja per shift. Unduh CSV, Excel, PDF.
- Detail jam kerja per pegawai (jam kerja setiap tanggal) di Admin Web, hanya bisa dilihat, bisa diunduh PDF.
- Notifikasi jam kerja setelah check-in (jadwal hari ini) dan check-out (lama bekerja); kotak jam kerja di halaman hasil absen.
- Kotak **Total jam kerja** bulan ini di Beranda dan Riwayat aplikasi.
- Shift **Tengah Malam** (00.00-07.30). Shift yang melewati tengah malam: check-out keesokan pagi tetap tercatat di tanggal masuk.
- Notifikasi versi baru aplikasi, tombol **Cek Pembaruan Aplikasi** dan **Unduh Buku Panduan (PDF)** di Profil.
- Buku panduan pegawai dan admin (PDF bergambar dengan penanda merah), tautan Panduan Admin di menu Admin Web.
- Petunjuk di layar diperbaiki: langkah sambutan, tombol Kembali, huruf lebih besar, petunjuk di Riwayat, Di Luar Area, dan Tugas Lapangan.

### Diubah
- Jenis kerja tinggal **Non-shift** (otomatis shift Pagi) dan **Shift** (diatur per bulan). Petugas lapangan dihapus.
- Tugas Lapangan bisa diajukan semua pegawai; tombol "Saya Sedang Tugas Lapangan" di halaman Di Luar Area dibuat jelas.
- Kolom Unit dihapus (`docs/database/update_v0.4.0.sql`); Jabatan wajib diisi.
- Formulir Roster "Isi jadwal sekaligus" menjadi 4 langkah dengan ringkasan dan contoh kalender.
- Istilah "Alpa" diganti "Tidak masuk kerja".

### Diperbaiki
- Teks tombol biru di versi web tampil putih (sebelumnya abu-abu gelap).
- Tombol Menu Admin Web di layar kecil lebih jelas.

## [0.4.1] – 1 Desember 2026

### Diperbaiki
- Petunjuk di layar langkah terakhir: tombol **Saya Mengerti** terpotong. Tombol kini memanjang sesuai teks dan tidak ada ruang kosong di bawahnya.
- Langkah petunjuk **Geser untuk absen** tidak pernah muncul; petunjuk Beranda dan Riwayat kini tampil setelah data selesai dimuat, sehingga sorotannya tepat.
- Teks petunjuk tombol geser menyebut "lingkaran biru"; diganti menjadi "kotak kuning bergambar panah" sesuai tampilan.
- Tulisan terpotong saat huruf HP diperbesar: semua tombol, label, dan kolom isian kini ikut memanjang.
- Pilihan jenis izin dan jenis masalah koreksi kini tersusun dua kolom (sebelumnya pilihan terakhir terpotong); tombolnya lebih tinggi supaya mudah ditekan.
- Tab Izin & Cuti (Semua, Menunggu, Diterima, Ditolak) kini selalu terlihat tanpa digeser.
- Label Jam Masuk dan Jam Pulang di Beranda kini sejajar dalam satu baris.
- Ikon di halaman check-in kini tanda peringatan merah saat di luar area (sebelumnya tetap centang hijau). Jarak jauh ditulis dalam km, misalnya "29,7 km".
- Tanggal di formulir izin ditulis 01/12/2026. Judul kelompok di Konfigurasi menjadi "Akun". Tulisan versi lama "v1.0" dihapus.

### Diubah (Admin Web)
- Tampilan HP: tombol Menu, kolom cari, dan lonceng dalam satu baris; judul halaman selebar layar.
- Tabel Pegawai, Dashboard, Audit Log, dan Shift tampil sebagai kartu di HP. Laporan Shift tampil sebagai kartu sejak ukuran tablet.
- Roster di HP: navigasi minggu satu baris, kolom nama tetap terlihat saat tabel digeser, keterangan warna tidak terpotong.
- Jam per shift di Rekap ditulis ringkas (misalnya "53j 44m").
- Buku panduan pegawai dan admin diperbarui dengan gambar terbaru.

## [0.4.2] – 1 Desember 2026

### Ditambah
- **Lupa kata sandi dengan kode 6 angka.** Pegawai mengisi NIP atau email, memilih **Kode lewat WhatsApp** atau **Kode lewat Email** (nomor dan email ditampilkan tersamar), lalu mengetik kode dan kata sandi baru langsung di aplikasi tanpa membuka halaman web. Tautan email lama tetap tersedia sebagai pilihan.
- Kode berlaku 10 menit, maksimal 5 kali salah, kode baru bisa diminta sekali per menit. Setelah kata sandi diganti, semua HP yang masih login diminta masuk ulang.
- Pengiriman WhatsApp memakai Fonnte. Jika WhatsApp tidak tersedia atau gagal, pegawai diarahkan memilih email.
- Form masukan untuk pengembang dibuat di Tally (di luar aplikasi), jawaban dikirim ke email pengembang.

### Diperbaiki
- Versi web: hitung mundur "Kirim ulang" tampil sebagai "%1$02d".

## [0.5.0] – 1 Desember 2026

### Ditambah
- **Foto wajah (selfie) saat check-in dan check-out** sebagai bukti kehadiran, di aplikasi Android dan website (termasuk iPhone). Bukan pengenalan wajah otomatis: foto tidak memengaruhi sah atau tidaknya absen.
- Persetujuan pegawai ditanyakan sekali dan bisa diubah kapan saja di Profil → Pengaturan & tampilan. Pegawai yang tidak setuju tetap bisa absen tanpa foto.
- Admin Web: tombol **Foto** di Rekap Jam Kerja → Lihat per hari untuk melihat selfie masuk dan pulang.
- Foto disimpan private, dikecilkan dan dibersihkan dari metadata (termasuk lokasi GPS di foto), dihapus otomatis setelah 90 hari, dan setiap kali admin membuka foto tercatat di log audit. Penjelasan lengkap: [KEAMANAN_FOTO_ABSEN.md](KEAMANAN_FOTO_ABSEN.md).

### Database
- Kolom baru `users.photo_consent_at`, `attendances.check_in_photo_path`, dan `attendances.check_out_photo_path` ([update_v0.5.0.sql](database/update_v0.5.0.sql)).

## [0.5.1] – 2 Desember 2026

### Ditambah
- **Pengingat absen di HP:** notifikasi 15 menit sebelum jam masuk jika belum check-in, dan tepat di jam pulang jika sudah check-in tetapi belum check-out. Status dicek ulang ke server sebelum muncul, shift malam yang selesai besok pagi ikut dihitung, dan waktu memakai WITA walaupun zona waktu HP salah.
- Admin Web: tanda **i** dengan keterangan di setiap fitur utama.
- Review & Persetujuan: tab **Semua** yang menampilkan izin, koreksi, dan tugas lapangan sekaligus (jadi tab bawaan).

### Diubah
- Menu Rekap Jam Kerja menjadi **Rekap Absensi** (isi tetap jam kerja), tanpa kartu ringkasan.
- Export Excel, PDF, dan CSV didesain ulang: kop, periode, jam ditulis "x jam y menit", PDF dengan kolom tanda tangan.
- **Tugas lapangan yang diterima admin dicatat sebagai check-in** (jam masuk = waktu laporan dikirim), jadi tombol di aplikasi berubah menjadi Check-out. Check-out dari lokasi tugas tanpa konfirmasi admin, cukup dengan foto saat pulang (wajib). Lokasi palsu tetap ditolak.
- **Batas jam kerja Non-shift (revisi klien):** jam kerja yang dihitung paling banyak 7 jam per hari Senin–Kamis dan Sabtu, 5 jam pada Jumat (40 jam per minggu). Berlaku di rekap, export, aplikasi, dan pesan check-out. Pegawai shift tidak dibatasi.

### Diperbaiki
- Sakelar di halaman Konfigurasi menampilkan dua bulatan.
- Keterangan tanda **i** di kolom Detail Rekap Absensi terpotong di tepi tabel.

## [0.5.6] – 10 Desember 2026

### Diubah
- **Foto wajah wajib setiap check-in dan check-out** (Android dan web), supaya tidak bisa titip absen. Pilihan "Tidak, tanpa foto" dan menu Foto wajah saat absen di Pengaturan dihapus. Server menolak absen tanpa foto dengan pesan yang jelas, termasuk dari aplikasi versi lama.
- Absen yang tersimpan offline ikut menyimpan foto wajahnya (di folder private aplikasi), lalu terkirim bersama foto saat internet kembali.
- Admin Web: keterangan "Foto wajah: setuju/belum setuju" di Data Pegawai dihapus karena foto sekarang wajib untuk semua.
- Akun tetap tidak dikunci ke satu HP: jika HP rusak, pegawai cukup masuk di HP lain.

### Diperbaiki
- Halaman **Izin & Privasi** menampilkan status izin Lokasi, Kamera, dan Notifikasi yang sebenarnya (Diizinkan / Belum diizinkan). Sebelumnya selalu tertulis "Diizinkan" walaupun izin belum diberikan.

## [0.5.5] – 8 Desember 2026

### Diperbaiki
- **Nomor WhatsApp (dan data akun lain) yang diganti admin langsung terlihat di aplikasi.** Halaman Profil dan Pengaturan mengambil data akun terbaru dari server setiap kali dibuka (Android dan web). Admin bisa mengganti nomor pegawai berapa kali pun.
- Nomor HP yang diisi admin di Data Pegawai disimpan dengan format yang sama seperti di aplikasi (0812...). Nomor yang tidak valid ditolak.
- Buku panduan: tanda centang, panah, dan ikon Daftar Isi tidak lagi tampil sebagai "?" di aplikasi PDF HP. File unduhan dari aplikasi memakai nama versi (Panduan-Pegawai-SIMPRES-v0.5.5.pdf) supaya tidak tertukar dengan panduan lama.

## [0.5.4] – 3 Desember 2026

### Ditambah
- **Nomor WhatsApp diisi sendiri** di Profil > Pengaturan & tampilan > Nomor WhatsApp (aplikasi Android dan web). Nomor ini dipakai untuk mengirim kode lupa kata sandi. Hanya bisa diisi setelah login, supaya orang lain tidak bisa mengganti nomor tujuan kode.

### Diperbaiki
- Buku panduan Admin dan Pegawai: nomor kotak merah sekarang sama persis dengan nomor langkah (tidak ada lagi nomor dobel atau yang hilang).

## [0.5.3] – 3 Desember 2026

### Ditambah
- Riwayat lebih cepat: bulan yang sudah dibuka langsung tampil dari cache lalu diperbarui dari server di belakang, pindah tab Semua/Rutin/Lapangan tanpa mengunduh ulang, dan data terakhir tetap tampil saat sinyal hilang (aplikasi Android dan web).
- Hosting lebih aman: selalu HTTPS, header keamanan browser, file rahasia ditolak, dan alamat utama langsung membuka login Admin Web.

### Diperbaiki
- Halaman **Tentang Aplikasi** masih menampilkan teks contoh "1.0.0 (build 1)" dan "28 Okt 2026". Sekarang menampilkan versi dan tanggal rilis yang sebenarnya.

## [0.5.2] – 2 Desember 2026

### Ditambah
- Tombol **Kirim Masukan** di kartu Bantuan halaman Profil (aplikasi Android dan web). Membuka formulir masukan untuk pengembang di browser.
- Admin Web: tombol **Ambil libur nasional otomatis** di Konfigurasi. Tanggal merah dan cuti bersama tahun ini dan tahun depan diambil dari kalender libur nasional, digabung dengan daftar yang sudah ada. Hari Minggu tetap otomatis libur untuk pegawai Non-shift.
- Admin Web: daftar panjang dibagi per halaman: Rekap Absensi, Roster mingguan, Audit Log, absensi hari ini di Dashboard, dan pegawai di Lokasi Kerja.

### Diperbaiki
- APK v0.5.1 dan v0.5.2 yang pertama terunggah memakai build pengujian (alamat server lokal), sehingga login gagal "Server tidak bisa dihubungi". APK v0.5.2 sudah diganti dengan build release yang benar.
