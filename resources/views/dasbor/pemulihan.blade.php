@extends('layouts.app')

@section('title', 'Pemulihan · '.config('app.name'))

@php
    use App\Http\Controllers\Dashboard\RecoveryController;
    use App\Support\Pemulihan\ArahPemulihan;

    $namaArah = array_map(fn ($a) => $a[0], ArahPemulihan::ARAH) + ['belum_isi' => 'Belum mengisi'];
    $simbol = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇', 'belum_isi' => '○'];
    $tgl = fn ($t, $f) => $t->locale('id')->translatedFormat($f);
@endphp

@section('content')
    <span class="sp-kicker">Hari ini &middot; {{ App\Support\Cabor\Cabor::namaAktif() }}</span>
    <h1 class="sp-judul mt-1">Pemulihan tim</h1>
    <p class="sp-bantuan">
        Arah pemulihan tiap atlet dihitung dari isian pagi, nadi istirahat, dan beban latihan.
        <a href="{{ route('dasar-ilmiah') }}">Dasar ilmiahnya</a>.
    </p>
    <p class="sp-konteks" data-bantuan-tetap>{{ $tgl($hariIni, 'l, j F Y') }}, {{ $terisi }} dari {{ $jumlahAtlet }} atlet sudah mengisi</p>

    @include('periodisasi._strip')
    @include('readiness._catatan-teknik')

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

    @if ($errors->has('keputusan'))
        <p class="sp-pesan sp-pesan-galat mt-6">{{ $errors->first('keputusan') }}</p>
    @endif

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
                        @include('pemulihan._keputusan', ['atlet' => $b['atlet'], 'keputusan' => $keputusanHariIni->get($b['atlet']->id)])
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    @php
        $jumlahKeputusan = array_sum(array_column($rekapKeputusan, 'jumlah'));
        $namaHasil = App\Support\Pemulihan\EvaluasiKeputusan::HASIL;
    @endphp
    <section class="sp-kartu mt-6" aria-labelledby="judul-evaluasi">
        <h2 id="judul-evaluasi" class="sp-hari-subjudul">Keputusan pelatih dan hasilnya</h2>
        <p class="sp-bantuan">
            Keputusan pelatih atas arah pemulihan dalam {{ RecoveryController::JENDELA_HARI }} hari terakhir, tanpa hari ini.
            Hasil dibaca dari arah pemulihan atlet keesokan harinya: lebih ringan berarti membaik, sama berarti tetap, lebih berat berarti memburuk.
        </p>
        @if ($jumlahKeputusan === 0)
            <p class="sp-redup mt-2">Belum ada keputusan yang tercatat. Catat lewat tombol di kartu "Perlu ditindaklanjuti".</p>
        @else
            <div class="sp-gulung mt-3">
                <table class="sp-tabel">
                    <thead>
                        <tr>
                            <th scope="col">Keputusan</th>
                            <th scope="col">Jumlah</th>
                            @foreach ($namaHasil as $n)
                                <th scope="col">{{ $n }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (App\Enums\KeputusanPelatih::cases() as $k)
                            @php $r = $rekapKeputusan[$k->value]; @endphp
                            <tr>
                                <td><strong>{{ $k->label() }}</strong></td>
                                <td>{{ $r['jumlah'] }}</td>
                                @foreach (array_keys($namaHasil) as $h)
                                    <td>{{ $r[$h] }}@if ($r['jumlah'] > 0 && $h !== 'belum') <small class="sp-redup">({{ round($r[$h] / $r['jumlah'] * 100) }}%)</small>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
