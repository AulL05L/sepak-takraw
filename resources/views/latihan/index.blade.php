@extends('layouts.app')

@section('title', 'Sesi latihan · '.config('app.name'))

@php
    $persen = fn (int $a, int $b): ?int => $b === 0 ? null : (int) round($a / $b * 100);
    $tgl = fn ($d) => $d->translatedFormat('j M');
@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <div class="sp-kicker">
                Sesi latihan
                @unless (auth()->user()->role->isAtlet())
                    &middot; @include('partials.pilih-cabor-judul', ['semua' => true])
                @endunless
            </div>
            <h1 class="sp-judul mt-1">{{ $sesi->total() }} sesi</h1>
            <p class="sp-bantuan mt-1">
                {{ $bolehTim ? 'Riwayat latihan tim dan kehadiran atlet.' : 'Sesi latihan yang kamu ikuti.' }}
            </p>
        </div>

        @can('create', App\Models\TrainingSession::class)
            <a href="/latihan/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Catat sesi</a>
        @endcan
    </div>

    {{-- Kartu hanya untuk pembaca yang boleh melihat angka seluruh skuad. --}}
    @if ($kartu !== null)
        @php
            $k = $kartu;
            $beda = $k['menit_sebelum'] > 0 ? (int) round(($k['menit_lalu'] - $k['menit_sebelum']) / $k['menit_sebelum'] * 100) : null;
            $pHadir7 = $persen($k['hadir_7'], $k['baris_7']);
            $t = $k['terakhir'];
            $pTerakhir = $t ? $persen($t->hadir_count, $t->participations_count) : null;
            // Skala bar menit: dua kali menit minggu sebelumnya, supaya bar tidak selalu penuh.
            $skalaMenit = max(1, $k['menit_lalu'], $k['menit_sebelum']) * 1.3;
        @endphp
        <div class="sp-grid-kartu-tim mt-5">
            <section class="sp-kartu-ringkas" aria-labelledby="kartu-minggu">
                <span id="kartu-minggu" class="sp-kartu-ringkas-label">
                    Minggu lalu ({{ $k['minggu_awal']->format('j') }}-{{ $tgl($k['minggu_akhir']) }})
                </span>
                <strong class="sp-kartu-ringkas-nilai">{{ $k['menit_lalu'] }} menit</strong>
                <div class="sp-bar-ambang" aria-hidden="true">
                    <span class="sp-bar-ambang-isi" style="width: {{ round($k['menit_lalu'] / $skalaMenit * 100, 1) }}%"></span>
                </div>
                <p class="sp-kartu-ringkas-sub">
                    {{ $k['sesi_lalu'] }} sesi
                    @if ($beda !== null)
                        &middot; {{ $beda > 0 ? '▲' : ($beda < 0 ? '▼' : '') }} {{ abs($beda) }}% dari minggu sebelumnya
                        ({{ $k['menit_sebelum'] }} menit, {{ $k['sesi_sebelum'] }} sesi)
                    @else
                        &middot; minggu sebelumnya tidak ada sesi
                    @endif
                </p>
            </section>

            <section class="sp-kartu-ringkas" aria-labelledby="kartu-hadir">
                <span id="kartu-hadir" class="sp-kartu-ringkas-label">Kehadiran 7 hari</span>
                @if ($pHadir7 === null)
                    <strong class="sp-kartu-ringkas-nilai">—</strong>
                    <p class="sp-kartu-ringkas-sub">Belum ada sesi dalam tujuh hari terakhir.</p>
                @else
                    <strong class="sp-kartu-ringkas-nilai">{{ $pHadir7 }}%</strong>
                    <div class="sp-bar-ambang" aria-hidden="true">
                        <span class="sp-bar-ambang-isi" data-warna="{{ $pHadir7 < $ambangHadir ? '' : 'hijau' }}" style="width: {{ $pHadir7 }}%"></span>
                    </div>
                    <p class="sp-kartu-ringkas-sub">
                        {{ $k['hadir_7'] }} dari {{ $k['baris_7'] }} kehadiran dalam {{ $k['sesi_7'] }} sesi
                        ({{ $k['awal_7']->format('j') }}-{{ $tgl($k['akhir_7']) }})
                    </p>
                @endif
            </section>

            <section class="sp-kartu-ringkas" aria-labelledby="kartu-terakhir">
                <span id="kartu-terakhir" class="sp-kartu-ringkas-label">Sesi terakhir</span>
                @if ($t === null)
                    <strong class="sp-kartu-ringkas-nilai">—</strong>
                @else
                    <strong class="sp-kartu-ringkas-nilai">
                        {{ $t->session_date->translatedFormat('D, j M') }}
                    </strong>
                    <p class="sp-kartu-ringkas-sub">{{ ucfirst($t->label) }} &middot; {{ $t->duration_minutes }} menit</p>
                    @if ($pTerakhir !== null)
                        <p class="mt-2">
                            <span @class(['sp-lencana', 'sp-lencana-kuning' => $pTerakhir < $ambangHadir, 'sp-lencana-hijau' => $pTerakhir >= $ambangHadir])>
                                {{ $pTerakhir < $ambangHadir ? '▲' : '●' }} hadir {{ $t->hadir_count }} dari {{ $t->participations_count }} ({{ $pTerakhir }}%)
                            </span>
                        </p>
                    @endif
                @endif
            </section>
        </div>
    @endif

    <form method="get" action="/latihan" class="sp-penyaring sp-penyaring-dua" data-kirim-otomatis>
        <div class="sp-penyaring-isian">
            <label for="saring-jenis" class="sp-label-isian">Jenis sesi</label>
            <select id="saring-jenis" name="jenis">
                <option value="">Semua</option>
                @foreach ($daftarJenis as $j)
                    <option value="{{ $j }}" @selected($j === $jenis)>{{ ucfirst($j) }}</option>
                @endforeach
            </select>
        </div>
        <div class="sp-penyaring-isian">
            <label for="saring-periode" class="sp-label-isian">Periode</label>
            <select id="saring-periode" name="periode">
                <option value="30" @selected($periode === '30')>30 hari terakhir</option>
                <option value="90" @selected($periode === '90')>90 hari terakhir</option>
                <option value="semua" @selected($periode === 'semua')>Semua</option>
            </select>
        </div>
        <button type="submit" class="sp-tombol sp-tombol-utama sp-penyaring-kirim">Terapkan</button>
    </form>

    <section class="sp-kartu sp-gulung mt-4 p-0">
        <table class="sp-tabel sp-tabel-atlet">
            <thead>
                <tr>
                    {{--
                        Kolom kehadiran dan RPE dihilangkan untuk atlet, bukan
                        diisi tanda hubung: keduanya menghitung seluruh skuad,
                        jadi memang tidak boleh ia lihat.
                    --}}
                    @if ($bolehTim)
                        <th scope="col">Tanggal</th>
                        <th scope="col">Jenis</th>
                        <th scope="col">Durasi</th>
                        <th scope="col">Hadir <span class="sp-heatmap-catatan">(dari atlet tercatat di sesi itu)</span></th>
                        <th scope="col">Intensitas (RPE) rata-rata</th>
                    @else
                        {{-- Tiga kolom saja: atlet membukanya di ponsel, dan RPE harus terlihat tanpa digeser. --}}
                        <th scope="col">Latihan</th>
                        <th scope="col">RPE kamu</th>
                        <th scope="col">Hadir</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($sesi as $item)
                    @php $p = $persen($item->hadir_count, $item->participations_count); @endphp
                    <tr>
                        <td>
                            <a href="/latihan/{{ $item->id }}" class="sp-tabel-atlet-kode">{{ $item->session_date->translatedFormat('D, j M Y') }}</a>
                            @unless ($bolehTim)
                                <span class="sp-redup">{{ ucfirst($item->label) }}, {{ $item->duration_minutes }} menit</span>
                            @endunless
                        </td>
                        @if ($bolehTim)
                            <td>{{ ucfirst($item->label) }}</td>
                            <td>{{ $item->duration_minutes }} menit</td>
                            <td>
                                <span class="sp-hadir-baris">
                                    <span class="sp-hadir-bar" aria-hidden="true">
                                        <span @if ($p !== null && $p < $ambangHadir) data-rendah @endif style="width: {{ $p ?? 0 }}%"></span>
                                    </span>
                                    {{ $item->hadir_count }} dari {{ $item->participations_count }}
                                    @if ($p !== null)
                                        @if ($p < $ambangHadir)
                                            <span class="sp-lencana sp-lencana-kuning">▲ {{ $p }}%</span>
                                        @else
                                            <span class="sp-redup">{{ $p }}%</span>
                                        @endif
                                    @endif
                                </span>
                            </td>
                            <td>{{ $item->rpe_rerata === null ? '—' : number_format((float) $item->rpe_rerata, 1, ',', '.') }}</td>
                        @else
                            {{-- Hanya baris milik atlet ini yang dimuat; tidak ada angka tentang atlet lain. --}}
                            @php $milik = $item->participations->first(); @endphp
                            <td>
                                @if ($milik?->rpe !== null)
                                    <strong>{{ $milik->rpe }}</strong> <span class="sp-redup">dari 10</span>
                                @elseif ($milik?->attendance?->countsAsPresent())
                                    <a href="/latihan/{{ $item->id }}" class="sp-lencana sp-lencana-kuning">▲ Isi RPE ›</a>
                                @else
                                    <span class="sp-redup">—</span>
                                @endif
                            </td>
                            <td>{{ $milik?->attendance?->label() ?? '—' }}</td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $bolehTim ? 5 : 3 }}" class="text-center text-redup">Belum ada sesi latihan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $sesi->links() }}</div>

    @if ($bolehTim)
        <p class="sp-bantuan mt-3" data-info="Arti tanda ▲ dan penyebut">
            ▲ = kehadiran di bawah {{ $ambangHadir }}% (batas sementara). Penyebut berbeda tiap sesi karena jumlah
            atlet yang tercatat berubah. RPE dipakai untuk menghitung beban 7 hari (AU) di halaman Hari ini.
        </p>
    @endif
@endsection
