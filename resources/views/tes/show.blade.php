@extends('layouts.app')

@section('title', $sesi->label.' · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Sesi tes</span>
            <h1 class="sp-judul mt-1">{{ $sesi->label }}</h1>
            <p class="sp-redup mt-1">{{ $sesi->test_date->translatedFormat('l, j F Y') }}</p>
        </div>

        @can('update', $sesi)
            <a href="/tes/{{ $sesi->id }}/edit" class="sp-tombol sp-tombol-kedua sp-tombol-blok ml-auto">Ubah sesi tes</a>
        @endcan
    </div>

    {{--
        Status selesai dan laporan Google Sheets. Hanya yang boleh mengubah
        sesi (pelatih fisik) yang melihat tombolnya; galat terakhir tampil
        apa adanya supaya penyebabnya bisa dibetulkan tanpa membuka log.
    --}}
    @can('update', $sesi)
        @php $sheets = app(App\Support\Laporan\GoogleSheetsClient::class); @endphp
        <section class="sp-kartu-ringkas sp-laporan mt-5" aria-labelledby="judul-laporan">
            <div class="sp-laporan-isi">
                <span id="judul-laporan" class="sp-kartu-ringkas-label">Laporan Google Sheets</span>
                @if ($sesi->completed_at === null)
                    <p class="sp-kartu-ringkas-teks">
                        Sesi belum ditandai selesai. Setelah semua hasil masuk, tandai selesai: nilai dan
                        % performance tiap atlet dikirim ke satu tab di spreadsheet laporan.
                    </p>
                @else
                    <p class="sp-kartu-ringkas-teks">
                        <span class="sp-lencana sp-lencana-hijau">● Selesai</span>
                        {{ $sesi->completed_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H.i') }}
                        @if ($sesi->sheets_sent_at)
                            &middot; terkirim {{ $sesi->sheets_sent_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H.i') }}
                        @endif
                    </p>
                @endif

                @if ($sesi->sheets_error)
                    <p class="sp-pesan sp-pesan-galat mt-2" role="alert">Pengiriman terakhir gagal: {{ $sesi->sheets_error }}</p>
                @endif

                @unless ($sheets->siap())
                    <p class="sp-kartu-ringkas-sub">
                        Google Sheets belum disetel di server (GOOGLE_SHEETS_CREDENTIALS dan GOOGLE_SHEETS_SPREADSHEET_ID).
                        Sesi tetap bisa ditandai selesai.
                    </p>
                @endunless

                @if ($sesi->sheets_sent_at && $sheets->urlSpreadsheet())
                    <p class="sp-kartu-ringkas-sub">
                        <a href="{{ $sheets->urlSpreadsheet() }}" class="sp-tautan-profil" target="_blank" rel="noopener">Buka spreadsheet ›</a>
                    </p>
                @endif
            </div>

            <form method="POST" action="{{ route('tes.selesai', $sesi) }}">
                @csrf
                <button type="submit" class="sp-tombol {{ $sesi->completed_at ? 'sp-tombol-garis' : 'sp-tombol-utama' }}">
                    {{ $sesi->completed_at === null ? 'Tandai selesai & kirim laporan' : 'Kirim ulang laporan' }}
                </button>
            </form>
        </section>
    @endcan

    @foreach ($butir as $item)
        @include($item['partial'], $item['data'])
    @endforeach
@endsection
