@extends('layouts.admin')

@section('title', 'Pesan bantuan')

@section('content')
    <div class="mx-auto flex w-full max-w-4xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Pesan bantuan" description="Pertanyaan dari tombol Bantuan. Balasanmu masuk ke Inbox penanya.">
            <x-slot:actions>
                <x-dash.badge :variant="$openCount > 0 ? 'amber' : 'emerald'" dot>{{ $openCount > 0 ? $openCount . ' menunggu balasan' : 'Semua sudah dibalas' }}</x-dash.badge>
            </x-slot:actions>
        </x-dash.page-header>

        @if ($questions->isEmpty())
            <x-dash.empty-state icon="mail" title="Belum ada pertanyaan" description="Pertanyaan yang dikirim pengguna lewat tombol Bantuan akan muncul di sini." />
        @else
            @foreach ($questions as $question)
                @php
                    $open = $question->invitation_status === \App\Models\Inbox::SUPPORT_OPEN;
                    $bag = $errors->getBag('reply' . $question->id);
                @endphp
                <article class="rounded-2xl border border-white/[0.08] bg-[#100f1b] p-5 sm:p-6" aria-labelledby="question-{{ $question->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 id="question-{{ $question->id }}" class="lp-heading-font text-base font-medium text-white">{{ $question->user->name ?? 'Pengguna dihapus' }}</h2>
                            <p class="mt-1 break-words text-xs text-zinc-400">
                                @if ($question->user?->email)
                                    <a href="mailto:{{ $question->user->email }}" class="text-violet-300 underline-offset-2 hover:underline">{{ $question->user->email }}</a>
                                @endif
                                @if ($question->workspace)
                                    · {{ $question->workspace->name }}
                                @endif
                                · {{ $question->created_at->locale('id')->diffForHumans() }}
                            </p>
                        </div>
                        <x-dash.badge :variant="$open ? 'amber' : 'emerald'" dot>{{ $open ? 'Menunggu' : 'Dibalas' }}</x-dash.badge>
                    </div>

                    <p class="mt-4 whitespace-pre-line break-words text-sm leading-relaxed text-zinc-300">{{ $question->content }}</p>

                    <details class="group mt-4" @if ($open || $bag->any()) open @endif>
                        <summary class="flex cursor-pointer list-none items-center gap-1.5 text-xs font-medium text-violet-300 [&::-webkit-details-marker]:hidden">
                            <x-dash.icon name="chevron-down" class="h-3.5 w-3.5 transition-transform group-open:rotate-180" />
                            {{ $open ? 'Balas' : 'Balas lagi' }}
                        </summary>
                        {{-- The admin panel has no Alpine: the button is disabled by plain JS against double sends --}}
                        <form method="POST" action="{{ route('admin.support.reply', $question->id) }}" class="mt-3" onsubmit="const b = this.querySelector('button[type=submit]'); b.disabled = true; setTimeout(() => { b.disabled = false; }, 10000)">
                            @csrf
                            <label for="reply-{{ $question->id }}" class="sr-only">Balasan untuk {{ $question->user->name ?? 'pengguna' }}</label>
                            <textarea id="reply-{{ $question->id }}" name="reply" rows="3" maxlength="4000" required placeholder="Tulis balasanmu…" class="w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm leading-relaxed text-white placeholder:text-zinc-500 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20">{{ $bag->any() ? old('reply') : '' }}</textarea>
                            @if ($bag->has('reply'))
                                <p class="mt-1 text-xs text-red-400">{{ $bag->first('reply') }}</p>
                            @endif
                            <div class="mt-2 flex justify-end">
                                <x-dash.button type="submit" variant="primary" size="sm" icon="send">Kirim balasan</x-dash.button>
                            </div>
                        </form>
                    </details>
                </article>
            @endforeach

            {{ $questions->links('admin.partials.pagination') }}
        @endif
    </div>
@endsection
