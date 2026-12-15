@extends('layouts.app')

@section('title', 'Atlet '.$athlete->label.' · '.config('app.name'))

@php
    use App\Http\Controllers\AthleteDetailController as Detail;
    use App\Support\Biomotor\Sparkline;
    use App\Support\Tests\AlasanHasil;

    // Pembulatan hanya terjadi di sini, saat tampil.
    $f = fn (float $v, int $d): string => number_format($v, $d, ',', '.');
    // locale aplikasi sudah 'id' (config/app.php), jadi translatedFormat cukup.
    $tgl = fn ($t, string $format): string => $t->translatedFormat($format);
    $tidakTerdefinisi = 'tidak terdefinisi';
    $namaSisi = ['' => '', 'kanan' => 'Kanan', 'kiri' => 'Kiri'];

    // Pasangan warna dan teks: warna tidak pernah menjadi satu-satunya isyarat.
    $lencana = [
        'merah' => 'sp-lencana-galat',
        'kuning' => 'sp-lencana-aksen',
        'hijau' => 'sp-lencana-sukses',
        'belum_isi' => '',
        'belum_ada_baseline' => '',
    ];

    $hari = $readiness['hari'];
    $awal = $hari[0]['tanggal'];
    $akhir = $hari[count($hari) - 1]['tanggal'];
    $lebar = count($hari) * Detail::BATANG_SLOT;
    $dasar = Detail::PETAK_ATAS + Detail::PETAK_TINGGI;

    $ringkasanReadiness = 'Readiness 14 hari terakhir, '.$tgl($awal, 'j M').' sampai '.$tgl($akhir, 'j M Y').'. '
        .implode('; ', array_map(function (array $h) use ($f, $tgl): string {
            $isi = $h['skor'] === null ? 'belum mengisi' : $h['label'].', skor '.$f($h['skor'], 2);
            if (isset($h['keluhan'])) {
                $isi .= ', melapor keluhan';
            }

            return $tgl($h['tanggal'], 'j M').': '.$isi;
        }, $hari)).'.';

@endphp

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Profil atlet</span>
            <h1 class="sp-judul mt-1">{{ $athlete->label }}@if ($athlete->name) <small class="sp-redup">{{ $athlete->code }}</small>@endif</h1>
            <p class="sp-redup mt-1">
                {{ $athlete->is_active ? 'Aktif' : 'Nonaktif' }}
                &middot; {{ $athlete->nama_cabor }}
                @if ($athlete->position) &middot; {{ ucfirst($athlete->position) }} @endif
                &middot; per {{ $tgl($tanggal, 'j F Y') }}
            </p>
        </div>

        {{-- Satu profil: aksi pengelolaan di kepala halaman, data diri di bawah. --}}
        <div class="ml-auto flex flex-wrap gap-2">
            @can('createOnBehalf', [\App\Models\ReadinessEntry::class, $athlete])
                <a href="/readiness/atlet/{{ $athlete->id }}" class="sp-tombol sp-tombol-kedua">Isi readiness</a>
            @endcan
            @can('update', $athlete)
                <a href="/atlet/{{ $athlete->id }}/edit" class="sp-tombol sp-tombol-kedua">Ubah</a>
            @endcan
            <a href="/atlet/{{ $athlete->id }}/laporan" class="sp-tombol sp-tombol-kedua">Laporan</a>
        </div>
    </div>

    @if (session('initial_password'))
        <div class="sp-pesan sp-pesan-ingat mt-6">
            <p class="font-bold">Sandi awal, tampil sekali saja</p>
            <p class="mt-1">
                Serahkan ke atlet lewat jalur pribadi:
                <code class="rounded bg-latar px-2 py-1 font-mono text-aksen">{{ session('initial_password') }}</code>
            </p>
            <p class="mt-1 text-redup">Atlet wajib menggantinya saat login pertama.</p>
        </div>
    @endif

    @include('readiness._ambang-sementara')

    {{--
        Profil dibagi per kategori supaya isinya tidak menumpuk dalam satu
        gulungan panjang. Tab digambar app.js; tanpa JavaScript semua bagian
        tampil berurutan dan tombol tab menjadi tautan ke bagiannya.
    --}}
    <nav class="sp-segmen sp-tab-profil mt-6" role="tablist" aria-label="Kategori profil atlet" data-tab-grup>
        @foreach (['ringkasan' => 'Ringkasan', 'kesiapan' => 'Kesiapan', 'beban' => 'Beban latihan', 'tes' => 'Hasil tes', 'tubuh' => 'Tubuh', 'data' => 'Data atlet'] as $kunciTab => $namaTab)
            <a href="#tab-{{ $kunciTab }}" id="tombol-{{ $kunciTab }}" class="sp-segmen-item" role="tab"
               data-ke-tab="{{ $kunciTab }}" aria-controls="tab-{{ $kunciTab }}">{{ $namaTab }}</a>
        @endforeach
    </nav>

    <div class="sp-tab-panel" id="tab-ringkasan" data-tab-panel="ringkasan" role="tabpanel" aria-labelledby="tombol-ringkasan">
    @include('atlet._ringkasan')
    </div>
    <div class="sp-tab-panel" id="tab-kesiapan" data-tab-panel="kesiapan" role="tabpanel" aria-labelledby="tombol-kesiapan">
    {{-- Readiness 14 hari --}}
    <section class="sp-kartu mt-6" data-bagian="readiness">
        <h2 class="sp-kepala-bagian">Readiness 14 hari terakhir, jendela [D&minus;13, D]</h2>
        <p class="sp-bantuan">
            Tiga belas hari terakhir ditambah hari ini, {{ $tgl($awal, 'j M') }} sampai {{ $tgl($akhir, 'j M Y') }}.
            Ringkasan manajemen memakai jendela lain, [D&minus;14, D&minus;1], karena hari ini masih diisi di sana.
            Terisi {{ $readiness['terisi'] }} dari 14 hari.
            Batang penuh bergaris putus-putus berarti hari itu belum mengisi, bukan skor rendah.
        </p>
        {{-- Sumbu terpotong harus dinyatakan: tanpa keterangan ini, dua batang
             yang skornya berdekatan tampak berselisih jauh. --}}
        <p class="sp-bantuan">
            Batang diukur dari <strong>skor terendah yang mungkin</strong> pada kuesioner hari itu, bukan dari nol,
            supaya skor terburuk terlihat paling buruk. Karena itu selisih tinggi batang terlihat lebih besar
            daripada selisih skornya; angka skornya ada di daftar di bawah.
        </p>

        <svg class="sp-grafik sp-grafik-readiness" data-grafik="readiness" viewBox="0 0 {{ $lebar }} 94"
             role="img" aria-label="{{ $ringkasanReadiness }}" focusable="false">
            <line class="sp-grafik-dasar" x1="0" y1="{{ $dasar }}" x2="{{ $lebar }}" y2="{{ $dasar }}" />
            @foreach ($hari as $h)
                @if ($h['skor'] === null)
                    <rect class="sp-batang-kosong" data-tanggal="{{ $h['tanggal']->toDateString() }}" data-status="belum_isi"
                          x="{{ $h['x'] }}" y="{{ Detail::PETAK_ATAS }}" width="{{ Detail::BATANG_LEBAR }}" height="{{ Detail::PETAK_TINGGI }}" rx="2" />
                @else
                    <rect class="sp-batang" data-tanggal="{{ $h['tanggal']->toDateString() }}" data-status="{{ $h['kunci'] }}"
                          x="{{ $h['x'] }}" y="{{ $h['y'] }}" width="{{ Detail::BATANG_LEBAR }}" height="{{ $h['tinggi'] }}" rx="2" />
                @endif
                <text class="sp-grafik-teks" x="{{ $h['x'] + Detail::BATANG_LEBAR / 2 }}" y="{{ $dasar + 12 }}" text-anchor="middle">{{ $h['tanggal']->format('j') }}</text>
                <text class="sp-grafik-teks sp-grafik-huruf" x="{{ $h['x'] + Detail::BATANG_LEBAR / 2 }}" y="{{ $dasar + 25 }}" text-anchor="middle">{{ $h['huruf'] }}</text>
            @endforeach
        </svg>

        <p class="sp-kartu-biomotor-legenda mt-2">
            <span>H Hijau</span>
            <span>K Kuning</span>
            <span>M Merah</span>
            <span>B Belum ada baseline</span>
            <span>– Belum mengisi</span>
        </p>

        <details class="sp-kartu-biomotor-rinci" open>
            <summary>Skor dan status per hari</summary>
            <ul class="sp-rinci-harian">
                @foreach (array_reverse($hari) as $h)
                    <li data-status="{{ $h['kunci'] }}">
                        <span class="sp-rinci-tanggal">{{ $tgl($h['tanggal'], 'D, j M') }}</span>
                        <span class="sp-lencana {{ $lencana[$h['kunci']] }}">{{ $h['label'] }}</span>
                        <span class="sp-rinci-skor">{{ $h['skor'] === null ? 'tanpa skor' : 'skor '.$f($h['skor'], 2) }}</span>
                        @if (isset($h['keluhan']))
                            <span class="sp-baris-atlet-keluhan"><strong>Keluhan:</strong> {{ $h['keluhan'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    </section>

    {{-- Ukuran pagi: nadi istirahat dan lama tidur, dibanding kebiasaan sendiri --}}
    @if ($ukuran['rhr'] !== null || $ukuran['tidur'] !== null)
        <h2 class="sp-kepala-bagian mt-8">Ukuran pagi hari ini</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach (['rhr' => 'Nadi istirahat', 'tidur' => 'Lama tidur'] as $kunci => $judul)
                @php $u = $ukuran[$kunci]; @endphp
                @if ($u !== null)
                    @php
                        // Tidur disimpan dalam menit; yang dibaca orang adalah jam.
                        $jam = fn (float $menit): string => $f($menit / 60, 1).' jam';
                        $tampil = $kunci === 'tidur' ? $jam($u['nilai']) : $f($u['nilai'], 0).' bpm';
                    @endphp
                    <div class="sp-kartu">
                        <span class="sp-label">{{ $judul }}</span>
                        <span class="sp-nilai">{{ $tampil }}</span>

                        @if ($u['biasanya'] === null)
                            <p class="sp-bantuan">
                                Belum ada pembanding: baru {{ $u['n'] }} hari tercatat, belum cukup untuk
                                menyebut apa yang biasa bagi atlet ini.
                            </p>
                        @else
                            <p class="sp-bantuan">
                                Biasanya {{ $kunci === 'tidur' ? $jam($u['biasanya']) : $f($u['biasanya'], 0).' bpm' }},
                                dari {{ $u['n'] }} hari terakhir &mdash; {{ $u['arah'] }}.
                            </p>
                        @endif
                    </div>
                @endif
            @endforeach
        </div>
        <p class="sp-bantuan mt-2">
            Keduanya dicatat sebagai ukuran tersendiri dan tidak ikut menentukan warna status.
            Ambang yang berujukan untuk nadi dan tidur belum ditetapkan.
        </p>
    @endif

    <div class="sp-tindak-lanjut">
        <span class="sp-tindak-lanjut-judul">Tindak lanjut</span>
        @can('createOnBehalf', [\App\Models\ReadinessEntry::class, $athlete])
            <a href="/readiness/atlet/{{ $athlete->id }}" class="sp-tombol sp-tombol-garis">Isi kesiapan untuk atlet ini</a>
        @endcan
        @if (auth()->user()->athlete_id === $athlete->id)
            <a href="{{ route('readiness.create') }}" class="sp-tombol sp-tombol-garis">Isi kesiapan hari ini</a>
        @endif
        @can('viewTeam', \App\Models\ReadinessEntry::class)
            <a href="{{ route('dasbor.hari-ini') }}" class="sp-tombol sp-tombol-garis">Lihat Hari ini tim</a>
        @endcan
    </div>
    </div>
    <div class="sp-tab-panel" id="tab-beban" data-tab-panel="beban" role="tabpanel" aria-labelledby="tombol-beban">
    {{-- Beban latihan 7 hari --}}
    <h2 class="sp-kepala-bagian mt-8">Beban latihan 7 hari terakhir</h2>
    <div class="mt-3 grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="sp-kartu-angka">
            <span class="sp-label">Total beban 7 hari</span>
            <span class="sp-nilai">{{ number_format($beban['total'], 0, ',', '.') }}</span>
            <span class="sp-sub">AU (RPE x menit)</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-label">Variasi (monotony)</span>
            <span class="sp-nilai">{{ $beban['monotony'] === null ? $tidakTerdefinisi : $f($beban['monotony'], 2) }}</span>
            <span class="sp-sub">{{ $beban['monotony'] === null ? 'beban sama tiap hari' : ($beban['monotony'] > 2 ? '▲ terlalu seragam (di atas 2)' : '● cukup bervariasi (di bawah 2)') }}</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-label">Tekanan (strain)</span>
            <span class="sp-nilai">{{ $beban['strain'] === null ? $tidakTerdefinisi : $f($beban['strain'], 0) }}</span>
            <span class="sp-sub">{{ $beban['strain'] === null ? 'butuh monotony' : 'total × variasi; makin tinggi makin berat' }}</span>
        </div>
        <div class="sp-kartu-angka">
            <span class="sp-label">Dibanding biasanya (ACWR)</span>
            <span class="sp-nilai">{{ $beban['acwr'] === null ? $tidakTerdefinisi : $f($beban['acwr'], 2) }}</span>
            <span class="sp-sub">
                @if ($beban['acwr'] === null)
                    riwayat kurang dari 28 hari
                @elseif ($beban['acwr'] > 1.5)
                    ▲ melonjak (di atas 1,5)
                @elseif ($beban['acwr'] > 1.3 || $beban['acwr'] < 0.8)
                    ▲ di luar 0,8-1,3
                @else
                    ● sesuai (0,8-1,3)
                @endif
            </span>
        </div>
    </div>

    <div class="sp-tindak-lanjut">
        <span class="sp-tindak-lanjut-judul">Tindak lanjut</span>
        <a href="{{ route('latihan.index') }}" class="sp-tombol sp-tombol-garis">Lihat sesi latihan</a>
        @can('create', \App\Models\TrainingSession::class)
            <a href="/latihan/create" class="sp-tombol sp-tombol-garis">Catat sesi latihan</a>
        @endcan
    </div>
    </div>
    <div class="sp-tab-panel" id="tab-tes" data-tab-panel="tes" role="tabpanel" aria-labelledby="tombol-tes">
    {{-- Yang berubah dulu, karena itu yang pelatih tanyakan pertama; baru bentuk dan asimetri. --}}
    @if ($catatan['dibandingkan'] > 0)
        @include('atlet._catatan')
    @endif

    @if ($radar['sumbu'] !== [])
        @include('atlet._radar')
    @endif

    @if ($asimetri !== [])
        @include('atlet._asimetri')
    @endif


    @include('atlet._rapor')

    {{-- Hasil tes: satu item, satu grafik. Dilipat: rapor di atas sudah memuat angkanya. --}}
    <details class="sp-rincian mt-8" data-bagian="grafik-tes">
    <summary>Grafik tiap item tes ({{ count($kartu) }})</summary>
    <h2 class="sp-kepala-bagian mt-2">Hasil tes</h2>
    @if ($kartu === [])
        <p class="sp-pesan mt-3">Belum ada hasil tes untuk atlet ini.</p>
    @else
        <p class="sp-bantuan">Tiap item punya grafiknya sendiri. Makin tinggi titik, makin baik, untuk setiap item.</p>
        <div class="sp-grid-biomotor mt-3">
            @foreach ($kartu as $k)
                @php
                    $d = $k['desimal'];
                    $arah = $k['tinggi_baik'] ? 'makin besar makin baik' : 'makin kecil makin baik';

                    // Teks pengganti grafik: seluruh nilai, per sisi, berurutan, termasuk yang tidak terhitung.
                    $bagianSisi = [];
                    foreach ($k['sisi'] as $sisi) {
                        $titik = array_map(function (array $t) use ($f, $d, $k, $tgl): string {
                            $teksTanggal = $tgl($t['sesi']['tanggal'], 'j M Y');
                            if ($t['nilai'] !== null) {
                                return $teksTanggal.' '.$f($t['nilai'], $d).' '.$k['satuan'];
                            }

                            return $teksTanggal.($t['ada_baris'] ? ' tidak terhitung' : ' tidak diuji');
                        }, $k['seri'][$sisi]);
                        $bagianSisi[] = ($namaSisi[$sisi] !== '' ? $namaSisi[$sisi].': ' : '').implode('; ', $titik);
                    }
                    $ringkasan = $k['nama'].' ('.$k['satuan'].'), '.$arah.'. '.implode('. ', $bagianSisi).'.';
                @endphp

                <article class="sp-kartu sp-kartu-biomotor" data-item="{{ $k['id'] }}" @unless ($k['aktif']) data-nonaktif @endunless>
                    <header>
                        <h3 class="sp-kartu-biomotor-nama">{{ $k['nama'] }}</h3>
                        <p class="sp-kartu-biomotor-meta">
                            {{ $k['biomotor'] }} · {{ $k['satuan'] }} · {{ ucfirst($arah) }}
                            @unless ($k['aktif']) · item lama @endunless
                        </p>
                    </header>

                    <svg class="sp-grafik" data-grafik="tes" viewBox="0 0 {{ Sparkline::LEBAR }} {{ Sparkline::TINGGI }}"
                         role="img" aria-label="{{ $ringkasan }}" focusable="false">
                        <line class="sp-grafik-dasar" x1="0" y1="{{ Sparkline::TINGGI - 1 }}" x2="{{ Sparkline::LEBAR }}" y2="{{ Sparkline::TINGGI - 1 }}" />
                        @foreach ($k['sisi'] as $sisi)
                            @foreach ($k['ruas'][$sisi] as $ruas)
                                <polyline data-sisi="{{ $sisi }}" class="sp-grafik-garis" points="{{ $ruas }}" />
                            @endforeach
                            @foreach ($k['seri'][$sisi] as $t)
                                @if ($t['y'] !== null)
                                    <circle data-sisi="{{ $sisi }}" class="sp-grafik-titik" cx="{{ $t['x'] }}" cy="{{ $t['y'] }}" r="3" />
                                @endif
                            @endforeach
                        @endforeach
                    </svg>

                    @if ($k['bilateral'])
                        <p class="sp-kartu-biomotor-legenda">
                            <span class="sp-legenda-kanan">Kanan (garis penuh)</span>
                            <span class="sp-legenda-kiri">Kiri (garis putus-putus)</span>
                        </p>
                    @endif

                    <div class="sp-kartu-biomotor-angka">
                        @foreach ($k['sisi'] as $sisi)
                            @php $terakhir = collect($k['seri'][$sisi])->last(fn ($t) => $t['nilai'] !== null); @endphp
                            <div>
                                {{-- Tanda hubung terbaca sebagai nol. Item yang seluruh nilainya
                                     null memang tidak terhitung, dan itu yang ditulis. --}}
                                <span class="sp-nilai">{{ $terakhir === null ? 'tidak terhitung' : $f($terakhir['nilai'], $d) }}</span>
                                <span class="sp-label">
                                    Terakhir{{ $namaSisi[$sisi] !== '' ? ' '.strtolower($namaSisi[$sisi]) : '' }} · {{ $k['satuan'] }}
                                </span>
                                @if ($terakhir !== null)
                                    <span class="sp-kartu-biomotor-meta">{{ $tgl($terakhir['sesi']['tanggal'], 'j M Y') }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <details class="sp-kartu-biomotor-rinci">
                        <summary>Nilai per sesi</summary>
                        <dl>
                            @foreach ($k['sesi'] as $n => $s)
                                <div>
                                    <dt>{{ $tgl($s['tanggal'], 'j M Y') }}</dt>
                                    <dd>
                                        @foreach ($k['sisi'] as $sisi)
                                            @php $t = $k['seri'][$sisi][$n]; @endphp
                                            @php
                                                $teks = match (true) {
                                                    $t['nilai'] !== null => $f($t['nilai'], $d).' '.$k['satuan'],
                                                    $t['ada_baris'] => 'tidak terhitung: '.AlasanHasil::kalimat($t['alasan']),
                                                    default => 'tidak diuji',
                                                };
                                            @endphp
                                            <span class="sp-rinci-sisi">{{ $namaSisi[$sisi] !== '' ? $namaSisi[$sisi].' ' : '' }}{{ $teks }}{{ $loop->last ? '' : ' · ' }}</span>
                                        @endforeach
                                    </dd>
                                </div>
                            @endforeach
                        </dl>
                    </details>
                </article>
            @endforeach
        </div>
    @endif
    </details>
    <div class="sp-tindak-lanjut">
        <span class="sp-tindak-lanjut-judul">Tindak lanjut</span>
        @if (auth()->user()->can('update', $athlete) && $radar['sesi_id'])
            <a href="/tes/{{ $radar['sesi_id'] }}/atlet/{{ $athlete->id }}" class="sp-tombol sp-tombol-garis">Isi / ubah hasil tes terakhir</a>
        @endif
        @can('viewTeam', \App\Models\TestResult::class)
            <a href="{{ route('dasbor.ringkasan-tim') }}" class="sp-tombol sp-tombol-garis">Bandingkan dengan tim</a>
            <a href="{{ route('dasbor.kekuatan', ['tampilkan' => 'kalkulator']) }}" class="sp-tombol sp-tombol-garis">Kalkulator beban</a>
        @endcan
        @if (auth()->user()->athlete_id === $athlete->id)
            <a href="{{ route('tes.index') }}" class="sp-tombol sp-tombol-garis">Lihat sesi tes</a>
        @endif
    </div>
    </div>
    <div class="sp-tab-panel" id="tab-tubuh" data-tab-panel="tubuh" role="tabpanel" aria-labelledby="tombol-tubuh">
    @include('atlet._antropometri')
    <div class="sp-tindak-lanjut">
        <span class="sp-tindak-lanjut-judul">Tindak lanjut</span>
        @if (auth()->user()->can('update', $athlete) && $radar['sesi_id'])
            <a href="/tes/{{ $radar['sesi_id'] }}" class="sp-tombol sp-tombol-garis">Isi pengukuran tubuh</a>
        @endif
    </div>
    </div>
    <div class="sp-tab-panel" id="tab-data" data-tab-panel="data" role="tabpanel" aria-labelledby="tombol-data">
    @include('atlet._identitas')
    </div>
@endsection
