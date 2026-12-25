@extends('layouts.dashboard', ['activeId' => $activeId])

@section('title', $title)
@section('page_title', $title)

@section('content')
    @php
        // Tile colours per message kind. Complete class strings, because Tailwind only compiles literal class names.
        $inboxTones = [
            'invitation' => 'border-violet-500/20 bg-violet-500/10 text-violet-300',
            'billing' => 'border-emerald-500/20 bg-emerald-500/10 text-emerald-300',
            'support' => 'border-violet-500/20 bg-violet-500/10 text-violet-300',
            'info' => 'border-white/10 bg-white/[0.04] text-zinc-300',
        ];

        $inboxMessages = auth()->user()->inboxes()
            // The user's own questions to the team are for the admins; only the answers are shown here
            ->where('type', '!=', \App\Models\Inbox::TYPE_SUPPORT)
            ->with('workspace')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($msg) use ($inboxTones) {
                $kind = match ($msg->type) {
                    'invitation', 'billing' => $msg->type,
                    \App\Models\Inbox::TYPE_SUPPORT_REPLY => 'support',
                    default => 'info',
                };
                $avatar = (string) $msg->avatar;
                $sentAt = $msg->created_at?->locale('id');

                // Invitation state: pending | accepted | rejected | expired (its workspace no longer exists)
                $status = null;
                if ($msg->type === 'invitation') {
                    $status = match ($msg->invitation_status) {
                        'accepted' => 'accepted',
                        'rejected', 'declined' => 'rejected',
                        default => $msg->workspace ? 'pending' : 'expired',
                    };
                }

                return [
                    'id' => $msg->id,
                    'type' => $msg->type,
                    'kind' => $kind,
                    'tone' => $inboxTones[$kind],
                    'sender' => $msg->sender,
                    // Only real image URLs are shown as a photo; emoji or initial avatars fall back to the kind icon
                    'photo' => \Illuminate\Support\Str::startsWith($avatar, ['https://', 'http://', '/', 'data:image/']) ? $avatar : null,
                    'subject' => $msg->subject,
                    'content' => $msg->content,
                    'date' => $sentAt?->diffForHumans() ?? '',
                    'fullDate' => $sentAt?->translatedFormat('j F Y, H:i') ?? '',
                    'unread' => (bool) $msg->unread,
                    'workspace_name' => $msg->workspace?->name,
                    'invitation_id' => $msg->id,
                    'status' => $status,
                ];
            });
    @endphp

    <div
        x-data="{
            messages: @js($inboxMessages),
            searchQuery: '',
            activeMessage: null,
            messageOpen: false,
            responding: null,
            csrfToken: @js(csrf_token()),
            readUrl: @js(url('dashboard/inbox/read')),
            respondUrl: @js(route('inbox.invitation.respond', ['id' => '__ID__'])),

            get filteredMessages() {
                const query = this.searchQuery.trim().toLowerCase();
                if (query === '') return this.messages;
                return this.messages.filter((m) => [m.subject, m.sender, m.content].some((text) => String(text ?? '').toLowerCase().includes(query)));
            },

            openMessage(msg) {
                this.activeMessage = msg;
                this.messageOpen = true;
                if (! msg.unread) return;
                msg.unread = false;
                fetch(this.readUrl + '/' + msg.id, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                })
                    .then((response) => { if (! response.ok) msg.unread = true; })
                    .catch(() => { msg.unread = true; });
            },

            closeMessage() {
                if (this.responding) return;
                this.messageOpen = false;
            },

            respondInvitation(msg, response) {
                if (this.responding) return;
                this.responding = response;
                const form = document.getElementById('respond-invitation-form');
                form.action = this.respondUrl.replace('__ID__', msg.invitation_id);
                document.getElementById('invitation-response-value').value = response === 'declined' ? 'rejected' : 'accepted';
                form.submit();
            },
        }"
        x-on:keydown.escape.window="closeMessage()"
        x-on:pageshow.window="responding = null"
        class="lp-body mx-auto flex w-full max-w-6xl flex-col gap-8 pb-6"
    >
        {{-- Answers an invitation: respondInvitation() fills in the action URL and the response --}}
        <form id="respond-invitation-form" method="POST" action="" class="hidden">
            @csrf
            <input type="hidden" name="response" id="invitation-response-value" value="">
        </form>

        {{-- Stacks until lg: with the sidebar open on tablets, a search box beside the title would squeeze the description --}}
        <x-dash.page-header :title="$title" description="Undangan workspace, info pembayaran, dan kabar penting buat kamu." class="md:flex-col md:items-stretch lg:flex-row lg:items-end">
            @if ($inboxMessages->isNotEmpty())
                <x-slot:actions>
                    <div class="relative w-full sm:w-72">
                        <label for="inbox-search" class="sr-only">Cari pesan</label>
                        <x-dash.icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-500" />
                        <input
                            id="inbox-search"
                            type="text"
                            inputmode="search"
                            enterkeyhint="search"
                            autocomplete="off"
                            x-ref="search"
                            x-model="searchQuery"
                            x-on:keydown.escape="searchQuery = ''"
                            placeholder="Cari pesan…"
                            class="w-full rounded-lg border border-white/10 bg-white/[0.03] py-2 pl-9 pr-3 text-sm text-white placeholder:text-zinc-600 focus:border-violet-500/60 focus:outline-none focus:ring-2 focus:ring-violet-500/20"
                        >
                    </div>
                </x-slot:actions>
            @endif
        </x-dash.page-header>

        <x-dash.section :padded="false" aria-label="Daftar pesan" style="--d: .06s">
            <div class="p-2 sm:p-3">
                @if ($inboxMessages->isEmpty())
                    <x-dash.empty-state icon="inbox" title="Belum ada pesan" description="Pesan baru, seperti undangan workspace atau info pembayaran, bakal muncul di sini." :bordered="false" class="m-1" />
                @else
                    <ul role="list" class="flex flex-col gap-0.5">
                        <template x-for="msg in filteredMessages" :key="msg.id">
                            <li>
                                <button
                                    type="button"
                                    x-on:click="openMessage(msg)"
                                    class="group flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition-colors hover:bg-white/[0.04] sm:gap-4"
                                >
                                    {{-- Sender photo, or an icon for the kind of message --}}
                                    <template x-if="msg.photo">
                                        <img :src="msg.photo" alt="" loading="lazy" referrerpolicy="no-referrer" x-on:error="msg.photo = null" class="h-10 w-10 shrink-0 rounded-xl border border-white/10 object-cover">
                                    </template>
                                    <template x-if="! msg.photo">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border" :class="msg.tone" aria-hidden="true">
                                            <x-dash.icon name="user-plus" class="h-[18px] w-[18px]" x-show="msg.kind === 'invitation'" />
                                            <x-dash.icon name="receipt" class="h-[18px] w-[18px]" x-show="msg.kind === 'billing'" />
                                            <x-dash.icon name="message" class="h-[18px] w-[18px]" x-show="msg.kind === 'support'" />
                                            <x-dash.icon name="bell" class="h-[18px] w-[18px]" x-show="msg.kind === 'info'" />
                                        </span>
                                    </template>

                                    <span class="min-w-0 flex-1">
                                        <span class="flex min-w-0 items-center gap-2">
                                            <span x-show="msg.unread" class="h-2 w-2 shrink-0 rounded-full bg-violet-400">
                                                <span class="sr-only">Belum dibaca:</span>
                                            </span>
                                            <span class="min-w-0 truncate text-sm" :class="msg.unread ? 'font-medium text-white' : 'text-zinc-300'" x-text="msg.subject"></span>
                                        </span>
                                        <span class="mt-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-xs text-zinc-400">
                                            {{-- Sender and time stay on one line (the sender truncates), so the separator never dangles --}}
                                            <span class="flex min-w-0 max-w-full items-center gap-1.5">
                                                <span class="min-w-0 truncate" x-text="msg.sender"></span>
                                                <span class="shrink-0" aria-hidden="true">·</span>
                                                <span class="shrink-0" :title="msg.fullDate" x-text="msg.date"></span>
                                            </span>
                                            <x-dash.badge variant="amber" dot x-show="msg.status === 'pending'">Perlu dijawab</x-dash.badge>
                                            <x-dash.badge dot x-show="msg.status === 'expired'">Tidak berlaku</x-dash.badge>
                                        </span>
                                    </span>

                                    <span class="hidden h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-white/10 text-zinc-400 transition duration-300 group-hover:border-violet-500/40 group-hover:bg-violet-500/10 group-hover:text-violet-200 sm:flex" aria-hidden="true">
                                        <x-dash.icon name="chevron-right" class="h-4 w-4 transition-transform duration-300 group-hover:translate-x-0.5" />
                                    </span>
                                </button>
                            </li>
                        </template>
                    </ul>

                    <x-dash.empty-state icon="search" title="Pesan nggak ditemukan" description="Coba kata kunci lain." :bordered="false" class="m-1" x-show="filteredMessages.length === 0" x-cloak>
                        <x-dash.button variant="ghost" size="sm" icon="x" x-on:click="searchQuery = ''; $refs.search.focus()">Hapus pencarian</x-dash.button>
                    </x-dash.empty-state>
                @endif
            </div>
        </x-dash.section>

        {{-- Message detail. Kept outside the revealed blocks so "fixed" stays relative to the viewport. --}}
        <div
            x-show="messageOpen"
            x-cloak
            x-transition.opacity
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
        >
            <div class="absolute inset-0" x-on:click="closeMessage()" aria-hidden="true"></div>

            <div
                x-show="messageOpen"
                x-transition
                x-trap="messageOpen"
                role="dialog"
                aria-modal="true"
                aria-labelledby="inbox-message-subject"
                class="relative flex max-h-[85vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#100f1b] shadow-2xl"
            >
                <template x-if="activeMessage">
                    <div class="contents">
                        <div class="flex shrink-0 items-start justify-between gap-4 border-b border-white/5 px-6 py-4">
                            <h2 id="inbox-message-subject" class="lp-heading-font min-w-0 break-words pt-1 text-lg font-medium leading-snug text-white" x-text="activeMessage.subject"></h2>
                            <button type="button" x-on:click="closeMessage()" :disabled="responding !== null" aria-label="Tutup pesan" class="-mr-2 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-white/[0.05] hover:text-white disabled:pointer-events-none disabled:opacity-50">
                                <x-dash.icon name="x" class="h-5 w-5" />
                            </button>
                        </div>

                        <div class="custom-scrollbar min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain p-6">
                            <div class="flex items-center gap-3">
                                <template x-if="activeMessage.photo">
                                    <img :src="activeMessage.photo" alt="" referrerpolicy="no-referrer" x-on:error="activeMessage.photo = null" class="h-10 w-10 shrink-0 rounded-xl border border-white/10 object-cover">
                                </template>
                                <template x-if="! activeMessage.photo">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border" :class="activeMessage.tone" aria-hidden="true">
                                        <x-dash.icon name="user-plus" class="h-[18px] w-[18px]" x-show="activeMessage.kind === 'invitation'" />
                                        <x-dash.icon name="receipt" class="h-[18px] w-[18px]" x-show="activeMessage.kind === 'billing'" />
                                        <x-dash.icon name="message" class="h-[18px] w-[18px]" x-show="activeMessage.kind === 'support'" />
                                        <x-dash.icon name="bell" class="h-[18px] w-[18px]" x-show="activeMessage.kind === 'info'" />
                                    </span>
                                </template>
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-medium text-white" x-text="activeMessage.sender"></p>
                                    <p class="text-xs text-zinc-400" x-text="activeMessage.fullDate"></p>
                                </div>
                            </div>

                            <template x-if="activeMessage.type === 'invitation'">
                                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-white/10 bg-white/[0.02] p-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-violet-500/20 bg-violet-500/10 text-violet-300" aria-hidden="true">
                                            <x-dash.icon name="layers" class="h-4 w-4" />
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-medium text-white" x-text="activeMessage.workspace_name || 'Workspace sudah dihapus'"></p>
                                            <p class="text-xs text-zinc-400">Workspace tujuan undangan</p>
                                        </div>
                                    </div>
                                    <x-dash.badge variant="amber" dot x-show="activeMessage.status === 'pending'">Perlu dijawab</x-dash.badge>
                                    <x-dash.badge variant="emerald" dot x-show="activeMessage.status === 'accepted'">Diterima</x-dash.badge>
                                    <x-dash.badge dot x-show="activeMessage.status === 'rejected'">Ditolak</x-dash.badge>
                                    <x-dash.badge dot x-show="activeMessage.status === 'expired'">Tidak berlaku</x-dash.badge>
                                </div>
                            </template>

                            <p class="whitespace-pre-line break-words text-sm leading-relaxed text-zinc-300" x-text="activeMessage.content"></p>
                        </div>

                        <template x-if="activeMessage.type === 'invitation' && activeMessage.status === 'pending'">
                            <div class="flex shrink-0 flex-col-reverse gap-2 border-t border-white/5 px-6 py-4 sm:flex-row sm:justify-end">
                                <x-dash.button variant="secondary" icon="x" class="w-full sm:w-auto" x-on:click="respondInvitation(activeMessage, 'declined')" x-bind:disabled="responding !== null">
                                    <span x-text="responding === 'declined' ? 'Memproses…' : 'Tolak'">Tolak</span>
                                </x-dash.button>
                                <x-dash.button variant="primary" icon="check" class="w-full sm:w-auto" x-on:click="respondInvitation(activeMessage, 'accepted')" x-bind:disabled="responding !== null">
                                    <span x-text="responding === 'accepted' ? 'Memproses…' : 'Terima undangan'">Terima undangan</span>
                                </x-dash.button>
                            </div>
                        </template>

                        {{-- An answer from the team: a follow-up goes through the form in the help popup --}}
                        <template x-if="activeMessage.kind === 'support'">
                            <div class="flex shrink-0 justify-end border-t border-white/5 px-6 py-4">
                                <x-dash.button icon="message" x-on:click="closeMessage(); activeHelpTab = 'ask'; helpModalOpen = true">Tanya lagi</x-dash.button>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
@endsection
