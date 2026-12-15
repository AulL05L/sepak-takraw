{{--
    Arah pemulihan ringkas untuk kartu pelatih: label arah dan dua saran teratas.
    Butuh: $arah dari ArahPemulihan::dari() (sudah disaring hak keluhan pembaca).
    Opsional: $tanpaKepala bila judul bagian di sekitarnya sudah menyebut arah pemulihan.
--}}
@php
    $simbolArah = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇'];
@endphp
<div class="sp-arah-ringkas" data-arah="{{ $arah['arah'] }}">
    @unless ($tanpaKepala ?? false)
        <span class="sp-arah-ringkas-kepala">Arah pemulihan</span>
    @endunless
    <span class="sp-arah-label">{{ $simbolArah[$arah['arah']] }} {{ $arah['label'] }}</span>
    @if ($arah['saran'] !== [])
        <ul>
            @foreach (array_slice($arah['saran'], 0, 2) as $s)
                <li>{{ $s['judul'] }}</li>
            @endforeach
            @if (count($arah['saran']) > 2)
                <li class="sp-redup">+{{ count($arah['saran']) - 2 }} saran lain di profil</li>
            @endif
        </ul>
    @endif
</div>
