@extends('layouts.dashboard', ['activeNavigation' => 'categories'])

@section('title', $category ? 'Edit Kategori' : 'Tambah Kategori')
@section('page-heading', 'Kategori')

@section('content')
    <x-dashboard.flash />

    <div class="mb-6">
        <a href="{{ route($routePrefix.'.categories.index') }}" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-500 hover:text-slate-900">
            <span aria-hidden="true">&larr;</span> Kembali ke kategori
        </a>
        <p class="mt-5 text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Template library</p>
        <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">{{ $category ? 'Edit kategori' : 'Tambah kategori' }}</h2>
    </div>

    <form method="POST" action="{{ $category ? route($routePrefix.'.categories.update', $category) : route($routePrefix.'.categories.store') }}" class="max-w-2xl rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-7">
        @csrf
        @if ($category)
            @method('PUT')
        @endif

        <div class="space-y-5">
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-700">Nama kategori <span class="text-rose-500">*</span></span>
                <input name="name" value="{{ old('name', $category?->name) }}" required maxlength="100" placeholder="Contoh: Wedding" class="min-h-11 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                @error('name') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>

            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-700">Deskripsi</span>
                <textarea name="description" rows="3" maxlength="2000" class="w-full rounded-xl border border-slate-200 px-3.5 py-3 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">{{ old('description', $category?->description) }}</textarea>
                @error('description') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1.5 block text-xs font-medium text-slate-700">Urutan</span>
                    <input type="number" name="sort_order" min="0" max="65535" value="{{ old('sort_order', $category?->sort_order ?? 0) }}" required class="min-h-11 w-full rounded-xl border border-slate-200 px-3.5 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    @error('sort_order') <span class="mt-1 block text-xs text-rose-600">{{ $message }}</span> @enderror
                </label>
                <div class="flex items-end">
                    <label class="flex min-h-11 w-full cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3.5">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $category?->is_active ?? true)) class="h-4 w-4 rounded border-slate-300 text-indigo-700 focus:ring-indigo-500">
                        <span class="text-xs font-medium text-slate-700">Kategori aktif</span>
                    </label>
                </div>
            </div>
            @error('is_active') <span class="block text-xs text-rose-600">{{ $message }}</span> @enderror

            @if ($category)
                <div class="rounded-xl bg-slate-50 px-4 py-3 text-xs text-slate-500">
                    Slug dibuat otomatis:
                    <code class="ml-1 rounded bg-white px-2 py-1 font-mono text-slate-700">{{ $category->slug }}</code>
                </div>
            @else
                <p class="rounded-xl bg-slate-50 px-4 py-3 text-xs leading-5 text-slate-500">Slug akan dibuat otomatis dari nama dan dijaga agar tetap unik.</p>
            @endif
        </div>

        <div class="mt-7 flex flex-col-reverse gap-2 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
            <a href="{{ route($routePrefix.'.categories.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-600 hover:bg-slate-50">Batal</a>
            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#17243f] px-5 text-sm font-semibold text-white hover:bg-[#24375d]">Simpan kategori</button>
        </div>
    </form>
@endsection
