{{--
    Penyaring sesi, posisi, dan gender: formulir GET biasa, tanpa JavaScript.

    Alasannya dua. CSP script-src 'self' melarang pengendali inline, jadi
    "ubah pilihan lalu kirim otomatis" harus lewat berkas skrip terpisah, dan
    tombol kirim sudah cukup. Dan GET menaruh pilihan di alamat, sehingga
    tampilan yang pelatih lihat bisa ditautkan ke pelatih lain.

    Partial ini dipakai bersama halaman lain, kontraknya:
      $aksi          nama rute tujuan formulir
      $sesiTersedia  list<array{id:int,label:string,nomor:int}>, terbaru dulu
      $sesiId        ?int, sesi yang sedang dipilih
      $posisi        ?string, null berarti semua
      $gender        ?string, null berarti semua
      $sembunyi      array<string,scalar> parameter query lain yang harus ikut
                     terkirim (isian tersembunyi), supaya mengganti posisi di
                     halaman yang punya pilihan sendiri tidak diam-diam
                     mengembalikan pilihan itu ke bawaan. Bawaan [].
--}}
@php
    $sembunyi ??= [];
    // Dari konstanta yang sama dengan validasi di KonteksSesi: satu posisi baru tidak boleh lolos validasi tetapi hilang dari pilihan.
    $namaPosisi = array_combine(\App\Support\Cabor\Cabor::posisiAktif(), array_map('ucfirst', \App\Support\Cabor\Cabor::posisiAktif()));
@endphp

<form method="get" action="{{ route($aksi) }}" class="sp-penyaring" data-kirim-otomatis>
    @foreach ($sembunyi as $nama => $nilai)
        <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
    @endforeach

    <div class="sp-penyaring-isian">
        <label for="penyaring-sesi" class="sp-label-isian">Sesi</label>
        <select id="penyaring-sesi" name="sesi">
            @foreach ($sesiTersedia as $s)
                <option value="{{ $s['id'] }}" @selected($s['id'] === $sesiId)>{{ $s['label'] }}</option>
            @endforeach
        </select>
    </div>

    @if ($namaPosisi !== [])
    <div class="sp-penyaring-isian">
        <label for="penyaring-posisi" class="sp-label-isian">Posisi</label>
        <select id="penyaring-posisi" name="posisi">
            <option value="">Semua</option>
            @foreach ($namaPosisi as $nilai => $label)
                <option value="{{ $nilai }}" @selected($nilai === $posisi)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    @endif

    <div class="sp-penyaring-isian">
        <label for="penyaring-gender" class="sp-label-isian">Putra atau putri</label>
        <select id="penyaring-gender" name="gender">
            <option value="">Semua</option>
            <option value="L" @selected($gender === 'L')>Putra</option>
            <option value="P" @selected($gender === 'P')>Putri</option>
        </select>
    </div>

    <button type="submit" class="sp-tombol sp-tombol-utama sp-penyaring-kirim">Terapkan</button>
</form>
