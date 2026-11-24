{{-- K-14: penanda tampil selama ambang warna belum punya rujukan. Dipakai semua layar yang menampilkan warna status. --}}
@unless ($ambangBerujukan)
    <p class="sp-pesan sp-pesan-ingat mt-4">
        Ambang warna masih sementara: belum berujukan literatur dan belum dikonfirmasi pelatih.
        Anggap warna hanya sebagai petunjuk awal.
    </p>
@endunless
