@csrf

@if ($errors->any())
    <div class="sp-pesan sp-pesan-galat">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<div class="sp-kartu">
    <label for="title" class="sp-label-isian">Judul versi</label>
    <input id="title" name="title" type="text" required maxlength="255" class="max-w-md"
           value="{{ old('title', $questionnaire?->title ?? 'Kuesioner Readiness') }}">
</div>

@php
    $rows = old('questions', $questionnaire?->questions->map(fn ($q) => [
        'text' => $q->text,
        'scale_min' => $q->scale_min,
        'scale_max' => $q->scale_max,
        'higher_is_better' => $q->higher_is_better ? 1 : 0,
    ])->all() ?? []);

    // Selalu sediakan beberapa baris kosong supaya pelatih bisa menambah tanpa JavaScript.
    $rows = array_pad($rows, count($rows) + 3, ['text' => '', 'scale_min' => 1, 'scale_max' => 5, 'higher_is_better' => 1]);
@endphp

<section class="sp-kartu sp-gulung">
    <h2 class="sp-kepala-bagian">Pertanyaan</h2>
    <table class="sp-tabel">
        <thead>
            <tr>
                <th>#</th>
                <th>Pertanyaan</th>
                <th>Terendah</th>
                <th>Tertinggi</th>
                <th>Arah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr>
                    <td class="text-redup">{{ $i + 1 }}</td>
                    <td>
                        <label for="q{{ $i }}-text" class="sr-only">Pertanyaan {{ $i + 1 }}</label>
                        <input id="q{{ $i }}-text" type="text" name="questions[{{ $i }}][text]" maxlength="255"
                               class="min-w-64" value="{{ $row['text'] }}"
                               placeholder="Kosongkan untuk melewati baris ini">
                    </td>
                    <td>
                        <label for="q{{ $i }}-min" class="sr-only">Nilai terendah pertanyaan {{ $i + 1 }}</label>
                        <input id="q{{ $i }}-min" type="number" name="questions[{{ $i }}][scale_min]"
                               min="0" max="9" class="w-20" value="{{ $row['scale_min'] }}">
                    </td>
                    <td>
                        <label for="q{{ $i }}-max" class="sr-only">Nilai tertinggi pertanyaan {{ $i + 1 }}</label>
                        <input id="q{{ $i }}-max" type="number" name="questions[{{ $i }}][scale_max]"
                               min="1" max="10" class="w-20" value="{{ $row['scale_max'] }}">
                    </td>
                    <td>
                        <label for="q{{ $i }}-arah" class="sr-only">Arah pertanyaan {{ $i + 1 }}</label>
                        <select id="q{{ $i }}-arah" name="questions[{{ $i }}][higher_is_better]" class="w-auto">
                            <option value="1" @selected((int) $row['higher_is_better'] === 1)>
                                Makin tinggi makin baik
                            </option>
                            <option value="0" @selected((int) $row['higher_is_better'] === 0)>
                                Makin tinggi makin buruk
                            </option>
                        </select>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p class="sp-bantuan">
        Baris dengan pertanyaan kosong diabaikan. Arah dipakai untuk membalik jawaban saat menghitung skor,
        supaya "makin besar makin siap" berlaku untuk semua pertanyaan.
    </p>
</section>

<div class="flex flex-wrap items-center gap-3">
    <button type="submit" class="sp-tombol sp-tombol-utama">Simpan draft</button>
    <a href="/kuesioner" class="sp-tombol">Batal</a>
</div>
