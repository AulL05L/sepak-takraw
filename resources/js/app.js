/**
 * Konfirmasi untuk aksi yang tidak bisa dibatalkan.
 *
 * Ditulis sebagai listener di berkas terpisah, bukan atribut onsubmit di HTML,
 * karena Content-Security-Policy aplikasi memakai script-src 'self' dan
 * memblokir seluruh handler inline. Dengan onsubmit inline, dialognya tidak
 * pernah muncul dan form langsung terkirim tanpa peringatan.
 *
 * Pakai: <form data-confirm="Pesan yang muncul">
 */
document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const message = form.dataset.confirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

/**
 * Pintasan "tandai sisanya hadir" di layar sesi latihan.
 *
 * Mengisi HANYA kelompok kehadiran yang belum dipilih satu pun. Kehadiran
 * sengaja tidak punya nilai bawaan — nilai bawaan membuat pelatih yang hanya
 * membetulkan durasi ikut menyimpan kehadiran yang tidak pernah diamati.
 * Tombol ini berbeda: pelatih menekannya sendiri, hasilnya langsung terlihat,
 * dan pilihan yang sudah ada tidak ditimpa.
 *
 * Di berkas terpisah, bukan atribut onclick, karena Content-Security-Policy
 * aplikasi memakai script-src 'self' dan memblokir handler inline.
 *
 * Pakai: <button type="button" data-tandai-hadir="hadir">
 */
document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-tandai-hadir]');

    if (!tombol) {
        return;
    }

    const nilai = tombol.dataset.tandaiHadir;
    const form = tombol.closest('form');

    if (!form) {
        return;
    }

    const kelompok = new Set(
        [...form.querySelectorAll('input[type="radio"][name$="[attendance]"]')].map((r) => r.name),
    );

    let terisi = 0;

    kelompok.forEach((nama) => {
        const pilihan = [...form.querySelectorAll(`input[name="${CSS.escape(nama)}"]`)];

        if (pilihan.some((r) => r.checked)) {
            return;
        }

        const target = pilihan.find((r) => r.value === nilai);

        if (target) {
            target.checked = true;
            terisi += 1;
        }
    });

    // Perubahan yang tidak terlihat membuat orang menekan tombolnya dua kali.
    tombol.textContent = terisi === 0
        ? 'Semua atlet sudah ditandai'
        : `${terisi} atlet ditandai hadir`;
});

/**
 * Buka-tutup sidebar di layar lebar.
 *
 * Di layar sempit laci dibuka kotak centang CSS dan berkas ini tidak ikut
 * campur — supaya navigasi tetap bisa dibuka walau JavaScript gagal dimuat.
 * Layar lebar berbeda: sidebarnya permanen, jadi kalau tombol ini mati yang
 * terjadi hanyalah sidebar tetap terbuka seperti sebelumnya, bukan hilang.
 *
 * Keadaannya disimpan sebagai KUE, bukan localStorage, karena yang merender
 * keadaan awal adalah server (atribut data-nav pada <html>). Dengan
 * localStorage, tiap pindah halaman sidebar sempat terbuka lalu mengatup
 * sendiri, dan kedipan itu terlihat seperti cacat.
 *
 * Pakai: <button type="button" data-laci-lebar aria-controls="..." aria-expanded="...">
 */
document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-laci-lebar]');

    if (!tombol) {
        return;
    }

    const akar = document.documentElement;
    const tutup = akar.dataset.nav !== 'tutup';

    if (tutup) {
        akar.dataset.nav = 'tutup';
    } else {
        delete akar.dataset.nav;
    }

    tombol.setAttribute('aria-expanded', tutup ? 'false' : 'true');

    // SameSite=Lax: kue tampilan, tidak pernah dipakai untuk otorisasi.
    // Setahun supaya pilihan pelatih tidak hilang di tengah musim.
    // Secure hanya di HTTPS: kue Secure ditolak di server dev HTTP lokal dan
    // fiturnya diam-diam berhenti bekerja di sana.
    const aman = location.protocol === 'https:' ? '; Secure' : '';

    document.cookie = 'nav=' + (tutup ? 'tutup' : 'buka')
        + '; path=/; max-age=31536000; SameSite=Lax' + aman;
});

/*
 * Menu samping digulir sendiri di layar pendek. Halaman baru selalu mulai dari
 * atas, jadi tanpa ini menu yang barusan diklik di bagian bawah menghilang.
 * Hanya menu yang digulir; scrollIntoView akan ikut menggeser halamannya.
 */
const menuSamping = document.getElementById('nav-utama');
const menuKini = menuSamping?.querySelector('[aria-current="page"]');

if (menuKini) {
    const jarak = menuKini.getBoundingClientRect().bottom - menuSamping.getBoundingClientRect().bottom;

    if (jarak > 0) {
        menuSamping.scrollTop = jarak + menuSamping.clientHeight / 3;
    }
}

/**
 * Penyaring tabel di dasbor: Biomotor, Ringkasan tim, dan Kekuatan.
 *
 * Satu mekanisme untuk ketiganya, digerakkan atribut saja:
 *
 *   wilayah  <div data-saring-wilayah>            membungkus tombol dan tabel
 *   tombol   <button data-saring="arah" data-nilai="membaik" aria-pressed>
 *   tabel    <table data-saring-tabel="item">     nilainya kata benda barisnya
 *   baris    <tr data-arah="membaik" data-tanda="merah|belum-diuji">
 *
 * Nama dimensi pada tombol (data-saring="arah") menunjuk atribut baris dengan
 * nama yang sama (data-arah). Satu baris boleh memikul beberapa nilai dalam
 * satu dimensi, dipisah garis tegak -- BUKAN spasi, karena nilainya sendiri
 * boleh mengandung spasi, seperti kelompok biomotor "Leg Power".
 *
 * Dalam satu dimensi pilihan bersifat "atau": menekan memburuk dan membaik
 * menampilkan keduanya. Antar dimensi bersifat "dan".
 *
 * Penyaringan terjadi di peramban, bukan lewat query string, karena seluruh
 * baris memang sudah dimuat dan dirender server. Memuat ulang halaman hanya
 * untuk menyembunyikan sebagian baris berarti menunggu query basis data demi
 * sesuatu yang sudah ada di layar. Penyaring sesi, posisi, dan gender berbeda:
 * yang itu mengubah data yang diambil, jadi tetap lewat formulir GET.
 *
 * Kalau berkas ini gagal dimuat, seluruh baris tetap terlihat dan tak satu
 * angka pun hilang; yang hilang cuma kemampuan menyaringnya. Karena itu pula
 * kalimat petunjuk ditulis di sini, bukan di Blade: kalimat yang menyuruh
 * menekan tombol mati lebih buruk daripada tidak ada kalimat.
 *
 * Di berkas terpisah, bukan atribut onclick, karena Content-Security-Policy
 * aplikasi memakai script-src 'self' dan memblokir handler inline.
 */
const sepakSaringTabel = (wilayah) => {
    const tabel = wilayah.querySelector('[data-saring-tabel]');

    if (!tabel) {
        return;
    }

    const pilihan = new Map();

    wilayah.querySelectorAll('[data-saring][aria-pressed="true"]').forEach((tombol) => {
        const dimensi = tombol.dataset.saring;

        if (!pilihan.has(dimensi)) {
            pilihan.set(dimensi, new Set());
        }

        pilihan.get(dimensi).add(tombol.dataset.nilai);
    });

    // Baris judul kelompok (data-saring-abaikan) selalu tampil dan tidak dihitung sebagai atlet.
    // Baris boleh berupa <tr> tabel atau elemen apa pun bertanda [data-saring-baris]
    // (mis. <details> di Biomotor). Baris judul kelompok (data-saring-abaikan)
    // selalu tampil dan tidak dihitung.
    const baris = tabel.querySelector('[data-saring-baris]')
        ? [...tabel.querySelectorAll('[data-saring-baris]')]
        : [...tabel.querySelectorAll('tbody tr:not([data-saring-abaikan])')];

    let tampil = 0;

    baris.forEach((tr) => {
        let cocok = true;

        pilihan.forEach((dicari, dimensi) => {
            const dimiliki = (tr.dataset[dimensi] || '').split('|').filter(Boolean);

            if (!dimiliki.some((nilai) => dicari.has(nilai))) {
                cocok = false;
            }
        });

        tr.hidden = !cocok;

        if (cocok) {
            tampil += 1;
        }
    });

    // Grup yang seluruh barisnya tersembunyi ikut disembunyikan, termasuk judulnya.
    tabel.querySelectorAll('[data-saring-grup]').forEach((grup) => {
        grup.hidden = !grup.querySelector('[data-saring-baris]:not([hidden])');
    });

    const kosong = wilayah.querySelector('[data-tabel-kosong]');

    if (kosong) {
        kosong.hidden = tampil !== 0;
    }

    const hitung = wilayah.querySelector('[data-saring-hitung]');

    if (!hitung) {
        return;
    }

    const benda = tabel.dataset.saringTabel || 'baris';

    // Tabel boleh membawa kalimatnya sendiri supaya angka hitungan punya arti,
    // mis. "21 dari 24 atlet punya tes yang perlu dikejar". {tampil} dan {total} diganti.
    const isi = (pola) => pola.replace('{tampil}', tampil).replace('{total}', baris.length);
    const teksSemua = tabel.dataset.saringTeksSemua;
    const teksSaring = tabel.dataset.saringTeks;

    hitung.textContent = pilihan.size === 0
        ? (teksSemua ? isi(teksSemua) : `Menampilkan semua ${baris.length} ${benda}.`)
        : (teksSaring ? isi(teksSaring) : `Menampilkan ${tampil} dari ${baris.length} ${benda}.`);
};

document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-saring]');

    if (!tombol) {
        return;
    }

    const wilayah = tombol.closest('[data-saring-wilayah]');

    if (!wilayah) {
        return;
    }

    tombol.setAttribute('aria-pressed', tombol.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');

    sepakSaringTabel(wilayah);
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-saring-wilayah]').forEach(sepakSaringTabel);
});

/**
 * Salin teks ke papan klip, lalu tampilkan pesan status di elemen tujuan.
 *
 * Dipakai tombol "Ingatkan N atlet" di dasbor Hari Ini: aplikasi belum punya
 * kanal notifikasi ke atlet, jadi yang disiapkan adalah pesan pengingat siap
 * tempel ke grup tim. navigator.clipboard hanya ada di konteks aman; di luar
 * itu jatuh ke textarea + execCommand.
 *
 * Pakai: <button data-salin="teks" data-salin-status="id-elemen-status">
 */
document.addEventListener('click', async (event) => {
    const tombol = event.target.closest('[data-salin]');

    if (!tombol) {
        return;
    }

    const teks = tombol.dataset.salin;
    let berhasil = false;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(teks);
            berhasil = true;
        }
    } catch {
        berhasil = false;
    }

    if (!berhasil) {
        const area = document.createElement('textarea');
        area.value = teks;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try {
            berhasil = document.execCommand('copy');
        } catch {
            berhasil = false;
        }
        area.remove();
    }

    const status = document.getElementById(tombol.dataset.salinStatus ?? '');

    if (status) {
        status.textContent = berhasil
            ? 'Pesan pengingat tersalin. Tempel di grup tim untuk mengingatkan atlet.'
            : `Gagal menyalin otomatis. Salin pesan ini: ${teks}`;
        status.hidden = false;
    }
});

/**
 * Tandai bahwa JavaScript jalan. CSS memakai kelas ini untuk menyembunyikan
 * tombol yang hanya diperlukan tanpa JavaScript (mis. "Terapkan" penyaring).
 */
document.documentElement.classList.add('js');

/**
 * Penyaring GET yang langsung berlaku saat pilihannya diganti.
 * Tanpa JavaScript tombol "Terapkan" tetap ada dan formulirnya tetap jalan.
 *
 * Pakai: <form data-kirim-otomatis> berisi <select>.
 */
document.addEventListener('change', (event) => {
    const isian = event.target;

    if (!(isian instanceof HTMLSelectElement)) {
        return;
    }

    const form = isian.closest('form[data-kirim-otomatis]');

    if (form) {
        form.requestSubmit();
    }
});

/**
 * Tombol "Semua" pada penyaring baris: melepas semua penyaring di wilayahnya.
 * Ia menyala sendiri saat tidak ada penyaring lain yang menyala, jadi segmen
 * selalu punya tepat satu keadaan yang terlihat.
 *
 * Pakai: <button data-saring-reset aria-pressed="true"> di dalam [data-saring-wilayah].
 */
document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-saring-reset]');

    if (!tombol) {
        return;
    }

    const wilayah = tombol.closest('[data-saring-wilayah]');

    if (!wilayah) {
        return;
    }

    // Di dalam segmen, "Semua" hanya melepas pilihan segmen itu; penyaring lain di wilayah tetap.
    (tombol.closest('.sp-segmen') || wilayah).querySelectorAll('[data-saring]').forEach((t) => t.setAttribute('aria-pressed', 'false'));
    tombol.setAttribute('aria-pressed', 'true');

    sepakSaringTabel(wilayah);
});

/**
 * Sinkronkan tombol "Semua" setelah penyaring lain ditekan. Didaftarkan
 * setelah pendengar penyaring, jadi aria-pressed tombol lain sudah berubah.
 */
document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-saring]');
    const wilayah = tombol?.closest('[data-saring-wilayah]');

    if (!wilayah) {
        return;
    }

    // Segmen berperilaku pilih-satu: tombol lain dalam grup yang sama dilepas.
    const grup = tombol.closest('.sp-segmen');

    if (grup && tombol.getAttribute('aria-pressed') === 'true') {
        grup.querySelectorAll('[data-saring]').forEach((t) => {
            if (t !== tombol) {
                t.setAttribute('aria-pressed', 'false');
            }
        });
        sepakSaringTabel(wilayah);
    }

    wilayah.querySelectorAll('[data-saring-reset]').forEach((t) => {
        const lingkup = t.closest('.sp-segmen') || wilayah;
        const ada = lingkup.querySelector('[data-saring][aria-pressed="true"]');
        t.setAttribute('aria-pressed', ada ? 'false' : 'true');
    });
});

/**
 * Urutkan baris tabel di peramban menurut atribut data-urut-<kunci>.
 *
 * Pakai: <select data-urut-tabel> di dalam [data-saring-wilayah], dengan
 * <option value="kunci" data-arah="turun"> (bawaan naik). Nilai angka
 * dibandingkan sebagai angka, selain itu sebagai teks.
 */
document.addEventListener('change', (event) => {
    const pilih = event.target.closest('[data-urut-tabel]');

    if (!pilih) {
        return;
    }

    const wilayah = pilih.closest('[data-saring-wilayah]');
    const tbody = wilayah?.querySelector('[data-saring-tabel] tbody');

    if (!tbody) {
        return;
    }

    const kunci = 'urut' + pilih.value.charAt(0).toUpperCase() + pilih.value.slice(1);
    const turun = pilih.selectedOptions[0]?.dataset.arah === 'turun';
    const kode = (tr) => tr.dataset.urutKode || '';

    const baris = [...tbody.querySelectorAll('tr')];

    baris.sort((a, b) => {
        const x = a.dataset[kunci] ?? '';
        const y = b.dataset[kunci] ?? '';
        const angka = x !== '' && y !== '' && !Number.isNaN(Number(x)) && !Number.isNaN(Number(y));
        let hasil = angka ? Number(x) - Number(y) : x.localeCompare(y);

        if (turun) {
            hasil = -hasil;
        }

        return hasil || kode(a).localeCompare(kode(b));
    });

    baris.forEach((tr) => tbody.appendChild(tr));
});

/**
 * Penyaring daftar atlet: kode (cari), posisi, gender, status. Semua baris
 * sudah dimuat server; di sini hanya disembunyikan yang tidak cocok.
 *
 * Pakai: [data-daftar-wilayah] berisi isian [data-daftar-saring="kode|posisi|gender|status"]
 * dan baris <tr data-kode data-posisi data-gender data-status>.
 */
const sepakSaringDaftar = (wilayah) => {
    const nilai = {};

    wilayah.querySelectorAll('[data-daftar-saring]').forEach((isian) => {
        nilai[isian.dataset.daftarSaring] = isian.value.trim();
    });

    const baris = [...wilayah.querySelectorAll('tbody tr[data-kode]')];
    let tampil = 0;

    baris.forEach((tr) => {
        const cocok = (!nilai.kode || tr.dataset.kode.toLowerCase().includes(nilai.kode.toLowerCase()))
            && (!nilai.posisi || tr.dataset.posisi === nilai.posisi)
            && (!nilai.gender || tr.dataset.gender === nilai.gender)
            && (!nilai.status || tr.dataset.status === nilai.status);

        tr.hidden = !cocok;
        tampil += cocok ? 1 : 0;
    });

    const hitung = wilayah.querySelector('[data-daftar-hitung]');

    if (hitung) {
        hitung.textContent = `Menampilkan ${tampil} dari ${baris.length} atlet.`;
    }

    const kosong = wilayah.querySelector('[data-daftar-kosong]');

    if (kosong) {
        kosong.hidden = tampil !== 0;
    }
};

['input', 'change'].forEach((jenis) => {
    document.addEventListener(jenis, (event) => {
        const isian = event.target.closest?.('[data-daftar-saring]');
        const wilayah = isian?.closest('[data-daftar-wilayah]');

        if (wilayah) {
            sepakSaringDaftar(wilayah);
        }
    });
});

/**
 * Label pribadi atlet: catatan kecil (mis. nama panggilan) untuk mengingat
 * pemilik kode. Disimpan di localStorage perangkat ini saja dan TIDAK pernah
 * dikirim ke server, supaya basis data tetap tanpa nama asli.
 *
 * Pakai: <span data-label-pribadi="id"> dan <button data-label-atur="id" data-label-kode="A01">.
 */
const kunciLabel = (id) => `peaklab:label-atlet:${id}`;

const sepakTampilkanLabel = () => {
    document.querySelectorAll('[data-label-pribadi]').forEach((el) => {
        let label = '';

        try {
            label = localStorage.getItem(kunciLabel(el.dataset.labelPribadi)) || '';
        } catch {
            label = '';
        }

        el.textContent = label;
        el.hidden = label === '';

        const tombol = document.querySelector(`[data-label-atur="${CSS.escape(el.dataset.labelPribadi)}"]`);

        if (tombol) {
            tombol.textContent = label === '' ? '+ Label' : 'Ubah';
        }
    });
};

document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-label-atur]');

    if (!tombol) {
        return;
    }

    const id = tombol.dataset.labelAtur;
    let lama = '';

    try {
        lama = localStorage.getItem(kunciLabel(id)) || '';
    } catch {
        lama = '';
    }

    const baru = window.prompt(
        `Label pribadi untuk ${tombol.dataset.labelKode} (hanya tersimpan di perangkat ini). Kosongkan untuk menghapus.`,
        lama,
    );

    if (baru === null) {
        return;
    }

    try {
        if (baru.trim() === '') {
            localStorage.removeItem(kunciLabel(id));
        } else {
            localStorage.setItem(kunciLabel(id), baru.trim().slice(0, 40));
        }
    } catch {
        // Penyimpanan diblokir (mode privat): labelnya tidak bisa diingat, tidak apa-apa.
    }

    sepakTampilkanLabel();
});

document.addEventListener('DOMContentLoaded', sepakTampilkanLabel);

/**
 * Tautan ke #jangkar yang menunjuk <details> (mis. kelompok "Hijau" di Hari
 * ini) membuka lipatannya. Tanpa ini, menekan kartu hitungan menggulir ke
 * judul kelompok yang masih tertutup dan isinya tidak terlihat.
 */
document.addEventListener('click', (event) => {
    const tautan = event.target.closest('a[href^="#"]');
    const sasaran = tautan ? document.getElementById(tautan.getAttribute('href').slice(1)) : null;

    if (sasaran instanceof HTMLDetailsElement) {
        sasaran.open = true;
    }
});

/**
 * Pop-up keterangan ("ⓘ").
 *
 * Dua sumber keterangan memakai satu pop-up yang sama:
 * 1. Kalimat kecil yang LANGSUNG mengikuti judul (h1-h3) berkelas
 *    .sp-bantuan / .sp-hari-bantuan. Kalimatnya disembunyikan dan judulnya
 *    mendapat tombol ⓘ kecil. Kalimat yang harus selalu terlihat diberi
 *    atribut data-bantuan-tetap.
 * 2. <details class="sp-penjelasan"> ("ⓘ Cara beban dihitung", dst.).
 *    Ringkasannya tetap jadi tombol; isinya tampil sebagai pop-up.
 *
 * Pop-up muncul di samping tombol yang ditekan dengan animasi membesar dari
 * titik itu, dan hilang dengan fade-out bila ditekan lagi, ditekan di mana
 * pun (termasuk di pop-up), atau Esc. Hanya satu pop-up terbuka sekaligus.
 *
 * Tanpa JavaScript: kalimat (1) tetap tampil biasa dan <details> (2) tetap
 * bisa dibuka-tutup seperti biasa. Isinya tetap di HTML untuk pembaca layar.
 */
let sepakPopoverAktif = null;

const sepakTutupPopover = (segera = false) => {
    const aktif = sepakPopoverAktif;

    if (!aktif) {
        return;
    }

    sepakPopoverAktif = null;
    aktif.pemicu.setAttribute('aria-expanded', 'false');

    const sembunyikan = () => {
        aktif.panel.hidden = true;
        aktif.panel.classList.remove('sp-popover-keluar');
    };

    if (segera || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        sembunyikan();

        return;
    }

    aktif.panel.classList.remove('sp-popover-masuk');
    aktif.panel.classList.add('sp-popover-keluar');
    // Penyangga: peramban yang menunda animasi (tab di latar) tidak selalu
    // mengirim animationend, jadi pop-up tetap disembunyikan sesudah 220 ms.
    let selesai = false;
    const sekali = () => {
        if (!selesai) {
            selesai = true;
            sembunyikan();
        }
    };
    aktif.panel.addEventListener('animationend', sekali, { once: true });
    setTimeout(sekali, 220);
};

const sepakBukaPopover = (pemicu, panel) => {
    sepakTutupPopover(true);

    // Dipindah ke <body> supaya tidak terpotong kartu atau tabel yang menggulir.
    if (panel.parentElement !== document.body) {
        document.body.appendChild(panel);
    }

    panel.hidden = false;
    panel.classList.remove('sp-popover-keluar');

    const r = pemicu.getBoundingClientRect();
    const lebar = Math.min(420, window.innerWidth - 24);
    panel.style.width = `${lebar}px`;

    // Di samping kanan tombol bila muat; kalau tidak, di bawahnya, tetap di dalam layar.
    let kiri = r.right + 10;
    let atas = r.top;
    if (kiri + lebar > window.innerWidth - 12) {
        kiri = Math.min(Math.max(12, r.left), window.innerWidth - lebar - 12);
        atas = r.bottom + 8;
    }

    const tinggi = panel.offsetHeight;
    if (atas + tinggi > window.innerHeight - 12) {
        atas = Math.max(12, window.innerHeight - tinggi - 12);
    }

    panel.style.left = `${kiri + window.scrollX}px`;
    panel.style.top = `${atas + window.scrollY}px`;
    // Titik asal animasi = tengah tombol, jadi pop-up "keluar" dari tempat yang diklik.
    panel.style.transformOrigin = `${r.left + r.width / 2 - kiri}px ${r.top + r.height / 2 - atas}px`;

    panel.classList.remove('sp-popover-masuk');
    void panel.offsetWidth;
    panel.classList.add('sp-popover-masuk');

    pemicu.setAttribute('aria-expanded', 'true');
    sepakPopoverAktif = { pemicu, panel };
};

const sepakBuatPanel = (id, isi) => {
    const panel = document.createElement('div');
    panel.id = id;
    panel.className = 'sp-popover';
    panel.setAttribute('role', 'note');
    panel.hidden = true;
    isi.forEach((el) => panel.appendChild(el));

    return panel;
};

const sepakSiapkanPopover = () => {
    let nomor = 0;

    // (1) Kalimat bantuan di bawah judul.
    document.querySelectorAll('main h1, main h2, main h3').forEach((judul) => {
        const bantuan = [];
        let berikut = judul.nextElementSibling;

        while (
            berikut
            && berikut.matches('p.sp-bantuan, p.sp-hari-bantuan, p.sp-depan-isi, p.sp-depan-cara-isi')
            && !berikut.hasAttribute('data-bantuan-tetap')
        ) {
            bantuan.push(berikut);
            berikut = berikut.nextElementSibling;
        }

        if (bantuan.length === 0 || judul.querySelector('.sp-info-tombol')) {
            return;
        }

        nomor += 1;
        const panel = sepakBuatPanel(`keterangan-${nomor}`, bantuan);
        judul.after(panel);

        const tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'sp-info-tombol';
        tombol.setAttribute('aria-expanded', 'false');
        tombol.setAttribute('aria-controls', panel.id);
        tombol.setAttribute('aria-label', 'Keterangan');
        tombol.title = 'Keterangan';
        tombol.textContent = 'i';

        // Kata terakhir judul dan tombol ⓘ dibungkus tanpa jeda baris, supaya
        // tombolnya tidak pernah jatuh sendirian ke baris baru.
        const teksAkhir = [...judul.childNodes].reverse()
            .find((n) => n.nodeType === Node.TEXT_NODE && n.textContent.trim() !== '');
        const cocok = teksAkhir ? teksAkhir.textContent.match(/^([\s\S]*?)(\S+)(\s*)$/) : null;

        if (cocok) {
            const bungkus = document.createElement('span');
            bungkus.className = 'sp-tanpa-patah';
            teksAkhir.textContent = cocok[1];
            bungkus.append(cocok[2], ' ', tombol);
            teksAkhir.after(bungkus);
        } else {
            judul.append(' ', tombol);
        }
    });

    // (2) Penjelasan "Cara ...": isi <details> dipindah ke pop-up.
    document.querySelectorAll('details.sp-penjelasan').forEach((d) => {
        const ringkas = d.querySelector(':scope > summary');

        if (!ringkas || d.dataset.popover) {
            return;
        }

        nomor += 1;
        const isi = [...d.children].filter((el) => el !== ringkas);
        const panel = sepakBuatPanel(`keterangan-${nomor}`, isi);
        const judulPanel = document.createElement('strong');
        judulPanel.className = 'sp-popover-judul';
        judulPanel.textContent = ringkas.textContent.trim();
        panel.prepend(judulPanel);
        d.after(panel);
        d.dataset.popover = panel.id;
        d.open = false;
        ringkas.setAttribute('aria-expanded', 'false');
        ringkas.setAttribute('aria-controls', panel.id);
    });

    // (3) Catatan kaki ketentuan di mana pun: <p data-info="Judul tombol">.
    //     Paragrafnya diganti tombol pil "ⓘ Judul tombol" di tempat yang sama.
    document.querySelectorAll('main [data-info], .sp-cetak-alat [data-info]').forEach((el) => {
        if (el.closest('.sp-popover')) {
            return;
        }

        nomor += 1;
        const label = el.dataset.info || 'Keterangan';
        el.removeAttribute('data-info');
        const tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'sp-info-pil';
        tombol.setAttribute('aria-expanded', 'false');
        tombol.textContent = label;
        el.before(tombol);

        const panel = sepakBuatPanel(`keterangan-${nomor}`, [el]);
        const judulPanel = document.createElement('strong');
        judulPanel.className = 'sp-popover-judul';
        judulPanel.textContent = label;
        panel.prepend(judulPanel);
        tombol.after(panel);
        tombol.setAttribute('aria-controls', panel.id);
    });
};

document.addEventListener('click', (event) => {
    const pemicu = event.target.closest('.sp-info-tombol, .sp-info-pil, details.sp-penjelasan[data-popover] > summary');

    if (pemicu) {
        event.preventDefault();
        const panel = document.getElementById(pemicu.getAttribute('aria-controls'));

        if (sepakPopoverAktif?.pemicu === pemicu) {
            sepakTutupPopover();
        } else if (panel) {
            sepakBukaPopover(pemicu, panel);
        }

        return;
    }

    // Klik di mana pun lainnya, termasuk di pop-up itu sendiri, menutupnya.
    if (sepakPopoverAktif) {
        sepakTutupPopover();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && sepakPopoverAktif) {
        const { pemicu } = sepakPopoverAktif;
        sepakTutupPopover();
        pemicu.focus();
    }
});

window.addEventListener('resize', () => sepakTutupPopover(true));

document.addEventListener('DOMContentLoaded', sepakSiapkanPopover);

/**
 * Tab kategori di profil atlet (dan halaman lain yang memakai pola sama).
 *
 * Panel: [data-tab-panel="nama"]; pemicu: tautan [data-ke-tab="nama"] yang
 * mengarah ke #tab-nama. Satu panel tampil pada satu waktu; pilihan ikut di
 * alamat (#tab-nama) supaya tombol kembali dan tautan bersama tetap bekerja.
 * Tanpa JavaScript semua panel tampil dan tautannya menggulir ke bagiannya.
 */
const sepakTabTampil = (nama, gulir = false) => {
    const panel = [...document.querySelectorAll('[data-tab-panel]')];

    if (panel.length === 0 || !panel.some((p) => p.dataset.tabPanel === nama)) {
        return false;
    }

    panel.forEach((p) => {
        p.hidden = p.dataset.tabPanel !== nama;
    });

    document.querySelectorAll('[data-tab-grup] [data-ke-tab]').forEach((t) => {
        const aktif = t.dataset.keTab === nama;
        t.setAttribute('aria-selected', aktif ? 'true' : 'false');
        if (aktif) {
            t.setAttribute('aria-current', 'page');
        } else {
            t.removeAttribute('aria-current');
        }
    });

    if (gulir) {
        document.querySelector('[data-tab-grup]')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    return true;
};

document.addEventListener('click', (event) => {
    const tautan = event.target.closest('[data-ke-tab]');

    if (!tautan || !document.querySelector('[data-tab-panel]')) {
        return;
    }

    event.preventDefault();
    const nama = tautan.dataset.keTab;
    // Tautan dari dalam panel (mis. "Lihat 14 hari ›") menggulir ke atas tab.
    sepakTabTampil(nama, !tautan.closest('[data-tab-grup]'));
    history.replaceState(null, '', `#tab-${nama}`);
});

document.addEventListener('DOMContentLoaded', () => {
    if (!document.querySelector('[data-tab-panel]')) {
        return;
    }

    const dariAlamat = location.hash.startsWith('#tab-') ? location.hash.slice(5) : null;

    if (!dariAlamat || !sepakTabTampil(dariAlamat)) {
        sepakTabTampil(document.querySelector('[data-tab-panel]').dataset.tabPanel);
    }
});

/*
 * Laporan cetak: tombol [data-cetak] membuka dialog cetak peramban. PDF dibuat
 * dari dialog itu ("Simpan sebagai PDF"); tidak ada pembuat PDF di server.
 */
document.addEventListener('click', (event) => {
    if (event.target.closest('[data-cetak]')) {
        window.print();
    }
});

/**
 * Formulir atlet: pilihan posisi mengikuti cabor yang dipilih. Kelompok posisi
 * cabor lain disembunyikan, dan posisi yang tidak cocok dikosongkan.
 * Tanpa JavaScript semua kelompok tampil dan server tetap menolak posisi yang
 * bukan milik cabornya.
 */
function sepakSelaraskanPosisi(sumber) {
    const form = sumber.closest('form');
    const posisi = form?.querySelector('select[data-cabor-posisi]');

    if (!posisi) {
        return;
    }

    posisi.querySelectorAll('optgroup[data-cabor]').forEach((grup) => {
        const cocok = grup.dataset.cabor === sumber.value;
        grup.hidden = !cocok;
        grup.disabled = !cocok;
    });

    const terpilih = posisi.selectedOptions[0];
    if (terpilih && terpilih.parentElement instanceof HTMLOptGroupElement && terpilih.parentElement.disabled) {
        posisi.value = '';
    }
}

document.addEventListener('change', (event) => {
    if (event.target instanceof HTMLSelectElement && event.target.matches('[data-cabor-sumber]')) {
        sepakSelaraskanPosisi(event.target);
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('select[data-cabor-sumber]').forEach(sepakSelaraskanPosisi);
});

/*
 * Slider fakta di Dasar ilmiah. Jalurnya daftar geser biasa (scroll-snap),
 * jadi usapan jari dan tanpa-JS tetap jalan; skrip ini menambah tombol,
 * titik, dan geser otomatis. Waktunya mengikuti animasi isi titik aktif:
 * saat animasinya selesai, slider pindah. Berhenti saat disorot kursor atau
 * fokus, dan tidak jalan sendiri bila pengguna meminta gerak dikurangi.
 */
function sepakSiapkanFakta(akar) {
    const jalur = akar.querySelector('[data-fakta-jalur]');
    const slide = [...jalur.children];
    const titik = [...akar.querySelectorAll('[data-fakta-ke]')];
    const hitung = akar.querySelector('[data-fakta-hitung]');
    const jeda = akar.querySelector('[data-fakta-jeda]');
    const kurangiGerak = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let kini = 0;
    let jalan = !kurangiGerak;

    const tandai = (i) => {
        kini = i;
        titik.forEach((t, n) => {
            t.toggleAttribute('data-lalu', n < i);
            t.setAttribute('aria-current', n === i ? 'true' : 'false');
        });
        slide.forEach((s, n) => s.toggleAttribute('inert', n !== i));
        hitung.textContent = `${i + 1} dari ${slide.length}`;
        // Mulai ulang animasi pengatur waktu di titik aktif.
        akar.removeAttribute('data-jalan');
        void akar.offsetWidth;
        akar.toggleAttribute('data-jalan', jalan);
    };

    const ke = (i, olehPengguna = false) => {
        const tujuan = (i + slide.length) % slide.length;
        jalur.setAttribute('aria-live', olehPengguna ? 'polite' : 'off');
        jalur.scrollTo({ left: tujuan * jalur.clientWidth, behavior: kurangiGerak ? 'auto' : 'smooth' });
        tandai(tujuan);
    };

    const aturJalan = (nyala) => {
        jalan = nyala;
        jeda.setAttribute('aria-pressed', nyala ? 'false' : 'true');
        jeda.setAttribute('aria-label', nyala ? 'Hentikan geser otomatis' : 'Jalankan geser otomatis');
        akar.toggleAttribute('data-jalan', nyala);
    };

    titik.forEach((t, n) => {
        t.addEventListener('click', () => ke(n, true));
        t.querySelector('span').addEventListener('animationend', () => {
            if (jalan && n === kini) {
                ke(kini + 1);
            }
        });
    });
    akar.querySelectorAll('[data-fakta-geser]').forEach((b) =>
        b.addEventListener('click', () => ke(kini + Number(b.dataset.faktaGeser), true)),
    );
    jeda.addEventListener('click', () => aturJalan(!jalan));

    // Usapan atau geser manual: ikuti slide yang berhenti di tengah.
    let tunda;
    jalur.addEventListener('scroll', () => {
        clearTimeout(tunda);
        tunda = setTimeout(() => {
            const i = Math.round(jalur.scrollLeft / jalur.clientWidth);
            if (i !== kini) {
                tandai(i);
            }
        }, 120);
    });

    akar.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
            e.preventDefault();
            ke(kini + (e.key === 'ArrowRight' ? 1 : -1), true);
        }
    });

    // Tahan sementara saat dibaca: kursor di atasnya atau fokus di dalamnya.
    const tahan = () => akar.toggleAttribute('data-tahan', akar.matches(':hover') || akar.contains(document.activeElement));
    ['mouseenter', 'mouseleave', 'focusin', 'focusout'].forEach((n) => akar.addEventListener(n, () => setTimeout(tahan)));
    document.addEventListener('visibilitychange', () => akar.toggleAttribute('data-tahan', document.hidden || akar.matches(':hover')));

    aturJalan(jalan);
    tandai(0);
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-fakta]').forEach(sepakSiapkanFakta);
});

/*
 * Uji efektivitas: formulir bertanda data-catat-waktu membawa saat halaman
 * dibuka, supaya server bisa mencatat berapa detik pengisiannya.
 */
document.addEventListener('DOMContentLoaded', () => {
    const mulai = String(Date.now());
    document.querySelectorAll('form[data-catat-waktu]').forEach((f) => {
        const isian = document.createElement('input');
        isian.type = 'hidden';
        isian.name = 'waktu_mulai';
        isian.value = mulai;
        f.appendChild(isian);
    });
});

/*
 * Isi hasil tes model tabel (tes/tabel.blade.php), supaya terasa seperti Excel:
 * - Enter dan panah pindah sel; mengetik langsung mengganti isi sel;
 * - menempel blok yang disalin dari Excel mengisi sel ke kanan dan ke bawah;
 * - "Tes yang diisi" menyembunyikan kolom lain, pilihannya diingat selama tab terbuka;
 * - hanya sel yang berubah yang dikirim, jadi dua pelatih yang mengisi tes
 *   berbeda pada saat yang sama tidak saling menimpa.
 *
 * Sel yang kosong di blok tempelan DILEWATI, bukan mengosongkan sel tujuan:
 * kolom Excel yang bolong tidak boleh menghapus hasil yang sudah ada.
 */
function sepakSiapkanTabelIsian(form) {
    const tabel = form.querySelector('.sp-isian-tabel');
    const kabar = form.querySelector('[data-tabel-kabar]');
    const pilih = form.querySelector('[data-tabel-pilih]');
    const semua = [...tabel.querySelectorAll('input[data-sel]')];
    const baris = [...tabel.tBodies[0].rows];
    const berubah = new Set();
    const kunciPilih = `peaklab:tes-diisi:${window.location.pathname}`;
    let terkirim = false;

    const terlihat = (tr) => [...tr.querySelectorAll('td:not([hidden]) > input[data-sel]')];
    const rapi = (teks) => teks.trim().replace('.', ',');

    const kabari = (tambahan = '') => {
        const jumlah = berubah.size === 0 ? '' : `${berubah.size} sel berubah, belum disimpan.`;
        kabar.textContent = [tambahan, jumlah].filter(Boolean).join(' ');
    };

    const periksa = (sel) => {
        const beda = rapi(sel.value) !== sel.dataset.asal;
        berubah[beda ? 'add' : 'delete'](sel);
        sel.toggleAttribute('data-berubah', beda);
    };

    const pindah = (sel, dBaris, dKolom) => {
        let b = baris.indexOf(sel.closest('tr'));
        let k = terlihat(baris[b]).indexOf(sel);
        for (;;) {
            b += dBaris;
            k += dKolom;
            const tujuan = baris[b] && terlihat(baris[b])[k];
            if (!tujuan) {
                return false;
            }
            if (!tujuan.disabled) {
                tujuan.focus();
                tujuan.select();
                return true;
            }
        }
    };

    const saring = () => {
        const [jenis, ...sisa] = pilih.value.split(':');
        const cari = sisa.join(':');
        const cocok = (el) => jenis === '' || (jenis === 'k' ? el.dataset.komponen === cari : el.dataset.item === cari);
        tabel.querySelectorAll('[data-item]').forEach((el) => {
            el.hidden = !cocok(el);
        });
        form.querySelectorAll('[data-hanya-item]').forEach((el) => {
            const kolom = tabel.querySelector(`th[data-item="${CSS.escape(el.dataset.hanyaItem)}"]`);
            el.hidden = !kolom || kolom.hidden;
        });
        tabel.closest('.sp-isian-wadah').scrollLeft = 0;
    };

    pilih.addEventListener('change', () => {
        saring();
        try {
            sessionStorage.setItem(kunciPilih, pilih.value);
        } catch {
            // Mode privat: pilihannya hanya tidak diingat.
        }
    });

    // Klik pertama memilih seluruh isi sel, jadi mengetik langsung mengganti angkanya.
    // Klik kedua pada sel yang sama menaruh kursor di antara angkanya, untuk membetulkan satu digit.
    tabel.addEventListener('mousedown', (event) => {
        const sel = event.target;
        if (event.button === 0 && sel.matches('input[data-sel]') && !sel.disabled && document.activeElement !== sel) {
            event.preventDefault();
            sel.focus();
            sel.select();
        }
    });

    tabel.addEventListener('input', (event) => {
        if (event.target.matches('input[data-sel]')) {
            event.target.removeAttribute('aria-invalid');
            periksa(event.target);
            kabari();
        }
    });

    tabel.addEventListener('keydown', (event) => {
        const sel = event.target;
        if (!sel.matches('input[data-sel]') || event.ctrlKey || event.metaKey || event.altKey) {
            return;
        }

        const penuh = sel.selectionStart === 0 && sel.selectionEnd === sel.value.length;
        const diAwal = penuh || (sel.selectionStart === 0 && sel.selectionEnd === 0);
        const diAkhir = penuh || sel.selectionStart === sel.value.length;
        const arah = {
            Enter: [event.shiftKey ? -1 : 1, 0],
            ArrowDown: [1, 0],
            ArrowUp: [-1, 0],
            ArrowLeft: diAwal && !event.shiftKey ? [0, -1] : null,
            ArrowRight: diAkhir && !event.shiftKey ? [0, 1] : null,
        }[event.key];

        if (arah) {
            // Enter tidak pernah mengirim formulir: di Excel ia hanya pindah ke bawah.
            event.preventDefault();
            pindah(sel, ...arah);
        }
    });

    tabel.addEventListener('paste', (event) => {
        const awal = event.target;
        const teks = (event.clipboardData?.getData('text/plain') ?? '').replace(/\r\n?/g, '\n').replace(/\n+$/, '');
        if (!awal.matches('input[data-sel]') || !/[\t\n]/.test(teks)) {
            return;
        }

        event.preventDefault();
        const mulaiBaris = baris.indexOf(awal.closest('tr'));
        const mulaiKolom = terlihat(baris[mulaiBaris]).indexOf(awal);
        let terisi = 0;
        let bukanAngka = 0;
        let takMuat = 0;

        teks.split('\n').forEach((isiBaris, i) => {
            const tujuan = baris[mulaiBaris + i] ? terlihat(baris[mulaiBaris + i]) : [];
            isiBaris.split('\t').forEach((mentah, j) => {
                const isi = mentah.replace(/[\s\u00a0]/g, '');
                if (isi === '' || isi === '-') {
                    return;
                }
                const sel = tujuan[mulaiKolom + j];
                if (!/^-?\d+([.,]\d+)?$/.test(isi)) {
                    bukanAngka += 1;
                } else if (!sel || sel.disabled) {
                    takMuat += 1;
                } else {
                    sel.value = isi.replace('.', ',');
                    sel.removeAttribute('aria-invalid');
                    periksa(sel);
                    terisi += 1;
                }
            });
        });

        kabari([
            `${terisi} sel ditempel.`,
            bukanAngka > 0 ? `${bukanAngka} dilewati karena bukan angka.` : '',
            takMuat > 0 ? `${takMuat} tidak muat di tabel.` : '',
        ].filter(Boolean).join(' '));
    });

    form.addEventListener('submit', (event) => {
        if (berubah.size === 0) {
            event.preventDefault();
            kabari('Belum ada sel yang berubah.');
            return;
        }
        // Kirim utuh kelompok yang berubah: RAST enam waktu, bleep dan 1RM dua kotak.
        const kelompok = new Set([...berubah].map((sel) => sel.dataset.sel));
        semua.filter((sel) => !sel.disabled && !kelompok.has(sel.dataset.sel)).forEach((sel) => {
            sel.disabled = true;
            sel.dataset.dilepas = '';
        });
        terkirim = true;
    });

    // Tombol kembali peramban bisa menampilkan halaman ini lagi dengan sel yang tadi dilepas.
    window.addEventListener('pageshow', () => {
        terkirim = false;
        tabel.querySelectorAll('input[data-dilepas]').forEach((sel) => {
            sel.disabled = false;
            delete sel.dataset.dilepas;
        });
    });

    window.addEventListener('beforeunload', (event) => {
        if (berubah.size > 0 && !terkirim) {
            event.preventDefault();
        }
    });

    let diingat = null;
    try {
        diingat = sessionStorage.getItem(kunciPilih);
    } catch {
        // Tidak ada yang diingat.
    }
    if (diingat !== null && [...pilih.options].some((o) => o.value === diingat)) {
        pilih.value = diingat;
    } else if (window.matchMedia('(max-width: 639px)').matches) {
        // Di ponsel 30 kolom tidak terbaca, jadi mulai dari satu tes.
        pilih.value = [...pilih.options].find((o) => o.value.startsWith('i:'))?.value ?? '';
    }

    const salah = tabel.querySelector('input[aria-invalid="true"]');
    if (salah && pilih.value !== '') {
        pilih.value = `i:${salah.closest('td').dataset.item}`;
    }
    saring();
    semua.forEach(periksa);
    kabari();
    salah?.focus();
    salah?.select();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-tabel-isian]').forEach(sepakSiapkanTabelIsian);
});

/*
 * Pop-up rincian: menekan satu tes (atau nama atlet) membuka <dialog>-nya.
 * Id pop-up diambil dari data-buka-rinci, atau dari href="#..." bila kosong.
 * Klik dengan Ctrl, Shift, atau Cmd dibiarkan membuka tautannya di tab baru.
 * Esc dan pengembalian fokus sudah diurus peramban; yang ditambahkan di sini
 * hanya tombol Tutup dan menekan area gelap di luar pop-up.
 */
document.addEventListener('click', (event) => {
    const pemicu = event.target.closest('a[data-buka-rinci]');
    const rinci = pemicu && document.getElementById(pemicu.dataset.bukaRinci || pemicu.hash.slice(1));

    if (rinci && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
        event.preventDefault();
        rinci.showModal();
        rinci.scrollTop = 0;
        return;
    }

    if (event.target.matches('dialog[data-rinci]') || event.target.closest('[data-tutup-rinci]')) {
        event.target.closest('dialog').close();
    }
});
