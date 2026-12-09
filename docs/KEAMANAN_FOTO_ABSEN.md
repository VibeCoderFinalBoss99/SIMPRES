# Keamanan Foto Wajah (Selfie) saat Absen

Mulai versi 0.5.0, SIMPRES bisa mengambil **foto wajah (selfie)** saat pegawai check-in dan check-out.
Foto ini hanya **bukti kehadiran** untuk mencegah titip absen. SIMPRES **tidak** melakukan pengenalan wajah
otomatis: foto tidak dicocokkan oleh komputer, tidak dianalisis AI, dan tidak memengaruhi sah atau tidaknya
absen. Keputusan absen tetap dari lokasi (radius 150 m) dan jadwal, sama seperti sebelumnya.

Dokumen ini menjelaskan bagaimana foto tersebut dilindungi, dari HP pegawai sampai dilihat admin.

## Ringkasan

| Pertanyaan | Jawaban singkat |
|---|---|
| Siapa yang bisa melihat foto? | Hanya admin yang sudah masuk ke Admin Web. Pegawai lain tidak bisa, dan pegawai sendiri juga tidak menerima file fotonya kembali |
| Di mana foto disimpan? | Di folder private server (`storage/app/private/absen-foto`), bukan di folder publik website |
| Apakah ada link foto yang bisa dibagikan? | Tidak. Foto hanya bisa dibuka lewat halaman Admin Web yang meminta login |
| Berapa lama foto disimpan? | 90 hari, lalu dihapus otomatis. Jam dan lokasi absen tetap tersimpan |
| Apakah pegawai wajib berfoto? | Ya, mulai versi 0.5.6 setiap check-in dan check-out wajib dengan foto wajah, supaya tidak bisa titip absen |
| Apakah database MySQL menyimpan fotonya? | Tidak. Database hanya menyimpan lokasi file (path), seperti foto tugas lapangan |
| Apakah tercatat siapa yang membuka foto? | Ya. Setiap kali admin membuka foto, tercatat di log audit server |

## 1. Foto wajib dan pemberitahuan kepada pegawai

Foto wajah termasuk data pribadi yang dilindungi **UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi**.
Versi 0.5.0 sampai 0.5.5 memakai persetujuan yang bisa ditarik. Mulai versi 0.5.6 foto **wajib** untuk semua
pegawai, karena tanpa foto titip absen (meminjam HP atau akun rekan) tidak bisa dibuktikan. Dasarnya adalah aturan
kerja instansi, bukan persetujuan pribadi, jadi Puskesmas sebaiknya mengeluarkan surat edaran (lihat bagian akhir).

1. Saat pertama kali absen di sebuah HP, muncul penjelasan **"Foto wajah saat absen"**: untuk apa foto dipakai,
   siapa yang bisa melihat, bahwa foto bukan untuk pengenalan wajah, dan bahwa foto dihapus setelah 90 hari.
2. Kamera depan lalu terbuka. Jika kamera dibatalkan atau izin kamera ditolak, absen tidak dikirim dan pegawai
   diminta mencoba lagi.
3. Server menolak check-in dan check-out tanpa foto (HTTP 422), termasuk dari aplikasi versi lama.
4. Kolom `users.photo_consent_at` dan endpoint `/photo-consent` tetap ada untuk aplikasi versi lama, tetapi tidak
   lagi menentukan apakah foto disimpan.

## 2. Di HP pegawai (Android dan website, termasuk iPhone)

- Foto diambil dengan **kamera depan** saat absen, bukan dipilih dari Galeri.
- Di Android, foto sementara disimpan di folder cache aplikasi (tidak masuk Galeri), lalu **langsung dihapus**
  setelah dikecilkan.
- Sebelum dikirim, foto **dibuat ulang** menjadi JPEG kecil (maksimal 720 piksel, sekitar 50–100 KB).
  Proses ini membuang **metadata EXIF**, yaitu data tersembunyi di foto seperti koordinat GPS, merek HP, dan
  waktu pengambilan.
- Foto dikirim lewat **HTTPS** (terenkripsi) bersama data absen, memakai token login pegawai.
- Jika absen gagal terkirim karena tidak ada internet, absen disimpan untuk dikirim nanti **tanpa foto**, supaya
  foto tidak tertinggal di memori HP.

## 3. Di server

- **Hanya pegawai yang sudah menyetujui** yang fotonya disimpan.
- File diperiksa: hanya gambar (JPEG, PNG, WebP), maksimal 4 MB. File lain ditolak.
- Server **membuat ulang** gambarnya sekali lagi (maksimal 720 piksel, JPEG). Selain mengecilkan ukuran, langkah
  ini memastikan yang tersimpan benar-benar gambar bersih tanpa metadata, walaupun ada kiriman yang tidak
  lewat aplikasi resmi.
- Nama file **acak** (contoh `absen-foto/2026-12/42a959ef-8ee0-….jpg`), tanpa nama atau NIP pegawai.
- Folder penyimpanan adalah storage **private** Laravel (`serve = false`). Folder ini berada di luar folder
  publik website, sehingga file tidak bisa dibuka langsung lewat alamat internet.
- Aplikasi pegawai hanya menerima tanda **ada atau tidaknya foto**. Lokasi file dan file fotonya tidak pernah
  dikirim kembali ke HP.

## 4. Di Admin Web

- Foto hanya bisa dibuka dari **Rekap Absensi → Lihat per hari**, dengan tombol **Foto** di jam masuk atau jam pulang.
- Halaman foto berada di dalam grup Admin Web yang mewajibkan **login admin**. Pegawai biasa yang mencoba membuka
  alamat foto langsung dikeluarkan ke halaman masuk.
- Foto **dimuat hanya saat tombol ditekan**, satu per satu, dan dikosongkan lagi saat jendelanya ditutup.
  Tidak ada daftar foto yang terbuka sekaligus.
- Respons foto memakai header `Cache-Control: no-store, private`, jadi browser admin tidak menyimpan salinan foto.
- Foto tidak bisa diubah atau dihapus dari Admin Web, sama seperti data jam kerja.
- Setiap kali admin membuka foto, server mencatat **siapa adminnya, foto pegawai siapa, tanggal absen, jenis
  (masuk/pulang), waktu, dan alamat IP** di file `storage/logs/audit-YYYY-MM-DD.log`. Log disimpan 1 tahun.

## 5. Penghapusan otomatis 90 hari

- Foto absen yang tanggalnya lebih dari **90 hari** dihapus otomatis: file fotonya dihapus dari server dan kolom
  path di database dikosongkan.
- Data absennya (jam masuk, jam pulang, lokasi, status) **tetap ada** untuk rekap jam kerja.
- Shared hosting tidak selalu punya penjadwal (cron), jadi pembersihan dijalankan otomatis paling banyak
  **sekali sehari** saat ada pegawai yang absen.
- Setiap pembersihan dicatat di log audit, termasuk jumlah foto yang dihapus.

## 6. Kapasitas: apakah MySQL dan hosting cukup?

MySQL hanya menyimpan path file (beberapa puluh karakter per absen), jadi ukurannya hampir tidak bertambah.
File fotonya ada di storage hosting:

| | Perkiraan |
|---|---|
| Per foto | ±70 KB |
| Per bulan (11 pegawai, masuk + pulang, 26 hari) | ±40 MB |
| Maksimal tersimpan (90 hari) | ±120 MB, tidak bertambah lagi karena foto lama dihapus |

## 7. Perubahan database

File pembaruan: [`docs/database/update_v0.5.0.sql`](database/update_v0.5.0.sql). ERD dan `simpres.sql` sudah diperbarui.

| Tabel | Kolom baru | Isi |
|---|---|---|
| `users` | `photo_consent_at` | Waktu pegawai menyetujui foto wajah. Kosong = belum setuju, absen tanpa foto |
| `attendances` | `check_in_photo_path` | Lokasi file selfie saat check-in (kosong jika tanpa foto atau sudah dihapus otomatis) |
| `attendances` | `check_out_photo_path` | Lokasi file selfie saat check-out |

## 8. Yang tetap menjadi tanggung jawab Puskesmas

Pengamanan teknis di atas dibuat di aplikasi. Hal berikut adalah kebijakan instansi dan sebaiknya diputuskan pihak Puskesmas:

- Memberi tahu pegawai secara resmi (misalnya surat edaran) bahwa absensi kini memakai foto wajah.
- Menentukan siapa saja yang diberi akun admin, karena admin bisa melihat foto.
- Menjaga kata sandi akun admin dan tidak membagikannya.
- Mengubah lama penyimpanan jika ada aturan lain (saat ini 90 hari, diatur di `AttendancePhoto::KEEP_DAYS`).

## 9. Pengujian

Aturan penting di atas diperiksa otomatis oleh test `tests/Feature/AttendancePhotoTest.php`:

| Test | Yang dipastikan |
|---|---|
| Tanpa persetujuan | Foto yang dikirim tidak disimpan, absen tetap sah |
| Setelah setuju | Foto tersimpan private, dikecilkan ke 720 px, nama file acak, path tidak dikirim ke aplikasi |
| Bukan gambar | File selain gambar ditolak |
| Akses admin | Tanpa login diarahkan ke halaman masuk, pegawai biasa ditolak, admin bisa melihat dengan header `no-store` |
| Tarik persetujuan | Persetujuan bisa dibatalkan |
| Hapus 90 hari | Foto lama terhapus, foto baru tetap ada, data absen tidak hilang |
