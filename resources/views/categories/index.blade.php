@extends('layouts.dashboard', ['activeNavigation' => 'categories'])

@section('title', 'Kategori Template')
@section('page-heading', 'Kategori')

@section('content')
    <x-dashboard.flash />

    <div class="mb-7 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Template library</p>
            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-[30px]">Kategori</h2>
            <p class="mt-2 text-sm leading-6 text-slate-500">Kelompokkan template agar mudah ditemukan oleh operator.</p>
        </div>
        <a href="{{ route($routePrefix.'.categories.create') }}" class="inline-flex min-h-11 items-center justify-center gap-2 self-start rounded-xl bg-[#17243f] px-4 text-sm font-semibold text-white hover:bg-[#24375d]">
            <span class="text-lg leading-none">+</span> Tambah kategori
        </a>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        @if ($categories->isEmpty())
            <div class="px-6 py-14 text-center">
                <h3 class="text-sm font-semibold text-slate-800">Belum ada kategori</h3>
                <p class="mt-1 text-xs text-slate-500">Tambahkan kategori untuk mengelompokkan template.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left">
                    <thead class="border-b border-slate-100 bg-slate-50/70">
                        <tr class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                            <th class="px-5 py-3.5">Nama kategori</th>
                            <th class="px-5 py-3.5">Slug</th>
                            <th class="px-5 py-3.5">Template</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($categories as $category)
                            <tr class="text-sm">
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-800">{{ $category->name }}</p>
                                    @if ($category->description)
                                        <p class="mt-1 max-w-xs truncate text-xs text-slate-400">{{ $category->description }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4 font-mono text-xs text-slate-500">{{ $category->slug }}</td>
                                <td class="px-5 py-4 text-xs text-slate-600">{{ number_format($category->templates_count) }}</td>
                                <td class="px-5 py-4">
                                    <span @class([
                                        'rounded-full px-2.5 py-1 text-[10px] font-semibold',
                                        'bg-emerald-50 text-emerald-700' => $category->is_active,
                                        'bg-slate-100 text-slate-500' => ! $category->is_active,
                                    ])>{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route($routePrefix.'.categories.edit', $category) }}" class="inline-flex min-h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-600 hover:bg-slate-50">Edit</a>
                                        @if ($category->templates_count === 0)
                                            <form method="POST" action="{{ route($routePrefix.'.categories.destroy', $category) }}" data-confirm="Hapus kategori {{ $category->name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="min-h-9 rounded-lg border border-rose-200 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                            </form>
                                        @else
                                            <button type="button" disabled title="Kategori masih digunakan template" class="min-h-9 cursor-not-allowed rounded-lg border border-slate-100 px-3 text-xs font-semibold text-slate-300">Hapus</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-5 py-4">{{ $categories->links('components.dashboard.pagination') }}</div>
        @endif
    </section>
@endsection
