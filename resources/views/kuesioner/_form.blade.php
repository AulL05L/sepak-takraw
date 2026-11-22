@csrf

@if ($errors->any())
    <div class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<div>
    <label for="title" class="block text-sm font-medium">Judul versi</label>
    <input id="title" name="title" type="text" required maxlength="255"
           value="{{ old('title', $questionnaire?->title ?? 'Kuesioner Readiness') }}"
           class="mt-1 w-full max-w-md rounded border border-slate-300 px-3 py-2">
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

<div class="overflow-x-auto rounded border border-slate-200 bg-white">
    <table class="w-full text-left text-sm">
        <thead class="border-b border-slate-200 bg-slate-50 text-slate-600">
            <tr>
                <th class="px-3 py-2 font-medium">#</th>
                <th class="px-3 py-2 font-medium">Pertanyaan</th>
                <th class="px-3 py-2 font-medium">Terendah</th>
                <th class="px-3 py-2 font-medium">Tertinggi</th>
                <th class="px-3 py-2 font-medium">Arah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr class="border-b border-slate-100 last:border-0">
                    <td class="px-3 py-2 text-slate-500">{{ $i + 1 }}</td>
                    <td class="px-3 py-2">
                        <input type="text" name="questions[{{ $i }}][text]" maxlength="255"
                               value="{{ $row['text'] }}" placeholder="Kosongkan untuk melewati baris ini"
                               class="w-full min-w-64 rounded border border-slate-300 px-2 py-1">
                    </td>
                    <td class="px-3 py-2">
                        <input type="number" name="questions[{{ $i }}][scale_min]" min="0" max="9"
                               value="{{ $row['scale_min'] }}"
                               class="w-20 rounded border border-slate-300 px-2 py-1">
                    </td>
                    <td class="px-3 py-2">
                        <input type="number" name="questions[{{ $i }}][scale_max]" min="1" max="10"
                               value="{{ $row['scale_max'] }}"
                               class="w-20 rounded border border-slate-300 px-2 py-1">
                    </td>
                    <td class="px-3 py-2">
                        <select name="questions[{{ $i }}][higher_is_better]"
                                class="rounded border border-slate-300 px-2 py-1">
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
</div>

<p class="text-xs text-slate-500">
    Baris dengan pertanyaan kosong diabaikan. Arah dipakai untuk membalik jawaban saat menghitung skor,
    supaya "makin besar makin siap" berlaku untuk semua pertanyaan.
</p>

<div class="flex items-center gap-3">
    <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm text-white">Simpan draft</button>
    <a href="/kuesioner" class="text-sm text-slate-600 underline">Batal</a>
</div>
