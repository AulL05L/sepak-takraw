@extends('layouts.app')

@section('title', $sesi->label.' · AMS Sepaktakraw')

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

    @if ($errors->any())
        <div class="sp-pesan sp-pesan-galat mt-4">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    @foreach ($butir as $item)
        @include($item['partial'], $item['data'])
    @endforeach
@endsection
