{{--
    Arah pemulihan lengkap: label arah, kalimat, lalu tiap saran beserta
    alasannya. Dipakai atlet (setelah mengisi kesiapan) dan profil atlet.
    Butuh: $arah dari ArahPemulihan::dari(). Opsional: $judul, $untukAtlet.
--}}
@php
    $simbolArah = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇'];
@endphp
<section class="sp-arah" data-arah="{{ $arah['arah'] }}" aria-labelledby="judul-arah-{{ $idArah ?? 'utama' }}">
    <div class="sp-arah-kepala">
        <h2 id="judul-arah-{{ $idArah ?? 'utama' }}" class="sp-arah-judul">{{ $judul ?? 'Arah pemulihan hari ini' }}</h2>
        <span class="sp-arah-label">{{ $simbolArah[$arah['arah']] }} {{ $arah['label'] }}</span>
    </div>
    <p class="sp-arah-kalimat">{{ $arah['kalimat'] }}</p>

    @if ($arah['saran'] !== [])
        <ol class="sp-arah-saran">
            @foreach ($arah['saran'] as $s)
                <li data-tema="{{ $s['tema'] }}" data-tingkat="{{ $s['tingkat'] }}">
                    <span class="sp-arah-tema">{{ $s['namaTema'] }}@if ($s['tingkat'] === 2) &middot; penting @endif</span>
                    <strong class="sp-arah-saran-judul">{{ $s['judul'] }}</strong>
                    <p class="sp-arah-saran-isi">{{ $s['isi'] }}</p>
                    <p class="sp-arah-alasan" data-bantuan-tetap>Dasar: {{ $s['alasan'] }}</p>
                </li>
            @endforeach
        </ol>
    @elseif ($arah['arah'] === 'lanjut')
        <p class="sp-arah-kosong">Tidak ada tanda yang perlu ditindaklanjuti. Tetap jaga tidur, makan, dan minum seperti biasa.</p>
    @endif

    <p class="sp-arah-catatan" data-bantuan-tetap>
        Saran dibuat otomatis dari isian pagi, nadi istirahat, dan beban latihan. Ambangnya masih sementara untuk uji coba (demo).
    </p>
</section>
