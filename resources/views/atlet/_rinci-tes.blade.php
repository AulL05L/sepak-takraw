@php use App\Support\Tests\AlasanHasil; use App\Support\Tests\SesiTes; @endphp
{{--
    Rincian satu tes untuk satu atlet, sebagai pop-up. Pasangannya di
    Perkembangan tim adalah dasbor._rinci-biomotor; aturan yang sama berlaku:
    di luar panel tab dan lipatan, dan tanpa p.sp-bantuan.
--}}
@php
    $d = $k['desimal'];
    $satuan = $k['satuan'];
    $idKartu = 'tes-'.$k['id'];
    $arah = $k['tinggi_baik'] ? 'makin besar makin baik' : 'makin kecil makin baik';

    $teksNilai = fn (array $t): string => match (true) {
        $t['nilai'] !== null => $f($t['nilai'], $d).' '.$satuan,
        $t['ada_baris'] => 'tidak terhitung',
        default => 'tidak diuji',
    };
    // Teks pengganti grafik: seluruh nilai, per sisi, berurutan, termasuk yang tidak terhitung.
    $bagianSisi = [];
    foreach ($k['sisi'] as $s) {
        $bagianSisi[] = ($namaSisi[$s] !== '' ? $namaSisi[$s].': ' : '')
            .implode('; ', array_map(fn (array $t) => SesiTes::sebut($t['sesi']).' '.$teksNilai($t), $k['seri'][$s]));
    }
    $ringkasan = $k['nama'].' ('.$satuan.'), '.$arah.'. '.implode('. ', $bagianSisi).'.';

    // Kanan dan kiri biasanya dites bersamaan; kalau tidak, sebutannya umum saja.
    $pembanding = collect($k['terakhir'])->map(fn ($t) => $t['lalu']['sesi']['label'] ?? null)->filter()->unique();
@endphp

<dialog class="sp-rinci" id="{{ $idKartu }}" aria-labelledby="{{ $idKartu }}-nama" data-rinci>
    <header class="sp-rinci-kepala">
        <div>
            <h2 id="{{ $idKartu }}-nama">{{ $k['nama'] }}</h2>
            <p class="sp-redup">
                {{ $k['biomotor'] }} &middot; {{ ucfirst($arah) }}
                @unless ($k['aktif']) &middot; tes lama, sudah tidak dipakai @endunless
            </p>
        </div>
        <button type="button" class="sp-tombol sp-tombol-garis" data-tutup-rinci>Tutup</button>
    </header>

    <div class="sp-rinci-isi">
        <dl class="sp-rinci-angka">
            <div>
                <dt>Nilai terakhir</dt>
                @foreach ($k['terakhir'] as $s => $t)
                    <dd>
                        @if ($namaSisi[$s] !== '')<span class="sp-redup sp-rinci-sisi">{{ $namaSisi[$s] }}</span> @endif
                        {{-- Tanda hubung terbaca sebagai nol, jadi yang tidak terhitung dikatakan. --}}
                        @if ($t === null)
                            <strong>{{ collect($k['seri'][$s])->contains('ada_baris', true) ? 'tidak terhitung' : 'tidak diuji' }}</strong>
                        @else
                            <strong>{{ $f($t['nilai'], $d) }}</strong> {{ $satuan }} <span class="sp-redup">di {{ $t['sesi']['label'] }}</span>
                        @endif
                    </dd>
                @endforeach
            </div>
            <div>
                <dt>Jarak ke target</dt>
                @if ($k['target'] === null)
                    <dd class="sp-redup">belum punya target</dd>
                @else
                    @foreach ($k['terakhir'] as $s => $t)
                        @php $persen = $t['persen'] ?? null; $warna = $persen === null ? null : App\Support\Benchmark\Persentase::warna($persen); @endphp
                        <dd class="sp-peta-angka" @if ($warna) data-warna="{{ $warna }}" @endif>
                            @if ($namaSisi[$s] !== '')<span class="sp-redup sp-rinci-sisi">{{ $namaSisi[$s] }}</span> @endif
                            @if ($persen === null)
                                belum bisa dihitung
                            @else
                                <span aria-hidden="true">{{ $simbolTarget[$warna] }}</span> <strong>{{ $f($persen, 0) }}%</strong> dari target
                            @endif
                        </dd>
                    @endforeach
                @endif
            </div>
            <div>
                <dt>Perubahan{{ $pembanding->count() === 1 ? ' dari '.$pembanding->first() : '' }}</dt>
                @foreach ($k['terakhir'] as $s => $t)
                    @if (($t['lalu'] ?? null) === null)
                        <dd class="sp-redup">belum ada pembanding</dd>
                    @else
                        @php $selisih = $t['nilai'] - $t['lalu']['nilai']; @endphp
                        <dd class="sp-bio-gerak" data-status="{{ ['membaik' => 'naik', 'stabil' => 'stabil', 'menurun' => 'turun'][$t['status']] }}">
                            @if ($namaSisi[$s] !== '')<span class="sp-redup sp-rinci-sisi">{{ $namaSisi[$s] }}</span> @endif
                            <strong>{{ $selisih == 0.0 ? '= tetap' : ($selisih > 0 ? '↑ +' : '↓ −').$f(abs($selisih), $d).' '.$satuan.($t['ubah'] === null ? '' : ' · '.$f(abs($t['ubah']), 0).'%') }}</strong>
                        </dd>
                    @endif
                @endforeach
            </div>
        </dl>

        @include('partials.grafik-tren', [
            'seri' => array_map(fn (array $seri) => array_column($seri, 'nilai'), $k['seri']),
            'sesi' => $k['sesi'],
            'tinggiBaik' => $k['tinggi_baik'],
            'desimal' => $d,
            'target' => $k['target'],
        ])

        <details class="sp-kartu-biomotor-rinci">
            <summary>Nilai per sesi</summary>
            <dl>
                @foreach ($k['sesi'] as $n => $s)
                    <div>
                        <dt>{{ SesiTes::sebut($s) }}</dt>
                        <dd>
                            @foreach ($k['sisi'] as $sisi)
                                @php $t = $k['seri'][$sisi][$n]; @endphp
                                <span class="sp-rinci-sisi">{{ $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].' ' : '' }}{{ $teksNilai($t) }}{{ $t['nilai'] === null && $t['ada_baris'] ? ': '.AlasanHasil::kalimat($t['alasan']) : '' }}{{ $loop->last ? '' : ' · ' }}</span>
                            @endforeach
                        </dd>
                    </div>
                @endforeach
            </dl>
        </details>
    </div>
</dialog>
