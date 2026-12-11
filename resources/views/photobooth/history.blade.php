@extends('layouts.dashboard', ['activeNavigation' => 'sessions'])

@section('title', 'Riwayat Sesi')
@section('page-heading', 'Riwayat Sesi Photobooth')

@section('content')
    <x-dashboard.flash />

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
                    <div class="flex flex-col gap-3 px-5 py-4 transition hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <a href="{{ route('photobooth.sessions.show', $session) }}" class="min-w-0 flex-1 rounded-lg focus:outline-none focus:ring-2 focus:ring-indigo-500">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">Sesi #{{ $session->id }} | {{ $session->templateVersion?->name_snapshot ?? 'Sesi tanpa template' }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $session->created_at?->format('d M Y, H:i') ?? 'Waktu tidak tersedia' }}
                                @if ($session->photo_count) · {{ $session->photo_count }} foto @endif
                                @if (auth()->user()->isAdmin() && $session->operator) · {{ $session->operator->name }} @endif
                            </p>
                        </div>
                        </a>
                        <div class="flex items-center gap-2 self-start sm:self-auto">
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium capitalize text-slate-600">{{ str_replace('_', ' ', $session->status) }}</span>
                            @if (auth()->user()->isAdmin())
                                <form method="POST" action="{{ route('admin.sessions.destroy', $session) }}" data-confirm="Hapus permanen sesi #{{ $session->id }} — {{ $session->templateVersion?->name_snapshot ?? 'Sesi tanpa template' }}? Semua foto, hasil edit, komposisi, dan file pendukung sesi ini akan dihapus. Tindakan ini tidak dapat dibatalkan.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" @disabled($session->status !== 'completed') title="{{ $session->status === 'completed' ? 'Hapus sesi secara permanen' : 'Sesi yang belum selesai tidak dapat dihapus' }}" class="min-h-9 rounded-lg border border-rose-200 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-40">Hapus</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="border-t border-slate-100 p-4">{{ $sessions->links('components.dashboard.pagination') }}</div>
        @endif
    </section>
@endsection
