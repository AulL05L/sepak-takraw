{{--
    Pop-up satu atlet di Nilai per atlet: jarak ke target tiap tes pada sesi yang
    sedang dilihat. Angkanya dari baris tabel yang sama, tidak dihitung ulang.
    Aturan pop-up lain berlaku: di luar tabel, dan tanpa p.sp-bantuan.
--}}
@php
    $atlet = $b['atlet'];
    $id = 'atlet-'.$atlet->id;
    $rinci = $b['rinci'];
@endphp
<dialog class="sp-rinci" id="{{ $id }}" aria-labelledby="{{ $id }}-nama" data-rinci data-hanya-js>
    <header class="sp-rinci-kepala">
        <div>
            <h2 id="{{ $id }}-nama">{{ $atlet->label }}</h2>
            <p class="sp-redup">
                {{ $namaSesi($sesiAktif) }} &middot; {{ $atlet->position ? ucfirst($atlet->position) : (App\Support\Cabor\Cabor::posisi($atlet->sport) === [] ? App\Support\Cabor\Cabor::nama($atlet->sport) : 'posisi kosong') }}
                &middot; {{ $namaGender[$atlet->gender] ?? 'gender kosong' }}
            </p>
        </div>
        <button type="button" class="sp-tombol sp-tombol-garis" data-tutup-rinci>Tutup</button>
    </header>

    <div class="sp-rinci-isi">
        <dl class="sp-rinci-angka">
            <div>
                <dt>Rata-rata</dt>
                <dd><strong>{{ $f($b['rerata'], 0) }}%</strong> dari target</dd>
            </div>
            <div>
                <dt>Perlu dikejar</dt>
                <dd><strong>{{ $b['jumlah_merah'] }} dari {{ $b['jumlah_persen'] }}</strong> tes di bawah {{ $ambangK }}%</dd>
            </div>
        </dl>

        @include('partials.batang-target', [
            'peta' => $rinci['peta'],
            'simbolTarget' => $simbol,
            'namaLalu' => $sesiLalu === null ? '' : $namaSesi($sesiLalu),
        ])

        @if ($rinci['tak_terbanding'] !== [])
            <p class="sp-redup sp-rinci-catatan">Ada nilainya, belum bisa dibandingkan dengan target: {{ implode(', ', $rinci['tak_terbanding']) }}.</p>
        @endif
        @if ($rinci['belum'] !== [])
            <p class="sp-redup sp-rinci-catatan">Belum dites di {{ $namaSesi($sesiAktif) }}: {{ implode(', ', $rinci['belum']) }}.</p>
        @endif

        <p class="sp-rinci-kaki"><a class="sp-tombol sp-tombol-garis" href="{{ route('athletes.detail', $atlet) }}">Buka profil lengkap</a></p>
    </div>
</dialog>
