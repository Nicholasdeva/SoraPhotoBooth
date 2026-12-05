@extends('layouts.dashboard', ['activeNavigation' => 'templates'])

@section('title', $template ? 'Strip Designer — '.$template->name : 'Strip Designer Baru')
@section('page-heading', 'Strip Designer')

@section('content')
    <div
        data-strip-designer
        data-save-url="{{ $template ? route($routePrefix.'.templates.designer.update', $template) : route($routePrefix.'.templates.designer.store') }}"
        data-save-method="{{ $template ? 'POST' : 'POST' }}"
        data-library-url="{{ route($routePrefix.'.templates.index') }}"
        data-is-new="{{ $template ? 'false' : 'true' }}"
        data-csrf-token="{{ csrf_token() }}"
        class="strip-designer-shell -mx-4 -my-7 flex min-h-[calc(100vh-76px)] flex-col bg-slate-100 sm:-mx-7 sm:-my-9 lg:-mx-10"
    >
        <script type="application/json" data-initial-design>@json($initialDesign)</script>

        <header class="strip-designer-topbar z-10 flex flex-wrap items-center gap-2 border-b border-slate-200 bg-white px-3 py-3 shadow-sm sm:px-5">
            <a href="{{ route($routePrefix.'.templates.index') }}" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 text-lg text-slate-600 transition hover:bg-slate-50" aria-label="Kembali ke pustaka template">&larr;</a>
            <div class="min-w-[150px] flex-1 sm:max-w-xs">
                <label for="designer-name" class="sr-only">Nama template</label>
                <input id="designer-name" data-template-name value="{{ $initialDesign['name'] }}" maxlength="150" placeholder="Nama template" class="min-h-10 w-full rounded-lg border border-transparent px-2 text-sm font-semibold text-slate-800 outline-none hover:border-slate-200 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                @if ($template)
                    <p class="px-2 text-[10px] text-slate-400">Versi {{ $template->versions->first()?->version_number ?? 0 }}</p>
                @else
                    <p class="px-2 text-[10px] text-slate-400">Desain baru · simpan untuk masuk ke pustaka</p>
                @endif
            </div>
            <div class="flex items-center gap-1 border-l border-slate-200 pl-2">
                <button type="button" data-undo disabled class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-30" aria-label="Undo" title="Undo">↶</button>
                <button type="button" data-redo disabled class="flex h-10 w-10 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 disabled:opacity-30" aria-label="Redo" title="Redo">↷</button>
            </div>
            <div class="ml-auto flex items-center gap-2">
                <button type="button" data-preview-design class="min-h-10 rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 sm:px-4">Preview</button>
                <button type="button" data-save-design class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#17243f] px-4 text-xs font-semibold text-white transition hover:bg-[#24375d] disabled:cursor-wait disabled:opacity-60">
                    <span data-save-spinner hidden class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-white/40 border-t-white"></span>
                    <span data-save-label>Simpan</span>
                </button>
            </div>
        </header>

        <div class="grid flex-1 grid-cols-1 items-stretch lg:grid-cols-[210px_minmax(0,1fr)] xl:grid-cols-[220px_minmax(0,1fr)_290px]">
            <aside class="strip-designer-sidebar border-b border-slate-200 bg-white lg:border-b-0 lg:border-r">
                <section class="p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-xs font-semibold text-slate-800">Elemen</h2>
                            <p class="mt-1 text-[10px] text-slate-400">Klik atau seret ke canvas</p>
                        </div>
                        <span class="rounded-md bg-slate-100 px-2 py-1 text-[9px] font-medium text-slate-500">TOOLS</span>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <button type="button" draggable="true" data-add-element="photo_slot" class="designer-tool">
                            <span class="designer-tool-icon">▣</span><span>Photo slot</span>
                        </button>
                        <button type="button" draggable="true" data-add-element="text" class="designer-tool">
                            <span class="designer-tool-icon font-serif">T</span><span>Teks</span>
                        </button>
                        <button type="button" draggable="true" data-add-element="shape" class="designer-tool">
                            <span class="designer-tool-icon">◯</span><span>Shape</span>
                        </button>
                        <button type="button" draggable="true" data-add-element="frame" class="designer-tool">
                            <span class="designer-tool-icon">▢</span><span>Frame</span>
                        </button>
                        <button type="button" data-upload-image class="designer-tool col-span-2">
                            <span class="designer-tool-icon">＋</span><span>Logo / gambar dekorasi</span>
                        </button>
                        <input type="file" data-image-input accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" class="hidden">
                    </div>
                    <div class="mt-4 rounded-xl border border-indigo-100 bg-indigo-50/60 p-3">
                        <p class="text-[10px] font-semibold text-indigo-900">Slot berurutan</p>
                        <p class="mt-1 text-[10px] leading-4 text-indigo-800/70">Buat beberapa slot portrait dengan jarak seragam.</p>
                        <div class="mt-2 flex gap-2">
                            <label class="sr-only" for="slot-count">Jumlah slot</label>
                            <input id="slot-count" data-slot-count type="number" min="1" max="12" value="4" class="min-h-9 w-16 rounded-lg border border-indigo-100 px-2 text-xs">
                            <label class="sr-only" for="slot-gap">Jarak slot</label>
                            <input id="slot-gap" data-slot-gap type="number" min="0" max="300" value="18" class="min-h-9 w-16 rounded-lg border border-indigo-100 px-2 text-xs" title="Jarak antar-slot">
                            <button type="button" data-generate-slots class="min-h-9 flex-1 rounded-lg bg-indigo-700 px-2 text-[10px] font-semibold text-white hover:bg-indigo-800">Buat</button>
                        </div>
                    </div>
                </section>

                <section class="border-t border-slate-100 p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-semibold text-slate-800">Layer</h2>
                        <span data-layer-count class="text-[10px] text-slate-400">0</span>
                    </div>
                    <div data-layer-list class="mt-3 max-h-72 space-y-1 overflow-y-auto"></div>
                    <p data-empty-layers class="mt-3 rounded-lg bg-slate-50 px-3 py-4 text-center text-[10px] text-slate-400">Belum ada elemen</p>
                </section>
            </aside>

            <section class="flex min-h-[65vh] min-w-0 flex-col bg-[#e9edf3]" aria-label="Area canvas">
                <div class="flex min-h-12 flex-wrap items-center justify-between gap-2 border-b border-slate-200/80 bg-white/80 px-3 py-2 sm:px-5">
                    <p data-canvas-dimensions class="text-[10px] font-medium text-slate-500">600 × 1800 px</p>
                    <div class="flex items-center gap-1">
                        <button type="button" data-zoom-out class="flex h-8 w-8 items-center justify-center rounded-md text-slate-600 hover:bg-slate-200" aria-label="Zoom out">−</button>
                        <span data-zoom-label class="w-12 text-center text-[10px] font-medium text-slate-600">40%</span>
                        <button type="button" data-zoom-in class="flex h-8 w-8 items-center justify-center rounded-md text-slate-600 hover:bg-slate-200" aria-label="Zoom in">+</button>
                        <button type="button" data-fit-canvas class="ml-1 min-h-8 rounded-md border border-slate-200 px-2.5 text-[10px] font-medium text-slate-600 hover:bg-slate-50">Fit</button>
                    </div>
                </div>
                <div data-canvas-viewport class="strip-designer-viewport flex flex-1 items-start justify-center overflow-auto p-5 sm:items-center sm:p-8">
                    <div data-canvas-wrap class="strip-designer-canvas-wrap relative shrink-0 shadow-[0_14px_45px_-22px_rgba(15,23,42,.55)]">
                        <canvas data-editor-canvas aria-label="Canvas editor photostrip"></canvas>
                    </div>
                </div>
                <div class="flex min-h-10 items-center justify-between border-t border-slate-200/80 bg-white/80 px-3 text-[10px] text-slate-500 sm:px-5">
                    <span data-selection-hint>Pilih atau seret elemen pada canvas.</span>
                    <span>Drag · Resize · Rotate</span>
                </div>
            </section>

            <aside class="strip-designer-properties border-t border-slate-200 bg-white xl:border-l xl:border-t-0">
                <section class="border-b border-slate-100 p-4">
                    <h2 class="text-xs font-semibold text-slate-800">Informasi template</h2>
                    <label class="mt-3 block">
                        <span class="mb-1.5 block text-[10px] font-medium text-slate-500">Kategori</span>
                        <select data-category-id class="min-h-10 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 focus:border-indigo-400 focus:outline-none focus:ring-4 focus:ring-indigo-100">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) $category->id === (string) ($initialDesign['category_id'] ?? ''))>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($categories->isEmpty())
                        <p class="mt-2 text-[10px] leading-4 text-amber-700">Buat kategori aktif di Template Manager sebelum menyimpan.</p>
                    @endif
                    <label class="mt-3 block">
                        <span class="mb-1.5 block text-[10px] font-medium text-slate-500">Deskripsi</span>
                        <textarea data-template-description rows="2" maxlength="5000" class="w-full rounded-lg border border-slate-200 px-2.5 py-2 text-xs text-slate-700 focus:border-indigo-400 focus:outline-none focus:ring-4 focus:ring-indigo-100">{{ $initialDesign['description'] }}</textarea>
                    </label>
                </section>

                <section class="border-b border-slate-100 p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-semibold text-slate-800">Canvas</h2>
                        <span class="rounded-md bg-slate-100 px-2 py-1 text-[9px] font-medium text-slate-500">SETTINGS</span>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="mb-1 block text-[10px] text-slate-500">Width (px)</span>
                            <input data-canvas-width type="number" min="100" max="6000" value="{{ $initialDesign['canvas']['width'] }}" class="designer-input">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-[10px] text-slate-500">Height (px)</span>
                            <input data-canvas-height type="number" min="100" max="6000" value="{{ $initialDesign['canvas']['height'] }}" class="designer-input">
                        </label>
                    </div>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <button type="button" data-orientation="portrait" class="min-h-9 rounded-lg border border-slate-200 text-[10px] font-medium text-slate-600 hover:bg-slate-50">Portrait</button>
                        <button type="button" data-orientation="landscape" class="min-h-9 rounded-lg border border-slate-200 text-[10px] font-medium text-slate-600 hover:bg-slate-50">Landscape</button>
                    </div>
                    <label class="mt-3 block">
                        <span class="mb-1 block text-[10px] text-slate-500">Background color</span>
                        <span class="flex min-h-10 items-center gap-2 rounded-lg border border-slate-200 px-2.5">
                            <input data-background-color type="color" value="{{ $initialDesign['canvas']['background_color'] }}" class="h-6 w-8 cursor-pointer border-0 bg-transparent p-0">
                            <span data-background-color-value class="text-xs text-slate-600">{{ $initialDesign['canvas']['background_color'] }}</span>
                        </span>
                    </label>
                    <label class="mt-3 block">
                        <span class="mb-1 block text-[10px] text-slate-500">Canvas resolution</span>
                        <select data-canvas-resolution class="designer-input">
                            @foreach ([72, 150, 300] as $resolution)
                                <option value="{{ $resolution }}" @selected($resolution === (int) $initialDesign['canvas']['resolution'])>{{ $resolution }} DPI</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="mt-3 block">
                        <span class="mb-1 block text-[10px] text-slate-500">Background image</span>
                        <span class="flex items-center gap-2">
                            <button type="button" data-background-upload class="min-h-9 flex-1 rounded-lg border border-slate-200 px-2 text-[10px] font-medium text-slate-600 hover:bg-slate-50">Pilih gambar lokal</button>
                            <button type="button" data-background-clear class="min-h-9 rounded-lg px-2 text-[10px] text-rose-600 hover:bg-rose-50">Hapus</button>
                        </span>
                        <input type="file" data-background-input accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp" class="hidden">
                        <span data-background-label class="mt-1 block truncate text-[9px] text-slate-400">Gambar PNG, JPEG, atau WebP · maks. 10 MB</span>
                    </label>
                </section>

                <section class="p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xs font-semibold text-slate-800">Properti elemen</h2>
                        <button type="button" data-duplicate-element disabled class="rounded-md px-2 py-1 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-50 disabled:opacity-30">Duplikasi</button>
                    </div>
                    <p data-no-selection class="mt-3 rounded-lg bg-slate-50 px-3 py-4 text-center text-[10px] text-slate-400">Pilih elemen untuk mengatur properti.</p>
                    <div data-properties hidden class="mt-3 space-y-3">
                        <div data-common-properties class="grid grid-cols-2 gap-2">
                            <label><span class="designer-field-label">X</span><input data-property="x" type="number" class="designer-input"></label>
                            <label><span class="designer-field-label">Y</span><input data-property="y" type="number" class="designer-input"></label>
                            <label><span class="designer-field-label">Lebar</span><input data-property="width" type="number" min="1" class="designer-input"></label>
                            <label><span class="designer-field-label">Tinggi</span><input data-property="height" type="number" min="1" class="designer-input"></label>
                            <label class="col-span-2"><span class="designer-field-label">Rotasi (°)</span><input data-property="rotation" type="number" min="-360" max="360" class="designer-input"></label>
                        </div>
                        <div data-text-properties hidden class="space-y-2 border-t border-slate-100 pt-3">
                            <label class="block"><span class="designer-field-label">Isi teks</span><textarea data-property="text" rows="2" maxlength="1200" class="designer-input"></textarea></label>
                            <div class="grid grid-cols-2 gap-2">
                                <label><span class="designer-field-label">Font family</span><select data-property="font_family" class="designer-input">
                                    <option>Arial</option><option>Georgia</option><option>Times New Roman</option><option>Verdana</option><option>Trebuchet MS</option><option>Courier New</option>
                                </select></label>
                                <label><span class="designer-field-label">Font size</span><input data-property="font_size" type="number" min="6" max="300" class="designer-input"></label>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <label><span class="designer-field-label">Warna teks</span><input data-property="fill_color" type="color" class="designer-input h-10 p-1"></label>
                                <label><span class="designer-field-label">Alignment</span><select data-property="align" class="designer-input"><option value="left">Kiri</option><option value="center">Tengah</option><option value="right">Kanan</option></select></label>
                            </div>
                            <div class="flex gap-2">
                                <label class="flex min-h-9 flex-1 items-center gap-2 rounded-lg border border-slate-200 px-2 text-[10px] text-slate-600"><input data-property="bold" type="checkbox" class="rounded border-slate-300 text-indigo-700"> Bold</label>
                                <label class="flex min-h-9 flex-1 items-center gap-2 rounded-lg border border-slate-200 px-2 text-[10px] text-slate-600"><input data-property="italic" type="checkbox" class="rounded border-slate-300 text-indigo-700"> Italic</label>
                            </div>
                        </div>
                        <div data-shape-properties hidden class="grid grid-cols-2 gap-2 border-t border-slate-100 pt-3">
                            <label><span class="designer-field-label">Fill</span><input data-property="fill_color" type="color" class="designer-input h-10 p-1"></label>
                            <label><span class="designer-field-label">Bentuk</span><select data-property="shape" class="designer-input"><option value="rectangle">Kotak</option><option value="ellipse">Oval</option><option value="line">Garis</option></select></label>
                        </div>
                        <div data-frame-properties hidden class="grid grid-cols-2 gap-2 border-t border-slate-100 pt-3">
                            <label><span class="designer-field-label">Border</span><input data-property="stroke_color" type="color" class="designer-input h-10 p-1"></label>
                            <label><span class="designer-field-label">Ketebalan</span><input data-property="stroke_width" type="number" min="0" max="100" class="designer-input"></label>
                            <label class="col-span-2"><span class="designer-field-label">Radius</span><input data-property="radius" type="number" min="0" class="designer-input"></label>
                        </div>
                        <div class="flex items-center justify-between border-t border-slate-100 pt-3">
                            <button type="button" data-delete-element class="min-h-9 rounded-lg px-2.5 text-[10px] font-semibold text-rose-600 hover:bg-rose-50">Hapus elemen</button>
                            <div class="flex gap-1">
                                <button type="button" data-layer-move="down" class="h-9 rounded-lg border border-slate-200 px-2 text-[10px] text-slate-600 hover:bg-slate-50" title="Kirim ke belakang">↓ Layer</button>
                                <button type="button" data-layer-move="up" class="h-9 rounded-lg border border-slate-200 px-2 text-[10px] text-slate-600 hover:bg-slate-50" title="Bawa ke depan">↑ Layer</button>
                            </div>
                        </div>
                    </div>
                </section>
            </aside>
        </div>

        <p data-designer-error hidden class="fixed bottom-4 left-1/2 z-50 max-w-[min(90vw,600px)] -translate-x-1/2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700 shadow-xl" role="alert"></p>

        <dialog data-designer-preview class="m-auto max-h-[92vh] w-[min(94vw,900px)] max-w-none rounded-2xl border border-white/10 bg-[#0b1324] p-0 text-white shadow-2xl backdrop:bg-slate-950/70">
            <div class="flex items-center justify-between border-b border-white/10 px-4 py-3">
                <div><h2 class="text-sm font-semibold">Preview hasil template</h2><p class="mt-1 text-[10px] text-slate-400">Slot foto transparan, siap dipakai di Photobooth.</p></div>
                <button type="button" data-preview-close class="h-9 rounded-lg px-3 text-xs text-slate-300 hover:bg-white/10">Tutup</button>
            </div>
            <div class="template-preview-canvas flex max-h-[80vh] min-h-60 items-center justify-center overflow-auto p-5">
                <canvas data-preview-canvas class="max-h-[74vh] max-w-full object-contain shadow-2xl"></canvas>
            </div>
        </dialog>
    </div>
@endsection
