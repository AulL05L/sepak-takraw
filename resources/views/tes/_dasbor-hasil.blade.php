{{--
    Dasbor hasil tes untuk pembaca yang tidak mengisi (atlet sendiri, pelatih
    teknik). Tiga lapis, dari ringkas ke rinci: rata-rata terhadap target,
    rata-rata per komponen fisik, lalu kartu tiap item. Semua batang memakai
    skala yang sama (120% target = penuh) dan warna ambang yang sama dengan
    layar lain: hijau 90% ke atas, kuning 75 sampai 90%, merah di bawah 75%.
    Butuh: $dasbor dari DasborHasilTes::buat().
--}}
@php
    use App\Support\Benchmark\Persentase;
    use App\Support\Tests\PresisiNilai;

    $ringkas = $dasbor['ringkas'];
    $skala = $dasbor['skala'];
    $persenTeks = fn (?float $p): string => $p === null ? '–' : number_format($p, 0, ',', '.').'%';
    $garis = fn (float $p): string => round($p / $skala * 100, 2).'%';
    $arahTeks = ['membaik' => ['▲', 'Membaik'], 'tetap' => ['→', 'Tetap'], 'memburuk' => ['▼', 'Menurun']];

    // Cincin rata-rata: keliling lingkaran r=52.
    $keliling = 2 * M_PI * 52;
    $isiCincin = $ringkas['rata'] === null ? 0 : min($ringkas['rata'], 100) / 100 * $keliling;
@endphp

<div class="sp-hasil-dasbor mt-5">
    {{-- 1. Ringkasan --}}
    <section class="sp-hasil-atas" aria-label="Ringkasan hasil tes">
        <div class="sp-kartu sp-hasil-cincin-kartu">
            <svg class="sp-hasil-cincin" viewBox="0 0 140 140" role="img"
                 aria-label="Rata-rata {{ $persenTeks($ringkas['rata']) }} dari target">
                <circle class="sp-hasil-cincin-alas" cx="70" cy="70" r="52" />
                @if ($ringkas['rata'] !== null)
                    <circle class="sp-hasil-cincin-isi" data-warna="{{ $ringkas['warnaRata'] }}" cx="70" cy="70" r="52"
                            stroke-dasharray="{{ round($isiCincin, 2) }} {{ round($keliling, 2) }}" transform="rotate(-90 70 70)" />
                @endif
                <text class="sp-hasil-cincin-angka" x="70" y="72" text-anchor="middle">{{ $persenTeks($ringkas['rata']) }}</text>
                <text class="sp-hasil-cincin-teks" x="70" y="92" text-anchor="middle">dari target</text>
            </svg>
            <div>
                <span class="sp-kartu-ringkas-label">Rata-rata semua item</span>
                <p class="sp-hasil-kalimat">
                    @if ($ringkas['rata'] === null)
                        Belum ada hasil yang bisa dibandingkan dengan target.
                    @elseif ($ringkas['warnaRata'] === 'hijau')
                        Sudah di zona hijau. Pertahankan.
                    @elseif ($ringkas['warnaRata'] === 'kuning')
                        Mendekati target. Masih ada ruang untuk naik.
                    @else
                        Masih jauh dari target. Fokus pada item berwarna merah.
                    @endif
                </p>
                <p class="sp-redup sp-hasil-kecil">{{ $ringkas['diisi'] }} dari {{ $ringkas['jumlah'] }} item sudah dites.</p>
            </div>
        </div>

        <ul class="sp-hasil-hitung" aria-label="Jumlah item per warna">
            @foreach (['hijau' => ['✓', 'Sudah dekat target', '90% ke atas'], 'kuning' => ['!', 'Perlu ditingkatkan', '75 sampai 90%'], 'merah' => ['✕', 'Masih jauh', 'di bawah 75%']] as $w => [$simbol, $judul, $batas])
                <li class="sp-hasil-hitung-kartu" data-warna="{{ $w }}">
                    <span class="sp-hasil-hitung-angka">{{ $ringkas['warna'][$w] }}</span>
                    <span><strong>{{ $simbol }} {{ $judul }}</strong><br><span class="sp-redup">item, {{ $batas }}</span></span>
                </li>
            @endforeach
        </ul>

        @if (array_sum($ringkas['arah']) > 0)
            <div class="sp-kartu sp-hasil-arah">
                <span class="sp-kartu-ringkas-label">Dibanding tes sebelumnya</span>
                <div class="sp-hasil-arah-baris">
                    @foreach ($arahTeks as $a => [$simbol, $judul])
                        <span class="sp-hasil-arah-pil" data-arah="{{ $a }}"><strong>{{ $simbol }} {{ $ringkas['arah'][$a] }}</strong> {{ mb_strtolower($judul) }}</span>
                    @endforeach
                </div>
                <div class="sp-hasil-arah-bar" aria-hidden="true">
                    @foreach (['membaik', 'tetap', 'memburuk'] as $a)
                        @if ($ringkas['arah'][$a] > 0)
                            <span data-arah="{{ $a }}" style="flex: {{ $ringkas['arah'][$a] }}"></span>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif
    </section>

    {{-- 2. Per komponen fisik --}}
    @if ($dasbor['komponen'] !== [])
        <section class="sp-kartu sp-hasil-komponen mt-4" aria-labelledby="judul-komponen">
            <h2 id="judul-komponen" class="sp-hari-subjudul">Per komponen fisik</h2>
            <ul>
                @foreach ($dasbor['komponen'] as $k)
                    <li>
                        <span class="sp-hasil-komponen-nama">{{ $k['nama'] }}</span>
                        <span class="sp-hasil-bar" role="img" aria-label="{{ $k['nama'] }}: {{ $persenTeks($k['persen']) }} dari target">
                            <span class="sp-hasil-bar-isi" data-warna="{{ $k['warna'] }}" style="width: {{ round($k['lebar'], 2) }}%"></span>
                            <span class="sp-hasil-bar-garis" style="left: {{ $garis(Persentase::SETARA) }}"></span>
                        </span>
                        <strong class="sp-hasil-komponen-angka" data-warna="{{ $k['warna'] }}">{{ $persenTeks($k['persen']) }}</strong>
                    </li>
                @endforeach
            </ul>
            <p class="sp-redup sp-hasil-kecil">Garis putih tipis = 100% target. Batang dihitung dari rata-rata item di komponen itu.</p>
        </section>
    @endif

    {{-- 3. Kartu tiap item --}}
    <h2 class="sp-hari-subjudul mt-6">Hasil per item</h2>
    <div class="sp-hasil-grid mt-3">
        @foreach ($dasbor['item'] as $i)
            <article class="sp-hasil-item" data-warna="{{ $i['warna'] ?? 'kosong' }}" @if (count($i['sisi']) > 1) data-sisi @endif>
                <span class="sp-tes-item-kelompok">{{ $i['kelompok'] }}</span>
                <h3 class="sp-hasil-item-nama">{{ $i['nama'] }}</h3>

                @foreach ($i['sisi'] as $s)
                    <div class="sp-hasil-sisi">
                        @if ($s['label'])
                            <span class="sp-hasil-sisi-label">{{ $s['label'] }}</span>
                        @endif
                        @if ($s['nilai'] === null)
                            <p class="sp-redup sp-hasil-kosong">Belum dites</p>
                        @else
                            <p class="sp-hasil-nilai">
                                <strong>{{ PresisiNilai::teks($s['nilai'], $i['satuan']) }}</strong>
                                <span class="sp-redup">{{ $i['satuan'] }}</span>
                                @if ($s['persen'] !== null)
                                    <span class="sp-hasil-persen" data-warna="{{ $s['warna'] }}">{{ $persenTeks($s['persen']) }}</span>
                                @endif
                            </p>
                            @if ($s['persen'] !== null)
                                <span class="sp-hasil-bar sp-hasil-bar-kecil" aria-hidden="true">
                                    <span class="sp-hasil-bar-isi" data-warna="{{ $s['warna'] }}" style="width: {{ round($s['lebar'], 2) }}%"></span>
                                    <span class="sp-hasil-bar-garis" style="left: {{ $garis(Persentase::SETARA) }}"></span>
                                </span>
                            @endif
                            @if ($s['arah'] !== null)
                                <p class="sp-hasil-ubah" data-arah="{{ $s['arah'] }}">
                                    {{ $arahTeks[$s['arah']][0] }} {{ $arahTeks[$s['arah']][1] }}
                                    <span class="sp-redup">dari {{ PresisiNilai::teks($s['sebelum'], $i['satuan']) }} ({{ $s['sesiSebelum'] }})</span>
                                </p>
                            @endif
                        @endif
                    </div>
                @endforeach

                <p class="sp-hasil-target sp-redup">
                    @if ($i['target'] === null)
                        Belum ada target
                    @else
                        Target {{ PresisiNilai::teks($i['target'], $i['satuan']) }} {{ $i['satuan'] }}
                        &middot; {{ $i['tinggiBaik'] ? 'makin tinggi makin baik' : 'makin kecil makin baik' }}
                    @endif
                </p>
                @if (isset($i['extra']['max']))
                    <p class="sp-hasil-target sp-redup">
                        Tertinggi {{ number_format($i['extra']['max'], 1, ',', '.') }} W,
                        terendah {{ number_format($i['extra']['min'], 1, ',', '.') }} W
                    </p>
                @endif
            </article>
        @endforeach
    </div>
</div>
