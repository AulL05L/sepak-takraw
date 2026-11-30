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

    hitung.textContent = pilihan.size === 0
        ? `Menampilkan semua ${baris.length} ${benda}.`
        : `Menampilkan ${tampil} dari ${baris.length} ${benda}.`;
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
