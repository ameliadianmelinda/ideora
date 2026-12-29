<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectScreen;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Project Studio: the chat + preview workspace shown after a PRD is generated.
 * Holds the token rules, the UI generation calls and the HTML helpers. The UI prompts
 * themselves (shared design standards + per-project direction) come from UiDesignSystem.
 */
class ProjectStudio
{
    /** Tokens for one AI change request sent from the chat. */
    public const EDIT_COST = 5;

    /** Tokens for generating a UI prototype. The first generation of every project is free. */
    public const UI_COST = 10;

    public static function uiCost(Project $project): int
    {
        return (int) $project->ui_generation_count === 0 ? 0 : self::UI_COST;
    }

    /**
     * Suggest "mobile" when the tech stack points to a native/mobile app, otherwise "web".
     */
    public static function recommendedPlatform(Project $project): string
    {
        $stack = $project->techStacks->map(fn ($tech) => $tech->layer . ' ' . $tech->name)->implode(' ');

        return preg_match('/flutter|react\s*native|kotlin|swift|android|\bios\b|expo|ionic|mobile/i', $stack) ? 'mobile' : 'web';
    }

    public static function platformLabel(string $platform): string
    {
        return $platform === 'mobile' ? 'Mobile' : 'Web';
    }

    /**
     * First messages of a conversation: the user's idea (when known), a summary of what was
     * generated and an offer to generate the UI prototype.
     */
    public static function seedConversation(Project $project, ?string $idea = null, ?int $userId = null): void
    {
        $project->loadMissing(['techStacks', 'milestones', 'roadmaps', 'dbSchemas']);

        if (trim((string) $idea) !== '') {
            $project->messages()->create([
                'user_id' => $userId ?? $project->user_id,
                'role' => 'user',
                'content' => Str::limit(trim($idea), 2000),
            ]);
        }

        $project->messages()->create([
            'role' => 'assistant',
            'content' => self::summary($project),
            'meta' => ['type' => 'summary'],
        ]);

        if (! $project->screens()->exists()) {
            self::offerUi($project);
        }
    }

    public static function summary(Project $project): string
    {
        // Work plans with milestones count tasks; older projects keep "langkah roadmap"
        $roadmap = $project->milestones->isNotEmpty()
            ? $project->roadmaps->count() . ' task roadmap dalam ' . $project->milestones->count() . ' milestone'
            : $project->roadmaps->count() . ' langkah roadmap';

        return "Proyek \"{$project->title}\" sudah siap! Aku sudah menyusun PRD, "
            . $project->techStacks->count() . ' teknologi, '
            . $project->dbSchemas->count() . ' tabel database, dan '
            . $roadmap . ". Hasilnya sudah bisa kamu cek.\n\n"
            . 'Mau ada yang diubah? Ketik saja di bawah, atau pilih salah satu ide perubahan di atas kolom chat.';
    }

    // ------------------------------------------------------------------
    // Chat suggestions
    // ------------------------------------------------------------------

    /** Shown when a project has no ideas of its own yet (projects made before the AI wrote them). */
    public const GENERAL_SUGGESTIONS = [
        'Sederhanakan MVP biar bisa rilis lebih cepat',
        'Cari opsi hosting dan layanan yang lebih hemat',
        'Pecah task di roadmap jadi lebih kecil',
    ];

    /**
     * The change ideas shown above the chat input: the project's own (written by the AI) or the general ones.
     *
     * @return array<int, string>
     */
    public static function chatSuggestions(Project $project): array
    {
        return self::cleanSuggestions($project->chat_suggestions) ?: self::GENERAL_SUGGESTIONS;
    }

    /**
     * Clean up the "next_suggestions" of an AI answer: plain one-line requests the user can send as-is,
     * without list markers, quotes or a final period. At most 3, no duplicates, overly long ones dropped.
     *
     * @return array<int, string>
     */
    public static function cleanSuggestions(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/\R/u', $raw) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $clean = [];
        foreach ($raw as $item) {
            if (! is_string($item)) {
                continue;
            }
            $text = preg_replace('/\s+/u', ' ', $item) ?? '';
            $text = preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $text) ?? '';
            $text = trim($text, " \t\"'“”‘’");
            $text = rtrim($text, '.!; ');
            $length = mb_strlen($text);
            if ($length < 6 || $length > 90) {
                continue;
            }
            $text = mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
            $clean[mb_strtolower($text)] ??= $text;
            if (count($clean) === 3) {
                break;
            }
        }

        return array_values($clean);
    }

    public static function offerUi(Project $project): void
    {
        $platform = self::recommendedPlatform($project);

        $project->messages()->create([
            'role' => 'assistant',
            'content' => 'Mau sekalian aku buatkan tampilannya? Hasilnya berupa prototype yang bisa diklik, lengkap dengan kodenya. '
                . 'Untuk proyek ini aku sarankan versi ' . self::platformLabel($platform) . '.',
            'meta' => ['type' => 'ui_offer', 'recommended' => $platform],
        ]);
    }

    // ------------------------------------------------------------------
    // Tokens
    // ------------------------------------------------------------------

    /**
     * Atomically take tokens from a workspace. Returns false when the balance is too low.
     */
    public static function charge(Workspace $workspace, int $amount, string $type, string $description, ?int $userId): bool
    {
        if ($amount <= 0) {
            return true;
        }

        $updated = Workspace::whereKey($workspace->id)
            ->where('tokens_balance', '>=', $amount)
            ->decrement('tokens_balance', $amount);

        if (! $updated) {
            return false;
        }

        WorkspaceTransaction::create([
            'workspace_id' => $workspace->id,
            'user_id' => $userId,
            'type' => $type,
            'amount' => -$amount,
            'description' => Str::limit($description, 250),
        ]);

        return true;
    }

    public static function refund(Workspace $workspace, int $amount, string $description, ?int $userId): void
    {
        if ($amount <= 0) {
            return;
        }

        Workspace::whereKey($workspace->id)->increment('tokens_balance', $amount);

        WorkspaceTransaction::create([
            'workspace_id' => $workspace->id,
            'user_id' => $userId,
            'type' => 'refund',
            'amount' => $amount,
            'description' => Str::limit($description, 250),
        ]);
    }

    // ------------------------------------------------------------------
    // AI: screen plan and screen code
    // ------------------------------------------------------------------

    /**
     * Ask the AI which screens the prototype needs and which design direction fits the product.
     * The prompt is built by UiDesignSystem from resources/prompts/ui/plan.md.
     *
     * @return array ['theme' => string, 'style' => array, 'screens' => array<int, array{slug: string, name: string, description: string}>] | ['error' => string]
     */
    public static function planScreens(Project $project, string $platform, array $preferences = []): array
    {
        $result = AIService::retry(fn () => AIService::complete(UiDesignSystem::planPrompt($project, $platform, $preferences), true, 120));
        if (isset($result['error'])) {
            return ['error' => $result['error']];
        }

        $max = (int) config('ui_generation.max_screens', 5);
        $screens = [];
        $seen = [];
        foreach (($result['data']['screens'] ?? []) as $screen) {
            if (! is_array($screen)) {
                continue;
            }
            $name = Str::limit(trim((string) ($screen['name'] ?? '')), 60, '');
            $slug = Str::limit(Str::slug((string) ($screen['slug'] ?? $name)), 40, '');
            if ($name === '' || $slug === '' || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $screens[] = [
                'slug' => $slug,
                'name' => $name,
                'description' => Str::limit(trim((string) ($screen['description'] ?? '')), 300),
            ];
            if (count($screens) >= $max) {
                break;
            }
        }

        if ($screens === []) {
            return ['error' => 'AI belum berhasil menyusun daftar layar. Coba lagi ya.'];
        }

        // The design direction is validated against config/ui_generation.php and the user's choices
        // win over the AI's proposal (older answers only had primary_color)
        $design = $result['data']['design'] ?? ['primary' => $result['data']['primary_color'] ?? null];
        $style = UiDesignSystem::applyPreferences(is_array($design) ? $design : [], $preferences);

        return [
            'theme' => $style['primary'],
            'style' => $style,
            'screens' => $screens,
        ];
    }

    /**
     * Generate the HTML + Tailwind markup of one screen. The prompt (shared design standards plus the
     * project's design direction) is built by UiDesignSystem from resources/prompts/ui/screen.md.
     * With $change, a screen that already has code is edited instead of designed from scratch.
     * Needs $project->screens and $project->dbSchemas.columns loaded.
     *
     * @return array ['code' => string] | ['error' => string]
     */
    public static function buildScreen(Project $project, ProjectScreen $screen, string $change = ''): array
    {
        $revise = $change !== '' && filled($screen->code);
        $prompt = $revise
            ? UiDesignSystem::revisePrompt($project, $screen, $change)
            : UiDesignSystem::screenPrompt($project, $screen);

        // The AI gateway sometimes times out, returns a 5xx or cuts the answer off: up to three attempts,
        // but no new one after 200 seconds (generateScreen allows 420 for the whole request)
        $started = time();
        $mobile = $project->ui_platform === 'mobile';
        for ($attempt = 1; ; $attempt++) {
            $result = self::requestScreen($prompt, $revise ? (string) $screen->code : null);
            if (isset($result['code']) && $mobile && $attempt < 3 && self::drawsDevice($result['code'])) {
                $result = ['error' => 'AI ikut menggambar bingkai HP.'];
                $prompt .= "\n\nIMPORTANT: your previous answer drew a phone frame or status bar. Leave them out completely.";
            } elseif (isset($result['error']) && $revise && str_contains($change, self::CONVERT)) {
                // Rewriting a long web page is slow and gets cut off: design the screen anew for this platform, compactly
                $prompt = UiDesignSystem::screenPrompt($project, $screen)
                    . "\n\nThis screen replaces an older version. Also apply these requests:\n{$change}\nKeep the whole markup under 9000 characters.";
            }
            if (! isset($result['error']) || $attempt === 3 || self::isBlocked($result['error']) || time() - $started > 200) {
                return $result;
            }
            Log::warning("Screen \"{$screen->slug}\" attempt {$attempt} failed, trying again: {$result['error']}");
            if (self::isTransientError($result['error'])) {
                sleep(2);
            }
        }
    }

    /**
     * The markup contains its own phone: a status bar clock such as "9:41" or a thick rounded bezel.
     * The preview (resources/js/screen-preview.js) also removes what slips through.
     */
    public static function drawsDevice(string $code): bool
    {
        return (bool) preg_match('/>\s*0?9[:.]41\s*</', $code)
            || (bool) preg_match('/class="(?=[^"]*\bborder-(?:8|\[(?:[6-9]|1\d)px\]))(?=[^"]*\brounded-\[(?:[2-4](?:\.\d+)?rem|[3-6]\dpx)\])[^"]*"/', $code);
    }

    /**
     * One attempt at the markup of a screen. $current is the existing markup when the screen is edited.
     */
    protected static function requestScreen(string $prompt, ?string $current): array
    {
        $result = AIService::complete($prompt, false, 180);
        if (isset($result['error'])) {
            return ['error' => $result['error']];
        }

        $code = self::extractMarkup($result['text']);
        if (mb_strlen($code) < 200 || ! str_contains($code, '<')) {
            return ['error' => 'Kode tampilan dari AI tidak lengkap. Coba buat ulang layar ini ya.'];
        }
        // Never keep an answer that was cut off, or an edit that changed nothing
        $open = preg_match_all('/<(div|main|section)\b/i', $code) - preg_match_all('#</(div|main|section)>#i', $code);
        $cut = ! str_contains($result['text'], 'HTML>>>') && (! str_ends_with(rtrim($code), '>') || $open > 1);
        if ($cut || $code === $current) {
            return ['error' => 'Perubahan layar dari AI tidak lengkap. Coba lagi ya.'];
        }

        return ['code' => $code];
    }

    /**
     * Apply the "ui_design" and "ui_changes" of a chat change (see ProjectSpecPrompt::uiRules).
     * Colours and fonts are swapped right away in every screen. "ui_platform" (web to mobile or back) and
     * "ui_all" change every screen. $request is what the user typed. Screens whose content changes become
     * "pending" and keep their old code, so they stay visible until generateScreen() has the new one.
     *
     * @return array{changed: bool, screens: array<int, string>} screens: id => what to change
     */
    public static function applyUiChange(Project $project, array $data, string $request = ''): array
    {
        $screens = $project->screens()->get();
        if ($screens->isEmpty()) {
            return ['changed' => false, 'screens' => []];
        }

        $todo = [];
        $changed = false;

        // 1. App-wide colours and font
        $old = UiDesignSystem::direction($project);
        $wanted = is_array($data['ui_design'] ?? null) ? $data['ui_design'] : [];
        $new = UiDesignSystem::resolveDirection(array_merge($old, array_intersect_key($wanted, array_flip(['primary', 'neutral', 'typography']))), $old['primary']);
        // An unknown value from the AI keeps the current look instead of the default one
        foreach (['neutral', 'typography'] as $key) {
            if (isset($wanted[$key]) && $new[$key] !== strtolower(trim((string) $wanted[$key]))) {
                $new[$key] = $old[$key];
            }
        }

        if ($new !== $old) {
            $changed = true;
            $choice = UiDesignSystem::preferences($project->ui_style['choice']['style'] ?? null, $new['primary']);
            $project->update(['ui_style' => $new + ['choice' => $choice], 'ui_theme' => $new['primary']]);

            $swap = array_filter([$old['primary'] => $new['primary'], $old['neutral'] => $new['neutral']], fn ($to, $from) => $to !== $from, ARRAY_FILTER_USE_BOTH);
            foreach ($screens as $screen) {
                if (blank($screen->code)) {
                    continue;
                }
                $code = self::swapColors($screen->code, $swap);
                if ($new['primary'] !== $old['primary'] && ! preg_match('/\b' . $new['primary'] . '-\d/', $code)) {
                    // The screen did not use the project's colour names: let the AI recolour it
                    $todo[$screen->id] = "Ganti warna utama layar ini menjadi {$new['primary']} (kelas Tailwind {$new['primary']}-*).";
                }
                $screen->code = $code;
                $screen->updated_at = now(); // new preview address, also when only the font changed
                $screen->save();
            }
        }

        // 2. Changes for the whole app: never leave it to the AI to list every screen
        $everywhere = Str::limit(trim(is_string($data['ui_all'] ?? null) ? $data['ui_all'] : ''), 1200);
        $current = $project->ui_platform === 'mobile' ? 'mobile' : 'web';
        $platform = $data['ui_platform'] ?? null;
        // Also when the project already has that platform: the user asks because screens still look wrong
        if (in_array($platform, ['web', 'mobile'], true)) {
            if ($platform !== $current) {
                $project->update(['ui_platform' => $platform]);
                $changed = true;
            }
            $everywhere = trim(self::convertInstruction($platform) . ' ' . $everywhere);
        }
        if ($everywhere === '' && ! empty($data['ui_changes']) && self::asksForEveryScreen($request)) {
            $everywhere = 'Terapkan permintaan pengguna di layar ini juga, dengan gaya yang sama seperti layar lain.';
        }
        if ($everywhere !== '') {
            foreach ($screens as $screen) {
                $todo[$screen->id] = trim(($todo[$screen->id] ?? '') . ' ' . $everywhere);
            }
        }

        // 3. Changes per screen
        $total = $screens->count();
        $max = (int) config('ui_generation.max_screens_total', 8);
        foreach (is_array($data['ui_changes'] ?? null) ? $data['ui_changes'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            $slug = Str::limit(Str::slug((string) ($item['slug'] ?? '')), 40, '');
            $change = Str::limit(trim((string) ($item['change'] ?? '')), 1200);
            $screen = $screens->firstWhere('slug', $slug);

            if ($screen && ($item['remove'] ?? false) === true) {
                if ($total > 1) {
                    $screen->delete();
                    $screens = $screens->reject(fn ($other) => $other->id === $screen->id);
                    unset($todo[$screen->id]);
                    $total--;
                    $changed = true;
                }
                continue;
            }
            if ($slug === '' || $change === '') {
                continue;
            }
            if (! $screen) {
                $name = Str::limit(trim((string) ($item['name'] ?? '')), 60, '');
                if ($name === '' || $total >= $max) {
                    continue;
                }
                $screens->push($project->screens()->create([
                    'slug' => $slug,
                    'name' => $name,
                    'description' => $change,
                    'sort_order' => (int) $screens->max('sort_order') + 1,
                    'status' => 'pending',
                ]));
                $todo[$screens->last()->id] = $change;
                $total++;
                continue;
            }
            if (blank($screen->code)) {
                // Not built yet: the change becomes part of its first version
                $screen->description = trim($screen->description . ' ' . $change);
            }
            $todo[$screen->id] = trim(($todo[$screen->id] ?? '') . ' ' . $change);
            $screen->save();
        }

        if ($todo !== []) {
            $project->screens()->whereKey(array_keys($todo))->update(['status' => 'pending', 'error' => null]);
        }
        $project->unsetRelation('screens');

        return ['changed' => $changed || $todo !== [], 'screens' => $todo];
    }

    /** Start of the instruction that moves a screen to the other platform, see UiDesignSystem::revisePrompt. */
    public const CONVERT = 'Convert this screen to a ';

    protected static function convertInstruction(string $platform): string
    {
        return self::CONVERT . ($platform === 'mobile'
            ? 'native mobile app screen (390px wide): remove the sidebar, the top menu and every multi-column desktop layout, use an app header and the shared bottom navigation, and turn tables into stacked list cards.'
            : 'desktop website screen (1280px wide): replace the bottom navigation with the shared web navigation and use the width with a multi-column layout.')
            . ' Keep the same features, copy and sample data.';
    }

    /**
     * "di semua layar", "seluruh halaman", "tiap frame": the request is about every screen.
     */
    public static function asksForEveryScreen(string $request): bool
    {
        return (bool) preg_match('/\b(semua|seluruh|keseluruhan|setiap|tiap)(nya)?\s+(\pL+\s+)?(layar|halaman|frame|tampilan|ui|page|screen|web|website|aplikasi)/iu', $request)
            && ! preg_match('/\b(jangan|bukan|kecuali)\b/iu', $request);
    }

    /**
     * Replace Tailwind colour names, e.g. ['teal' => 'blue'] turns bg-teal-600 into bg-blue-600.
     */
    public static function swapColors(string $code, array $swap): string
    {
        if ($swap === []) {
            return $code;
        }

        return preg_replace_callback(
            '/(?<=-)(' . implode('|', array_keys($swap)) . ')(?=-(?:50|[1-9]00|950)\b)/',
            fn ($match) => $swap[$match[1]],
            $code
        ) ?? $code;
    }

    /**
     * What the chat still asks for on a screen: every change that was not applied yet, oldest first.
     */
    public static function pendingChange(Project $project, ProjectScreen $screen): string
    {
        return $project->messages()->where('role', 'assistant')->get()
            ->filter(fn ($message) => isset($message->meta['screens'][$screen->id]))
            ->map(fn ($message) => '- ' . $message->meta['screens'][$screen->id]
                . (filled($message->meta['request'] ?? null) ? "\n  (the user's own words: \"{$message->meta['request']}\")" : ''))
            ->implode("\n");
    }

    /**
     * Forget the open changes of a screen once they are applied.
     */
    public static function closeChange(Project $project, ProjectScreen $screen): void
    {
        foreach ($project->messages()->where('role', 'assistant')->get() as $message) {
            if (isset($message->meta['screens'][$screen->id])) {
                $meta = $message->meta;
                unset($meta['screens'][$screen->id]);
                $message->update(['meta' => $meta]);
            }
        }
    }

    /**
     * A chat request that only names a new main colour and/or font for the whole app, such as "ubah warna
     * webnya jadi pink", or only asks for the other platform ($platform is the current one). It needs no AI, so it is instant and works when the AI server is out of reach.
     * Any other word (a button, a screen, "gelap") returns null and the AI handles the request.
     *
     * @return array|null the same shape as the AI answer
     */
    public static function plainLookRequest(string $text, string $platform = 'web'): ?array
    {
        // "Ubah layout website jadi mobile apps": the instruction for the screens is always the same
        $target = match (true) {
            (bool) preg_match('/^[^,.]*\b(layout\w*|tampilan\w*|desain\w*|ui|uinya|web|webnya|website\w*)\b[^,.]*\b(jadi|menjadi|ke)\s+(versi\s+|bentuk\s+|tampilan\s+|aplikasi\s+)?(mobile|hp|android)(\s+(app|apps|aplikasi))?(\s+(ya+|dong|deh|aja|saja))*\W*$/iu', $text) => 'mobile',
            (bool) preg_match('/^[^,.]*\b(layout\w*|tampilan\w*|desain\w*|ui|uinya|mobile)\b[^,.]*\b(jadi|menjadi|ke)\s+(versi\s+|bentuk\s+|tampilan\s+)?(web|website|desktop)(\s+(ya+|dong|deh|aja|saja))*\W*$/iu', $text) => 'web',
            default => null,
        };
        if ($target !== null && $target !== $platform && ! preg_match('/\b(jangan|dan|sama|trs|terus|tambah\w*|hapus\w*)\b/iu', $text)) {
            return [
                'ui_only' => true,
                'ui_platform' => $target,
                'change_summary' => 'Oke, semua layar aku ubah ke bentuk ' . ($target === 'mobile' ? 'aplikasi mobile' : 'website') . '. Fitur dan datanya tetap sama.',
            ];
        }

        $rest = ' ' . trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($text)) ?? '') . ' ';
        $design = [];
        $labels = [];
        foreach (['primary' => 'chat_colors', 'typography' => 'chat_fonts'] as $key => $list) {
            foreach (config("ui_generation.{$list}") as $word => $value) {
                if (! str_contains($rest, " {$word} ")) {
                    continue;
                }
                if (isset($design[$key])) {
                    return null; // two colours or fonts: "dari biru ke hijau", "biru dan hijau"
                }
                $design[$key] = $value;
                $labels[$key] = $key === 'primary' ? $word : config("ui_generation.typography.{$value}.sans");
                $rest = str_replace(" {$word} ", ' ', $rest);
            }
        }

        $filler = 'ubah|ubahin|ubahkan|rubah|ganti|gantiin|gantikan|perbaiki|benerin|bikin|buat|buatkan|jadikan|jadi|menjadi|pakai|pake|gunakan|coba|tolong|mau|aku|saya|bisa|ga|gak|ya|yaa|dong|deh|nya|ini|itu|yang|ke|dengan|dan|sama|serta|warna|warnanya|warnain|utama|font|fontnya|tema|temanya|huruf|hurufnya|desain|desainnya|design|designnya|tampilan|tampilannya|ui|uinya|web|webnya|website|websitenya|aplikasi|aplikasinya|semua|seluruh|layar|layarnya|halaman';
        if ($design === [] || trim(preg_replace('/\b(' . $filler . ')\b/u', '', $rest) ?? 'x') !== '') {
            return null;
        }

        $parts = array_filter([
            isset($labels['primary']) ? "warna utamanya jadi {$labels['primary']}" : null,
            isset($labels['typography']) ? "fontnya jadi {$labels['typography']}" : null,
        ]);

        return [
            'ui_only' => true,
            'ui_design' => $design,
            'change_summary' => 'Sudah aku ubah: ' . implode(' dan ', $parts) . ' di semua layar.',
        ];
    }

    /**
     * An AI error for the pop-ups: the cause the user can fix, otherwise the original message.
     */
    public static function readableError(string $error): string
    {
        $hint = self::failureHint($error);

        return $hint === 'Coba kirim lagi ya.' ? $error : $hint;
    }

    /**
     * What the user can do about a failed change, without showing the technical error.
     */
    public static function failureHint(string $error): string
    {
        return match (true) {
            str_contains($error, 'berkas .env') => 'API key AI belum diisi di file .env laptop ini.',
            // 5/6/7: server not found or refused, 35/60: the network (e.g. an office or school firewall) intercepts the connection
            (bool) preg_match('/cURL error (5|6|7|35|56|60)\b/', $error) => 'Server AI tidak bisa dihubungi dari jaringan ini. Coba ganti internet, misalnya ke hotspot HP, lalu coba lagi.',
            self::isTransientError($error) => 'Server AI lagi sibuk atau lambat. Tunggu sebentar, lalu coba lagi.',
            str_contains($error, 'bagian tampilan') => 'Coba sebutkan layar atau bagian yang mau diubah.',
            default => 'Coba kirim lagi ya.',
        };
    }

    /**
     * The AI server cannot be reached at all from here (firewall, no internet, no API key): trying again is useless.
     */
    public static function isBlocked(string $error): bool
    {
        return (bool) preg_match('/cURL error (5|6|7|60)\b|berkas \.env/', $error);
    }

    public static function isTransientError(string $error): bool
    {
        return (bool) preg_match('/timeout|timed out|bad_gateway|gateway|overloaded|unavailable|rate.?limit|\b(429|500|502|503|504|52\d)\b|cURL error (28|35|52|56)\b/i', $error);
    }

    /**
     * Take the markup between the <<<HTML / HTML>>> markers (or the body of a full document) and clean it.
     */
    public static function extractMarkup(string $text): string
    {
        if (preg_match('/<<<HTML\s*(.*?)\s*(?:HTML>>>|$)/s', $text, $matches)) {
            $text = $matches[1];
        }

        $text = preg_replace('/^```[a-z]*\s*|\s*```$/i', '', trim($text)) ?? $text;

        if (preg_match('/<body[^>]*>(.*?)(?:<\/body>|$)/is', $text, $matches)) {
            $text = $matches[1];
        }

        return self::polishMarkup(self::sanitizeMarkup($text));
    }

    /**
     * Small fixes on AI markup: Tailwind v3 gradient names become v4 names and Unsplash photos
     * outside the verified library (made-up IDs would show a broken image) become a stock photo.
     */
    public static function polishMarkup(string $html): string
    {
        $html = str_replace('bg-gradient-to-', 'bg-linear-to-', $html);

        $known = UiDesignSystem::photoIds();

        return preg_replace_callback(
            '#https://images\.unsplash\.com/photo-([0-9a-f]+-[0-9a-f]+)([^"\'\s)]*)#i',
            fn ($match) => in_array($match[1], $known, true)
                ? $match[0]
                : 'https://picsum.photos/seed/' . substr(md5($match[1]), 0, 8) . '/600/400',
            $html
        ) ?? $html;
    }

    /**
     * Remove executable parts from AI markup. The sandboxed preview iframe is the real security
     * boundary; this keeps the copied code clean as well.
     */
    public static function sanitizeMarkup(string $html): string
    {
        $tags = 'script|style|iframe|frame|object|embed|link|meta|base|html|head';
        $html = preg_replace('#<(' . $tags . ')\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
        $html = preg_replace('#</?(' . $tags . '|body)\b[^>]*>#is', '', $html) ?? '';
        $html = preg_replace('#\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? '';
        $html = preg_replace('#\s(href|src|action|formaction|xlink:href)\s*=\s*(["\'])\s*(?:javascript|vbscript|data:text/html)[^"\']*\2#i', ' $1=$2#$2', $html) ?? '';

        return trim($html);
    }

    /** Content Security Policy of the preview page: inline scripts + font CDN only, no network access. */
    public const PREVIEW_CSP = "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline' https://fonts.bunny.net; font-src https://fonts.bunny.net data:; img-src data: https:; connect-src 'none'; form-action 'none'; base-uri 'none'";

    /** Part of the preview address: browsers keep a screen for a day, a changed script gets a new address. */
    public static function previewVersion(ProjectScreen $screen): string
    {
        return $screen->updated_at?->timestamp . '-' . max(filemtime(resource_path('js/screen-preview.js')), filemtime(__FILE__));
    }

    /**
     * HTML document for the sandboxed preview iframe, with the fonts of the project's design direction.
     * resources/js/screen-preview.js makes it clickable: links to other screens, tabs, filters and steppers.
     * Tailwind is part of the page (no CDN), and a spinner covers the markup until its styles are applied.
     */
    public static function previewDocument(string $markup, ?array $style = null): string
    {
        return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta http-equiv="Content-Security-Policy" content="' . self::PREVIEW_CSP . '">'
            . '<style>html:not(.ideora-ready) body{visibility:hidden}'
            . 'html:not(.ideora-ready)::before{content:"";position:fixed;left:50%;top:50%;width:36px;height:36px;margin:-18px;box-sizing:border-box;border:3px solid #ddd6fe;border-top-color:#7f22fe;border-radius:50%;animation:ideora-spin .8s linear infinite}'
            . '@keyframes ideora-spin{to{transform:rotate(360deg)}}</style>'
            . '<style type="text/tailwindcss">' . UiDesignSystem::tailwindTheme($style) . '</style>'
            . '<script>' . file_get_contents(resource_path('js/preview-lib/tailwind-browser.js')) . '</script>'
            // The fonts load in the background, a slow font server never holds up the screen
            . '<link rel="stylesheet" media="print" onload="this.media=\'all\'" href="' . e(UiDesignSystem::fontsUrl($style)) . '">'
            . '<style>a,button{cursor:pointer}body{-webkit-font-smoothing:antialiased}*{scrollbar-width:none}*::-webkit-scrollbar{display:none}</style>'
            . '</head><body>' . $markup
            . '<script>' . file_get_contents(resource_path('js/screen-preview.js')) . '</script>'
            . '</body></html>';
    }
}
