{{--
    Pelatih teknik tidak membaca jawaban kesehatan dan keluhan (D-1), jadi
    hitungannya bisa lebih kecil daripada layar pelatih fisik. Catatan ini
    SELALU tampil untuknya: bila hanya muncul saat angkanya berbeda, ia
    membocorkan bahwa hari itu ada atlet yang mengeluh. Kata "keluhan" sengaja
    tidak dipakai di layar ini (TodayTest menjaganya).
--}}
@cannot('viewComplaints', App\Models\ReadinessEntry::class)
    <p class="sp-konteks mt-3" data-bantuan-tetap>
        Jawaban soal kesehatan hanya dibaca pelatih fisik, jadi jumlah merah dan kuning di layarnya bisa berbeda.
    </p>
@endcannot
