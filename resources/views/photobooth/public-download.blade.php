<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Unduhan Sesi Photobooth | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 font-sans text-slate-900 antialiased">
    <main class="mx-auto max-w-4xl px-4 py-8 sm:px-7 sm:py-12">
        <header class="mb-7">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Sora Photobooth</p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight sm:text-3xl">Unduhan hasil sesi</h1>
            <p class="mt-2 text-sm text-slate-500">
                {{ $session->templateVersion?->name_snapshot ?? 'Photobooth' }}
                · {{ $photos->count() }} foto
                · {{ $session->completed_at?->format('d M Y, H:i') }}
            </p>
        </header>

        <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold">Photostrip</h2>
                    <p class="mt-1 text-xs text-slate-500">Hasil komposisi sesi dalam format PNG.</p>
                </div>
                <a href="{{ $compositionUrl }}?download=1" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-indigo-700 px-5 text-sm font-semibold text-white hover:bg-indigo-800">Unduh photostrip</a>
            </div>
            <img src="{{ $compositionUrl }}" alt="Photostrip sesi" class="mx-auto mt-5 max-h-[60vh] max-w-full rounded-xl object-contain">
        </section>

        @if ($archiveAvailable)
            <div class="mb-6">
                <a href="{{ $archiveUrl }}" class="flex min-h-12 items-center justify-center rounded-xl bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800">Unduh semua foto dan photostrip (ZIP)</a>
            </div>
        @endif

        <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
            <h2 class="text-base font-semibold">Foto sesi</h2>
            @if ($photos->isEmpty())
                <p class="mt-3 text-sm text-slate-500">Belum ada foto yang tersedia untuk sesi ini.</p>
            @else
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach ($photos as $photo)
                        <article class="overflow-hidden rounded-xl border border-slate-200">
                            <a href="{{ $photo['previewUrl'] }}" target="_blank" rel="noopener">
                                <img src="{{ $photo['previewUrl'] }}" alt="Foto {{ $photo['position'] }}" loading="lazy" class="aspect-[3/4] w-full bg-slate-100 object-cover">
                            </a>
                            <div class="flex items-center justify-between gap-2 p-3">
                                <span class="text-xs font-medium text-slate-700">Foto {{ $photo['position'] }}</span>
                                <a href="{{ $photo['downloadUrl'] }}" class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-200">Unduh</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <p class="mt-6 text-center text-xs text-slate-400">Tautan ini memberikan akses hanya ke hasil sesi yang dituju.</p>
    </main>
</body>
</html>
