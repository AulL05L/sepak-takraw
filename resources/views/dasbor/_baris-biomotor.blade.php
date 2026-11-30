@php use App\Support\Biomotor\Sparkline; @endphp
{{--
    Satu item biomotor sebagai baris yang bisa dibuka: ringkasan di baris,
    grafik dan analisis saat dibuka. Bagian dari dasbor.biomotor.

    Tidak ada kode atlet di sini: layar ini hanya agregat (K-18).
--}}
@php
    $d = $k['desimal'];
    $satuan = $k['satuan'];
    $idKartu = 'kartu-'.$k['id'];
    $st = $k['status_item'];

    // Teks pengganti grafik: seluruh nilai per sesi, berurutan, termasuk sesi tanpa pengukuran.
    $barisSesi = [];
    foreach ($sesi as $s) {
        $bagian = [];
        foreach ($k['sisi'] as $sisi) {
            $v = $k['per_sesi'][$s['id']][$sisi] ?? null;
            $teks = $v === null ? 'tidak diuji' : $f($v, $d).' '.$satuan.' ('.$k['n_sesi'][$s['id']][$sisi].' atlet)';
            $bagian[] = ($namaSisi[$sisi] !== '' ? $namaSisi[$sisi].' ' : '').$teks;
        }
        $barisSesi[] = ['tanggal' => $s['tanggal']->translatedFormat('j M Y'), 'isi' => implode(' · ', $bagian)];
    }
    $ringkasan = 'Tren '.$k['nama'].', '.($k['tinggi_baik'] ? 'makin besar makin baik' : 'makin kecil makin baik').'. '
        .implode('; ', array_map(fn ($b) => $b['tanggal'].': '.$b['isi'], $barisSesi)).'.';

    // Rentang nilai untuk label sumbu grafik besar: yang terbaik di atas.
    $semua = collect($k['per_sesi'])->flatten()->filter(fn ($v) => $v !== null);
    $atas = $semua->isEmpty() ? null : ($k['tinggi_baik'] ? $semua->max() : $semua->min());
    $bawah = $semua->isEmpty() ? null : ($k['tinggi_baik'] ? $semua->min() : $semua->max());

    $teksPerubahan = function (array $p) use ($f, $d, $satuan) {
        if ($p['arah'] === 'tetap') {
            return '= tetap';
        }

        return ($p['naik'] ? '↑ +' : '↓ −').$f(abs($p['selisih']), $d).' '.$satuan
            .($p['persen'] === null ? '' : ' · ≈'.$f(abs($p['persen']), 0).'%');
    };
@endphp

<details class="sp-bio-item" id="{{ $idKartu }}" data-item="{{ $k['id'] }}" data-saring-baris
         data-kelompok="{{ $k['biomotor'] }}" data-status="{{ $st === null ? 'tanpa-pembanding' : $kodeStatus[$st] }}"
         data-arah="{{ $k['arah_item'] ?? 'tanpa-pembanding' }}" @unless ($k['aktif']) data-nonaktif @endunless>
    <summary class="sp-bio-ringkas">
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

        {{-- Sparkline memakai koordinat yang SAMA dengan grafik besar di bawah: dihitung sekali di controller. --}}
        <span class="sp-bio-spark">
            @if ($k['ada_data'])
                <svg class="sp-sparkline" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}" aria-hidden="true" focusable="false">
                    @foreach ($k['sisi'] as $sisi)
                        @foreach ($k['grafik']['ruas'][$sisi] as $ruas)
                            <polyline data-sisi="{{ $sisi }}" class="sp-grafik-garis" points="{{ $ruas }}" />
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
                    <span class="sp-arah" data-perubahan="{{ $p['arah'] }}" data-status="{{ $kodeStatus[$p['status']] }}">
                        @if ($namaSisi[$sisi] !== ''){{ $namaSisi[$sisi] }} @endif{{ $teksPerubahan($p) }}
                    </span>
                @endif
            @endforeach
        </span>

        <span class="sp-bio-status">
            @if ($st !== null)
                <span class="sp-lencana {{ $pilStatus[$st][1] }}">{{ $pilStatus[$st][0] }}</span>
            @endif
            <span class="sp-bio-panah" aria-hidden="true">▾</span>
        </span>
    </summary>

    <div class="sp-bio-isi">
        @if (! $k['ada_data'])
            <p class="sp-pesan">Belum pernah diuji.</p>
        @else
            <div class="sp-bio-grafik">
                @if ($k['bilateral'])
                    <p class="sp-kartu-biomotor-legenda">
                        <span class="sp-legenda-kanan">Kanan (garis penuh)</span>
                        <span class="sp-legenda-kiri">Kiri (garis putus-putus)</span>
                    </p>
                @endif
                <div class="sp-bio-grafik-bingkai">
                    <span class="sp-bio-sumbu sp-bio-sumbu-atas" aria-hidden="true">{{ $atas === null ? '' : $f($atas, $d) }}</span>
                    <span class="sp-bio-sumbu sp-bio-sumbu-bawah" aria-hidden="true">{{ $bawah === null ? '' : $f($bawah, $d) }}</span>
                    <svg class="sp-grafik" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}" role="img"
                         aria-labelledby="{{ $idKartu }}-judul" focusable="false" preserveAspectRatio="none">
                        <title id="{{ $idKartu }}-judul">{{ $ringkasan }}</title>
                        <line class="sp-grafik-dasar" x1="0" y1="{{ Sparkline::TINGGI - 1 }}" x2="{{ Sparkline::LEBAR }}" y2="{{ Sparkline::TINGGI - 1 }}" />
                        @foreach ($k['sisi'] as $sisi)
                            @foreach ($k['grafik']['ruas'][$sisi] as $ruas)
                                <polyline data-sisi="{{ $sisi }}" class="sp-grafik-garis" points="{{ $ruas }}" />
                            @endforeach
                            @foreach ($k['grafik']['garis'][$sisi] as $t)
                                @if ($t['y'] !== null)
                                    <circle data-sisi="{{ $sisi }}" class="sp-grafik-titik" cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                                @endif
                            @endforeach
                        @endforeach
                    </svg>
                </div>
                <ol class="sp-bio-sesi" aria-hidden="true">
                    @foreach ($sesi as $s)
                        <li><strong>{{ explode(',', $s['label'])[0] }}</strong> {{ $s['tanggal']->translatedFormat('j M') }}</li>
                    @endforeach
                </ol>
                <p class="sp-bantuan">{{ $k['tinggi_baik'] ? 'Makin besar makin baik' : 'Makin kecil makin baik' }}.</p>
            </div>

            <div class="sp-bio-analisis">
                <h4>Analisis</h4>
                <p>
                    Sesi {{ $k['terakhir']['tanggal']->translatedFormat('j M Y') }}, dari {{ $k['jumlah'] }} atlet.
                    @if ($k['satu_sesi'])
                        <strong>baru satu sesi</strong>, belum ada pembanding.
                    @endif
                </p>

                @unless ($k['satu_sesi'])
                    @php $namaLalu = $k['sebelumnya']['label'] ?? ''; $tglLalu = $k['sebelumnya']['tanggal']->translatedFormat('j M Y'); @endphp
                    @foreach ($k['sisi'] as $sisi)
                        @php
                            $pasang = $k['pasang'][$sisi];
                            $label = $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].': ' : '';
                            $nSisi = $k['n_sesi'][$k['terakhir']['id']][$sisi];
                            $p = $k['perubahan'][$sisi] ?? null;
                        @endphp
                        <p>
                            @if ($p !== null)
                                {{ $label }}Perubahan dibanding {{ $namaLalu }} ({{ $tglLalu }}):
                                @if ($p['arah'] === 'tetap')
                                    tidak berubah,
                                @else
                                    @php
                                        $waktu = ! $k['tinggi_baik'] && str_contains(mb_strtolower($satuan), 'detik');
                                        $kata = $waktu ? ($p['naik'] ? 'lebih lambat' : 'lebih cepat') : ($p['naik'] ? 'naik' : 'turun');
                                    @endphp
                                    rerata {{ $kata }}
                                    {{ $f(abs($p['selisih']), $d) }} {{ $satuan }}@if ($p['persen'] !== null) (≈{{ $f(abs($p['persen']), 0) }}%)@endif,
                                @endif
                                dihitung dari {{ $pasang }} atlet yang ikut kedua sesi.
                                @if ($pasang !== $nSisi)
                                    Perubahan dihitung hanya dari atlet yang mengikuti kedua sesi.
                                @endif
                            @elseif ($pasang === 0)
                                {{ $label }}Tanpa perubahan: tidak ada atlet yang ikut kedua sesi ({{ $tglLalu }} dan sesi terakhir).
                            @else
                                {{ $label }}Tanpa perubahan: hanya {{ $pasang }} atlet yang ikut kedua sesi ({{ $tglLalu }} dan sesi terakhir), minimal 2.
                            @endif
                        </p>
                    @endforeach

                    @if ($st !== null)
                        <p>
                            Tergolong {{ mb_strtolower(trim(mb_substr($pilStatus[$st][0], 2))) }}:
                            {{ $st === 'stabil' ? 'perubahan di bawah '.$f($ambangStabil, 0).'%' : 'perubahan '.$f($ambangStabil, 0).'% atau lebih' }}
                            (ambang sementara).
                            @if ($st === 'stabil')
                                Perubahan sekecil ini belum tentu berarti.
                            @endif
                        </p>
                    @endif
                @endunless

                @if ($k['asimetri'] !== null)
                    <p>
                        Selisih kanan-kiri {{ $f($k['asimetri'], 1) }}%
                        ({{ $k['asimetri'] >= $ambangAsimetri ? 'di atas ambang '.$f($ambangAsimetri, 0).'%, perlu dilihat' : 'di bawah ambang '.$f($ambangAsimetri, 0).'%' }}).
                    </p>
                @endif

                @if ($k['target'] !== null)
                    <p>
                        Dari target:
                        @foreach ($k['sisi'] as $sisi)
                            {{ $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].' ' : '' }}{{ $k['target'][$sisi] === null ? '—' : $f($k['target'][$sisi], 1).'%' }}{{ $loop->last ? '' : ' · ' }}
                        @endforeach
                        dari target (rerata tim).
                    </p>
                @endif

                <p><a href="{{ route('dasbor.ringkasan-tim') }}" class="sp-tautan-profil">Lihat per atlet ›</a></p>

                <details class="sp-kartu-biomotor-rinci">
                    <summary>Nilai per sesi</summary>
                    <dl>
                        @foreach ($barisSesi as $b)
                            <div>
                                <dt>{{ $b['tanggal'] }}</dt>
                                <dd>{{ $b['isi'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </details>

                <details class="sp-kartu-biomotor-rinci sp-kartu-biomotor-posisi">
                    <summary>Rerata per posisi</summary>
                    <ul>
                        @foreach ($k['posisi'] as $p)
                            <li>
                                <span>{{ $p['label'] }} · {{ $p['jumlah'] }} orang</span>
                                <span>
                                    @if (! $p['cukup'])
                                        terlalu sedikit untuk ditampilkan (minimal {{ $ambang }} atlet)
                                    @else
                                        @foreach ($k['sisi'] as $sisi)
                                            {{ $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].' ' : '' }}{{ $p['rerata'][$sisi] === null ? '-' : $f($p['rerata'][$sisi], $d) }}{{ $loop->last ? '' : ' · ' }}
                                        @endforeach
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </details>
            </div>
        @endif
    </div>
</details>
