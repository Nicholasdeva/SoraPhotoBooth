@extends('layouts.dashboard', ['activeNavigation' => 'templates'])

@php
    $editing = $template !== null;
    $overlay = $editing
        ? $template->assets->where('asset_type', 'overlay')->sortByDesc('id')->first()
        : null;
@endphp

@section('title', $editing ? 'Edit Template' : 'Tambah Template')
@section('page-heading', $editing ? 'Edit Template' : 'Tambah Template')

@section('content')
    <x-dashboard.flash />

    <div class="mb-6">
        <a href="{{ route($routePrefix.'.templates.index') }}" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-500 hover:text-slate-900">
            <span aria-hidden="true">&larr;</span> Kembali ke pustaka template
        </a>
        <p class="mt-5 text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Template library</p>
        <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">{{ $editing ? 'Edit template' : 'Tambah template PNG' }}</h2>
        <p class="mt-2 text-sm leading-6 text-slate-500">PNG disimpan secara privat di perangkat ini. File versi lama tetap tersedia untuk histori.</p>
    </div>

    <form
        method="POST"
        action="{{ $editing ? route($routePrefix.'.templates.update', $template) : route($routePrefix.'.templates.store') }}"
        enctype="multipart/form-data"
        class="grid gap-6 xl:grid-cols-[minmax(0,1.5fr)_minmax(280px,.8fr)]"
    >
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <section class="space-y-5 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-7">
            <div>
                <h3 class="text-sm font-semibold text-slate-900">Informasi template</h3>
                <p class="mt-1 text-xs text-slate-500">Nama dan kategori akan ikut tersimpan pada versi template berikutnya.</p>
            </div>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-700">Nama template <span class="text-rose-500">*</span></span>
                <input name="name" value="{{ old('name', $template?->name) }}" required maxlength="150" class="min-h-11 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                @error('name') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-700">Kategori <span class="text-rose-500">*</span></span>
                <select name="category_id" required class="min-h-11 w-full rounded-xl border border-slate-200 bg-white px-3.5 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    <option value="">Pilih kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $template?->category_id) === (string) $category->id)>
                            {{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}
                        </option>
                    @endforeach
                </select>
                @error('category_id') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
                @if ($categories->isEmpty())
                    <span class="mt-1 block text-xs text-amber-700">Buat kategori aktif sebelum menambahkan template.</span>
                @endif
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-700">Deskripsi</span>
                <textarea name="description" rows="4" maxlength="5000" class="w-full rounded-xl border border-slate-200 px-3.5 py-3 text-sm leading-6 outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">{{ old('description', $template?->description) }}</textarea>
                @error('description') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>

            <div class="grid gap-3 border-t border-slate-100 pt-5 sm:grid-cols-2">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $template?->is_active ?? true)) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-500">
                    <span>
                        <span class="block text-xs font-semibold text-slate-800">Template aktif</span>
                        <span class="mt-1 block text-[11px] leading-4 text-slate-500">Tersedia untuk dipilih saat operasional.</span>
                    </span>
                </label>
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4">
                    <input type="hidden" name="is_default" value="0">
                    <input type="checkbox" name="is_default" value="1" @checked((bool) old('is_default', $template?->is_default ?? false)) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-500">
                    <span>
                        <span class="block text-xs font-semibold text-slate-800">Jadikan default</span>
                        <span class="mt-1 block text-[11px] leading-4 text-slate-500">Hanya satu template aktif menjadi default.</span>
                    </span>
                </label>
            </div>
        </section>

        <aside class="space-y-5">
            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
                <h3 class="text-sm font-semibold text-slate-900">{{ $editing ? 'Ganti file PNG (opsional)' : 'File template PNG' }}</h3>
                <p class="mt-1 text-xs leading-5 text-slate-500">PNG valid, maksimal 10 MB, dimensi 100–6000 px. File lama tidak akan dihapus.</p>

                @if ($overlay && $editing)
                    <div class="template-preview-canvas mt-4 flex h-48 items-center justify-center overflow-hidden rounded-xl border border-slate-200 p-3">
                        <img src="{{ route($routePrefix.'.templates.preview', $template) }}" alt="PNG template saat ini" class="h-full max-w-full object-contain">
                    </div>
                @endif

                <label class="mt-4 flex min-h-36 cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 px-4 text-center transition hover:border-indigo-400 hover:bg-indigo-50/40">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white text-indigo-700 shadow-sm">
                        <x-dashboard.icon name="template" class="h-5 w-5" />
                    </span>
                    <span class="mt-3 text-xs font-semibold text-slate-700">Pilih file PNG</span>
                    <span data-file-name class="mt-1 max-w-full truncate text-[11px] text-slate-400">Hanya PNG · Maksimal 10 MB</span>
                    <input type="file" name="png" accept=".png,image/png" @required(! $editing) class="sr-only" data-png-input>
                </label>
                @error('png') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror

                @if ($editing && $template->versions->isNotEmpty())
                    <p class="mt-4 rounded-xl bg-slate-50 px-3 py-2.5 text-[11px] leading-5 text-slate-500">
                        Versi tersimpan: <span class="font-semibold text-slate-700">{{ $template->versions->count() }}</span>.
                        Pembaruan desain akan membuat versi baru.
                    </p>
                @endif
            </section>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <a href="{{ route($routePrefix.'.templates.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">Batal</a>
                <button type="submit" @disabled($categories->isEmpty()) class="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#17243f] px-5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#24375d] disabled:cursor-not-allowed disabled:opacity-50">
                    {{ $editing ? 'Simpan perubahan' : 'Simpan template' }}
                </button>
            </div>
        </aside>
    </form>
@endsection
