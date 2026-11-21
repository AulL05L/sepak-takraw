@csrf

@if ($errors->any())
    <div class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label for="code" class="block text-sm font-medium">Kode atlet</label>
        <input id="code" name="code" type="text" required placeholder="A01"
               value="{{ old('code', $athlete?->code) }}"
               class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
        <p class="mt-1 text-xs text-slate-500">Format A01 sampai A999. Nama asli tidak disimpan.</p>
    </div>

    <div>
        <label for="gender" class="block text-sm font-medium">Gender</label>
        <select id="gender" name="gender" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            <option value="">Belum diisi</option>
            @foreach (App\Models\Athlete::GENDERS as $gender)
                <option value="{{ $gender }}" @selected(old('gender', $athlete?->gender) === $gender)>
                    {{ $gender }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="position" class="block text-sm font-medium">Posisi</label>
        <select id="position" name="position" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            <option value="">Belum diisi</option>
            @foreach (App\Models\Athlete::POSITIONS as $position)
                <option value="{{ $position }}" @selected(old('position', $athlete?->position) === $position)>
                    {{ ucfirst($position) }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="birth_date" class="block text-sm font-medium">Tanggal lahir</label>
        <input id="birth_date" name="birth_date" type="date"
               value="{{ old('birth_date', $athlete?->birth_date?->format('Y-m-d')) }}"
               class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
    </div>

    <div>
        <label for="height_cm" class="block text-sm font-medium">Tinggi (cm)</label>
        <input id="height_cm" name="height_cm" type="number" min="100" max="250"
               value="{{ old('height_cm', $athlete?->height_cm) }}"
               class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
    </div>
</div>

<div class="flex items-center gap-3">
    <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm text-white">Simpan</button>
    <a href="/atlet" class="text-sm text-slate-600 underline">Batal</a>
</div>
