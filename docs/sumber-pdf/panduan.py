import os, sys
from reportlab.lib.pagesizes import A4
from reportlab.lib.units import mm
from reportlab.lib import colors
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import (BaseDocTemplate, PageTemplate, Frame, Paragraph, Spacer, Image,
                                PageBreak, Table, TableStyle, KeepTogether, NextPageTemplate)

SHOTS = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'shots')
OUT = sys.argv[1]

pdfmetrics.registerFont(TTFont('Segoe', r'C:\Windows\Fonts\segoeui.ttf'))
pdfmetrics.registerFont(TTFont('SegoeB', r'C:\Windows\Fonts\segoeuib.ttf'))
pdfmetrics.registerFont(TTFont('SegoeBl', r'C:\Windows\Fonts\seguibl.ttf'))
pdfmetrics.registerFontFamily('Segoe', normal='Segoe', bold='SegoeB', italic='Segoe', boldItalic='SegoeB')

ORANYE = colors.HexColor('#e65100')
ORANYE_TERANG = colors.HexColor('#fff1e6')
COKLAT = colors.HexColor('#2a1a0c')
TEKS = colors.HexColor('#1f1a16')
REDUP = colors.HexColor('#6b5f55')
GARIS = colors.HexColor('#e7ddd3')

W, H = A4
M = 18 * mm
LEBAR = W - 2 * M

s_judul = ParagraphStyle('judul', fontName='SegoeBl', fontSize=22, leading=27, textColor=TEKS, spaceAfter=4)
s_sub = ParagraphStyle('sub', fontName='Segoe', fontSize=11, leading=16, textColor=REDUP, spaceAfter=10)
s_h2 = ParagraphStyle('h2', fontName='SegoeB', fontSize=13, leading=17, textColor=TEKS, spaceBefore=10, spaceAfter=4)
s_isi = ParagraphStyle('isi', fontName='Segoe', fontSize=10, leading=15, textColor=TEKS, spaceAfter=5)
s_butir = ParagraphStyle('butir', parent=s_isi, leftIndent=12, bulletIndent=0, spaceAfter=3)
s_kecil = ParagraphStyle('kecil', fontName='Segoe', fontSize=8.5, leading=12, textColor=REDUP)
s_label = ParagraphStyle('label', fontName='SegoeB', fontSize=9, leading=12, textColor=ORANYE, spaceAfter=2)



def cincin_sampul(c, cx, cy, r):
    """Cincin kesiapan skuad: 24 ruas berwarna status (contoh), sama dengan halaman depan aplikasi."""
    warna = ['#4ade9b'] * 9 + ['#ffd23f'] * 3 + ['#ff6b6b'] * 2 + ['#5a4a3e'] * 10
    c.saveState()
    c.setFillColor(colors.HexColor('#1c1008'))
    c.circle(cx, cy, r * 1.32, stroke=0, fill=1)
    c.setLineWidth(r * 0.24)
    langkah = 360 / 24
    for i, w in enumerate(warna):
        c.setStrokeColor(colors.HexColor(w))
        mulai = 90 - i * langkah - 1.5
        c.arc(cx - r, cy - r, cx + r, cy + r, mulai, -(langkah - 3))
    c.setFillColor(colors.HexColor('#f6efe7'))
    c.setFont('SegoeBl', r * 0.62)
    c.drawCentredString(cx, cy - r * 0.12, '14')
    c.setFont('Segoe', r * 0.15)
    c.setFillColor(colors.HexColor('#b7a89a'))
    c.drawCentredString(cx, cy - r * 0.42, 'dari 24 atlet')
    c.restoreState()


def kepala_kaki(c, doc):
    c.saveState()
    c.setFillColor(ORANYE)
    c.rect(0, H - 6 * mm, W, 6 * mm, stroke=0, fill=1)
    c.setFont('SegoeB', 8)
    c.setFillColor(REDUP)
    c.drawString(M, 10 * mm, 'PeakLab · Panduan uji coba · VERSI DEMO, data contoh')
    c.drawRightString(W - M, 10 * mm, f'{doc.page}')
    c.restoreState()


def sampul(c, doc):
    c.saveState()
    c.setFillColor(COKLAT)
    c.rect(0, 0, W, H, stroke=0, fill=1)
    c.setFillColor(ORANYE)
    c.rect(W * 0.62, 0, W * 0.38, H, stroke=0, fill=1)
    # kotak titik oranye di pojok kiri atas
    c.setFillColor(ORANYE)
    for i in range(8):
        for j in range(5):
            c.circle(M + i * 5 * mm, H - M - j * 5 * mm, 0.8 * mm, stroke=0, fill=1)
    cincin_sampul(c, W * 0.62, H * 0.76, 30 * mm)
    # logo
    c.setFillColor(colors.black)
    c.roundRect(M, H * 0.58, 16 * mm, 16 * mm, 3 * mm, stroke=0, fill=1)
    c.setFillColor(ORANYE)
    c.setFont('SegoeBl', 20)
    c.drawCentredString(M + 8 * mm, H * 0.58 + 4.6 * mm, 'Λ')
    c.setFillColor(colors.HexColor('#f6efe7'))
    c.setFont('SegoeBl', 16)
    c.drawString(M + 20 * mm, H * 0.58 + 9 * mm, 'PEAKLAB')
    c.setFont('Segoe', 10)
    c.drawString(M + 20 * mm, H * 0.58 + 3.5 * mm, 'Pemantauan atlet')

    c.setFont('SegoeBl', 34)
    c.drawString(M, H * 0.47, 'Panduan')
    c.drawString(M, H * 0.47 - 13 * mm, 'uji coba')
    c.setFont('Segoe', 12)
    c.setFillColor(colors.HexColor('#d9cbbd'))
    c.drawString(M, H * 0.47 - 25 * mm, 'PPLM DKI Jakarta')
    c.drawString(M, H * 0.47 - 31 * mm, 'Desember 2026')

    # pita demo
    c.setStrokeColor(ORANYE)
    c.setFillColor(ORANYE)
    c.roundRect(M, H * 0.47 - 47 * mm, 70 * mm, 9 * mm, 4.5 * mm, stroke=0, fill=1)
    c.setFillColor(colors.black)
    c.setFont('SegoeB', 10)
    c.drawString(M + 5 * mm, H * 0.47 - 44 * mm, 'VERSI DEMO · data contoh')

    c.setFillColor(colors.HexColor('#d9cbbd'))
    c.setFont('Segoe', 9)
    c.drawString(M, 16 * mm, 'Semua angka dan kode atlet di dokumen ini adalah data contoh, bukan data atlet sungguhan.')
    c.restoreState()


def gambar(nama, keterangan, tinggi_maks=105 * mm):
    path = os.path.join(SHOTS, nama + '.png')
    img = Image(path)
    rasio = img.imageHeight / img.imageWidth
    lebar = LEBAR
    tinggi = lebar * rasio
    if tinggi > tinggi_maks:
        tinggi = tinggi_maks
        lebar = tinggi / rasio
    img.drawWidth, img.drawHeight = lebar, tinggi
    bingkai = Table([[img]], colWidths=[lebar + 2])
    bingkai.setStyle(TableStyle([
        ('BOX', (0, 0), (-1, -1), 0.6, GARIS),
        ('LEFTPADDING', (0, 0), (-1, -1), 0), ('RIGHTPADDING', (0, 0), (-1, -1), 0),
        ('TOPPADDING', (0, 0), (-1, -1), 0), ('BOTTOMPADDING', (0, 0), (-1, -1), 0),
    ]))
    return KeepTogether([bingkai, Spacer(1, 3), Paragraph(keterangan, s_kecil), Spacer(1, 10)])


def butir(teks):
    return Paragraph(teks, s_butir, bulletText='•')


def kotak(judul, isi_list, latar=ORANYE_TERANG):
    isi = [Paragraph(judul, s_label)] + isi_list
    t = Table([[isi]], colWidths=[LEBAR])
    t.setStyle(TableStyle([
        ('BACKGROUND', (0, 0), (-1, -1), latar),
        ('LEFTPADDING', (0, 0), (-1, -1), 10), ('RIGHTPADDING', (0, 0), (-1, -1), 10),
        ('TOPPADDING', (0, 0), (-1, -1), 8), ('BOTTOMPADDING', (0, 0), (-1, -1), 8),
    ]))
    return t


def langkah(daftar):
    baris = [[Paragraph(f'<b>{i}</b>', ParagraphStyle('n', parent=s_isi, textColor=ORANYE, fontName='SegoeB')),
              Paragraph(t, s_isi)] for i, t in enumerate(daftar, 1)]
    t = Table(baris, colWidths=[8 * mm, LEBAR - 8 * mm])
    t.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'TOP'),
                           ('LEFTPADDING', (0, 0), (-1, -1), 0), ('BOTTOMPADDING', (0, 0), (-1, -1), 1)]))
    return t


doc = BaseDocTemplate(OUT, pagesize=A4, leftMargin=M, rightMargin=M, topMargin=16 * mm, bottomMargin=18 * mm,
                      title='PeakLab · Panduan uji coba (versi demo)', author='PeakLab')
frame = Frame(M, 18 * mm, LEBAR, H - 34 * mm, id='isi')
doc.addPageTemplates([
    PageTemplate(id='sampul', frames=[Frame(0, 0, W, H)], onPage=sampul),
    PageTemplate(id='isi', frames=[frame], onPage=kepala_kaki),
])

c = []
c += [NextPageTemplate('isi'), PageBreak()]

# ---------- Halaman 2: tentang uji coba ----------
c.append(Paragraph('Tentang uji coba ini', s_judul))
c.append(Paragraph('PeakLab membantu tim memantau kesiapan atlet setiap pagi, beban latihan, dan hasil tes. '
                   'Sebelum dipakai dengan data atlet sungguhan, kami minta para pelatih mencobanya dulu.', s_sub))

c.append(kotak('Ini versi demo', [
    butir('Semua angka, kode atlet (A01 sampai A24), latihan, dan hasil tes adalah <b>data contoh</b>.'),
    butir('Ambang warna merah, kuning, dan hijau masih sementara untuk uji coba. Anggap warna hanya sebagai petunjuk awal.'),
    butir('Silakan klik, isi, dan ubah apa saja. Data demo akan dikosongkan sebelum masuk ke data asli.'),
]))
c.append(Spacer(1, 10))

c.append(Paragraph('Cara masuk', s_h2))
c.append(langkah([
    'Buka link uji coba: <b>______________________________</b> (diisi sebelum dikirim).',
    'Masuk dengan akun sesuai peran Anda (tabel di bawah). Sandi dikirim terpisah.',
    'Saat pertama masuk, Anda mungkin diminta mengganti sandi.',
    'Bisa dibuka di HP maupun laptop.',
]))
c.append(Spacer(1, 6))

akun = [['Peran', 'Email akun demo', 'Yang dilihat'],
        ['Atlet', 'a01@pplm.test (sampai a24)', 'Isian kesiapan, RPE, data dirinya sendiri'],
        ['Pelatih fisik', 'pelatih.fisik@pplm.test', 'Semua layar, mengisi latihan dan tes'],
        ['Pelatih teknik', 'pelatih.teknik@pplm.test', 'Pantau atlet, riwayat latihan dan tes']]
t = Table([[Paragraph(x, ParagraphStyle('sel', parent=s_isi, fontName='SegoeB' if i == 0 else 'Segoe', spaceAfter=0))
            for x in r] for i, r in enumerate(akun)], colWidths=[30 * mm, 58 * mm, LEBAR - 88 * mm])
t.setStyle(TableStyle([
    ('BACKGROUND', (0, 0), (-1, 0), ORANYE_TERANG),
    ('LINEBELOW', (0, 0), (-1, -1), 0.5, GARIS),
    ('VALIGN', (0, 0), (-1, -1), 'TOP'),
    ('TOPPADDING', (0, 0), (-1, -1), 5), ('BOTTOMPADDING', (0, 0), (-1, -1), 5),
]))
c.append(t)
c.append(Spacer(1, 10))

c.append(Paragraph('Cara memberi masukan', s_h2))
c.append(Paragraph('Catat apa saja yang membingungkan, salah, atau kurang. Sertakan nama layar (misalnya "Hari ini" atau "Kekuatan") '
                   'dan screenshot bila bisa. Kirim ke: <b>______________________</b> paling lambat <b>__________</b>.', s_isi))
c.append(Paragraph('Tanda <b>(i)</b> di samping judul berarti ada penjelasan. Klik untuk membukanya, klik lagi untuk menutup.', s_isi))

c.append(PageBreak())
c.append(Paragraph('Halaman depan dan masuk', s_judul))
c.append(Paragraph('Yang pertama dilihat semua orang sebelum masuk.', s_sub))
c.append(gambar('depan', 'Halaman depan: penjelasan singkat PeakLab dan tombol Masuk. Angka di kartu contoh hanya ilustrasi.', 95 * mm))
c.append(gambar('masuk', 'Halaman masuk: isi email dan sandi. Akun dibuat oleh pelatih fisik.', 95 * mm))

# ---------- Atlet ----------
c.append(PageBreak())
c.append(Paragraph('Atlet', s_judul))
c.append(Paragraph('Atlet mengisi kesiapan setiap pagi sebelum latihan, lalu RPE setelah latihan. Sekitar satu menit.', s_sub))
c.append(Paragraph('Yang perlu dicoba', s_h2))
c.append(langkah([
    'Masuk dengan akun atlet. Halaman <b>Saya</b> menunjukkan status hari ini dan apa yang perlu diisi.',
    'Isi <b>kesiapan</b>: tujuh pertanyaan singkat (tidur, pegal, mood, dan lainnya).',
    'Setelah latihan, buka <b>Latihan</b> dan isi RPE (seberapa berat latihan terasa).',
    'Setelah mengisi kesiapan, baca <b>Arah pemulihan hari ini</b>: apakah sarannya masuk akal?',
    'Buka <b>Hasil tes</b>, lalu satu sesi: hasilnya tampil sebagai dasbor bergambar.',
    'Buka <b>Laporan saya</b> dan coba <b>Cetak / Simpan PDF</b>.',
    'Coba juga di HP: apakah isian mudah dipencet dan dibaca?',
]))
c.append(Spacer(1, 6))
c.append(gambar('saya', 'Halaman Saya: ringkasan untuk atlet.', 92 * mm))
c.append(gambar('readiness', 'Isian kesiapan pagi.', 92 * mm))
c.append(gambar('latihan-atlet', 'Latihan: kehadiran dan RPE milik atlet sendiri.', 92 * mm))
c.append(gambar('atlet-hasil', 'Hasil tes: rata-rata terhadap target, per komponen, dan per item.', 120 * mm))

# ---------- Pelatih fisik ----------
c.append(PageBreak())
c.append(Paragraph('Pelatih fisik', s_judul))
c.append(Paragraph('Pelatih fisik melihat semua layar dan menjadi pengisi data latihan dan tes.', s_sub))
c.append(Paragraph('Yang perlu dicoba', s_h2))
c.append(langkah([
    '<b>Hari ini</b>: siapa yang sudah mengisi, siapa merah atau kuning, dan beban 7 hari yang jauh dari rata-rata.',
    '<b>Ringkasan</b>: tabel semua atlet. Coba tombol "Perlu dikejar" dan urutkan kolom.',
    '<b>Atlet</b>: buka satu atlet, lalu pindah antar-tab (kesiapan, beban, tes, tubuh).',
    '<b>Latihan</b>: buat sesi latihan baru, isi kehadiran dan RPE.',
    '<b>Tes</b>: buka sesi tes, isi hasil per atlet, lalu tandai sesi selesai.',
    '<b>Biomotor</b> dan <b>Kekuatan</b>: baca hasil tes terhadap target. Di Kekuatan, coba atur target kg.',
    '<b>Arah pemulihan</b>: lihat kotak arah di kartu "Perlu dilihat" dan di profil atlet. Apakah sarannya sesuai pengalaman Bapak/Ibu?',
    '<b>Laporan</b>: buka laporan per atlet (tombol Laporan di profil) dan laporan tim (menu Laporan). Pindah antara <b>Kondisi fisik</b> dan <b>Kesiapan harian</b>, lalu coba cetak dan unduh Excel.',
]))
c.append(Spacer(1, 6))
for nama, ket in [
    ('hari-ini', 'Hari ini: layar pertama setiap pagi.'),
    ('ringkasan-tim', 'Ringkasan tim: semua atlet dalam satu tabel.'),
    ('atlet', 'Daftar atlet.'),
    ('atlet-detail', 'Profil satu atlet, dipisah per kategori.'),
    ('latihan', 'Daftar sesi latihan.'),
    ('tes', 'Daftar sesi tes.'),
    ('tes-sesi', 'Satu sesi tes: tab Antropometri dan Hasil tes fisik dipisah.'),
    ('arah-pelatih', 'Kartu Perlu dilihat dengan arah pemulihan.'),
    ('biomotor', 'Biomotor: hasil tes tim dibanding target.'),
    ('kekuatan', 'Kekuatan: 1RM dan persen dari target, dengan warna ambang.'),
]:
    c.append(gambar(nama, ket, 92 * mm))

# ---------- Pelatih teknik ----------
c.append(PageBreak())
c.append(Paragraph('Pelatih teknik', s_judul))
c.append(Paragraph('Pelatih teknik memantau atlet dan membaca riwayat latihan dan tes, tanpa mengisi data.', s_sub))
c.append(Paragraph('Yang perlu dicoba', s_h2))
c.append(langkah([
    'Buka <b>Hari ini</b> dan <b>Ringkasan</b>: apakah informasinya cukup untuk menyusun latihan teknik?',
    'Buka <b>Latihan</b> dan <b>Tes</b> di bagian Riwayat.',
    'Catat bila ada informasi yang Anda butuhkan tetapi belum ada.',
]))
c.append(Spacer(1, 6))
c.append(gambar('teknik-beranda', 'Tampilan pelatih teknik: menu Riwayat menggantikan Input data.', 92 * mm))
c.append(gambar('teknik-latihan', 'Riwayat latihan untuk pelatih teknik.', 92 * mm))

# ---------- Penutup ----------
c.append(PageBreak())
c.append(Paragraph('Setelah uji coba', s_judul))
c.append(Paragraph('Yang dilakukan sebelum PeakLab dipakai dengan data atlet sungguhan.', s_sub))
c.append(langkah([
    'Masukan dari pelatih dikumpulkan lalu diperbaiki.',
    'Ambang warna ditetapkan untuk data asli.',
    'Data contoh dikosongkan, lalu akun atlet dan pelatih yang sebenarnya dibuat.',
    'Laporan hasil tes disambungkan ke Google Sheets tim.',
    'Label "demo" dan "uji coba" dihapus.',
]))
c.append(Spacer(1, 14))
c.append(kotak('Daftar periksa untuk penguji', [
    butir('Saya bisa masuk dan mengganti sandi.'),
    butir('Saya mencoba semua langkah untuk peran saya.'),
    butir('Saya mencoba di HP.'),
    butir('Saya sudah mengirim masukan.'),
]))

doc.build(c)
print('ok', OUT)
