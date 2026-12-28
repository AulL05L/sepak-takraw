{{--
    Formulir target 1RM (kg) per gerakan, di bawah tab 1RM. Persen dan warna
    ambangnya tidak ditampilkan di halaman ini: ia dibaca di Ringkasan tim,
    supaya % performance 1RM tidak tampil di dua tempat.
--}}
@php
    $angkaTarget = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
@endphp

@if ($bolehAturTarget)
    {{-- Selalu terlipat: ia diisi sesekali, sedangkan tabel di atas dibaca tiap kali. Judulnya tetap menyebut bila target belum ada. --}}
    <details class="sp-lipat mt-6" @if ($bukaTarget || $errors->any()) open @endif id="atur-target">
        <summary><h2>Atur target 1RM (kg){{ $adaTarget ? '' : ' · belum ada target' }}</h2></summary>
        <form method="POST" action="{{ route('dasbor.kekuatan.target') }}" class="sp-kartu mt-2">
            @csrf
            @method('PUT')
            <p class="sp-bantuan mt-0">
                Target dipakai untuk persen 1RM, yang dibaca di
                <a href="{{ route('dasbor.ringkasan-tim') }}">Nilai per atlet</a> bersama item tes lain dan ikut di
                laporan Google Sheets. Kosongkan untuk "belum ada target". Berlaku untuk semua sesi.
            </p>
            <div class="sp-gulung mt-3">
            <table class="sp-tabel">
                <thead>
                    <tr>
                        <th scope="col">Gerakan</th>
                        <th scope="col">Target putra (kg)</th>
                        <th scope="col">Target putri (kg)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($itemTarget as $t)
                        <tr>
                            <th scope="row">{{ $t['nama'] }}</th>
                            <td>
                                <label class="sr-only" for="target-l-{{ $t['id'] }}">Target putra {{ $t['nama'] }}</label>
                                <input id="target-l-{{ $t['id'] }}" type="number" step="0.5" min="1" max="999"
                                       name="target[{{ $t['id'] }}][l]" value="{{ old('target.'.$t['id'].'.l', $angkaTarget($t['target_l'])) }}">
                            </td>
                            <td>
                                <label class="sr-only" for="target-p-{{ $t['id'] }}">Target putri {{ $t['nama'] }}</label>
                                <input id="target-p-{{ $t['id'] }}" type="number" step="0.5" min="1" max="999"
                                       name="target[{{ $t['id'] }}][p]" value="{{ old('target.'.$t['id'].'.p', $angkaTarget($t['target_p'])) }}">
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            @if ($errors->any())
                <p class="sp-pesan sp-pesan-galat mt-3" role="alert">{{ $errors->first() }}</p>
            @endif
            <button type="submit" class="sp-tombol sp-tombol-utama mt-4">Simpan target</button>
        </form>
    </details>
@endif
