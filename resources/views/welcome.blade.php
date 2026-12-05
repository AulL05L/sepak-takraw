@extends('layouts.app')

@section('title', config('app.name').' · PPLM DKI Jakarta')

@section('halaman-penuh', '1')



@section('content')
    <div class="sp-depan-bingkai">
        <header class="sp-depan-kepala">
            <a href="/" class="sp-depan-merek">
                <span class="sp-nav-logo" aria-hidden="true"></span>
                {{ config('app.name') }}
            </a>
            <a href="/login" class="sp-tombol sp-tombol-garis">Masuk</a>
        </header>

        <section class="sp-depan-hero" aria-labelledby="judul-depan">
            <div class="sp-depan-teks">
                <p class="sp-depan-tim">PPLM DKI Jakarta</p>
                <h1 id="judul-depan" class="sp-depan-judul">Pantau kesiapan atlet setiap pagi.</h1>
                <p class="sp-depan-isi">
                    Atlet mengisi kesiapan sebelum latihan. Pelatih langsung tahu siapa yang perlu dicek,
                    seberapa berat beban minggu ini, dan bagaimana hasil tes berkembang.
                </p>
                <div class="sp-depan-aksi">
                    <a href="/login" class="sp-tombol sp-tombol-utama">Masuk</a>
                    <a href="#cara-kerja" class="sp-tombol sp-tombol-garis">Lihat cara kerja</a>
                </div>
                <p class="sp-depan-catatan">Belum punya akun? Akun dibuat oleh pelatih fisik tim.</p>
            </div>

            {{-- Panggung: cincin kesiapan skuad, dengan dua potongan layar sebagai contoh. --}}
            <div class="sp-depan-panggung" aria-hidden="true">
                @include('partials._cincin-kesiapan', ['tema' => 'gelap'])

                <div class="sp-depan-kartu sp-depan-kartu-atas">
                    <span class="sp-depan-kartu-label">Hari ini <em>contoh</em></span>
                    <strong>14 dari 24 atlet sudah mengisi</strong>
                    <span class="sp-lencana sp-lencana-kuning">▲ 5 atlet perlu dicek</span>
                </div>
                <div class="sp-depan-kartu sp-depan-kartu-bawah">
                    <span class="sp-depan-kartu-label">Beban 7 hari, A12 <em>contoh</em></span>
                    <strong>3.390 AU</strong>
                    <span class="sp-depan-kartu-sub">▲ 53% di atas rata-rata tim</span>
                </div>
            </div>
        </section>

        <section id="cara-kerja" class="sp-depan-cara" aria-labelledby="judul-cara">
            <div class="sp-depan-cara-kepala">
                <h2 id="judul-cara" class="sp-depan-subjudul">Dari isian pagi sampai evaluasi tes</h2>
                <p class="sp-depan-cara-isi">
                    Tiga langkah yang berjalan tiap hari di PPLM: atlet mengisi, pelatih membaca,
                    dan hasil tes dibandingkan dengan target. Setiap peran hanya melihat yang ia butuhkan.
                </p>
            </div>

            {{-- Tiga kartu berurutan; warna latarnya membedakan siapa yang mengerjakan langkah itu. --}}
            <ol class="sp-depan-langkah">
                <li class="sp-langkah" data-gaya="terang">
                    <span class="sp-langkah-ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1"/><path d="m9 12 2 2 4-4"/><path d="M9 17h6"/></svg>
                    </span>
                    <span class="sp-langkah-urut">Langkah 1 · atlet</span>
                    <h3>Atlet mengisi kesiapan</h3>
                    <p>Tujuh pertanyaan singkat sebelum latihan, lalu RPE setelah latihan selesai. Sekitar satu menit.</p>
                    <a href="/login" class="sp-langkah-tombol">Masuk sebagai atlet ›</a>
                </li>
                <li class="sp-langkah" data-gaya="aksen">
                    <span class="sp-langkah-ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg>
                    </span>
                    <span class="sp-langkah-urut">Langkah 2 · pelatih</span>
                    <h3>Pelatih melihat siapa yang perlu dicek</h3>
                    <p>Atlet berstatus merah dan kuning muncul di layar Hari ini, lengkap dengan beban latihan tujuh harinya.</p>
                    <a href="/login" class="sp-langkah-tombol">Masuk sebagai pelatih ›</a>
                </li>
                <li class="sp-langkah" data-gaya="gelap">
                    <span class="sp-langkah-ikon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/></svg>
                    </span>
                    <span class="sp-langkah-urut">Langkah 3 · tim</span>
                    <h3>Hasil tes dibaca terhadap target</h3>
                    <p>Biomotor, kekuatan 1RM, dan persen dari target per atlet.@if (config('app.peran_manajemen')) Manajemen menerima ringkasan skuadnya.@endif</p>
                    <a href="/login" class="sp-langkah-tombol">Masuk ›</a>
                </li>
            </ol>
        </section>

        <footer class="sp-depan-kaki">
            <p>
                <span class="sp-depan-demo">Demo</span>
                Versi demo: angka di halaman ini hanya contoh. Data atlet hanya bisa dibuka pelatih dan atlet yang bersangkutan.@if (config('app.peran_manajemen')) Manajemen hanya melihat ringkasan skuad.@endif
            </p>
        </footer>
    </div>
@endsection
