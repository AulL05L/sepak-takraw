@php use App\Support\Tests\SesiTes; @endphp
{{--
    Rincian satu tes sebagai pop-up (<dialog>). Dibuka dari grafik target, dari
    tombol tes tanpa target, dan dari baris tabel lewat data-buka-rinci di
    app.js. Diletakkan di luar lipatan tabel: <dialog> di dalam <details> yang
    tertutup tidak akan tampil. Tanpa JavaScript isinya tampil biasa di bawah.

    Tidak memakai p.sp-bantuan: tombol ⓘ membuka panel di luar pop-up, jadi
    panelnya akan tertutup oleh pop-up ini.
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
        $barisSesi[] = ['tanggal' => SesiTes::sebut($s), 'isi' => implode(' · ', $bagian)];
    }
    $ringkasan = 'Tren '.$k['nama'].', '.($k['tinggi_baik'] ? 'makin besar makin baik' : 'makin kecil makin baik').'. '
        .implode('; ', array_map(fn ($b) => $b['tanggal'].': '.$b['isi'], $barisSesi)).'.';
@endphp

<dialog class="sp-rinci" id="{{ $idKartu }}" aria-labelledby="{{ $idKartu }}-nama" data-rinci>
    <header class="sp-rinci-kepala">
        <div>
            <h2 id="{{ $idKartu }}-nama">{{ $k['nama'] }}</h2>
            <p class="sp-redup">
                {{ $k['biomotor'] }} &middot; {{ $k['tinggi_baik'] ? 'Makin besar makin baik' : 'Makin kecil makin baik' }}
                @if ($k['estimasi'])
                    <span class="sp-bio-tag">≈ estimasi</span>
                @endif
            </p>
        </div>
        <button type="button" class="sp-tombol sp-tombol-garis" data-tutup-rinci>Tutup</button>
    </header>

    <div class="sp-rinci-isi">
        <dl class="sp-rinci-angka">
            <div>
                <dt>Rata-rata tim</dt>
                @foreach ($k['sisi'] as $sisi)
                    <dd>
                        @if ($namaSisi[$sisi] !== '')<span class="sp-redup sp-rinci-sisi">{{ $namaSisi[$sisi] }}</span> @endif
                        <strong>{{ $k['rerata'][$sisi] === null ? '-' : $f($k['rerata'][$sisi], $d) }}</strong> {{ $satuan }}
                    </dd>
                @endforeach
            </div>
            <div>
                <dt>Jarak ke target</dt>
                @if ($k['target'] === null)
                    <dd class="sp-redup">belum punya target</dd>
                @else
                    @foreach ($k['sisi'] as $sisi)
                        @php $persen = $k['target'][$sisi]; $warna = App\Support\Benchmark\Persentase::warna($persen); @endphp
                        <dd class="sp-peta-angka" @if ($warna) data-warna="{{ $warna }}" @endif>
                            @if ($namaSisi[$sisi] !== '')<span class="sp-redup sp-rinci-sisi">{{ $namaSisi[$sisi] }}</span> @endif
                            @if ($persen === null)
                                belum ada
                            @else
                                <span aria-hidden="true">{{ $simbolTarget[$warna] }}</span> <strong>{{ $f($persen, 0) }}%</strong> dari target
                            @endif
                        </dd>
                    @endforeach
                @endif
            </div>
            <div>
                <dt>Perubahan{{ $sesiBanding && ! $k['satu_sesi'] ? ' dari '.$pendek($namaPembanding) : '' }}</dt>
                @foreach ($k['sisi'] as $sisi)
                    @php $p = $k['perubahan'][$sisi] ?? null; @endphp
                    @if ($p === null)
                        <dd class="sp-redup">{{ $k['satu_sesi'] ? 'baru satu sesi' : 'belum bisa dihitung' }}</dd>
                    @else
                        <dd class="sp-bio-gerak" data-status="{{ $kodeStatus[$p['status']] }}">
                            @if ($namaSisi[$sisi] !== '')<span class="sp-redup sp-rinci-sisi">{{ $namaSisi[$sisi] }}</span> @endif
                            <strong>{{ $teksPerubahan($k, $p) }}</strong>
                        </dd>
                    @endif
                @endforeach
            </div>
        </dl>

        @include('partials.grafik-tren', [
            'seri' => collect($k['sisi'])->mapWithKeys(fn ($s) => [$s => array_map(fn ($x) => $k['per_sesi'][$x['id']][$s] ?? null, $sesi)])->all(),
            'tinggiBaik' => $k['tinggi_baik'],
            'desimal' => $d,
        ])

        <div class="sp-bio-analisis">
            <h3>Analisis</h3>
            @if ($k['satu_sesi'])
                <p><strong>baru satu sesi</strong>, belum ada pembanding.</p>
            @endif
            @if ($st !== null)
                <p>
                    Tergolong {{ mb_strtolower(trim(mb_substr($pilStatus[$st][0], 2))) }}:
                    {{ $st === 'stabil' ? 'perubahan di bawah '.$f($ambangStabil, 0).'%' : 'perubahan '.$f($ambangStabil, 0).'% atau lebih' }}
                    (batas sementara).
                    @if ($st === 'stabil')
                        Perubahan sekecil ini belum tentu berarti.
                    @endif
                </p>
            @endif
            @if ($k['asimetri'] !== null)
                <p>
                    Selisih kanan-kiri {{ $f($k['asimetri'], 1) }}%
                    ({{ $k['asimetri'] >= $ambangAsimetri ? 'di atas batas '.$f($ambangAsimetri, 0).'%, perlu dilihat' : 'di bawah batas '.$f($ambangAsimetri, 0).'%' }}).
                </p>
            @endif
            <p><a href="{{ route('dasbor.ringkasan-tim') }}" class="sp-tautan-profil">Lihat per atlet ›</a></p>

            <details class="sp-kartu-biomotor-rinci">
                <summary>Cara menghitungnya</summary>
                <p>Sesi {{ SesiTes::sebut($k['terakhir']) }}, dari {{ $k['jumlah'] }} atlet.</p>
                @unless ($k['satu_sesi'])
                    @php $namaLalu = $k['sebelumnya']['label'] ?? ''; $tglLalu = SesiTes::sebut($k['sebelumnya']); @endphp
                    @foreach ($k['sisi'] as $sisi)
                        @php
                            $pasang = $k['pasang'][$sisi];
                            $label = $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].': ' : '';
                            $nSisi = $k['n_sesi'][$k['terakhir']['id']][$sisi];
                            $p = $k['perubahan'][$sisi] ?? null;
                        @endphp
                        <p>
                            @if ($p !== null)
                                {{ $label }}Perubahan dibanding {{ $namaLalu }}{{ $k['sebelumnya']['perkiraan'] ? '' : ' ('.$tglLalu.')' }}:
                                @if ($p['arah'] === 'tetap')
                                    tidak berubah,
                                @else
                                    @php
                                        $waktu = ! $k['tinggi_baik'] && str_contains(mb_strtolower($satuan), 'detik');
                                        $kata = $waktu ? ($p['naik'] ? 'lebih lambat' : 'lebih cepat') : ($p['naik'] ? 'naik' : 'turun');
                                    @endphp
                                    rata-rata {{ $kata }}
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
                @endunless
            </details>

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
                <summary>Rata-rata per posisi</summary>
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
    </div>
</dialog>
