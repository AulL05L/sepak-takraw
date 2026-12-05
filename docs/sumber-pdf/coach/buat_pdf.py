"""PDF "Mengenal PeakLab" untuk para pelatih: penjelasan setiap tampilan, bahasa sehari-hari yang sopan."""
import os, sys
from reportlab.lib.pagesizes import A4
from reportlab.lib.units import mm
from reportlab.lib import colors
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import (BaseDocTemplate, PageTemplate, Frame, Paragraph, Spacer, Image,
                                PageBreak, Table, TableStyle, KeepTogether, NextPageTemplate, CondPageBreak)

DIR = os.path.dirname(os.path.abspath(__file__))
ASET = os.path.join(DIR, 'aset')
OUT = sys.argv[1]

pdfmetrics.registerFont(TTFont('Segoe', r'C:\Windows\Fonts\segoeui.ttf'))
pdfmetrics.registerFont(TTFont('SegoeB', r'C:\Windows\Fonts\segoeuib.ttf'))
pdfmetrics.registerFont(TTFont('SegoeI', r'C:\Windows\Fonts\segoeuii.ttf'))
pdfmetrics.registerFont(TTFont('SegoeBl', r'C:\Windows\Fonts\seguibl.ttf'))
pdfmetrics.registerFontFamily('Segoe', normal='Segoe', bold='SegoeB', italic='SegoeI', boldItalic='SegoeB')

ORANYE = colors.HexColor('#e65100')
ORANYE_TERANG = colors.HexColor('#fff1e6')
COKLAT = colors.HexColor('#2a1a0c')
TEKS = colors.HexColor('#1f1a16')
REDUP = colors.HexColor('#6b5f55')
GARIS = colors.HexColor('#e7ddd3')
MERAH = colors.HexColor('#d93025')
KUNING = colors.HexColor('#e0a800')
HIJAU = colors.HexColor('#1e9e5a')

W, H = A4
M = 18 * mm
LEBAR = W - 2 * M

s_judul = ParagraphStyle('judul', fontName='SegoeBl', fontSize=21, leading=26, textColor=TEKS, spaceAfter=4)
s_bagian = ParagraphStyle('bagian', fontName='SegoeB', fontSize=10, leading=13, textColor=ORANYE, spaceAfter=2)
s_sub = ParagraphStyle('sub', fontName='Segoe', fontSize=11, leading=16.5, textColor=REDUP, spaceAfter=10)
s_h2 = ParagraphStyle('h2', fontName='SegoeB', fontSize=12.5, leading=17, textColor=TEKS, spaceBefore=8, spaceAfter=4)
s_isi = ParagraphStyle('isi', fontName='Segoe', fontSize=10.3, leading=15.5, textColor=TEKS, spaceAfter=6)
s_butir = ParagraphStyle('butir', parent=s_isi, leftIndent=12, bulletIndent=0, spaceAfter=3)
s_kecil = ParagraphStyle('kecil', fontName='SegoeI', fontSize=8.5, leading=12, textColor=REDUP)
s_label = ParagraphStyle('label', fontName='SegoeB', fontSize=9.5, leading=13, textColor=ORANYE, spaceAfter=3)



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
    c.setFont('Segoe', 8)
    c.setFillColor(REDUP)
    c.drawString(M, 10 * mm, 'Mengenal PeakLab · PPLM DKI Jakarta · versi DEMO, data contoh')
    c.drawRightString(W - M, 10 * mm, str(doc.page))
    c.restoreState()


def sampul(c, doc):
    c.saveState()
    c.setFillColor(COKLAT)
    c.rect(0, 0, W, H, stroke=0, fill=1)
    c.setFillColor(ORANYE)
    c.rect(W * 0.62, 0, W * 0.38, H, stroke=0, fill=1)
    for i in range(8):
        for j in range(5):
            c.circle(M + i * 5 * mm, H - M - j * 5 * mm, 0.8 * mm, stroke=0, fill=1)
    cincin_sampul(c, W * 0.62, H * 0.72, 34 * mm)
    c.setFillColor(colors.black)
    c.roundRect(M, H * 0.47, 14 * mm, 14 * mm, 3 * mm, stroke=0, fill=1)
    c.setFillColor(ORANYE)
    c.setFont('SegoeBl', 18)
    c.drawCentredString(M + 7 * mm, H * 0.47 + 4 * mm, 'Λ')
    c.setFillColor(colors.HexColor('#f6efe7'))
    c.setFont('SegoeBl', 14)
    c.drawString(M + 18 * mm, H * 0.47 + 8 * mm, 'PEAKLAB')
    c.setFont('Segoe', 9.5)
    c.drawString(M + 18 * mm, H * 0.47 + 3 * mm, 'Pemantauan atlet')

    c.setFont('SegoeBl', 34)
    c.drawString(M, H * 0.38, 'Mengenal')
    c.drawString(M, H * 0.38 - 13 * mm, 'PeakLab')
    c.setFont('Segoe', 12)
    c.setFillColor(colors.HexColor('#d9cbbd'))
    c.drawString(M, H * 0.38 - 24 * mm, 'Gambaran setiap tampilan untuk para pelatih')
    c.drawString(M, H * 0.38 - 30 * mm, 'PPLM DKI Jakarta · Desember 2026')

    c.setFillColor(ORANYE)
    c.roundRect(M, H * 0.38 - 45 * mm, 64 * mm, 9 * mm, 4.5 * mm, stroke=0, fill=1)
    c.setFillColor(colors.black)
    c.setFont('SegoeB', 10)
    c.drawString(M + 5 * mm, H * 0.38 - 42 * mm, 'VERSI DEMO · data contoh')

    c.setFillColor(colors.HexColor('#d9cbbd'))
    c.setFont('Segoe', 9)
    c.drawString(M, 16 * mm, 'Seluruh kode atlet dan angka di dokumen ini adalah data contoh, bukan data atlet sungguhan.')
    c.restoreState()


def gambar(nama, keterangan, tinggi_maks=135 * mm, lebar=LEBAR):
    path = os.path.join(ASET, nama + '.png')
    img = Image(path)
    rasio = img.imageHeight / img.imageWidth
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
    return KeepTogether([bingkai, Spacer(1, 3), Paragraph(keterangan, s_kecil), Spacer(1, 8)])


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


def layar(bagian, judul, kegunaan, poin, nama_gambar, keterangan, tinggi=135 * mm, catatan=None):
    """Satu tampilan: judul, kegunaan, gambar, lalu yang bisa dilihat atau dilakukan."""
    isi = [Paragraph(bagian, s_bagian), Paragraph(judul, s_judul), Paragraph(kegunaan, s_sub)]
    isi.append(gambar(nama_gambar, keterangan, tinggi))
    isi.append(Paragraph('Yang bisa dilihat dan dilakukan', s_h2))
    isi += [butir(p) for p in poin]
    if catatan:
        isi += [Spacer(1, 6), kotak('Catatan', [Paragraph(catatan, ParagraphStyle('c', parent=s_isi, spaceAfter=0))])]
    return isi + [PageBreak()]


doc = BaseDocTemplate(OUT, pagesize=A4, leftMargin=M, rightMargin=M, topMargin=15 * mm, bottomMargin=18 * mm,
                      title='Mengenal PeakLab · gambaran tampilan untuk pelatih', author='PeakLab')
doc.addPageTemplates([
    PageTemplate(id='sampul', frames=[Frame(0, 0, W, H)], onPage=sampul),
    PageTemplate(id='isi', frames=[Frame(M, 18 * mm, LEBAR, H - 33 * mm)], onPage=kepala_kaki),
])

c = [NextPageTemplate('isi'), PageBreak()]

# ---------- Pengantar ----------
c.append(Paragraph('Pengantar', s_judul))
c += [
    Paragraph('Yth. Bapak/Ibu Pelatih PPLM DKI Jakarta,', s_isi),
    Paragraph('Dokumen ini memperkenalkan <b>PeakLab</b>, aplikasi yang kami siapkan untuk membantu tim memantau '
              'kondisi atlet dari hari ke hari. Di dalamnya ada gambaran setiap tampilan beserta penjelasan singkat: '
              'apa gunanya, apa saja yang bisa dilihat, dan apa yang bisa dilakukan di sana.', s_isi),
    Paragraph('Saat ini PeakLab masih dalam <b>tahap uji coba</b>. Semua angka dan kode atlet yang terlihat di dokumen ini '
              'adalah data contoh. Kami sangat berharap Bapak/Ibu berkenan mencoba dan memberi masukan, supaya '
              'PeakLab benar-benar sesuai dengan cara kerja tim sebelum dipakai dengan data atlet yang sebenarnya.', s_isi),
    Spacer(1, 6),
]
c.append(Paragraph('PeakLab dalam satu kalimat', s_h2))
c.append(kotak('Ringkasnya', [Paragraph(
    'Atlet mengisi kondisinya setiap pagi lewat HP. Pelatih langsung tahu siapa yang siap, siapa yang perlu dicek, '
    'seberapa berat latihan minggu ini, dan bagaimana perkembangan hasil tes setiap atlet.',
    ParagraphStyle('r', parent=s_isi, fontSize=11.5, leading=17, spaceAfter=0))]))
c.append(Spacer(1, 10))

c.append(Paragraph('Siapa yang memakai', s_h2))
peran = [['Pengguna', 'Tugas di PeakLab'],
         ['Atlet', 'Mengisi kondisi setiap pagi, mengisi tingkat berat latihan setelah latihan, dan melihat datanya sendiri.'],
         ['Pelatih fisik', 'Memantau semua atlet, mencatat sesi latihan dan sesi tes, serta mengatur data atlet.'],
         ['Pelatih teknik', 'Ikut memantau kondisi atlet dan membaca riwayat latihan serta hasil tes, tanpa mengubah data.']]
t = Table([[Paragraph(x, ParagraphStyle('sel', parent=s_isi, fontName='SegoeB' if i == 0 or j == 0 else 'Segoe', spaceAfter=0))
            for j, x in enumerate(r)] for i, r in enumerate(peran)], colWidths=[32 * mm, LEBAR - 32 * mm])
t.setStyle(TableStyle([('BACKGROUND', (0, 0), (-1, 0), ORANYE_TERANG), ('LINEBELOW', (0, 0), (-1, -1), 0.5, GARIS),
                       ('VALIGN', (0, 0), (-1, -1), 'TOP'), ('TOPPADDING', (0, 0), (-1, -1), 5), ('BOTTOMPADDING', (0, 0), (-1, -1), 5)]))
c.append(t)
c.append(Spacer(1, 10))

c.append(Paragraph('Alur sehari-hari', s_h2))
alur = [('Pagi, sebelum latihan', 'Atlet mengisi tujuh pertanyaan singkat tentang kondisinya (tidur, pegal, lelah, dan lainnya). Kira-kira satu menit.'),
        ('Pelatih membuka layar "Hari ini"', 'Status setiap atlet langsung muncul dalam warna merah, kuning, atau hijau.'),
        ('Setelah latihan', 'Pelatih mencatat sesi latihan, lalu atlet mengisi seberapa berat latihan itu terasa.'),
        ('Saat ada tes fisik', 'Hasil tes dicatat per atlet, lalu dibandingkan dengan tes sebelumnya dan dengan target.')]
for i, (a, b) in enumerate(alur, 1):
    c.append(Table([[Paragraph(f'<b>{i}</b>', ParagraphStyle('n', parent=s_isi, textColor=ORANYE, fontName='SegoeBl', fontSize=14)),
                     Paragraph(f'<b>{a}</b><br/>{b}', ParagraphStyle('a', parent=s_isi, spaceAfter=0))]],
                   colWidths=[10 * mm, LEBAR - 10 * mm],
                   style=[('VALIGN', (0, 0), (-1, -1), 'TOP'), ('LEFTPADDING', (0, 0), (-1, -1), 0), ('BOTTOMPADDING', (0, 0), (-1, -1), 6)]))
c.append(PageBreak())

# ---------- Arti warna dan istilah ----------
c.append(Paragraph('Arti warna dan beberapa istilah', s_judul))
c.append(Paragraph('Warna dipakai di banyak tampilan. Artinya selalu sama, jadi cukup dipahami sekali.', s_sub))
warna = [(MERAH, 'Merah', 'Kondisi atlet jauh di bawah kebiasaannya. Sebaiknya dicek pelatih sebelum latihan.'),
         (KUNING, 'Kuning', 'Kondisi sedikit menurun. Cukup dipantau.'),
         (HIJAU, 'Hijau', 'Kondisi normal, sesuai kebiasaan atlet.'),
         (colors.HexColor('#9a8d80'), 'Belum ada data awal', 'Atlet baru. PeakLab perlu beberapa hari isian dulu untuk mengenal kebiasaannya, jadi belum diberi warna.'),
         (colors.HexColor('#cfc4b8'), 'Belum mengisi', 'Atlet belum mengisi kondisi hari ini. Pelatih bisa mengingatkannya.')]
baris = []
for wr, nama, arti in warna:
    pil = Table([[Paragraph(nama, ParagraphStyle('p', parent=s_isi, fontName='SegoeB', textColor=colors.white, spaceAfter=0, alignment=1))]],
                colWidths=[40 * mm], style=[('BACKGROUND', (0, 0), (-1, -1), wr), ('TOPPADDING', (0, 0), (-1, -1), 3), ('BOTTOMPADDING', (0, 0), (-1, -1), 4)])
    baris.append([pil, Paragraph(arti, ParagraphStyle('x', parent=s_isi, spaceAfter=0))])
t = Table(baris, colWidths=[46 * mm, LEBAR - 46 * mm])
t.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'MIDDLE'), ('BOTTOMPADDING', (0, 0), (-1, -1), 7), ('LEFTPADDING', (0, 0), (-1, -1), 0)]))
c.append(t)
c.append(Spacer(1, 4))
c.append(Paragraph('Status ini dibandingkan dengan <b>kebiasaan atlet itu sendiri</b>, bukan dengan atlet lain. '
                   'Atlet yang biasanya tidur kurang nyenyak tidak otomatis berwarna merah; yang diperhatikan adalah perubahan dari kebiasaannya.', s_isi))
c.append(Paragraph('Untuk hasil tes, warna yang sama dipakai terhadap target: <b>hijau</b> berarti sudah 90% dari target atau lebih, '
                   '<b>kuning</b> 75 sampai 90%, dan <b>merah</b> di bawah 75%.', s_isi))
c.append(kotak('Batas warna masih sementara', [Paragraph(
    'Batas warna yang dipakai sekarang adalah angka awal untuk uji coba. Batas ini akan disesuaikan sebelum PeakLab dipakai dengan data sebenarnya.',
    ParagraphStyle('k', parent=s_isi, spaceAfter=0))]))
c.append(Spacer(1, 10))

c.append(Paragraph('Beberapa istilah', s_h2))
istilah = [('Kesiapan', 'Kondisi atlet pagi itu, dari isian tujuh pertanyaan. Nilainya 1 sampai 5; makin tinggi makin baik.'),
           ('RPE', 'Seberapa berat latihan terasa menurut atlet sendiri, dari 1 (sangat ringan) sampai 10 (sangat berat).'),
           ('Beban latihan', 'Lama latihan (menit) dikali RPE. Satuannya AU. Makin besar angkanya, makin berat latihannya.'),
           ('Beban 7 hari', 'Jumlah beban latihan seorang atlet dalam tujuh hari terakhir.'),
           ('1RM', 'Beban terberat yang bisa diangkat satu kali, dipakai untuk mengukur kekuatan.'),
           ('Target', 'Angka acuan untuk tiap item tes. Hasil atlet ditampilkan sebagai persen dari target ini.'),
           ('Arah pemulihan', 'Saran otomatis setelah atlet mengisi kesiapan: lanjut sesuai program, kurangi beban, atau pemulihan dulu, beserta alasannya.'),
           ('Tombol (i)', 'Tanda kecil di samping judul. Klik untuk membaca penjelasan; klik lagi untuk menutup.')]
t = Table([[Paragraph(f'<b>{a}</b>', ParagraphStyle('i1', parent=s_isi, spaceAfter=0)), Paragraph(b, ParagraphStyle('i2', parent=s_isi, spaceAfter=0))]
           for a, b in istilah], colWidths=[32 * mm, LEBAR - 32 * mm])
t.setStyle(TableStyle([('LINEBELOW', (0, 0), (-1, -1), 0.5, GARIS), ('VALIGN', (0, 0), (-1, -1), 'TOP'),
                       ('TOPPADDING', (0, 0), (-1, -1), 4), ('BOTTOMPADDING', (0, 0), (-1, -1), 4)]))
c.append(t)
c.append(PageBreak())

# ---------- Tampilan atlet ----------
A = 'Bagian 1 · Tampilan atlet'
c += layar(A, 'Beranda atlet',
           'Halaman pertama yang dilihat atlet setelah masuk. Isinya hanya hal yang perlu ia kerjakan hari ini dan ringkasan kondisinya sendiri.',
           ['Status kesiapan hari ini dan apakah sudah diisi.',
            'Pengingat bila ada sesi latihan yang belum diisi tingkat beratnya (RPE).',
            'Rekap tujuh hari terakhir: hari mana saja yang sudah diisi dan warnanya.',
            'Jalan pintas ke profil dan hasil tes miliknya.'],
           'atlet-saya', 'Beranda atlet. Atlet hanya bisa melihat datanya sendiri.', 105 * mm)

c.append(Paragraph(A, s_bagian))
c.append(Paragraph('Mengisi kesiapan harian', s_judul))
c.append(Paragraph('Setiap pagi sebelum latihan, atlet menjawab tujuh pertanyaan singkat dengan memilih angka 1 sampai 5. '
                   'Tampilannya dibuat untuk HP supaya bisa diisi di mana saja dalam waktu sekitar satu menit.', s_sub))
img_hp = Image(os.path.join(ASET, 'hp-readiness.png'))
img_hp.drawWidth, img_hp.drawHeight = 62 * mm, 62 * mm * img_hp.imageHeight / img_hp.imageWidth
poin_hp = [Paragraph('Yang ditanyakan', s_h2)] + [butir(x) for x in [
    'Kualitas tidur semalam', 'Nyeri otot hari ini', 'Tingkat kelelahan', 'Tingkat stres', 'Semangat untuk berlatih',
    'Suasana hati', 'Nafsu makan']] + [Spacer(1, 6), Paragraph('Tambahan yang boleh dilewati', s_h2),
    butir('Denyut nadi istirahat dan lama tidur.'),
    butir('Keluhan fisik beserta catatannya. Catatan keluhan <b>hanya dibaca pelatih fisik</b>.'),
    Spacer(1, 6), Paragraph('Setelah disimpan, status atlet langsung muncul di layar pelatih.', s_isi)]
t = Table([[img_hp, poin_hp]], colWidths=[70 * mm, LEBAR - 70 * mm])
t.setStyle(TableStyle([('VALIGN', (0, 0), (-1, -1), 'TOP'), ('LEFTPADDING', (0, 0), (-1, -1), 0)]))
c.append(t)
c.append(PageBreak())

c += layar(A, 'Arah pemulihan untuk atlet',
           'Begitu formulir pagi dikirim, PeakLab langsung memberi arah pemulihan: lanjut sesuai program, kurangi beban, atau pemulihan dulu.',
           ['Saran mencakup tidur, nutrisi dan cairan, pemulihan otot, kondisi mental, pengaturan beban, dan keluhan fisik.',
            'Setiap saran disertai dasarnya, misalnya "Tidur 6 jam, kurang dari 7 jam" atau "Nadi pagi lebih tinggi dari biasanya".',
            'Tampil di Beranda dan di halaman kesiapan setelah atlet mengisi.'],
           'arah-atlet', 'Kartu arah pemulihan di Beranda atlet.', 60 * mm)

c += layar(A, 'Latihan dan RPE',
           'Daftar sesi latihan yang diikuti atlet. Setelah latihan selesai, atlet mengisi seberapa berat latihan itu terasa (RPE).',
           ['Tanggal, jenis, dan lama setiap sesi.',
            'Kehadiran atlet di setiap sesi.',
            'RPE yang sudah diisi, atau tanda <b>Isi RPE</b> bila belum.'],
           'atlet-latihan', 'Riwayat latihan milik atlet.', 120 * mm)

c += layar(A, 'Hasil tes milik atlet',
           'Hasil tes ditampilkan sebagai dasbor bergambar, bukan deretan angka, supaya atlet langsung tahu posisinya terhadap target.',
           ['<b>Cincin rata-rata</b>: persen rata-rata dari target, dengan kalimat singkat seperti "Sudah di zona hijau".',
            'Jumlah item yang sudah dekat target, perlu ditingkatkan, dan masih jauh.',
            'Berapa item yang membaik, tetap, dan menurun dibanding tes sebelumnya.',
            '<b>Batang per komponen fisik</b> dan <b>kartu tiap item</b>, lengkap dengan perubahannya dari tes sebelumnya.',
            'Atlet hanya bisa membuka hasil tesnya sendiri.'],
           'atlet-hasil', 'Dasbor hasil tes dari sisi atlet.', 150 * mm)

# ---------- Tampilan pelatih ----------
P = 'Bagian 2 · Tampilan pelatih fisik'
c += layar(P, 'Hari ini',
           'Layar utama pelatih setiap pagi. Sekali lihat, pelatih tahu berapa atlet yang sudah mengisi dan siapa yang perlu dicek sebelum latihan.',
           ['Jumlah atlet yang sudah mengisi, dan tombol untuk mengingatkan yang belum.',
            'Jumlah atlet berstatus merah, kuning, hijau, belum ada data awal, dan belum mengisi. Kotak-kotak ini bisa diklik.',
            '<b>Perlu dilihat</b>: kartu atlet merah dan kuning, lengkap dengan skor, beban latihan tujuh hari, dan keluhan bila ada.',
            '<b>Beban latihan 7 hari</b>: atlet yang bebannya jauh di atas atau di bawah rata-rata tim.'],
           'hari-ini', 'Layar Hari ini. Kartu merah dan kuning diurutkan supaya yang paling perlu perhatian ada di depan.', 140 * mm)

c += layar(P, 'Arah pemulihan untuk pelatih',
           'Setiap atlet yang perlu dilihat membawa arah pemulihannya, jadi pelatih langsung tahu tindakan apa yang disarankan.',
           ['Kartu "Perlu dilihat" menampilkan arah dan dua saran teratas.',
            'Arah dihitung dari isian pagi, nadi istirahat dibanding kebiasaan atlet, kelelahan, dan beban latihan (ACWR, monotony, beban tujuh hari).',
            'Pelatih teknik melihat arah tanpa saran yang berasal dari keluhan pribadi atlet.'],
           'arah-pelatih', 'Kartu Perlu dilihat beserta arah pemulihannya.', 150 * mm)

c += layar(P, 'Arah pemulihan di profil atlet',
           'Di tab Ringkasan profil, arah pemulihan tampil lengkap beserta riwayat tujuh hari, supaya pola pemulihan atlet terlihat.',
           ['Arah hari ini dan setiap saran beserta dasarnya.',
            'Riwayat arah tujuh hari terakhir dalam satu baris berwarna.'],
           'arah-profil', 'Tab Ringkasan di profil atlet.', 120 * mm)

c += layar(P, 'Ringkasan tim',
           'Seluruh atlet dalam satu tabel, untuk melihat hasil tes tim secara menyeluruh dan menemukan siapa yang perlu dikejar.',
           ['Rata-rata tim terhadap target dan perubahannya dari tes sebelumnya.',
            'Jumlah atlet yang sudah mencapai target.',
            'Daftar atlet yang paling banyak item tesnya di bawah target.',
            'Tabel hasil setiap atlet per item tes, berwarna sesuai persen target. Bisa disaring per posisi dan putra/putri, '
            'dan bisa diurutkan.',
            'Tombol <b>Perlu dikejar</b> untuk menampilkan hanya atlet yang masih jauh dari target.'],
           'ringkasan-tim', 'Ringkasan tim. Warna sel menunjukkan seberapa dekat hasil atlet dengan target.', 135 * mm)

c += layar(P, 'Daftar atlet',
           'Data dasar semua atlet: kode, jenis kelamin, posisi, usia, dan tinggi badan. Dari sini pelatih fisik juga membuat akun atlet.',
           ['Pencarian dan saringan per posisi, putra/putri, dan status aktif.',
            'Tombol untuk menambah atlet baru dan membuatkan akunnya.',
            'Klik kode atlet untuk membuka profil lengkapnya.'],
           'atlet-daftar', 'Daftar atlet. Pada data contoh ini baru kode atlet yang terisi.', 125 * mm,
           catatan='Kode atlet (A01, A02, dan seterusnya) adalah identitas tetap tiap atlet di PeakLab. Nama lengkap boleh diisi pelatih fisik dan akan tampil di layar menggantikan kode; bila dikosongkan, layar tetap memakai kode.')

c += layar(P, 'Profil atlet',
           'Semua informasi tentang satu atlet, dikelompokkan dalam beberapa tab supaya tidak menumpuk: Ringkasan, Kesiapan, '
           'Beban latihan, Hasil tes, Tubuh, dan Data atlet.',
           ['<b>Ringkasan</b>: kondisi hari ini, beban tujuh hari, hasil tes terakhir, dan keseimbangan kanan-kiri.',
            'Setiap kartu punya tautan <b>tindak lanjut</b>, misalnya "Lihat 14 hari", "Lihat rincian beban", atau "Isi / ubah hasil tes".',
            '<b>Kesiapan</b>: grafik 14 hari terakhir beserta skor dan keluhan setiap hari (tampilan di halaman berikutnya).',
            'Tombol di kanan atas untuk mengisikan kesiapan atas nama atlet atau mengubah datanya.'],
           'atlet-detail', 'Profil atlet, tab Ringkasan.', 115 * mm)

c.append(Paragraph(P, s_bagian))
c.append(Paragraph('Profil atlet: tab Kesiapan', s_judul))
c.append(Paragraph('Grafik batang menunjukkan kondisi atlet selama 14 hari. Warna batang mengikuti statusnya, jadi pola penurunan mudah terlihat. '
                   'Di bawahnya ada rincian per hari, termasuk keluhan yang dilaporkan atlet.', s_sub))
c.append(gambar('atlet-detail-kesiapan', 'Profil atlet, tab Kesiapan.', 165 * mm))
c.append(PageBreak())

c += layar(P, 'Kuesioner',
           'Tempat mengatur pertanyaan kesiapan yang diisi atlet setiap pagi. Pelatih fisik bisa membuat versi baru bila pertanyaannya ingin diubah.',
           ['Daftar kuesioner beserta statusnya: draf, aktif, terkunci, atau arsip.',
            'Hanya satu kuesioner yang aktif pada satu waktu.',
            'Penjelasan cara menghitung skor dan batas warna, bisa dibuka lewat tombol kecil di bawah daftar.'],
           'kuesioner', 'Layar Kuesioner.', 95 * mm,
           catatan='Kuesioner yang sedang aktif tidak diubah langsung. Bila pertanyaannya ingin diganti, dibuat versi baru, supaya data lama tetap bisa dibandingkan dengan benar.')

c += layar(P, 'Latihan',
           'Catatan semua sesi latihan tim. Pelatih fisik mencatat sesi di sini, lalu PeakLab menghitung beban latihan setiap atlet secara otomatis.',
           ['Ringkasan: total menit latihan minggu lalu, persen kehadiran tujuh hari, dan sesi terakhir.',
            'Daftar sesi dengan tanggal, jenis, lama, jumlah yang hadir, dan rata-rata RPE.',
            'Saringan per jenis sesi dan periode.',
            'Tombol <b>Catat sesi</b> untuk menambah sesi baru.'],
           'latihan', 'Daftar sesi latihan.', 125 * mm)

c += layar(P, 'Rincian satu sesi latihan',
           'Isi lengkap satu sesi: siapa yang hadir, RPE masing-masing atlet, dan beban latihan yang dihasilkan.',
           ['Jumlah yang hadir, total beban sesi, dan rata-rata RPE.',
            'Sebaran RPE: berapa atlet yang merasa ringan, sedang, atau berat.',
            'Perbandingan beban sesi ini dengan beberapa sesi sebelumnya.',
            'Tabel per atlet: kehadiran, RPE, dan beban.'],
           'latihan-sesi', 'Rincian satu sesi latihan.', 130 * mm)

c += layar(P, 'Tes',
           'Daftar semua sesi tes fisik. Dari sini pelatih membuat sesi tes baru dan mengecek kelengkapan datanya.',
           ['Tes terakhir, kelengkapan data tes itu, dan perkiraan tanggal tes berikutnya.',
            'Setiap sesi menunjukkan berapa atlet yang sudah lengkap pengukuran tubuh dan tes fisiknya.',
            'Tanda kuning bila masih ada atlet yang datanya belum lengkap.',
            'Di dalam satu sesi tes, Antropometri dan Hasil tes fisik dipisah jadi dua tab supaya halamannya tidak memanjang.'],
           'tes', 'Daftar sesi tes.', 105 * mm)

c += layar(P, 'Mengisi hasil tes per atlet',
           'Hasil tes satu atlet diisi dalam satu halaman. Angka yang perlu dihitung (misalnya dari beberapa percobaan) dihitung otomatis oleh PeakLab.',
           ['Kotak isian untuk setiap item tes, dikelompokkan per komponen fisik.',
            'Hasil akhir yang dihitung otomatis ditampilkan di bawah setiap isian.',
            'Tombol simpan selalu terlihat, juga saat halaman digulir.'],
           'tes-isi', 'Halaman isian hasil tes untuk satu atlet.', 135 * mm,
           catatan='Setelah semua atlet selesai dites, sesi tes bisa ditandai selesai. Laporan otomatis ke Google Sheets tim sedang disiapkan.')

c += layar(P, 'Biomotor',
           'Gambaran kondisi fisik tim berdasarkan hasil tes, dibandingkan dengan tes sebelumnya atau tes pertama.',
           ['Jumlah item tes yang membaik, stabil, dan menurun.',
            'Saringan per komponen: kelentukan, keseimbangan, power, kecepatan, kelincahan, daya tahan otot, dan lainnya.',
            'Untuk setiap item: rata-rata tim, grafik perkembangan, dan besarnya perubahan.',
            'Bisa disaring per posisi dan putra/putri.'],
           'biomotor', 'Layar Biomotor.', 140 * mm)

c += layar(P, 'Kekuatan',
           'Kekuatan setiap atlet per gerakan angkat beban, dalam kilogram, beserta perbandingannya dengan target dari pelatih.',
           ['<b>Sorotan per gerakan</b>: atlet terkuat dan rata-rata tim untuk tiap gerakan.',
            '<b>Tabel 1RM</b>: beban terberat setiap atlet per gerakan. Makin pekat warnanya, makin berat bebannya.',
            'Target kilogram dari pelatih bisa diatur, lalu hasil atlet ditampilkan sebagai persen dari target.'],
           'kekuatan', 'Layar Kekuatan, tampilan 1RM.', 135 * mm)

c += layar(P, 'Kekuatan: kalkulator beban',
           'Membantu pelatih menentukan beban latihan setiap atlet. Pilih gerakan, lalu PeakLab menghitung beban untuk zona berat, sedang, dan ringan.',
           ['Beban dihitung dari 1RM masing-masing atlet.',
            'Pilihan pembulatan (misalnya ke 2,5 kg atau 5 kg) supaya sesuai dengan piringan beban yang tersedia.',
            'Hasilnya bisa langsung dipakai sebagai acuan program latihan.'],
           'kekuatan-kalkulator', 'Kalkulator beban di layar Kekuatan.', 135 * mm)

# ---------- Laporan ----------
L = 'Bagian 3 · Laporan'
c.append(Paragraph(L, s_bagian))
c.append(Paragraph('Laporan per atlet', s_judul))
c.append(Paragraph('Profil kondisi fisik satu atlet dalam dua halaman A4, siap dicetak atau disimpan sebagai PDF. '
                   'Dibuka dari tombol <b>Laporan</b> di profil atlet; atlet membukanya lewat menu <b>Laporan saya</b>.', s_sub))
hal = []
for n in ['laporan-atlet-1', 'laporan-atlet-2']:
    im = Image(os.path.join(ASET, n + '.png'))
    im.drawWidth, im.drawHeight = 84 * mm, 84 * mm * im.imageHeight / im.imageWidth
    hal.append(im)
c.append(Table([hal], colWidths=[LEBAR / 2, LEBAR / 2], style=[('ALIGN', (0, 0), (-1, -1), 'CENTER'), ('BOX', (0, 0), (0, 0), 0.6, GARIS), ('BOX', (1, 0), (1, 0), 0.6, GARIS)]))
c.append(Spacer(1, 6))
for x in ['Skor total dan peringkat di skuad, data fisik dan grafik berat badan.',
          'Tabel item tes per komponen dengan batang capaian, radar performa, dan kekuatan 1RM terhadap target.',
          'Tes turunan RAST dan VO2max, lalu ringkasan singkat.']:
    c.append(butir(x))
c.append(PageBreak())

c.append(Paragraph(L, s_bagian))
c.append(Paragraph('Laporan kesiapan harian', s_judul))
c.append(Paragraph('Laporan terpisah untuk pemantauan harian. Tombol <b>Kondisi fisik | Kesiapan harian</b> di bagian atas laporan dipakai untuk berpindah.', s_sub))
hal = []
for n in ['laporan-kesiapan-1', 'laporan-kesiapan-tim-1']:
    im = Image(os.path.join(ASET, n + '.png'))
    im.drawWidth, im.drawHeight = 84 * mm, 84 * mm * im.imageHeight / im.imageWidth
    hal.append(im)
c.append(Table([hal], colWidths=[LEBAR / 2, LEBAR / 2], style=[('ALIGN', (0, 0), (-1, -1), 'CENTER'), ('BOX', (0, 0), (0, 0), 0.6, GARIS), ('BOX', (1, 0), (1, 0), 0.6, GARIS)]))
c.append(Spacer(1, 4))
c.append(Paragraph('Kiri: per atlet. Kanan: seluruh tim.', ParagraphStyle('kk', parent=s_kecil, alignment=1)))
c.append(Spacer(1, 6))
for x in ['<b>Per atlet</b>: arah pemulihan beserta sarannya, kesiapan 14 hari, denyut nadi istirahat dibanding kebiasaan atlet, lama tidur, beban latihan dan RPE, serta riwayat keluhan fisik.',
          '<b>Seluruh tim</b>: peta warna kesiapan 14 hari semua atlet, kepatuhan mengisi, beban dan RPE 7 hari, jumlah keluhan, serta arah pemulihan hari ini.',
          'Catatan keluhan hanya tampil untuk pelatih fisik dan atlet yang bersangkutan.']:
    c.append(butir(x))
c.append(PageBreak())

c.append(Paragraph(L, s_bagian))
c.append(Paragraph('Laporan tim tes fisik dan Excel audit', s_judul))
c.append(Paragraph('Menu <b>Laporan</b> di bagian Analisis membuka laporan seluruh skuad, juga siap cetak.', s_sub))
c.append(gambar('laporan-tim-1', 'Laporan tim, halaman pertama.', 150 * mm))
for x in ['Biomotor semua atlet sebagai peta warna persen target, 1RM semua atlet, dan IMT. Kesiapan harian ada di laporannya sendiri.',
          'Penjelasan cara membaca ada di tombol (i) di bagian atas layar dan tidak ikut tercetak.',
          '<b>Unduh Excel</b> menghasilkan workbook dengan format yang sama seperti Excel pelatih (lembar BMI &amp; Biomotor dan 1 RM). '
          'Angka turunannya berupa rumus Excel, sehingga pelatih bisa mengaudit hasil sistem langsung di Excel.']:
    c.append(butir(x))
c.append(PageBreak())

# ---------- Pelatih teknik ----------
c += layar('Bagian 4 · Tampilan pelatih teknik', 'Tampilan pelatih teknik',
           'Pelatih teknik melihat kondisi atlet setiap hari dan membaca riwayat latihan serta hasil tes, tanpa mengubah data. '
           'Karena itu menunya berjudul <b>Riwayat</b>, bukan <b>Input data</b>.',
           ['Layar Hari ini, Ringkasan, dan profil atlet yang sama dengan pelatih fisik.',
            'Riwayat latihan dan tes, hanya untuk dibaca. Hasil tes atlet tampil sebagai dasbor bergambar yang sama dengan atlet.',
            'Status kesiapan ditampilkan <b>tanpa catatan keluhan pribadi</b> atlet; catatan itu hanya untuk pelatih fisik.'],
           'teknik', 'Tampilan pelatih teknik. Perhatikan menu Riwayat di sebelah kiri.', 120 * mm)

# ---------- Penutup ----------
c.append(Paragraph('Bisa dibuka di HP', s_judul))
c.append(Paragraph('Semua tampilan menyesuaikan ukuran layar. Pelatih bisa memantau dari HP, dan atlet bisa mengisi kesiapan dari HP masing-masing.', s_sub))
hp = []
for n in ['hp-readiness', 'hp-hari-ini']:
    im = Image(os.path.join(ASET, n + '.png'))
    im.drawWidth, im.drawHeight = 62 * mm, 62 * mm * im.imageHeight / im.imageWidth
    hp.append(im)
c.append(Table([hp], colWidths=[LEBAR / 2, LEBAR / 2], style=[('ALIGN', (0, 0), (-1, -1), 'CENTER')]))
c.append(Spacer(1, 4))
c.append(Paragraph('Kiri: isian kesiapan atlet. Kanan: layar Hari ini untuk pelatih.', ParagraphStyle('k2', parent=s_kecil, alignment=1)))
c.append(PageBreak())

c.append(Paragraph('Menjaga data atlet', s_judul))
c.append(Paragraph('Data kondisi atlet bersifat pribadi. Karena itu PeakLab dibuat dengan beberapa batasan:', s_sub))
for x in ['Nama atlet hanya terlihat oleh pelatih dan atlet yang bersangkutan.',
          'Atlet hanya bisa melihat datanya sendiri.',
          'Catatan keluhan fisik hanya bisa dibaca pelatih fisik.',
          'Akun dibuat oleh pelatih fisik; tidak ada pendaftaran bebas.']:
    c.append(butir(x))
c.append(Spacer(1, 14))
c.append(Paragraph('Langkah berikutnya', s_h2))
for x in ['Bapak/Ibu mencoba PeakLab dengan akun uji coba yang kami berikan.',
          'Masukan dikumpulkan, lalu tampilan dan batas warna disesuaikan.',
          'Data contoh dihapus, dan akun atlet serta pelatih yang sebenarnya dibuat.',
          'PeakLab mulai dipakai dengan data atlet sungguhan.']:
    c.append(butir(x))
c.append(Spacer(1, 14))
c.append(kotak('Masukan dan pertanyaan', [
    Paragraph('Kami senang menerima masukan apa pun, sekecil apa pun. Masukan dapat disampaikan kepada:', s_isi),
    Paragraph('Nama: ______________________________', s_isi),
    Paragraph('Kontak: ______________________________', ParagraphStyle('t', parent=s_isi, spaceAfter=0)),
]))
c.append(Spacer(1, 16))
c.append(Paragraph('Terima kasih atas waktu dan perhatian Bapak/Ibu.', s_isi))

doc.build(c)
print('ok', OUT)
