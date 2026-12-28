{{-- K-14: penanda tampil selama ambang warna belum punya rujukan. Dipakai semua layar yang menampilkan warna status. --}}
@unless ($ambangBerujukan)
    <p class="sp-pesan sp-pesan-ingat mt-4">
        Batas warna masih uji coba. Anggap warna sebagai petunjuk awal.
    </p>
@endunless
