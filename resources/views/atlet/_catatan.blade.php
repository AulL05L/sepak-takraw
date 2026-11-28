{{--
    Catatan otomatis (spesifikasi 9.9): apa yang berubah sejak tes sebelumnya,
    per item, tidak pernah antar item. Kalimatnya dibuat Perubahan::teks() dan
    menyebut sesi pembandingnya. Arah mutu ("Memburuk"/"Membaik") ditulis
    sebagai kata di lencana, karena kalimat item "makin besar makin baik" hanya
    mengatakan angkanya turun atau naik, dan warna tidak boleh jadi satu-satunya
    pembawa arti.
--}}
@php
    use App\Support\Benchmark\Perubahan;
@endphp

<section data-catatan-bagian aria-labelledby="judul-catatan">
    <h2 class="sp-kepala-bagian mt-8" id="judul-catatan">Perubahan sejak tes sebelumnya</h2>
    <p class="sp-bantuan">
        Tiap catatan membandingkan satu item dengan dua tes terakhir yang atlet ini punya nilainya untuk item itu.
        Hanya perubahan {{ $f(Perubahan::AMBANG, 0) }}% atau lebih yang dicatat, paling banyak {{ Perubahan::MAKS_CATATAN }}, yang memburuk lebih dulu.
        Ambang {{ $f(Perubahan::AMBANG, 0) }}% belum berujukan: angka kerja untuk dikonfirmasi pelatih, bukan hasil literatur.
    </p>

    @if ($catatan['daftar'] === [])
        <p class="sp-pesan mt-3">Tidak ada perubahan sebesar {{ $f(Perubahan::AMBANG, 0) }}% atau lebih pada item mana pun.</p>
    @else
        <ul class="sp-catatan mt-3">
            @foreach ($catatan['daftar'] as $c)
                <li class="sp-catatan-item sp-catatan-{{ $c['arah'] }}" data-catatan="{{ $c['arah'] }}">
                    <span class="sp-lencana {{ $c['arah'] === 'memburuk' ? 'sp-lencana-galat' : 'sp-lencana-sukses' }}">{{ $c['arah'] === 'memburuk' ? 'Memburuk' : 'Membaik' }}</span>
                    <p class="sp-catatan-teks" data-catatan-teks>{{ $c['teks'] }}</p>
                    <span class="sp-redup sp-catatan-angka">{{ $f($c['lama'], $c['desimal']) }} menjadi {{ $f($c['baru'], $c['desimal']) }} {{ $c['satuan'] }}</span>
                </li>
            @endforeach
        </ul>
        @if ($catatan['lain'] > 0)
            <p class="sp-bantuan mt-2">Dan {{ $catatan['lain'] }} perubahan lain tidak ditampilkan.</p>
        @endif
    @endif
</section>
