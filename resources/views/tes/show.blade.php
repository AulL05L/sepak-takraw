@extends('layouts.app')

@section('title', $sesi->label.' · '.config('app.name'))

@section('content')
    <div class="flex flex-wrap items-start gap-4">
        <div class="min-w-0">
            <span class="sp-kicker">Sesi tes</span>
            <h1 class="sp-judul mt-1">{{ $sesi->label }}</h1>
            @unless ($sesi->tanggal_perkiraan)
                <p class="sp-redup mt-1">{{ $sesi->test_date->translatedFormat('l, j F Y') }}</p>
            @endunless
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
                        persen dari target tiap atlet dikirim ke satu tab di Google Sheets.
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
                        Pengiriman ke Google Sheets belum diaktifkan. Sesi tetap bisa ditandai selesai.
                    </p>
                @endunless

                @if ($sesi->sheets_sent_at && $sheets->urlSpreadsheet())
                    <p class="sp-kartu-ringkas-sub">
                        <a href="{{ $sheets->urlSpreadsheet() }}" class="sp-tautan-profil" target="_blank" rel="noopener">Buka Google Sheets ›</a>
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

    {{--
        Antropometri dan hasil tes fisik dipisah jadi tab: yang tampil hanya
        bagian yang dipilih. Tab digambar app.js; tanpa JavaScript semua bagian
        tampil berurutan dan tombol tab menjadi tautan ke bagiannya.
    --}}
    <nav class="sp-segmen sp-tab-profil mt-6" role="tablist" aria-label="Bagian sesi tes" data-tab-grup>
        @foreach ($butir as $item)
            <a href="#tab-{{ $item['kunci'] }}" id="tombol-{{ $item['kunci'] }}" class="sp-segmen-item" role="tab"
               data-ke-tab="{{ $item['kunci'] }}" aria-controls="tab-{{ $item['kunci'] }}">{{ $item['nama'] }}</a>
        @endforeach
    </nav>

    @foreach ($butir as $item)
        <div class="sp-tab-panel" id="tab-{{ $item['kunci'] }}" data-tab-panel="{{ $item['kunci'] }}" role="tabpanel" aria-labelledby="tombol-{{ $item['kunci'] }}">
            @include($item['partial'], $item['data'])
        </div>
    @endforeach
@endsection
