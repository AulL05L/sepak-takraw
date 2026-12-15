@extends('layouts.app')

@section('title', 'Readiness harian · '.config('app.name'))

@section('content')
    @php
        $untukAtlet = $untukAtlet ?? null;
    @endphp
    <span class="sp-kicker">Readiness harian</span>
    <h1 class="sp-judul mt-1">{{ $tanggal->translatedFormat('l, j F Y') }}</h1>
    @if ($untukAtlet)
        <p class="mt-1">Mengisi atas nama atlet <strong>{{ $untukAtlet->label }}</strong>.</p>
    @endif

    @include('readiness._ambang-sementara')

    @if ($errors->any())
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @if ($kuesioner === null)
        <p class="sp-pesan mt-6">
            Belum ada kuesioner aktif. Hubungi pelatih fisik untuk menerbitkannya.
        </p>
    @elseif ($entriHariIni)
        <section class="sp-kartu mt-6">
            <h2 class="sp-kepala-bagian">Sudah terisi hari ini</h2>
            <p class="mt-2">
                Skor <strong>{{ number_format((float) $entriHariIni->score, 2, ',', '.') }}</strong>
                &middot; status
                <span class="sp-lencana sp-lencana-aksen">{{ $entriHariIni->status->label() }}</span>
            </p>
            <p class="sp-bantuan">{{ $untukAtlet ? 'Atlet ini bisa diisi lagi besok.' : 'Besok kamu bisa mengisi lagi.' }}</p>
        </section>

        {{-- Rancangan tesis: rekomendasi pemulihan muncul begitu formulir pagi terkirim. --}}
        @if (! empty($arah))
            <div class="mt-4">@include('pemulihan._arah', ['arah' => $arah])</div>
        @endif

        {{--
            Rentetan tujuh hari milik atlet sendiri. Hanya untuk atlet yang
            membuka layarnya sendiri: saat pelatih mengisi atas nama atlet,
            riwayat itu bukan miliknya dan tidak ditampilkan di sini.
        --}}
        @if (! $untukAtlet && $riwayat !== [])
            <section class="sp-kartu mt-4">
                <h2 class="sp-kepala-bagian">Tujuh hari terakhir</h2>
                <ol class="sp-rentetan mt-3">
                    @foreach ($riwayat as $h)
                        <li data-terisi="{{ $h['terisi'] ? 'ya' : 'tidak' }}">
                            <span class="sp-rentetan-hari">{{ $h['tanggal']->translatedFormat('D') }}</span>
                            <span class="sp-rentetan-tanda" aria-hidden="true">{{ $h['terisi'] ? '●' : '○' }}</span>
                            <span class="sr-only">
                                {{ $h['tanggal']->translatedFormat('l, j F') }}:
                                {{ $h['terisi'] ? 'terisi' : 'tidak terisi' }}
                            </span>
                        </li>
                    @endforeach
                </ol>
                @php $terisi = collect($riwayat)->where('terisi', true)->count(); @endphp
                <p class="sp-bantuan mt-2">
                    Terisi {{ $terisi }} dari 7 hari.
                    @if ($terisi === 7)
                        Tujuh hari berturut-turut.
                    @else
                        Pembanding pribadimu baru terbentuk setelah 14 hari terisi.
                    @endif
                </p>
            </section>
        @endif
    @else
        <form method="POST" action="{{ $untukAtlet ? '/readiness/atlet/'.$untukAtlet->id : '/readiness' }}" class="mt-6 grid gap-4" data-catat-waktu>
            @csrf

            <section class="sp-kartu">
                <h2 class="sp-kepala-bagian">{{ $untukAtlet ? 'Bagaimana kondisi atlet hari ini?' : 'Bagaimana kondisimu hari ini?' }}</h2>

                @foreach ($kuesioner->questions as $i => $pertanyaan)
                    @php
                        $nilaiLama = old("answers.{$pertanyaan->id}");
                    @endphp
                    <fieldset class="sp-isian-baris">
                        <legend class="sp-isian-nomor">Pertanyaan {{ $i + 1 }}</legend>

                        <p class="font-semibold">{{ $pertanyaan->text }}</p>

                        <div>
                            <div class="sp-skala">
                                @foreach (range($pertanyaan->scale_min, $pertanyaan->scale_max) as $nilai)
                                    <div class="sp-skala-pil">
                                        <input type="radio" id="a{{ $pertanyaan->id }}-{{ $nilai }}"
                                               name="answers[{{ $pertanyaan->id }}]" value="{{ $nilai }}"
                                               required @checked((string) $nilaiLama === (string) $nilai)>
                                        <label for="a{{ $pertanyaan->id }}-{{ $nilai }}">{{ $nilai }}</label>
                                    </div>
                                @endforeach
                            </div>
                            {{--
                                Label kata dipakai bila kuesionernya punya (Tabel 2.3).
                                Tanpa label, atlet tidak bisa tahu arah skala butir
                                seperti nyeri otot, dan jawabannya jadi tebakan.
                            --}}
                            <div class="sp-skala-ujung">
                                <span>{{ $pertanyaan->scale_min }} = {{ $pertanyaan->label_min ?? 'terendah' }}</span>
                                <span>{{ $pertanyaan->scale_max }} = {{ $pertanyaan->label_max ?? 'tertinggi' }}</span>
                            </div>
                        </div>
                    </fieldset>
                @endforeach
            </section>

            {{--
                Ditaruh sesudah pertanyaan, bukan sebelumnya: keduanya opsional,
                dan isian yang boleh dilewati tidak boleh berdiri di depan yang
                wajib. Keduanya juga tidak memengaruhi warna status; keduanya
                dicatat sebagai ukuran tersendiri dan dibandingkan dengan
                kebiasaan atlet itu sendiri.
            --}}
            <section class="sp-kartu">
                <h2 class="font-semibold">Ukuran pagi (boleh dilewati)</h2>

                <div class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="rhr_bpm" class="sp-label-isian">Denyut nadi istirahat (bpm)</label>
                        <input type="number" id="rhr_bpm" name="rhr_bpm" inputmode="numeric"
                               min="30" max="120" step="1" value="{{ old('rhr_bpm') }}" placeholder="52">
                        <p class="sp-bantuan">Diukur setelah duduk tenang, sebelum latihan.</p>
                        @error('rhr_bpm')<p class="sp-pesan sp-pesan-galat">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="sleep_hours" class="sp-label-isian">Lama tidur semalam (jam)</label>
                        <input type="number" id="sleep_hours" name="sleep_hours" inputmode="decimal"
                               min="0" max="16" step="0.5" value="{{ old('sleep_hours') }}" placeholder="7.5">
                        <p class="sp-bantuan">Boleh setengah jam, misalnya 7.5.</p>
                        @error('sleep_hours')<p class="sp-pesan sp-pesan-galat">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <section class="sp-kartu">
                <label class="flex min-h-[44px] items-center gap-3 font-semibold">
                    <input type="checkbox" name="complaint" value="1" @checked(old('complaint'))>
                    {{ $untukAtlet ? 'Atlet melaporkan keluhan fisik hari ini' : 'Ada keluhan fisik hari ini' }}
                </label>

                <div class="mt-3">
                    <label for="complaint_note" class="sp-label-isian">Catatan keluhan (opsional)</label>
                    <textarea id="complaint_note" name="complaint_note" rows="3" maxlength="1000">{{ old('complaint_note') }}</textarea>
                    <p class="sp-bantuan">Hanya dibaca pelatih fisik. Pelatih teknik tidak melihat bagian ini.</p>
                </div>
            </section>

            <div>
                <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan readiness</button>
            </div>
        </form>
    @endif
@endsection
