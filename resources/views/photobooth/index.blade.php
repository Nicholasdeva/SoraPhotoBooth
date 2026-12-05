@extends('layouts.dashboard', ['activeNavigation' => 'photobooth'])

@section('title', 'Photobooth')
@section('page-heading', 'Photobooth')

@section('content')
    <div class="mb-7 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Studio capture</p>
            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-[30px]">Buat photostrip</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Pilih desain, ambil foto berurutan, lalu simpan hasil komposisi.</p>
        </div>
        <a href="{{ route(auth()->user()->isAdmin() ? 'admin.sessions.index' : 'staff.sessions.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Riwayat sesi</a>
    </div>

    <div class="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 sm:p-5" role="status">
        <div class="flex gap-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800" aria-hidden="true">!</span>
            <div>
                <p class="text-sm font-semibold text-amber-950">Camera Bridge Sony belum tersedia</p>
                <p class="mt-1 text-xs leading-5 text-amber-900/80">Live preview dan snapshot memakai kamera yang tersedia di browser (termasuk capture card HDMI bila dikenali). Remote shutter dan transfer file Sony a6000 belum terintegrasi atau teruji; tidak ada foto simulasi.</p>
                <p data-camera-status class="mt-2 text-xs font-medium text-amber-950">Kamera browser belum dihubungkan. Mulai sesi untuk meminta akses kamera.</p>
            </div>
        </div>
    </div>

    <div data-photobooth
        data-session-url="{{ route('photobooth.sessions.store') }}"
        data-csrf-token="{{ csrf_token() }}"
        class="grid items-start gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(340px,.8fr)]">
        <div class="space-y-6">
            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">1. Pilih template</h3>
                        <p class="mt-1 text-xs text-slate-500">Desain aktif menggunakan snapshot versi terbaru.</p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium text-slate-500">{{ $templates->count() }} tersedia</span>
                </div>

                @if ($templates->isEmpty())
                    <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 px-5 py-10 text-center">
                        <p class="text-sm font-semibold text-slate-700">Belum ada template siap pakai</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500">Aktifkan template dengan file overlay PNG lokal terlebih dahulu.</p>
                    </div>
                @else
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($templates as $template)
                            <button type="button"
                                data-select-template
                                data-template-id="{{ $template['id'] }}"
                                class="template-choice group relative rounded-xl border border-slate-200 p-3 text-left transition hover:border-indigo-300 hover:bg-indigo-50/40 focus:outline-none focus:ring-4 focus:ring-indigo-100"
                                aria-pressed="false">
                                <span class="template-preview-canvas flex h-36 items-center justify-center overflow-hidden rounded-lg p-2">
                                    <img src="{{ $template['overlayUrl'] }}" alt="" loading="lazy" class="h-full max-w-full object-contain">
                                </span>
                                <span class="mt-3 block truncate text-xs font-semibold text-slate-800">{{ $template['name'] }}</span>
                                <span class="mt-1 block truncate text-[11px] text-slate-500">{{ $template['category'] }} · v{{ $template['version'] }}</span>
                                @if ($template['isDefault'])
                                    <span class="absolute right-5 top-5 rounded-full bg-indigo-700 px-2 py-1 text-[9px] font-semibold text-white">Default</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                @endif

                <script type="application/json" data-photobooth-templates>@json($templates)</script>
            </section>

            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                <h3 class="text-sm font-semibold text-slate-900">2. Atur sesi</h3>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1.5 block text-xs font-medium text-slate-700">Jumlah foto</span>
                        <select data-photo-count class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 focus:border-indigo-400 focus:outline-none focus:ring-4 focus:ring-indigo-100">
                            @foreach ([3, 4, 5, 6] as $count)
                                <option value="{{ $count }}" @selected($count === 4)>{{ $count }} foto</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1.5 block text-xs font-medium text-slate-700">Countdown tiap foto</span>
                        <select data-countdown class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 focus:border-indigo-400 focus:outline-none focus:ring-4 focus:ring-indigo-100">
                            @foreach ([3, 5, 10] as $seconds)
                                <option value="{{ $seconds }}" @selected($seconds === 3)>{{ $seconds }} detik</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="mt-5 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <label class="block" data-camera-device-wrap hidden>
                        <span class="mb-1.5 block text-xs font-medium text-slate-700">Kamera / capture card</span>
                        <select data-camera-device class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700"></select>
                    </label>
                    <button type="button" data-start-session @disabled($templates->isEmpty()) class="min-h-11 rounded-xl bg-[#17243f] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#24375d] disabled:cursor-not-allowed disabled:opacity-50">
                        Hubungkan kamera & mulai sesi
                    </button>
                    <button type="button" data-reconnect-camera hidden class="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Hubungkan kamera</button>
                </div>
                <p data-session-error class="mt-3 hidden rounded-xl bg-rose-50 px-3 py-2.5 text-xs leading-5 text-rose-700" role="alert"></p>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3.5">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">3. Preview kamera</h3>
                        <p data-camera-label class="mt-1 text-[11px] text-slate-500">Menunggu kamera browser</p>
                    </div>
                    <span data-capture-progress class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-500">0 / 0</span>
                </div>
                <div class="relative flex aspect-[4/3] items-center justify-center overflow-hidden bg-slate-950">
                    <video data-camera-video class="h-full w-full object-cover" autoplay muted playsinline hidden></video>
                    <div data-camera-placeholder class="px-8 text-center">
                        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-white/10 text-white/70">CAM</span>
                        <p class="mt-3 text-xs font-medium text-white">Preview kamera akan tampil di sini</p>
                        <p class="mt-1 text-[11px] text-slate-400">Pastikan browser berjalan melalui HTTPS atau localhost.</p>
                    </div>
                    <div data-countdown-overlay class="absolute inset-0 hidden items-center justify-center bg-slate-950/30 text-7xl font-bold text-white" aria-live="assertive"></div>
                </div>
                <div class="p-4">
                    <button type="button" data-capture-photo disabled class="min-h-12 w-full rounded-xl bg-indigo-700 px-4 text-sm font-semibold text-white transition hover:bg-indigo-800 disabled:cursor-not-allowed disabled:bg-slate-300">
                        Ambil foto
                    </button>
                    <p data-capture-hint class="mt-2 text-center text-[11px] leading-5 text-slate-500">Hubungkan kamera untuk memulai sesi.</p>
                    <p data-local-storage-status class="mt-2 text-center text-[10px] text-slate-400" aria-live="polite"></p>
                </div>
            </section>

            <section data-captured-photos-section class="hidden rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-slate-900">Foto sesi</h3>
                    <span class="text-[10px] text-slate-400">Tekan foto untuk retake</span>
                </div>
                <div data-captured-photos class="mt-3 grid grid-cols-3 gap-2"></div>
                <button type="button" data-preview-composition hidden class="mt-4 min-h-11 w-full rounded-xl border border-indigo-200 bg-indigo-50 px-4 text-sm font-semibold text-indigo-800 hover:bg-indigo-100">Lihat preview hasil</button>
            </section>

            <section data-final-section class="hidden rounded-2xl border border-emerald-200 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900">Preview hasil akhir</h3>
                        <p data-final-status class="mt-1 text-[11px] text-slate-500">Periksa hasil sebelum menyimpan.</p>
                    </div>
                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700">Canvas</span>
                </div>
                <div class="template-preview-canvas mt-3 flex max-h-[34rem] justify-center overflow-auto rounded-xl p-3">
                    <canvas data-composition-preview class="h-auto max-h-[32rem] max-w-full object-contain"></canvas>
                </div>
                <button type="button" data-save-composition class="mt-4 min-h-11 w-full rounded-xl bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">Simpan hasil photostrip</button>
                <a data-download-composition hidden class="mt-2 flex min-h-11 items-center justify-center rounded-xl border border-emerald-200 px-4 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Unduh photostrip</a>
                <button type="button" data-new-session hidden class="mt-2 min-h-11 w-full rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Mulai sesi baru</button>
            </section>
        </aside>
    </div>
@endsection
