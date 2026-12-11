@extends('layouts.dashboard', ['activeNavigation' => 'sessions'])

@section('title', 'Hasil Sesi')
@section('page-heading', 'Hasil Sesi Photobooth')

@section('content')
    <div class="mb-6">
        <a href="{{ route(auth()->user()->isAdmin() ? 'admin.sessions.index' : 'staff.sessions.index') }}" class="text-xs font-semibold text-indigo-700 hover:text-indigo-900">&larr; Kembali ke riwayat sesi</a>
        <h2 class="mt-4 text-2xl font-semibold tracking-tight text-slate-950">{{ $session->templateVersion?->name_snapshot ?? 'Hasil Photobooth' }}</h2>
        <p class="mt-2 text-sm text-slate-500">
            Sesi #{{ $session->id }} · {{ $session->created_at?->format('d M Y, H:i') }}
            @if ($session->templateVersion) · Versi {{ $session->templateVersion->version_number }} @endif
            @if ($session->photo_count) · {{ $session->photo_count }} foto @endif
            · Mirror {{ ($session->metadata_json['mirror_enabled'] ?? false) ? 'ON' : 'OFF' }}
        </p>
    </div>

    @if ($session->status === 'completed' && $session->composition_path)
        <section class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="space-y-5">
                <div class="template-preview-canvas flex max-h-[75vh] justify-center overflow-auto rounded-2xl border border-slate-200 p-5">
                    <img src="{{ route('photobooth.sessions.preview', $session) }}" alt="Hasil photostrip sesi {{ $session->id }}" class="max-h-[70vh] max-w-full object-contain">
                </div>
                @if ($session->photos->isNotEmpty())
                    <section class="rounded-2xl border border-slate-200 bg-white p-5">
                        <h3 class="text-sm font-semibold text-slate-900">Foto dalam sesi ini</h3>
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
            </div>

            <aside class="h-fit space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Hasil sesi lengkap</p>
                    <h3 class="mt-1 text-base font-semibold text-slate-950">Unduh photostrip</h3>
                    <p class="mt-1 text-xs leading-5 text-slate-500">Simpan file PNG sekarang atau bagikan QR agar foto dapat diunduh dari ponsel.</p>
                </div>
                <a href="{{ route('photobooth.sessions.download', $session) }}" class="flex min-h-12 items-center justify-center rounded-xl bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800">Unduh photostrip PNG</a>

                @if ($publicDownloadUrl)
                    <div data-session-qr data-qr-url="{{ $publicDownloadUrl }}" class="rounded-xl border border-slate-200 p-4 text-center">
                        <h4 class="text-sm font-semibold text-slate-900">QR Code unduhan sesi</h4>
                        <canvas data-qr-preview class="mx-auto mt-3 max-w-full"></canvas>
                        <p data-qr-preview-error hidden class="mt-2 text-xs text-rose-700" role="alert"></p>
                        <p class="mt-2 break-all text-[10px] leading-4 text-slate-500">{{ $publicDownloadUrl }}</p>
                        <button type="button" data-qr-open class="mt-3 min-h-11 w-full rounded-xl border border-indigo-200 bg-indigo-50 px-4 text-sm font-semibold text-indigo-800 hover:bg-indigo-100">Perbesar QR Code</button>
                    </div>
                @else
                    <p class="rounded-xl bg-amber-50 p-3 text-xs leading-5 text-amber-900" role="alert">
                        QR belum tersedia. Atur APP_URL ke domain HTTPS yang dapat diakses perangkat lain (misalnya https://sora.home.arpa).
                    </p>
                @endif
            </aside>
        </section>

        @if ($publicDownloadUrl)
            <dialog data-qr-dialog class="m-auto max-h-none max-w-none overflow-visible bg-transparent p-0 backdrop:bg-slate-950/70">
                <div class="w-[min(94vw,560px)] rounded-2xl border border-slate-200 bg-white p-5 text-center shadow-2xl sm:p-7">
                    <h2 class="text-lg font-semibold text-slate-950">QR Code unduhan sesi</h2>
                    <p class="mt-1 text-sm text-slate-500">Pindai dengan kamera ponsel untuk melihat dan mengunduh semua foto.</p>
                    <canvas data-qr-expanded class="mx-auto mt-5 max-w-full"></canvas>
                    <p data-qr-error hidden class="mt-3 text-sm text-rose-700" role="alert"></p>
                    <div class="mt-5 grid gap-2 sm:grid-cols-2">
                        <button type="button" data-qr-save class="min-h-11 rounded-xl bg-indigo-700 px-4 text-sm font-semibold text-white hover:bg-indigo-800">Simpan QR PNG</button>
                        <button type="button" data-qr-close class="min-h-11 rounded-xl border border-slate-200 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tutup</button>
                    </div>
                </div>
            </dialog>
        @endif
    @else
        <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5">
            <h3 class="text-sm font-semibold text-amber-950">Sesi belum selesai</h3>
            <p class="mt-1 text-xs leading-5 text-amber-900/80">Foto yang sudah disimpan tetap tersedia, tetapi sesi ini belum memiliki hasil komposisi.</p>
        </section>
    @endif
@endsection
