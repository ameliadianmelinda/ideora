<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectScreen;
use App\Models\Workspace;
use App\Models\WorkspaceTransaction;
use Illuminate\Support\Str;

/**
 * Project Studio: the chat + preview workspace shown after a PRD is generated.
 * Holds the token rules, the UI generation calls and the HTML helpers. The UI prompts
 * themselves (shared design standards + per-project direction) come from UiDesignSystem.
 */
class ProjectStudio
{
    /** Tokens for one AI change request sent from the chat. */
    public const EDIT_COST = 10;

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
        $result = AIService::complete(UiDesignSystem::planPrompt($project, $platform, $preferences), true, 120);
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
     * Needs $project->screens and $project->dbSchemas.columns loaded.
     *
     * @return array ['code' => string] | ['error' => string]
     */
    public static function buildScreen(Project $project, ProjectScreen $screen): array
    {
        $prompt = UiDesignSystem::screenPrompt($project, $screen);
        $result = AIService::complete($prompt, false, 180);

        // The AI gateway sometimes times out or returns a 5xx: try once more before giving up
        if (isset($result['error']) && self::isTransientError($result['error'])) {
            sleep(2);
            $result = AIService::complete($prompt, false, 180);
        }
        if (isset($result['error'])) {
            return ['error' => $result['error']];
        }

        $code = self::extractMarkup($result['text']);
        if (mb_strlen($code) < 200 || ! str_contains($code, '<')) {
            return ['error' => 'Kode tampilan dari AI tidak lengkap. Coba buat ulang layar ini ya.'];
        }

        return ['code' => $code];
    }

    public static function isTransientError(string $error): bool
    {
        return (bool) preg_match('/timeout|timed out|bad_gateway|gateway|overloaded|unavailable|rate.?limit|\b(429|500|502|503|504)\b|cURL error 28/i', $error);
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

    /** Content Security Policy of the preview page: Tailwind + font CDN only, no network access. */
    public const PREVIEW_CSP = "default-src 'none'; script-src 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'unsafe-inline' https://fonts.bunny.net; font-src https://fonts.bunny.net data:; img-src data: https:; connect-src 'none'; form-action 'none'; base-uri 'none'";

    protected const TAILWIND_CDN = 'https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4.1.13';

    /**
     * HTML document for the sandboxed preview iframe, with the fonts of the project's design direction.
     * A tiny script turns <a href="#screen:slug"> clicks into navigation messages for the studio and
     * reports the page background so the phone frame can match it.
     */
    public static function previewDocument(string $markup, ?array $style = null): string
    {
        return '<!doctype html><html lang="id"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta http-equiv="Content-Security-Policy" content="' . self::PREVIEW_CSP . '">'
            . '<script src="' . self::TAILWIND_CDN . '"></script>'
            . '<link rel="stylesheet" href="' . e(UiDesignSystem::fontsUrl($style)) . '">'
            . '<style type="text/tailwindcss">' . UiDesignSystem::tailwindTheme($style) . '</style>'
            . '<style>body{-webkit-font-smoothing:antialiased}*{scrollbar-width:none}*::-webkit-scrollbar{display:none}</style>'
            . '</head><body>' . $markup
            . '<script>document.addEventListener("click",function(e){var a=e.target.closest("a");if(!a)return;e.preventDefault();var h=a.getAttribute("href")||"";if(h.indexOf("#screen:")===0){parent.postMessage({type:"ideora-nav",slug:h.slice(8)},"*");}});document.addEventListener("submit",function(e){e.preventDefault();});'
            . 'function bjBg(){var el=document.body.firstElementChild;if(el){parent.postMessage({type:"ideora-bg",color:getComputedStyle(el).backgroundColor},"*");}}window.addEventListener("load",function(){setTimeout(bjBg,150);setTimeout(bjBg,1200);});</script>'
            . '</body></html>';
    }
}
