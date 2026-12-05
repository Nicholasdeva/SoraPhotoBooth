@extends('layouts.dashboard', ['activeNavigation' => 'templates'])

@section('title', $template->name.' — Detail Template')
@section('page-heading', 'Detail Template')

@section('content')
    <x-dashboard.flash />

    @php
        $editUrl = $template->source_type === 'designer'
            ? route($routePrefix.'.templates.designer.edit', $template)
            : route($routePrefix.'.templates.edit', $template);
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route($routePrefix.'.templates.index') }}" class="inline-flex min-h-10 items-center gap-2 text-xs font-semibold text-slate-500 hover:text-slate-900">
            <span aria-hidden="true">&larr;</span> Kembali ke pustaka template
        </a>
        @if ($template->trashed())
            <form method="POST" action="{{ route($routePrefix.'.templates.restore', $template->getKey()) }}" data-confirm="Pulihkan template ini sebagai nonaktif?">
                @csrf
                @method('PATCH')
                <button type="submit" class="min-h-10 rounded-xl bg-emerald-700 px-4 text-xs font-semibold text-white hover:bg-emerald-800">Pulihkan template</button>
            </form>
        @else
            <a href="{{ $editUrl }}" class="inline-flex min-h-10 items-center rounded-xl bg-[#17243f] px-4 text-xs font-semibold text-white hover:bg-[#24375d]">Edit template</a>
        @endif
    </div>

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1.3fr)_minmax(300px,.8fr)]">
        <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
            <div class="template-preview-canvas flex min-h-[300px] max-h-[560px] items-center justify-center p-5 sm:p-8">
                @if ($currentPreviewUrl)
                    <img src="{{ $currentPreviewUrl }}" alt="Preview {{ $template->name }}" class="max-h-[500px] max-w-full object-contain drop-shadow-2xl">
                @else
                    <div class="text-center text-slate-400">
                        <x-dashboard.icon name="template" class="mx-auto h-10 w-10" />
                        <p class="mt-3 text-xs">Preview belum tersedia untuk template ini.</p>
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 px-5 py-4">
                <span class="rounded-full bg-slate-100 px-3 py-1 text-[10px] font-semibold text-slate-700">{{ $template->source_type === 'png' ? 'PNG Upload' : 'Strip Designer' }}</span>
                <span class="rounded-full bg-indigo-50 px-3 py-1 text-[10px] font-semibold text-indigo-700">{{ $template->category->name }}</span>
                @if ($template->is_default)
                    <span class="rounded-full bg-indigo-700 px-3 py-1 text-[10px] font-semibold text-white">Default</span>
                @endif
                @if ($template->trashed())
                    <span class="rounded-full bg-amber-100 px-3 py-1 text-[10px] font-semibold text-amber-800">Diarsipkan</span>
                @else
                    <span @class([
                        'rounded-full px-3 py-1 text-[10px] font-semibold',
                        'bg-emerald-50 text-emerald-700' => $template->is_active,
                        'bg-slate-100 text-slate-500' => ! $template->is_active,
                    ])>{{ $template->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                @endif
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
            <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-indigo-700">Template detail</p>
            <h2 class="mt-2 break-words text-xl font-semibold tracking-tight text-slate-950">{{ $template->name }}</h2>
            <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-500">{{ $template->description ?: 'Belum ada deskripsi.' }}</p>

            <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-slate-100 pt-5">
                <div>
                    <dt class="text-[10px] font-medium text-slate-400">Tipe</dt>
                    <dd class="mt-1 text-xs font-semibold text-slate-700">{{ $template->source_type === 'png' ? 'PNG Upload' : 'Strip Designer' }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-medium text-slate-400">Kategori</dt>
                    <dd class="mt-1 text-xs font-semibold text-slate-700">{{ $template->category->name }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-medium text-slate-400">Dibuat</dt>
                    <dd class="mt-1 text-xs font-semibold text-slate-700">{{ $template->created_at?->format('d M Y, H:i') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-medium text-slate-400">Terakhir diperbarui</dt>
                    <dd class="mt-1 text-xs font-semibold text-slate-700">{{ $template->updated_at?->format('d M Y, H:i') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-medium text-slate-400">Versi yang digunakan untuk sesi baru</dt>
                    <dd class="mt-1 text-xs font-semibold text-slate-700">
                        @if ($currentVersion)
                            v{{ $currentVersion->version_number }} · {{ $currentVersion->name_snapshot }}
                        @else
                            Belum ada versi
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-[10px] font-medium text-slate-400">Jumlah versi</dt>
                    <dd class="mt-1 text-xs font-semibold text-slate-700">{{ $template->versions->count() }}</dd>
                </div>
            </dl>

            @if (! $template->trashed())
                <div class="mt-6 flex flex-wrap gap-2 border-t border-slate-100 pt-5">
                    <form method="POST" action="{{ route($routePrefix.'.templates.status', $template) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_active" value="{{ $template->is_active ? '0' : '1' }}">
                        <button type="submit" class="min-h-9 rounded-lg border border-slate-200 px-3 text-[10px] font-semibold text-slate-700 hover:bg-slate-50">{{ $template->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                    </form>
                    @if ($template->is_active && ! $template->is_default)
                        <form method="POST" action="{{ route($routePrefix.'.templates.default', $template) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="min-h-9 rounded-lg border border-indigo-200 px-3 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-50">Jadikan default</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route($routePrefix.'.templates.destroy', $template) }}" data-confirm="Arsipkan template ini? Riwayat dan sesi lama tetap disimpan.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="min-h-9 rounded-lg border border-amber-200 px-3 text-[10px] font-semibold text-amber-800 hover:bg-amber-50">Arsipkan</button>
                    </form>
                </div>
            @endif
        </section>
    </div>

    <section class="mt-7 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-indigo-700">Riwayat immutable</p>
                <h2 class="mt-1 text-base font-semibold text-slate-900">Riwayat versi</h2>
                <p class="mt-1 text-xs text-slate-500">Memulihkan versi lama membuat versi baru dan tidak mengubah snapshot historis.</p>
            </div>
            <span class="text-xs text-slate-400">{{ $template->versions->count() }} versi tersimpan</span>
        </div>

        @if ($template->versions->isEmpty())
            <p class="rounded-xl bg-slate-50 px-4 py-8 text-center text-xs text-slate-500">Belum ada riwayat versi untuk template ini.</p>
        @else
            <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                @foreach ($template->versions as $version)
                    @php($overlay = $version->design_json['overlay'] ?? null)
                    <article class="overflow-hidden rounded-xl border {{ $version->id === $currentVersion?->id ? 'border-indigo-300 ring-2 ring-indigo-50' : 'border-slate-200' }}">
                        <div class="template-preview-canvas flex h-48 items-center justify-center overflow-hidden p-4">
                            @if (is_array($overlay) && isset($overlay['path']))
                                <img src="{{ route($routePrefix.'.templates.versions.preview', [$template, $version]) }}" alt="Preview versi {{ $version->version_number }}" loading="lazy" class="h-full max-w-full object-contain drop-shadow-xl">
                            @else
                                <span class="text-xs text-slate-400">Preview versi tidak tersedia</span>
                            @endif
                        </div>
                        <div class="p-4">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-semibold text-slate-900">v{{ $version->version_number }} · {{ $version->name_snapshot }}</h3>
                                    <p class="mt-1 text-[10px] text-slate-500">{{ $version->category_name_snapshot }} · {{ $version->source_type_snapshot === 'png' ? 'PNG Upload' : 'Strip Designer' }}</p>
                                </div>
                                @if ($version->id === $currentVersion?->id)
                                    <span class="shrink-0 rounded-full bg-indigo-100 px-2.5 py-1 text-[9px] font-semibold text-indigo-700">Versi terkini</span>
                                @endif
                            </div>
                            <p class="mt-3 text-[10px] text-slate-400">
                                {{ $version->created_at?->format('d M Y, H:i') ?? '—' }} ·
                                {{ $version->photoboothSessions->count() }} sesi menggunakan versi ini
                            </p>
                            @if (! $template->trashed() && $version->id !== $currentVersion?->id)
                                <form method="POST" action="{{ route($routePrefix.'.templates.versions.restore', [$template, $version]) }}" class="mt-3" data-confirm="Pulihkan snapshot v{{ $version->version_number }} sebagai versi baru?">
                                    @csrf
                                    <button type="submit" class="min-h-9 w-full rounded-lg border border-indigo-200 px-3 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-50">Pulihkan versi ini</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endsection
