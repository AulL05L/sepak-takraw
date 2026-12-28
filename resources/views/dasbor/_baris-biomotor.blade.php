@php use App\Support\Biomotor\Sparkline; @endphp
{{--
    Satu item biomotor sebagai baris tabel. Menekan barisnya membuka pop-up
    rincian (dasbor._rinci-biomotor); item yang belum pernah diuji tidak punya
    rincian, jadi barisnya bukan tautan. Bagian dari dasbor.biomotor.

    Tidak ada kode atlet di sini: layar ini hanya agregat (K-18).
--}}
@php
    $d = $k['desimal'];
    $satuan = $k['satuan'];
    $st = $k['status_item'];
    $elemen = $k['ada_data'] ? 'a' : 'div';
@endphp

<{{ $elemen }} class="sp-bio-ringkas" @if ($k['ada_data']) href="#kartu-{{ $k['id'] }}" data-buka-rinci aria-haspopup="dialog" @endif
     data-item="{{ $k['id'] }}" data-saring-baris
     data-kelompok="{{ $k['biomotor'] }}" data-status="{{ $st === null ? 'tanpa-pembanding' : $kodeStatus[$st] }}"
     data-arah="{{ $k['arah_item'] ?? 'tanpa-pembanding' }}" @unless ($k['aktif']) data-nonaktif @endunless>
    <span class="sp-bio-nama">
        <strong>{{ $k['nama'] }}</strong> <span class="sp-redup">{{ $satuan }}</span>
        @unless ($k['tinggi_baik'])
            <span class="sp-bio-tag">grafik dibalik</span>
        @endunless
        @if ($k['estimasi'])
            <span class="sp-bio-tag">≈ estimasi</span>
        @endif
    </span>

    <span class="sp-bio-rerata">
        @if (! $k['ada_data'])
            <span class="sp-redup">belum diuji</span>
        @else
            @foreach ($k['sisi'] as $sisi)
                <span>
                    @if ($namaSisi[$sisi] !== '')<span class="sp-redup">{{ $namaSisi[$sisi] }}</span> @endif
                    <strong>{{ $k['rerata'][$sisi] === null ? '-' : $f($k['rerata'][$sisi], $d) }}</strong>
                </span>
            @endforeach
        @endif
    </span>

    {{-- Sparkline memakai koordinat yang SAMA dengan grafik besar di pop-up: dihitung sekali di controller. --}}
    <span class="sp-bio-spark">
        @if ($k['ada_data'])
            <svg class="sp-sparkline" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}" aria-hidden="true" focusable="false">
                @foreach ($k['sisi'] as $sisi)
                    @foreach ($k['grafik']['ruas'][$sisi] as $ruas)
                        <polyline data-sisi="{{ $sisi }}" class="sp-grafik-garis" points="{{ $ruas }}" />
                    @endforeach
                    {{-- Titik besar = tes terakhir, supaya mata tahu ujung mana yang sekarang. --}}
                    @foreach (array_filter($k['grafik']['garis'][$sisi], fn ($t) => $t['y'] !== null) as $t)
                        <circle data-sisi="{{ $sisi }}" class="sp-grafik-titik" cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="{{ $loop->last ? 5 : 2.5 }}" />
                    @endforeach
                @endforeach
            </svg>
        @endif
    </span>

    <span class="sp-bio-ubah">
        @foreach ($k['sisi'] as $sisi)
            @php $p = $k['perubahan'][$sisi] ?? null; @endphp
            @if ($p === null)
                <span class="sp-redup">{{ $k['satu_sesi'] ? 'baru satu sesi' : '—' }}</span>
            @else
                <span class="sp-bio-gerak" data-perubahan="{{ $p['arah'] }}" data-status="{{ $kodeStatus[$p['status']] }}">
                    @if ($namaSisi[$sisi] !== ''){{ $namaSisi[$sisi] }} @endif{{ $teksPerubahan($k, $p) }}
                </span>
            @endif
        @endforeach
    </span>

    <span class="sp-bio-status">
        @if ($st !== null)
            <span class="sp-lencana {{ $pilStatus[$st][1] }}">{{ $pilStatus[$st][0] }}</span>
        @endif
        @if ($k['ada_data'])
            <span class="sp-bio-panah" aria-hidden="true">›</span>
        @endif
    </span>
</{{ $elemen }}>
