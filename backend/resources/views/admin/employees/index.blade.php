@extends('admin.layout')

@section('title', 'Data Pegawai')
@section('subtitle', $users->total().' akun terdaftar · kelola jabatan, jenis kerja, dan status akun.')

@php
    $initials = fn ($name) => collect(explode(' ', $name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
@endphp

@section('content')
    <div class="toolbar">
        <form method="GET" class="toolbar" style="margin:0">
            <input type="search" id="q" name="q" value="{{ $search }}" placeholder="Cari nama atau NIP" aria-label="Cari nama atau NIP">
            <button type="submit" class="btn secondary">@include('admin.icon', ['name' => 'filter']) Cari</button>
            @if ($search !== '')
                <a href="{{ route('admin.pegawai.index') }}" class="btn secondary">Reset</a>
            @endif
        </form>
        <span class="grow"></span>
        <a href="{{ route('admin.pegawai.create') }}" class="btn">@include('admin.icon', ['name' => 'plus']) Tambah Pegawai</a>
    </div>

    <div class="card flush">
        <div class="table-wrap">
            <table class="stack">
                <thead>
                <tr>
                    <th>Pegawai</th>
                    <th>NIP</th>
                    <th>Jenis kerja @include('admin.info', ['text' => 'Non-shift selalu shift Pagi Senin-Sabtu. Shift diatur per bulan di menu Roster.', 'pos' => 'below'])</th>
                    <th>Peran &amp; status @include('admin.info', ['text' => 'Nonaktif = tidak bisa masuk aplikasi. Foto wajah = persetujuan selfie saat absen, diatur pegawai dari aplikasi.', 'pos' => 'below'])</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td data-label="Pegawai">
                            <div class="person">
                                <span class="avatar">{{ $initials($user->name) }}</span>
                                <span><strong>{{ $user->name }}</strong><small>{{ $user->position }} · {{ \App\Models\User::WORK_TYPES[$user->work_type] ?? '' }}</small><small>{{ $user->email }}</small></span>
                            </div>
                        </td>
                        <td style="font-size:12.5px" data-label="NIP">{{ $user->nip }}</td>
                        <td data-label="Jenis kerja">
                            @if ($user->role === 'admin')
                                <span class="muted">-</span>
                            @else
                                <span class="badge {{ $user->work_type === 'shift' ? 'amber' : 'blue' }}">{{ \App\Models\User::WORK_TYPES[$user->work_type] ?? '-' }}</span>
                                <small class="muted" style="display:block;margin-top:4px">
                                    {{ $user->defaultShift ? 'Tetap: '.$user->defaultShift->name.', Sen-Sab' : 'Diatur di Roster' }}
                                </small>
                            @endif
                        </td>
                        <td data-label="Peran & status">
                            <span class="badge {{ $user->role === 'admin' ? 'blue' : '' }}">{{ ucfirst($user->role) }}</span>
                            <span class="badge {{ $user->is_active ? 'aktif' : 'nonaktif' }}" style="margin-left:4px">
                                {{ $user->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                            @if ($user->role === 'pegawai')
                                {{-- Persetujuan selfie saat absen, diatur pegawai sendiri dari aplikasi. --}}
                                <small class="muted" style="display:block;margin-top:4px">
                                    Foto wajah: {{ $user->photo_consent_at ? 'setuju sejak '.$user->photo_consent_at->translatedFormat('d M Y') : 'belum setuju' }}
                                </small>
                            @endif
                        </td>
                        <td data-label="Aksi">
                            <div class="actions">
                                <a href="{{ route('admin.pegawai.edit', $user) }}" class="btn secondary small" title="Ubah data pegawai">Ubah</a>
                                @unless ($user->is(auth()->user()))
                                    <form method="POST" action="{{ route('admin.pegawai.toggle', $user) }}"
                                          data-confirm="{{ $user->is_active ? 'Nonaktifkan akun '.$user->name.'? Pegawai akan langsung keluar dari aplikasi.' : 'Aktifkan lagi akun '.$user->name.'?' }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn small {{ $user->is_active ? 'danger' : 'secondary' }}">{{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    </form>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Tidak ada pegawai yang cocok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="table-foot">Menampilkan {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} dari {{ $users->total() }} pegawai</div>
        {{ $users->links() }}
    </div>
@endsection
