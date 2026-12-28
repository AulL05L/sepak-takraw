{{-- Butir tes: antropometri. Menerima $sesi, $baris, dan $belumDiukur dari AnthropometricItem.
     Pola untuk butir lain: id bidang diberi awalan butir, galat dibaca dari error bag butir
     itu, dan old() hanya dipakai bila bag-nya sendiri yang berisi galat. --}}
@php
    $bag = $errors->getBag('antropometri');
    $lama = fn (string $kunci) => $bag->any() ? old($kunci) : null;
@endphp
<section class="sp-kartu sp-gulung mt-6">
    <h2 class="sp-kepala-bagian">Pengukuran tubuh</h2>
    @if ($bag->any())
        <div class="sp-pesan sp-pesan-galat mt-3">
            @foreach ($bag->all() as $galat)
                <p>{{ $galat }}</p>
            @endforeach
        </div>
    @endif
    <table class="sp-tabel">
        <thead>
            <tr>
                <th>Atlet</th>
                <th>Tinggi (cm)</th>
                <th>Berat (kg)</th>
                <th>BMI</th>
                <th>Kategori</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($baris as $b)
                <tr>
                    <td class="font-bold">
                        <a href="/tes/{{ $sesi->id }}/antropometri/{{ $b->id }}">{{ $b->athlete->label }}</a>
                    </td>
                    <td>{{ $b->height_cm }}</td>
                    <td>{{ number_format((float) $b->weight_kg, 1, ',', '.') }}</td>
                    <td>{{ number_format((float) $b->bmi, 2, ',', '.') }}</td>
                    <td>@include('tes._kategori', ['baris' => $b])</td>
                    <td>
                        @can('update', $b)
                            <a href="/tes/{{ $sesi->id }}/antropometri/{{ $b->id }}/edit">Ubah</a>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-redup">
                        @if (auth()->user()->role->isAtlet())
                            Kamu belum diukur pada sesi tes ini.
                        @else
                            Belum ada atlet yang diukur pada sesi tes ini.
                        @endif
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</section>

@can('create', [App\Models\Anthropometric::class, $sesi])
    <section class="sp-kartu mt-6">
        <h2 class="sp-kepala-bagian">Catat pengukuran tubuh</h2>

        @if ($belumDiukur->isEmpty())
            <p class="sp-bantuan">Semua atlet aktif sudah diukur pada sesi tes ini.</p>
        @else
            <form method="POST" action="/tes/{{ $sesi->id }}/antropometri" class="mt-3 grid gap-4 sm:grid-cols-3">
                @csrf
                <div>
                    <label for="antropometri-athlete_id" class="sp-label-isian">Atlet</label>
                    <select id="antropometri-athlete_id" name="athlete_id" required>
                        <option value="">Pilih atlet</option>
                        @foreach ($belumDiukur as $atlet)
                            <option value="{{ $atlet->id }}" @selected((string) $lama('athlete_id') === (string) $atlet->id)>{{ $atlet->label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="antropometri-height_cm" class="sp-label-isian">Tinggi (cm)</label>
                    <input type="number" id="antropometri-height_cm" name="height_cm" required inputmode="numeric"
                           min="120" max="230" step="1" value="{{ $lama('height_cm') }}">
                </div>
                <div>
                    <label for="antropometri-weight_kg" class="sp-label-isian">Berat (kg)</label>
                    <input type="number" id="antropometri-weight_kg" name="weight_kg" required inputmode="decimal"
                           min="30" max="200" step="0.1" value="{{ $lama('weight_kg') }}">
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan pengukuran tubuh</button>
                </div>
            </form>
        @endif
    </section>
@endcan
