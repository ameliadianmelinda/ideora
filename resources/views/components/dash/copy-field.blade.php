@props(['value', 'label', 'mono' => true, 'oneLine' => false])

{{-- Read-only text with a copy icon button. Self-contained: works outside the project studio too.
     Uses the Clipboard API, or a hidden textarea where it is not available (plain http). --}}
<div
    x-data="{
        copied: false,
        failed: false,
        timer: null,
        copy() {
            const text = @js((string) $value);
            const write = navigator.clipboard && window.isSecureContext
                ? navigator.clipboard.writeText(text)
                : new Promise((resolve, reject) => {
                    const area = document.createElement('textarea');
                    area.value = text;
                    area.setAttribute('readonly', '');
                    area.style.position = 'fixed';
                    area.style.top = '0';
                    area.style.opacity = '0';
                    document.body.appendChild(area);
                    area.select();
                    let ok = false;
                    try { ok = document.execCommand('copy'); } catch (error) { ok = false; }
                    area.remove();
                    ok ? resolve() : reject(new Error('copy failed'));
                });
            write.then(() => {
                this.copied = true;
                this.failed = false;
                clearTimeout(this.timer);
                this.timer = setTimeout(() => { this.copied = false; }, 2000);
            }, () => { this.failed = true; });
        },
    }"
    {{ $attributes->class('min-w-0') }}
>
    <div class="flex items-center gap-2 rounded-lg border border-white/10 bg-black/20 py-1 pl-3 pr-1">
        <span @class([
            'min-w-0 flex-1 select-all py-1.5 leading-relaxed text-zinc-200',
            'font-mono text-xs' => $mono,
            'text-[13px]' => ! $mono,
            'truncate' => $oneLine, // Long values are cut off with "..."; copying still takes all of it
            'break-all' => $mono && ! $oneLine,
            'break-words' => ! $mono && ! $oneLine,
        ])>{{ $value }}</span>
        <button
            type="button"
            x-on:click="copy()"
            :aria-label="copied ? 'Tersalin' : @js('Salin ' . $label)"
            :title="copied ? 'Tersalin' : @js('Salin ' . $label)"
            aria-label="Salin {{ $label }}"
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md text-zinc-400 transition hover:bg-white/[0.06] hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-violet-500/40 sm:h-8 sm:w-8"
        >
            <x-dash.icon name="copy" class="h-4 w-4" x-show="! copied" />
            <x-dash.icon name="check" class="h-4 w-4 text-emerald-300" stroke="2.2" x-show="copied" style="display: none;" />
        </button>
    </div>
    <p x-show="failed" style="display: none;" role="alert" class="mt-1.5 text-[11px] leading-relaxed text-red-400">Gagal menyalin otomatis. Silakan salin teks di atas secara manual.</p>
</div>
