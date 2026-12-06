{{-- Field of the sign-in pages: one box with an icon and the field name inside it. The name is the placeholder
     (and, for screen readers, a hidden label). Password fields get a show/hide button; reveal-label names it
     ("Tampilkan kata sandi"). The optional "below" slot sits right under the box (live checks such as
     "Minimal 8 karakter"). described-by adds ids of extra help text. The browser's own validation messages
     are replaced by Indonesian ones, whatever language the browser uses. --}}
@props(['name', 'label', 'id' => null, 'type' => 'text', 'icon' => null, 'error' => null, 'hint' => null, 'describedBy' => null, 'revealLabel' => 'kata sandi'])

@php
    $id = $id ?? $name;
    $isPassword = $type === 'password';
    $describedBy = trim(($hint ? "{$id}-hint " : '') . ($error ? "{$id}-error " : '') . ($describedBy ?? ''));
    $placeholder = $attributes->get('placeholder', $label);
    $attributes = $attributes->except('placeholder');

    // old() can hold an array after a malformed submit (e.g. email[]=...): show an empty field instead of failing
    if ($attributes->has('value') && ! is_scalar($attributes->get('value'))) {
        $attributes = $attributes->except('value');
    }
@endphp

<div @if ($isPassword) x-data="{ show: false }" @endif>
    <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
    <div class="relative">
        {{-- The input comes first so the icon can follow its focus (peer-focus) --}}
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            placeholder="{{ $placeholder }}"
            @if ($isPassword) :type="show ? 'text' : 'password'" @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            x-on:invalid="$el.setCustomValidity($el.validity.valueMissing ? @js($label . ' wajib diisi.') : ($el.validity.typeMismatch ? 'Format email belum benar.' : ($el.validity.tooShort ? 'Minimal ' + $el.minLength + ' karakter.' : '')))"
            x-on:input="$el.setCustomValidity('')"
            {{ $attributes->class([
                'peer block h-14 w-full rounded-xl border bg-white/[0.03] text-[15px] text-white placeholder:text-zinc-400 transition focus:bg-white/[0.05] focus:outline-none focus:ring-2',
                'pl-12' => $icon,
                'pl-4' => ! $icon,
                'pr-12' => $isPassword,
                'pr-4' => ! $isPassword,
                'border-red-500/50 focus:border-red-400 focus:ring-red-400/40' => $error,
                'border-white/10 hover:border-white/20 focus:border-violet-400 focus:ring-violet-400/40' => ! $error,
            ]) }}
        >

        @if ($icon)
            <span @class([
                'pointer-events-none absolute left-4 top-1/2 flex -translate-y-1/2 transition-colors',
                'text-red-300' => $error,
                'text-zinc-500 peer-focus:text-violet-300' => ! $error,
            ]) aria-hidden="true">
                <x-dash.icon :name="$icon" class="h-5 w-5" />
            </span>
        @endif

        @if ($isPassword)
            <button
                type="button"
                x-on:click="show = ! show"
                :aria-label="(show ? 'Sembunyikan ' : 'Tampilkan ') + @js($revealLabel)"
                aria-label="Tampilkan {{ $revealLabel }}"
                class="absolute right-2.5 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-lg text-zinc-400 transition hover:bg-white/[0.06] hover:text-white"
            >
                <span x-show="! show" class="flex"><x-dash.icon name="eye" class="h-5 w-5" /></span>
                <span x-show="show" style="display: none;" class="flex"><x-dash.icon name="eye-off" class="h-5 w-5" /></span>
            </button>
        @endif
    </div>

    @isset($below)
        {{ $below }}
    @endisset
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-xs text-zinc-500">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1.5 flex items-start gap-1.5 text-xs leading-relaxed text-red-400">
            <x-dash.icon name="alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
            <span>{{ $error }}</span>
        </p>
    @endif
</div>
