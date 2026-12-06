{{-- Main button of the sign-in forms, with an arrow. Needs `busy` in the Alpine scope of its form:
     while the form is sent it shows a spinner and the busy-label, and cannot be pressed twice. --}}
@props(['busyLabel' => 'Memproses…'])

<button type="submit" x-bind:disabled="busy" {{ $attributes->class('lp-btn-shine group auth-submit flex h-12 w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-violet-600 px-6 text-[15px] font-semibold text-white shadow-lg shadow-violet-950/50 transition hover:bg-violet-700 disabled:pointer-events-none disabled:opacity-60') }}>
    <svg x-show="busy" style="display: none;" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle><path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>
    <span x-text="busy ? @js($busyLabel) : @js(trim((string) $slot))">{{ $slot }}</span>
    <span x-show="! busy" class="flex transition-transform group-hover:translate-x-0.5" aria-hidden="true"><x-dash.icon name="arrow-right" class="h-4 w-4" /></span>
</button>
