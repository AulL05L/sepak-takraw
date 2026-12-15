@extends('layouts.app')

@section('title', 'Periodisasi · '.config('app.name'))

@php
    use App\Enums\FasePeriodisasi;
    use App\Support\Cabor\Cabor;
    use App\Support\Periodisasi\Taper;

    $tgl = fn ($t, $f = 'j M Y') => $t->locale('id')->translatedFormat($f);
    $boleh = auth()->user()->can('manage', App\Models\TrainingPhase::class);
    $taper = Taper::untuk($cabor, $hariIni);
    $angka = fn ($x) => number_format($x, 0, ',', '.');
@endphp

@section('content')
    <span class="sp-kicker">Input data &middot; {{ Cabor::namaAktif() }}</span>
    <h1 class="sp-judul mt-1">Periodisasi</h1>
    <p class="sp-bantuan sp-bantuan-lebar">
        Fase latihan dan hari pertandingan tiap cabor. Fase adalah kerangka; isinya disesuaikan dengan data pemantauan tiap atlet (Kiely, 2012).
        Klik sebuah fase untuk melihat beban latihan dan kesiapan atlet selama fase itu. Pita bergaris menandai jendela taper dua minggu sebelum pertandingan. Fase ikut menentukan saran pemulihan atlet:
        di fase persiapan ice bath ditahan supaya adaptasi kekuatan tidak terganggu, di fase kompetisi justru diutamakan.
        <a href="{{ route('dasar-ilmiah') }}#judul-fase">Dasar ilmiahnya</a>.
    </p>

    @foreach ($cabor as $kunci)
        @php
            $daftarFase = $fase->get($kunci, collect());
            $daftarTanding = $tanding->get($kunci, collect());
            $faseKini = $daftarFase->first(fn ($f) => $f->start_date->lte($hariIni) && $f->end_date->gte($hariIni));

            // Rentang garis waktu: seluruh fase dan pertandingan, ditambah hari ini.
            $titik = collect([$hariIni])
                ->merge($daftarFase->pluck('start_date'))->merge($daftarFase->pluck('end_date'))
                ->merge($daftarTanding->pluck('match_date'));
            $awal = $titik->min()->copy()->startOfDay();
            $akhir = $titik->max()->copy()->startOfDay()->addDay();
            $panjang = max(1, $awal->diffInDays($akhir));
            $persen = fn ($t) => round($awal->diffInDays($t->copy()->startOfDay()) / $panjang * 100, 2);
        @endphp

        <section class="sp-kartu mt-6" aria-labelledby="cabor-{{ $kunci }}">
            <div class="flex flex-wrap items-baseline gap-3">
                <h2 id="cabor-{{ $kunci }}" class="sp-hari-subjudul">{{ Cabor::nama($kunci) }}</h2>
                @if ($faseKini)
                    <a href="{{ route('periodisasi.fase.show', $faseKini) }}" class="sp-fase-pil" data-fase="{{ $faseKini->phase->value }}">Sekarang: {{ $faseKini->phase->label() }}</a>
                @else
                    <span class="sp-redup">Hari ini belum masuk fase mana pun.</span>
                @endif
            </div>

            @if ($daftarFase->isEmpty() && $daftarTanding->isEmpty())
                <p class="sp-bantuan mt-2">
                    Belum ada fase atau pertandingan. @if ($boleh) Tambahkan lewat formulir di bawah. @endif
                </p>
            @else
                <div class="sp-garis-waktu mt-4" role="group"
                     aria-label="Garis waktu {{ Cabor::nama($kunci) }}: {{ $daftarFase->map(fn ($f) => $f->phase->label().' '.$tgl($f->start_date, 'j M').' sampai '.$tgl($f->end_date, 'j M'))->implode(', ') }}">
                    @foreach ($daftarFase as $f)
                        <a href="{{ route('periodisasi.fase.show', $f) }}" class="sp-garis-waktu-fase" data-fase="{{ $f->phase->value }}"
                              style="left: {{ $persen($f->start_date) }}%; width: {{ max(0.5, $persen($f->end_date->copy()->addDay()) - $persen($f->start_date)) }}%"
                              title="Buka dasbor {{ mb_strtolower($f->phase->label()) }}: {{ $tgl($f->start_date) }} sampai {{ $tgl($f->end_date) }}">{{ $f->phase->label() }}</a>
                    @endforeach
                    @foreach ($daftarTanding as $t)
                        @php $awalTaper = $t->match_date->copy()->subDays(Taper::JENDELA_HARI)->max($awal); @endphp
                        <span class="sp-garis-waktu-taper" aria-hidden="true"
                              style="left: {{ $persen($awalTaper) }}%; width: {{ max(0, $persen($t->match_date) - $persen($awalTaper)) }}%"></span>
                    @endforeach
                    @foreach ($daftarTanding as $t)
                        <span class="sp-garis-waktu-tanding" style="left: {{ $persen($t->match_date) }}%" title="{{ $t->name }}, {{ $tgl($t->match_date) }}">◆</span>
                    @endforeach
                    <span class="sp-garis-waktu-kini" style="left: {{ $persen($hariIni) }}%"><small>Hari ini</small></span>
                </div>
                <div class="sp-garis-waktu-skala" aria-hidden="true">
                    <span>{{ $tgl($awal, 'j M Y') }}</span>
                    <span>{{ $tgl($akhir->copy()->subDay(), 'j M Y') }}</span>
                </div>
            @endif

            @if ($tp = $taper[$kunci] ?? null)
                <div class="sp-taper mt-5" data-taper="{{ $tp['status'] }}">
                    <div>
                        <h3 class="sp-kepala-bagian">Taper menuju {{ $tp['tanding']->name }}</h3>
                        <p class="sp-bantuan" data-bantuan-tetap>
                            Jendela {{ Taper::JENDELA_HARI }} hari sebelum pertandingan: turunkan volume {{ round(Taper::TURUN_MIN * 100) }} sampai {{ round(Taper::TURUN_MAKS * 100) }} persen, intensitas dan frekuensi tetap
                            (<a href="{{ route('dasar-ilmiah') }}#pustaka">Bosquet dkk., 2007</a>).
                        </p>
                    </div>
                    @if ($tp['acuan'] === null)
                        <p class="sp-redup">Belum ada beban latihan empat minggu sebelum jendela taper, jadi targetnya belum bisa dihitung.</p>
                    @else
                        <dl class="sp-taper-angka">
                            <div><dt>Biasanya</dt><dd>{{ $angka($tp['acuan']) }} <small>AU per atlet per minggu</small></dd></div>
                            <div><dt>Target minggu ini</dt><dd>{{ $angka($tp['targetBawah']) }} sampai {{ $angka($tp['targetAtas']) }} <small>AU</small></dd></div>
                            <div><dt>7 hari terakhir</dt><dd>{{ $angka($tp['kini']) }} <small>AU</small></dd></div>
                        </dl>
                        <p class="sp-taper-kalimat">@include('periodisasi._taper-ringkas', ['t' => $tp])</p>
                    @endif
                </div>
            @endif

            <div class="sp-rekap-dua mt-5">
                <div>
                    <h3 class="sp-kepala-bagian">Fase</h3>
                    @forelse ($daftarFase as $f)
                        <div class="sp-baris-kalender">
                            <a href="{{ route('periodisasi.fase.show', $f) }}" class="sp-fase-pil" data-fase="{{ $f->phase->value }}">{{ $f->phase->label() }}</a>
                            <span>{{ $tgl($f->start_date, 'j M') }} sampai {{ $tgl($f->end_date) }}@if ($f->notes)<small class="sp-redup"> {{ $f->notes }}</small>@endif</span>
                            @if ($boleh)
                                <form method="POST" action="{{ route('periodisasi.fase.destroy', $f) }}" class="ml-auto"
                                      data-confirm="Hapus fase {{ mb_strtolower($f->phase->label()) }} {{ $tgl($f->start_date, 'j M') }} sampai {{ $tgl($f->end_date) }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="sp-tautan-bahaya">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="sp-redup">Belum ada fase.</p>
                    @endforelse
                </div>
                <div>
                    <h3 class="sp-kepala-bagian">Pertandingan</h3>
                    @forelse ($daftarTanding as $t)
                        <div class="sp-baris-kalender">
                            <span aria-hidden="true">◆</span>
                            <span><strong>{{ $t->name }}</strong> <span class="sp-redup">{{ $tgl($t->match_date, 'l, j M Y') }}</span></span>
                            @if ($boleh)
                                <form method="POST" action="{{ route('periodisasi.pertandingan.destroy', $t) }}" class="ml-auto"
                                      data-confirm="Hapus pertandingan {{ $t->name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="sp-tautan-bahaya">Hapus</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <p class="sp-redup">Belum ada pertandingan.</p>
                    @endforelse
                </div>
            </div>
        </section>
    @endforeach

    @if ($boleh)
        <div class="sp-rekap-dua mt-6">
            <form method="POST" action="{{ route('periodisasi.fase.store') }}" class="sp-kartu grid gap-3" aria-labelledby="judul-tambah-fase">
                @csrf
                <h2 id="judul-tambah-fase" class="sp-hari-subjudul">Tambah fase</h2>
                @if ($errors->fase->any())
                    <div class="sp-pesan sp-pesan-galat">@foreach ($errors->fase->all() as $e)<p>{{ $e }}</p>@endforeach</div>
                @endif
                <div>
                    <label for="fase-cabor" class="sp-label-isian">Cabor</label>
                    <select id="fase-cabor" name="sport" required>
                        @foreach (Cabor::daftar() as $k => $n)
                            <option value="{{ $k }}" @selected(old('sport', Cabor::aktif()) === $k)>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="fase-fase" class="sp-label-isian">Fase</label>
                    <select id="fase-fase" name="phase" required>
                        @foreach (FasePeriodisasi::cases() as $c)
                            <option value="{{ $c->value }}" @selected(old('phase') === $c->value)>{{ $c->label() }}</option>
                        @endforeach
                    </select>
                    <p class="sp-bantuan">Persiapan umum dan khusus membangun dasar dan kekuatan; prakompetisi dan kompetisi menjaga performa; transisi istirahat aktif.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="fase-mulai" class="sp-label-isian">Mulai</label>
                        <input id="fase-mulai" type="date" name="start_date" required value="{{ old('start_date') }}">
                    </div>
                    <div>
                        <label for="fase-selesai" class="sp-label-isian">Selesai</label>
                        <input id="fase-selesai" type="date" name="end_date" required value="{{ old('end_date') }}">
                    </div>
                </div>
                <div>
                    <label for="fase-catatan" class="sp-label-isian">Catatan</label>
                    <input id="fase-catatan" type="text" name="notes" maxlength="200" value="{{ old('notes') }}" placeholder="Boleh dikosongkan">
                </div>
                <button type="submit" class="sp-tombol sp-tombol-utama">Tambah fase</button>
            </form>

            <form method="POST" action="{{ route('periodisasi.pertandingan.store') }}" class="sp-kartu grid content-start gap-3" aria-labelledby="judul-tambah-tanding">
                @csrf
                <h2 id="judul-tambah-tanding" class="sp-hari-subjudul">Tambah pertandingan</h2>
                @if ($errors->tanding->any())
                    <div class="sp-pesan sp-pesan-galat">@foreach ($errors->tanding->all() as $e)<p>{{ $e }}</p>@endforeach</div>
                @endif
                <div>
                    <label for="tanding-cabor" class="sp-label-isian">Cabor</label>
                    <select id="tanding-cabor" name="sport" required>
                        @foreach (Cabor::daftar() as $k => $n)
                            <option value="{{ $k }}" @selected(old('sport', Cabor::aktif()) === $k)>{{ $n }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="tanding-nama" class="sp-label-isian">Nama pertandingan</label>
                    <input id="tanding-nama" type="text" name="name" maxlength="100" required value="{{ old('name') }}" placeholder="Contoh: Pomnas, hari pertama">
                </div>
                <div>
                    <label for="tanding-tanggal" class="sp-label-isian">Tanggal</label>
                    <input id="tanding-tanggal" type="date" name="match_date" required value="{{ old('match_date') }}">
                    <p class="sp-bantuan">Turnamen beberapa hari: catat tiap hari bertanding.</p>
                </div>
                <button type="submit" class="sp-tombol sp-tombol-utama">Tambah pertandingan</button>
            </form>
        </div>
    @endif
@endsection
