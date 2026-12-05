{{-- Satu kelompok isian: satu butir, satu sisi (kosong bila bukan bilateral). Menerima $item, $sisi,
     $judul, dan dari tes.atlet: $baris, $bisaUbah, $punyaGalat. Id bidang berawalan "hasil-", old()
     hanya dipakai bila error bag hasil_tes sendiri berisi galat. --}}
@php
    $row = $baris->get($item->id.'|'.$sisi);
    $inputs = $row?->inputs ?? [];
    $jalur = "hasil.{$item->id}".($sisi === '' ? '' : ".{$sisi}");
    $nama = "hasil[{$item->id}]".($sisi === '' ? '' : "[{$sisi}]");
    $domId = "hasil-{$item->id}".($sisi === '' ? '' : "-{$sisi}");
    $lama = fn (string $kunci, mixed $bawaan) => $punyaGalat ? old("{$jalur}.{$kunci}") : $bawaan;

    $kolom = match ($item->calc_type) {
        App\Enums\CalcType::Rast => collect(range(0, 5))->map(fn ($i) => [
            'kunci' => "times.{$i}", 'nama' => "times[{$i}]", 'label' => 'Sprint '.($i + 1).' (detik)',
            'nilai' => $inputs['times'][$i] ?? null, 'step' => 'any',
        ])->all(),
        App\Enums\CalcType::Bleep => [
            ['kunci' => 'level', 'nama' => 'level', 'label' => 'Level', 'nilai' => $inputs['level'] ?? null, 'step' => '1'],
            ['kunci' => 'shuttle', 'nama' => 'shuttle', 'label' => 'Shuttle', 'nilai' => $inputs['shuttle'] ?? null, 'step' => '1'],
        ],
        App\Enums\CalcType::Epley => [
            ['kunci' => 'load', 'nama' => 'load', 'label' => 'Beban (kg)', 'nilai' => $inputs['load'] ?? null, 'step' => 'any'],
            ['kunci' => 'reps', 'nama' => 'reps', 'label' => 'Repetisi', 'nilai' => $inputs['reps'] ?? null, 'step' => '1'],
        ],
        default => [
            ['kunci' => 'value', 'nama' => 'value', 'label' => 'Nilai', 'nilai' => $inputs['value'] ?? null, 'step' => 'any'],
        ],
    };
@endphp
<div class="sp-tes-grup">
    @if ($judul)
        <h4 class="sp-tes-sisi-judul">{{ $judul }}</h4>
    @endif

    @if ($bisaUbah)
        <div class="sp-tes-isian" data-jumlah="{{ count($kolom) }}">
            @foreach ($kolom as $k)
                <div>
                    <label for="{{ $domId }}-{{ str_replace('.', '-', $k['kunci']) }}" class="sp-label-isian">{{ $k['label'] }}</label>
                    <input type="number" id="{{ $domId }}-{{ str_replace('.', '-', $k['kunci']) }}"
                           name="{{ $nama }}[{{ $k['nama'] }}]" inputmode="decimal" step="{{ $k['step'] }}"
                           value="{{ $lama($k['kunci'], $k['nilai']) }}">
                </div>
            @endforeach
        </div>
    @elseif ($row === null)
        <p class="sp-tes-tersimpan sp-redup">Belum diisi.</p>
    @endif

    @if ($row !== null)
        @if ($row->value === null)
            <p class="sp-tes-tersimpan sp-teks-kuning">▲ {{ App\Support\Tests\AlasanHasil::kalimat($row->extra['alasan'] ?? null) }}</p>
        @else
            <p class="sp-tes-tersimpan">
                <span class="sp-redup">Tersimpan</span>
                <strong>{{ App\Support\Tests\PresisiNilai::teks((float) $row->value, $item->unit) }} {{ $item->unit }}</strong>
            </p>
            {{-- Angka pendamping RAST: hanya ada di layar ini, satuannya sendiri
                 (W dan W/detik), jadi tidak ikut PresisiNilai yang menjaga agar
                 satu nilai tersimpan tampil sama di semua layar. --}}
            @if ($item->calc_type === App\Enums\CalcType::Rast && isset($row->extra['max']))
                <p class="sp-tes-tersimpan sp-redup" data-bantuan-tetap>
                    Tertinggi {{ number_format($row->extra['max'], 1, ',', '.') }} W,
                    terendah {{ number_format($row->extra['min'], 1, ',', '.') }} W,
                    indeks kelelahan {{ number_format($row->extra['fatigue_index'], 2, ',', '.') }} W/detik.
                </p>
            @endif
        @endif
    @endif
</div>
