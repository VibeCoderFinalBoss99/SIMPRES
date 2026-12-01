@extends('admin.layout')

@section('title', 'Rekap Jam Kerja')
@section('subtitle', 'Total jam kerja pegawai '.$month->translatedFormat('F Y').', dipisah untuk pegawai Non-shift dan Shift. Klik nama pegawai untuk melihat jam kerja setiap harinya.')

@php
    $initials = fn ($name) => collect(explode(' ', $name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    // 401 menit -> "6 jam 41 menit" supaya mudah dibaca.
    $duration = function (int $minutes, bool $signed = false) {
        if ($minutes === 0) return $signed ? '0' : '-';
        $sign = $minutes < 0 ? '−' : ($signed ? '+' : '');
        $minutes = abs($minutes);
        $h = intdiv($minutes, 60); $m = $minutes % 60;
        return $sign.trim(($h ? $h.' jam ' : '').($m ? $m.' menit' : ''));
    };
    // Kolom per shift: ringkas "6j 41m" supaya tidak pecah baris.
    $short = fn (int $m) => $m ? intdiv($m, 60).'j '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).'m' : '-';
    $isShift = $type === 'shift';
    $query = ['month' => $month->format('Y-m'), 'jenis' => $type];
    $label = \App\Http\Controllers\Admin\RecapController::TYPES[$type];
    $work = $rows->sum('work_minutes');
    $required = $rows->sum('required_minutes');
@endphp

@section('content')
    {{-- Dua laporan: Non-shift dan Shift. --}}
    <nav class="tabs" aria-label="Jenis laporan">
        @foreach (\App\Http\Controllers\Admin\RecapController::TYPES as $value => $name)
            <a href="{{ route('admin.rekap.index', ['month' => $month->format('Y-m'), 'jenis' => $value]) }}"
               class="tab {{ $type === $value ? 'active' : '' }}" @if ($type === $value) aria-current="page" @endif>
                Laporan {{ $name }}</a>
        @endforeach
    </nav>

    <div class="toolbar">
        <form method="GET" class="toolbar" style="margin:0">
            <input type="hidden" name="jenis" value="{{ $type }}">
            <input type="month" id="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="Bulan">
            <button type="submit" class="btn secondary">@include('admin.icon', ['name' => 'filter']) Tampilkan</button>
        </form>
        <span class="grow"></span>
        <span class="muted">Unduh laporan {{ $label }}:</span>
        <a href="{{ route('admin.rekap.csv', $query) }}" class="btn secondary">@include('admin.icon', ['name' => 'download']) CSV</a>
        <a href="{{ route('admin.rekap.xlsx', $query) }}" class="btn secondary">@include('admin.icon', ['name' => 'download']) Excel (XLSX)</a>
        <a href="{{ route('admin.rekap.pdf', $query) }}" class="btn">@include('admin.icon', ['name' => 'download']) PDF</a>
    </div>

    <div class="stats">
        <div class="stat blue"><div class="label">Total jam kerja</div><div class="value colored">{{ $duration($work) }}</div>
            <div class="hint">Dari check-in sampai check-out, {{ $rows->count() }} pegawai</div></div>
        <div class="stat"><div class="label">Jam kerja wajib</div><div class="value">{{ $duration($required) }}</div>
            <div class="hint">Jumlah jam shift terjadwal yang sudah lewat</div></div>
        <div class="stat {{ $work - $required < 0 ? 'red' : 'green' }}"><div class="label">Selisih</div>
            <div class="value colored">{{ $duration($work - $required, true) }}</div>
            <div class="hint">{{ $work - $required < 0 ? 'Jam kerja kurang dari yang wajib' : 'Jam kerja sudah memenuhi' }}</div></div>
        <div class="stat amber"><div class="label">Total terlambat</div><div class="value colored">{{ $duration($rows->sum('late_minutes')) }}</div>
            <div class="hint">Dijumlah dari semua keterlambatan</div></div>
    </div>

    <div class="card flush">
        <div class="card-head"><h2>Laporan jam kerja {{ $label }}</h2><span class="muted">{{ $month->translatedFormat('F Y') }}</span></div>
        <div class="table-wrap">
            <table class="stack recap {{ $isShift ? 'compact' : '' }}">
                <thead>
                <tr>
                    <th>No</th>
                    <th>Pegawai</th>
                    @if ($isShift)
                        @foreach ($shifts as $shift)<th class="num">{{ $shift->name }}</th>@endforeach
                    @endif
                    <th class="num">Jam wajib</th>
                    <th class="num">Total jam kerja</th>
                    <th class="num">Selisih</th>
                    <th class="num">Terlambat</th>
                    <th class="num">Detail</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($rows as $row)
                    @php $diff = $row->work_minutes - $row->required_minutes; @endphp
                    <tr>
                        <td data-label="No">{{ $loop->iteration }}</td>
                        <td data-label="Pegawai">
                            <a class="person" href="{{ route('admin.rekap.detail', ['user' => $row->id, 'month' => $month->format('Y-m')]) }}">
                                <span class="avatar">{{ $initials($row->name) }}</span>
                                <span><strong>{{ $row->name }}</strong><small>{{ $row->position }}</small></span>
                            </a>
                        </td>
                        @if ($isShift)
                            @foreach ($shifts as $shift)
                                <td class="num" data-label="{{ $shift->name }}"><span class="nowrap">{{ $short($row->per_shift[$shift->name] ?? 0) }}</span></td>
                            @endforeach
                        @endif
                        <td class="num" data-label="Jam wajib">{{ $duration($row->required_minutes) }}</td>
                        <td class="num" data-label="Total jam kerja"><strong class="hours">{{ $duration($row->work_minutes) }}</strong>
                            @if ($row->no_checkout > 0)<small class="unit block warn-text">{{ $row->no_checkout }} kali belum check-out</small>@endif
                        </td>
                        <td class="num" data-label="Selisih"><span class="badge {{ $diff < 0 ? 'red' : 'green' }}">{{ $duration($diff, true) }}</span></td>
                        <td class="num" data-label="Terlambat">{{ $duration($row->late_minutes) }}</td>
                        <td class="num" data-label="Detail">
                            <a class="btn secondary small" href="{{ route('admin.rekap.detail', ['user' => $row->id, 'month' => $month->format('Y-m')]) }}">Lihat per hari</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="12" class="empty">Belum ada pegawai {{ $label }}.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-foot">
            <strong>Cara membaca:</strong>
            Total jam kerja = lama dari check-in sampai check-out (tugas lapangan yang diterima dihitung sesuai jam shift; hari tanpa check-out tidak dihitung).
            Jam wajib = jumlah jam shift terjadwal yang sudah lewat, tanpa hari libur dan izin yang diterima.
            Selisih minus berarti jam kerja kurang.
            @if ($isShift) Kolom Pagi, Siang, Malam, dan Tengah Malam = jam kerja pada shift itu. @endif
        </div>
    </div>
@endsection
