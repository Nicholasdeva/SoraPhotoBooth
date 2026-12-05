@extends('layouts.dashboard', ['activeNavigation' => 'sessions'])

@section('title', 'Riwayat Sesi')
@section('page-heading', 'Riwayat Sesi Photobooth')

@section('content')
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-indigo-700">Riwayat lokal</p>
            <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">Sesi Photobooth</h2>
            <p class="mt-2 text-sm text-slate-500">File asli dan hasil disimpan pada penyimpanan lokal aplikasi.</p>
        </div>
        <a href="{{ route('photobooth.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#17243f] px-4 text-sm font-semibold text-white hover:bg-[#24375d]">Buat sesi</a>
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        @if ($sessions->isEmpty())
            <div class="px-6 py-16 text-center">
                <p class="text-sm font-semibold text-slate-700">Belum ada sesi photobooth</p>
                <p class="mt-1 text-xs text-slate-500">Sesi yang tersimpan akan muncul di sini.</p>
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach ($sessions as $session)
                    <a href="{{ route('photobooth.sessions.show', $session) }}" class="flex flex-col gap-3 px-5 py-4 transition hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">{{ $session->templateVersion?->name_snapshot ?? 'Sesi tanpa template' }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $session->created_at?->format('d M Y, H:i') ?? 'Waktu tidak tersedia' }}
                                @if ($session->photo_count) · {{ $session->photo_count }} foto @endif
                                @if (auth()->user()->isAdmin() && $session->operator) · {{ $session->operator->name }} @endif
                            </p>
                        </div>
                        <span class="self-start rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium capitalize text-slate-600 sm:self-auto">{{ str_replace('_', ' ', $session->status) }}</span>
                    </a>
                @endforeach
            </div>
            <div class="border-t border-slate-100 p-4">{{ $sessions->links('components.dashboard.pagination') }}</div>
        @endif
    </section>
@endsection
