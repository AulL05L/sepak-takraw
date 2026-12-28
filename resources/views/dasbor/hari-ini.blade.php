@extends('layouts.app')

@section('title', 'Hari ini · '.config('app.name'))

@php
    // Pasangan simbol, warna, dan teks: warna tidak pernah menjadi satu-satunya isyarat.
    $simbol = [
        'merah' => '◆',
        'kuning' => '▲',
        'hijau' => '●',
        'belum_isi' => '○',
        'belum_ada_baseline' => '◇',
    ];

    $angka = fn ($n, int $desimal = 0) => number_format((float) $n, $desimal, ',', '.');
@endphp

@section('content')
    @php
        // Semua bagian dibangun dari $baris yang SAMA: $baris sudah disaring
        // Policy, jadi pelatih teknik otomatis mendapat daftar perhatiannya
        // sendiri yang lebih pendek (D-1).
        $koleksi = collect($baris);
        $perhatian = $koleksi->whereIn('status', ['merah', 'kuning'])->values();
        $kelompok = fn (string $status) => $koleksi->where('status', $status)->values();
        $belumIsi = $kelompok('belum_isi');

        $nMerah = $total['merah'];
        $nKuning = $total['kuning'];
        $nBelum = $total['belum_isi'];

        // Kalimat ringkasan di bawah judul hero.
        if ($total['terisi'] === 0) {
            $kalimat = 'Status merah, kuning, dan hijau muncul otomatis setelah atlet mengisi kuesioner. Belum adanya status bukan berarti semua atlet aman.';
        } else {
            // Jumlah merah dan kuning sudah ada di lencana dan kartu hitungan; kalimat
            // ini hanya menyebut yang belum diketahui, supaya angka tidak diulang.
            $kalimat = $nBelum > 0
                ? "{$nBelum} atlet belum mengisi, jadi statusnya belum diketahui."
                : 'Semua atlet aktif sudah mengisi. Tekan kartu di bawah untuk loncat ke kelompoknya.';
        }

        // Kartu hitungan sekaligus tautan ke kelompoknya; kartu nol tidak dijadikan tautan.
        $jangkarStatus = [
            'merah' => 'perlu-dilihat', 'kuning' => 'perlu-dilihat', 'hijau' => 'hijau',
            'belum_isi' => 'belum-mengisi', 'belum_ada_baseline' => 'belum-ada-baseline',
        ];

        $persenIsi = $total['semua'] === 0 ? 0 : round($total['terisi'] / $total['semua'] * 100);

        $pesanIngat = 'Pengingat kesiapan harian: '.$belumIsi->pluck('kode')->implode(', ')
            .' belum mengisi kuesioner hari ini. Mohon diisi sebelum latihan.';

        // Posisi bar beban dan selisihnya terhadap rata-rata tim.
        $posisi = fn (int|float $nilai) => min(100, round($nilai / $skalaBeban * 100, 1));
        // Selisih terhadap rata-rata rekan satu cabor (lihat TodayController).
        $selisih = fn (array $b) => $b['rata'] > 0 ? (int) round(($b['beban'] - $b['rata']) / $b['rata'] * 100) : null;

        // Ambang "jauh dari rata-rata" untuk tag beban (sementara, untuk uji coba).
        $ambangBeban = 35;
        $bebanMenonjol = $koleksi
            ->filter(fn ($b) => ($s = $selisih($b)) !== null && abs($s) >= $ambangBeban)
            ->sortByDesc(fn ($b) => $selisih($b))
            ->values();
    @endphp

    <p class="sp-konteks">
        {{ $tanggal->translatedFormat('l, j F Y') }}
        &middot; {{ $total['semua'] }} atlet aktif
        @if ($diperbarui)
            &middot; diperbarui {{ $diperbarui->format('H.i') }}
        @endif
    </p>

    @include('periodisasi._strip')

    {{-- Hero: satu pertanyaan, satu jawaban. Berapa yang sudah mengisi, dan apa yang harus dilakukan. --}}
    <section class="sp-hero-hari mt-4" aria-labelledby="judul-hari-ini">
        @if ($total['terisi'] === 0)
            <span class="sp-lencana">{{ $simbol['belum_isi'] }} Menunggu data</span>
        @elseif ($perhatian->isNotEmpty())
            <span class="sp-lencana sp-lencana-kuning">▲ {{ $perhatian->count() }} atlet perlu dicek</span>
        @elseif ($nBelum > 0)
            <span class="sp-lencana sp-lencana-sukses">● Belum ada yang perlu dicek</span>
        @else
            <span class="sp-lencana sp-lencana-sukses">● Semua sudah mengisi</span>
        @endif

        <h1 id="judul-hari-ini" class="sp-hero-hari-judul">
            {{ $total['terisi'] }} dari {{ $total['semua'] }} atlet {{ App\Support\Cabor\Cabor::aktif() ? App\Support\Cabor\Cabor::namaAktif().' ' : '' }}sudah mengisi hari ini
        </h1>

        <div class="sp-hero-hari-bar" aria-hidden="true">
            <span style="width: {{ $persenIsi }}%"></span>
        </div>

        <p class="sp-hero-hari-kalimat">{{ $kalimat }}</p>

        <div class="sp-hero-hari-aksi">
            @if ($nBelum > 0)
                <button type="button" class="sp-tombol sp-tombol-utama" data-salin="{{ $pesanIngat }}" data-salin-status="status-ingatkan">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                    Ingatkan {{ $nBelum }} atlet
                </button>
            @endif

        </div>

        @if ($nBelum > 0)
            <p id="status-ingatkan" class="sp-hero-hari-status" role="status" aria-live="polite" hidden>
                Pesan pengingat tersalin. Tempel di grup tim untuk mengingatkan atlet.
            </p>
        @endif
    </section>

    @include('readiness._ambang-sementara')
    @include('readiness._catatan-teknik')

    {{-- Lima hitungan: angka berwarna, label dan simbol selalu tertulis. Kartu yang tidak nol membawa ke kelompoknya. --}}
    <ul class="sp-hitung-hari mt-4" aria-label="Jumlah atlet per status">
        @foreach ([
            'merah' => ['Merah', 'Cek hari ini'],
            'kuning' => ['Kuning', 'Pantau'],
            'hijau' => ['Hijau', 'Normal'],
            'belum_isi' => ['Belum mengisi', 'Perlu diingatkan'],
            'belum_ada_baseline' => ['Belum ada data awal', 'Atlet baru, data awal belum cukup'],
        ] as $status => [$judul, $keterangan])
            <li class="sp-hitung-hari-kartu" data-tingkat="{{ $status }}">
                @if ($total[$status] > 0)
                    <a href="#{{ $jangkarStatus[$status] }}" class="sp-hitung-hari-tautan">
                @endif
                <span class="sp-hitung-hari-label">{{ $simbol[$status] }} {{ $judul }}</span>
                <strong class="sp-hitung-hari-angka">{{ $total[$status] }}</strong>
                <span class="sp-hitung-hari-sub">{{ $keterangan }}</span>
                @if ($total[$status] > 0)
                    </a>
                @endif
            </li>
        @endforeach
    </ul>

    @if ($baris === [])
        <p class="sp-pesan mt-6">Belum ada atlet aktif.</p>
    @else
        {{-- Tren dulu, baru nama: pola skuad beberapa hari memberi konteks untuk kartu di bawahnya. --}}
        @include('dasbor._tren-kesiapan')

        @if ($perhatian->isNotEmpty())
            <section id="perlu-dilihat" class="mt-8" aria-labelledby="judul-perlu-dilihat">
                <h2 id="judul-perlu-dilihat" class="sp-hari-subjudul">Perlu dilihat ({{ $perhatian->count() }})</h2>
                <p class="sp-hari-bantuan">
                    Garis putih pada bar = rata-rata tim {{ $angka($rataBeban) }} AU.
                    Merah dan kuning diurutkan dari yang paling perlu dicek.
                </p>

                <ul class="sp-kartu-perhatian-grid">
                    @foreach ($perhatian as $b)
                        @php
                            $persen = $selisih($b);
                            $beda = $b['skor'] !== null && $b['skor_kemarin'] !== null
                                ? round((float) $b['skor'] - (float) $b['skor_kemarin'], 2)
                                : null;
                        @endphp
                        <li class="sp-kartu-perhatian" data-status="{{ $b['status'] }}">
                            <div class="sp-kartu-perhatian-kepala">
                                <span class="sp-kartu-perhatian-kode">{{ $b['nama'] }}</span>
                                <span class="sp-lencana sp-lencana-{{ $b['status'] }}">{{ $simbol[$b['status']] }} {{ $b['label'] }}</span>
                            </div>

                            <p class="sp-kartu-perhatian-baris">
                                Skor <strong>{{ $b['skor'] === null ? 'belum ada' : $angka($b['skor'], 2) }}</strong>
                            </p>

                            @include('dasbor._bar-beban', ['b' => $b])

                            @if ($beda !== null)
                                <p class="sp-kartu-perhatian-catatan">
                                    @if ($beda < 0)
                                        Skor turun {{ $angka(abs($beda), 2) }} poin dari kemarin.
                                    @elseif ($beda > 0)
                                        Skor naik {{ $angka($beda, 2) }} poin dari kemarin.
                                    @else
                                        Skor sama dengan kemarin.
                                    @endif
                                </p>
                            @endif

                            @if (isset($b['keluhan']))
                                <p class="sp-kartu-perhatian-catatan"><strong>Keluhan:</strong> {{ $b['keluhan'] }}</p>
                            @endif

                            @if (! empty($b['arah']))
                                @include('pemulihan._arah-ringkas', ['arah' => $b['arah']])
                            @endif

                            <a href="/atlet/{{ $b['id'] }}/detail" class="sp-tombol sp-tombol-garis sp-kartu-perhatian-aksi">Buka profil {{ $b['nama'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{--
            Kelompok lain sebagai deret kode yang ringkas. Urutannya tetap:
            belum mengisi, belum ada baseline, lalu hijau. Yang belum mengisi
            adalah ketidaktahuan, dan ketidaktahuan didahulukan dari yang
            sudah diketahui aman. Hijau tertutup secara bawaan.
        --}}
        @foreach ([
            'belum_isi' => ['Belum mengisi', 'belum-mengisi', true],
            'belum_ada_baseline' => ['Belum ada data awal', 'belum-ada-baseline', true],
            'hijau' => ['Hijau', 'hijau', false],
        ] as $status => [$judul, $jangkar, $terbuka])
            @php $anggota = $kelompok($status); @endphp
            @if ($anggota->isNotEmpty())
                <details id="{{ $jangkar }}" class="sp-kelompok-hari mt-4" @if ($terbuka) open @endif>
                    <summary>{{ $judul }} ({{ $anggota->count() }})</summary>
                    <ul class="sp-chip-atlet">
                        @foreach ($anggota as $b)
                            <li data-status="{{ $b['status'] }}">
                                <a href="/atlet/{{ $b['id'] }}/detail">
                                    <span aria-hidden="true">{{ $simbol[$status] }}</span> {{ $b['nama'] }}
                                    <span class="sr-only">{{ $b['label'] }}</span>
                                </a>
                                @if (isset($b['keluhan']))
                                    <span class="sp-chip-atlet-keluhan"><strong>Keluhan:</strong> {{ $b['keluhan'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach

        {{--
            Tanpa kartu perhatian, beban latihan kehilangan tempatnya. Bagian ini
            mengisi celah itu: hanya atlet yang bebannya jauh dari rata-rata tim.
        --}}
        @if ($perhatian->isEmpty() && $bebanMenonjol->isNotEmpty())
            <section class="mt-8" aria-labelledby="judul-beban">
                <h2 id="judul-beban" class="sp-hari-subjudul">
                    Beban latihan 7 hari: {{ $bebanMenonjol->count() }} atlet jauh dari rata-rata
                </h2>
                <p class="sp-hari-bantuan">
                    Hanya atlet yang bebannya {{ $ambangBeban }}% atau lebih <strong>di atas</strong> (beban tinggi) atau
                    <strong>di bawah</strong> (beban rendah) rata-rata tim yang ditampilkan.
                    {{ $total['semua'] - $bebanMenonjol->count() }} atlet lain masih dalam rentang wajar.
                    Rata-rata tim {{ $angka($rataBeban) }} AU (garis putih pada bar); AU = satuan beban latihan
                    (durasi × RPE). Batas {{ $ambangBeban }}% sementara untuk uji coba (demo).
                </p>

                <ul class="sp-kartu-perhatian-grid">
                    @foreach ($bebanMenonjol as $b)
                        <li class="sp-kartu-perhatian" data-beban="{{ $selisih($b) > 0 ? 'tinggi' : 'rendah' }}">
                            <div class="sp-kartu-perhatian-kepala">
                                <a href="/atlet/{{ $b['id'] }}/detail" class="sp-kartu-perhatian-kode">{{ $b['nama'] }}</a>
                                <span class="sp-tag-beban">Beban {{ $selisih($b) > 0 ? 'tinggi' : 'rendah' }}</span>
                            </div>
                            @include('dasbor._bar-beban', ['b' => $b])
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif
@endsection
