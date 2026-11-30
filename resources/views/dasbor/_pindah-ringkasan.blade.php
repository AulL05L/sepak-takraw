@php
    /*
     * Pindah antara dua layar ringkasan — HANYA untuk peran yang berhak atas
     * keduanya.
     *
     * Kedua layar ini sengaja tidak disatukan, hanya menunya. "Ringkasan"
     * memuat agregat skuad tanpa data per atlet dan terbuka untuk manajemen
     * (CB-4); "Ringkasan tim" memuat heatmap per atlet dan justru TERTUTUP
     * untuk manajemen. Menggabungkan isinya akan memberi manajemen data per
     * atlet lewat pintu belakang. Yang berhak atas keduanya hanya pelatih
     * fisik, dan hanya dia yang melihat tombol ini.
     *
     * Dibangun dari Policy, bukan dari daftar peran: kalau hak akses berubah
     * suatu hari, tombol ini ikut berubah sendiri.
     */
    $pengguna = auth()->user();
    $bolehTim = $pengguna->can('viewTeam', App\Models\TestResult::class);
    $bolehAgregat = $pengguna->can('viewSummary', App\Models\ReadinessEntry::class);
    $diTim = request()->is('dasbor/ringkasan-tim');
@endphp

@if ($bolehTim && $bolehAgregat)
    <nav class="sp-pindah mt-3" aria-label="Pilih tampilan ringkasan">
        <a href="{{ route('dasbor.ringkasan-tim') }}" class="sp-pindah-item"
           @if ($diTim) aria-current="page" @endif>Per atlet</a>
        <a href="{{ route('ringkasan') }}" class="sp-pindah-item"
           @unless ($diTim) aria-current="page" @endunless>Ringkasan skuad</a>
    </nav>
@endif
