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

    const baris = [...tabel.querySelectorAll('tbody tr')];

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
        ? `Menampilkan semua ${baris.length} ${benda}. Tekan tombol hitungan di atas untuk menyaring tabel.`
        : `Menampilkan ${tampil} dari ${baris.length} ${benda}. Tekan lagi tombol yang menyala untuk melepas penyaring.`;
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
