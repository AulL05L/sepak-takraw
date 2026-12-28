@extends('layouts.app')

@section('title', $fase->phase->label().' · '.config('app.name'))

@php
    use App\Support\Cabor\Cabor;
    use App\Support\Periodisasi\RingkasanFase;

    $tgl = fn ($t, $f = 'j M Y') => $t->locale('id')->translatedFormat($f);
    $persen = fn (?float $x) => $x === null ? '–' : round($x * 100).'%';
    $angka = fn ($x) => $x === null ? '–' : number_format($x, 0, ',', '.');
    $namaStatus = ['hijau' => 'Hijau', 'kuning' => 'Kuning', 'merah' => 'Merah'];
    $maksBeban = max(1, collect($minggu)->max('bebanPerAtlet') ?? 1);
    $jumlahStatus = array_sum($status);
    $belumMulai = $berjalan === 0;
@endphp

@section('content')
    <a href="{{ route('periodisasi.index') }}" class="sp-tautan-kembali">Kembali ke jadwal latihan</a>

    <header class="sp-fase-kepala mt-3" data-fase="{{ $fase->phase->value }}">
        <span class="sp-kicker">{{ Cabor::nama($fase->sport) }}</span>
        <h1 class="sp-judul mt-1">Fase {{ mb_strtolower($fase->phase->label()) }}</h1>
        <p class="sp-fase-tanggal">{{ $tgl($fase->start_date, 'j M') }} sampai {{ $tgl($fase->end_date) }}, {{ $panjang }} hari</p>
        <p class="sp-bantuan sp-bantuan-lebar">{{ $fase->phase->tujuan() }}@if ($fase->notes) {{ $fase->notes }}@endif</p>

        <div class="sp-fase-jalan" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $panjang }}" aria-valuenow="{{ $berjalan }}"
             aria-label="Hari fase yang sudah berjalan">
            <span style="width: {{ round($berjalan / $panjang * 100, 1) }}%"></span>
        </div>
        <p class="sp-fase-jalan-teks">
            @if ($belumMulai)
                Belum mulai. Dimulai {{ $tgl($fase->start_date, 'l, j F') }}.
            @elseif ($berjalan >= $panjang)
                Selesai. Semua {{ $panjang }} hari tercatat di bawah.
            @else
                Hari ke-{{ $berjalan }} dari {{ $panjang }}. Angka di bawah sampai hari ini.
            @endif
        </p>
    </header>

    @if ($belumMulai)
        <div class="sp-kartu mt-6">
            <p>Fase ini belum berjalan, jadi belum ada beban latihan atau isian kesiapan untuk dirangkum.
                @if ($sebelum) Lihat fase sebelumnya, <a href="{{ route('periodisasi.fase.show', $sebelum) }}">{{ mb_strtolower($sebelum->phase->label()) }}</a>. @endif
            </p>
        </div>
    @else
        <section class="sp-fase-angka mt-6" aria-label="Ringkasan fase">
            <div class="sp-kartu-angka">
                <span class="sp-label">Sesi latihan</span>
                <span class="sp-nilai">{{ $sesi }}</span>
                <span class="sp-sub">{{ $nAtlet }} atlet aktif</span>
            </div>
            <div class="sp-kartu-angka">
                <span class="sp-label">Beban per atlet</span>
                <span class="sp-nilai">{{ $angka($bebanPerAtletPerMinggu) }} <small>AU</small></span>
                <span class="sp-sub">rata-rata per minggu</span>
            </div>
            <div class="sp-kartu-angka">
                <span class="sp-label">RPE rata-rata</span>
                <span class="sp-nilai">{{ $rpe === null ? '–' : number_format($rpe, 1, ',', '.') }}</span>
                <span class="sp-sub">skala 0 sampai 10</span>
            </div>
            <div class="sp-kartu-angka">
                <span class="sp-label">Kehadiran</span>
                <span class="sp-nilai">{{ $persen($kehadiran) }}</span>
                <span class="sp-sub">dari jadwal sesi</span>
            </div>
            <div class="sp-kartu-angka">
                <span class="sp-label">Isian kesiapan</span>
                <span class="sp-nilai">{{ $persen($pengisian) }}</span>
                <span class="sp-sub">atlet × hari yang terisi</span>
            </div>
        </section>

        <section class="sp-kartu mt-6" aria-labelledby="judul-minggu">
            <h2 id="judul-minggu" class="sp-hari-subjudul">Beban dan kesiapan per minggu</h2>
            <p class="sp-bantuan">Atas: beban rata-rata per atlet (AU). Bawah: bagian isian kesiapan yang hijau, kuning, dan merah. Minggu ke-1 mulai di hari pertama fase.</p>

            <div class="sp-fase-minggu" style="--kolom: {{ count($minggu) }}">
                @foreach ($minggu as $m)
                    @php
                        $ada = $m['hariData'] > 0;
                        $isi = array_sum($m['status']);
                        $panjangM = (int) $m['awal']->diffInDays($m['akhir']) + 1;
                        $sebagian = $ada && $m['hariData'] < $panjangM;
                        $adaTanding = $tanding->contains(fn ($t) => $t->match_date->betweenIncluded($m['awal'], $m['akhir']));
                    @endphp
                    <div class="sp-fase-minggu-kolom" @if (! $ada) data-kosong @endif @if ($sebagian) data-sebagian @endif
                         title="Minggu {{ $m['ke'] }}, {{ $tgl($m['awal'], 'j M') }} sampai {{ $tgl($m['akhir'], 'j M') }}">
                        <div class="sp-fase-minggu-beban">
                            @if ($ada)
                                <small>{{ $angka($m['bebanPerAtlet']) }}</small>
                                <span style="height: {{ round($m['bebanPerAtlet'] / $maksBeban * 100, 1) }}%"></span>
                            @endif
                        </div>
                        <div class="sp-fase-minggu-siap" aria-hidden="true">
                            @if ($isi > 0)
                                @foreach (array_reverse(RingkasanFase::STATUS) as $s)
                                    @if ($m['status'][$s] > 0)
                                        <span data-status="{{ $s }}" style="height: {{ round($m['status'][$s] / $isi * 100, 1) }}%"></span>
                                    @endif
                                @endforeach
                            @endif
                        </div>
                        <span class="sp-fase-minggu-label">M{{ $m['ke'] }}@if ($adaTanding) <span title="Ada pertandingan">◆</span>@endif
                            @if ($sebagian)<small>baru {{ $m['hariData'] }} hari</small>@endif</span>
                    </div>
                @endforeach
            </div>
            <ul class="sp-rekap-legenda">
                <li class="sp-fase-legenda-beban"><span aria-hidden="true"></span>Beban</li>
                @foreach ($namaStatus as $k => $n)
                    <li data-status="{{ $k }}"><span aria-hidden="true"></span>{{ $n }}</li>
                @endforeach
                <li class="sp-fase-legenda-kosong"><span aria-hidden="true"></span>Belum bisa dinilai (data awal belum cukup)</li>
                <li><span aria-hidden="true">◆</span>Ada pertandingan</li>
            </ul>

            <details class="sp-rekap-angka">
                <summary>Lihat angka per minggu</summary>
                <div class="sp-gulung">
                    <table class="sp-tabel">
                        <thead>
                            <tr>
                                <th scope="col">Minggu</th>
                                <th scope="col">Tanggal</th>
                                <th scope="col">Sesi</th>
                                <th scope="col">Beban per atlet (AU)</th>
                                @foreach ($namaStatus as $n)
                                    <th scope="col">{{ $n }}</th>
                                @endforeach
                                <th scope="col">Isian</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($minggu as $m)
                                <tr>
                                    <td>{{ $m['ke'] }}</td>
                                    <td>{{ $tgl($m['awal'], 'j M') }} sampai {{ $tgl($m['akhir'], 'j M') }}</td>
                                    @if ($m['hariData'] > 0)
                                        <td>{{ $m['sesi'] }}</td>
                                        <td>{{ $angka($m['bebanPerAtlet']) }}</td>
                                        @foreach (RingkasanFase::STATUS as $s)
                                            <td>{{ $m['status'][$s] }}</td>
                                        @endforeach
                                        <td>{{ $persen($m['pengisian']) }}</td>
                                    @else
                                        <td colspan="{{ 3 + count($namaStatus) }}" class="sp-redup">Belum berjalan</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        <div class="sp-rekap-dua mt-6">
            <section class="sp-kartu" aria-labelledby="judul-sebaran">
                <h2 id="judul-sebaran" class="sp-hari-subjudul">Sebaran kesiapan selama fase</h2>
                @if ($jumlahStatus === 0)
                    <p class="sp-redup mt-2">Belum ada isian kesiapan yang berwarna di fase ini.</p>
                @else
                    <div class="sp-fase-sebaran mt-3" aria-hidden="true">
                        @foreach (RingkasanFase::STATUS as $s)
                            @if ($status[$s] > 0)
                                <span data-status="{{ $s }}" style="flex-grow: {{ $status[$s] }}"></span>
                            @endif
                        @endforeach
                    </div>
                    <dl class="sp-fase-sebaran-angka">
                        @foreach ($namaStatus as $k => $n)
                            <div data-status="{{ $k }}">
                                <dt><span aria-hidden="true"></span>{{ $n }}</dt>
                                <dd><strong>{{ round($status[$k] / $jumlahStatus * 100) }}%</strong> <span class="sp-redup">{{ $status[$k] }} isian</span></dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <section class="sp-kartu" aria-labelledby="judul-tanding-fase">
                <h2 id="judul-tanding-fase" class="sp-hari-subjudul">Pertandingan di fase ini</h2>
                @forelse ($tanding as $t)
                    <div class="sp-baris-kalender">
                        <span aria-hidden="true">◆</span>
                        <span><strong>{{ $t->name }}</strong> <span class="sp-redup">{{ $tgl($t->match_date, 'l, j M Y') }}</span></span>
                    </div>
                @empty
                    <p class="sp-redup mt-2">Tidak ada pertandingan di rentang fase ini.</p>
                @endforelse
            </section>
        </div>

        <section class="mt-6" aria-labelledby="judul-per-atlet">
            <h2 id="judul-per-atlet" class="sp-hari-subjudul">Per atlet</h2>
            <div class="sp-kartu sp-gulung mt-3">
                <table class="sp-tabel">
                    <thead>
                        <tr>
                            <th scope="col">Atlet</th>
                            <th scope="col">Hadir</th>
                            <th scope="col">Total beban (AU)</th>
                            <th scope="col">RPE</th>
                            @foreach ($namaStatus as $n)
                                <th scope="col">{{ $n }}</th>
                            @endforeach
                            <th scope="col">Isian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($perAtlet as $r)
                            <tr>
                                <th scope="row"><a href="{{ route('athletes.detail', $r['atlet']) }}">{{ $r['atlet']->label }}</a></th>
                                <td>{{ $r['hadir'] }} dari {{ $r['sesi'] }}</td>
                                <td>{{ $angka($r['beban']) }}</td>
                                <td>{{ $r['rpe'] === null ? '–' : number_format($r['rpe'], 1, ',', '.') }}</td>
                                @foreach (RingkasanFase::STATUS as $s)
                                    <td>{{ $r['status'][$s] }}</td>
                                @endforeach
                                <td>{{ $r['terisi'] }} dari {{ $berjalan }} hari</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="sp-redup">Belum ada atlet aktif di cabor ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <nav class="sp-fase-pindah mt-8" aria-label="Fase lain">
        @if ($sebelum)
            <a href="{{ route('periodisasi.fase.show', $sebelum) }}" class="sp-tombol" rel="prev">
                <span aria-hidden="true">‹</span> {{ $sebelum->phase->label() }}
            </a>
        @endif
        @if ($sesudah)
            <a href="{{ route('periodisasi.fase.show', $sesudah) }}" class="sp-tombol ml-auto" rel="next">
                {{ $sesudah->phase->label() }} <span aria-hidden="true">›</span>
            </a>
        @endif
    </nav>
@endsection
