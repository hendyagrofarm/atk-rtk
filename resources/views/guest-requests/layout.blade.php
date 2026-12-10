<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">

    <title>@yield('title', 'Ambil Barang') - {{ config('app.name', 'Portal ATK-RTK') }}</title>
    @include('partials.favicon')

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-screen bg-slate-100 font-sans text-slate-800 antialiased">
    <header class="bg-[#08B05A]">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3">
            <a href="{{ route('guest-requests.create') }}" class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center overflow-hidden rounded-lg bg-white">
                    <img src="{{ asset('images/logo.png') }}" alt="Logo" class="h-7 w-7 object-contain">
                </span>
                <span>
                    <span class="block text-sm font-bold leading-4 text-white">Ambil Barang ATK/RTK</span>
                    <span class="block text-[10px] text-white/80">Tanpa login, menunggu persetujuan admin</span>
                </span>
            </a>

            <nav class="flex items-center gap-2">
                <a href="{{ route('guest-requests.status') }}"
                   class="rounded-md border border-white/30 bg-white/10 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-white/20">
                    Cek Status
                </a>
                <a href="{{ route('login') }}"
                   class="hidden rounded-md px-2 py-1.5 text-[11px] font-semibold text-white/90 hover:text-white sm:inline">
                    Login
                </a>
            </nav>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-4 py-4">
        @yield('content')
    </main>

    @stack('scripts')
</body>
</html>
