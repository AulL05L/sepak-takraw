{{--
    Radar profil atlet terhadap benchmark (spesifikasi 10.2). Gambarnya hanya
    memuat garis yang boleh dilihat pembacanya: untuk atlet di profilnya sendiri
    tidak ada garis rerata tim, dan teks pembaca layar disusun dari daftar garis
    yang SAMA dengan yang digambar, jadi keduanya tidak bisa berselisih (D-38).
    Tabel di sebelahnya memuat angka tiap sumbu, supaya bentuknya tidak
    bergantung pada warna atau ketajaman mata.
--}}
@php
    use App\Support\Benchmark\Persentase;
    use App\Support\Benchmark\Radar;

    $sumbu = $radar['sumbu'];
    $jumlah = count($sumbu);
    $pusat = Radar::LEBAR / 2;

    $frasa = [
        'belum_diuji' => 'belum diuji',
        'belum_ada_acuan' => 'belum ada acuan',
        'tidak_dihitung' => 'tidak terhitung',
    ];

    // Daftar garis yang digambar. Rerata tim hanya masuk bila pembaca berhak
    // DAN ada sumbu yang punya rerata; sumbernya data yang dikirim controller.
    $persenAtlet = array_map(fn (array $s) => $s['persen'], $sumbu);
    $persenTim = array_map(fn (array $s) => $s['persenTim'], $sumbu);
    $adaTim = $radar['bolehTim'] && count(array_filter($persenTim, fn ($p) => $p !== null)) > 0;
    $nTim = array_column(array_filter($sumbu, fn (array $s) => $s['persenTim'] !== null), 'nTim');
    $teksNTim = $nTim === [] ? '' : (min($nTim) === max($nTim)
        ? 'dari '.min($nTim).' atlet'
        : 'dari '.min($nTim).' sampai '.max($nTim).' atlet per sumbu');

    // Teks pembaca layar: tiap sumbu dan tiap garis yang digambar.
    $bagian = [];
    foreach ($sumbu as $n => $s) {
        $isi = $s['persen'] !== null
            ? 'atlet '.$f($s['persen'], 1).' persen dari benchmark'
            : 'atlet '.$frasa[$s['status']];
        if ($adaTim) {
            $isi .= $s['persenTim'] !== null
                ? ', rerata tim '.$f($s['persenTim'], 1).' persen dari '.$s['nTim'].' atlet'
                : ', rerata tim tidak ada nilai';
        }
        $bagian[] = ($n + 1).'. '.$s['nama'].': '.$isi;
    }
    $judul = 'Radar '.$athlete->label.' terhadap benchmark, '.$radar['sesi'].'. Skala 0 sampai '.$f(Radar::SKALA_MAKS, 0).' persen, cincin benchmark di '.$f(Persentase::SETARA, 0).' persen. '
        .'Garis yang digambar: garis atlet'.($adaTim ? ', garis rerata tim' : '').', dan cincin benchmark. '
        .implode('; ', $bagian).'.';

    $ruasAtlet = Radar::ruas($persenAtlet);
    $ruasTim = $adaTim ? Radar::ruas($persenTim) : [];
@endphp

<section data-radar-bagian aria-labelledby="judul-radar">
    <h2 class="sp-kepala-bagian mt-8" id="judul-radar">Radar terhadap benchmark</h2>
    <p class="sp-bantuan">
        Sesi: <strong>{{ $radar['sesi'] }}</strong>, sesi terakhir yang punya nilai atlet ini.
        Makin jauh dari pusat makin baik, untuk setiap item; item "makin kecil makin baik" sudah dibalik.
        Cincin putus-putus adalah benchmark ({{ $f(Persentase::SETARA, 0) }}%).
    </p>

    <div class="sp-radar mt-3">
        <div class="sp-radar-gambar">
            <svg class="sp-radar-svg" data-radar viewBox="0 0 {{ Radar::LEBAR }} {{ Radar::TINGGI }}" role="img"
                 aria-labelledby="radar-judul" focusable="false">
                <title id="radar-judul">{{ $judul }}</title>

                @foreach ([40, 80, Radar::SKALA_MAKS] as $cincin)
                    <circle class="sp-radar-cincin" cx="{{ $pusat }}" cy="{{ $pusat }}" r="{{ round(Radar::jarak($cincin), 1) }}" />
                @endforeach
                @for ($n = 0; $n < $jumlah; $n++)
                    @php $ujung = Radar::titik($n, $jumlah, Radar::SKALA_MAKS); @endphp
                    <line class="sp-radar-sumbu" x1="{{ $pusat }}" y1="{{ $pusat }}" x2="{{ $ujung['x'] }}" y2="{{ $ujung['y'] }}" />
                @endfor

                <circle class="sp-radar-benchmark" data-garis="benchmark" cx="{{ $pusat }}" cy="{{ $pusat }}" r="{{ round(Radar::jarak(Persentase::SETARA), 1) }}" />

                @foreach ($ruasTim as $ruas)
                    <polyline class="sp-radar-tim" data-garis="tim" points="{{ $ruas }}" />
                @endforeach
                @if ($adaTim)
                    @foreach ($persenTim as $n => $p)
                        @if ($p !== null)
                            @php $t = Radar::titik($n, $jumlah, $p); @endphp
                            <rect class="sp-radar-titik-tim" x="{{ $t['x'] - 3 }}" y="{{ $t['y'] - 3 }}" width="6" height="6" transform="rotate(45 {{ $t['x'] }} {{ $t['y'] }})" />
                        @endif
                    @endforeach
                @endif

                @foreach ($ruasAtlet as $ruas)
                    <polyline class="sp-radar-atlet" data-garis="atlet" points="{{ $ruas }}" />
                @endforeach
                @foreach ($persenAtlet as $n => $p)
                    @if ($p !== null)
                        @php $t = Radar::titik($n, $jumlah, $p); @endphp
                        <circle class="sp-radar-titik-atlet" cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3.5" />
                    @endif
                @endforeach

                @for ($n = 0; $n < $jumlah; $n++)
                    @php $e = Radar::etiket($n, $jumlah); @endphp
                    <text class="sp-radar-nomor" x="{{ $e['x'] }}" y="{{ $e['y'] }}">{{ $n + 1 }}</text>
                @endfor
            </svg>

            <p class="sp-radar-kunci">
                <span class="sp-radar-kunci-atlet">Atlet (garis penuh, titik bulat)</span>
                <span class="sp-radar-kunci-benchmark">Benchmark {{ $f(Persentase::SETARA, 0) }}% (putus-putus)</span>
                @if ($adaTim)
                    <span class="sp-radar-kunci-tim">Rerata tim (titik-titik, belah ketupat)</span>
                @endif
            </p>
        </div>

        <div class="sp-radar-angka">
            <div>
                <table class="sp-radar-tabel">
                    <caption class="sr-only">Nilai tiap sumbu radar pada {{ $radar['sesi'] }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">No</th>
                            <th scope="col">Sumbu</th>
                            <th scope="col">Nilai</th>
                            <th scope="col">% benchmark</th>
                            @if ($adaTim)
                                <th scope="col">Rerata tim</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sumbu as $n => $s)
                            <tr data-sumbu="{{ $s['nama'] }}">
                                <td>{{ $n + 1 }}</td>
                                <th scope="row">{{ $s['nama'] }}</th>
                                <td>{{ $s['nilai'] === null ? 'belum diuji' : $f($s['nilai'], $s['desimal']).' '.$s['satuan'] }}</td>
                                @if ($s['persen'] !== null)
                                    <td data-persen="{{ $f($s['persen'], 1) }}">{{ $f($s['persen'], 1) }}%</td>
                                @else
                                    <td>{{ $frasa[$s['status']] }}</td>
                                @endif
                                @if ($adaTim)
                                    @if ($s['persenTim'] !== null)
                                        <td data-persen-tim="{{ $f($s['persenTim'], 1) }}">{{ $f($s['persenTim'], 1) }}% <span class="sp-redup">(n {{ $s['nTim'] }})</span></td>
                                    @else
                                        <td>tidak ada nilai</td>
                                    @endif
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($adaTim)
                <p class="sp-bantuan mt-2" data-info="Arti rerata tim">
                    Rerata tim: atlet aktif yang punya nilai di sesi ini, {{ $teksNTim }}, masing-masing terhadap benchmark gendernya.
                </p>
            @endif
        </div>
    </div>
</section>
