@extends('layouts.dashboard', ['activeNavigation' => 'dashboard'])

@section('title', 'Dashboard Admin')
@section('page-heading', 'Dashboard')

@section('content')
    <div class="mb-8 flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Ruang kendali</p>
            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-[30px]">Selamat datang, {{ auth()->user()->name }}</h2>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Ringkasan operasional Sora Photobooth dan aktivitas terbaru.</p>
        </div>
        <div class="flex items-center gap-2 self-start rounded-full border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-600 shadow-sm sm:self-auto">
            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
            Sistem lokal aktif
        </div>
    </div>

    <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan aplikasi">
        @php
            $cards = [
                ['label' => 'Total sesi', 'value' => $stats['sessions'], 'icon' => 'camera', 'note' => 'Seluruh riwayat sesi'],
                ['label' => 'Total template', 'value' => $stats['templates'], 'icon' => 'template', 'note' => 'Template tersimpan'],
                ['label' => 'Total kategori', 'value' => $stats['categories'], 'icon' => 'category', 'note' => 'Kategori tersedia'],
                ['label' => 'Total staff', 'value' => $stats['staff'], 'icon' => 'users', 'note' => 'Akun dengan role Staff'],
            ];
        @endphp
        @foreach ($cards as $card)
            <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)] sm:p-6">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-[13px] font-medium text-slate-500">{{ $card['label'] }}</p>
                        <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-950">{{ number_format($card['value']) }}</p>
                    </div>
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#eef0f7] text-[#364361]">
                        <x-dashboard.icon :name="$card['icon']" class="h-5 w-5" />
                    </span>
                </div>
                <p class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-400">{{ $card['note'] }}</p>
            </article>
        @endforeach
    </section>

    <section class="mt-7 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h3 class="text-base font-semibold text-slate-900">Aktivitas terbaru</h3>
                <p class="mt-1 text-xs text-slate-400">Sesi photobooth yang tercatat di perangkat ini</p>
            </div>
            <a href="{{ route('admin.sessions.index') }}" class="inline-flex items-center gap-2 self-start text-xs font-semibold text-indigo-700 hover:text-indigo-900">
                Lihat semua <x-dashboard.icon name="arrow" class="h-4 w-4" />
            </a>
        </div>

        @if ($recentSessions->isEmpty())
            <div class="flex flex-col items-center px-6 py-14 text-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                    <x-dashboard.icon name="empty" class="h-6 w-6" />
                </span>
                <p class="mt-4 text-sm font-semibold text-slate-700">Belum ada sesi photobooth</p>
                <p class="mt-1 max-w-sm text-xs leading-5 text-slate-400">Aktivitas sesi akan muncul di sini setelah sesi pertama tercatat.</p>
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach ($recentSessions as $session)
                    <article class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500">
                                <x-dashboard.icon name="camera" class="h-[18px] w-[18px]" />
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-800">{{ $session->templateVersion?->name_snapshot ?? 'Sesi tanpa template' }}</p>
                                <p class="mt-1 truncate text-xs text-slate-400">
                                    {{ $session->operator?->name ?? 'Pengunjung' }}
                                    <span class="mx-1">·</span>
                                    {{ $session->created_at?->diffForHumans() ?? 'Waktu tidak tersedia' }}
                                </p>
                            </div>
                        </div>
                        <span class="self-start rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium capitalize text-slate-600 sm:self-auto">{{ str_replace('_', ' ', $session->status) }}</span>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endsection
