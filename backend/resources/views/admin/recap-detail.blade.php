@extends('admin.layout')

@section('title', 'Detail Jam Kerja')
@section('subtitle', $user->name.' · '.$month->translatedFormat('F Y').'. Hanya untuk dilihat: data berasal dari absensi pegawai dan tidak bisa diubah di sini.')

@php
    $initials = collect(explode(' ', $user->name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $duration = function (int $minutes, bool $signed = false) {
        if ($minutes === 0) return $signed ? '0' : '-';
        $sign = $minutes < 0 ? '−' : ($signed ? '+' : '');
        $minutes = abs($minutes);
        $h = intdiv($minutes, 60); $m = $minutes % 60;
        return $sign.trim(($h ? $h.' jam ' : '').($m ? $m.' menit' : ''));
    };
    $diff = $total - $required;
    $query = ['user' => $user->id, 'month' => $month->format('Y-m')];
@endphp

@section('content')
    <div class="toolbar">
        <a class="btn secondary" href="{{ route('admin.rekap.index', ['month' => $month->format('Y-m'), 'jenis' => $user->work_type]) }}">
            @include('admin.icon', ['name' => 'chevron-left']) Kembali ke rekap</a>
        <div class="person" style="margin-left:6px">
            <span class="avatar">{{ $initials }}</span>
            <span><strong>{{ $user->name }}</strong><small>{{ $user->position }} · NIP {{ $user->nip }} · {{ \App\Models\User::WORK_TYPES[$user->work_type] ?? '' }}</small></span>
        </div>
        <span class="grow"></span>
        <form method="GET" class="toolbar" style="margin:0">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="Bulan">
            <button type="submit" class="btn secondary">Tampilkan</button>
        </form>
        <a class="btn" href="{{ route('admin.rekap.detail.pdf', $query) }}">@include('admin.icon', ['name' => 'download']) Unduh PDF</a>
    </div>

    <div class="stats">
        <div class="stat blue"><div class="label">Total jam kerja @include('admin.info', ['text' => 'Jumlah jam dari check-in sampai check-out selama bulan ini.'])</div><div class="value colored">{{ $duration($total) }}</div>
            <div class="hint">{{ $counts['masuk'] + $counts['lapangan'] }} hari bekerja</div></div>
        <div class="stat"><div class="label">Jam kerja wajib @include('admin.info', ['text' => 'Jumlah jam shift terjadwal yang sudah lewat, tanpa hari libur dan izin yang diterima.'])</div><div class="value">{{ $duration($required) }}</div>
            <div class="hint">Sesuai jadwal sampai kemarin</div></div>
        <div class="stat {{ $diff < 0 ? 'red' : 'green' }}"><div class="label">Selisih @include('admin.info', ['text' => 'Total jam kerja dikurangi jam wajib. Merah berarti kurang.'])</div><div class="value colored">{{ $duration($diff, true) }}</div>
            <div class="hint">{{ $diff < 0 ? 'Kurang dari jam wajib' : 'Memenuhi jam wajib' }}</div></div>
        <div class="stat amber"><div class="label">Terlambat @include('admin.info', ['text' => 'Jumlah menit terlambat dari jam masuk shift selama bulan ini.'])</div><div class="value colored">{{ $duration($late) }}</div>
            <div class="hint">{{ $counts['terlambat'] }} kali · izin {{ $counts['izin'] }} · tidak masuk kerja {{ $counts['tidak_masuk'] }}</div></div>
    </div>

    <div class="card flush">
        <div class="card-head"><h2>Jam kerja per hari</h2>
            <span class="badge">Hanya bisa dilihat</span></div>
        <div class="table-wrap">
            <table class="stack daily">
                <thead>
                <tr><th>Tanggal</th><th>Jadwal</th><th class="num">Masuk</th><th class="num">Pulang</th><th class="num">Jam kerja</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                @foreach ($days as $day)
                    <tr class="{{ $day['date']->isToday() ? 'today' : '' }} {{ $day['schedule'] === 'Libur' ? 'off' : '' }}">
                        <td data-label="Tanggal"><strong>{{ $day['date']->translatedFormat('D, d M') }}</strong></td>
                        <td data-label="Jadwal">{{ $day['schedule'] }}</td>
                        <td class="num" data-label="Masuk">{{ $day['in'] ?? '-' }}
                            @if ($day['photo_in'])<button type="button" class="photo-btn" title="Lihat foto wajah saat masuk"
                                data-photo="{{ route('admin.absensi.foto', [$day['attendance_id'], 'masuk']) }}"
                                data-caption="{{ $user->name }} · masuk {{ $day['date']->translatedFormat('d M Y') }} {{ $day['in'] }}">Foto</button>@endif</td>
                        <td class="num" data-label="Pulang">{{ $day['out'] ?? '-' }}
                            @if ($day['photo_out'])<button type="button" class="photo-btn" title="Lihat foto wajah saat pulang"
                                data-photo="{{ route('admin.absensi.foto', [$day['attendance_id'], 'pulang']) }}"
                                data-caption="{{ $user->name }} · pulang {{ $day['date']->translatedFormat('d M Y') }} {{ $day['out'] }}">Foto</button>@endif</td>
                        <td class="num" data-label="Jam kerja"><strong class="hours">{{ $day['minutes'] !== null ? $duration($day['minutes']) : '-' }}</strong></td>
                        <td data-label="Keterangan">@if ($day['note'] !== '')<span class="badge {{ $day['tone'] }}">{{ $day['note'] }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr><td colspan="4"><strong>Total {{ $month->translatedFormat('F Y') }}</strong></td>
                    <td class="num"><strong class="hours">{{ $duration($total) }}</strong></td>
                    <td>wajib {{ $duration($required) }}, selisih {{ $duration($diff, true) }}</td></tr>
                </tfoot>
            </table>
        </div>
        <div class="table-foot">Foto wajah (selfie) hanya bisa dilihat admin, dibuka satu per satu, dan dihapus otomatis setelah
            {{ \App\Services\AttendancePhoto::KEEP_DAYS }} hari. Setiap kali foto dibuka tercatat di log audit server.<br>Jam kerja dihitung dari check-in sampai check-out. Tugas lapangan yang diterima dihitung sesuai jam shift.
            Jika ada jam yang salah, pegawai mengajukan Koreksi Absensi dari aplikasi, lalu admin memeriksanya di menu Review &amp; Persetujuan.</div>
    </div>

    {{-- Foto dimuat hanya saat tombol Foto ditekan, lalu dikosongkan lagi saat jendela ditutup. --}}
    <dialog id="photo-dialog" class="photo-dialog">
        <img alt="Foto wajah saat absen">
        <p class="photo-caption"></p>
        <form method="dialog"><button class="btn secondary">Tutup</button></form>
    </dialog>
    <script>
        (function () {
            const dialog = document.getElementById('photo-dialog');
            const img = dialog.querySelector('img');
            document.querySelectorAll('[data-photo]').forEach(btn => btn.addEventListener('click', () => {
                img.src = btn.dataset.photo;
                dialog.querySelector('.photo-caption').textContent = btn.dataset.caption;
                dialog.showModal();
            }));
            dialog.addEventListener('close', () => img.removeAttribute('src'));
        })();
    </script>
@endsection
