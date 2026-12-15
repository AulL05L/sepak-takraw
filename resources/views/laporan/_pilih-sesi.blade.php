{{-- Pemilih sesi tes untuk laporan kondisi fisik. Butuh: $terpilih (TestSession|null). --}}
@php $daftarSesi = App\Models\TestSession::query()->orderByDesc('test_date')->orderByDesc('id')->get(['id', 'label', 'test_date']); @endphp
@if ($daftarSesi->count() > 1)
    <form method="GET" class="sp-cetak-pindah sp-pilih-sesi" data-kirim-otomatis>
        <label for="pilih-sesi" class="sp-label-isian">Sesi tes</label>
        <select id="pilih-sesi" name="sesi">
            @foreach ($daftarSesi as $s)
                <option value="{{ $s->id }}" @selected($terpilih?->id === $s->id)>{{ $s->label }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="sp-tombol">Tampilkan</button></noscript>
    </form>
@endif
