{{--
    Tabel hasil asli untuk cabor tanpa target. Butuh: $mentah (HasilMentah::buat),
    $atlet (daftar ['id' => int, 'nama' => string, 'tautan' => ?string]).
--}}
<table class="sp-mentah">
    <thead>
        <tr>
            <th scope="col">Atlet</th>
            @foreach ($mentah['kolom'] as $k)
                <th scope="col">{{ $k['nama'] }} <small>{{ $k['satuan'] }}</small></th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($atlet as $a)
            @continue(! isset($mentah['baris'][$a['id']]))
            <tr>
                <th scope="row">@if ($a['tautan'] ?? null)<a href="{{ $a['tautan'] }}">{{ $a['nama'] }}</a>@else{{ $a['nama'] }}@endif</th>
                @foreach ($mentah['kolom'] as $kunci => $k)
                    @php $s = $mentah['baris'][$a['id']][$kunci] ?? null; @endphp
                    <td @if ($s['terbaik'] ?? false) data-terbaik @endif>
                        @if ($s === null)
                            <span aria-hidden="true">–</span><span class="sr-only">belum dites</span>
                        @else
                            {{ $s['teks'] }}@if ($s['arah'])<i data-arah="{{ $s['arah'] }}" title="{{ $s['arah'] === 'membaik' ? 'membaik' : 'menurun' }}">{{ $s['arah'] === 'membaik' ? '▲' : '▼' }}</i><span class="sr-only">{{ $s['arah'] === 'membaik' ? 'membaik' : 'menurun' }}</span>@endif
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
