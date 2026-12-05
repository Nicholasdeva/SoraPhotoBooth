@extends('layouts.dashboard', ['activeNavigation' => 'sessions'])

@section('title', 'Detail Sesi')
@section('page-heading', 'Detail Sesi Photobooth')

@section('content')
    <div class="mb-6">
        <a href="{{ route(auth()->user()->isAdmin() ? 'admin.sessions.index' : 'staff.sessions.index') }}" class="text-xs font-semibold text-indigo-700 hover:text-indigo-900">&larr; Kembali ke riwayat sesi</a>
        <h2 class="mt-4 text-2xl font-semibold tracking-tight text-slate-950">{{ $session->templateVersion?->name_snapshot ?? 'Sesi tanpa template' }}</h2>
        <p class="mt-2 text-sm text-slate-500">
            {{ $session->created_at?->format('d M Y, H:i') }}
            @if ($session->templateVersion) · Versi {{ $session->templateVersion->version_number }} @endif
            @if ($session->photo_count) · {{ $session->photo_count }} foto @endif
        </p>
    </div>

    @if ($session->status === 'completed' && $session->composition_path)
        <section class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_300px]">
            <div class="template-preview-canvas flex max-h-[75vh] justify-center overflow-auto rounded-2xl border border-slate-200 p-5">
                <img src="{{ route('photobooth.sessions.preview', $session) }}" alt="Hasil photostrip sesi {{ $session->id }}" class="max-h-[70vh] max-w-full object-contain">
            </div>
            <aside class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
                <div>
                    <p class="text-xs text-slate-500">Status</p>
                    <p class="mt-1 text-sm font-semibold capitalize text-slate-800">{{ str_replace('_', ' ', $session->status) }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500">Operator</p>
                    <p class="mt-1 text-sm font-semibold text-slate-800">{{ $session->operator?->name ?? 'Tidak diketahui' }}</p>
                </div>
                <a href="{{ route('photobooth.sessions.download', $session) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">Unduh photostrip PNG</a>
            </aside>
        </section>
    @else
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h3 class="text-sm font-semibold text-amber-950">Sesi belum selesai</h3>
            <p class="mt-1 text-xs leading-5 text-amber-900/80">Foto yang sudah disimpan tetap tersedia, tetapi sesi ini belum memiliki hasil komposisi untuk diunduh.</p>
        </section>
    @endif

    @if ($session->photos->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5">
            <h3 class="text-sm font-semibold text-slate-900">Foto asli</h3>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($session->photos as $photo)
                    <figure>
                        <img src="{{ route('photobooth.photos.show', $photo) }}" alt="Foto {{ $photo->position }}" loading="lazy" class="aspect-[3/4] w-full rounded-lg bg-slate-100 object-cover">
                        <figcaption class="mt-1 text-center text-[11px] text-slate-500">Foto {{ $photo->position }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif
@endsection
