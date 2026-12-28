{{--
    Batang jarak ke target, satu per tes, dari yang terkuat. Isinya dari
    App\Support\Benchmark\PetaTarget::susun().

    Menerima: $peta, $f, $simbolTarget, dan $namaLalu (sebutan tes pembanding).
    $awalan membuat tiap baris membuka pop-up "#{awalan}{id}"; tanpa itu
    barisnya hanya dibaca. $legenda false bila arti warnanya sudah ada di halaman.

    Panjang batang = posisi sekarang, garis kecil putih = posisi di tes
    pembanding, garis tegak = target. Warna selalu ditemani simbol dan angka.
--}}
@php
    use App\Support\Benchmark\Persentase;

    $awalan ??= null;
    $legenda ??= true;
    $sebutanSisi = ['' => '', 'kanan' => 'Kanan', 'kiri' => 'Kiri'];
    $gerak = ['membaik' => ['↑', 'membaik'], 'stabil' => ['→', 'stabil'], 'menurun' => ['↓', 'menurun']];
    $letak = fn (float $v): float => round(min($v, $peta['skala']) / $peta['skala'] * 100, 2);
    $adaLalu = collect($peta['baris'])->contains(fn ($b) => collect($b['sisi'])->contains(fn ($s) => $s['lalu'] !== null));
    $hijau = $f(Persentase::AMBANG_HIJAU, 0);
    $kuning = $f(Persentase::AMBANG_KUNING, 0);
@endphp
<ul class="sp-legenda-pil mt-3">
    @if ($legenda)
        <li data-warna="hijau">{{ $simbolTarget['hijau'] }} {{ $hijau }}% ke atas</li>
        <li data-warna="kuning">{{ $simbolTarget['kuning'] }} {{ $kuning }} sampai {{ $hijau }}%</li>
        <li data-warna="merah">{{ $simbolTarget['merah'] }} di bawah {{ $kuning }}%</li>
    @endif
    @if ($adaLalu)
        <li class="sp-legenda-pil-catatan"><span class="sp-peta-contoh-lalu" aria-hidden="true"></span> posisi di {{ $namaLalu }}</li>
    @endif
</ul>

<ol class="sp-peta-daftar mt-3" style="--target: {{ $letak(100) }}%">
    <li class="sp-peta-sumbu" aria-hidden="true"><span>Target 100%</span></li>
    @foreach ($peta['baris'] as $b)
        <li>
            <{{ $awalan === null ? 'div' : 'a' }} class="sp-peta-baris" @if ($awalan !== null) href="#{{ $awalan }}{{ $b['id'] }}" data-buka-rinci aria-haspopup="dialog" @endif>
                <span class="sp-peta-nama">{{ $b['nama'] }}</span>
                <span class="sp-peta-sisi">
                    @foreach ($b['sisi'] as $kunci => $s)
                        <span class="sp-peta-satu">
                            <span class="sp-peta-ki">{{ $sebutanSisi[$kunci] }}</span>
                            <span class="sp-peta-jalur" aria-hidden="true">
                                <span class="sp-peta-batang" data-warna="{{ $s['warna'] }}" style="width: {{ $letak($s['kini']) }}%"></span>
                                @if ($s['lalu'] !== null)
                                    <span class="sp-peta-lalu" style="left: {{ $letak($s['lalu']) }}%" title="{{ ucfirst($namaLalu) }}: {{ $f($s['lalu'], 0) }}% dari target"></span>
                                @endif
                            </span>
                            <span class="sp-peta-angka" data-warna="{{ $s['warna'] }}"><span aria-hidden="true">{{ $simbolTarget[$s['warna']] }}</span> {{ $f($s['kini'], 0) }}%</span>
                            <span class="sp-peta-gerak" data-status="{{ $s['status'] ?? 'baru' }}">
                                @if ($s['status'] === null)
                                    <span class="sr-only">belum ada pembanding</span>
                                @else
                                    <span aria-hidden="true">{{ $gerak[$s['status']][0] }}</span>
                                    <span class="sr-only">{{ $gerak[$s['status']][1] }}</span>
                                    {{ $s['persen'] === null ? '' : $f(abs($s['persen']), 0).'%' }}
                                @endif
                            </span>
                        </span>
                    @endforeach
                </span>
            </{{ $awalan === null ? 'div' : 'a' }}>
        </li>
    @endforeach
</ol>
