{{--
    Kekuatan, mode % Performance: 1RM tiap atlet dibanding target kg pelatih.
    Warna dan simbolnya sama dengan Ringkasan tim (✓ ! ✕), dari Persentase.
    Bagian dari dasbor.kekuatan; memakai variabel dan fungsi kecil dari sana.
--}}
@php
    $simbol = ['hijau' => '✓', 'kuning' => '!', 'merah' => '✕'];
    $ambangH = (int) App\Support\Benchmark\Persentase::AMBANG_HIJAU;
    $ambangK = (int) App\Support\Benchmark\Persentase::AMBANG_KUNING;
    $angkaTarget = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp

<ul class="sp-legenda-pil mt-5">
    <li data-warna="hijau"><span aria-hidden="true">✓</span> {{ $ambangH }}% atau lebih: sudah baik</li>
    <li data-warna="kuning"><span aria-hidden="true">!</span> {{ $ambangK }}-{{ $ambangH }}%: perlu dipantau</li>
    <li data-warna="merah"><span aria-hidden="true">✕</span> di bawah {{ $ambangK }}%: perlu dikejar</li>
    <li class="sp-legenda-pil-catatan"><span aria-hidden="true">ⓘ</span> Ambang sementara, sama dengan Ringkasan tim.</li>
</ul>

@unless ($adaTarget)
    <p class="sp-pesan sp-pesan-ingat mt-4">
        Belum ada target 1RM. Persen baru bisa dihitung setelah target kg per gerakan diisi
        @if ($bolehAturTarget) di bagian "Atur target" di bawah tabel. @else oleh pelatih fisik. @endif
    </p>
@endunless

<section class="mt-5" aria-labelledby="judul-persen">
    <h2 id="judul-persen" class="sp-hari-subjudul">% Performance 1RM terhadap target</h2>
    <p class="sp-hari-bantuan">
        Persen = 1RM ÷ target × 100. Target putra dan putri bisa berbeda. "—" berarti belum dites;
        "tanpa target" berarti target gerakan itu belum diisi.
    </p>

    <div class="sp-kartu sp-gulung sp-gulung-tinggi p-0">
        <table class="sp-heatmap">
            <caption class="sr-only">Persen 1RM terhadap target per atlet dan gerakan</caption>
            <thead>
                <tr>
                    <th scope="col" class="sp-heatmap-atlet">Atlet</th>
                    <th scope="col" class="sp-heatmap-cacah">Rerata</th>
                    @foreach ($kolom as $k)
                        <th scope="col">{{ $judulKolom($k) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($persenBaris as $b)
                    @php $atlet = $b['atlet']; @endphp
                    <tr>
                        <th scope="row" class="sp-heatmap-atlet">
                            <a href="{{ route('athletes.detail', $atlet) }}" class="sp-heatmap-kode">{{ $atlet->code }}</a>
                            <span class="sp-heatmap-meta">
                                {{ $atlet->position ? ucfirst($atlet->position) : 'posisi kosong' }} · {{ $namaGender[$atlet->gender ?? ''] }}
                            </span>
                        </th>
                        <td class="sp-heatmap-cacah sp-sel" data-warna="{{ $b['rerata'] === null ? '' : App\Support\Benchmark\Persentase::warna($b['rerata']) }}">
                            {{ $b['rerata'] === null ? '—' : $f($b['rerata'], 1).'%' }}
                        </td>
                        @foreach ($kolom as $k)
                            @php $sel = $b['sel'][$k['kunci']]; @endphp
                            <td class="sp-sel" data-warna="{{ $sel['warna'] }}" data-status="{{ $sel['status'] }}"
                                @if ($sel['nilai'] !== null) title="1RM ≈ {{ $f($sel['nilai'], 1) }} kg{{ $sel['target'] ? ' · target '.$f($sel['target'], 1).' kg' : '' }}" @endif>
                                <span class="sp-sel-nama">{{ $judulKolom($k) }}</span>
                                <span class="sp-sel-nilai">
                                    @if ($sel['status'] === 'nilai')
                                        <span aria-hidden="true">{{ $simbol[$sel['warna']] }}</span> {{ $f($sel['persen'], 1) }}%
                                    @elseif ($sel['status'] === 'belum_diuji')
                                        —
                                    @else
                                        tanpa target
                                    @endif
                                </span>
                                <span class="sp-sel-baca">
                                    {{ match ($sel['status']) { 'nilai' => $sel['warna'], 'belum_diuji' => 'belum diuji', default => 'belum ada target' } }}
                                </span>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="sp-bantuan mt-2">Arahkan kursor ke sel untuk melihat 1RM dan targetnya dalam kg.</p>
</section>

@if ($bolehAturTarget)
    <details class="sp-rincian mt-6" @unless ($adaTarget) open @endunless id="atur-target">
        <summary>Atur target 1RM (kg)</summary>
        <form method="POST" action="{{ route('dasbor.kekuatan.target') }}" class="sp-kartu mt-2">
            @csrf
            @method('PUT')
            <p class="sp-bantuan mt-0">
                Kosongkan untuk "belum ada target". Target berlaku untuk semua sesi dan juga dipakai Ringkasan tim
                serta laporan Google Sheets.
            </p>
            <table class="sp-tabel mt-3">
                <thead>
                    <tr>
                        <th scope="col">Gerakan</th>
                        <th scope="col">Target putra (kg)</th>
                        <th scope="col">Target putri (kg)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($itemTarget as $t)
                        <tr>
                            <th scope="row">{{ $t['nama'] }}</th>
                            <td>
                                <label class="sr-only" for="target-l-{{ $t['id'] }}">Target putra {{ $t['nama'] }}</label>
                                <input id="target-l-{{ $t['id'] }}" type="number" step="0.5" min="1" max="999"
                                       name="target[{{ $t['id'] }}][l]" value="{{ old('target.'.$t['id'].'.l', $angkaTarget($t['target_l'])) }}">
                            </td>
                            <td>
                                <label class="sr-only" for="target-p-{{ $t['id'] }}">Target putri {{ $t['nama'] }}</label>
                                <input id="target-p-{{ $t['id'] }}" type="number" step="0.5" min="1" max="999"
                                       name="target[{{ $t['id'] }}][p]" value="{{ old('target.'.$t['id'].'.p', $angkaTarget($t['target_p'])) }}">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($errors->any())
                <p class="sp-pesan sp-pesan-galat mt-3" role="alert">{{ $errors->first() }}</p>
            @endif
            <button type="submit" class="sp-tombol sp-tombol-utama mt-4">Simpan target</button>
        </form>
    </details>
@endif
