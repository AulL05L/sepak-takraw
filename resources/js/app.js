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
 * Penyaring tabel ringkas di dasbor Biomotor.
 *
 * Dua sumbu yang bekerja bersamaan: arah perubahan (kartu hitungan di atas
 * tabel) dan kelompok biomotor (chip di bawahnya). Dalam satu sumbu, pilihan
 * bersifat "atau" -- menekan memburuk dan membaik menampilkan keduanya. Antar
 * sumbu bersifat "dan".
 *
 * Penyaringan terjadi di peramban, bukan lewat query string, karena seluruh
 * tujuh belas baris memang sudah dimuat dan dirender server. Memuat ulang
 * halaman hanya untuk menyembunyikan empat belas baris berarti menunggu tiga
 * query basis data demi sesuatu yang sudah ada di layar.
 *
 * Kalau berkas ini gagal dimuat, seluruh baris tetap terlihat dan tak satu
 * angka pun hilang; yang hilang cuma kemampuan menyaringnya. Karena itu pula
 * kalimat petunjuk ditulis di sini, bukan di Blade: kalimat yang menyuruh
 * menekan tombol mati lebih buruk daripada tidak ada kalimat.
 *
 * Di berkas terpisah, bukan atribut onclick, karena Content-Security-Policy
 * aplikasi memakai script-src 'self' dan memblokir handler inline.
 */
const sepakSaringTabel = (bagian) => {
    const tabel = bagian.querySelector('[data-tabel-ringkas]');

    if (!tabel) {
        return;
    }

    const terpilih = (atribut) => [...bagian.querySelectorAll(`[${atribut}][aria-pressed="true"]`)]
        .map((tombol) => tombol.getAttribute(atribut));

    const arah = terpilih('data-saring-arah');
    const kelompok = terpilih('data-saring-biomotor');
    const baris = [...tabel.querySelectorAll('tbody tr')];

    let tampil = 0;

    baris.forEach((tr) => {
        const cocok = (arah.length === 0 || arah.includes(tr.dataset.arahItem))
            && (kelompok.length === 0 || kelompok.includes(tr.dataset.biomotor));

        tr.hidden = !cocok;

        if (cocok) {
            tampil += 1;
        }
    });

    const kosong = bagian.querySelector('[data-tabel-kosong]');

    if (kosong) {
        kosong.hidden = tampil !== 0;
    }

    const hitung = bagian.querySelector('[data-saring-hitung]');

    if (!hitung) {
        return;
    }

    if (arah.length === 0 && kelompok.length === 0) {
        hitung.textContent = `Menampilkan semua ${baris.length} item.`
            + ' Tekan kartu hitungan atau nama kelompok untuk menyaring tabel.';

        return;
    }

    hitung.textContent = `Menampilkan ${tampil} dari ${baris.length} item.`
        + ' Tekan lagi tombol yang menyala untuk melepas penyaring.';
};

document.addEventListener('click', (event) => {
    const tombol = event.target.closest('[data-saring-arah], [data-saring-biomotor]');

    if (!tombol) {
        return;
    }

    const bagian = tombol.closest('section');

    if (!bagian) {
        return;
    }

    tombol.setAttribute('aria-pressed', tombol.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');

    sepakSaringTabel(bagian);
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-tabel-ringkas]').forEach((tabel) => {
        const bagian = tabel.closest('section');

        if (bagian) {
            sepakSaringTabel(bagian);
        }
    });
});
