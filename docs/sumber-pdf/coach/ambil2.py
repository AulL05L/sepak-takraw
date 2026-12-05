"""Screenshot ulang untuk kedua PDF (merek umum PPLM DKI Jakarta), dari server demo port 8124."""
import os, shutil, subprocess, sys
sys.stdout.reconfigure(encoding='utf-8')
from playwright.sync_api import sync_playwright

BASE = 'http://localhost:8124'
DIR = os.path.dirname(os.path.abspath(__file__))
OUT = os.path.join(DIR, 'aset')
SHOTS = os.path.join(DIR, '..', 'shots')
os.makedirs(OUT, exist_ok=True)
GAYA = """document.addEventListener('DOMContentLoaded', () => { const s = document.createElement('style');
  s.textContent = '.sp-masuk-dev{display:none!important}'; document.head.appendChild(s); });"""
PERAN = {'Atlet': 'atlet', 'Pelatih Fisik': 'pelatih_fisik', 'Pelatih Teknik': 'pelatih_teknik'}

PHP = 'C:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
AKAR = 'C:/laragon/www/sepak-takraw'
LINGKUNGAN = {**os.environ, 'DB_DATABASE': 'C:/laragon/www/sepak-takraw/database/video.sqlite'}


def tinker(kode, **kw):
    return subprocess.run([PHP, 'artisan', 'tinker', '--execute', kode],
                          cwd=AKAR, env=LINGKUNGAN, check=True, **kw)


# Skrip ini diakhiri dengan menghapus isian kesiapan A01 hari ini, supaya
# formulir kesiapan terpotret dalam keadaan kosong. Akibatnya kartu "Arah
# pemulihan" di /saya ikut hilang, dan run berikutnya berhenti menunggu
# .sp-arah. Maka isian itu dipulihkan dulu di awal tiap run, supaya skrip
# bisa dijalankan berulang tanpa seed ulang.
def pulihkan_isian_a01():
    tinker(
        "$a = App\Models\Athlete::where('code','A01')->first();"
        "$q = App\Models\ReadinessQuestionnaire::active();"
        "if ($a && $q && ! App\Actions\Readiness\RecordReadinessEntry::sudahAdaHariIni($a)) {"
        "  $jawab = $q->questions->mapWithKeys(fn ($p) => [$p->id => 4])->all();"
        "  app(App\Actions\Readiness\RecordReadinessEntry::class)"
        "    ->handle($a, $q, $jawab, false, null, $a->user, 58, 450);"
        "}",
        capture_output=True,
    )


pulihkan_isian_a01()


def masuk(pg, peran):
    pg.context.clear_cookies()
    pg.goto(BASE + '/login')
    pg.evaluate(f"document.querySelector('form[action$=\"/dev/masuk/{PERAN[peran]}\"]').submit()")
    pg.wait_for_load_state('networkidle')


def potret(pg, nama, url, tinggi=1150, klik=None, tunggu=400):
    pg.goto(BASE + url)
    pg.wait_for_load_state('networkidle')
    if klik:
        pg.locator(klik).first.click()
        pg.wait_for_timeout(300)
    pg.wait_for_timeout(tunggu)
    h = min(tinggi, pg.evaluate('document.documentElement.scrollHeight'))
    pg.screenshot(path=os.path.join(OUT, nama + '.png'), full_page=True, clip={'x': 0, 'y': 0, 'width': 1440, 'height': h})
    print(nama, pg.url, h)


with sync_playwright() as p:
    b = p.chromium.launch(channel='msedge')
    ctx = b.new_context(viewport={'width': 1440, 'height': 900}, device_scale_factor=1.5)
    ctx.add_init_script(GAYA)
    pg = ctx.new_page()

    ctx.clear_cookies()
    potret(pg, 'depan', '/', 900, tunggu=2800)
    potret(pg, 'masuk', '/login', 900, tunggu=2500)

    def elemen(pg, nama, url, sel, klik=None):
        pg.goto(BASE + url); pg.wait_for_load_state('networkidle')
        if klik:
            pg.locator(klik).first.click(); pg.wait_for_timeout(300)
        pg.wait_for_timeout(600)
        pg.locator(sel).first.screenshot(path=os.path.join(OUT, nama + '.png'))
        print(nama, url)

    masuk(pg, 'Atlet')
    elemen(pg, 'arah-atlet', '/saya', '.sp-arah')
    potret(pg, 'atlet-saya', '/saya', 1000)
    potret(pg, 'atlet-latihan', '/latihan', 950)
    potret(pg, 'atlet-tes', '/tes', 900)
    potret(pg, 'atlet-hasil', '/tes/5/atlet/1', 1250, tunggu=1200)

    masuk(pg, 'Pelatih Fisik')
    elemen(pg, 'arah-pelatih', '/dasbor', '.sp-kartu-perhatian-grid')
    elemen(pg, 'arah-profil', '/atlet/2/detail', '#tab-ringkasan')
    potret(pg, 'hari-ini', '/dasbor', 1250)
    potret(pg, 'ringkasan-tim', '/dasbor/ringkasan-tim', 1250)
    potret(pg, 'atlet-daftar', '/atlet', 1050)
    potret(pg, 'atlet-detail', '/atlet/3/detail', 1000)
    potret(pg, 'atlet-detail-kesiapan', '/atlet/3/detail', 1100, klik='a[href="#tab-kesiapan"]')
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
    potret(pg, 'teknik-latihan', '/latihan', 900)

    # Formulir kesiapan kosong: hapus isian hari ini milik A01 di basis data demo.
    tinker("$a=App\Models\Athlete::where('code','A01')->first();"
           " App\Models\ReadinessEntry::where('athlete_id',$a->id)"
           "->whereDate('entry_date', now('Asia/Jakarta')->toDateString())->delete();",
           capture_output=True)
    masuk(pg, 'Atlet')
    potret(pg, 'readiness', '/readiness', 1000)

    m = b.new_context(viewport={'width': 390, 'height': 844}, device_scale_factor=2, is_mobile=True, has_touch=True)
    m.add_init_script(GAYA)
    pm = m.new_page()
    masuk(pm, 'Atlet')
    for nama, url in [('hp-readiness', '/readiness'), ('hp-hasil', '/tes/5/atlet/1')]:
        pm.goto(BASE + url); pm.wait_for_load_state('networkidle'); pm.wait_for_timeout(1200)
        pm.screenshot(path=os.path.join(OUT, nama + '.png'))
    masuk(pm, 'Pelatih Fisik')
    pm.goto(BASE + '/dasbor'); pm.wait_for_load_state('networkidle'); pm.wait_for_timeout(400)
    pm.screenshot(path=os.path.join(OUT, 'hp-hari-ini.png'))
    b.close()

# Nama berkas yang dipakai panduan uji coba.
for asal, tujuan in [('depan', 'depan'), ('masuk', 'masuk'), ('atlet-saya', 'saya'), ('readiness', 'readiness'),
                     ('atlet-latihan', 'latihan-atlet'), ('hari-ini', 'hari-ini'), ('ringkasan-tim', 'ringkasan-tim'),
                     ('atlet-daftar', 'atlet'), ('atlet-detail', 'atlet-detail'), ('latihan', 'latihan'), ('tes', 'tes'),
                     ('tes-sesi', 'tes-sesi'), ('biomotor', 'biomotor'), ('kekuatan', 'kekuatan'), ('teknik', 'teknik-beranda'),
                     ('teknik-latihan', 'teknik-latihan')]:
    shutil.copyfile(os.path.join(OUT, asal + '.png'), os.path.join(SHOTS, tujuan + '.png'))
print('selesai')
