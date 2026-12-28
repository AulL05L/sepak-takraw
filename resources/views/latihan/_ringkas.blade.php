@php
    /*
     * Ringkasan satu sesi latihan.
     *
     * Hanya dirender untuk pembaca yang melihat SELURUH baris sesi ini —
     * controller yang memutuskan lewat $bolehTim. Atlet membuka layar yang
     * sama tetapi hanya memuat barisnya sendiri; rerata skuad di atas satu
     * baris akan salah, dan rerata skuad yang benar akan memberinya angka
     * tentang atlet lain.
     *
     * Penyebut "dari N" dilabeli: N adalah jumlah BARIS kehadiran sesi ini,
     * bukan skuad. Atlet yang masuk daftar setelah sesi dicatat tidak punya
     * baris, jadi kalimat "seluruh skuad hadir" bisa dibantah dengan
     * menghitung tabel di bawahnya; yang benar hanya "yang tercatat".
     *
     * Tiap grafik di sini punya padanan teks. Batangnya hiasan yang membantu;
     * angkanya yang menjadi jawaban.
     */
    $f0 = fn (?float $v): string => $v === null ? '—' : number_format($v, 0, ',', '.');
    $f1 = fn (?float $v): string => $v === null ? '—' : number_format($v, 1, ',', '.');
@endphp

<section class="sp-ringkas-sesi mt-6" aria-labelledby="judul-ringkas">
    <h2 id="judul-ringkas" class="sp-kepala-bagian">Ringkasan sesi</h2>

    <div class="sp-ringkas-kartu mt-3">
        <div class="sp-kartu sp-kartu-angka">
            <span class="sp-kicker">Kehadiran</span>
            <p class="sp-nilai-besar">{{ $ringkas['hadir'] }} <span class="sp-redup">dari {{ $ringkas['jumlah_baris'] }} atlet tercatat</span></p>
            @php
                /*
                 * Dirangkai di PHP, bukan dengan $loop->last di Blade: yang
                 * dicetak hanya kategori yang jumlahnya di atas nol, jadi
                 * "terakhir" di daftar penuh belum tentu terakhir di layar —
                 * dan itu meninggalkan koma menggantung.
                 */
                $tidakHadir = collect($ringkas['kehadiran'])
                    ->filter(fn (array $k) => ! $k['hadir'] && $k['jumlah'] > 0)
                    ->map(fn (array $k) => $k['jumlah'].' '.strtolower($k['label']))
                    ->implode(', ');
            @endphp
            <p class="sp-bantuan">
                @if ($ringkas['hadir'] === $ringkas['jumlah_baris'])
                    Semua atlet yang tercatat hadir.
                @elseif ($tidakHadir !== '')
                    {{ $tidakHadir }}.
                @endif
            </p>
        </div>

        <div class="sp-kartu sp-kartu-angka">
            <span class="sp-kicker">Beban sesi</span>
            <p class="sp-nilai-besar">{{ $f0((float) $ringkas['total_beban']) }} <span class="sp-redup">AU</span></p>
            <p class="sp-bantuan">
                Rata-rata {{ $f1($ringkas['rerata_beban']) }} AU per atlet, dari
                {{ $ringkas['terisi'] }} atlet yang RPE-nya sudah masuk.
            </p>
        </div>

        <div class="sp-kartu sp-kartu-angka">
            <span class="sp-kicker">RPE rata-rata</span>
            <p class="sp-nilai-besar">{{ $f1($ringkas['rerata_rpe']) }}</p>
            <p class="sp-bantuan">
                @if ($ringkas['belum_isi'] > 0)
                    <strong>{{ $ringkas['belum_isi'] }} atlet hadir belum mengisi RPE.</strong>
                    Angka di atas belum memuat mereka.
                @else
                    Seluruh atlet yang hadir sudah mengisi RPE.
                @endif
            </p>
        </div>
    </div>

    {{-- Sebaran RPE. Kolom kosong sengaja tetap digambar: "tidak ada yang merasa seberat itu" adalah informasi. --}}
    @if ($ringkas['terisi'] > 0)
        <h3 class="sp-kepala-bagian mt-6">Sebaran RPE</h3>
        <p class="sp-bantuan">
            Berapa atlet memilih tiap angka. Satu sesi yang seluruh atletnya memilih angka berdekatan
            terasa sama untuk semua; sebaran yang melebar berarti sesi yang sama terasa sangat berbeda.
        </p>

        <ul class="sp-sebaran mt-3">
            @foreach ($ringkas['sebaran'] as $s)
                <li class="sp-sebaran-kolom">
                    <span class="sp-sebaran-jumlah" aria-hidden="true">{{ $s['jumlah'] > 0 ? $s['jumlah'] : '' }}</span>
                    <span class="sp-sebaran-batang"
                          style="--tinggi: {{ $ringkas['puncak'] > 0 ? round($s['jumlah'] / $ringkas['puncak'] * 100) : 0 }}%"
                          @if ($s['jumlah'] > 0) data-terisi @endif></span>
                    <span class="sp-sebaran-label" aria-hidden="true">{{ $s['rpe'] }}</span>
                    <span class="sr-only">RPE {{ $s['rpe'] }}: {{ $s['jumlah'] }} atlet</span>
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Latar belakang: sesi ini berada di mana dibanding beberapa sesi sebelumnya. --}}
    @if ($tren !== null)
        <h3 class="sp-kepala-bagian mt-6">Rata-rata beban, {{ count($tren['baris']) }} sesi terakhir</h3>
        <p class="sp-bantuan">
            Tiap batang satu sesi, yang paling kanan sesi ini. Rata-ratanya memakai atlet yang benar-benar
            punya beban di sesi itu, bukan seluruh skuad: sesi yang RPE-nya baru separuh masuk akan
            terlihat ringan kalau dibagi jumlah skuad.
        </p>

        <ul class="sp-tren-sesi mt-3">
            @foreach ($tren['baris'] as $b)
                <li class="sp-tren-kolom" @if ($b['ini']) data-ini @endif>
                    {{--
                        Angkanya di atas batang, bukan hanya di daftar lipat.
                        Beban antar sesi sering berdekatan, jadi batang saja
                        tidak membedakan apa pun; sumbu nol tetap dipertahankan
                        karena beban nol memang berarti tidak berlatih, dan
                        memotong sumbu akan membesar-besarkan selisih kecil.
                    --}}
                    <span class="sp-tren-nilai" aria-hidden="true">{{ $b['rerata'] === null ? '—' : $f0($b['rerata']) }}</span>
                    <span class="sp-tren-batang"
                          style="--tinggi: {{ $b['rerata'] === null ? 0 : round($b['rerata'] / $tren['puncak'] * 100) }}%"></span>
                    <span class="sp-tren-label" aria-hidden="true"><span class="sp-tren-hari">{{ $b['tanggal']->format('j') }}</span><span class="sp-tren-bulan"> {{ $b['tanggal']->translatedFormat('M') }}</span></span>
                    <span class="sr-only">
                        {{ $b['label'] }}: {{ $b['rerata'] === null ? 'belum ada beban' : $f0($b['rerata']).' AU rata-rata dari '.$b['n'].' atlet' }}@if ($b['ini']) , sesi ini @endif
                    </span>
                </li>
            @endforeach
        </ul>

        <details class="sp-rinci-bantuan mt-3">
            <summary>Angka tiap sesi</summary>
            <dl>
                @foreach ($tren['baris'] as $b)
                    <div>
                        <dt>{{ $b['label'] }}@if ($b['ini']) <strong>· sesi ini</strong> @endif</dt>
                        <dd>{{ $b['rerata'] === null ? 'belum ada beban' : $f0($b['rerata']).' AU ('.$b['n'].' atlet)' }}</dd>
                    </div>
                @endforeach
            </dl>
        </details>
    @endif
</section>
