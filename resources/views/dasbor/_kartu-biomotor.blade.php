@php use App\Support\Biomotor\Sparkline; @endphp
@php
    $d = $k['desimal'];
    $satuan = $k['satuan'];
    $idKartu = 'kartu-'.$k['id'];

    // Teks pengganti grafik: seluruh nilai per sesi, berurutan, termasuk sesi tanpa pengukuran.
    $barisSesi = [];
    foreach ($sesi as $n => $s) {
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
@endphp

<article class="sp-kartu sp-kartu-biomotor" data-item="{{ $k['id'] }}" @unless ($k['aktif']) data-nonaktif @endunless>
    <header>
        <h2 class="sp-kartu-biomotor-nama">{{ $k['nama'] }}</h2>
        <p class="sp-kartu-biomotor-meta">
            {{ $k['biomotor'] }} · {{ $satuan }} ·
            <span>{{ $k['tinggi_baik'] ? 'Makin besar makin baik' : 'Makin kecil makin baik' }}</span>
        </p>
    </header>

    @if (! $k['ada_data'])
        <p class="sp-pesan mt-3">Belum pernah diuji.</p>
    @else
        <div class="sp-kartu-biomotor-angka">
            @foreach ($k['sisi'] as $sisi)
                <div>
                    <span class="sp-nilai">{{ $k['rerata'][$sisi] === null ? '-' : $f($k['rerata'][$sisi], $d) }}</span>
                    <span class="sp-label">
                        Rata-rata{{ $namaSisi[$sisi] !== '' ? ' '.strtolower($namaSisi[$sisi]) : '' }} · {{ $satuan }}
                    </span>
                    @php $p = $k['perubahan'][$sisi] ?? null; @endphp
                    @if ($p !== null)
                        <span class="sp-lencana {{ $lencana[$p['arah']] }}" data-perubahan="{{ $p['arah'] }}">
                            @if ($p['arah'] === 'tetap')
                                = tetap
                            @else
                                {{ $p['naik'] ? '↑' : '↓' }} {{ $p['naik'] ? '+' : '−' }}{{ $f(abs($p['selisih']), $d) }} · {{ $p['arah'] }}
                            @endif
                        </span>
                    @endif
                </div>
            @endforeach
        </div>

        <p class="sp-kartu-biomotor-konteks">
            Sesi {{ $k['terakhir']['tanggal']->translatedFormat('j M Y') }}, dari {{ $k['jumlah'] }} atlet.
            @if ($k['satu_sesi'])
                <strong>baru satu sesi</strong>, belum ada pembanding.
            @else
                @php $tglLalu = $k['sebelumnya']['tanggal']->translatedFormat('j M Y'); @endphp
                @foreach ($k['sisi'] as $sisi)
                    @php
                        $pasang = $k['pasang'][$sisi];
                        $label = $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].': ' : '';
                        $nSisi = $k['n_sesi'][$k['terakhir']['id']][$sisi];
                    @endphp
                    <br>
                    @if (isset($k['perubahan'][$sisi]))
                        {{ $label }}Perubahan dibanding {{ $tglLalu }}, dihitung dari {{ $pasang }} atlet yang ikut kedua sesi.
                        @if ($pasang !== $nSisi)
                            Perubahan dihitung hanya dari atlet yang mengikuti kedua sesi.
                        @endif
                    @elseif ($pasang === 0)
                        {{ $label }}Tanpa perubahan: tidak ada atlet yang ikut kedua sesi ({{ $tglLalu }} dan sesi terakhir).
                    @else
                        {{ $label }}Tanpa perubahan: hanya {{ $pasang }} atlet yang ikut kedua sesi ({{ $tglLalu }} dan sesi terakhir), minimal 2.
                    @endif
                @endforeach
            @endif
            {{-- Kalimat "garis memakai semua atlet hadir, perubahan hanya yang
                 ikut kedua sesi" dulu diulang di ketujuh belas kartu. Ia fakta
                 tingkat halaman, bukan fakta kartu, jadi kini ditulis sekali di
                 keterangan atas layar. --}}
        </p>

        <svg class="sp-grafik" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}" role="img"
             aria-labelledby="{{ $idKartu }}-judul" focusable="false">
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

        @if ($k['bilateral'])
            <p class="sp-kartu-biomotor-legenda">
                <span class="sp-legenda-kanan">Kanan (garis penuh)</span>
                <span class="sp-legenda-kiri">Kiri (garis putus-putus)</span>
            </p>
        @endif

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

        {{--
            Rerata per posisi dilipat. Ia tetap ada dan tetap terbaca pembaca
            layar, tetapi yang dicari pelatih saat memindai tujuh belas kartu
            adalah angka tim dan arahnya; rincian per posisi dibuka saat satu
            item memang sedang ditelusuri. Tujuh belas kali blok ini terbuka
            menambah sekitar seribu tujuh ratus piksel gulungan.
        --}}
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
    @endif
</article>
