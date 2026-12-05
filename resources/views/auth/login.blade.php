<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1324">
    <title>Masuk | Sora Photobooth</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#0b1324] font-sans text-slate-900 antialiased">
    <main class="grid min-h-screen lg:grid-cols-[1fr_.92fr]">
        <section class="relative hidden overflow-hidden bg-[#101b30] p-10 text-white lg:flex lg:flex-col lg:justify-between xl:p-14">
            <div class="absolute -left-36 top-1/4 h-96 w-96 rounded-full bg-indigo-400/[0.08] blur-3xl" aria-hidden="true"></div>
            <a href="{{ route('home') }}" class="relative z-10 flex w-fit items-center gap-3">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl border border-white/15 bg-white/[0.07] text-lg font-semibold text-amber-100">S</span>
                <span>
                    <span class="block text-sm font-semibold tracking-[0.12em]">SORA</span>
                    <span class="mt-0.5 block text-[9px] uppercase tracking-[0.24em] text-slate-400">Photobooth studio</span>
                </span>
            </a>
            <div class="relative z-10 max-w-xl py-14">
                <p class="text-[10px] font-semibold uppercase tracking-[0.2em] text-amber-100/80">Welcome back</p>
                <h1 class="mt-5 text-5xl font-medium leading-[1.05] tracking-[-0.05em] xl:text-6xl">Capture<br><span class="font-light italic text-amber-100">Your Moments.</span></h1>
                <p class="mt-6 max-w-md text-sm leading-7 text-slate-300">Sign in to your studio and make every frame feel like a moment worth keeping.</p>
            </div>
            <p class="relative z-10 text-[10px] tracking-wide text-slate-500">A little joy, frame by frame.</p>
        </section>

        <section class="flex min-h-screen items-center justify-center bg-[#f7f8fb] px-5 py-10 sm:px-8">
            <div class="w-full max-w-[420px]">
                <a href="{{ route('home') }}" class="mx-auto flex w-fit items-center gap-3 lg:hidden">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#17243f] text-base font-semibold text-amber-100">S</span>
                    <span>
                        <span class="block text-sm font-semibold tracking-[0.12em] text-[#17243f]">SORA</span>
                        <span class="mt-0.5 block text-[9px] uppercase tracking-[0.2em] text-slate-500">Photobooth studio</span>
                    </span>
                </a>

                <div class="mt-9 rounded-[1.75rem] border border-slate-200/80 bg-white p-6 shadow-[0_30px_90px_-50px_rgba(15,23,42,.35)] sm:p-9 lg:mt-0">
                    <div class="mb-8">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-indigo-700">Studio access</p>
                        <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">Sign in to Sora</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-500">Enter your operator username and password to continue.</p>
                    </div>

                    @if ($errors->any())
                        <div class="mb-5 rounded-xl border border-rose-100 bg-rose-50 px-4 py-3" role="alert">
                            <p class="text-xs font-medium leading-5 text-rose-700">{{ $errors->first() }}</p>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('login.store') }}" data-login-form class="space-y-5">
                        @csrf
                        <div>
                            <label for="username" class="mb-2 block text-xs font-semibold text-slate-700">Username</label>
                            <input
                                id="username"
                                name="username"
                                type="text"
                                value="{{ old('username') }}"
                                required
                                minlength="3"
                                maxlength="30"
                                pattern="[A-Za-z0-9_-]+"
                                autofocus
                                autocomplete="username"
                                autocapitalize="none"
                                spellcheck="false"
                                aria-describedby="username-error"
                                class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 @error('username') border-rose-300 focus:border-rose-400 focus:ring-rose-100 @enderror"
                                placeholder="Masukkan username"
                            >
                            @error('username')
                                <span id="username-error" class="mt-1.5 block text-xs text-rose-600">{{ $message }}</span>
                            @enderror
                        </div>

                        <div>
                            <label for="password" class="mb-2 block text-xs font-semibold text-slate-700">Password</label>
                            <div class="relative">
                                <input
                                    id="password"
                                    name="password"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 pr-20 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100"
                                    placeholder="Masukkan password"
                                >
                                <button
                                    type="button"
                                    data-password-toggle
                                    aria-label="Tampilkan password"
                                    aria-pressed="false"
                                    class="absolute inset-y-0 right-1.5 my-1.5 rounded-lg px-2.5 text-[11px] font-semibold text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                                >Tampilkan</button>
                            </div>
                            @error('password')
                                <span class="mt-1.5 block text-xs text-rose-600">{{ $message }}</span>
                            @enderror
                        </div>

                        <label class="flex cursor-pointer items-center gap-2.5 text-xs text-slate-600">
                            <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-500">
                            Ingat saya
                        </label>

                        <button type="submit" data-login-submit class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#17243f] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#24375d] focus:outline-none focus:ring-4 focus:ring-indigo-200 disabled:cursor-wait disabled:opacity-70">
                            <span data-login-spinner hidden class="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true"></span>
                            <span data-login-label>Masuk</span>
                        </button>
                    </form>

                    <p class="mt-6 text-center text-[11px] text-slate-400">Akses hanya untuk operator Sora Photobooth.</p>
                </div>
                <a href="{{ route('home') }}" class="mt-6 block text-center text-xs font-medium text-slate-500 transition hover:text-slate-800">&larr; Kembali ke beranda</a>
            </div>
        </section>
    </main>
</body>
</html>
