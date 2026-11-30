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
            $bagian = match (true) {
                $nMerah > 0 && $nKuning > 0 => "{$nMerah} atlet berstatus merah dan {$nKuning} kuning.",
                $nMerah > 0 => "{$nMerah} atlet berstatus merah.",
                $nKuning > 0 => "{$nKuning} atlet berstatus kuning.",
                default => 'Belum ada atlet berstatus merah atau kuning.',
            };
            $kalimat = $bagian.($nBelum > 0 ? " {$nBelum} atlet belum mengisi, jadi statusnya belum diketahui." : '');
        }

        $persenIsi = $total['semua'] === 0 ? 0 : round($total['terisi'] / $total['semua'] * 100);

        $pesanIngat = 'Pengingat kesiapan harian: '.$belumIsi->pluck('kode')->implode(', ')
            .' belum mengisi kuesioner hari ini. Mohon diisi sebelum latihan.';

        // Posisi bar beban dan selisihnya terhadap rata-rata tim.
        $posisi = fn (int|float $nilai) => min(100, round($nilai / $skalaBeban * 100, 1));
        $selisih = fn (int|float $nilai) => $rataBeban > 0 ? (int) round(($nilai - $rataBeban) / $rataBeban * 100) : null;

        // Ambang "jauh dari rata-rata" untuk tag beban (sementara, belum dikonfirmasi pelatih).
        $ambangBeban = 35;
        $bebanMenonjol = $koleksi
            ->filter(fn ($b) => ($s = $selisih($b['beban'])) !== null && abs($s) >= $ambangBeban)
            ->sortByDesc(fn ($b) => $selisih($b['beban']))
            ->values();
    @endphp

    <p class="sp-konteks">
        {{ $tanggal->translatedFormat('l, j F Y') }}
        &middot; {{ $total['semua'] }} atlet aktif
        @if ($diperbarui)
            &middot; diperbarui {{ $diperbarui->format('H.i') }}
        @endif
    </p>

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
            {{ $total['terisi'] }} dari {{ $total['semua'] }} atlet sudah mengisi hari ini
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

            @if ($perhatian->isNotEmpty())
                <a href="#perlu-dilihat" class="sp-tombol sp-tombol-garis">Lihat yang perlu dicek</a>
            @elseif ($nBelum > 0)
                <a href="#belum-mengisi" class="sp-tombol sp-tombol-garis">Lihat yang belum mengisi</a>
            @endif
        </div>

        @if ($nBelum > 0)
            <p id="status-ingatkan" class="sp-hero-hari-status" role="status" aria-live="polite" hidden>
                Pesan pengingat tersalin. Tempel di grup tim untuk mengingatkan atlet.
            </p>
        @endif
    </section>

    @include('readiness._ambang-sementara')

    {{-- Lima hitungan: angka berwarna, tetapi label dan simbolnya selalu tertulis. --}}
    <ul class="sp-hitung-hari mt-4" aria-label="Jumlah atlet per status">
        @foreach ([
            'merah' => ['Merah', 'Cek hari ini'],
            'kuning' => ['Kuning', 'Pantau'],
            'hijau' => ['Hijau', 'Normal'],
            'belum_isi' => ['Belum mengisi', 'Perlu diingatkan'],
            'belum_ada_baseline' => ['Belum ada baseline', 'Atlet baru, data awal belum cukup'],
        ] as $status => [$judul, $keterangan])
            <li class="sp-hitung-hari-kartu" data-tingkat="{{ $status }}">
                <span class="sp-hitung-hari-label">{{ $simbol[$status] }} {{ $judul }}</span>
                <strong class="sp-hitung-hari-angka">{{ $total[$status] }}</strong>
                <span class="sp-hitung-hari-sub">{{ $keterangan }}</span>
            </li>
        @endforeach
    </ul>

    @if ($baris === [])
        <p class="sp-pesan mt-6">Belum ada atlet aktif.</p>
    @else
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
                            $persen = $selisih($b['beban']);
                            $beda = $b['skor'] !== null && $b['skor_kemarin'] !== null
                                ? round((float) $b['skor'] - (float) $b['skor_kemarin'], 2)
                                : null;
                        @endphp
                        <li class="sp-kartu-perhatian" data-status="{{ $b['status'] }}">
                            <div class="sp-kartu-perhatian-kepala">
                                <span class="sp-kartu-perhatian-kode">{{ $b['kode'] }}</span>
                                <span class="sp-lencana sp-lencana-{{ $b['status'] }}">{{ $simbol[$b['status']] }} {{ $b['label'] }}</span>
                            </div>

                            <p class="sp-kartu-perhatian-baris">
                                Skor <strong>{{ $b['skor'] === null ? 'belum ada' : $angka($b['skor'], 2) }}</strong>
                            </p>

                            @include('dasbor._bar-beban', ['nilai' => $b['beban']])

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

                            <a href="/atlet/{{ $b['id'] }}/detail" class="sp-tombol sp-tombol-garis sp-kartu-perhatian-aksi">Buka profil {{ $b['kode'] }}</a>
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
            'belum_ada_baseline' => ['Belum ada baseline', 'belum-ada-baseline', true],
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
                                    <span aria-hidden="true">{{ $simbol[$status] }}</span> {{ $b['kode'] }}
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
                <h2 id="judul-beban" class="sp-hari-subjudul">Beban latihan 7 hari</h2>
                <p class="sp-hari-bantuan">
                    AU (arbitrary unit) = satuan beban latihan. Garis putih = rata-rata tim ({{ $angka($rataBeban) }} AU).
                    Tag menandai yang {{ $ambangBeban }}% atau lebih dari rata-rata (ambang sementara).
                </p>

                <ul class="sp-kartu-perhatian-grid">
                    @foreach ($bebanMenonjol as $b)
                        <li class="sp-kartu-perhatian" data-beban="{{ $selisih($b['beban']) > 0 ? 'tinggi' : 'rendah' }}">
                            <div class="sp-kartu-perhatian-kepala">
                                <a href="/atlet/{{ $b['id'] }}/detail" class="sp-kartu-perhatian-kode">{{ $b['kode'] }}</a>
                                <span class="sp-tag-beban">Beban {{ $selisih($b['beban']) > 0 ? 'tinggi' : 'rendah' }}</span>
                            </div>
                            @include('dasbor._bar-beban', ['nilai' => $b['beban']])
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endif
@endsection
