{{-- A live check under a field (e.g. "Minimal 8 karakter"): hidden until the user starts typing (show),
     gray while not met, green with a check mark once it is (ok). show and ok are Alpine expressions. --}}
@props(['show', 'ok'])

<p {{ $attributes->class('mt-1.5 flex items-center gap-1.5 text-xs transition-colors') }}
   x-show="{{ $show }}" style="display: none;"
   :class="({{ $ok }}) ? 'text-emerald-400' : 'text-zinc-400'">
    <span class="flex h-3.5 w-3.5 items-center justify-center" aria-hidden="true">
        <span x-show="{{ $ok }}" style="display: none;" class="flex"><x-dash.icon name="check" class="h-3.5 w-3.5" /></span>
        <span x-show="! ({{ $ok }})" class="h-1 w-1 rounded-full bg-current"></span>
    </span>
    <span>{{ $slot }}<span class="sr-only" x-text="({{ $ok }}) ? ', sudah terpenuhi' : ', belum terpenuhi'"></span></span>
</p>
