{{--
    "Sejauh apa tim dari target": satu batang per tes, dari yang terkuat.
    Menerima $peta dari BiomotorController, $namaPembanding, $f, dan $namaSisi.
    Batangnya sendiri ada di partials.batang-target, dipakai juga di profil atlet.
--}}
@php
    $kuat = $peta['baris'][0];
    $lemah = $peta['baris'][count($peta['baris']) - 1];
@endphp
<section class="sp-kartu sp-peta mt-5" aria-labelledby="judul-peta">
    <h2 class="sp-kepala-bagian" id="judul-peta">Sejauh apa tim dari target</h2>
    <p class="sp-bantuan">
        Tiap atlet dibandingkan dengan target putra atau putri masing-masing, lalu dirata-ratakan.
        Makin panjang selalu makin baik, termasuk tes lari yang waktunya makin kecil makin baik.
        Perubahan dihitung dari atlet yang ikut kedua tes. Batas warna masih uji coba.
    </p>
    @if (count($peta['baris']) > 1)
        <p class="sp-peta-kalimat">
            Paling kuat: <strong>{{ $kuat['nama'] }}</strong>, {{ $f($kuat['terlemah'], 0) }}% dari target.
            Paling jauh dari target: <strong>{{ $lemah['nama'] }}</strong>, {{ $f($lemah['terlemah'], 0) }}%.
        </p>
    @endif

    <p class="sp-redup" data-bantuan-tetap>Tekan salah satu tes untuk melihat rinciannya.</p>

    @include('partials.batang-target', ['awalan' => 'kartu-', 'namaLalu' => $namaPembanding])

    @if ($peta['tanpa_target'] !== [])
        <h3 class="sp-peta-subjudul">Belum punya target</h3>
        <ul class="sp-peta-tanpa">
            @foreach (collect($kartu)->whereIn('id', $peta['tanpa_target']) as $k)
                <li>
                    <a href="#kartu-{{ $k['id'] }}" data-buka-rinci aria-haspopup="dialog">
                        {{ $k['nama'] }}
                        <strong>{{ implode(' / ', array_map(fn ($v) => $v === null ? '–' : $f($v, $k['desimal']), $k['rerata'])) }}</strong>
                        <span class="sp-redup">{{ $k['satuan'] }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
