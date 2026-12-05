@extends('layouts.dashboard', ['activeNavigation' => 'dashboard'])

@section('title', 'Dashboard Staff')
@section('page-heading', 'Dashboard')

@section('content')
    <div class="mb-8">
        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Ruang kerja</p>
        <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-[30px]">Halo, {{ auth()->user()->name }}</h2>
        <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">Pantau sesi yang Anda operasikan dan template yang tersedia.</p>
    </div>

    <section class="grid gap-4 sm:grid-cols-2" aria-label="Ringkasan akun Staff">
        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)] sm:p-6">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[13px] font-medium text-slate-500">Sesi Anda</p>
                    <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-950">{{ number_format($stats['sessions']) }}</p>
                </div>
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#eef0f7] text-[#364361]">
                    <x-dashboard.icon name="camera" class="h-5 w-5" />
                </span>
            </div>
            <p class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-400">Sesi yang tercatat dengan akun Anda</p>
        </article>
        <article class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)] sm:p-6">
            <div class="flex items-start justify-between">
                <div>
                    <p class="text-[13px] font-medium text-slate-500">Template aktif</p>
                    <p class="mt-4 text-3xl font-semibold tracking-tight text-slate-950">{{ number_format($stats['templates']) }}</p>
                </div>
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-[#eef0f7] text-[#364361]">
                    <x-dashboard.icon name="template" class="h-5 w-5" />
                </span>
            </div>
            <p class="mt-4 border-t border-slate-100 pt-3 text-xs text-slate-400">Template yang tersedia untuk digunakan</p>
        </article>
    </section>

    <section class="mt-7 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)]">
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-5 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div>
                <h3 class="text-base font-semibold text-slate-900">Aktivitas terbaru</h3>
                <p class="mt-1 text-xs text-slate-400">Sesi yang Anda operasikan</p>
            </div>
            <a href="{{ route('staff.sessions.index') }}" class="inline-flex items-center gap-2 self-start text-xs font-semibold text-indigo-700 hover:text-indigo-900">
                Lihat semua <x-dashboard.icon name="arrow" class="h-4 w-4" />
            </a>
        </div>

        @if ($recentSessions->isEmpty())
            <div class="flex flex-col items-center px-6 py-14 text-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                    <x-dashboard.icon name="empty" class="h-6 w-6" />
                </span>
                <p class="mt-4 text-sm font-semibold text-slate-700">Belum ada sesi untuk ditampilkan</p>
                <p class="mt-1 max-w-sm text-xs leading-5 text-slate-400">Sesi yang Anda operasikan akan muncul di bagian ini.</p>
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
                                <p class="mt-1 truncate text-xs text-slate-400">{{ $session->created_at?->diffForHumans() ?? 'Waktu tidak tersedia' }}</p>
                            </div>
                        </div>
                        <span class="self-start rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium capitalize text-slate-600 sm:self-auto">{{ str_replace('_', ' ', $session->status) }}</span>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endsection
