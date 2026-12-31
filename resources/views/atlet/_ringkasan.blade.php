{{--
    Ringkasan profil atlet: empat hal yang paling sering ditanyakan, masing-
    masing satu kalimat yang bisa langsung dipahami dan satu tindak lanjut.
    Angka rinci tetap ada di tab kategorinya. Bagian dari atlet.detail.
--}}
@php
    $hariIni = $readiness['hari'][count($readiness['hari']) - 1];
    $empatBelas = collect($readiness['hari']);
    $nMerah = $empatBelas->where('kunci', 'merah')->count();
    $nKuning = $empatBelas->where('kunci', 'kuning')->count();

    // ACWR dibaca dengan zona yang umum dipakai: 0,8-1,3 sesuai, di atas 1,5 lonjakan.
    $acwr = $beban['acwr'];
    [$zonaAcwr, $kataAcwr] = match (true) {
        $acwr === null => ['', 'belum cukup riwayat (butuh 28 hari)'],
        $acwr > 1.5 => ['merah', 'beban melonjak dibanding biasanya'],
        $acwr > 1.3 => ['kuning', 'sedikit di atas biasanya'],
        $acwr < 0.8 => ['kuning', 'di bawah biasanya'],
        default => ['hijau', 'sesuai kebiasaan 4 minggu terakhir'],
    };

    $sumbuNilai = collect($radar['sumbu'])->where('status', 'nilai');
    $rerataTes = $sumbuNilai->isEmpty() ? null : $sumbuNilai->avg('persen');
    $terlemah = $sumbuNilai->sortBy('persen')->filter(fn ($s) => $s['persen'] < 75)->take(3);
    $timpang = collect($asimetri)->where('ditandai', true);

    $kelas = ['merah' => 'sp-lencana-merah', 'kuning' => 'sp-lencana-kuning', 'hijau' => 'sp-lencana-hijau'];
    $bisaKelola = auth()->user()->can('update', $athlete);
@endphp

{{-- Arah pemulihan: tindak lanjut utama dari pemantauan harian, lalu riwayat tujuh harinya. --}}
@if ($pemulihan['hariIni'] !== null)
    @include('pemulihan._arah', ['arah' => $pemulihan['hariIni'], 'idArah' => 'profil'])
@endif
<div class="sp-arah-riwayat mb-4" aria-label="Arah pemulihan tujuh hari terakhir">
    <span class="sp-kartu-ringkas-label">Arah pemulihan, 7 hari terakhir</span>
    <ol>
        @foreach ($pemulihan['riwayat'] as $h)
            <li data-arah="{{ $h['arah'] ?? 'kosong' }}" title="{{ $h['label'] }}">
                <span class="sp-arah-riwayat-hari">{{ $h['tanggal']->translatedFormat('D') }}</span>
                <span class="sp-arah-riwayat-label">{{ $h['label'] }}</span>
            </li>
        @endforeach
    </ol>
</div>

<div class="sp-grid-dua">
    {{-- Kesiapan --}}
    <section class="sp-kartu-ringkas sp-ringkas-profil" aria-labelledby="r-kesiapan">
        <span id="r-kesiapan" class="sp-kartu-ringkas-label">Kesiapan hari ini</span>
        <strong class="sp-kartu-ringkas-nilai">
            @if ($hariIni['skor'] === null)
                ○ Belum mengisi
            @else
                <span class="sp-lencana {{ $kelas[$hariIni['kunci']] ?? '' }}">{{ $hariIni['label'] }}</span>
                <span class="sp-redup">skor {{ $f($hariIni['skor'], 2) }}</span>
            @endif
        </strong>
        <p class="sp-kartu-ringkas-teks">
            Terisi {{ $readiness['terisi'] }} dari 14 hari terakhir
            @if ($nMerah + $nKuning > 0)
                &middot; {{ $nMerah }} hari merah, {{ $nKuning }} hari kuning
            @endif
        </p>
        <div class="sp-tindak">
            <a href="#tab-kesiapan" class="sp-tautan-profil" data-ke-tab="kesiapan">Lihat 14 hari ›</a>
            @if ($hariIni['skor'] === null)
                @can('createOnBehalf', [\App\Models\ReadinessEntry::class, $athlete])
                    <a href="/readiness/atlet/{{ $athlete->id }}" class="sp-tautan-profil">Isi kesiapan untuknya ›</a>
                @endcan
                @if (auth()->user()->athlete_id === $athlete->id)
                    <a href="{{ route('readiness.create') }}" class="sp-tautan-profil">Isi kesiapan sekarang ›</a>
                @endif
            @endif
        </div>
    </section>

    {{-- Beban --}}
    <section class="sp-kartu-ringkas sp-ringkas-profil" aria-labelledby="r-beban">
        <span id="r-beban" class="sp-kartu-ringkas-label">Beban latihan 7 hari</span>
        <strong class="sp-kartu-ringkas-nilai">{{ number_format($beban['total'], 0, ',', '.') }} <span class="sp-redup">AU</span></strong>
        <p class="sp-kartu-ringkas-teks">
            @if ($zonaAcwr !== '')
                <span class="sp-lencana {{ $kelas[$zonaAcwr] }}">{{ $zonaAcwr === 'hijau' ? '●' : '▲' }} {{ ucfirst($kataAcwr) }}</span>
            @else
                Perbandingan dengan biasanya: {{ $kataAcwr }}.
            @endif
        </p>
        <div class="sp-tindak">
            <a href="#tab-beban" class="sp-tautan-profil" data-ke-tab="beban">Lihat rincian beban ›</a>
            <a href="{{ route('latihan.index') }}" class="sp-tautan-profil">Sesi latihan ›</a>
        </div>
    </section>

    {{-- Tes terakhir --}}
    <section class="sp-kartu-ringkas sp-ringkas-profil" aria-labelledby="r-tes">
        <span id="r-tes" class="sp-kartu-ringkas-label">Tes terakhir{{ $radar['sesi'] ? ' · '.explode(' · ', $radar['sesi'])[0] : '' }}</span>
        @if ($rerataTes === null && $kartu !== [])
            <strong class="sp-kartu-ringkas-nilai">{{ count($kartu) }} tes tercatat</strong>
            @if ($athlete->gender === null && collect($radar['sumbu'])->contains('status', 'belum_ada_acuan'))
                <p class="sp-kartu-ringkas-teks">Putra atau putri belum diisi, jadi targetnya belum bisa dipilih. Isi dulu di data atlet supaya persennya muncul.</p>
            @else
                <p class="sp-kartu-ringkas-teks">Targetnya belum ada, jadi belum ada persen. Hasil dan perubahannya tetap bisa dilihat.</p>
            @endif
        @elseif ($rerataTes === null)
            <strong class="sp-kartu-ringkas-nilai">Belum ada hasil tes</strong>
        @else
            <strong class="sp-kartu-ringkas-nilai">{{ $f($rerataTes, 1) }}% <span class="sp-redup">dari target</span></strong>
            <p class="sp-kartu-ringkas-teks">
                @if ($terlemah->isEmpty())
                    <span class="sp-teks-hijau">● Tidak ada tes di bawah 75% dari target.</span>
                @else
                    Perlu dikejar:
                    @foreach ($terlemah as $s)
                        <strong>{{ $s['nama'] }}</strong> ({{ $f($s['persen'], 0) }}%){{ $loop->last ? '.' : ',' }}
                    @endforeach
                @endif
            </p>
        @endif
        <div class="sp-tindak">
            <a href="#tab-tes" class="sp-tautan-profil" data-ke-tab="tes">Lihat hasil tes ›</a>
            @if ($bisaKelola && $radar['sesi_id'])
                <a href="/tes/{{ $radar['sesi_id'] }}/atlet/{{ $athlete->id }}" class="sp-tautan-profil">Isi / ubah hasil tes ›</a>
            @endif
        </div>
    </section>

    {{-- Keseimbangan kanan-kiri --}}
    <section class="sp-kartu-ringkas sp-ringkas-profil" aria-labelledby="r-asimetri">
        <span id="r-asimetri" class="sp-kartu-ringkas-label">Keseimbangan kanan-kiri</span>
        @if ($asimetri === [])
            <strong class="sp-kartu-ringkas-nilai">Belum ada data</strong>
        @elseif ($timpang->isEmpty())
            <strong class="sp-kartu-ringkas-nilai sp-teks-hijau">● Seimbang</strong>
            <p class="sp-kartu-ringkas-teks">Semua item dua sisi di bawah batas selisih.</p>
        @else
            <strong class="sp-kartu-ringkas-nilai">▲ {{ $timpang->count() }} item timpang</strong>
            <p class="sp-kartu-ringkas-teks">
                @foreach ($timpang as $a)
                    <strong>{{ $a['nama'] }}</strong>: sisi {{ $a['lemah'] }} lebih lemah {{ $f($a['persen'], 0) }}%{{ $loop->last ? '.' : ';' }}
                @endforeach
            </p>
        @endif
        <div class="sp-tindak">
            <a href="#tab-tes" class="sp-tautan-profil" data-ke-tab="tes">Lihat rinciannya ›</a>
        </div>
    </section>
</div>
