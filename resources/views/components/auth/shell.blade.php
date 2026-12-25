{{-- Card of the sign-in pages: one big rounded card with the logo and the page's headline on the left,
     and everything to fill in (Google, the form, the link to the other page) on its own panel on the right.
     Phones stack it: headline, then the panel. Slots: intro (the h1), default slot = the panel. --}}
<div {{ $attributes->class('auth-card relative isolate w-full max-w-[460px] sm:rounded-[28px] sm:border sm:border-white/10 sm:bg-[#0b0a12] sm:shadow-2xl sm:shadow-black/60 lg:max-w-[min(1040px,calc(100vw_-_8rem))]') }}>
    <div class="auth-streaks" aria-hidden="true">
        <span style="--x: 3%; --w: 88px; --o: 0.14;"></span>
        <span style="--x: 15%; --w: 18px; --o: 0.22; --b: 6px; --d: -3s;"></span>
        <span style="--x: 24%; --w: 56px; --o: 0.1; --d: -6s;"></span>
    </div>

    <div class="auth-grid grid gap-5 sm:p-3 lg:min-h-[min(600px,calc(100dvh_-_7rem))] lg:grid-cols-[1.08fr_1fr] lg:gap-0">
        {{-- Logo, the way back home, and the page's headline --}}
        <div class="auth-intro flex flex-col sm:px-5 sm:pt-4 lg:px-10 lg:py-8">
            <div class="flex items-center justify-between gap-3">
                <a href="/" class="flex rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-300" aria-label="ideora, ke beranda">
                    <img src="{{ asset('assets/icon-images/ideora.png') }}" alt="" width="1280" height="658" class="-my-5 -ml-7 h-[76px] w-auto max-w-none">
                </a>
                <div class="flex items-center gap-2">
                    <a href="/" class="inline-flex items-center gap-1.5 rounded-md text-sm text-zinc-400 transition hover:text-white">
                        <x-dash.icon name="arrow-left" class="h-4 w-4" />
                        Beranda
                    </a>
                    {{-- Phones have no card, so the switch sits here; wider screens have it in the page corner (layouts/auth) --}}
                    <x-theme-toggle class="h-9 w-9 sm:hidden" />
                </div>
            </div>

            {{-- On desktop the headline sits in the middle of the card (the bottom space matches the logo row) --}}
            <div class="auth-intro-copy mt-6 lg:my-auto lg:pb-12">
                {{ $intro }}
            </div>
        </div>

        {{-- Everything to fill in --}}
        <div class="auth-panel rounded-[22px] border border-white/[0.07] bg-white/[0.03] p-6 sm:p-8 lg:flex lg:flex-col lg:justify-center lg:px-12 lg:py-10">
            {{ $slot }}
        </div>
    </div>
</div>
