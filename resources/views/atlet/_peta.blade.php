{{--
    Bagian pertama tab Hasil tes: jarak ke target per tes, sama bentuknya dengan
    grafik di Perkembangan tim tetapi untuk satu atlet. Tidak memuat angka tim
    apa pun, jadi aman untuk atlet di profilnya sendiri (D-38).

    Tes yang tidak bisa jadi batang (belum punya target, tidak ikut di sesi
    terakhir, atau sudah tidak dipakai) tetap bisa dibuka lewat tombol di bawah.
--}}
@php $lain = collect($kartu)->whereIn('id', $peta['lain']); @endphp
<section class="sp-kartu sp-peta mt-6" data-bagian="peta" aria-labelledby="judul-peta">
    <h2 class="sp-kepala-bagian" id="judul-peta">Sejauh apa dari target</h2>
    @if ($kartu === [])
        <p class="sp-pesan mt-3">Belum ada hasil tes untuk atlet ini.</p>
    @else
        @if ($peta['baris'] === [])
            <p class="sp-pesan mt-3">Belum bisa dibandingkan dengan target. Yang tampil hasil tes terakhir apa adanya.</p>
        @else
        <p class="sp-bantuan">
            Hasil di {{ $radar['sesi'] ?? 'tes terakhir' }}, dibandingkan dengan target {{ ['L' => 'putra', 'P' => 'putri'][$athlete->gender] ?? 'yang sama untuk putra dan putri' }}.
            Makin panjang selalu makin baik, termasuk tes lari yang waktunya makin kecil makin baik.
            Batas warna masih uji coba.
        </p>
        @endif
        @if ($peta['baris'] !== [])
            @if (count($peta['baris']) > 1)
                @php $kuat = $peta['baris'][0]; $lemah = $peta['baris'][count($peta['baris']) - 1]; @endphp
                <p class="sp-peta-kalimat">
                    Paling kuat: <strong>{{ $kuat['nama'] }}</strong>, {{ $f($kuat['terlemah'], 0) }}% dari target.
                    Paling jauh dari target: <strong>{{ $lemah['nama'] }}</strong>, {{ $f($lemah['terlemah'], 0) }}%.
                </p>
            @endif
            <p class="sp-redup" data-bantuan-tetap>Tekan salah satu tes untuk melihat rinciannya.</p>
            @include('partials.batang-target', ['awalan' => 'tes-', 'namaLalu' => 'tes sebelumnya'])
        @endif

        @if ($lain->isNotEmpty())
            <h3 class="sp-peta-subjudul">{{ $peta['baris'] === [] ? 'Tekan salah satu tes untuk melihat rinciannya' : 'Tes lain' }}</h3>
            <ul class="sp-peta-tanpa">
                @foreach ($lain as $k)
                    <li>
                        <a href="#tes-{{ $k['id'] }}" data-buka-rinci aria-haspopup="dialog">
                            {{ $k['nama'] }}
                            <strong>{{ implode(' / ', array_map(fn ($t) => $t === null ? '–' : $f($t['nilai'], $k['desimal']), $k['terakhir'])) }}</strong>
                            <span class="sp-redup">{{ $k['satuan'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($peta['belum'] !== [])
            <p class="sp-redup mt-3" data-bantuan-tetap>Belum pernah dites: {{ implode(', ', $peta['belum']) }}.</p>
        @endif
    @endif
</section>
