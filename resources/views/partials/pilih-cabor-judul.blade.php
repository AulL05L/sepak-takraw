{{--
    Pilihan cabor di judul layar tim (permintaan Aulia, 21 Desember 2026).
    Sama dengan pilihan di sidebar: menyimpan cabor aktif lewat /cabor-aktif.
    $semua: tampilkan "Semua cabor" (daftar Atlet, Tes, Latihan). Layar yang
    butuh satu cabor (Ringkasan tim) memakainya tanpa $semua. Atlet tidak
    mendapat apa-apa; pelatih yang terkunci (KUNCI_CABOR_PELATIH) hanya
    melihat nama cabornya.
--}}
@php($caborAktif = App\Support\Cabor\Cabor::aktif())
@if (auth()->user()?->role->isAtlet())
@elseif (App\Support\Cabor\Cabor::terkunci())
    {{ App\Support\Cabor\Cabor::namaAktif() }}
@else
    <form method="POST" action="/cabor-aktif" class="sp-judul-cabor" data-kirim-otomatis>
        @csrf
        <label for="cabor-judul" class="sr-only">Cabor</label>
        <select id="cabor-judul" name="cabor">
            @if ($semua ?? false)
                <option value="">Semua cabor</option>
            @endif
            @foreach (App\Support\Cabor\Cabor::daftar() as $kunciCabor => $namaCabor)
                <option value="{{ $kunciCabor }}" @selected($caborAktif === $kunciCabor)>{{ $namaCabor }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="sp-tombol">Terapkan</button></noscript>
    </form>
@endif
