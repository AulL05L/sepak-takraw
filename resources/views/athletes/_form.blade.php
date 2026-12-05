@csrf

@if ($errors->any())
    <div class="sp-pesan sp-pesan-galat">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<div class="sp-kartu grid gap-4 sm:grid-cols-2">
    <div>
        <label for="code" class="sp-label-isian">Kode atlet</label>
        <input id="code" name="code" type="text" required placeholder="A01"
               value="{{ old('code', $athlete?->code) }}">
        <p class="sp-bantuan">Format A01 sampai A999. Kode tetap menjadi nomor identitas atlet.</p>
    </div>

    <div>
        <label for="name" class="sp-label-isian">Nama lengkap</label>
        <input id="name" name="name" type="text" maxlength="100" autocomplete="off"
               value="{{ old('name', $athlete?->name) }}">
        <p class="sp-bantuan">Boleh dikosongkan; bila kosong, layar memakai kode atlet.</p>
    </div>

    <div>
        <label for="gender" class="sp-label-isian">Gender</label>
        <select id="gender" name="gender">
            <option value="">Belum diisi</option>
            @foreach (App\Models\Athlete::GENDERS as $gender)
                <option value="{{ $gender }}" @selected(old('gender', $athlete?->gender) === $gender)>
                    {{ $gender }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="position" class="sp-label-isian">Posisi</label>
        <select id="position" name="position">
            <option value="">Belum diisi</option>
            @foreach (App\Models\Athlete::POSITIONS as $position)
                <option value="{{ $position }}" @selected(old('position', $athlete?->position) === $position)>
                    {{ ucfirst($position) }}
                </option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="birth_date" class="sp-label-isian">Tanggal lahir</label>
        <input id="birth_date" name="birth_date" type="date"
               value="{{ old('birth_date', $athlete?->birth_date?->format('Y-m-d')) }}">
    </div>

    <div>
        <label for="height_cm" class="sp-label-isian">Tinggi (cm)</label>
        <input id="height_cm" name="height_cm" type="number" min="100" max="250"
               value="{{ old('height_cm', $athlete?->height_cm) }}">
    </div>
</div>

<div class="flex flex-wrap items-center gap-3">
    <button type="submit" class="sp-tombol sp-tombol-utama">Simpan</button>
    <a href="/atlet" class="sp-tombol">Batal</a>
</div>
