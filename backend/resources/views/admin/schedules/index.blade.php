@extends('admin.layout')

@section('title', 'Roster')
@section('subtitle', 'Pegawai Shift diatur per bulan di sini. Pegawai Non-shift otomatis masuk shift Pagi setiap Senin-Sabtu.')

@php
    $initials = fn ($name) => collect(explode(' ', $name))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $chip = fn ($name) => match ($name) { 'Pagi' => 'green', 'Siang' => 'amber', 'Malam' => 'navy', 'Tengah Malam' => 'purple', default => 'blue' };
    $dayNames = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
    $shiftLabel = fn ($shift) => $shift->name.' ('.substr($shift->start_time, 0, 5).'-'.substr($shift->end_time, 0, 5).')';
@endphp

@section('content')
    <div class="toolbar">
        <div class="week-nav">
            <a class="btn secondary" href="{{ route('admin.jadwal.index', ['minggu' => $weekStart->copy()->subWeek()->toDateString()]) }}" title="Minggu sebelumnya">@include('admin.icon', ['name' => 'chevron-left'])</a>
            <span class="btn secondary range" style="cursor:default">@include('admin.icon', ['name' => 'calendar']) {{ $weekStart->translatedFormat('d M') }} – {{ $weekStart->copy()->addDays(6)->translatedFormat('d M Y') }}</span>
            <a class="btn secondary" href="{{ route('admin.jadwal.index', ['minggu' => $weekStart->copy()->addWeek()->toDateString()]) }}" title="Minggu berikutnya">@include('admin.icon', ['name' => 'chevron-right'])</a>
        </div>
        <span class="grow"></span>
        <a class="btn secondary" href="{{ route('admin.shift.index') }}">Kelola shift</a>
        <a class="btn secondary" href="#isi-sekaligus">Isi jadwal sekaligus</a>
        <a class="btn" href="#bulanan">@include('admin.icon', ['name' => 'plus']) Atur per bulan</a>
    </div>

    <div class="card flush">
        <div class="table-wrap">
            <table class="roster">
                <thead>
                <tr>
                    <th>Pegawai</th>
                    @foreach ($weekDays as $day)
                        <th class="{{ $day->isToday() ? 'today' : '' }}">{{ $day->translatedFormat('D d') }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach ($weekEmployees as $employee)
                    <tr>
                        <td>
                            {{-- Klik nama untuk langsung mengatur jadwal bulan pegawai ini. --}}
                            <a class="person" href="{{ route('admin.jadwal.index', ['user_id' => $employee->id, 'month' => $weekStart->format('Y-m')]) }}#bulanan" title="Atur jadwal {{ $employee->name }}">
                                <span class="avatar">{{ $initials($employee->name) }}</span>
                                <span><strong>{{ $employee->name }}</strong><small>{{ \App\Models\User::WORK_TYPES[$employee->work_type] ?? '' }} · {{ $employee->position }}</small></span>
                            </a>
                        </td>
                        @foreach ($weekDays as $day)
                            @php $s = $week[$employee->id][$day->toDateString()] ?? null; @endphp
                            <td>
                                @if (! $s)
                                    <span class="muted" title="Belum ada jadwal">-</span>
                                @elseif ($s->is_day_off)
                                    <span class="badge {{ $s->exists ? '' : 'auto' }}">Libur</span>
                                @else
                                    <span class="badge {{ $chip($s->shift?->name) }} {{ $s->exists ? '' : 'auto' }}">{{ $s->shift?->name }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $weekEmployees->links() }}
        <div class="legend">Keterangan:
            <span class="badge green">Pagi</span><span class="badge amber">Siang</span><span class="badge navy">Malam</span><span class="badge purple">Tengah Malam</span><span class="badge">Libur</span><span class="badge blue">Shift lain</span>
            <span class="badge green auto">Garis putus</span> = otomatis (Non-shift selalu Pagi). Klik nama pegawai untuk mengubah jadwalnya.
        </div>
    </div>

    {{-- ===================== Atur per bulan ===================== --}}
    <h2 id="bulanan" style="margin-top:26px">Atur jadwal per bulan @include('admin.info', ['text' => 'Ubah jadwal satu pegawai tanggal per tanggal untuk satu bulan.'])</h2>

    <form method="GET" action="{{ route('admin.jadwal.index') }}#bulanan" class="toolbar">
        <div class="field">
            <label for="user_id">Pegawai</label>
            <select id="user_id" name="user_id">
                <option value="">- pilih pegawai -</option>
                @foreach ($employees as $employee)
                    <option value="{{ $employee->id }}" @selected($selected?->id === $employee->id)>{{ $employee->name }} ({{ $employee->nip }})</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="month">Bulan</label>
            <input type="month" id="month" name="month" value="{{ $month->format('Y-m') }}">
        </div>
        <button type="submit" class="btn secondary">Tampilkan</button>
    </form>

    @if ($selected)
        @php
            $default = $selected->defaultShift;
            $emptyLabel = $default ? '- ikut shift tetap ('.$default->name.', Minggu libur) -' : '- tidak ada jadwal -';
        @endphp
        <form method="POST" action="{{ route('admin.jadwal.month') }}" class="card flush">
            @csrf
            @method('PUT')
            <input type="hidden" name="user_id" value="{{ $selected->id }}">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">

            <div style="padding: 18px 20px 4px">
                <h2 style="margin:0">Jadwal {{ $selected->name }}, {{ $month->translatedFormat('F Y') }}</h2>
                <p class="muted" style="margin:6px 0 0">
                    {{ \App\Models\User::WORK_TYPES[$selected->work_type] ?? '' }}.
                    @if ($default)
                        Shift tetap: {{ $shiftLabel($default) }} setiap Senin-Sabtu. Tanggal yang dibiarkan "ikut shift tetap" otomatis memakai shift ini.
                    @else
                        Tidak punya shift tetap, jadi setiap tanggal perlu diisi di sini.
                    @endif
                </p>
            </div>

            {{-- Isi cepat: mengisi pilihan di tabel di bawah, lalu tekan Simpan. --}}
            <div class="toolbar" style="padding: 12px 20px; margin:0; border-bottom: 1px solid var(--border)">
                <span class="muted">Isi cepat:</span>
                <select id="quick-value" aria-label="Isi dengan">
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}">{{ $shiftLabel($shift) }}</option>
                    @endforeach
                    <option value="libur">Libur</option>
                    <option value="">{{ $emptyLabel }}</option>
                </select>
                @foreach ($dayNames as $iso => $label)
                    <label class="checkbox"><input type="checkbox" class="quick-day" value="{{ $iso }}" @checked($iso <= 6)> {{ $label }}</label>
                @endforeach
                <label class="checkbox"><input type="checkbox" id="quick-off" checked> hari lain Libur</label>
                <button type="button" class="btn secondary small" id="quick-apply">Terapkan ke tabel</button>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                    <tr><th>Tanggal</th><th>Hari</th><th>Shift / libur</th></tr>
                    </thead>
                    <tbody>
                    @foreach ($days as $day)
                        @php
                            $date = $day->toDateString();
                            $schedule = $schedules->get($date);
                            $current = old("days.$date", $schedule ? ($schedule->is_day_off ? 'libur' : (string) $schedule->shift_id) : '');
                        @endphp
                        <tr>
                            <td>{{ $day->format('d/m/Y') }}</td>
                            <td>{{ $day->translatedFormat('l') }}</td>
                            <td>
                                <select name="days[{{ $date }}]" data-iso="{{ $day->dayOfWeekIso }}" style="max-width: 320px">
                                    <option value="">{{ $emptyLabel }}</option>
                                    @foreach ($shifts as $shift)
                                        <option value="{{ $shift->id }}" @selected($current === (string) $shift->id)>{{ $shiftLabel($shift) }}</option>
                                    @endforeach
                                    <option value="libur" @selected($current === 'libur')>Libur</option>
                                </select>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div style="padding: 16px 20px">
                <button type="submit" class="btn">Simpan jadwal bulan ini</button>
            </div>
        </form>

        <script>
            document.getElementById('quick-apply').addEventListener('click', function () {
                const value = document.getElementById('quick-value').value;
                const off = document.getElementById('quick-off').checked;
                const days = [...document.querySelectorAll('.quick-day:checked')].map((box) => box.value);
                document.querySelectorAll('select[data-iso]').forEach((select) => {
                    if (days.includes(select.dataset.iso)) select.value = value;
                    else if (off) select.value = 'libur';
                });
            });
        </script>
    @else
        <div class="card empty">Pilih pegawai dan bulan, atau klik nama pegawai di tabel atas, untuk mengatur jadwal bulanannya.</div>
    @endif

    {{-- ===================== Isi sekaligus ===================== --}}
    @php
        $shiftStaff = $employees->where('work_type', 'shift')->values();
        $oldUsers = collect(old('user_ids', []))->map(fn ($id) => (string) $id)->all();
        $oldDays = old('weekdays', ['1', '2', '3', '4', '5', '6']);
        $defaultShift = (string) old('shift_id', \App\Models\Shift::morningId());
    @endphp
    <section id="isi-sekaligus" class="wizard-head">
        <div>
            <h2>Isi jadwal sekaligus</h2>
            <p class="muted">Untuk pegawai <strong>Shift</strong>: isi jadwal beberapa bulan dalam satu kali simpan. Pegawai Non-shift tidak perlu
                diisi karena otomatis masuk shift Pagi setiap Senin-Sabtu.</p>
        </div>
    </section>

    <form method="POST" action="{{ route('admin.jadwal.fill') }}" class="wizard" id="fill-form" novalidate>
        @csrf
        <div class="wizard-steps">
            {{-- Langkah 1: pegawai --}}
            <div class="card step">
                <div class="step-head"><span class="step-num">1</span>
                    <div><h3>Pilih pegawai @include('admin.info', ['text' => 'Hanya pegawai Shift yang muncul. Pegawai Non-shift otomatis shift Pagi.'])</h3><p class="muted">Centang pegawai yang jadwalnya sama.</p></div>
                    <span class="step-count" id="pick-count">0 dipilih</span></div>
                @if ($shiftStaff->isEmpty())
                    <div class="note">@include('admin.icon', ['name' => 'info'])
                        <span>Belum ada pegawai berjenis Shift. Ubah jenis kerja pegawai di <a href="{{ route('admin.pegawai.index') }}">Data Pegawai</a>.</span></div>
                @else
                    <div class="pick-tools">
                        <label class="pick-search">@include('admin.icon', ['name' => 'search'])
                            <input type="search" id="pick-search" placeholder="Cari nama atau jabatan" aria-label="Cari pegawai"></label>
                        <button type="button" class="btn secondary small" id="pick-all">Pilih semua</button>
                        <button type="button" class="btn secondary small" id="pick-none">Kosongkan</button>
                    </div>
                    <div class="pick-list" id="pick-list">
                        @foreach ($shiftStaff as $employee)
                            <label class="pick-item" data-search="{{ mb_strtolower($employee->name.' '.$employee->position) }}">
                                <input type="checkbox" name="user_ids[]" value="{{ $employee->id }}" @checked(in_array((string) $employee->id, $oldUsers, true))>
                                <span class="avatar">{{ $initials($employee->name) }}</span>
                                <span class="pick-text"><strong>{{ $employee->name }}</strong><small>{{ $employee->position ?: '-' }}</small></span>
                                <span class="pick-check" aria-hidden="true"></span>
                            </label>
                        @endforeach
                    </div>
                @endif
                @error('user_ids')<div class="error">{{ $message }}</div>@enderror
            </div>

            {{-- Langkah 2: periode --}}
            <div class="card step">
                <div class="step-head"><span class="step-num">2</span>
                    <div><h3>Tentukan periode @include('admin.info', ['text' => 'Bulan awal sampai bulan akhir jadwal yang dibuat. Paling lama 12 bulan sekaligus.'])</h3><p class="muted">Paling lama 12 bulan.</p></div></div>
                <div class="form-grid">
                    <div class="field">
                        <label for="fill_from">Mulai bulan</label>
                        <input type="month" id="fill_from" name="from" value="{{ old('from', now()->format('Y-m')) }}" required>
                    </div>
                    <div class="field">
                        <label for="fill_to">Sampai bulan</label>
                        <input type="month" id="fill_to" name="to" value="{{ old('to', now()->addMonths(2)->format('Y-m')) }}" required>
                        @error('to')<div class="error">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="seg" role="group" aria-label="Lama periode">
                    <span class="muted">Cepat:</span>
                    @foreach ([1, 3, 6, 12] as $n)
                        <button type="button" class="seg-btn" data-months="{{ $n }}">{{ $n }} bulan</button>
                    @endforeach
                </div>
            </div>

            {{-- Langkah 3: pola kerja --}}
            <div class="card step">
                <div class="step-head"><span class="step-num">3</span>
                    <div><h3>Pilih shift dan hari kerja @include('admin.info', ['text' => 'Shift dipakai pada hari yang dipilih. Hari lain mengikuti pengaturan di langkah 4.'])</h3><p class="muted">Shift ini dipakai pada hari yang dipilih.</p></div></div>
                <div class="shift-cards" role="radiogroup" aria-label="Shift">
                    @foreach ($shifts as $shift)
                        <label class="shift-card">
                            <input type="radio" name="shift_id" value="{{ $shift->id }}" @checked($defaultShift === (string) $shift->id)>
                            <span class="badge {{ $chip($shift->name) }}">{{ $shift->name }}</span>
                            <strong>{{ substr($shift->start_time, 0, 5) }} – {{ substr($shift->end_time, 0, 5) }}</strong>
                        </label>
                    @endforeach
                </div>
                <div class="field" style="margin-top:16px">
                    <label>Hari kerja</label>
                    <div class="day-pills">
                        @foreach ($dayNames as $iso => $label)
                            <label class="day-pill"><input type="checkbox" name="weekdays[]" value="{{ $iso }}" @checked(in_array((string) $iso, $oldDays, true))><span>{{ $label }}</span></label>
                        @endforeach
                    </div>
                    <div class="seg">
                        <span class="muted">Cepat:</span>
                        <button type="button" class="seg-btn" data-days="1,2,3,4,5,6">Senin–Sabtu</button>
                        <button type="button" class="seg-btn" data-days="1,2,3,4,5">Senin–Jumat</button>
                        <button type="button" class="seg-btn" data-days="1,2,3,4,5,6,7">Setiap hari</button>
                    </div>
                    @error('weekdays')<div class="error">{{ $message }}</div>@enderror
                </div>
            </div>

            {{-- Langkah 4: pengaturan --}}
            <div class="card step">
                <div class="step-head"><span class="step-num">4</span>
                    <div><h3>Pengaturan tambahan @include('admin.info', ['text' => 'Atur hari yang tidak dipilih dan jadwal lama yang sudah ada.'])</h3><p class="muted">Bisa dibiarkan seperti semula.</p></div></div>
                <label class="switch-row">
                    <span><strong>Hari lain diisi Libur</strong><small>Hari yang tidak dipilih di langkah 3 dicatat sebagai Libur.</small></span>
                    <input type="checkbox" class="switch" name="other_days_off" value="1" id="opt-off" @checked(old('other_days_off', '1'))>
                </label>
                <label class="switch-row">
                    <span><strong>Ganti jadwal yang sudah ada</strong><small>Jika mati, tanggal yang sudah punya jadwal tidak diubah.</small></span>
                    <input type="checkbox" class="switch" name="overwrite" value="1" id="opt-overwrite" @checked(old('overwrite'))>
                </label>
                <div class="note warn" id="overwrite-warn" hidden>@include('admin.icon', ['name' => 'info'])
                    <span>Jadwal lama pegawai terpilih pada periode ini akan diganti.</span></div>
            </div>
        </div>

        {{-- Ringkasan --}}
        <aside class="card wizard-summary">
            <h3>Ringkasan @include('admin.info', ['text' => 'Periksa sebelum menyimpan. Kalender contoh menunjukkan hari masuk dan libur pada bulan pertama.', 'pos' => 'left'])</h3>
            <dl>
                <dt>Pegawai</dt><dd id="sum-people">Belum dipilih</dd>
                <dt>Periode</dt><dd id="sum-period">-</dd>
                <dt>Shift</dt><dd id="sum-shift">-</dd>
                <dt>Hari kerja</dt><dd id="sum-days">-</dd>
            </dl>
            <div class="sum-total"><span id="sum-total">0</span><small>jadwal akan dibuat</small></div>
            <div class="mini-cal" id="mini-cal" aria-hidden="true"></div>
            <p class="muted mini-legend"><span class="dot work"></span> Masuk <span class="dot off"></span> Libur <span class="dot none"></span> Tidak diubah</p>
            <div class="error" id="sum-error" hidden></div>
            <button type="submit" class="btn block" id="fill-submit">Simpan jadwal</button>
        </aside>
    </form>

    <script>
        (function () {
            const form = document.getElementById('fill-form');
            if (!form) return;
            const $ = (id) => document.getElementById(id);
            const users = () => [...form.querySelectorAll('input[name="user_ids[]"]')];
            const days = () => [...form.querySelectorAll('input[name="weekdays[]"]')];
            const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            const dayNames = { 1: 'Sen', 2: 'Sel', 3: 'Rab', 4: 'Kam', 5: 'Jum', 6: 'Sab', 7: 'Min' };
            const parse = (v) => { const [y, m] = (v || '').split('-').map(Number); return y && m ? { y, m } : null; };
            const label = (p) => monthNames[p.m - 1] + ' ' + p.y;

            function update() {
                const picked = users().filter((u) => u.checked);
                $('pick-count') && ($('pick-count').textContent = picked.length + ' dipilih');
                $('sum-people').textContent = picked.length
                    ? picked.map((u) => u.closest('.pick-item').querySelector('strong').textContent).join(', ')
                    : 'Belum dipilih';

                const from = parse($('fill_from').value), to = parse($('fill_to').value);
                let months = 0;
                if (from && to) months = (to.y - from.y) * 12 + (to.m - from.m) + 1;
                $('sum-period').textContent = from && to && months > 0 ? label(from) + ' – ' + label(to) + ' (' + months + ' bulan)' : '-';

                const shift = form.querySelector('input[name="shift_id"]:checked');
                $('sum-shift').textContent = shift ? shift.closest('.shift-card').innerText.replace(/\s+/g, ' ').trim() : '-';
                const work = days().filter((d) => d.checked).map((d) => Number(d.value));
                $('sum-days').textContent = work.length ? work.map((d) => dayNames[d]).join(', ') : '-';

                // Hitung jumlah tanggal yang terisi.
                const fillOff = $('opt-off').checked;
                let total = 0;
                if (months > 0 && months <= 12) {
                    for (let i = 0; i < months; i++) {
                        const y = from.y + Math.floor((from.m - 1 + i) / 12), m = (from.m - 1 + i) % 12;
                        const n = new Date(y, m + 1, 0).getDate();
                        for (let d = 1; d <= n; d++) {
                            const iso = ((new Date(y, m, d).getDay() + 6) % 7) + 1;
                            if (work.includes(iso) || fillOff) total++;
                        }
                    }
                }
                $('sum-total').textContent = (total * picked.length).toLocaleString('id-ID');

                // Contoh bulan pertama.
                const cal = $('mini-cal');
                cal.innerHTML = '';
                if (from) {
                    const head = document.createElement('div');
                    head.className = 'mini-title';
                    head.textContent = 'Contoh: ' + label(from);
                    cal.appendChild(head);
                    Object.values(dayNames).forEach((n) => { const h = document.createElement('span'); h.className = 'mini-dow'; h.textContent = n[0]; cal.appendChild(h); });
                    const first = (new Date(from.y, from.m - 1, 1).getDay() + 6) % 7;
                    for (let i = 0; i < first; i++) cal.appendChild(document.createElement('span'));
                    const n = new Date(from.y, from.m, 0).getDate();
                    for (let d = 1; d <= n; d++) {
                        const iso = ((new Date(from.y, from.m - 1, d).getDay() + 6) % 7) + 1;
                        const cell = document.createElement('span');
                        cell.textContent = d;
                        cell.className = work.includes(iso) ? 'work' : (fillOff ? 'off' : 'none');
                        cal.appendChild(cell);
                    }
                }

                $('overwrite-warn').hidden = !$('opt-overwrite').checked;
                form.querySelectorAll('.seg-btn[data-days]').forEach((b) => b.classList.toggle('on', b.dataset.days === work.join(',')));
                form.querySelectorAll('.seg-btn[data-months]').forEach((b) => b.classList.toggle('on', Number(b.dataset.months) === months));
            }

            form.addEventListener('input', update);
            form.addEventListener('change', update);
            $('pick-all') && $('pick-all').addEventListener('click', () => { users().forEach((u) => { if (!u.closest('.pick-item').hidden) u.checked = true; }); update(); });
            $('pick-none') && $('pick-none').addEventListener('click', () => { users().forEach((u) => { u.checked = false; }); update(); });
            $('pick-search') && $('pick-search').addEventListener('input', (e) => {
                const q = e.target.value.trim().toLowerCase();
                form.querySelectorAll('.pick-item').forEach((item) => { item.hidden = q !== '' && !item.dataset.search.includes(q); });
            });
            form.querySelectorAll('.seg-btn[data-months]').forEach((b) => b.addEventListener('click', () => {
                const from = parse($('fill_from').value);
                if (!from) return;
                const end = new Date(from.y, from.m - 1 + Number(b.dataset.months) - 1, 1);
                $('fill_to').value = end.getFullYear() + '-' + String(end.getMonth() + 1).padStart(2, '0');
                update();
            }));
            form.querySelectorAll('.seg-btn[data-days]').forEach((b) => b.addEventListener('click', () => {
                const set = b.dataset.days.split(',');
                days().forEach((d) => { d.checked = set.includes(d.value); });
                update();
            }));

            form.addEventListener('submit', (e) => {
                const err = $('sum-error');
                const problems = [];
                if (!users().some((u) => u.checked)) problems.push('Pilih minimal satu pegawai (langkah 1).');
                if (!days().some((d) => d.checked)) problems.push('Pilih minimal satu hari kerja (langkah 3).');
                if ($('sum-period').textContent === '-') problems.push('Periode belum benar (langkah 2).');
                if (problems.length) { e.preventDefault(); err.textContent = problems.join(' '); err.hidden = false; return; }
                err.hidden = true;
                if (!confirm('Simpan ' + $('sum-total').textContent + ' jadwal untuk ' + $('sum-people').textContent + '?')) e.preventDefault();
            });
            update();
        })();
    </script>

    {{-- ===================== Tambah satu jadwal ===================== --}}
    <div class="card" style="margin-top:26px">
        <h2>Tambah satu jadwal @include('admin.info', ['text' => 'Tambah atau ganti jadwal satu pegawai pada satu tanggal, misalnya tukar shift.'])</h2>
        <form method="POST" action="{{ route('admin.jadwal.store') }}" class="toolbar">
            @csrf
            <div class="field">
                <label for="add_user">Pegawai</label>
                <select id="add_user" name="user_id" required>
                    @foreach ($employees as $employee)
                        <option value="{{ $employee->id }}" @selected((string) old('user_id', $selected?->id) === (string) $employee->id)>{{ $employee->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="add_date">Tanggal</label>
                <input type="date" id="add_date" name="date" value="{{ old('date') }}" required>
            </div>
            <div class="field">
                <label for="add_shift">Shift</label>
                <select id="add_shift" name="shift_id">
                    <option value="">-</option>
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}" @selected((string) old('shift_id') === (string) $shift->id)>{{ $shiftLabel($shift) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label class="checkbox"><input type="checkbox" name="is_day_off" value="1" @checked(old('is_day_off'))> Libur</label>
            </div>
            <button type="submit" class="btn">Tambah</button>
        </form>
    </div>
@endsection
