{{-- Kategori BMI klien. Tidak ada merah: ini kategori ukuran tubuh, bukan peringatan. --}}
@php
    $kategori = $baris->bmiCategory();
@endphp
<span class="sp-lencana {{ $kategori === 'NORMAL' ? 'sp-lencana-sukses' : ($kategori === 'TINGGI' ? 'sp-lencana-aksen' : '') }}">{{ $kategori }}</span>
