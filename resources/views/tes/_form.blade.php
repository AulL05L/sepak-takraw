{{-- Dipakai create dan edit sesi tes. --}}
@php
    $aksi = $sesi->exists ? '/tes/'.$sesi->id : '/tes';
@endphp

@if ($errors->any())
    <div class="sp-pesan sp-pesan-galat mt-4">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<form method="POST" action="{{ $aksi }}" class="mt-6 grid gap-4">
    @csrf
    @if ($sesi->exists)
        @method('PUT')
    @endif

    <section class="sp-kartu">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="test_date" class="sp-label-isian">Tanggal tes</label>
                <input type="date" id="test_date" name="test_date" required
                       max="{{ now(config('app.timezone'))->toDateString() }}"
                       value="{{ old('test_date', $tanggal) }}" @if ($sesi->tanggal_perkiraan) aria-describedby="tanggal-perkiraan" @endif>
                @if ($sesi->tanggal_perkiraan)
                    <p id="tanggal-perkiraan" class="sp-redup mt-1">Tanggal ini masih perkiraan, jadi tidak ditampilkan di halaman lain. Ganti dengan tanggal aslinya supaya tampil.</p>
                @endif
            </div>
            <div>
                <label for="label" class="sp-label-isian">Nama sesi tes</label>
                <input type="text" id="label" name="label" required maxlength="100"
                       value="{{ old('label', $sesi->label) }}" placeholder="Tes awal, Januari 2026">
            </div>
        </div>
    </section>

    <div class="flex flex-wrap items-center gap-3">
        <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan sesi tes</button>
        <a href="{{ $sesi->exists ? '/tes/'.$sesi->id : '/tes' }}" class="sp-tombol sp-tombol-kedua sp-tombol-blok">Batal</a>
    </div>
</form>
