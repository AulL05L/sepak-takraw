@extends('layouts.app')

@section('title', 'Master atlet · '.config('app.name'))

@php
    $aktif = $athletes->where('is_active', true)->count();
    $nonaktif = $athletes->count() - $aktif;
@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <div class="sp-kicker">
                Master atlet
                @unless (auth()->user()->role->isAtlet())
                    &middot; @include('partials.pilih-cabor-judul', ['semua' => true])
                @endunless
            </div>
            <h1 class="sp-judul mt-1">Daftar atlet</h1>
            <p class="sp-bantuan sp-bantuan-lebar mt-1">
                {{ App\Support\Cabor\Cabor::namaAktif() }} &middot; {{ $athletes->count() }} terdaftar &middot; {{ $aktif }} aktif &middot; {{ $nonaktif }} nonaktif.
                Kode atlet adalah nomor identitas; nama lengkap diisi lewat Ubah.
            </p>
        </div>

        @can('create', App\Models\Athlete::class)
            <a href="/atlet/create" class="sp-tombol sp-tombol-utama sp-tombol-blok ml-auto">Tambah atlet</a>
        @endcan
    </div>

    <div data-daftar-wilayah>
        {{--
            Penyaring di peramban: seluruh atlet sudah dimuat, jadi menyaring
            tidak perlu memuat ulang halaman. Tanpa JavaScript semua baris
            tetap terlihat dan isiannya disembunyikan (lihat .sp-hanya-js-blok).
        --}}
        <div class="sp-penyaring sp-penyaring-empat sp-hanya-js-blok" role="search">
            <div class="sp-penyaring-isian">
                <label for="cari-kode" class="sp-label-isian">Cari nama atau kode</label>
                <input id="cari-kode" type="search" placeholder="Contoh: A07 atau nama" data-daftar-saring="kode" autocomplete="off">
            </div>
            <div class="sp-penyaring-isian">
                <label for="saring-posisi" class="sp-label-isian">Posisi</label>
                <select id="saring-posisi" data-daftar-saring="posisi">
                    <option value="">Semua</option>
                    @foreach (App\Support\Cabor\Cabor::posisiAktif() as $p)
                        <option value="{{ $p }}">{{ ucfirst($p) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sp-penyaring-isian">
                <label for="saring-gender" class="sp-label-isian">Putra atau putri</label>
                <select id="saring-gender" data-daftar-saring="gender">
                    <option value="">Semua</option>
                    <option value="L">Putra</option>
                    <option value="P">Putri</option>
                </select>
            </div>
            <div class="sp-penyaring-isian">
                <label for="saring-status" class="sp-label-isian">Status</label>
                <select id="saring-status" data-daftar-saring="status">
                    <option value="">Aktif dan nonaktif</option>
                    <option value="aktif">Aktif</option>
                    <option value="nonaktif">Nonaktif</option>
                </select>
            </div>
        </div>

        <section class="sp-kartu sp-gulung mt-5 p-0">
            <table class="sp-tabel sp-tabel-atlet">
                <thead>
                    <tr>
                        <th scope="col">Atlet</th>
                        <th scope="col">Cabor</th>
                        <th scope="col">Gender</th>
                        <th scope="col">Posisi</th>
                        <th scope="col">Usia</th>
                        <th scope="col">Tinggi (cm)</th>
                        <th scope="col">Status</th>
                        @can('create', App\Models\Athlete::class)
                            <th scope="col">Akun atlet</th>
                        @endcan
                        <th scope="col">Label pribadi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($athletes as $athlete)
                        <tr data-kode="{{ $athlete->code }} {{ $athlete->name }}"
                            data-posisi="{{ $athlete->position }}"
                            data-gender="{{ $athlete->gender }}"
                            data-status="{{ $athlete->is_active ? 'aktif' : 'nonaktif' }}">
                            <td>
                                <a href="{{ route('athletes.detail', $athlete) }}" class="sp-tabel-atlet-kode">{{ $athlete->label }}</a>@if ($athlete->name)<small class="sp-redup"> {{ $athlete->code }}</small>@endif
                            </td>
                            <td>{{ $athlete->nama_cabor }}</td>
                            <td>{{ $athlete->gender ?? '—' }}</td>
                            <td>{{ $athlete->position ? ucfirst($athlete->position) : '—' }}</td>
                            <td>{{ $athlete->ageOn() ?? '—' }}</td>
                            <td>{{ $athlete->height_cm ?? '—' }}</td>
                            <td>
                                @if ($athlete->is_active)
                                    <span class="sp-lencana sp-lencana-aktif">● Aktif</span>
                                @else
                                    <span class="sp-lencana">○ Nonaktif</span>
                                @endif
                            </td>
                            {{-- Akun dibuat pelatih fisik; peran lain tidak perlu kolom ini. --}}
                            @can('create', App\Models\Athlete::class)
                            <td>
                                @if ($athlete->user)
                                    <span class="sp-lencana sp-lencana-akun">✓ Akun dibuat</span>
                                @else
                                    <span class="sp-lencana">Belum ada akun</span>
                                @endif
                            </td>
                            @endcan
                            <td>
                                {{-- Label disimpan di localStorage perangkat ini saja; tidak pernah dikirim ke server. --}}
                                <span class="sp-label-pribadi" data-label-pribadi="{{ $athlete->id }}"></span>
                                <button type="button" class="sp-tautan-label sp-hanya-js" data-label-atur="{{ $athlete->id }}"
                                        data-label-kode="{{ $athlete->code }}">+ Label</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-redup">Belum ada atlet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <p class="sp-tabel-kosong" data-daftar-kosong hidden>Tidak ada atlet yang cocok dengan penyaring ini.</p>

        <p class="sp-bantuan mt-3" data-bantuan-tetap>
            <span data-daftar-hitung>Menampilkan {{ $athletes->count() }} dari {{ $athletes->count() }} atlet.</span>
        </p>
        <p class="sp-bantuan" data-info="Arti kolom">
            @can('create', App\Models\Athlete::class)
                "Akun atlet" = atlet sudah punya akun untuk mengisi kuesioner.
            @endcan
            "Label pribadi" hanya terlihat di perangkat ini, untuk mengingat siapa pemilik kode.
        </p>
    </div>
@endsection
