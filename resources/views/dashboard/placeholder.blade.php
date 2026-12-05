@extends('layouts.dashboard', ['activeNavigation' => $activeNavigation])

@section('title', $pageTitle)
@section('page-heading', $pageTitle)

@section('content')
    <section class="rounded-2xl border border-slate-200/80 bg-white px-6 py-12 text-center shadow-[0_8px_24px_-20px_rgba(15,23,42,0.35)] sm:px-10 sm:py-16">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#eef0f7] text-[#364361]">
            <x-dashboard.icon name="spark" class="h-6 w-6" />
        </span>
        <p class="mt-6 text-[11px] font-semibold uppercase tracking-[0.18em] text-indigo-700">Tahap berikutnya</p>
        <h2 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950">{{ $pageTitle }}</h2>
        <p class="mx-auto mt-3 max-w-lg text-sm leading-6 text-slate-500">{{ $pageDescription }}</p>
        <div class="mx-auto mt-7 inline-flex items-center gap-2 rounded-full border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-medium text-slate-500">
            <span class="h-1.5 w-1.5 rounded-full bg-indigo-400"></span>
            Halaman ini belum tersedia
        </div>
    </section>
@endsection
