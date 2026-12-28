{{--
    Atlet yang belum dites, dikumpulkan di bawah tabel Kekuatan. Di dalam tabel
    barisnya hanya berisi "belum diuji" dan mendorong yang sudah dites ke bawah.

    Menerima: $belum (baris $beban yang belum punya nilai) dan $sebutan ("1RM"
    untuk semua gerakan, atau nama satu gerakan di kalkulator).
--}}
@if ($belum->isNotEmpty())
    <div class="sp-belum-dites mt-4" data-belum-dites>
        <h3>Belum dites {{ $sebutan }} di {{ explode(' · ', $sesiAktif['label'])[0] }}: {{ $belum->count() }} atlet</h3>
        <ul>
            @foreach ($belum as $b)
                <li><a href="{{ route('athletes.detail', $b['atlet']) }}">{{ $b['atlet']->label }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
