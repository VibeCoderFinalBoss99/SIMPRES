SIMPRES - Sistem Presensi {!! $office !!}

KODE LUPA KATA SANDI

Halo {!! $user->name !!},

Masukkan kode berikut di aplikasi SIMPRES, lalu buat kata sandi baru:

{!! $code !!}

Berlaku sampai pukul {!! $expiresAt !!} ({!! $minutes !!} menit).

Untuk keamanan akun Anda:
- Jangan berikan kode ini kepada siapa pun, termasuk petugas Puskesmas.
- Jika meminta kode lagi, kode lama tidak berlaku.
- Jika Anda tidak meminta kode ini, abaikan email ini. Kata sandi Anda tidak berubah.

--
Email ini dikirim oleh sistem SIMPRES untuk akun {!! $user->email !!}.
Untuk bantuan, hubungi admin kepegawaian {!! $office !!}.
