@extends('layouts.admin')

@section('title', 'Pesan bantuan')

{{-- One compact row per question, like the Inbox of users; a click opens the question and the reply form in a <dialog>
     (the admin panel has no Alpine). Inline scripts only ever get the numeric id, never text from users. --}}
@section('content')
    <div class="mx-auto flex w-full max-w-6xl flex-col gap-6 pb-6">
        <x-dash.page-header eyebrow="Panel admin" title="Pesan bantuan" description="Klik pesan untuk membaca dan membalas. Balasanmu masuk ke Inbox penanya.">
            <x-slot:actions>
                @include('admin.partials.search', ['action' => route('admin.support'), 'placeholder' => 'Cari pesan atau pengirim', 'search' => $search])
            </x-slot:actions>
        </x-dash.page-header>

        <x-dash.section title="Daftar pesan" :padded="false">
            <x-slot:actions>
                <x-dash.badge :variant="$openCount > 0 ? 'amber' : 'emerald'" dot>{{ $openCount > 0 ? $openCount . ' menunggu balasan' : 'Semua sudah dibalas' }}</x-dash.badge>
            </x-slot:actions>

            @if ($questions->isEmpty())
                @if ($search !== '')
                    <x-dash.empty-state icon="search" title="Pesan tidak ditemukan" description="Coba kata kunci lain." :bordered="false" />
                @else
                    <x-dash.empty-state icon="mail" title="Belum ada pertanyaan" description="Pertanyaan yang dikirim pengguna lewat tombol Bantuan akan muncul di sini." :bordered="false" />
                @endif
            @else
                <ul role="list" class="flex flex-col gap-0.5 p-2 sm:p-3">
                    @foreach ($questions as $question)
                        @php
                            $open = $question->invitation_status === \App\Models\Inbox::SUPPORT_OPEN;
                            $bag = $errors->getBag('reply' . $question->id);
                            $name = $question->user->name ?? 'Pengguna dihapus';
                            $sentAt = $question->created_at->locale('id');
                        @endphp
                        <li>
                            <button type="button" aria-haspopup="dialog" onclick="document.getElementById('question-{{ $question->id }}').showModal()" class="group flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition-colors hover:bg-white/[0.04] sm:gap-4">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-violet-500/20 bg-violet-500/10 text-violet-300" aria-hidden="true">
                                    <x-dash.icon name="message" class="h-[18px] w-[18px]" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex min-w-0 items-center gap-2">
                                        @if ($open)<span class="h-2 w-2 shrink-0 rounded-full bg-violet-400" aria-hidden="true"></span>@endif
                                        <span @class(['min-w-0 truncate text-sm', 'font-medium text-white' => $open, 'text-zinc-300' => ! $open])>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($question->content), 160) }}</span>
                                    </span>
                                    <span class="mt-1 flex min-w-0 items-center gap-1.5 text-xs text-zinc-400">
                                        <span class="min-w-0 truncate">{{ $name }}</span>
                                        <span class="shrink-0" aria-hidden="true">·</span>
                                        <span class="shrink-0">{{ $sentAt->diffForHumans() }}</span>
                                    </span>
                                </span>
                                <x-dash.badge :variant="$open ? 'amber' : 'emerald'" dot class="shrink-0">{{ $open ? 'Menunggu' : 'Dibalas' }}</x-dash.badge>
                                <span class="hidden h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-white/10 text-zinc-400 transition duration-300 group-hover:border-violet-500/40 group-hover:bg-violet-500/10 group-hover:text-violet-200 sm:flex" aria-hidden="true">
                                    <x-dash.icon name="chevron-right" class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-0.5" />
                                </span>
                            </button>

                            <dialog id="question-{{ $question->id }}" aria-labelledby="question-{{ $question->id }}-name" @if ($bag->any()) data-reopen @endif onclick="if (event.target === this) this.close()" class="m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-lg flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] p-0 text-white shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm open:flex">
                                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-white/5 px-6 py-4">
                                    <div class="min-w-0">
                                        <h2 id="question-{{ $question->id }}-name" class="lp-heading-font break-words text-lg font-medium text-white">{{ $name }}</h2>
                                        <p class="mt-1 break-words text-xs leading-relaxed text-zinc-400">
                                            @if ($question->user?->email)
                                                <a href="mailto:{{ $question->user->email }}" class="text-violet-300 underline-offset-2 hover:underline">{{ $question->user->email }}</a> ·
                                            @endif
                                            @if ($question->workspace)
                                                {{ $question->workspace->name }} ·
                                            @endif
                                            {{ $sentAt->translatedFormat('j F Y, H:i') }}
                                        </p>
                                    </div>
                                    <button type="button" onclick="this.closest('dialog').close()" aria-label="Tutup pesan" class="-mr-2 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-white/[0.05] hover:text-white">
                                        <x-dash.icon name="x" class="h-5 w-5" />
                                    </button>
                                </div>

                                {{-- Plain JS keeps the button disabled for a while against double sends --}}
                                <form method="POST" action="{{ route('admin.support.reply', $question->id) }}" class="m-0 flex min-h-0 flex-1 flex-col" onsubmit="const b = this.querySelector('button[type=submit]'); b.disabled = true; setTimeout(() => { b.disabled = false; }, 10000)">
                                    @csrf
                                    <div class="custom-scrollbar min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain p-6">
                                        <p class="whitespace-pre-line break-words text-sm leading-relaxed text-zinc-300">{{ $question->content }}</p>
                                        <div>
                                            <label for="reply-{{ $question->id }}" class="mb-1.5 block text-xs font-medium text-zinc-300">{{ $open ? 'Balasan' : 'Balas lagi' }}</label>
                                            <textarea id="reply-{{ $question->id }}" name="reply" rows="4" maxlength="4000" required placeholder="Tulis balasanmu…" class="w-full rounded-lg border border-white/10 bg-white/[0.03] px-3 py-2 text-sm leading-relaxed text-white placeholder:text-zinc-500 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20">{{ $bag->any() ? old('reply') : '' }}</textarea>
                                            @if ($bag->has('reply'))
                                                <p class="mt-1 text-xs text-red-400">{{ $bag->first('reply') }}</p>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 justify-end border-t border-white/5 px-6 py-4">
                                        <x-dash.button type="submit" variant="primary" icon="send">Kirim balasan</x-dash.button>
                                    </div>
                                </form>
                            </dialog>
                        </li>
                    @endforeach
                </ul>

                {{ $questions->links('admin.partials.pagination') }}
            @endif
        </x-dash.section>
    </div>

    {{-- A refused reply opens its question again, with the error --}}
    <script>document.querySelector('dialog[data-reopen]')?.showModal();</script>
@endsection
