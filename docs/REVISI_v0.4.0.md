# SIMPRES v0.4.0 – Revisi dari Klien dan Fitur Tambahan

Rilis 1 Desember 2026 · [Unduh APK v0.4.0](https://github.com/VibeCoderFinalBoss99/SIMPRES/releases/tag/v0.4.0) ·
Admin Web: https://simpres.tkj3a.my.id/admin · Versi web (iPhone): https://simpres.tkj3a.my.id/app/

Dokumen ini merangkum semua perubahan di versi 0.4.0. Perubahan ini berasal dari dua sumber:

1. **Koreksi dari klien** (UPTD Puskesmas Simbang) setelah mencoba versi 0.3.4.
2. **Tambahan dari tim pengembang**: notifikasi pembaruan, buku panduan, tampilan Roster, dan petunjuk di dalam aplikasi
   yang lebih mudah dipahami pegawai.

Prinsip utama revisi ini: **yang diutamakan adalah jam kerja pegawai**, bukan sekadar jumlah hari hadir. Semua tampilan
dan laporan dibuat sesederhana mungkin, karena pengguna utamanya pegawai yang belum tentu terbiasa memakai aplikasi.

---

## Daftar isi

1. [Ringkasan](#1-ringkasan)
2. [Koreksi dari klien](#2-koreksi-dari-klien)
3. [Fitur tambahan](#3-fitur-tambahan)
4. [Perubahan data yang perlu diketahui](#4-perubahan-data-yang-perlu-diketahui)
5. [Buku panduan](#5-buku-panduan)
6. [Cara memperbarui](#6-cara-memperbarui)
7. [Catatan dan hal yang perlu dicek](#7-catatan-dan-hal-yang-perlu-dicek)

---

## 1. Ringkasan

| Bagian | Sebelum (v0.3.4) | Sesudah (v0.4.0) |
|---|---|---|
| Laporan | Satu tabel, dihitung dalam hari | Dua laporan (Non-shift dan Shift), dihitung dalam **jam kerja** |
| Detail per pegawai | Tidak ada | Jam kerja setiap tanggal, hanya bisa dilihat, bisa diunduh PDF |
| Notifikasi absen | Hanya halaman "berhasil" | Notifikasi HP berisi jam kerja hari ini (check-in) dan lama bekerja (check-out) |
| Rekap di aplikasi | Jumlah hari hadir, terlambat, izin | Ditambah kotak besar **Total jam kerja** bulan ini |
| Jenis kerja pegawai | Non-shift, Shift, Petugas lapangan | **Non-shift** dan **Shift** saja |
| Formulir pegawai | Ada kolom Unit | Unit dihapus, **Jabatan wajib** |
| Tugas lapangan | Hanya petugas lapangan | **Semua pegawai** |
| Shift | Pagi, Siang, Malam | Ditambah **Tengah Malam** |
| Isi jadwal sekaligus | Deretan kotak centang | Formulir **4 langkah** dengan ringkasan |
| Pembaruan aplikasi | Dialog saat Beranda dibuka | Ditambah **notifikasi** dan tombol **Cek Pembaruan** di Profil |
| Panduan | Tidak ada | **Buku panduan PDF** untuk pegawai dan admin, petunjuk di layar diperbaiki |
| Istilah | "Alpa" | **"Tidak masuk kerja"** |

---

## 2. Koreksi dari klien

### 2.1 Rekapan jam kerja

> *"Nanti ada pemberitahuan berapa lama waktu kerja berdasarkan check in dan checkoutnya. Check In (ada notifikasi muncul
> misalnya Hari ini jam kerja anda misal satu jam). Check Out (sama juga seperti check in tapi notifikasinya diubah ke hari
> ini anda kerja ... jam)."*

**Yang sudah dibuat:**

- **Setelah check-in**, muncul notifikasi di HP dan kotak di halaman hasil, misalnya
  *"Jam kerja Anda hari ini 07:30–14:00 (6 jam 30 menit)."* Saat check-in, pegawai belum bekerja, jadi yang ditampilkan
  adalah jam kerja sesuai jadwal hari itu.
- **Setelah check-out**, muncul *"Hari ini Anda bekerja 6 jam 41 menit."* Angka ini dihitung dari jam check-in sampai jam
  check-out yang sebenarnya.

| Check-in berhasil | Check-out berhasil |
|---|---|
| <img src="screenshots/v0.4/app_checkin_jam_kerja.jpg" width="230" alt="Check-in berhasil dengan jam kerja hari ini"> | <img src="screenshots/v0.4/app_checkout_jam_kerja.jpg" width="230" alt="Check-out berhasil dengan lama bekerja"> |

> *"Berapa jam mereka bekerja khusus yang nonshift. Lalu rekapan berapa jam dalam satu bulan total jam kerjanya mereka."*

**Yang sudah dibuat:**

- Halaman **Rekap Jam Kerja** di Admin Web menampilkan untuk setiap pegawai:
  - **Jam kerja wajib**: jumlah jam shift sesuai jadwal yang sudah lewat. Hari libur dan izin yang diterima tidak dihitung.
  - **Total jam kerja**: jumlah jam dari check-in sampai check-out selama sebulan.
  - **Selisih**: hijau jika jam kerja sudah memenuhi, merah jika kurang.
  - **Total terlambat**.
- Hari tanpa check-out tidak dihitung jam kerjanya, dan diberi tanda "belum check-out".
- Tugas lapangan yang diterima admin dihitung bekerja sesuai jam shift hari itu.

<img src="screenshots/v0.4/web_rekap_nonshift.jpg" width="760" alt="Rekap Jam Kerja, laporan Non-shift">

### 2.2 Form tambah pegawai

> *"Di form tempat menambah pegawai baru bagian Jabatan itu harus ada, Unit yang tidak harus ada."*

**Yang sudah dibuat:**

- **Jabatan** wajib diisi. Jika kosong, muncul pesan "Jabatan wajib diisi."
- Kolom **Unit** dihapus dari formulir, daftar pegawai, aplikasi, dan database.

### 2.3 Jenis kerja (role)

> *"Untuk Role diubah ke pemilihan nonshift dan shift saja, tugas lapangan dihapus saja."*

**Yang sudah dibuat:**

- Pilihan jenis kerja tinggal dua:
  - **Non-shift**: otomatis bekerja shift Pagi setiap Senin–Sabtu, tidak perlu diatur.
  - **Shift**: jadwal diatur per bulan di Roster.
- Di bawah pilihan muncul penjelasan singkat, sehingga admin tahu akibat pilihannya.
- Pegawai yang sebelumnya berjenis "Petugas lapangan" otomatis dipindah ke **Non-shift**. Lokasi kerjanya tetap.

<img src="screenshots/v0.4/web_form_pegawai.jpg" width="760" alt="Formulir tambah pegawai">

### 2.4 Mode tugas lapangan

> *"Siapapun bisa mengisi form mode tugas lapangan (Shift maupun non shift)."*

**Yang sudah dibuat:**

- Formulir **Tugas Lapangan** sekarang bisa dipakai semua pegawai.
- Saat absen ditolak karena berada di luar area Puskesmas, muncul tombol biru besar **"Saya Sedang Tugas Lapangan"**.
  Sebelumnya hanya berupa kotak keterangan kecil. Di bawahnya ada tombol **"Coba Lagi (perbarui lokasi)"** untuk pegawai
  yang sebenarnya sudah di Puskesmas.

| Di luar area kerja | Formulir tugas lapangan |
|---|---|
| <img src="screenshots/v0.4/app_tombol_tugas_lapangan.jpg" width="230" alt="Tombol Saya Sedang Tugas Lapangan"> | <img src="screenshots/v0.4/app_formulir_tugas_lapangan.jpg" width="230" alt="Formulir tugas lapangan"> |

### 2.5 Roster

> *"Shift: berbeda tiap bulan. Nonshift: jam kerjanya pagi terus."*

**Yang sudah dibuat:**

- Pegawai **Non-shift** selalu memakai shift **Pagi** secara otomatis. Admin tidak perlu memilih shift tetap lagi.
- Pegawai **Shift** diatur **per bulan** di Roster, karena jadwalnya bisa berbeda setiap bulan.
- Formulir **Isi jadwal sekaligus** hanya menampilkan pegawai Shift (lihat bagian [3.3](#33-tampilan-isi-jadwal-sekaligus)).

### 2.6 Dokumen laporan

> *"Dokumen Report terbagi menjadi dua nantinya ada yang laporan untuk shift dan untuk nonshift."*

**Yang sudah dibuat:**

- Halaman Rekap Jam Kerja punya dua tab: **Laporan Non-shift** dan **Laporan Shift**.
- Laporan Shift juga menampilkan **jam kerja per shift** (Pagi, Siang, Malam, Tengah Malam).
- Setiap laporan bisa diunduh sebagai **CSV**, **Excel**, atau **PDF**. Excel memakai angka jam desimal supaya bisa
  dijumlah. PDF memakai tulisan seperti "192 j 16 m" supaya mudah dibaca.

<img src="screenshots/v0.4/web_rekap_shift.jpg" width="760" alt="Rekap Jam Kerja, laporan Shift">

### 2.7 Laporan diutamakan jam kerja, dan detail per pegawai

Koreksi lanjutan: laporan jangan memakai hari, tetapi total jam kerja, dan ada detail pegawai di hari apa bekerja berapa
jam, yang tidak bisa diganti. Aplikasi juga harus mencatat jam kerja, bukan hanya hari.

**Yang sudah dibuat:**

- Semua angka utama laporan sekarang dalam **jam**.
- Tombol **"Lihat per hari"** membuka **Detail Jam Kerja** satu pegawai. Isinya setiap tanggal: jadwal, jam masuk, jam
  pulang, jam kerja, dan keterangan (tepat waktu, terlambat, izin, tugas lapangan, tidak masuk kerja, libur).
- Halaman ini **hanya bisa dilihat**, tidak ada tombol ubah. Jika ada jam yang salah, jalurnya tetap lewat
  **Koreksi Absensi** dari pegawai yang diperiksa admin. Detail ini bisa diunduh sebagai PDF.
- Di aplikasi, **Beranda** dan **Riwayat** menampilkan kotak besar **Total jam kerja** bulan ini. Kotak ini dibandingkan
  dengan jam kerja wajib ("sudah terpenuhi" atau "kurang ..."). Setiap kartu hari di Riwayat menunjukkan jam kerja hari itu.

<img src="screenshots/v0.4/web_detail_jam_kerja.jpg" width="760" alt="Detail jam kerja per pegawai">

| Beranda | Riwayat (kalender) | Riwayat (jam kerja per hari) |
|---|---|---|
| <img src="screenshots/v0.4/app_beranda_jam_kerja.jpg" width="220" alt="Beranda dengan total jam kerja"> | <img src="screenshots/v0.4/app_riwayat_kalender.jpg" width="220" alt="Kalender riwayat"> | <img src="screenshots/v0.4/app_riwayat_jam_kerja.jpg" width="220" alt="Jam kerja per hari di Riwayat"> |

### 2.8 Istilah "Alpa"

Koreksi lanjutan: ganti kata **Alpa** menjadi **Tidak masuk kerja**.

**Yang sudah dibuat:** semua tulisan "Alpa" di aplikasi, Admin Web, dan file unduhan diganti "Tidak masuk kerja".
Di beberapa tempat yang sempit tertulis "Tidak masuk" atau "Tdk masuk".

---

## 3. Fitur tambahan

### 3.1 Shift Tengah Malam

- Shift baru **Tengah Malam** dengan jam **00.00–07.30**. Jamnya bisa diubah admin di Roster → Kelola shift.
- Pegawai shift Tengah Malam boleh check-in mulai 60 menit sebelum pukul 00.00. Absennya otomatis tercatat untuk tanggal
  shift tersebut.
- Shift Malam (21.00–07.00): check-out keesokan pagi sekarang tetap tercatat di tanggal masuk. Sebelumnya check-out itu
  ditolak dengan pesan "belum check-in".

<img src="screenshots/v0.4/web_shift.jpg" width="760" alt="Daftar shift">

### 3.2 Notifikasi pembaruan dan tombol cek pembaruan

- Aplikasi memeriksa versi baru secara berkala di latar belakang. Jika ada, muncul notifikasi
  **"Versi baru SIMPRES tersedia"** sekali untuk setiap versi.
- Di **Profil** ada kartu **Bantuan** berisi tiga tombol besar:
  - **Unduh Buku Panduan (PDF)**: mengunduh buku panduan pegawai ke folder Download HP.
  - **Tampilkan Petunjuk di Layar**: menampilkan lagi petunjuk langkah demi langkah.
  - **Cek Pembaruan Aplikasi**: selalu memberi jawaban yang jelas, yaitu "ada versi baru" (lalu Unduh & pasang),
    "sudah versi terbaru", atau "tidak bisa memeriksa, cek internet".
- Di bawah tombol tertulis versi aplikasi yang terpasang di HP.

<img src="screenshots/v0.4/app_profil_bantuan.jpg" width="230" alt="Kartu Bantuan di Profil">

### 3.3 Tampilan Isi jadwal sekaligus

Bagian Roster yang paling sering dipakai dibuat ulang menjadi formulir bertahap:

1. **Pilih pegawai**: hanya pegawai Shift, dengan kotak cari, tombol "Pilih semua", dan jumlah yang dipilih.
2. **Tentukan periode**: bulan mulai dan bulan akhir, dengan tombol cepat 1, 3, 6, atau 12 bulan.
3. **Pilih shift dan hari kerja**: kartu shift berwarna dan tombol hari, dengan tombol cepat Senin–Sabtu, Senin–Jumat,
   atau Setiap hari.
4. **Pengaturan tambahan**: hari lain diisi Libur, dan pilihan untuk mengganti jadwal yang sudah ada (dengan peringatan).

Di sebelah kanan ada **Ringkasan** yang selalu terlihat: siapa saja yang dipilih, periode, shift, hari kerja, jumlah jadwal
yang akan dibuat, dan **contoh kalender** bulan pertama. Sebelum disimpan, admin diminta mengonfirmasi.

<img src="screenshots/v0.4/web_isi_jadwal_sekaligus.jpg" width="760" alt="Isi jadwal sekaligus 4 langkah">

### 3.4 Petunjuk di layar yang lebih mudah

Aplikasi dipakai pegawai berbagai usia, jadi petunjuk di dalam aplikasi diperbaiki:

- Ada **langkah sambutan** di awal yang menjelaskan kegunaan SIMPRES.
- Huruf lebih besar, tombol **Lanjut** dan **Kembali** lebar, dan tulisan "Langkah 1 dari 5".
- Kalimatnya lebih pendek dan menjelaskan apa yang harus ditekan.
- Petunjuk baru muncul pertama kali di halaman **Riwayat**, **Di Luar Area**, dan **Tugas Lapangan**.

| Langkah sambutan | Bagian yang disorot |
|---|---|
| <img src="screenshots/v0.4/app_petunjuk_sambutan.jpg" width="230" alt="Petunjuk langkah sambutan"> | <img src="screenshots/v0.4/app_petunjuk_langkah.jpg" width="230" alt="Petunjuk dengan bagian yang disorot"> |

### 3.5 Perbaikan tampilan lain

- **Tombol Menu Admin Web** di layar kecil (HP/tablet) sekarang tombol biru bertuliskan "Menu". Sebelumnya kotak polos
  dengan garis hitam.
- **Tulisan di tombol biru versi web** (iPhone) sekarang putih dan jelas. Sebelumnya abu-abu gelap.
- Laporan PDF tidak lagi terpotong di pinggir kertas, dan catatan di bawah tabel dipecah per baris.

---

## 4. Perubahan data yang perlu diketahui

Perubahan berikut sudah dijalankan di database hosting pada 1 Desember 2026. Data pegawai dicadangkan dulu sebelum diubah.

| Perubahan | Akibat |
|---|---|
| Kolom Unit dihapus | Isi Unit pegawai tidak tampil lagi di mana pun |
| Jenis kerja "Petugas lapangan" dihapus | 4 pegawai yang sebelumnya Petugas lapangan sekarang **Non-shift** (shift Pagi) |
| Non-shift selalu shift Pagi | Pegawai Non-shift otomatis memakai jam 07.30–14.00 setiap Senin–Sabtu |
| Shift Tengah Malam ditambahkan | Bisa dipilih di Roster untuk pegawai Shift |

Jika ada pegawai bekas Petugas lapangan yang seharusnya Shift, ubah jenis kerjanya di **Data Pegawai**, lalu isi jadwalnya
di **Roster**.

---

## 5. Buku panduan

Dua buku panduan bergambar dibuat untuk versi ini. Setiap gambar diberi **kotak merah bernomor** pada bagian yang harus
ditekan, dan nomornya sama dengan nomor langkah di sebelahnya.

| Buku | Isi | Cara membuka |
|---|---|---|
| [Buku Panduan Pegawai](https://simpres.tkj3a.my.id/panduan/panduan-pegawai-simpres.pdf) (16 halaman) | Masuk, Beranda, jam kerja, check-in, check-out, di luar area, tugas lapangan, riwayat, izin, koreksi, notifikasi, profil, tanya jawab | Aplikasi → Profil → **Unduh Buku Panduan (PDF)** |
| [Buku Panduan Admin](https://simpres.tkj3a.my.id/panduan/panduan-admin-simpres.pdf) (13 halaman) | Dashboard, data pegawai, lokasi kerja, shift, roster, isi jadwal sekaligus, persetujuan, rekap jam kerja, detail per pegawai, konfigurasi, tanya jawab | Admin Web → menu samping **Panduan Admin** |

| Sampul panduan pegawai | Contoh halaman pegawai | Sampul panduan admin | Contoh halaman admin |
|---|---|---|---|
| <img src="screenshots/v0.4/panduan_pegawai_hal1.jpg" width="170" alt="Sampul panduan pegawai"> | <img src="screenshots/v0.4/panduan_pegawai_hal6.jpg" width="170" alt="Halaman Beranda di panduan pegawai"> | <img src="screenshots/v0.4/panduan_admin_hal1.jpg" width="170" alt="Sampul panduan admin"> | <img src="screenshots/v0.4/panduan_admin_hal8.jpg" width="170" alt="Halaman Isi jadwal sekaligus di panduan admin"> |

Gambar di buku panduan diambil dari data contoh, bukan data pegawai asli.

---

## 6. Cara memperbarui

| Pengguna | Cara |
|---|---|
| Pegawai dengan aplikasi v0.3.2 atau lebih baru | Buka aplikasi, tekan **Unduh & pasang** saat muncul "Versi baru tersedia", atau buka Profil → **Cek Pembaruan Aplikasi** |
| Pegawai yang belum punya aplikasi | Unduh `SIMPRES.apk` dari [halaman rilis v0.4.0](https://github.com/VibeCoderFinalBoss99/SIMPRES/releases/tag/v0.4.0), lalu pasang. Butuh Android 8.0 ke atas |
| Pengguna iPhone (versi web) | Buka https://simpres.tkj3a.my.id/app/. Tampilan baru termuat otomatis, atau tekan Profil → **Cek Pembaruan Aplikasi** |
| Admin | Admin Web sudah diperbarui di hosting, tidak perlu memasang apa pun |

---

## 7. Catatan dan hal yang perlu dicek

- **Jam shift Tengah Malam** (00.00–07.30) adalah usulan tim. Mohon dicek dan diubah di Roster → Kelola shift jika jam di
  Puskesmas berbeda.
- **Jam kerja wajib** hanya dihitung sampai kemarin dan sejak tanggal akun pegawai dibuat. Pegawai baru tidak langsung
  dihitung kurang jam atau tidak masuk kerja.
- **Lupa check-out**: jam kerja hari itu tidak dihitung sampai pegawai mengajukan Koreksi Absensi dan admin menerimanya.
- Notifikasi jam kerja, notifikasi versi baru, dan unduhan buku panduan perlu dicoba bersama di HP pegawai.

Riwayat perubahan singkat semua versi ada di [CHANGELOG.md](CHANGELOG.md).
