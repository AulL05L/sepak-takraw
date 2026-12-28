@extends('layouts.app')

@section('title', 'Batas warna · '.config('app.name'))

@section('content')
    <span class="sp-kicker">Riset &amp; pengaturan</span>
    <h1 class="sp-judul mt-1">Batas warna dan saran</h1>
    <p class="sp-bantuan">
        Angka yang menentukan warna kesiapan dan saran pemulihan. Nilai bawaan diambil dari literatur. Hanya pemegang pengaturan yang bisa menyetujui atau mengubahnya.
        Perubahan berlaku untuk isian berikutnya, tercatat di jejak audit, dan perubahan batas kesiapan menaikkan versi aturan.
        <a href="{{ route('dasar-ilmiah') }}">Dasar ilmiahnya</a>.
    </p>

    <p class="sp-konteks mt-3" data-bantuan-tetap>
        @if ($disetujui)
            ● Disetujui {{ $disetujuiOleh ?? 'pelatih' }}@if ($disetujuiPada), {{ \Carbon\Carbon::parse($disetujuiPada)->locale('id')->translatedFormat('j F Y') }}@endif. Versi aturan {{ $versi }}.
        @else
            ▲ Belum disetujui: layar lain masih menandai batas sebagai uji coba. Versi aturan {{ $versi }}.
        @endif
    </p>

    @if ($errors->any())
        <div class="sp-pesan sp-pesan-galat mt-4">@foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('ambang.update') }}" class="mt-6 grid gap-6">
        @csrf
        @method('PUT')
        @foreach ($kelompok as $judul => $butir)
            <section class="sp-kartu" aria-labelledby="ambang-{{ $loop->index }}">
                <h2 id="ambang-{{ $loop->index }}" class="sp-hari-subjudul">{{ $judul }}</h2>
                <div class="sp-ambang-grid mt-3">
                    @foreach ($butir as $kunci => [$label, $satuan, $bawaan, $min, $maks, $langkah, $rujukan])
                        @php
                            $nama = 'ambang['.str_replace('.', '__', $kunci).']';
                            $id = 'ambang-'.str_replace('.', '-', $kunci);
                            $kini = App\Http\Controllers\AmbangController::nilai($kunci);
                        @endphp
                        <div class="sp-ambang">
                            <label for="{{ $id }}" class="sp-label-isian">{{ $label }}</label>
                            <div class="sp-ambang-isian">
                                <input id="{{ $id }}" type="number" name="{{ $nama }}" step="{{ $langkah }}" min="{{ $min }}" max="{{ $maks }}" required
                                       value="{{ old('ambang.'.str_replace('.', '__', $kunci), $kini + 0) }}">
                                <span class="sp-redup">{{ $satuan }}</span>
                            </div>
                            <small class="sp-redup">Bawaan {{ $bawaan + 0 }} ({{ $rujukan }})@if ((float) $kini !== (float) $bawaan), <strong>diubah</strong>@endif</small>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        <label class="sp-ambang-setuju">
            <input type="hidden" name="disetujui" value="0">
            <input type="checkbox" name="disetujui" value="1" @checked(old('disetujui', $disetujui))>
            <span>Saya menyetujui batas di atas untuk dipakai menilai atlet.</span>
        </label>

        <div>
            <button type="submit" class="sp-tombol sp-tombol-utama">Simpan batas</button>
        </div>
    </form>
@endsection
