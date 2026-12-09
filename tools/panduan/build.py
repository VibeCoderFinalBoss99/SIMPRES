"""Membuat dua buku panduan PDF dari screenshot di tools/panduan/shots:

- backend/public/panduan/panduan-pegawai-simpres.pdf  (diunduh dari menu Profil aplikasi)
- backend/public/panduan/panduan-admin-simpres.pdf    (diunduh dari Admin Web, menu Panduan Admin)

    python tools/panduan/capture.py   # ambil screenshot + posisi tombol (server demo port 8020)
    python tools/panduan/build.py     # susun PDF

Gaya: sampul, daftar isi, satu topik per halaman, gambar di samping langkah bernomor, kotak Tips dan Perhatian.
Bagian yang harus ditekan diberi kotak merah bernomor; nomornya sama dengan nomor langkah di sebelahnya.
Bahasa sederhana dan huruf besar, karena pembacanya pegawai yang belum tentu terbiasa dengan aplikasi.
"""
import html
import json
from pathlib import Path

from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[2]
HERE = Path(__file__).resolve().parent
SHOTS = HERE / 'shots'
OUT = ROOT / 'backend' / 'public' / 'panduan'
FONTS = ROOT / 'backend' / 'public' / 'fonts'
LOGO = ROOT / 'docs' / 'logo.png'
CHROME = r'C:\Program Files\Google\Chrome\Application\chrome.exe'
VERSION = '0.5.5'
DATE = 'Desember 2026'
MARKS = json.loads((SHOTS / 'marks.json').read_text(encoding='utf-8')) if (SHOTS / 'marks.json').exists() else {}

CSS = """
@font-face { font-family: Lexend; font-weight: 300; src: url('{FONTS}/lexend_light.ttf'); }
@font-face { font-family: Lexend; font-weight: 400; src: url('{FONTS}/lexend_regular.ttf'); }
@font-face { font-family: Lexend; font-weight: 500; src: url('{FONTS}/lexend_medium.ttf'); }
@font-face { font-family: Lexend; font-weight: 600; src: url('{FONTS}/lexend_semibold.ttf'); }
@page { size: A4; margin: 0; }
:root { --navy: #1B3F8F; --dark: #0F2A5C; --gold: #E8A317; --tint: #EAF0FA; --ink: #101317; --muted: #5B6472;
        --green: #1F8A4C; --green-t: #E7F5EC; --amber: #8A5A0B; --amber-t: #FFF4DC; --line: #E3E5E9; --mark: #E0241B; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
body { font-family: Lexend, 'Segoe UI', Arial, sans-serif; color: var(--ink); font-weight: 300; font-size: 11.5pt; line-height: 1.5;
       -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.page { width: 210mm; height: 297mm; position: relative; overflow: hidden; page-break-after: always; padding: 16mm 17mm 20mm; }
.page:last-child { page-break-after: auto; }
strong, b { font-weight: 500; }
h1, h2, h3 { font-weight: 600; margin: 0; line-height: 1.2; }

/* Sampul */
.cover { padding: 0; background: linear-gradient(160deg, var(--navy) 0%, var(--dark) 70%); color: #fff; }
.cover .band { position: absolute; left: 0; right: 0; bottom: 0; height: 92mm; background: #fff; border-radius: 22mm 22mm 0 0; }
.cover .inner { position: absolute; inset: 22mm 20mm auto; }
.cover .logo { width: 30mm; height: 30mm; border-radius: 8mm; background: #fff; display: grid; place-items: center; }
.cover .logo img { width: 22mm; }
.cover .kicker { margin-top: 18mm; letter-spacing: .25em; font-size: 10.5pt; opacity: .8; font-weight: 500; }
.cover h1 { font-size: 40pt; margin-top: 4mm; }
.cover .sub { font-size: 15pt; opacity: .9; margin-top: 5mm; max-width: 150mm; font-weight: 300; }
.cover .gold { width: 26mm; height: 2.4mm; background: var(--gold); border-radius: 2mm; margin-top: 9mm; }
.cover .phones { position: absolute; right: 16mm; bottom: 36mm; display: flex; gap: 5mm; align-items: flex-end; }
.cover .phones img { border-radius: 6mm; border: 2.2mm solid #0B1220; box-shadow: 0 6mm 14mm rgba(0,0,0,.35); background: #fff; }
.cover .meta { position: absolute; left: 20mm; bottom: 20mm; color: var(--ink); font-size: 10.5pt; line-height: 1.7; }
.cover .meta b { color: var(--navy); font-size: 12.5pt; }

/* Kepala dan kaki halaman */
.head { display: flex; align-items: center; gap: 4mm; padding-bottom: 4mm; border-bottom: .5mm solid var(--line); margin-bottom: 6mm; }
.head .num { width: 13mm; height: 13mm; border-radius: 3.5mm; background: var(--navy); color: #fff; display: grid; place-items: center;
             font-weight: 600; font-size: 16pt; flex: none; }
.head .t small { display: block; color: var(--muted); font-size: 9pt; letter-spacing: .15em; font-weight: 500; }
.head .t h2 { font-size: 19pt; color: var(--dark); }
.foot { position: absolute; left: 17mm; right: 17mm; bottom: 9mm; display: flex; justify-content: space-between; font-size: 8.5pt;
        color: var(--muted); border-top: .3mm solid var(--line); padding-top: 2.5mm; }
.foot .pg { color: var(--navy); font-weight: 600; }
.lead { font-size: 12pt; color: #2B323C; margin: 0 0 5mm; }

/* Gambar dengan penanda merah */
.pic { position: relative; width: 100%; }
.pic img { width: 100%; height: 100%; display: block; }
.mk { position: absolute; border: .75mm solid var(--mark); border-radius: 2mm; box-shadow: 0 0 0 .6mm rgba(255,255,255,.85), 0 0 3mm rgba(224,36,27,.45); }
.mk i { position: absolute; left: -3.2mm; top: -3.2mm; min-width: 6.4mm; height: 6.4mm; padding: 0 1.6mm; border-radius: 3.2mm;
        background: var(--mark); color: #fff; font-style: normal; font-weight: 600; font-size: 9pt; line-height: 6.4mm; text-align: center;
        box-shadow: 0 0 0 .5mm #fff, 0 1mm 2mm rgba(0,0,0,.3); white-space: nowrap; }
.mk.r i { left: 1.2mm; top: -3.4mm; }
.legend { display: inline-flex; align-items: center; gap: 2mm; font-size: 10pt; color: var(--muted); margin-bottom: 4mm; }
.legend span { width: 9mm; height: 5mm; border: .75mm solid var(--mark); border-radius: 1.5mm; }

/* Isi: gambar dan langkah */
.row { display: flex; gap: 8mm; align-items: flex-start; }
.phone { flex: none; width: 66mm; }
.phone .frame { border-radius: 5mm; border: 1.8mm solid #0B1220; box-shadow: 0 3mm 8mm rgba(15,42,92,.18); overflow: hidden; }
.phone .cap { text-align: center; font-size: 9pt; color: var(--muted); margin-top: 2mm; }
.phones2 { display: flex; gap: 6mm; justify-content: center; margin-bottom: 5mm; }
.phones2 .phone { width: 57mm; }
.steps { flex: 1; counter-reset: step; margin: 0; padding: 0; list-style: none; }
.steps li { counter-increment: step; position: relative; padding: 0 0 4.2mm 12mm; font-size: 12pt; }
.steps li::before { content: counter(step); position: absolute; left: 0; top: .2mm; width: 8mm; height: 8mm; border-radius: 50%;
                    background: var(--mark); color: #fff; font-weight: 600; font-size: 10.5pt; display: grid; place-items: center; }
.steps li b.k { color: var(--navy); }
.shot { width: 100%; border-radius: 3mm; border: .4mm solid var(--line); box-shadow: 0 2mm 6mm rgba(15,42,92,.12); margin-bottom: 5mm; overflow: hidden; }
.shot.half { max-height: 128mm; }
.shot.short { max-height: 78mm; }
.box { border-radius: 3.5mm; padding: 3.5mm 4.5mm 3.5mm 13mm; margin: 0 0 4mm; position: relative; font-size: 11pt; }
.box::before { position: absolute; left: 4mm; top: 3.3mm; width: 6mm; height: 6mm; border-radius: 50%; display: grid; place-items: center;
               font-weight: 600; color: #fff; font-size: 9.5pt; }
.box b.t { display: block; font-weight: 600; margin-bottom: .5mm; }
.tip { background: var(--green-t); color: #164D2D; } /* Tanda centang digambar (SVG), bukan huruf, karena font Lexend tidak punya ✓ dan aplikasi PDF di HP menampilkannya sebagai '?'. */
.tip::before { content: ''; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M5 12.5l4.5 4.5L19 7.5' fill='none' stroke='%23fff' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E") center / 70% no-repeat, var(--green); }
.warn { background: var(--amber-t); color: var(--amber); } .warn::before { content: '!'; background: var(--gold); }
.info { background: var(--tint); color: var(--dark); } .info::before { content: 'i'; background: var(--navy); }
.card { border: .4mm solid var(--line); border-radius: 3.5mm; padding: 4mm 5mm; }
.card h3 { font-size: 12.5pt; color: var(--navy); margin-bottom: 1.5mm; }
table.t { width: 100%; border-collapse: collapse; font-size: 10.5pt; margin-bottom: 5mm; }
table.t th { background: var(--navy); color: #fff; font-weight: 500; text-align: left; padding: 2.2mm 3mm; }
table.t td { border-bottom: .3mm solid var(--line); padding: 2.2mm 3mm; vertical-align: top; }
table.t tr:nth-child(even) td { background: #F6F8FC; }

/* Daftar isi */
.toc { list-style: none; margin: 4mm 0 0; padding: 0; }
.toc li { display: flex; align-items: baseline; gap: 3mm; padding: .9mm 0; border-bottom: .3mm dashed var(--line); font-size: 11.5pt; }
.toc li .n { width: 8mm; height: 8mm; border-radius: 2.5mm; background: var(--tint); color: var(--navy); font-weight: 600; display: grid;
             place-items: center; font-size: 10.5pt; flex: none; align-self: center; }
.toc li .d { flex: 1; } .toc li .d small { display: block; color: var(--muted); font-size: 9.5pt; }
.toc li .p { color: var(--navy); font-weight: 600; }
"""


def esc(text):
    return html.escape(text, quote=False)


def img(name):
    return (SHOTS / name).as_uri()


def rect_of(data, sel):
    """Posisi penanda: selector dari marks.json, "a + b" = satu kotak yang membingkai beberapa selector,
    atau (x, y, lebar, tinggi) dalam piksel layar untuk bagian yang tidak punya selector."""
    if isinstance(sel, tuple):
        return list(sel)
    rects = [data.get('rects', {}).get(part) for part in sel.split(' + ')]
    if not all(rects):
        return None
    left, top = min(r[0] for r in rects), min(r[1] for r in rects)
    right, bottom = max(r[0] + r[2] for r in rects), max(r[1] + r[3] for r in rects)
    return [left, top, right - left, bottom - top]


def pic(name, marks=()):
    """Gambar dengan kotak merah bernomor. marks = [(selector, label), ...]; satu label hanya boleh dipakai sekali."""
    data = MARKS.get(name.removesuffix('.png'), {})
    w, h = data.get('w', 1), data.get('h', 1)
    labels = [str(label) for _, label in marks]
    dup = sorted({x for x in labels if labels.count(x) > 1})
    if dup:
        PROBLEMS.append(f'{name}: nomor penanda dobel {dup}')
    boxes = ''
    for sel, label in marks:
        r = rect_of(data, sel)
        if not r:
            PROBLEMS.append(f'{name}: penanda tidak ditemukan {sel}')
            continue
        x, y, bw, bh = r
        side = ' r' if x / w < 0.06 else ''  # dekat tepi kiri: nomor di kanan atas supaya tidak terpotong
        boxes += (f'<span class="mk{side}" style="left:{x / w * 100:.2f}%;top:{y / h * 100:.2f}%;'
                  f'width:{bw / w * 100:.2f}%;height:{bh / h * 100:.2f}%"><i>{esc(str(label))}</i></span>')
    ratio = f'{w} / {h}' if data else 'auto'
    return f'<div class="pic" style="aspect-ratio:{ratio}"><img src="{img(name)}">{boxes}</div>'


PROBLEMS = []


def check_numbers(title, body):
    """Nomor kotak merah harus sama persis dengan nomor langkah: tidak ada nomor yang hilang atau berlebih.
    Label huruf (misalnya 3a, 3b) dihitung sebagai langkah 3; label kata (Lanjut, ?) tidak diperiksa."""
    import re
    if '<ol class="steps">' not in body:
        return
    count = body.split('<ol class="steps">', 1)[1].split('</ol>', 1)[0].count('<li>')
    marked = {int(m) for m in re.findall(r'<span class="mk[^"]*"[^>]*><i>(\d+)[a-z]?</i>', body)}
    want = set(range(1, count + 1))
    if marked and marked != want:
        PROBLEMS.append(f'{title}: langkah {sorted(want)} tetapi penanda {sorted(marked)}')


class Book:
    def __init__(self, title):
        self.title = title
        self.pages = []
        self.chapters = []   # (number, title, subtitle, page number)

    def page(self, body, cls=''):
        self.pages.append(f'<section class="page {cls}">{body}</section>')

    def chapter(self, title, subtitle, body):
        check_numbers(title, body)
        n = len(self.chapters) + 1
        self.chapters.append((n, title, subtitle, len(self.pages) + 1))
        self.page(f'''<div class="head"><div class="num">{n}</div><div class="t"><small>BAGIAN {n}</small><h2>{esc(title)}</h2></div></div>
            {body}{{FOOT}}''')

    def render(self):
        return [p.replace('{FOOT}', f'<div class="foot"><span>{esc(self.title)} · SIMPRES v{VERSION}</span><span class="pg">{i}</span></div>')
                for i, p in enumerate(self.pages, start=1)]


def steps(*items):
    return '<ol class="steps">' + ''.join(f'<li>{i}</li>' for i in items) + '</ol>'


def bullets(*items):
    return '<ul style="margin:0;padding-left:5mm">' + ''.join(f'<li style="margin-bottom:1.5mm">{i}</li>' for i in items) + '</ul>'


def box(kind, title, text):
    return f'<div class="box {kind}"><b class="t">{esc(title)}</b>{text}</div>'


def phone(name, cap='', marks=()):
    return f'<div class="phone"><div class="frame">{pic(name, marks)}</div>' + (f'<div class="cap">{esc(cap)}</div>' if cap else '') + '</div>'


def side(shot, cap, marks, *content):
    return f'<div class="row">{phone(shot, cap, marks)}<div style="flex:1">{"".join(content)}</div></div>'


def full(name, *content, marks=(), size='half'):
    return f'<div class="shot {size}">{pic(name, marks)}</div>' + ''.join(content)


def cover(book, kicker, title, sub, phones):
    ph = ''.join(f'<img src="{img(p)}" style="width:{w}mm">' for p, w in phones)
    book.page(f'''<div class="inner"><div class="logo"><img src="{LOGO.as_uri()}"></div>
        <div class="kicker">{esc(kicker)}</div><h1>{title}</h1><div class="sub">{esc(sub)}</div><div class="gold"></div></div>
        <div class="band"></div><div class="phones">{ph}</div>
        <div class="meta"><b>UPTD Puskesmas Simbang</b><br>Sistem Informasi Presensi (SIMPRES)<br>Versi aplikasi {VERSION} · {DATE}</div>''', 'cover')


def toc(book, intro):
    items = ''.join(f'<li><span class="n">{n}</span><span class="d">{esc(t)}<small>{esc(s)}</small></span><span class="p">{p}</span></li>'
                    for n, t, s, p in book.chapters)
    how = box('info', 'Cara membaca gambar', "Pada setiap gambar, bagian yang harus ditekan diberi <b style='color:#E0241B'>kotak merah "
              "bernomor</b>. Nomornya sama dengan nomor langkah (lingkaran merah) di sebelah gambar.")
    return f'''<section class="page"><div class="head"><div class="num"><svg width="22" height="22" viewBox="0 0 24 24"><path d="M5 7h14M5 12h14M5 17h14" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"/></svg></div><div class="t"><small>ISI BUKU</small><h2>Daftar Isi</h2></div></div>
        <p class="lead">{intro}</p>{how}<ul class="toc">{items}</ul>{{FOOT}}</section>'''


# ====================================================================== Panduan Pegawai
def employee_book():
    b = Book('Buku Panduan Pegawai')
    cover(b, 'BUKU PANDUAN PEGAWAI', 'Absen Mudah<br>dengan SIMPRES', 'Cara absen masuk dan pulang, melihat jam kerja, '
          'mengajukan izin, dan tugas lapangan dari HP Anda.', [('app_05b_home_hours.png', 52), ('app_06_checkin_success.png', 46)])
    b.page('{TOC}')

    b.chapter('Mengenal SIMPRES', 'Apa yang dibutuhkan sebelum mulai', side('app_01_onboarding.png', 'Layar pembuka',
        [('#btnNext', 'Lanjut'), ('#btnSkip', 'Lewati')],
        '<p class="lead">SIMPRES adalah aplikasi absen di HP. Absen dianggap sah jika Anda berada di area Puskesmas '
        '(paling jauh 150 meter dari titik Puskesmas). Jam kerja Anda dihitung otomatis dari jam masuk sampai jam pulang.</p>',
        '<div class="card" style="margin-bottom:4mm"><h3>Yang perlu disiapkan</h3>' + bullets(
            'HP Android dengan aplikasi <b>SIMPRES</b> terpasang (pengguna iPhone membuka versi web dari admin).',
            '<b>GPS / Lokasi</b> menyala, dan izin lokasi untuk SIMPRES diberikan.',
            'Internet (data seluler atau Wi-Fi). Jika sinyal hilang saat absen, data disimpan di HP dan dikirim otomatis nanti.',
            '<b>Email dan kata sandi</b> dari admin kepegawaian.') + '</div>',
        box('tip', 'Saat pertama kali dibuka', 'Ada 3 layar perkenalan. Tekan <b>Lanjut</b> sampai selesai, atau <b>Lewati</b> di pojok kanan atas.')))

    b.chapter('Masuk ke Aplikasi', 'Login dengan akun dari admin', side('app_02_login.png', 'Halaman Masuk',
        [('#etUsername', 1), ('#etPassword', 2), ('#btnLogin', 3), ('#tvForgot', '?')],
        steps('Ketik <b>email</b> atau <b>NIP</b> Anda di kotak pertama.',
              'Ketik <b>kata sandi</b>. Tekan gambar mata untuk melihat kata sandi yang diketik.',
              'Tekan tombol biru <b class="k">Masuk</b>. Anda hanya perlu masuk sekali; berikutnya aplikasi langsung membuka Beranda.'),
        box('warn', 'Lupa kata sandi? (tanda ?)', 'Tekan <b>Lupa kata sandi?</b>, lalu ikuti petunjuk di email Anda. Jika email tidak masuk, hubungi admin.'),
        box('info', 'Belum punya akun?', 'Akun dibuat oleh admin kepegawaian Puskesmas. Anda tidak bisa mendaftar sendiri.')))

    b.chapter('Petunjuk di Layar', 'Panduan langkah demi langkah di dalam aplikasi',
        '<p class="lead">Saat pertama kali membuka Beranda, layar menjadi gelap dan satu bagian diberi kotak terang. '
        'Bacalah penjelasannya, lalu tekan <b>Lanjut</b>. Tekan <b>Kembali</b> untuk melihat langkah sebelumnya.</p>'
        f'<div class="phones2">{phone("app_03_guide_welcome.png", "Langkah 1: sambutan", [("#btnGuideNext", "Lanjut")])}'
        f'{phone("app_04_guide_step.png", "Langkah 2: bagian yang disorot", [("#btnGuideBack", "Kembali"), ("#btnGuideNext", "Lanjut")])}</div>'
        + box('tip', 'Ingin melihat petunjuk lagi?', 'Buka menu <b>Profil</b>, lalu tekan <b>Tampilkan Petunjuk di Layar</b>. '
              'Petunjuk juga muncul pertama kali di halaman Riwayat, Di Luar Area, dan Tugas Lapangan.'))

    b.chapter('Beranda', 'Ringkasan hari ini dan jam kerja bulan ini', side('app_05_home.png', 'Beranda',
        [('#gridToday', 1), ('#swipeCheckOut', 2), ('#quickActions', 3), ('#cardRecap', 4), ('^#navHome', 5)],
        steps('<b>Presensi Hari Ini</b>: jadwal kerja hari ini (misalnya Pagi 07.30–14.00), jam masuk, dan jam pulang.',
              '<b>Geser untuk Check-in</b>: tombol untuk absen. Setelah check-in, tombol yang sama dipakai untuk check-out.',
              '<b>Ajukan Izin &amp; Cuti</b> dan <b>Koreksi Absensi</b>: tombol cepat untuk pengajuan.',
              '<b>Rekapitulasi</b>: total jam kerja bulan ini (kotak biru) dan jumlah hari hadir, terlambat, izin, dan tidak masuk.',
              'Menu bawah: <b>Beranda</b>, <b>Riwayat</b>, tombol bulat (absen), <b>Jadwal</b>, dan <b>Profil</b>.'),
        box('info', 'Tarik ke bawah untuk memperbarui', 'Letakkan jari di layar lalu tarik ke bawah untuk memuat data terbaru.')))

    b.chapter('Jam Kerja Anda', 'Yang paling utama di SIMPRES', side('app_05b_home_hours.png', 'Kotak Total jam kerja',
        [('[data-hours]', '1–3')],
        '<p class="lead">Jam kerja dihitung dari <b>jam check-in sampai jam check-out</b>. Kotak biru di Beranda dan Riwayat '
        'menunjukkan total jam kerja bulan ini.</p>',
        steps('Angka besar: <b>total jam kerja</b> bulan ini, misalnya <i>156 jam 31 menit</i>.',
              '<b>Jam kerja wajib</b>: jumlah jam shift sesuai jadwal sampai kemarin (hari libur dan izin tidak dihitung).',
              'Tulisan <b>sudah terpenuhi</b> berarti jam kerja Anda cukup. Jika tertulis <b>kurang ...</b>, jam kerja Anda masih kurang.'),
        box('warn', 'Jangan lupa check-out', 'Jika Anda lupa check-out, jam kerja hari itu <b>tidak dihitung</b>. '
            'Ajukan <b>Koreksi Absensi</b> supaya admin bisa membetulkannya.')))

    b.chapter('Absen Masuk (Check-in)', 'Dilakukan saat tiba di tempat kerja',
        '<p class="lead">Pastikan GPS menyala dan Anda sudah berada di Puskesmas.</p>'
        f'<div class="phones2">{phone("app_05_home.png", "Geser tombol biru", [("#swipeCheckOut", 1)])}'
        f'{phone("app_06_checkin_success.png", "Check-in berhasil", [("#cardWorkInfo", 2)])}</div>'
        + steps(
            'Di Beranda, tekan kotak kuning bergambar panah pada tombol <b>Geser untuk Check-in</b>, lalu geser sampai ujung kanan. '
            'Tunggu beberapa detik selagi aplikasi mencari lokasi Anda dan mengirim absen.',
            'Muncul <b>Check-in berhasil!</b> dan kotak <b>jam kerja hari ini</b> (contoh: 07.30–14.00, 6 jam 30 menit). '
            'Notifikasi yang sama juga muncul di HP.')
        + box('info', 'Setiap absen wajib foto wajah', 'Kamera depan terbuka otomatis sebelum lokasi dikirim. Foto hanya bukti '
              'kehadiran, hanya dilihat admin, dan dihapus otomatis setelah 90 hari. Absen tanpa foto tidak bisa dikirim.'))

    b.chapter('Absen Pulang (Check-out)', 'Dilakukan sebelum meninggalkan tempat kerja', side('app_07_checkout_success.png', 'Check-out berhasil',
        [('#cardWorkInfo', 1), ('#btnPrimary', 2)],
        '<p class="lead">Di Beranda, geser lagi tombol biru (sekarang bertuliskan <b>Geser untuk Check-out</b>), '
        'lalu tunggu sampai muncul <b>Check-out berhasil!</b></p>',
        steps('Kotak biru menunjukkan <b>lama Anda bekerja hari ini</b>, misalnya <i>6 jam 41 menit</i>. Notifikasi yang sama juga muncul di HP.',
              'Tekan <b>Kembali ke Beranda</b>.'),
        box('warn', 'Pulang lebih cepat', 'Jika check-out sebelum jam pulang, keterangan menjadi <b>Pulang cepat ... menit</b> '
            'dan jam kerja Anda berkurang.'),
        box('info', 'Shift malam', 'Untuk shift Malam dan Tengah Malam yang selesai keesokan pagi, check-out tetap dihitung untuk tanggal Anda masuk.')))

    b.chapter('Di Luar Area dan Tugas Lapangan', 'Jika absen ditolak karena jarak terlalu jauh',
        '<p class="lead">Jika muncul <b>Kamu di luar area kerja</b>, berarti Anda lebih dari 150 meter dari Puskesmas.</p>'
        f'<div class="phones2">{phone("app_09_outside.png", "Di luar area kerja", [("#btnRefresh", 1), ("#rowFieldDuty", 2)])}'
        f'{phone("app_10_field_duty.png", "Formulir Tugas Lapangan", [("#tvDutyType", "3a"), ("#boxPhoto", "3b"), ("#btnSubmit", "3c")])}</div>'
        + steps(
            'Sebenarnya sudah di Puskesmas? Berdiri dekat pintu atau jendela, lalu tekan <b>Coba Lagi</b>.',
            'Bertugas di luar (Posyandu, kunjungan rumah)? Tekan tombol biru <b class="k">Saya Sedang Tugas Lapangan</b>.',
            'Pilih <b>tempat tugas</b> (3a), ambil <b>foto kegiatan</b> (3b), tulis keterangan, lalu tekan <b>Kirim untuk ditinjau</b> (3c).')
        + box('info', 'Untuk semua pegawai', 'Tugas Lapangan bisa diajukan pegawai Shift maupun Non-shift. Setelah admin menerima, '
              'hari itu dihitung bekerja sesuai jam shift Anda.'))

    b.chapter('Riwayat dan Jadwal', 'Melihat absensi, jam kerja, dan jadwal setiap bulan',
        f'<div class="phones2">{phone("app_11_history.png", "Kalender Riwayat", [("#btnPrevMonth + #btnNextMonth", 1), ("#calendarGrid", 2)])}'
        f'{phone("app_11b_history_hours.png", "Jam kerja per hari", [("#dayList > :first-child + #dayList > :nth-child(2)", 3)])}</div>'
        + steps(
            'Tekan <b>Riwayat</b> di menu bawah. Tekan panah kiri/kanan untuk pindah bulan.',
            'Warna tanggal: <b style="color:#1F8A4C">hijau</b> hadir, <b style="color:#B7791F">kuning</b> terlambat, '
            '<b style="color:#D94B3F">merah</b> tidak masuk kerja, biru izin/cuti.',
            'Kotak biru menunjukkan <b>total jam kerja</b> bulan itu. Setiap kartu hari menunjukkan jam masuk, jam pulang, dan <b>jam kerja</b>.')
        + box('tip', 'Jadwal kerja', 'Tekan <b>Jadwal</b> di menu bawah untuk melihat shift Anda di bulan ini dan bulan depan.'))

    b.chapter('Izin, Sakit, dan Cuti', 'Mengajukan izin tidak masuk atau keluar jam kerja', side('app_12_leave_form.png', 'Ajukan Izin',
        [('^#chipOut|^#chipOther', 1), ('#etDate', 2), ('#rowAttach', 3), ('#btnSubmit', 4)],
        '<p class="lead">Di Beranda, tekan <b>Ajukan Izin &amp; Cuti</b>.</p>',
        steps('Pilih jenis: <b>Keluar jam kerja</b>, <b>Sakit</b>, <b>Cuti</b>, atau <b>Lainnya</b>.',
              'Isi tanggal (dan jam untuk izin keluar), tulis alasan.',
              'Tambahkan lampiran jika ada, misalnya foto surat dokter.',
              'Tekan <b>Kirim Pengajuan</b>. Status awal: <b>Menunggu Konfirmasi</b>.'),
        box('info', 'Hasilnya', 'Keputusan admin (<b>Diterima</b> atau <b>Ditolak</b>) muncul di notifikasi. Hari izin yang diterima '
            'tidak dihitung sebagai jam kerja wajib.')))

    b.chapter('Koreksi Absensi', 'Jika lupa absen atau jam absen salah', side('app_13_correction.png', 'Ajukan Koreksi',
        [('#tvTarget', 1), ('^#chipGps|^#chipOther', 2), ('#etTime', 3), ('#btnSubmit', 4)],
        '<p class="lead">Di Beranda, tekan <b>Koreksi Absensi</b>.</p>',
        steps('Pilih absensi yang ingin dikoreksi.',
              'Pilih jenis masalah, misalnya <b>Lupa absen</b> atau <b>GPS tidak akurat</b>.',
              'Isi jam yang benar dan keterangan, tambahkan lampiran jika ada.',
              'Tekan <b>Kirim Pengajuan</b>. Admin akan memeriksa dan membetulkan jam kerja Anda jika diterima.'),
        box('tip', 'Ajukan secepatnya', 'Ajukan koreksi pada hari yang sama atau esok harinya, supaya admin mudah memeriksanya.')))

    b.chapter('Notifikasi', 'Kabar dari admin dan pengingat', side('app_14_notification.png', 'Notifikasi',
        [('#listContent > :first-child', 1), ('#tvMarkRead', 2)],
        '<p class="lead">Tekan gambar <b>lonceng</b> di kanan atas Beranda.</p>',
        steps('Di sini ada kabar izin, koreksi, dan tugas lapangan yang <b>diterima</b> atau <b>ditolak</b>.',
              'Tekan <b>Tandai dibaca</b> untuk menghapus tanda baru.'),
        box('info', 'Notifikasi di HP', 'SIMPRES juga mengirim notifikasi ke HP: setelah check-in dan check-out (jam kerja hari ini), '
            'saat ada keputusan admin, dan saat <b>versi baru aplikasi</b> tersedia. Izinkan notifikasi jika HP memintanya.')))

    b.chapter('Profil, Panduan, dan Pembaruan', 'Buku panduan dan cek versi baru', side('app_16_profile_help.png', 'Kartu Bantuan di Profil',
        [('#btnGuidePdf', 1), ('#tvShowGuide', 2), ('#btnCheckUpdate', 3), ('#btnLogout', 4)],
        '<p class="lead">Tekan <b>Profil</b> di menu bawah. Di sini ada data Anda: jabatan, NIP, dan jenis kerja (Shift atau Non-shift).</p>',
        steps('<b>Unduh Buku Panduan (PDF)</b>: mengunduh buku ini ke folder Download HP.',
              '<b>Tampilkan Petunjuk di Layar</b>: menampilkan lagi petunjuk langkah demi langkah.',
              '<b>Cek Pembaruan Aplikasi</b>: memeriksa versi baru. Jika ada, tekan <b>Unduh &amp; pasang</b>, lalu <b>Pasang</b>.',
              '<b>Keluar</b>: keluar dari akun (misalnya saat ganti HP).'),
        box('warn', 'Data profil salah?', 'Nama, NIP, dan jabatan diubah oleh admin. Kirim permintaan perubahan dari menu '
            '<b>Pengaturan &amp; tampilan</b>.')))

    b.chapter('Pertanyaan yang Sering Muncul', 'Jika ada masalah',
        '<table class="t"><tr><th style="width:38%">Masalah</th><th>Yang perlu dilakukan</th></tr>'
        + ''.join(f'<tr><td><b>{q}</b></td><td>{a}</td></tr>' for q, a in [
            ('Absen ditolak: di luar radius', 'Pastikan sudah di Puskesmas, nyalakan GPS mode akurasi tinggi, tunggu 10-20 detik di dekat pintu atau jendela, lalu tekan Coba Lagi. Jika bertugas di luar, gunakan Tugas Lapangan.'),
            ('Akurasi GPS buruk', 'Matikan lalu nyalakan lagi GPS. Hindari berada di ruangan tertutup tanpa jendela.'),
            ('Tidak ada internet saat absen', 'Absen disimpan di HP dan dikirim otomatis saat internet kembali. Jangan hapus aplikasi sebelum terkirim.'),
            ('Peringatan fake GPS', 'Hapus atau matikan aplikasi pemalsu lokasi. Absen dari lokasi palsu selalu ditolak server.'),
            ('Lupa check-out', 'Ajukan Koreksi Absensi dengan jam pulang yang benar. Tanpa check-out, jam kerja hari itu tidak dihitung.'),
            ('Check-in belum dibuka', 'Check-in baru bisa dilakukan paling cepat 60 menit sebelum jam masuk shift.'),
            ('Ada notifikasi pengingat absen', 'Aplikasi mengingatkan 15 menit sebelum jam masuk jika belum check-in, dan saat jam pulang jika belum check-out. Pastikan notifikasi SIMPRES diizinkan di HP.'),
            ('Lupa kata sandi', 'Di halaman masuk tekan Lupa kata sandi?, isi NIP atau email, pilih Kode lewat WhatsApp atau Kode lewat Email, lalu ketik kode 6 angka dan kata sandi baru.'),
            ('Kamera tidak terbuka saat absen', 'Foto wajah wajib. Buka Profil › Izin &amp; Privasi, tekan Buka Pengaturan Android, izinkan Kamera, lalu coba absen lagi.'),
            ('Ganti HP atau HP rusak', 'Pasang SIMPRES di HP lain lalu masuk dengan akun yang sama. Akun tidak dikunci ke satu HP. Jika HP lama masih bisa dipakai, tekan Keluar di sana.'),
            ('Aplikasi meminta pembaruan', 'Tekan Unduh &amp; pasang, tunggu unduhan selesai, lalu tekan Pasang. Data Anda tidak hilang.'),
        ]) + '</table>'
        + box('info', 'Masih butuh bantuan?', 'Hubungi admin kepegawaian UPTD Puskesmas Simbang.'))

    b.pages[1] = toc(b, 'Buku ini menjelaskan cara memakai SIMPRES dari HP, langkah demi langkah dengan gambar. Baca bagian yang Anda perlukan saja.')
    return b


# ====================================================================== Panduan Admin
def admin_book():
    b = Book('Buku Panduan Admin')
    cover(b, 'BUKU PANDUAN ADMIN', 'Mengelola<br>SIMPRES Admin Web', 'Data pegawai, lokasi, shift dan roster, persetujuan, '
          'serta rekap jam kerja pegawai Shift dan Non-shift.', [('app_05b_home_hours.png', 46), ('app_11b_history_hours.png', 46)])
    b.page('{TOC}')

    b.chapter('Masuk dan Dashboard', 'Halaman pertama setelah login',
        '<p class="lead">Buka alamat Admin Web: <b>https://simpres.tkj3a.my.id/admin</b>, lalu masuk dengan email dan kata sandi admin. '
        'Halaman pertama adalah Dashboard.</p>' + full('admin_02_dashboard.png',
        steps('Kotak angka: jumlah yang <b>hadir hari ini</b>, yang <b>terlambat</b>, yang <b>izin/sakit</b>, dan pengajuan yang <b>perlu ditinjau</b>.',
              '<b>Kehadiran 7 hari terakhir</b>: jumlah pegawai yang hadir setiap hari.',
              '<b>Perlu ditinjau</b>: pengajuan terbaru yang menunggu keputusan. Tekan <b>Lihat semua</b> untuk membuka Review &amp; Persetujuan.',
              'Menu di kiri: Dashboard, Review &amp; Persetujuan, Data Pegawai, Lokasi Kerja, Roster, Rekap Absensi, Audit Log, Konfigurasi, '
              'dan <b>Panduan Admin</b> (buku ini).'),
        box('tip', 'Di HP atau tablet', 'Admin Web juga bisa dibuka di HP. Tekan tombol biru <b>Menu</b> di kiri atas untuk membuka daftar menu.'),
        marks=[('.stats', 1), ((284, 256, 671, 312), 2), ((974, 256, 433, 312), 3), ('.menu', 4)]))

    b.chapter('Data Pegawai', 'Menambah dan mengubah akun pegawai',
        '<p class="lead">Buka <b>Data Pegawai</b>, lalu tekan <b>+ Tambah Pegawai</b>.</p>' + full('admin_04_employee_form.png',
        steps('Isi NIP, nama, email (untuk login), <b>Jabatan</b>, dan Peran. Nomor HP boleh dikosongkan.',
              'Pilih <b>Jenis kerja</b>: <b>Non-shift</b> (otomatis shift Pagi setiap Senin-Sabtu) atau <b>Shift</b> (jadwal diatur per bulan di Roster).',
              'Pilih <b>Lokasi kerja</b> tempat pegawai absen.',
              'Isi <b>Password awal</b> (minimal 8 karakter), lalu tekan <b>Simpan</b>.'),
        box('info', 'Pegawai pindah atau berhenti', 'Tekan <b>Nonaktifkan</b> di daftar pegawai. Akun tidak bisa dipakai login lagi, '
            'tetapi riwayat absensinya tetap tersimpan.'),
        marks=[((48, 178, 1105, 238), 1), ('#work_type', 2), ('#work_location_id', 3), ('#password + text=Simpan', 4)]))

    b.chapter('Lokasi Kerja', 'Titik Puskesmas dan radius absen', full('admin_05_location.png',
        steps('Pilih lokasi di <b>Daftar lokasi</b>, atau tekan <b>+ Tambah lokasi</b> untuk tempat lain (misalnya Pustu).',
              'Klik di peta atau geser penanda untuk memilih titik. Bisa juga menempel koordinat dari Google Maps.',
              'Isi <b>Radius</b> (disarankan 50-150 meter), lalu tekan <b>Simpan Lokasi</b>. Di bawah formulir terlihat daftar pegawai '
              'yang absen di lokasi itu.'),
        box('warn', 'Uji dulu', 'Setelah mengubah titik atau radius, uji absen dari dalam dan sekitar gedung sebelum dipakai semua pegawai.'),
        marks=[('text=+ Tambah lokasi', 1), ('#loc-map', 2), ('#radius_m', 3)]))

    b.chapter('Shift Kerja', 'Pagi, Siang, Malam, dan Tengah Malam', full('admin_06_shift.png',
        '<table class="t"><tr><th>Shift</th><th>Jam kerja</th><th>Dipakai oleh</th></tr>'
        '<tr><td><b>Pagi</b></td><td>07.30 – 14.00</td><td>Semua pegawai Non-shift (otomatis), dan pegawai Shift sesuai roster</td></tr>'
        '<tr><td><b>Siang</b></td><td>14.00 – 21.00</td><td>Pegawai Shift sesuai roster</td></tr>'
        '<tr><td><b>Malam</b></td><td>21.00 – 07.00 (esok hari)</td><td>Pegawai Shift sesuai roster</td></tr>'
        '<tr><td><b>Tengah Malam</b></td><td>00.00 – 07.30</td><td>Pegawai Shift sesuai roster</td></tr></table>',
        '<p class="lead" style="margin-top:4mm">Buka <b>Roster</b> lalu tekan <b>Kelola shift</b>.</p>'
        + steps('Tekan <b>Ubah</b> untuk mengganti jam masuk, jam pulang, atau toleransi terlambat (bawaan 10 menit).')
        + box('info', 'Shift yang melewati tengah malam', 'Shift Malam dan Tengah Malam dihitung otomatis: check-out keesokan pagi '
              'tetap masuk ke tanggal kerjanya.'),
        marks=[('text=Ubah', 1)], size='short'))

    b.chapter('Roster: Jadwal Mingguan dan Bulanan', 'Melihat dan mengubah jadwal pegawai', full('admin_07_roster_week.png',
        steps('Tabel atas menampilkan jadwal satu minggu. Gunakan panah kiri/kanan untuk pindah minggu.',
              'Label bergaris putus-putus = jadwal otomatis (Non-shift selalu Pagi, Minggu libur).',
              'Klik nama pegawai (3a) atau <b>Atur per bulan</b> (3b) untuk membuka jadwal per bulan: pilih shift atau Libur untuk setiap tanggal, '
              'lalu tekan <b>Simpan jadwal bulan ini</b>.',
              'Pegawai <b>Shift</b> diatur setiap bulan karena jadwalnya berbeda-beda. Untuk beberapa bulan sekaligus, tekan '
              '<b>Isi jadwal sekaligus</b>.'),
        marks=[((26, 108, 339, 43), 1), ((556, 795, 86, 24), 2), ('table.roster tbody tr:first-child a.person', '3a'),
               ('text=Atur per bulan', '3b'), ('text=Isi jadwal sekaligus', 4)]))

    b.chapter('Roster: Isi Jadwal Sekaligus', 'Mengisi jadwal beberapa bulan dalam 4 langkah', full('admin_08_roster_fill.png',
        steps('<b>Pilih pegawai</b>: centang pegawai Shift yang jadwalnya sama. Gunakan kotak cari atau <b>Pilih semua</b>.',
              '<b>Tentukan periode</b>: bulan mulai dan bulan akhir, atau tekan tombol cepat 1, 3, 6, atau 12 bulan.',
              '<b>Pilih shift dan hari kerja</b>: klik kartu shift, lalu hari kerja (tombol cepat Senin–Sabtu, Senin–Jumat, Setiap hari).',
              'Periksa <b>Ringkasan</b> di kanan (jumlah jadwal dan contoh kalender), lalu tekan <b>Simpan jadwal</b>.'),
        box('info', 'Pilihan tambahan (di bawah, gulir ke bawah)', 'Atur apakah hari lain diisi Libur dan apakah jadwal yang sudah ada diganti.'),
        marks=[('.wizard-steps > .step:nth-child(1)', 1), ('.wizard-steps > .step:nth-child(2)', 2),
               ('.wizard-steps > .step:nth-child(3)', 3), ('.wizard-summary', 4)]))

    b.chapter('Review dan Persetujuan', 'Izin, koreksi absensi, dan tugas lapangan', full('admin_11_submission_detail.png',
        '<p class="lead">Buka <b>Review &amp; Persetujuan</b>. Angka di menu menunjukkan pengajuan yang menunggu.</p>',
        steps('Pilih tab <b>Izin</b>, <b>Koreksi</b>, atau <b>Tugas Lapangan</b>, lalu klik salah satu pengajuan.',
              'Periksa tanggal, alasan, dan lampiran atau foto. Tulis catatan jika perlu.',
              'Tekan <b>Terima</b> atau <b>Tolak</b>. Pegawai langsung mendapat notifikasi.'),
        box('info', 'Pengaruh ke jam kerja', 'Izin yang diterima mengurangi jam kerja wajib. Tugas lapangan yang diterima dihitung bekerja '
            'sesuai jam shift. Koreksi yang diterima membetulkan jam masuk/pulang pegawai.'),
        marks=[('.tabs', 1), ('textarea', 2), ('text=Tolak + text=Terima', 3)]))

    b.chapter('Rekap Absensi', 'Laporan Non-shift dan Shift', full('admin_12_recap_nonshift.png',
        steps('Buka <b>Rekap Absensi</b>. Pilih tab <b>Laporan Non-shift</b> atau <b>Laporan Shift</b>, lalu pilih bulan.',
              'Tabel berisi jam kerja setiap pegawai: <b>Jam wajib</b> = jam shift terjadwal, <b>Total jam kerja</b> = jam check-in '
              'sampai check-out, <b>Selisih</b> merah berarti jam kerja kurang.',
              'Tekan <b>CSV</b>, <b>Excel (XLSX)</b>, atau <b>PDF</b> untuk mengunduh laporan. PDF sudah berisi kolom tanda tangan Kepala Puskesmas.',
              'Tekan <b>Lihat per hari</b> untuk detail jam kerja seorang pegawai (bagian berikutnya).'),
        box('info', 'Laporan Shift', 'Laporan Shift juga menampilkan jam kerja per shift (Pagi, Siang, Malam, Tengah Malam).'),
        marks=[('.tabs + #month', 1), ('table.recap thead', 2), ('a[href*="rekap/csv"] + a[href*="rekap/pdf"]', 3), ('text=Lihat per hari', 4)]))

    b.chapter('Detail Jam Kerja per Pegawai', 'Jam kerja setiap tanggal (hanya dilihat)', full('admin_13b_recap_detail.png',
        '<p class="lead">Di Rekap Absensi, klik nama pegawai atau tombol <b>Lihat per hari</b>.</p>',
        steps('Tabel menampilkan setiap tanggal: jadwal, jam masuk, jam pulang, <b>jam kerja</b>, dan keterangan. '
              'Tekan tombol <b>Foto</b> di jam masuk atau jam pulang untuk melihat foto wajah pegawai saat absen '
              '(dihapus otomatis setelah 90 hari, dan setiap kali dibuka tercatat di log server).',
              'Tekan <b>Unduh PDF</b> untuk mencetak atau mengirim detail ini.'),
        box('warn', 'Tidak bisa diubah', 'Halaman ini hanya untuk dilihat. Jam kerja berasal dari absensi pegawai. Jika ada yang salah, '
            'pegawai mengajukan <b>Koreksi Absensi</b>, lalu admin menerimanya di Review &amp; Persetujuan.'),
        marks=[('table.daily', 1), ('a[href*="/pdf"]', 2)]))

    b.chapter('Konfigurasi dan Audit Log', 'Pengaturan aturan absen dan catatan perubahan', full('admin_14_config.png',
        steps('<b>Konfigurasi</b>: radius absensi, batas akurasi GPS, jam check-in dibuka (bawaan 60 menit sebelum jam masuk), '
              'hari libur nasional, dan deteksi fake GPS. Tekan <b>Simpan Perubahan</b>.'),
        box('info', 'Audit Log', 'Menu <b>Audit Log</b> berisi catatan siapa mengubah apa dan kapan (lokasi, pegawai, keputusan pengajuan). '
            'Bisa diekspor ke CSV.'),
        box('tip', 'Hari libur nasional', 'Tulis satu tanggal per baris, contoh <b>2026-12-25 Hari Raya Natal</b>. Pegawai tidak dihitung '
            'tidak masuk kerja pada tanggal tersebut.'),
        marks=[('text=Simpan Perubahan', 1)]))

    b.chapter('Pertanyaan yang Sering Muncul', 'Untuk admin',
        '<table class="t"><tr><th style="width:38%">Pertanyaan</th><th>Jawaban</th></tr>'
        + ''.join(f'<tr><td><b>{q}</b></td><td>{a}</td></tr>' for q, a in [
            ('Pegawai baru langsung tidak masuk kerja?', 'Tidak. Jam kerja wajib dan tidak masuk kerja hanya dihitung sejak tanggal akun dibuat.'),
            ('Pegawai lupa check-out', 'Jam kerja hari itu belum dihitung. Minta pegawai mengajukan Koreksi Absensi, lalu terima di Review &amp; Persetujuan.'),
            ('Pegawai bertugas di Posyandu', 'Pegawai mengirim Tugas Lapangan dari aplikasi. Setelah diterima, hari itu dihitung bekerja sesuai jam shift.'),
            ('Pegawai bekerja tetap di Pustu', 'Tambahkan Pustu di Lokasi Kerja, lalu pilih lokasi itu di Data Pegawai.'),
            ('Mengganti jenis kerja', 'Ubah di Data Pegawai. Non-shift otomatis Pagi; Shift perlu diisi jadwalnya di Roster.'),
            ('Shift Tengah Malam check-in sebelum 00.00', 'Boleh, paling cepat 60 menit sebelum jam masuk. Absen otomatis tercatat untuk tanggal shift.'),
            ('Panduan untuk pegawai', 'Pegawai mengunduh Buku Panduan Pegawai dari menu Profil aplikasi.'),
        ]) + '</table>')

    b.pages[1] = toc(b, 'Buku ini untuk admin kepegawaian yang mengelola SIMPRES lewat Admin Web di komputer atau HP.')
    return b


def write_pdf(book, name, pw_page):
    pages = book.render()
    doc = (f'<!doctype html><html lang="id"><head><meta charset="utf-8"><title>{esc(book.title)}</title>'
           f'<style>{CSS.replace("{FONTS}", FONTS.as_uri())}</style></head><body>{"".join(pages)}</body></html>')
    html_path = HERE / 'out' / f'{name}.html'
    html_path.parent.mkdir(exist_ok=True)
    html_path.write_text(doc, encoding='utf-8')
    pw_page.goto(html_path.as_uri())
    pw_page.wait_for_load_state('networkidle')
    pw_page.evaluate('document.fonts.ready')
    OUT.mkdir(parents=True, exist_ok=True)
    pw_page.pdf(path=str(OUT / f'{name}.pdf'), format='A4', print_background=True, prefer_css_page_size=True)
    # Periksa: isi tidak boleh lebih tinggi dari satu halaman A4.
    over = pw_page.evaluate("""[...document.querySelectorAll('.page')].map((p, i) => [i + 1, p.scrollHeight - p.clientHeight]).filter(x => x[1] > 2)""")
    print(name, len(pages), 'halaman', 'TERPOTONG: ' + str(over) if over else 'ok')


if __name__ == '__main__':
    with sync_playwright() as p:
        browser = p.chromium.launch(executable_path=CHROME, headless=True)
        page = browser.new_page()
        books = [(employee_book(), 'panduan-pegawai-simpres'), (admin_book(), 'panduan-admin-simpres')]
        if PROBLEMS:
            print('MASALAH PENANDA (PDF tidak dibuat):')
            for problem in PROBLEMS:
                print(' -', problem)
            raise SystemExit(1)
        print('Penanda: semua nomor cocok dengan langkah.')
        for book, name in books:
            write_pdf(book, name, page)
        browser.close()
