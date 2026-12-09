"""Mengambil screenshot untuk buku panduan SIMPRES (pegawai dan admin).

Jalankan server demo dulu (database simpres_demo, port 8020), lalu:

    python tools/panduan/capture.py

Hasil: tools/panduan/shots/app_*.png (tampilan HP) dan admin_*.png (Admin Web), resolusi tinggi.
Respons check-in/check-out dibuat contoh (tidak menyimpan absensi), supaya jam di gambar wajar.
"""
import json
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = 'http://localhost:8020'
OUT = Path(__file__).resolve().parent / 'shots'
CHROME = r'C:\Program Files\Google\Chrome\Application\chrome.exe'
PUSKESMAS = {'latitude': -5.0222565, 'longitude': 119.6653682, 'accuracy': 8}
FAR = {'latitude': -5.0335, 'longitude': 119.6741, 'accuracy': 9}

ATT = {'id': 901, 'date': '2026-12-01', 'status': 'hadir', 'late_minutes': 0, 'check_in_at': '2026-12-01 07:22:14',
       'check_in_lat': -5.02226, 'check_in_lng': 119.66537, 'check_in_accuracy_m': 8, 'check_in_distance_m': 24,
       'check_out_at': None, 'check_out_lat': None, 'check_out_lng': None, 'check_out_accuracy_m': None,
       'check_out_distance_m': None, 'source': 'online', 'client_uuid': 'x', 'work_minutes': None, 'early_leave_minutes': 0}


# Bagian layar yang diberi penanda merah di buku panduan. Posisi (x, y, lebar, tinggi dalam piksel layar) disimpan
# di shots/marks.json; build.py memilih penanda mana yang digambar dan nomor langkahnya.
# "^#id" = elemen induk dari #id, "text=..." = tombol atau tautan dengan tulisan itu.
MARKS = {
    'app_01_onboarding': ['#btnNext', '#btnSkip'],
    'app_02_login': ['#etUsername', '#etPassword', '#btnLogin', '#tvForgot'],
    'app_03_guide_welcome': ['#btnGuideNext'],
    'app_04_guide_step': ['#btnGuideNext', '#btnGuideBack'],
    'app_05_home': ['#gridToday', '#swipeCheckOut', '#quickActions', '#cardRecap', '^#navHome', '#navFab', '#btnBell'],
    'app_05b_home_hours': ['[data-hours]', '#recapRow'],
    'app_06_checkin_success': ['#cardWorkInfo', '#btnPrimary'],
    'app_07_checkout_success': ['#cardWorkInfo', '#btnPrimary'],
    'app_09_outside': ['#rowFieldDuty', '#btnRefresh'],
    'app_10_field_duty': ['#tvDutyType', '#boxPhoto', '#etReason', '#btnSubmit'],
    'app_11_history': ['#btnPrevMonth', '#btnNextMonth', '#calendarGrid', '#calendarSummary'],
    'app_11b_history_hours': ['#dayList > :first-child', '#dayList > :nth-child(2)'],
    'app_12_leave_form': ['^#chipOut|^#chipOther', '#etDate', '#etReason', '#rowAttach', '#btnSubmit'],
    'app_13_correction': ['#tvTarget', '^#chipGps|^#chipOther', '#etTime', '#rowAttach', '#btnSubmit'],
    'app_14_notification': ['#tvMarkRead', '#listContent > :first-child'],
    'app_16_profile_help': ['#btnGuidePdf', '#tvShowGuide', '#btnCheckUpdate', '#btnLogout'],
    'admin_02_dashboard': ['.stats', '.menu', 'text=Lihat semua'],
    'admin_04_employee_form': ['#nip', '#position', '#work_type', '#work_location_id', '#password', 'text=Simpan'],
    'admin_05_location': ['text=+ Tambah lokasi', '#loc-map', '#radius_m', 'text=Simpan Lokasi'],
    'admin_06_shift': ['text=Ubah', 'table'],
    'admin_07_roster_week': ['.toolbar > a.btn.secondary', 'table.roster tbody tr:first-child a.person', 'text=Isi jadwal sekaligus', 'text=Atur per bulan'],
    'admin_08_roster_fill': ['.wizard-steps > .step:nth-child(1)', '.wizard-steps > .step:nth-child(2)', '.wizard-steps > .step:nth-child(3)', '.wizard-summary', '#fill-submit'],
    'admin_11_submission_detail': ['.tabs', '.detail-card, .card:nth-of-type(2)', 'textarea', 'text=Terima', 'text=Tolak'],
    'admin_12_recap_nonshift': ['.tabs', '#month', 'table.recap thead', 'a[href*="rekap/csv"]', 'a[href*="rekap/pdf"]', 'text=Lihat per hari'],
    'admin_13b_recap_detail': ['text=Lihat per hari', 'table.daily', 'a[href*="/pdf"]', '.badge'],
    'admin_14_config': ['text=Simpan Perubahan'],
}
MARK_DATA = {}


def collect(page, shot):
    """Catat posisi penanda untuk satu screenshot (relatif terhadap layar yang difoto)."""
    if shot not in MARKS:
        return
    MARK_DATA[shot] = page.evaluate("""sels => {
        const vw = innerWidth, vh = innerHeight, out = {};
        const pick = s => {
            if (s.startsWith('text=')) { const t = s.slice(5); return [...document.querySelectorAll('button, a, .btn')]
                .find(e => e.offsetParent !== null && e.textContent.trim() === t); }
            if (s.startsWith('^')) { const e = document.querySelector(s.slice(1)); return e && e.parentElement; }
            return [...document.querySelectorAll(s)].find(e => e.offsetParent !== null || e.getClientRects().length);
        };
        // "a|b": satu penanda yang membingkai gabungan beberapa elemen (misalnya dua baris pilihan).
        const box = s => {
            const rs = s.split('|').map(pick).filter(Boolean).map(e => e.getBoundingClientRect());
            if (!rs.length) return null;
            const l = Math.min(...rs.map(r => r.left)), t = Math.min(...rs.map(r => r.top));
            const rr = Math.max(...rs.map(r => r.right)), b = Math.max(...rs.map(r => r.bottom));
            return {left: l, top: t, right: rr, bottom: b, width: rr - l};
        };
        for (const s of sels) {
            const r = box(s); if (!r) continue;
            if (r.width < 2 || r.bottom < 0 || r.top > vh) continue;
            out[s] = [Math.max(0, r.left), Math.max(0, r.top), Math.min(vw, r.right) - Math.max(0, r.left), Math.min(vh, r.bottom) - Math.max(0, r.top)];
        }
        return {w: vw, h: vh, rects: out};
    }""", MARKS[shot])


def json_route(body, status=200):
    return lambda route: route.fulfill(status=status, content_type='application/json', body=json.dumps(body))


def app_shots(browser):
    ctx = browser.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=3, is_mobile=True, has_touch=True,
                              locale='id-ID', timezone_id='Asia/Makassar', geolocation=PUSKESMAS, permissions=['geolocation'])
    # Jam HP dibuat 30 November 2026 sore, supaya rekap Beranda dan Riwayat menampilkan bulan penuh data contoh.
    ctx.clock.install(time='2026-11-30T15:30:00+08:00')
    page = ctx.new_page()
    def shot(name, wait=900):
        page.wait_for_timeout(wait)
        page.screenshot(path=str(OUT / f'app_{name}.png'))
        collect(page, f'app_{name}')
    ev = page.evaluate

    def nav(screen):
        ev("reset('home', 'home')")
        page.wait_for_timeout(700)
        ev(f"go('{screen}')")

    page.goto(f'{BASE}/app/')
    page.wait_for_timeout(3500)
    shot('01_onboarding')
    ev("replace('login')")
    page.wait_for_timeout(600)
    page.fill('#etUsername', 'budi@simpres.test')
    page.fill('#etPassword', 'simpres123')
    shot('02_login', 300)

    token = ev("""async () => { const r = await fetch('/api/login', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json'},
        body: JSON.stringify({email:'budi@simpres.test', password:'simpres123', device_name:'panduan'})}); return r.json(); }""")
    ev("d => { Session.save(d.token, d.user); }", token)
    # Foto wajah wajib saat absen; kamera tidak ada di browser otomatis, jadi diganti foto contoh kecil.
    ev("() => { window.takeSelfie = () => Promise.resolve(new Blob([new Uint8Array([255, 216, 255, 217])], {type: 'image/jpeg'})); }")
    # Petunjuk di layar: hanya Beranda yang ditampilkan dulu (gambar langkah sambutan).
    ev("() => { CoachMarks.reset(); ['outside','field_duty','history'].forEach(k => store.set('guide_' + k, true)); reset('home', 'home'); }")
    shot('03_guide_welcome', 2500)
    page.click('#btnGuideNext')
    shot('04_guide_step', 900)
    page.click('#btnGuideSkip')
    ev("() => { store.set('guide_home', true); reset('home', 'home'); }")
    shot('05_home', 3000)
    ev("() => { const r = document.getElementById('recapRow'); r && r.scrollIntoView({block: 'end'}); }")
    shot('05b_home_hours', 900)

    # Check-in di dalam area (respons contoh).
    page.route('**/api/attendance/check-in', json_route({'message': 'Check-in berhasil.',
               'work_info': 'Jam kerja Anda hari ini 07:30–14:00 (6 jam 30 menit).', 'data': ATT}, 201))
    ev("go('checkIn', {kind: 'check-in'})")
    shot('06_checkin_success', 6000)

    out = dict(ATT, check_out_at='2026-12-01 14:03:10', check_out_distance_m=31, check_out_accuracy_m=9, work_minutes=401)
    page.route('**/api/attendance/check-out', json_route({'message': 'Check-out berhasil.',
               'work_info': 'Hari ini Anda bekerja 6 jam 41 menit.', 'data': out}))
    ev("go('checkIn', {kind: 'check-out'})")
    shot('07_checkout_success', 6000)

    # Di luar area: tombol Tugas Lapangan (dengan petunjuk, lalu tanpa petunjuk).
    ctx.set_geolocation(FAR)
    page.unroute('**/api/attendance/check-in')
    page.route('**/api/attendance/check-in', json_route({'message': 'Anda berada di luar radius Puskesmas (jarak 1360 m, maksimal 150 m).',
               'distance_m': 1360}, 422))
    ev("() => { store.set('guide_outside', null); reset('home', 'home'); go('checkIn', {kind: 'check-in'}); }")
    shot('08_outside_guide', 6500)
    ev("() => { store.set('guide_outside', true); document.querySelectorAll('#app > div[style*=\"z-index:40\"]').forEach(e => e.remove()); }")
    shot('09_outside', 600)

    nav('fieldDuty')
    shot('10_field_duty', 2500)

    nav('history')
    page.wait_for_function("!document.getElementById('dayList') || !document.getElementById('dayList').innerText.includes('Memuat')", timeout=20000)
    shot('11_history', 1500)
    ev("() => { const c = document.querySelector('#dayList'); c && c.scrollIntoView({block: 'start'}); }")
    shot('11b_history_hours', 800)
    nav('schedule')
    shot('11c_schedule', 3500)

    nav('leaveForm')
    shot('12_leave_form', 1500)
    nav('correction')
    shot('13_correction', 1500)
    ev("reset('home', 'home')")
    page.wait_for_timeout(1500)
    page.click('#btnBell')
    shot('14_notification', 3500)
    nav('profile')
    shot('15_profile', 1500)
    ev("() => { const b = document.getElementById('cardHelp'); b && b.scrollIntoView({block: 'center'}); }")
    shot('16_profile_help', 800)
    ctx.close()


def admin_shots(browser):
    ctx = browser.new_context(viewport={'width': 1200, 'height': 860}, device_scale_factor=2, locale='id-ID', timezone_id='Asia/Makassar')
    page = ctx.new_page()

    def shot(name, url=None, wait=1200, full=False, selector=None, scroll=None, sidebar=False, tall=False):
        if url:
            page.goto(BASE + url)
        page.wait_for_timeout(wait)
        if not sidebar:
            page.add_style_tag(content='.sidebar{display:none!important} .main{padding:22px 26px 30px}')
            page.wait_for_timeout(300)
        if tall:
            # Layar dibuat setinggi halaman supaya tombol di bagian bawah ikut terfoto dan diberi penanda.
            page.set_viewport_size({'width': 1200, 'height': page.evaluate('document.documentElement.scrollHeight')})
            page.wait_for_timeout(400)
        if scroll:
            page.evaluate(f"document.querySelector('{scroll}').scrollIntoView({{block: 'start'}}); window.scrollBy(0, -16)")
            page.wait_for_timeout(400)
        if selector:
            page.locator(selector).first.screenshot(path=str(OUT / f'admin_{name}.png'))
        else:
            page.screenshot(path=str(OUT / f'admin_{name}.png'), full_page=full)
            collect(page, f'admin_{name}')
        if tall:
            page.set_viewport_size({'width': 1200, 'height': 860})

    page.goto(BASE + '/admin/login')
    page.fill('#email', 'admin@simpres.test')
    page.fill('#password', 'simpres123')
    shot('01_login', wait=300)
    page.click('button[type=submit]')
    page.wait_for_load_state('networkidle')
    page.set_viewport_size({'width': 1440, 'height': 900})
    shot('02_dashboard', wait=1500, sidebar=True)
    page.set_viewport_size({'width': 1200, 'height': 860})
    shot('03_employees', '/admin/pegawai')
    shot('04_employee_form', '/admin/pegawai/create')
    shot('05_location', '/admin/lokasi', wait=3500)
    shot('06_shift', '/admin/shift')
    shot('07_roster_week', '/admin/jadwal?minggu=2026-11-30')
    page.goto(BASE + '/admin/jadwal')
    page.wait_for_timeout(800)
    for n in (1, 2):
        page.locator('.pick-item').nth(n).click()
    page.locator('.seg-btn[data-months="3"]').click()
    shot('08_roster_fill', scroll='#isi-sekaligus', wait=600)
    shot('09_roster_month', '/admin/jadwal?user_id=7&month=2026-12', scroll='#bulanan')
    shot('10_submissions', '/admin/pengajuan')
    first = page.locator('a[href*="/admin/pengajuan/"]').first
    if first.count():
        first.click()
        page.wait_for_load_state('networkidle')
        shot('11_submission_detail', wait=1000, tall=True)
    shot('12_recap_nonshift', '/admin/rekap?month=2026-11&jenis=non_shift')
    shot('13_recap_shift', '/admin/rekap?month=2026-11&jenis=shift')
    shot('13b_recap_detail', '/admin/rekap/pegawai/2?month=2026-11')
    shot('14_config', '/admin/konfigurasi', tall=True)
    shot('15_audit', '/admin/audit')
    ctx.close()


if __name__ == '__main__':
    OUT.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=CHROME, headless=True)
        app_shots(browser)
        admin_shots(browser)
        browser.close()
    (OUT / 'marks.json').write_text(json.dumps(MARK_DATA, indent=1), encoding='utf-8')
    print('selesai:', len(list(OUT.glob('*.png'))), 'gambar di', OUT)
