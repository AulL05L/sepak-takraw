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
        'label_min' => $q->label_min ?? '',
        'label_max' => $q->label_max ?? '',
        'higher_is_better' => $q->higher_is_better ? 1 : 0,
    ])->all() ?? []);

    // Selalu sediakan beberapa blok kosong supaya pelatih bisa menambah tanpa JavaScript.
    $rows = array_pad($rows, count($rows) + 3, ['text' => '', 'scale_min' => 1, 'scale_max' => 5, 'label_min' => '', 'label_max' => '', 'higher_is_better' => 1]);
@endphp

<section class="sp-kartu">
    <h2 class="sp-kepala-bagian">Pertanyaan</h2>

    @foreach ($rows as $i => $row)
        <fieldset class="sp-isian-baris">
            <legend class="sp-isian-nomor">Pertanyaan {{ $i + 1 }}</legend>

            <div>
                <label for="q{{ $i }}-text" class="sp-label-isian">Teks pertanyaan</label>
                <input id="q{{ $i }}-text" type="text" name="questions[{{ $i }}][text]" maxlength="255"
                       value="{{ $row['text'] }}" placeholder="Kosongkan untuk melewati">
            </div>

            <div>
                <label for="q{{ $i }}-min" class="sp-label-isian">Terendah</label>
                <input id="q{{ $i }}-min" type="number" name="questions[{{ $i }}][scale_min]"
                       min="0" max="9" value="{{ $row['scale_min'] }}">
            </div>

            <div>
                <label for="q{{ $i }}-max" class="sp-label-isian">Tertinggi</label>
                <input id="q{{ $i }}-max" type="number" name="questions[{{ $i }}][scale_max]"
                       min="1" max="10" value="{{ $row['scale_max'] }}">
            </div>

            <div>
                <label for="q{{ $i }}-label-min" class="sp-label-isian">Arti nilai terendah</label>
                <input id="q{{ $i }}-label-min" type="text" name="questions[{{ $i }}][label_min]"
                       maxlength="60" value="{{ $row['label_min'] }}" placeholder="misalnya Sangat nyeri">
            </div>

            <div>
                <label for="q{{ $i }}-label-max" class="sp-label-isian">Arti nilai tertinggi</label>
                <input id="q{{ $i }}-label-max" type="text" name="questions[{{ $i }}][label_max]"
                       maxlength="60" value="{{ $row['label_max'] }}" placeholder="misalnya Tidak nyeri">
            </div>

            <div>
                <label for="q{{ $i }}-arah" class="sp-label-isian">Arah</label>
                <select id="q{{ $i }}-arah" name="questions[{{ $i }}][higher_is_better]">
                    <option value="1" @selected((int) $row['higher_is_better'] === 1)>
                        Makin tinggi makin baik
                    </option>
                    <option value="0" @selected((int) $row['higher_is_better'] === 0)>
                        Makin tinggi makin buruk
                    </option>
                </select>
            </div>
        </fieldset>
    @endforeach

    <p class="sp-bantuan">
        Blok dengan pertanyaan kosong diabaikan. Arah dipakai untuk membalik jawaban saat menghitung skor,
        supaya "makin besar makin siap" berlaku untuk semua pertanyaan.
    </p>
</section>

<div class="flex flex-wrap items-center gap-3">
    <button type="submit" class="sp-tombol sp-tombol-utama">Simpan draft</button>
    <a href="/kuesioner" class="sp-tombol">Batal</a>
</div>
