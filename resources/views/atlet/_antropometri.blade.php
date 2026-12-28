@php
    use App\Support\Biomotor\Sparkline;
    use App\Support\Tests\SesiTes;
@endphp
{{--
    Profil kondisi fisik: tinggi, berat, BMI, kategori, dan tren berat badan.

    Tata letaknya meniru kepala lembar "DASHBORD ATLET" di Excel klien, tetapi
    angkanya milik sistem: BMI dan kategorinya dibaca dari baris antropometri
    sesi itu, lewat App\Support\Tests\Bmi yang sama dengan layar antropometri,
    jadi dua layar tidak mungkin menyebut kategori berbeda untuk angka yang sama.
--}}
@if ($antropometri['terakhir'] !== null)
    @php $t = $antropometri['terakhir']; @endphp

    <h2 class="sp-kepala-bagian mt-8">Profil kondisi fisik</h2>
    <p class="sp-bantuan">
        Diukur pada {{ $t['label'] }}{{ $t['perkiraan'] ? '' : ', '.$tgl($t['tanggal'], 'j F Y') }}.
        Angka ini milik sesi tes, bukan ukuran pagi hari ini.
    </p>

    <div class="sp-ikhtisar-kartu mt-3">
        <div class="sp-kartu-ukuran">
            <span class="sp-ikhtisar-angka">{{ $t['tinggi'] }}</span>
            <span class="sp-ikhtisar-label">Tinggi badan</span>
            <span class="sp-ikhtisar-ket">cm</span>
        </div>
        <div class="sp-kartu-ukuran">
            <span class="sp-ikhtisar-angka">{{ $f($t['berat'], 1) }}</span>
            <span class="sp-ikhtisar-label">Berat badan</span>
            <span class="sp-ikhtisar-ket">kg</span>
        </div>
        <div class="sp-kartu-ukuran">
            <span class="sp-ikhtisar-angka">{{ $f($t['bmi'], 2) }}</span>
            <span class="sp-ikhtisar-label">BMI</span>
            <span class="sp-ikhtisar-ket">berat &divide; (tinggi dalam meter)&sup2;</span>
        </div>
        {{-- Kategori memakai kata, bukan hanya warna kartu. --}}
        <div class="sp-kartu-ukuran" data-kategori="{{ strtolower($t['kategori']) }}">
            <span class="sp-ikhtisar-angka sp-kategori-bmi">{{ ucfirst(strtolower($t['kategori'])) }}</span>
            <span class="sp-ikhtisar-label">Kategori BMI</span>
            <span class="sp-ikhtisar-ket">batas sama dengan layar pengukuran tubuh</span>
        </div>
    </div>

    @if (count($antropometri['tren']) > 1)
        @php
            $ringkasBerat = 'Berat badan per sesi tes. '
                .implode('; ', array_map(
                    fn (array $b) => SesiTes::sebut($b).': '.$f($b['berat'], 1).' kg',
                    $antropometri['tren'],
                )).'.';
        @endphp

        <h3 class="sp-kepala-bagian mt-6">Berat badan tiap sesi tes</h3>
        {{--
            PERINGATAN BACA. Di grafik biomotor, titik yang lebih tinggi selalu
            berarti lebih baik. Grafik ini tidak begitu: pada berat badan tidak
            ada arah yang lebih baik -- naik bisa berarti massa otot bertambah,
            bisa juga tidak. Titik yang lebih tinggi di sini hanya berarti
            angkanya lebih besar. Kalimat ini sengaja tidak dihapus.
        --}}
        <p class="sp-bantuan">
            Titik yang lebih tinggi berarti <strong>angkanya lebih besar</strong>, bukan lebih baik:
            pada berat badan tidak ada arah yang lebih baik. Sumbunya memakai rentang atlet ini sendiri.
        </p>

        <svg class="sp-grafik sp-grafik-berat mt-2" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}"
             role="img" aria-labelledby="judul-berat" focusable="false">
            <title id="judul-berat">{{ $ringkasBerat }}</title>
            <line class="sp-grafik-dasar" x1="0" y1="{{ Sparkline::TINGGI - 1 }}"
                  x2="{{ Sparkline::LEBAR }}" y2="{{ Sparkline::TINGGI - 1 }}" />
            @foreach ($antropometri['ruas'] as $ruas)
                <polyline class="sp-grafik-garis" data-sisi="berat" points="{{ $ruas }}" />
            @endforeach
            @foreach ($antropometri['tren'] as $b)
                <circle class="sp-grafik-titik" data-sisi="berat" cx="{{ $b['x'] }}" cy="{{ $b['y'] }}" r="3" />
            @endforeach
        </svg>

        <details class="sp-kartu-biomotor-rinci">
            <summary>Angka tiap sesi</summary>
            <dl>
                @foreach ($antropometri['tren'] as $b)
                    <div>
                        <dt>{{ SesiTes::sebut($b) }}</dt>
                        <dd>
                            {{ $f($b['berat'], 1) }} kg &middot; {{ $b['tinggi'] }} cm &middot;
                            BMI {{ $f($b['bmi'], 2) }} ({{ strtolower($b['kategori']) }})
                        </dd>
                    </div>
                @endforeach
            </dl>
        </details>
    @endif
@endif
