@extends('layouts.dashboard', ['activeNavigation' => 'templates'])

@section('title', 'Pustaka Template')
@section('page-heading', 'Pustaka Template')

@section('content')
    <x-dashboard.flash />

    <div class="mb-7 flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Template library</p>
            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-[30px]">Pustaka Template</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Kelola desain photostrip PNG dan template yang tersedia di Sora Photobooth.</p>
        </div>
        <div class="flex flex-col gap-2 self-start sm:flex-row">
            <a href="{{ route($routePrefix.'.templates.designer.create') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#17243f] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#24375d]">
                <span class="text-lg leading-none">+</span>
                Buat dengan Designer
            </a>
            <a href="{{ route($routePrefix.'.templates.create') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                Upload PNG
            </a>
        </div>
    </div>

    <section class="mb-6 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:p-5" aria-label="Filter template">
        <form method="GET" action="{{ route($routePrefix.'.templates.index') }}" class="grid gap-3 md:grid-cols-2 2xl:grid-cols-[minmax(220px,1.4fr)_minmax(160px,1fr)_minmax(140px,.8fr)_minmax(140px,.8fr)_minmax(150px,.8fr)_minmax(120px,.65fr)_auto]">
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-600">Cari template</span>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama atau deskripsi" class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-600">Kategori</span>
                <select name="category_id" class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category->id)>
                            {{ $category->name }}{{ $category->is_active ? '' : ' (nonaktif)' }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-600">Status</span>
                <select name="status" class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    <option value="">Semua status</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Aktif</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Nonaktif</option>
                    <option value="archived" @selected(($filters['status'] ?? '') === 'archived')>Diarsipkan</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-600">Tipe</span>
                <select name="type" class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    <option value="">Semua tipe</option>
                    <option value="png" @selected(($filters['type'] ?? '') === 'png')>PNG</option>
                    <option value="designer" @selected(($filters['type'] ?? '') === 'designer')>Strip Designer</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-600">Urutkan</span>
                <select name="sort" class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    <option value="updated_at" @selected(($filters['sort'] ?? 'updated_at') === 'updated_at')>Terakhir diperbarui</option>
                    <option value="created_at" @selected(($filters['sort'] ?? '') === 'created_at')>Tanggal dibuat</option>
                    <option value="name" @selected(($filters['sort'] ?? '') === 'name')>Nama</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1.5 block text-xs font-medium text-slate-600">Arah</span>
                <select name="direction" class="min-h-10 w-full rounded-xl border border-slate-200 bg-white px-3 text-sm text-slate-700 outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100">
                    <option value="desc" @selected(($filters['direction'] ?? 'desc') === 'desc')>Terbaru / Z–A</option>
                    <option value="asc" @selected(($filters['direction'] ?? '') === 'asc')>Terlama / A–Z</option>
                </select>
            </label>
            <div class="flex items-end gap-2">
                <button type="submit" class="min-h-10 flex-1 rounded-xl bg-slate-900 px-4 text-sm font-semibold text-white transition hover:bg-slate-700">Terapkan</button>
                <a href="{{ route($routePrefix.'.templates.index') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-3 text-sm font-medium text-slate-600 hover:bg-slate-50">Reset</a>
            </div>
        </form>
    </section>

    <div class="mb-4 flex items-center justify-between">
        <p class="text-xs text-slate-500"><span class="font-semibold text-slate-700">{{ number_format($templates->total()) }}</span> template ditemukan</p>
        @if ($templates->total() > 0)
            <p class="hidden text-xs text-slate-400 sm:block">Menampilkan {{ $templates->firstItem() }}–{{ $templates->lastItem() }} dari {{ $templates->total() }}</p>
        @endif
    </div>

    @if ($templates->isEmpty())
        <section class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-16 text-center">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                <x-dashboard.icon name="template" class="h-6 w-6" />
            </span>
            <h3 class="mt-4 text-sm font-semibold text-slate-800">Belum ada template yang cocok</h3>
            <p class="mt-1 text-xs text-slate-500">Ubah filter pencarian, upload PNG, atau buat desain baru.</p>
            <a href="{{ route($routePrefix.'.templates.create') }}" class="mt-5 inline-flex min-h-10 items-center rounded-xl bg-[#17243f] px-4 text-xs font-semibold text-white hover:bg-[#24375d]">Tambah template</a>
        </section>
    @else
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Daftar template">
            @foreach ($templates as $template)
                <article class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)]">
                    <div class="template-preview-canvas relative flex h-56 items-center justify-center overflow-hidden p-4 sm:h-64">
                        @if ($template->preview_url)
                            <button
                                type="button"
                                class="group relative flex h-full w-full items-center justify-center"
                                data-preview-open
                                data-preview-url="{{ $template->preview_url }}"
                                data-preview-title="{{ $template->name }}"
                                aria-label="Pratinjau {{ $template->name }}"
                            >
                                <img src="{{ $template->preview_url }}" alt="Pratinjau {{ $template->name }}" loading="lazy" class="h-full max-w-full object-contain drop-shadow-xl transition duration-200 group-hover:scale-[1.03]">
                                <span class="absolute bottom-1 rounded-full bg-slate-950/75 px-3 py-1.5 text-[10px] font-medium text-white opacity-0 transition group-hover:opacity-100">Lihat pratinjau</span>
                            </button>
                        @else
                            <div class="flex flex-col items-center text-center text-slate-400">
                                <x-dashboard.icon name="template" class="h-8 w-8" />
                                <span class="mt-2 text-xs">Pratinjau belum tersedia</span>
                            </div>
                        @endif
                        <div class="absolute left-3 top-3 flex flex-wrap gap-1.5">
                            <span class="rounded-full bg-white/90 px-2.5 py-1 text-[10px] font-semibold text-slate-600 shadow-sm">{{ $template->source_type === 'png' ? 'PNG' : 'Strip Designer' }}</span>
                            @if ($template->is_default)
                                <span class="rounded-full bg-indigo-700 px-2.5 py-1 text-[10px] font-semibold text-white shadow-sm">Default</span>
                            @endif
                            @if ($template->trashed())
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-[10px] font-semibold text-amber-800 shadow-sm">Diarsipkan</span>
                            @endif
                        </div>
                    </div>

                    <div class="p-4 sm:p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-semibold text-slate-900">{{ $template->name }}</h3>
                                <p class="mt-1 truncate text-xs text-slate-500">{{ $template->category->name }}</p>
                            </div>
                            <span @class([
                                'shrink-0 rounded-full px-2.5 py-1 text-[10px] font-semibold',
                                'bg-emerald-50 text-emerald-700' => $template->is_active,
                                'bg-slate-100 text-slate-500' => ! $template->is_active,
                            ])>{{ $template->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </div>
                        @if ($template->description)
                            <p class="mt-3 line-clamp-2 min-h-9 text-xs leading-5 text-slate-500">{{ $template->description }}</p>
                        @else
                            <p class="mt-3 min-h-9 text-xs leading-5 text-slate-400">Belum ada deskripsi.</p>
                        @endif
                        <p class="mt-3 text-[10px] leading-4 text-slate-400">
                            Dibuat {{ $template->created_at?->format('d M Y') ?? '—' }} ·
                            Diperbarui {{ $template->updated_at?->format('d M Y') ?? '—' }}
                        </p>

                        <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
                            <a href="{{ route($routePrefix.'.templates.show', $template) }}" class="inline-flex min-h-9 items-center rounded-lg border border-slate-200 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50">Detail</a>

                            @if ($template->trashed())
                                <form method="POST" action="{{ route($routePrefix.'.templates.restore', $template->getKey()) }}" data-confirm="Pulihkan template ini? Template akan dipulihkan sebagai nonaktif dan tidak tersedia untuk sesi baru sampai diaktifkan.">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="min-h-9 rounded-lg bg-emerald-700 px-3 text-xs font-semibold text-white hover:bg-emerald-800">Pulihkan</button>
                                </form>
                            @else
                                <a href="{{ $template->source_type === 'designer' ? route($routePrefix.'.templates.designer.edit', $template) : route($routePrefix.'.templates.edit', $template) }}" class="inline-flex min-h-9 items-center rounded-lg bg-slate-900 px-3 text-xs font-semibold text-white hover:bg-slate-700">Edit</a>
                                <form method="POST" action="{{ route($routePrefix.'.templates.status', $template) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $template->is_active ? '0' : '1' }}">
                                    <button type="submit" class="min-h-9 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50">
                                        {{ $template->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                                @if ($template->is_active && ! $template->is_default)
                                    <form method="POST" action="{{ route($routePrefix.'.templates.default', $template) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="min-h-9 rounded-lg border border-indigo-200 px-3 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Jadikan default</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route($routePrefix.'.templates.duplicate', $template) }}">
                                    @csrf
                                    <button type="submit" class="min-h-9 rounded-lg border border-slate-200 px-3 text-xs font-medium text-slate-600 hover:bg-slate-50">Duplikasi</button>
                                </form>
                                <form method="POST" action="{{ route($routePrefix.'.templates.destroy', $template) }}" data-confirm="Arsipkan template ini? File, versi, dan sesi historis tetap tersimpan.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-h-9 rounded-lg border border-amber-200 px-3 text-xs font-medium text-amber-800 hover:bg-amber-50">Arsipkan</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        <div class="mt-6">{{ $templates->links('components.dashboard.pagination') }}</div>
    @endif

    <dialog data-template-preview class="m-auto w-[min(92vw,720px)] max-w-none rounded-2xl border border-white/10 bg-[#0b1324] p-0 text-white shadow-2xl backdrop:bg-slate-950/70">
        <div class="flex items-center justify-between gap-4 border-b border-white/10 px-4 py-3 sm:px-5">
            <h2 data-preview-heading class="truncate text-sm font-semibold">Pratinjau template</h2>
            <button type="button" data-preview-close class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-300 hover:bg-white/10 hover:text-white" aria-label="Tutup pratinjau">
                <span class="text-xl leading-none">&times;</span>
            </button>
        </div>
        <div class="template-preview-canvas flex max-h-[78vh] min-h-64 items-center justify-center p-5 sm:p-8">
            <img data-preview-image alt="" class="max-h-[68vh] max-w-full object-contain drop-shadow-2xl">
        </div>
    </dialog>
@endsection
