<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'AMS Sepaktakraw')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full bg-slate-50 text-slate-900 antialiased">
@auth
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-4 px-4 py-3">
            <a href="{{ auth()->user()->homePath() }}" class="font-semibold">AMS Sepaktakraw</a>

            @can('viewAny', App\Models\Athlete::class)
                <a href="/atlet" class="text-sm text-slate-600 hover:text-slate-900">Atlet</a>
            @endcan

            @can('viewAny', App\Models\ReadinessQuestionnaire::class)
                <a href="/kuesioner" class="text-sm text-slate-600 hover:text-slate-900">Kuesioner</a>
            @endcan

            <span class="ml-auto text-sm text-slate-500">
                {{ auth()->user()->name }} &middot; {{ auth()->user()->role->label() }}
            </span>

            <form method="POST" action="/logout">
                @csrf
                <button type="submit" class="text-sm text-slate-600 underline hover:text-slate-900">Keluar</button>
            </form>
        </div>
    </header>
@endauth

<main class="mx-auto max-w-5xl px-4 py-8">
    @if (session('status'))
        <p class="mb-6 rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </p>
    @endif

    @yield('content')
</main>
</body>
</html>
