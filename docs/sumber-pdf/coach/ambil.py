"""Screenshot setiap layar PeakLab dari server demo (port 8124) untuk PDF pelatih."""
import os, subprocess
from playwright.sync_api import sync_playwright

BASE = 'http://localhost:8124'
DIR = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(DIR, 'aset')
os.makedirs(OUT, exist_ok=True)


def masuk(pg, peran):
    pg.context.clear_cookies()
    pg.goto(BASE + '/login')
    pg.get_by_role('button', name=peran, exact=True).click()
    pg.wait_for_load_state('networkidle')


def potret(pg, nama, url, tinggi=1150, klik=None):
    pg.goto(BASE + url)
    pg.wait_for_load_state('networkidle')
    if klik:
        pg.locator(klik).first.click()
        pg.wait_for_timeout(300)
    pg.wait_for_timeout(400)
    h = min(tinggi, pg.evaluate('document.documentElement.scrollHeight'))
    pg.screenshot(path=os.path.join(OUT, nama + '.png'), full_page=True, clip={'x': 0, 'y': 0, 'width': 1440, 'height': h})
    print(nama, pg.url, h)


with sync_playwright() as p:
    b = p.chromium.launch(channel='msedge')
    ctx = b.new_context(viewport={'width': 1440, 'height': 900}, device_scale_factor=1.5)
    pg = ctx.new_page()

    masuk(pg, 'Atlet')
    potret(pg, 'atlet-saya', '/saya', 1000)
    potret(pg, 'atlet-latihan', '/latihan', 950)
    potret(pg, 'atlet-tes', '/tes', 900)

    masuk(pg, 'Pelatih Fisik')
    potret(pg, 'hari-ini', '/dasbor', 1250)
    potret(pg, 'ringkasan-tim', '/dasbor/ringkasan-tim', 1250)
    potret(pg, 'atlet-daftar', '/atlet', 1050)
    potret(pg, 'atlet-detail', '/atlet/3/detail', 1000)
    potret(pg, 'atlet-detail-kesiapan', '/atlet/3/detail', 1100, klik='[data-ke-tab="kesiapan"], button:has-text("Kesiapan")')
    potret(pg, 'kuesioner', '/kuesioner', 950)
    potret(pg, 'latihan', '/latihan', 1050)
    potret(pg, 'latihan-sesi', '/latihan/18', 1100)
    potret(pg, 'tes', '/tes', 900)
    potret(pg, 'tes-sesi', '/tes/5', 1150)
    potret(pg, 'tes-isi', '/tes/5/atlet/3', 1150)
    potret(pg, 'biomotor', '/dasbor/biomotor', 1200)
    potret(pg, 'kekuatan', '/dasbor/kekuatan', 1250)
    potret(pg, 'kekuatan-kalkulator', '/dasbor/kekuatan?tampilkan=kalkulator', 1250)

    masuk(pg, 'Pelatih Teknik')
    potret(pg, 'teknik', '/dasbor', 900)

    # Formulir kesiapan: kosongkan isian hari ini milik atlet contoh A01 di basis data demo.
    subprocess.run([r'C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe', 'artisan', 'tinker', '--execute',
                    "$a=App\\Models\\Athlete::where('code','A01')->first(); App\\Models\\ReadinessEntry::where('athlete_id',$a->id)->whereDate('entry_date', now('Asia/Jakarta')->toDateString())->delete();"],
                   cwd=r'C:\laragon\www\sepak-takraw', env={**os.environ, 'DB_DATABASE': 'C:/laragon/www/sepak-takraw/database/video.sqlite'}, check=True)
    m = b.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    pm = m.new_page()
    masuk(pm, 'Atlet')
    pm.goto(BASE + '/readiness'); pm.wait_for_load_state('networkidle')
    pm.screenshot(path=os.path.join(OUT, 'hp-readiness.png'))
    masuk(pm, 'Pelatih Fisik')
    pm.goto(BASE + '/dasbor'); pm.wait_for_load_state('networkidle')
    pm.screenshot(path=os.path.join(OUT, 'hp-hari-ini.png'))
    b.close()
