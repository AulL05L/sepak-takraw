@extends('layouts.app')

@section('title', 'Readiness harian · AMS Sepaktakraw')

@section('content')
    @php
        $untukAtlet = $untukAtlet ?? null;
    @endphp
    <span class="sp-kicker">Readiness harian</span>
    <h1 class="sp-judul mt-1">{{ $tanggal->translatedFormat('l, j F Y') }}</h1>
    @if ($untukAtlet)
        <p class="mt-1">Mengisi atas nama atlet <strong>{{ $untukAtlet->code }}</strong>.</p>
    @endif

    @unless ($ambangBerujukan)
        <p class="sp-pesan sp-pesan-ingat mt-4">
            Ambang warna masih sementara: belum berujukan literatur dan belum dikonfirmasi pelatih.
            Anggap warna hanya sebagai petunjuk awal.
        </p>
    @endunless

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
    @else
        <form method="POST" action="{{ $untukAtlet ? '/readiness/atlet/'.$untukAtlet->id : '/readiness' }}" class="mt-6 grid gap-4">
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
                            <div class="sp-skala-ujung">
                                <span>{{ $pertanyaan->scale_min }} = terendah</span>
                                <span>{{ $pertanyaan->scale_max }} = tertinggi</span>
                            </div>
                        </div>
                    </fieldset>
                @endforeach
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
