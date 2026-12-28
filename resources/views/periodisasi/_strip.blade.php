{{--
    Fase periodisasi hari ini dan pertandingan berikutnya untuk cabor aktif
    (atau tiap cabor bila "Semua cabor"). Cabor tanpa fase dan tanpa
    pertandingan tidak ditampilkan; bila semuanya kosong, strip tidak muncul.
--}}
@php
    $kunciCabor = App\Support\Cabor\Cabor::aktif() === null
        ? array_keys(App\Support\Cabor\Cabor::daftar())
        : [App\Support\Cabor\Cabor::aktif()];
    $barisFase = array_filter(
        App\Support\Periodisasi\Kalender::ringkasan($kunciCabor, now('Asia/Jakarta')->startOfDay()),
        fn ($b) => $b['fase'] !== null || $b['tanding'] !== null,
    );
    $taper = App\Support\Periodisasi\Taper::untuk($kunciCabor, now('Asia/Jakarta')->startOfDay());
@endphp
@if ($barisFase !== [])
    <div class="sp-strip-fase mt-3" aria-label="Jadwal latihan">
        @foreach ($barisFase as $b)
            <a href="{{ route('periodisasi.index') }}" class="sp-strip-fase-baris">
                @if (count($kunciCabor) > 1)
                    <strong>{{ App\Support\Cabor\Cabor::nama($b['cabor']) }}</strong>
                @endif
                @if ($b['fase'])
                    <span class="sp-fase-pil" data-fase="{{ $b['fase']->value }}">Fase {{ mb_strtolower($b['fase']->label()) }}</span>
                @endif
                @if ($b['tanding'])
                    <span>◆ {{ $b['tanding']->name }}
                        {{ match ($b['hariLagi']) { 0 => 'hari ini', 1 => 'besok', default => $b['hariLagi'].' hari lagi' } }}</span>
                @endif
                @if ($t = $taper[$b['cabor']] ?? null)
                    @include('periodisasi._taper-ringkas', ['t' => $t])
                @endif
            </a>
        @endforeach
    </div>
@endif
