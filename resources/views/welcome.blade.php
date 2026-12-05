<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1324">
    <title>Sora Photobooth — Capture Your Moments</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#0b1324] font-sans text-white antialiased">
    <main class="relative isolate min-h-screen overflow-hidden">
        <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
            <div class="absolute -right-36 -top-56 h-[36rem] w-[36rem] rounded-full bg-indigo-500/10 blur-3xl"></div>
            <div class="absolute -bottom-64 -left-48 h-[34rem] w-[34rem] rounded-full bg-amber-200/[0.06] blur-3xl"></div>
        </div>

        <header class="mx-auto flex w-full max-w-7xl items-center justify-between px-5 py-5 sm:px-8 lg:px-12">
            <a href="{{ route('home') }}" class="flex items-center gap-3" aria-label="Sora Photobooth, beranda">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl border border-white/15 bg-white/[0.07] text-lg font-semibold tracking-tight text-amber-100">S</span>
                <span>
                    <span class="block text-sm font-semibold tracking-[0.12em] text-white">SORA</span>
                    <span class="mt-0.5 block text-[9px] font-medium uppercase tracking-[0.24em] text-slate-400">Photobooth studio</span>
                </span>
            </a>
            <a href="{{ route('login') }}" class="inline-flex min-h-10 items-center justify-center rounded-full border border-white/20 px-5 text-xs font-semibold text-slate-100 transition hover:border-amber-100/60 hover:bg-white/[0.06]">
                Operator login
            </a>
        </header>

        <section class="mx-auto grid min-h-[calc(100vh-9rem)] w-full max-w-7xl items-center gap-12 px-5 pb-16 pt-8 sm:px-8 md:gap-10 lg:grid-cols-[1.05fr_.95fr] lg:px-12 lg:pb-24 lg:pt-4">
            <div class="max-w-2xl">
                <p class="inline-flex items-center gap-2 rounded-full border border-amber-100/20 bg-amber-100/[0.06] px-3.5 py-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-amber-100/90">
                    <span class="h-1.5 w-1.5 rounded-full bg-amber-200"></span>
                    Moments, made memorable
                </p>
                <h1 class="mt-7 text-[clamp(3.2rem,8vw,6.7rem)] font-medium leading-[.98] tracking-[-0.065em] text-white">
                    Capture <span class="block font-light italic text-amber-100">Your Moments.</span>
                </h1>
                <p class="mt-7 max-w-lg text-sm leading-7 text-slate-300 sm:text-base sm:leading-8">
                    A thoughtful photobooth experience for the moments worth keeping. Step in, be yourself, and take home a little piece of the day.
                </p>
                <div class="mt-9 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('login') }}" class="inline-flex min-h-12 items-center justify-center gap-3 rounded-full bg-amber-100 px-7 text-sm font-semibold text-[#182137] shadow-[0_12px_40px_-18px_rgba(253,230,138,.7)] transition hover:bg-white">
                        Get Started
                        <span aria-hidden="true" class="text-lg leading-none">&rarr;</span>
                    </a>
                    <a href="#experience" class="inline-flex min-h-12 items-center justify-center rounded-full border border-white/15 px-6 text-sm font-medium text-slate-200 transition hover:bg-white/[0.06]">
                        Explore the experience
                    </a>
                </div>
                <div class="mt-12 flex items-center gap-4 border-t border-white/10 pt-5 text-[11px] text-slate-400">
                    <span class="flex -space-x-2" aria-hidden="true">
                        <span class="h-7 w-7 rounded-full border-2 border-[#0b1324] bg-amber-100/80"></span>
                        <span class="h-7 w-7 rounded-full border-2 border-[#0b1324] bg-indigo-300/80"></span>
                        <span class="h-7 w-7 rounded-full border-2 border-[#0b1324] bg-rose-200/80"></span>
                    </span>
                    <span>Small moments. Beautifully remembered.</span>
                </div>
            </div>

            <div id="experience" class="relative mx-auto flex w-full max-w-lg items-center justify-center py-8 lg:py-0">
                <div class="absolute left-[8%] top-[10%] h-28 w-28 rounded-full border border-white/[0.07]"></div>
                <div class="absolute bottom-[8%] right-[4%] h-40 w-40 rounded-full border border-amber-100/10"></div>
                <div class="absolute right-[5%] top-[13%] rounded-2xl border border-white/10 bg-white/[0.06] px-4 py-3 shadow-xl backdrop-blur">
                    <p class="text-[9px] font-semibold uppercase tracking-[0.2em] text-amber-100/80">Sora studio</p>
                    <p class="mt-1 text-xs font-medium text-white">Your day, in frames</p>
                </div>

                <div class="relative z-10 w-[min(74%,18rem)] rotate-[3deg] rounded-[1.7rem] border border-white/20 bg-[#f7f5ef] p-3.5 pb-7 shadow-[0_35px_100px_-28px_rgba(0,0,0,.8)] sm:w-[min(68%,19rem)]">
                    <div class="template-preview-canvas flex aspect-[3/4.2] flex-col gap-2 overflow-hidden rounded-lg p-2.5">
                        @if ($hasTemplatePreview)
                            <img src="{{ route('landing.preview') }}" alt="Pratinjau template photostrip Sora yang aktif" class="h-full w-full object-contain">
                        @else
                            <div class="landing-art-frame landing-art-frame-one min-h-0 flex-1"></div>
                            <div class="landing-art-frame landing-art-frame-two min-h-0 flex-1"></div>
                            <div class="landing-art-frame landing-art-frame-three min-h-0 flex-1"></div>
                        @endif
                    </div>
                    <div class="pt-4 text-center">
                        <p class="text-[9px] font-semibold uppercase tracking-[0.24em] text-[#26334f]">SORA · PHOTO MOMENTS</p>
                        <p class="mt-1 text-[8px] tracking-[0.12em] text-slate-500">A keepsake to take with you</p>
                    </div>
                    @unless ($hasTemplatePreview)
                        <span class="absolute -bottom-6 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full border border-white/15 bg-[#111c31]/90 px-3 py-1.5 text-[9px] font-medium text-slate-300 shadow-lg">
                            Photostrip preview
                        </span>
                    @endunless
                </div>

                <div class="absolute bottom-[12%] left-[2%] rounded-2xl border border-white/10 bg-[#151f33]/90 p-4 shadow-xl backdrop-blur">
                    <p class="text-[9px] font-medium uppercase tracking-[0.18em] text-slate-400">Made for sharing</p>
                    <p class="mt-1.5 text-sm font-medium text-white">Keep the feeling.</p>
                </div>
                <div class="absolute bottom-[17%] right-[3%] h-2 w-2 rounded-full bg-amber-100 shadow-[0_0_22px_5px_rgba(253,230,138,.38)]"></div>
            </div>
        </section>

        <footer class="mx-auto flex w-full max-w-7xl flex-col gap-2 border-t border-white/[0.08] px-5 py-5 text-[10px] text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-8 lg:px-12">
            <span class="font-medium tracking-[0.16em]">SORA PHOTOBOOTH</span>
            <span>Made for moments that stay with you.</span>
        </footer>
    </main>
</body>
</html>
