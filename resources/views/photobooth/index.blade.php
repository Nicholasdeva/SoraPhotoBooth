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
                <p class="mt-1 text-xs leading-5 text-amber-900/80">Preview memakai perangkat video browser (termasuk capture card HDMI bila dikenali). Sony USB, shutter otomatis, dan transfer otomatis belum terhubung. Anda dapat menggunakan shutter kamera secara manual lalu mengimpor JPEG asli; ARW dapat disimpan sebagai file pendamping. Tidak ada foto simulasi.</p>
                <p data-camera-status class="mt-2 text-xs font-medium text-amber-950">Preview browser belum dihubungkan. Preview opsional; impor JPEG manual tetap dapat digunakan.</p>
            </div>
        </div>
        <div class="mt-4 grid gap-2 border-t border-amber-200 pt-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                'hdmiPreview' => ['HDMI Preview', 'Menunggu perangkat video browser'],
                'sonyConnection' => ['Koneksi Sony USB', 'Belum diperiksa oleh bridge'],
                'remoteShutter' => ['Remote Shutter', 'Tidak tersedia di Sora'],
                'originalTransfer' => ['Transfer Foto Asli', 'Impor JPEG manual tersedia'],
            ] as $route => [$label, $detail])
                <div class="rounded-xl border border-amber-200/80 bg-white/70 px-3 py-2">
                    <p class="text-[10px] font-semibold uppercase tracking-wide text-amber-900">{{ $label }}</p>
                    <p data-camera-route="{{ $route }}" class="mt-1 text-[11px] leading-4 text-slate-700">{{ $detail }}</p>
                </div>
            @endforeach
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
                        Mulai sesi · preview opsional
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
                    <div data-manual-import-tools hidden class="mt-4 space-y-3 rounded-xl border border-amber-200 bg-amber-50/60 p-3">
                        <p class="text-xs font-semibold text-slate-800">Impor foto asli dari kartu atau Sony Remote Camera Control</p>
                        <p class="text-[11px] leading-5 text-slate-600">Ambil foto dengan tombol kamera atau software Sony, lalu pilih JPEG yang dipindahkan ke laptop. JPEG disimpan tanpa dikompresi ulang.</p>
                        <label class="block">
                            <span class="mb-1 block text-[11px] font-medium text-slate-700">File JPEG asli</span>
                            <input data-import-photo type="file" accept=".jpg,.jpeg,image/jpeg" class="block min-h-10 w-full rounded-lg border border-slate-200 bg-white px-2 py-2 text-xs text-slate-700">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-[11px] font-medium text-slate-700">File ARW pendamping (opsional)</span>
                            <input data-import-raw type="file" accept=".arw" class="block min-h-10 w-full rounded-lg border border-slate-200 bg-white px-2 py-2 text-xs text-slate-700">
                        </label>
                        <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_auto]">
                            <label>
                                <span class="mb-1 block text-[11px] font-medium text-slate-700">Simpan pada slot</span>
                                <select data-import-position class="min-h-10 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700"></select>
                            </label>
                            <button type="button" data-import-button disabled class="min-h-10 self-end rounded-lg bg-amber-700 px-4 text-xs font-semibold text-white hover:bg-amber-800 disabled:cursor-not-allowed disabled:opacity-50">Impor foto</button>
                        </div>
                    </div>
                    <p data-local-storage-status class="mt-2 text-center text-[10px] text-slate-400" aria-live="polite"></p>
                </div>
            </section>

            <section data-captured-photos-section class="hidden rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-slate-900">Foto sesi</h3>
                    <span class="text-[10px] text-slate-400">Edit atau retake foto</span>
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

    <dialog data-photo-editor class="m-auto max-h-none max-w-none overflow-visible bg-transparent p-0 backdrop:bg-slate-950/70">
        <div class="max-h-[94vh] w-[min(96vw,1180px)] overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <header class="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-slate-100 bg-white/95 px-4 py-4 backdrop-blur sm:px-6">
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-amber-700">Sora Photo Editor</p>
                    <h2 data-editor-photo-title class="mt-1 text-base font-semibold text-slate-950">Edit foto</h2>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" data-photo-edit-undo disabled class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 disabled:opacity-40">Undo</button>
                    <button type="button" data-photo-edit-redo disabled class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 disabled:opacity-40">Redo</button>
                </div>
            </header>

            <div class="grid gap-5 p-4 lg:grid-cols-[minmax(0,1fr)_340px] lg:p-6">
                <section class="flex min-h-[280px] flex-col items-center justify-center rounded-xl bg-slate-950 p-3 sm:min-h-[440px]">
                    <p data-editor-processing class="mb-2 text-xs text-white/70" hidden>Memproses preview...</p>
                    <canvas data-photo-editor-canvas class="max-h-[65vh] max-w-full rounded-lg object-contain"></canvas>
                </section>

                <section class="space-y-5">
                    <div>
                        <h3 class="text-xs font-semibold text-slate-900">Preset filter</h3>
                        <div class="mt-2 grid grid-cols-4 gap-1.5">
                            @foreach (['original' => 'Original', 'natural' => 'Natural', 'warm' => 'Warm', 'cool' => 'Cool', 'vintage' => 'Vintage', 'bw' => 'B&W', 'soft' => 'Soft', 'vivid' => 'Vivid'] as $filter => $label)
                                <button type="button" data-edit-filter="{{ $filter }}" aria-pressed="false" class="min-h-9 rounded-lg border border-slate-200 px-1 text-[10px] font-semibold text-slate-600 aria-pressed:border-amber-500 aria-pressed:bg-amber-50 aria-pressed:text-amber-900">{{ $label }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="space-y-3">
                        <h3 class="text-xs font-semibold text-slate-900">Penyesuaian</h3>
                        @foreach ([
                            'brightness' => ['Kecerahan', -100, 100, ''],
                            'contrast' => ['Kontras', -100, 100, ''],
                            'saturation' => ['Saturasi', -100, 100, ''],
                            'exposure' => ['Exposure', -100, 100, ''],
                            'temperature' => ['Temperatur', -100, 100, ''],
                            'sharpness' => ['Ketajaman', 0, 100, ''],
                        ] as $key => [$label, $min, $max, $suffix])
                            <label class="block">
                                <span class="mb-1 flex justify-between text-[11px] text-slate-600">
                                    <span>{{ $label }}</span>
                                    <span data-edit-value="{{ $key }}">0{{ $suffix }}</span>
                                </span>
                                <input data-edit-control="{{ $key }}" data-suffix="{{ $suffix }}" type="range" min="{{ $min }}" max="{{ $max }}" value="{{ $key === 'sharpness' ? 0 : 0 }}" class="h-2 w-full cursor-pointer accent-amber-600">
                            </label>
                        @endforeach
                    </div>

                    <div class="space-y-3">
                        <h3 class="text-xs font-semibold text-slate-900">Crop & posisi</h3>
                        <label class="block">
                            <span class="mb-1 flex justify-between text-[11px] text-slate-600"><span>Zoom</span><span data-edit-value="zoom">1</span></span>
                            <div class="flex items-center gap-2">
                                <button type="button" data-photo-edit-zoom-out aria-label="Zoom out" class="h-9 w-10 rounded-lg border border-slate-200 text-lg text-slate-700">−</button>
                                <input data-edit-control="zoom" type="range" min="1" max="3" step="0.1" value="1" class="h-2 w-full accent-amber-600">
                                <button type="button" data-photo-edit-zoom-in aria-label="Zoom in" class="h-9 w-10 rounded-lg border border-slate-200 text-lg text-slate-700">+</button>
                            </div>
                        </label>
                        @foreach (['offset_x' => 'Posisi horizontal', 'offset_y' => 'Posisi vertikal'] as $key => $label)
                            <label class="block">
                                <span class="mb-1 flex justify-between text-[11px] text-slate-600"><span>{{ $label }}</span><span data-edit-value="{{ $key }}">0</span></span>
                                <input data-edit-control="{{ $key }}" type="range" min="-100" max="100" value="0" class="h-2 w-full accent-amber-600">
                            </label>
                        @endforeach
                        <div class="flex flex-wrap gap-2">
                            <button type="button" data-photo-edit-rotate class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700">Putar 90°</button>
                            <button type="button" data-photo-edit-flip aria-pressed="false" class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 aria-pressed:border-amber-500 aria-pressed:bg-amber-50">Flip horizontal</button>
                            <button type="button" data-photo-edit-reset-position class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700">Reset posisi</button>
                        </div>
                    </div>
                </section>
            </div>

            <footer class="sticky bottom-0 flex flex-col-reverse gap-3 border-t border-slate-100 bg-white/95 px-4 py-4 backdrop-blur sm:flex-row sm:items-center sm:justify-between sm:px-6">
                <p data-editor-status class="text-xs text-rose-700" role="status"></p>
                <div class="flex flex-col-reverse gap-2 sm:flex-row">
                    <button type="button" data-photo-edit-reset class="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Reset semua</button>
                    <button type="button" data-photo-edit-cancel class="min-h-11 rounded-xl border border-slate-200 px-5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="button" data-photo-edit-apply class="min-h-11 rounded-xl bg-[#17243f] px-5 text-sm font-semibold text-white hover:bg-[#24375d] disabled:opacity-50">Terapkan</button>
                </div>
            </footer>
        </div>
    </dialog>
@endsection
