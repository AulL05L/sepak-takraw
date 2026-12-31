@extends('layouts.app')

@section('title', 'Isi hasil tes '.$sesi->label.' · '.config('app.name'))

{{--
    Isi hasil tes model tabel: atlet ke bawah, item tes ke samping, sekali simpan.
    Pindah sel, tempel dari Excel, dan memilih satu tes ada di app.js
    (data-tabel-isian). Tanpa JavaScript ini tetap formulir biasa yang terkirim utuh.
--}}
@php
    use App\Support\Tests\IsianTes;

    $bag = $errors->getBag('hasil_tes');
    $punyaGalat = $bag->any();
    $koma = fn (mixed $n): string => str_replace('.', ',', (string) $n);

    // Satu entri per kolom isian, dihitung sekali untuk kepala tabel dan tiap baris.
    $kolom = $butir->flatMap(fn ($item) => collect(IsianTes::sisi($item))->flatMap(
        fn (string $sisi) => array_map(fn (array $k) => [
            'item' => $item,
            'sisi' => $sisi,
            'kunci' => $k['kunci'],
            // "detik"; "Kanan (detik)"; "Kanan beban (kg)".
            'judul' => match (true) {
                $sisi === '' => $k['judul'],
                $k['kunci'] === 'value' => ucfirst($sisi).($k['judul'] === '' ? '' : " ({$k['judul']})"),
                default => ucfirst($sisi).' '.lcfirst($k['judul']),
            },
        ], IsianTes::kotak($item)),
    ));
    $perItem = $kolom->groupBy(fn ($k) => $k['item']->id);
    $perKomponen = $butir->groupBy('biomotor');

    $adaRast = $butir->contains(fn ($i) => $i->calc_type === App\Enums\CalcType::Rast);
    $tanpaBerat = $atlet->reject(fn ($a) => isset($berat[$a->id]))->count();
@endphp

@section('content')
    <a href="/tes/{{ $sesi->id }}#tab-hasil-tes-fisik" class="sp-redup">&larr; {{ $sesi->label }}</a>

    <span class="sp-kicker mt-2">Isi hasil tes{{ $sesi->tanggal_perkiraan ? '' : ' · '.$sesi->test_date->translatedFormat('j F Y') }}</span>
    <h1 class="sp-judul mt-1">{{ $sesi->label }}</h1>

    @if ($punyaGalat)
        <div class="sp-pesan sp-pesan-galat mt-4" role="alert">
            <p><strong>Belum ada yang tersimpan.</strong> Betulkan ini dulu, lalu simpan lagi. Isian lain masih ada di tabel.</p>
            <ul class="sp-isian-galat">
                @foreach (array_slice($bag->all(), 0, 6) as $galat)
                    <li>{{ $galat }}</li>
                @endforeach
                @if ($bag->count() > 6)
                    <li>dan {{ $bag->count() - 6 }} sel lain yang ditandai merah.</li>
                @endif
            </ul>
        </div>
    @endif

    @if ($atlet->isEmpty() || $butir->isEmpty())
        <p class="sp-pesan mt-5">{{ $atlet->isEmpty() ? 'Belum ada atlet di cabor ini.' : 'Belum ada item tes untuk cabor ini.' }}</p>
    @else
        <form method="POST" action="{{ route('tes.tabel.store', $sesi) }}" class="mt-5" data-tabel-isian data-catat-waktu autocomplete="off">
            @csrf

            <div class="sp-isian-alat">
                <div class="sp-penyaring-isian">
                    <label for="pilih-tes" class="sp-label-isian">Tes yang diisi</label>
                    <select id="pilih-tes" data-tabel-pilih>
                        <option value="">Semua tes</option>
                        @foreach ($perKomponen as $komponen => $isi)
                            <optgroup label="{{ $komponen }}">
                                @if ($isi->count() > 1)
                                    <option value="k:{{ $komponen }}">Semua {{ $komponen }}</option>
                                @endif
                                @foreach ($isi as $item)
                                    <option value="i:{{ $item->id }}">{{ $item->name }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <p class="sp-redup sp-isian-petunjuk" data-bantuan-tetap>
                    Bisa tempel dari Excel: salin kolom angkanya, klik sel pertama, lalu Ctrl+V. Pastikan urutan atletnya sama.
                    Enter dan tombol panah untuk pindah sel.
                </p>
            </div>

            @if ($adaRast && $tanpaBerat > 0)
                <p class="sp-konteks mt-3" data-bantuan-tetap data-hanya-item="{{ $butir->firstWhere('calc_type', App\Enums\CalcType::Rast)->id }}">
                    {{ $tanpaBerat }} atlet belum punya berat badan di sesi ini. Waktu RAST tetap bisa disimpan, nilainya dihitung setelah beratnya diisi di
                    <a href="/tes/{{ $sesi->id }}">pengukuran tubuh</a>.
                </p>
            @endif

            <div class="sp-isian-wadah mt-3" role="region" aria-label="Tabel hasil tes" tabindex="0">
                <table class="sp-isian-tabel">
                    <thead>
                        <tr>
                            <th scope="col" rowspan="2" class="sp-isian-atlet">Atlet</th>
                            @foreach ($perItem as $idItem => $k)
                                @php $item = $k->first()['item']; @endphp
                                <th scope="colgroup" colspan="{{ $k->count() }}" data-item="{{ $idItem }}" data-komponen="{{ $item->biomotor }}" class="sp-isian-mulai">{{ $item->name }}</th>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach ($perItem as $idItem => $kelompok)
                                @foreach ($kelompok as $k)
                                    <th scope="col" data-item="{{ $idItem }}" data-komponen="{{ $k['item']->biomotor }}" @class(['sp-isian-mulai' => $loop->first])>{{ $k['judul'] }}</th>
                                @endforeach
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($atlet as $a)
                            <tr>
                                <th scope="row" class="sp-isian-atlet">
                                    {{ $a->label }}
                                    @if ($a->label !== $a->code)<small>{{ $a->code }}</small>@endif
                                    @unless ($a->is_active)<small>nonaktif</small>@endunless
                                </th>
                                @foreach ($perItem as $idItem => $kelompok)
                                    @foreach ($kelompok as $k)
                                        @php
                                            $sel = "{$a->id}.{$idItem}.{$k['sisi']}";
                                            $baris = $hasil->get($sel);
                                            $asal = $koma(data_get($baris?->inputs, $k['kunci']));
                                            $jalur = "{$a->id}.{$idItem}.".($k['sisi'] === '' ? '' : $k['sisi'].'.').$k['kunci'];
                                            $nilai = $punyaGalat ? (old("hasil.{$jalur}") ?? $asal) : $asal;
                                            $berlaku = $k['item']->berlakuUntuk($a->sport, $a->position);
                                            $nama = 'hasil['.str_replace('.', '][', $jalur).']';
                                        @endphp
                                        <td data-item="{{ $idItem }}" data-komponen="{{ $k['item']->biomotor }}" @class(['sp-isian-mulai' => $loop->first])>
                                            <input type="text" inputmode="decimal" name="{{ $nama }}" value="{{ $nilai }}"
                                                   data-sel="{{ $sel }}" data-asal="{{ $asal }}"
                                                   aria-label="{{ $a->label }}, {{ $k['item']->name }}, {{ $k['judul'] }}"
                                                   @if ($bag->has($sel)) aria-invalid="true" title="{{ $bag->first($sel) }}" @elseif (! $berlaku) title="Bukan tes untuk {{ $a->position }}" @endif
                                                   @disabled(! $berlaku || (! $a->is_active && $baris === null))>
                                        </td>
                                    @endforeach
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="sp-tes-simpan sp-isian-simpan">
                <button type="submit" class="sp-tombol sp-tombol-utama">Simpan semua</button>
                <span class="sp-redup" data-tabel-kabar role="status"></span>
            </div>

            {{-- HARUS bidang terakhir: tandanya hilang bila PHP memotong isian (StoreTestTableRequest). --}}
            <input type="hidden" name="_akhir" value="1">
        </form>
    @endif
@endsection
