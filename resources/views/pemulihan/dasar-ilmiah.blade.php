@extends('layouts.app')

@section('title', 'Dasar ilmiah · '.config('app.name'))

@php
    use App\Support\Pemulihan\ArahPemulihan;
    use App\Support\Pemulihan\DasarIlmiah;

    $pustaka = DasarIlmiah::pustaka();
@endphp

@section('content')
    <span class="sp-kicker">Riset &amp; pengaturan</span>
    <h1 class="sp-judul mt-1">Dasar ilmiah pemantauan dan pemulihan</h1>
    <p class="sp-bantuan sp-bantuan-lebar">
        Cara sistem membaca data atlet, ambang yang dipakai, dan dari mana setiap saran pemulihan berasal.
        Angka ambang di halaman ini dibaca langsung dari mesin perhitungan, jadi selalu sama dengan yang dipakai layar lain.
        Ambang masih sementara untuk uji coba sampai ditetapkan bersama pelatih dan validator.
    </p>

    @php $fakta = DasarIlmiah::fakta(); @endphp
    {{-- Slider fakta. Tanpa JavaScript ia tetap jalan sebagai daftar yang digeser. --}}
    <section class="sp-fakta mt-6" aria-roledescription="carousel" aria-labelledby="judul-fakta" data-fakta>
        <h2 id="judul-fakta" class="sr-only">Fakta dari dasar analisis</h2>
        <ul class="sp-fakta-jalur" data-fakta-jalur aria-live="off">
            @foreach ($fakta as $i => $f)
                <li class="sp-fakta-slide" role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ count($fakta) }}: {{ $f['tema'] }}">
                    <div class="sp-fakta-aturan">
                        <span class="sp-fakta-tema">{{ $f['tema'] }}</span>
                        <strong>{{ $f['aturan'] }}</strong>
                    </div>
                    <div class="sp-fakta-isi">
                        <p class="sp-fakta-kalimat">{{ $f['fakta'] }}</p>
                        <p class="sp-fakta-sistem"><span>Di PeakLab</span> {{ $f['sistem'] }}</p>
                        <p class="sp-arah-rujukan">Rujukan: <a href="#pustaka">{{ $f['rujukan'] }}</a></p>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="sp-fakta-kendali">
            <div class="sp-fakta-titik">
                @foreach ($fakta as $i => $f)
                    <button type="button" data-fakta-ke="{{ $i }}" aria-label="Fakta {{ $i + 1 }}: {{ $f['tema'] }}"><span></span></button>
                @endforeach
            </div>
            <span class="sp-fakta-hitung" data-fakta-hitung>1 dari {{ count($fakta) }}</span>
            <button type="button" class="sp-fakta-tombol" data-fakta-geser="-1" aria-label="Fakta sebelumnya">‹</button>
            <button type="button" class="sp-fakta-tombol" data-fakta-jeda aria-label="Hentikan geser otomatis" aria-pressed="false">
                <span class="sp-fakta-ikon-jeda" aria-hidden="true"></span>
            </button>
            <button type="button" class="sp-fakta-tombol" data-fakta-geser="1" aria-label="Fakta berikutnya">›</button>
        </div>
    </section>

    <section class="sp-kartu mt-6" aria-labelledby="judul-alur">
        <h2 id="judul-alur" class="sp-hari-subjudul">Alur kerja sistem</h2>
        <ol class="sp-alur-ilmiah">
            @foreach (DasarIlmiah::alur() as $i => [$tahap, $isi])
                <li>
                    <span class="sp-alur-nomor" aria-hidden="true">{{ $i + 1 }}</span>
                    <strong>{{ $tahap }}</strong>
                    <p>{{ $isi }}</p>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="mt-6" aria-labelledby="judul-indikator">
        <h2 id="judul-indikator" class="sp-hari-subjudul">Indikator dan norma interpretasi</h2>
        <div class="sp-ilmiah-grid mt-3">
            @foreach (DasarIlmiah::indikator() as $ind)
                <article class="sp-kartu sp-ilmiah-kartu">
                    <h3>{{ $ind['judul'] }}</h3>
                    <dl>
                        <dt>Yang diukur</dt><dd>{{ $ind['ukur'] }}</dd>
                        <dt>Cara menghitung</dt><dd>{{ $ind['rumus'] }}</dd>
                        <dt>Ambang</dt><dd>{{ $ind['ambang'] }}</dd>
                        <dt>Makna</dt><dd>{{ $ind['makna'] }}</dd>
                    </dl>
                    <p class="sp-arah-rujukan">Rujukan: <a href="#pustaka">{{ $ind['rujukan'] }}</a></p>
                </article>
            @endforeach
        </div>
    </section>

    <section class="sp-kartu mt-6" aria-labelledby="judul-arah">
        <h2 id="judul-arah" class="sp-hari-subjudul">Dari tanda ke arah pemulihan</h2>
        <p class="sp-bantuan">Aturan diperiksa dari atas. Arah pertama yang salah satu syaratnya terpenuhi, itulah yang dipakai.</p>
        <ol class="sp-ilmiah-daftar">
            @foreach (DasarIlmiah::aturanArah() as [$kunci, $label, $syarat])
                <li data-arah="{{ $kunci }}">
                    <span class="sp-arah-label">{{ $label }}</span>
                    @if (count($syarat) === 1)
                        <p>{{ $syarat[0] }}</p>
                    @else
                        <ul>
                            @foreach ($syarat as $x)
                                <li>{{ $x }}</li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    <section class="sp-kartu mt-6" aria-labelledby="judul-saran">
        <h2 id="judul-saran" class="sp-hari-subjudul">Takaran saran pemulihan</h2>
        <p class="sp-bantuan">Pemulihan dibangun dari tidur, nutrisi, dan pengaturan beban (Kellmann dkk., 2018), ditambah pemulihan otot dan mental.</p>
        <ul class="sp-ilmiah-daftar">
            @foreach (DasarIlmiah::takaran() as [$tema, $isi, $rujukan])
                <li>
                    <strong>{{ ArahPemulihan::TEMA[$tema] }}</strong>
                    <ul>
                        @foreach ($isi as $x)
                            <li>{{ $x }}</li>
                        @endforeach
                    </ul>
                    <p class="sp-arah-rujukan">Rujukan: <a href="#pustaka">{{ $rujukan }}</a></p>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="sp-kartu mt-6" aria-labelledby="judul-fase">
        <h2 id="judul-fase" class="sp-hari-subjudul">Saran mengikuti fase periodisasi</h2>
        <p class="sp-bantuan">Fase diambil dari kalender periodisasi cabor atlet. Modalitas yang sama bisa tepat di satu fase dan merugikan di fase lain.</p>
        <ul class="sp-ilmiah-daftar">
            @foreach (DasarIlmiah::aturanFase() as [$kapan, $isi])
                <li>
                    <strong>{{ $kapan }}</strong>
                    <p>{{ $isi }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    <section id="pustaka" class="sp-kartu mt-6" aria-labelledby="judul-pustaka">
        <h2 id="judul-pustaka" class="sp-hari-subjudul">Daftar pustaka</h2>
        <ul class="sp-pustaka">
            @foreach ($pustaka as $entri)
                <li>{{ $entri }}</li>
            @endforeach
        </ul>
    </section>
@endsection
