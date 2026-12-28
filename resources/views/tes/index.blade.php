@extends('layouts.app')

@section('title', 'Sesi tes · '.config('app.name'))

@php
    $hariIni = now(config('app.timezone'))->startOfDay();
    $terakhir = $sesi->first();
    // Kolom hitungan dari tiap butir: [0] pengukuran tubuh, [1] tes fisik.
    $tubuh = $kolom[0] ?? null;
    $fisik = $kolom[1] ?? null;
    $lebar = fn (int $n) => $jumlahAktif === 0 ? 0 : min(100, round($n / $jumlahAktif * 100, 1));
@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <div class="sp-kicker">
                Sesi tes
                @unless (auth()->user()->role->isAtlet())
                    &middot; @include('partials.pilih-cabor-judul', ['semua' => true])
                @endunless
            </div>
            <h1 class="sp-judul mt-1">{{ $sesi->total() }} sesi</h1>
            <p class="sp-bantuan mt-1">Riwayat tes fisik dan pengukuran tubuh tim.</p>
        </div>

        @can('create', App\Models\TestSession::class)
            <a href="/tes/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Buat sesi tes</a>
        @endcan
    </div>

    @if ($terakhir !== null && $sesi->currentPage() === 1)
        @php
            $nLengkap = $lengkap[$terakhir->id] ?? 0;
            $kurang = $jumlahAktif - $nLengkap;
            $lalu = (int) $terakhir->test_date->copy()->startOfDay()->diffInDays($hariIni, false);
        @endphp
        <div class="sp-grid-kartu-tim mt-5">
            <section class="sp-kartu-ringkas" aria-labelledby="kartu-tes-terakhir">
                <span id="kartu-tes-terakhir" class="sp-kartu-ringkas-label">Tes terakhir</span>
                <strong class="sp-kartu-ringkas-nilai">
                    {{ $terakhir->label }}
                </strong>
                @unless ($terakhir->tanggal_perkiraan)
                    <p class="sp-kartu-ringkas-sub">
                        {{ $terakhir->test_date->translatedFormat('j M Y') }}{{ $lalu > 0 ? ', '.$lalu.' hari lalu' : ($lalu === 0 ? ', hari ini' : '') }}
                    </p>
                @endunless
            </section>

            <section class="sp-kartu-ringkas" aria-labelledby="kartu-kelengkapan">
                <span id="kartu-kelengkapan" class="sp-kartu-ringkas-label">Kelengkapan {{ $terakhir->label }}</span>
                <strong class="sp-kartu-ringkas-nilai">{{ $nLengkap }} dari {{ $jumlahAktif }}</strong>
                <div class="sp-bar-ambang" aria-hidden="true">
                    <span class="sp-bar-ambang-isi" data-warna="hijau" style="width: {{ $lebar($nLengkap) }}%"></span>
                </div>
                <p class="sp-kartu-ringkas-sub">
                    atlet punya data lengkap
                    @if ($kurang > 0)
                        &middot; <a href="/tes/{{ $terakhir->id }}" class="sp-tautan-profil">Lihat {{ $kurang }} atlet yang belum</a>
                    @endif
                </p>
            </section>

            <section class="sp-kartu-ringkas" aria-labelledby="kartu-berikutnya">
                <span id="kartu-berikutnya" class="sp-kartu-ringkas-label">Tes berikutnya</span>
                @if ($perkiraan !== null)
                    <strong class="sp-kartu-ringkas-nilai">± {{ $perkiraan->translatedFormat('j M Y') }}</strong>
                    <p class="sp-kartu-ringkas-sub">
                        Perkiraan. Jarak antar tes selama ini sekitar
                        {{ $jarakHari >= 14 ? round($jarakHari / 7).' minggu' : $jarakHari.' hari' }}.
                    </p>
                @else
                    <strong class="sp-kartu-ringkas-nilai">—</strong>
                    <p class="sp-kartu-ringkas-sub">Butuh minimal dua sesi yang tanggal tesnya sudah pasti.</p>
                @endif
            </section>
        </div>
    @endif

    <section class="sp-kartu sp-gulung mt-4 p-0">
        <table class="sp-tabel sp-tabel-atlet">
            <thead>
                <tr>
                    <th scope="col">Sesi tes</th>
                    @foreach ($kolom as $k)
                        <th scope="col">
                            @if ($loop->index === 0)
                                Pengukuran tubuh <span class="sp-heatmap-catatan">(tinggi, berat, BMI)</span>
                            @elseif ($loop->index === 1)
                                Tes fisik
                            @else
                                {{ $k['judul'] }}
                            @endif
                        </th>
                    @endforeach
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Buka</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sesi as $item)
                    @php $kurang = $jumlahAktif - ($lengkap[$item->id] ?? 0); @endphp
                    <tr>
                        <td>
                            <span class="sp-tabel-atlet-kode">{{ $item->label }}</span>
                            @unless ($item->tanggal_perkiraan)
                                <span class="sp-redup block whitespace-nowrap">{{ $item->test_date->translatedFormat('D, j M Y') }}</span>
                            @endunless
                        </td>
                        @foreach ($kolom as $k)
                            @php $n = $k['jumlah'][$item->id] ?? 0; @endphp
                            <td>
                                <span class="sp-hadir-baris">
                                    <span class="sp-hadir-bar" aria-hidden="true">
                                        <span @if ($n < $jumlahAktif) data-rendah @endif style="width: {{ $lebar($n) }}%"></span>
                                    </span>
                                    {{ $n }} dari {{ $jumlahAktif }}
                                </span>
                            </td>
                        @endforeach
                        <td>
                            @if ($kurang > 0)
                                <span class="sp-lencana sp-lencana-kuning">▲ {{ $kurang }} atlet belum lengkap</span>
                            @else
                                <span class="sp-lencana sp-lencana-hijau">● Lengkap</span>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">
                            @can('create', [App\Models\TestResult::class, $item])
                                <a href="/tes/{{ $item->id }}/isi-tabel" class="sp-tautan-profil block py-1">Isi tabel ›</a>
                            @endcan
                            <a href="/tes/{{ $item->id }}" class="sp-tautan-profil block py-1">Lihat hasil ›</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 3 + count($kolom) }}" class="text-center text-redup">Belum ada sesi tes.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $sesi->links() }}</div>

    <p class="sp-bantuan mt-3" data-info="Arti penyebut dan Lengkap">
        Penyebut {{ $jumlahAktif }} = atlet aktif saat ini. Untuk sesi lama, selisihnya bisa karena atlet belum aktif saat itu.
        "Lengkap" = punya pengukuran tubuh dan hasil tes fisik di sesi itu.
    </p>
@endsection
