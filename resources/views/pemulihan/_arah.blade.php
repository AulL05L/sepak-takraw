{{--
    Arah pemulihan lengkap: label arah, kalimat, lalu tiap saran beserta
    alasannya. Dipakai atlet (setelah mengisi kesiapan) dan profil atlet.
    Butuh: $arah dari ArahPemulihan::dari(). Opsional: $judul, $untukAtlet.

    Dibuat ringkas: cara saran dibuat masuk ke tombol ⓘ di judul (sp-bantuan
    tepat setelah judul), dan alasan serta rujukan tiap saran jadi satu baris
    bergaya kutipan, "Karena ... (Penulis, tahun)". Bila tidak ada saran, kartu
    menyusut menjadi satu baris.
--}}
@php
    $simbolArah = ['pulihkan' => '◆', 'kurangi' => '▲', 'lanjut' => '●', 'belum' => '◇'];
    $id = 'judul-arah-'.($idArah ?? 'utama');
    $kosong = $arah['saran'] === [];
@endphp
<section class="sp-arah" data-arah="{{ $arah['arah'] }}" @if ($kosong) data-ringkas @endif aria-labelledby="{{ $id }}">
    <div class="sp-arah-kepala">
        <h2 id="{{ $id }}" class="sp-arah-judul">{{ $judul ?? 'Arah pemulihan hari ini' }}</h2>
        <p class="sp-bantuan">
            Dibuat otomatis dari isian pagi, nadi istirahat, dan beban latihan, mengikuti konsensus pemulihan olahraga (Kellmann dkk., 2018).
            Ambangnya masih sementara untuk uji coba.
            <a href="{{ route('dasar-ilmiah') }}">Lihat dasar ilmiahnya</a>.
        </p>
        <span class="sp-arah-label">{{ $simbolArah[$arah['arah']] }} {{ $arah['label'] }}</span>
    </div>
    <p class="sp-arah-kalimat">{{ $arah['kalimat'] }}</p>

    @unless ($kosong)
        <ol class="sp-arah-saran">
            @foreach ($arah['saran'] as $s)
                <li data-tema="{{ $s['tema'] }}" data-tingkat="{{ $s['tingkat'] }}">
                    @if ($s['namaTema'] !== $s['judul'] || $s['tingkat'] === 2)
                        <span class="sp-arah-tema">@if ($s['namaTema'] !== $s['judul']){{ $s['namaTema'] }}@endif @if ($s['tingkat'] === 2)<b>Penting</b>@endif</span>
                    @endif
                    <strong class="sp-arah-saran-judul">{{ $s['judul'] }}</strong>
                    <p class="sp-arah-saran-isi">{{ $s['isi'] }}</p>
                    @if (! empty($s['rincian']))
                        <dl class="sp-arah-rincian">
                            @foreach ($s['rincian'] as $r)
                                <div>
                                    <dt>{{ $r['nama'] }}</dt>
                                    <dd>{{ $r['takaran'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                    <p class="sp-arah-alasan">
                        Karena {{ \Illuminate\Support\Str::lcfirst(rtrim($s['alasan'], '.')) }}@if (! empty($s['rujukan'])) (<a href="{{ route('dasar-ilmiah') }}#pustaka">{{ $s['rujukan'] }}</a>)@endif.
                    </p>
                </li>
            @endforeach
        </ol>
    @endunless
</section>
