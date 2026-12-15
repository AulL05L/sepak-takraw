@extends('layouts.app')

@section('title', 'Rekap pemulihan · '.config('app.name'))

@php
    use App\Http\Controllers\Dashboard\RecoveryController;
    use App\Support\Pemulihan\ArahPemulihan;

    $namaArah = array_map(fn ($a) => $a[0], ArahPemulihan::ARAH) + ['belum_isi' => 'Belum mengisi'];
    $simbol = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇', 'belum_isi' => '○'];
    $tgl = fn ($t, $f) => $t->locale('id')->translatedFormat($f);
@endphp

@section('content')
    <span class="sp-kicker">Pantau &middot; {{ App\Support\Cabor\Cabor::namaAktif() }}</span>
    <h1 class="sp-judul mt-1">Rekap pemulihan tim</h1>
    <p class="sp-bantuan">
        Arah pemulihan tiap atlet dihitung dari isian pagi, nadi istirahat, dan beban latihan.
        <a href="{{ route('dasar-ilmiah') }}">Dasar ilmiahnya</a>.
    </p>
    <p class="sp-konteks" data-bantuan-tetap>{{ $tgl($hariIni, 'l, j F Y') }}, {{ $terisi }} dari {{ $jumlahAtlet }} atlet sudah mengisi</p>

    @include('periodisasi._strip')

    <section class="sp-rekap-arah mt-6" aria-label="Sebaran arah hari ini">
        @foreach (RecoveryController::URUTAN_ARAH as $k)
            <div class="sp-kartu-angka" data-arah="{{ $k }}">
                <span class="sp-label">{{ $simbol[$k] }} {{ $namaArah[$k] }}</span>
                <span class="sp-nilai">{{ $hitung[$k] }}</span>
                <span class="sp-sub">atlet</span>
            </div>
        @endforeach
    </section>

    @if ($saranTim !== [])
        <section class="sp-kartu sp-rekap-tim mt-6" aria-labelledby="judul-saran-tim">
            <h2 id="judul-saran-tim" class="sp-hari-subjudul">Saran untuk sesi tim hari ini</h2>
            <p class="sp-bantuan">Dihitung dari arah pemulihan atlet yang sudah mengisi. Ini bahan keputusan pelatih; sistem tidak mengubah program latihan sendiri.</p>
            <ul class="sp-saran-tim">
                @foreach ($saranTim as $s)
                    <li>
                        <span class="sp-saran-tim-angka"><strong>{{ $s['angka'] }}</strong> {{ $s['siapa'] }}</span>
                        <span>{{ $s['aksi'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="sp-rekap-dua mt-6">
        <section class="sp-kartu" aria-labelledby="judul-tema">
            <h2 id="judul-tema" class="sp-hari-subjudul">Tema saran hari ini</h2>
            @if ($tema === [])
                <p class="sp-bantuan mt-2">Belum ada saran hari ini.</p>
            @else
                <ul class="sp-rekap-tema">
                    @foreach ($tema as $k => $n)
                        <li>
                            <span>{{ ArahPemulihan::TEMA[$k] }}</span>
                            <span class="sp-rekap-tema-bar" aria-hidden="true"><span style="width: {{ $terisi ? round($n / $terisi * 100) : 0 }}%"></span></span>
                            <strong>{{ $n }}</strong>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="sp-kartu" aria-labelledby="judul-tren">
            <h2 id="judul-tren" class="sp-hari-subjudul">Sebaran arah {{ RecoveryController::JENDELA_HARI }} hari</h2>
            <div class="sp-rekap-tren" role="img" aria-label="Jumlah atlet per arah pemulihan per hari">
                @foreach ($tren as $h)
                    @php $jumlah = max(1, array_sum($h['hitung'])); @endphp
                    <div class="sp-rekap-tren-hari" @if ($loop->last) data-hari-ini @endif title="{{ $tgl($h['tanggal'], 'j M') }}: @foreach (RecoveryController::URUTAN_ARAH as $k){{ $namaArah[$k] }} {{ $h['hitung'][$k] }}@if (! $loop->last), @endif @endforeach">
                        @foreach (array_reverse(RecoveryController::URUTAN_ARAH) as $k)
                            @if ($h['hitung'][$k] > 0)
                                <span data-arah="{{ $k }}" style="height: {{ round($h['hitung'][$k] / $jumlah * 100, 1) }}%"></span>
                            @endif
                        @endforeach
                        <small>{{ $h['tanggal']->format('j') }}</small>
                    </div>
                @endforeach
            </div>
            <ul class="sp-rekap-legenda">
                @foreach (RecoveryController::URUTAN_ARAH as $k)
                    <li data-arah="{{ $k }}"><span aria-hidden="true"></span>{{ $namaArah[$k] }}</li>
                @endforeach
            </ul>
            {{-- Angka di balik grafik: warna tidak boleh jadi satu-satunya cara membacanya. --}}
            <details class="sp-rekap-angka">
                <summary>Lihat angka per hari</summary>
                <div class="sp-gulung">
                    <table class="sp-tabel">
                        <thead>
                            <tr>
                                <th scope="col">Tanggal</th>
                                @foreach (RecoveryController::URUTAN_ARAH as $k)
                                    <th scope="col">{{ $namaArah[$k] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_reverse($tren) as $h)
                                <tr>
                                    <th scope="row">{{ $tgl($h['tanggal'], 'j M') }}</th>
                                    @foreach (RecoveryController::URUTAN_ARAH as $k)
                                        <td>{{ $h['hitung'][$k] }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    </div>

    <section class="mt-6" aria-labelledby="judul-tindak">
        <h2 id="judul-tindak" class="sp-hari-subjudul">Perlu ditindaklanjuti hari ini</h2>
        @if ($tindakLanjut->isEmpty())
            <p class="sp-bantuan mt-2">Tidak ada atlet yang perlu beban dikurangi atau dipulihkan.</p>
        @else
            <div class="sp-ilmiah-grid mt-3">
                @foreach ($tindakLanjut as $b)
                    @php
                        // Nama cabor hanya berguna bila layar memuat lebih dari satu cabor.
                        $keterangan = array_filter([
                            App\Support\Cabor\Cabor::aktif() === null ? $b['atlet']->nama_cabor : null,
                            $b['atlet']->position ? ucfirst($b['atlet']->position) : null,
                        ]);
                    @endphp
                    <article class="sp-kartu sp-tindak">
                        <a href="{{ route('athletes.detail', $b['atlet']) }}" class="sp-tabel-atlet-kode">{{ $b['atlet']->label }}</a>
                        @if ($keterangan !== [])
                            <small class="sp-redup">{{ implode(', ', $keterangan) }}</small>
                        @endif
                        @include('pemulihan._arah-ringkas', ['arah' => $b['arah'], 'tanpaKepala' => true])
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endsection
