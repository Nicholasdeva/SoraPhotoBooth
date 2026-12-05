<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 font-sans text-slate-900 antialiased">
    @php
        $isAdmin = auth()->user()->isAdmin();
        $navigation = $isAdmin
            ? [
                ['key' => 'dashboard', 'label' => 'Dashboard', 'route' => 'admin.dashboard', 'icon' => 'dashboard'],
                ['key' => 'photobooth', 'label' => 'Photobooth', 'route' => 'photobooth.index', 'icon' => 'camera'],
                ['key' => 'templates', 'label' => 'Template', 'route' => 'admin.templates.index', 'icon' => 'template'],
                ['key' => 'categories', 'label' => 'Kategori', 'route' => 'admin.categories.index', 'icon' => 'category'],
                ['key' => 'sessions', 'label' => 'Sesi Photobooth', 'route' => 'admin.sessions.index', 'icon' => 'camera'],
                ['key' => 'staff', 'label' => 'Manajemen Staff', 'route' => 'admin.staff.index', 'icon' => 'users'],
                ['key' => 'settings', 'label' => 'Pengaturan', 'route' => 'admin.settings.index', 'icon' => 'settings'],
            ]
            : [
                ['key' => 'dashboard', 'label' => 'Dashboard', 'route' => 'staff.dashboard', 'icon' => 'dashboard'],
                ['key' => 'photobooth', 'label' => 'Photobooth', 'route' => 'photobooth.index', 'icon' => 'camera'],
                ['key' => 'templates', 'label' => 'Template', 'route' => 'staff.templates.index', 'icon' => 'template'],
                ['key' => 'categories', 'label' => 'Kategori', 'route' => 'staff.categories.index', 'icon' => 'category'],
                ['key' => 'sessions', 'label' => 'Sesi Photobooth', 'route' => 'staff.sessions.index', 'icon' => 'camera'],
            ];
        $activeNavigation = $activeNavigation ?? 'dashboard';
    @endphp

    <div class="min-h-screen md:flex">
        <button
            type="button"
            class="fixed inset-0 z-20 hidden bg-slate-950/60 backdrop-blur-sm md:hidden"
            data-sidebar-overlay
            aria-label="Tutup menu navigasi"
        ></button>

        <aside
            class="fixed inset-y-0 left-0 z-30 flex w-[17rem] -translate-x-full flex-col border-r border-white/10 bg-[#0b1324] text-slate-300 transition-transform duration-200 md:static md:translate-x-0"
            data-sidebar
            aria-label="Navigasi utama"
        >
            <a href="{{ route($isAdmin ? 'admin.dashboard' : 'staff.dashboard') }}" class="flex h-[76px] items-center gap-3 border-b border-white/10 px-6">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-400 text-sm font-bold tracking-tight text-slate-950">S</span>
                <span>
                    <span class="block text-sm font-semibold tracking-wide text-white">Sora Photobooth</span>
                    <span class="mt-0.5 block text-[11px] uppercase tracking-[0.18em] text-slate-500">Control studio</span>
                </span>
            </a>

            <div class="px-4 pt-7">
                <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.2em] text-slate-500">Menu utama</p>
                <nav class="mt-3 space-y-1">
                    @foreach ($navigation as $item)
                        @php($isActive = $activeNavigation === $item['key'])
                        <a
                            href="{{ route($item['route']) }}"
                            @class([
                                'group flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition',
                                'bg-white/10 text-white shadow-sm shadow-black/10' => $isActive,
                                'text-slate-400 hover:bg-white/5 hover:text-white' => ! $isActive,
                            ])
                            @if ($isActive) aria-current="page" @endif
                        >
                            <x-dashboard.icon :name="$item['icon']" class="h-[18px] w-[18px] shrink-0" />
                            <span>{{ $item['label'] }}</span>
                            @if ($isActive)
                                <span class="ml-auto h-1.5 w-1.5 rounded-full bg-indigo-300"></span>
                            @endif
                        </a>
                    @endforeach
                </nav>
            </div>

            <div class="mt-auto p-4">
                <div class="rounded-2xl border border-white/10 bg-white/[0.04] p-4">
                    <div class="flex items-center gap-2 text-xs font-medium text-slate-200">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-30"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span>
                        </span>
                        Aplikasi lokal
                    </div>
                    <p class="mt-2 text-[11px] leading-5 text-slate-500">Data tersimpan di perangkat server Sora Photobooth.</p>
                </div>
                <p class="px-2 pt-4 text-[10px] tracking-wide text-slate-600">SORA PHOTOBOOTH · {{ date('Y') }}</p>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-10 flex h-[76px] items-center justify-between border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl sm:px-7 lg:px-10">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        type="button"
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 md:hidden"
                        data-sidebar-toggle
                        aria-label="Buka menu navigasi"
                        aria-expanded="false"
                    >
                        <x-dashboard.icon name="menu" class="h-5 w-5" />
                    </button>
                    <div class="hidden text-xs text-slate-400 sm:block">Sora Photobooth <span class="mx-1.5 text-slate-300">/</span></div>
                    <h1 class="truncate text-sm font-semibold text-slate-800">@yield('page-heading', 'Dashboard')</h1>
                </div>

                <div class="flex items-center gap-3 sm:gap-5">
                    <div class="hidden text-right sm:block">
                        <p class="max-w-40 truncate text-[13px] font-semibold text-slate-800">{{ auth()->user()->name }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-400">{{ $isAdmin ? 'Administrator' : 'Staff' }}</p>
                    </div>
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-[#e8ebf3] text-sm font-semibold text-[#26334f]" aria-hidden="true">
                        {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="flex h-10 items-center gap-2 rounded-xl border border-slate-200 px-3 text-xs font-semibold text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 sm:px-4">
                            <x-dashboard.icon name="logout" class="h-4 w-4" />
                            <span class="hidden sm:inline">Keluar</span>
                        </button>
                    </form>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1440px] px-4 py-7 sm:px-7 sm:py-9 lg:px-10">
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
