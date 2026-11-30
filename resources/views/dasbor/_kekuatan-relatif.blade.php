{{--
    Kekuatan, mode kekuatan relatif: siapa yang kuat untuk berat badannya.
    Satu kelompok gender per tampilan; putra dan putri tidak dibandingkan langsung.
    Bagian dari dasbor.kekuatan; memakai variabel dan fungsi kecil dari sana.
--}}
@php
    $r = $relatif;
    $urut = $r['urut'];
    $kunciUrut = $urut['kunci'];
    $namaUrut = mb_strtolower($judulKolom($urut));
    $namaKelompok = mb_strtolower($namaGender[$kelompok]);
    $kali = fn (?float $v, int $d = 1) => $v === null ? '—' : $f($v, $d).'×';
    $lebar = fn (?float $v) => $v === null ? 0 : min(100, round($v / $relatifPenuh * 100, 1));
@endphp

<p class="sp-hari-bantuan mt-4">
    Butuh berat badan tiap atlet pada sesi tes ini. Atlet tanpa berat badan tidak ikut peringkat.
</p>

@if ($r['baris'] === [])
    <p class="sp-pesan mt-4">
        Belum ada atlet {{ $namaKelompok }} yang punya 1RM dan berat badan pada sesi ini.
        @if ($r['tanpa_berat'] !== [])
            Punya 1RM tetapi belum ada berat badan pada sesi ini:
            @foreach ($r['tanpa_berat'] as $a)
                <a href="{{ route('athletes.detail', $a) }}">{{ $a->code }}</a>{{ $loop->last ? '.' : ',' }}
            @endforeach
        @endif
    </p>
@else
    <div class="sp-grid-kartu-tim mt-4">
        <section class="sp-kartu-ringkas" aria-labelledby="kartu-terkuat">
            <span id="kartu-terkuat" class="sp-kartu-ringkas-label">Terkuat ({{ $namaUrut }})</span>
            @if ($r['terkuat'] !== null)
                <strong class="sp-kartu-ringkas-nilai">{{ $r['terkuat']['atlet']->code }} · {{ $kali($r['terkuat']['sel'][$kunciUrut]) }}</strong>
                <p class="sp-kartu-ringkas-sub">1RM {{ $namaUrut }} = {{ $f($r['terkuat']['sel'][$kunciUrut], 1) }} kali berat badan</p>
            @else
                <strong class="sp-kartu-ringkas-nilai">—</strong>
            @endif
        </section>

        <section class="sp-kartu-ringkas" aria-labelledby="kartu-rerata-relatif">
            <span id="kartu-rerata-relatif" class="sp-kartu-ringkas-label">Rerata tim ({{ $namaUrut }})</span>
            @php $rataUrut = $r['rerata'][$kunciUrut]; @endphp
            <strong class="sp-kartu-ringkas-nilai">{{ $kali($rataUrut) }}</strong>
            <div class="sp-bar-ambang" aria-hidden="true">
                <span class="sp-bar-ambang-isi" style="width: {{ $lebar($rataUrut) }}%"></span>
            </div>
        </section>

        <section class="sp-kartu-ringkas" aria-labelledby="kartu-dikejar">
            <span id="kartu-dikejar" class="sp-kartu-ringkas-label">Perlu dikejar</span>
            @if ($r['terlemah'] !== null)
                <strong class="sp-kartu-ringkas-nilai">{{ $r['terlemah']['atlet']->code }} · {{ $kali($r['terlemah']['sel'][$kunciUrut]) }}</strong>
                <p class="sp-kartu-ringkas-sub">
                    Terendah di {{ $namaUrut }}@foreach ($r['juga_terendah'] as $k){{ $loop->last ? ' dan ' : ', ' }}{{ mb_strtolower($judulKolom($k)) }}@endforeach,
                    dibanding rerata tim
                </p>
            @else
                <strong class="sp-kartu-ringkas-nilai">—</strong>
                <p class="sp-kartu-ringkas-sub">Butuh minimal dua atlet untuk dibandingkan.</p>
            @endif
        </section>
    </div>

    <section class="mt-8" aria-labelledby="peringkat">
        <div class="sp-alat-tabel">
            <div>
                <h2 id="peringkat" class="sp-hari-subjudul">Peringkat kekuatan relatif, {{ $namaKelompok }}</h2>
                <p class="sp-hari-bantuan">
                    Diurutkan dari {{ $namaUrut }}. Bar = seberapa dekat ke {{ $f($relatifPenuh, 1) }}× berat badan.
                </p>
            </div>
            <form method="get" action="{{ route('dasbor.kekuatan') }}" class="sp-penyaring-isian ml-auto" data-kirim-otomatis>
                @foreach (collect(request()->query())->except('gerakan')->all() as $nama => $nilai)
                    @if (is_string($nilai))
                        <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
                    @endif
                @endforeach
                <input type="hidden" name="tampilkan" value="relatif">
                <label for="urut-gerakan" class="sp-label-isian">Urutkan dari</label>
                <select id="urut-gerakan" name="gerakan">
                    @foreach ($kolom as $k)
                        <option value="{{ $k['kunci'] }}" @selected($k['kunci'] === $kunciUrut)>{{ $judulKolom($k) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="sp-tombol sp-tombol-utama sp-penyaring-kirim mt-2">Urutkan</button>
            </form>
        </div>

        <div class="sp-kartu sp-gulung mt-3">
            <table class="sp-relatif">
                <caption class="sr-only">Kekuatan relatif {{ $namaKelompok }}, kali berat badan, diurutkan dari {{ $namaUrut }}</caption>
                <thead>
                    <tr>
                        <th scope="col" class="sp-relatif-atlet">Peringkat · Atlet</th>
                        @foreach ($kolom as $k)
                            <th scope="col" @if ($k['kunci'] === $kunciUrut) aria-sort="descending" @endif>{{ $judulKolom($k) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @php $nomor = 0; $sebelum = null; $peringkatTampil = 0; @endphp
                    @foreach ($r['baris'] as $b)
                        @php
                            $nomor++;
                            $v = $b['sel'][$kunciUrut];
                            // Nilai sama berperingkat sama; peringkat berikutnya melompat.
                            if ($v === null) {
                                $peringkatTampil = null;
                            } elseif ($sebelum === null || abs($v - $sebelum) >= 1e-9) {
                                $peringkatTampil = $nomor;
                            }
                            $sebelum = $v;
                            $atlet = $b['atlet'];
                        @endphp
                        <tr>
                            <th scope="row" class="sp-relatif-atlet">
                                <span class="sp-relatif-nomor">{{ $peringkatTampil ?? '–' }}</span>
                                <a href="{{ route('athletes.detail', $atlet) }}" class="sp-relatif-kode">{{ $atlet->code }}</a>
                                <span class="sp-heatmap-meta">
                                    {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }} · {{ $namaGender[$atlet->gender ?? ''] }}
                                </span>
                            </th>
                            @foreach ($kolom as $k)
                                @php $nilaiSel = $b['sel'][$k['kunci']]; @endphp
                                <td>
                                    <span class="sp-beban-nama">{{ $judulKolom($k) }}</span>
                                    <span class="sp-relatif-nilai" title="{{ $nilaiSel === null ? 'belum diuji' : $f($nilaiSel, 3).' × berat badan' }}">{{ $kali($nilaiSel, 2) }}</span>
                                    <span class="sp-relatif-bar" aria-hidden="true"><span style="width: {{ $lebar($nilaiSel) }}%"></span></span>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($r['tanpa_berat'] !== [])
            <p class="sp-bantuan mt-2">
                Tidak ikut peringkat karena belum ada berat badan pada sesi ini:
                @foreach ($r['tanpa_berat'] as $a)
                    <a href="{{ route('athletes.detail', $a) }}">{{ $a->code }}</a>{{ $loop->last ? '.' : ',' }}
                @endforeach
            </p>
        @endif

        @if (count($kelompokTersedia) > 1)
            <p class="sp-bantuan mt-2">
                {{ $kelompok === 'P' ? 'Putra' : 'Putri' }} ditampilkan di tab terpisah agar tidak dibandingkan langsung dengan {{ $namaKelompok }}.
            </p>
        @endif
    </section>

    {{--
        Rincian angka untuk gerakan yang dipakai mengurutkan: 1RM dan berat
        badan di baris yang sama, tiga desimal, plus peringkat per posisi.
        Supaya 1RM ÷ BB bisa dicek langsung dari layar.
    --}}
    @foreach ($peringkat as $p)
        @php $nama = $p['kolom']['nama']; @endphp
        <details class="sp-rincian mt-6">
            <summary>Rincian angka {{ $nama }}: 1RM, berat badan, dan peringkat per posisi</summary>

            <p class="sp-bantuan">
                Kekuatan relatif = 1RM ÷ berat badan pada sesi tes yang sama, ditulis "× BB" dengan tiga desimal, supaya
                dua nilai yang berbeda tidak tampak sama. Nilai sama berperingkat sama, peringkat berikutnya melompat.
            </p>

            <section class="sp-kartu sp-peringkat mt-3" aria-labelledby="peringkat-{{ $p['kolom']['kunci'] }}">
                <h3 id="peringkat-{{ $p['kolom']['kunci'] }}" class="sp-peringkat-judul">{{ $nama }}</h3>
                <div class="sp-peringkat-grid">
                    <div>
                        <h4 class="sp-peringkat-sub">{{ $konteks->judulSemuaPosisi() }} <span class="sp-redup">n = {{ $p['n'] }}</span></h4>
                        @if ($p['diperingkat'] === [])
                            <p class="sp-bantuan">Belum ada atlet yang bisa diperingkat.</p>
                        @else
                            <table class="sp-tabel-peringkat">
                                <caption class="sr-only">{{ $nama }}, {{ mb_strtolower($konteks->judulSemuaPosisi()) }}</caption>
                                <thead>
                                    <tr><th scope="col">#</th><th scope="col">Atlet</th><th scope="col">Relatif</th><th scope="col">1RM</th><th scope="col">BB</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($p['diperingkat'] as $row)
                                        <tr>
                                            <td>{{ $row['peringkat'] }}</td>
                                            <th scope="row"><a href="{{ route('athletes.detail', $row['atlet']) }}">{{ $row['atlet']->code }}</a></th>
                                            <td>{{ $f($row['relatif'], 3) }} × BB</td>
                                            <td class="sp-redup" data-satu-rm>{{ $f($row['nilai'], 2) }} kg</td>
                                            <td class="sp-redup" data-berat>{{ $f($row['berat'], 1) }} kg</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>

                    <div>
                        <h4 class="sp-peringkat-sub">Per posisi <span class="sp-redup">dihitung di dalam posisi</span></h4>
                        @forelse ($p['per_posisi'] as $g)
                            <table class="sp-tabel-peringkat">
                                <caption>{{ $g['label'] }} <span class="sp-redup">n = {{ $g['n'] }}</span></caption>
                                <thead class="sr-only">
                                    <tr><th scope="col">#</th><th scope="col">Atlet</th><th scope="col">Relatif</th><th scope="col">BB</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($g['baris'] as $row)
                                        <tr>
                                            <td>{{ $row['peringkat'] }}</td>
                                            <th scope="row"><a href="{{ route('athletes.detail', $row['atlet']) }}">{{ $row['atlet']->code }}</a></th>
                                            <td>{{ $f($row['relatif'], 3) }} × BB</td>
                                            <td class="sp-redup" data-berat>{{ $f($row['berat'], 1) }} kg</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @empty
                            <p class="sp-bantuan">Belum ada atlet yang bisa diperingkat.</p>
                        @endforelse
                    </div>
                </div>

                @if ($p['tanpa_berat'] !== [])
                    <ul class="sp-tanpa-berat">
                        @foreach ($p['tanpa_berat'] as $t)
                            <li>
                                <a href="{{ route('athletes.detail', $t['atlet']) }}">{{ $t['atlet']->code }}</a>
                                ({{ $f($t['nilai'], 1) }} kg): belum ada berat badan pada sesi ini, jadi tidak diperingkat dan tidak masuk n.
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </details>
    @endforeach
@endif
