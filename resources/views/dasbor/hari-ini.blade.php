@extends('layouts.app')

@section('title', 'Hari ini · '.config('app.name'))

@php
    // Pasangan warna dan teks: warna tidak pernah menjadi satu-satunya isyarat.
    $lencana = [
        'merah' => 'sp-lencana-galat',
        'kuning' => 'sp-lencana-aksen',
        'hijau' => 'sp-lencana-sukses',
        'belum_isi' => '',
        'belum_ada_baseline' => '',
    ];
@endphp

@section('content')
    @php
        // Hero dibangun dari $baris yang SAMA dengan daftar di bawah, bukan dari
        // kueri baru: $baris sudah disaring Policy, jadi pelatih teknik otomatis
        // mendapat daftar perhatiannya sendiri yang lebih pendek (D-1).
        $perhatian = collect($baris)->whereIn('status', ['merah', 'kuning'])->values();
        $kelompok = fn (string $status) => collect($baris)->where('status', $status)->pluck('kode')->all();
    @endphp

    {{--
        Tanggal diturunkan menjadi konteks. Judul layar ini bukan hari apa
        sekarang, melainkan siapa yang perlu dilihat: itu pertanyaan yang dibawa
        pelatih saat membukanya jam enam pagi, dan nama bisa ditindaklanjuti
        sementara angka tidak.
    --}}
    <p class="sp-konteks">{{ $tanggal->translatedFormat('l, j F Y') }} &middot; {{ $total['semua'] }} atlet aktif</p>

    @include('readiness._ambang-sementara')

    <section class="sp-sorotan mt-5">
        <h1 class="sp-sorotan-judul">Perlu dilihat</h1>

        @if ($perhatian->isEmpty())
            <p class="sp-sorotan-kosong">
                Tidak ada atlet berstatus merah atau kuning hari ini.
            </p>
        @else
            {{--
                Merah dan kuning dipisah per baris dengan ukuran berbeda. Kalau
                keduanya sama besar, sorotan ini meratakan lagi apa yang baru
                saja dibedakan urutannya. Statusnya ditulis sekali sebagai label
                baris, bukan diulang di bawah tiap kode: empat kali kata "merah"
                adalah derau, dan warna tetap tidak berdiri sendiri.
            --}}
            @foreach (['merah' => 'Merah', 'kuning' => 'Kuning'] as $status => $judul)
                @php $kode = $perhatian->where('status', $status); @endphp
                @if ($kode->isNotEmpty())
                    <div class="sp-sorotan-baris" data-tingkat="{{ $status }}">
                        <span class="sp-sorotan-label">{{ $judul }}</span>
                        <ul class="sp-sorotan-nama">
                            @foreach ($kode as $b)
                                <li>
                                    <a href="/atlet/{{ $b['id'] }}/detail" data-status="{{ $b['status'] }}">{{ $b['kode'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
        @endif

        {{-- Hitungan tetap lengkap, tetapi sebagai satu baris, bukan lima kartu. --}}
        <p class="sp-sorotan-hitung">
            <span><strong>{{ $total['merah'] }}</strong> Merah</span>
            <span><strong>{{ $total['kuning'] }}</strong> Kuning</span>
            <span><strong>{{ $total['belum_isi'] }}</strong> Belum mengisi{{ $kelompok('belum_isi') === [] ? '' : ': '.implode(', ', $kelompok('belum_isi')) }}</span>
            <span><strong>{{ $total['belum_ada_baseline'] }}</strong> Belum ada baseline{{ $kelompok('belum_ada_baseline') === [] ? '' : ': '.implode(', ', $kelompok('belum_ada_baseline')) }}</span>
            <span><strong>{{ $total['hijau'] }}</strong> Hijau</span>
        </p>
    </section>

    <p class="sp-bantuan mt-6">Seluruh skuad, urut: merah, kuning, belum mengisi, belum ada baseline, lalu hijau.</p>

    @if ($baris === [])
        <p class="sp-pesan mt-6">Belum ada atlet aktif.</p>
    @else
        <ul class="sp-daftar-atlet mt-6">
            @foreach ($baris as $b)
                <li class="sp-baris-atlet" data-status="{{ $b['status'] }}">
                    <div class="sp-baris-atlet-utama">
                        <a href="/atlet/{{ $b['id'] }}" class="sp-baris-atlet-kode">{{ $b['kode'] }}</a>
                        <span class="sp-lencana {{ $lencana[$b['status']] }}">{{ $b['label'] }}</span>
                    </div>

                    <dl class="sp-baris-atlet-meta">
                        <div>
                            <dt>Skor</dt>
                            <dd>{{ $b['skor'] === null ? 'Belum ada' : number_format((float) $b['skor'], 2, ',', '.') }}</dd>
                        </div>
                        <div>
                            <dt>Beban 7 hari</dt>
                            <dd>{{ number_format($b['beban'], 0, ',', '.') }} AU</dd>
                        </div>
                    </dl>

                    @if (isset($b['keluhan']))
                        <p class="sp-baris-atlet-keluhan"><strong>Keluhan:</strong> {{ $b['keluhan'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endsection
