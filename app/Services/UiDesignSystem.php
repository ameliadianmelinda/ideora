<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectScreen;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Single source of the UI prototype prompts.
 *
 * Every plan and every screen request is assembled here from:
 * - resources/prompts/ui/standards.md  shared design quality standards (sent with every screen)
 * - resources/prompts/ui/plan.md       screen plan + per-project design direction
 * - resources/prompts/ui/screen.md     one screen, with the project's direction and the standards
 * - resources/prompts/ui/layout-*.md   platform layout rules
 * - config/ui_generation.php           allowed direction options and the photo library
 *
 * The design direction (palette, typography, shape, density, imagery) is chosen per project by the
 * AI during planning, validated here and stored in projects.ui_style, so all screens of a project
 * share one identity while different products look different.
 */
class UiDesignSystem
{
    /** @var array<string, string> */
    protected static array $templates = [];

    // ------------------------------------------------------------------
    // Prompts
    // ------------------------------------------------------------------

    public static function planPrompt(Project $project, string $platform, array $preferences = []): string
    {
        $config = config('ui_generation');
        $preferences = self::preferences($preferences['style'] ?? null, $preferences['color'] ?? null);

        return self::render('plan', [
            'preferences' => self::preferencesBlock($preferences),
            'platform_label' => self::platformLabel($platform),
            'title' => $project->title,
            'description' => (string) $project->description,
            'tables' => $project->dbSchemas->pluck('table_name')->filter()->implode(', ') ?: '-',
            'prd' => self::prdSummary($project->prd_markdown, 4500),
            'max_screens' => $config['max_screens'],
            'palettes' => implode(', ', $config['palettes']),
            'neutrals' => implode(', ', $config['neutrals']),
            'typography_options' => collect($config['typography'])
                ->map(fn ($type, $key) => "  - {$key}: {$type['sans']}" . ($type['display'] !== $type['sans'] ? " with {$type['display']} display" : '') . " (fits {$type['fits']})")
                ->implode("\n"),
        ]);
    }

    public static function screenPrompt(Project $project, ProjectScreen $screen): string
    {
        $platform = $project->ui_platform === 'mobile' ? 'mobile' : 'web';
        $direction = self::direction($project);
        $tokens = self::tokens($direction, $platform);
        $typography = self::typography($direction);

        return self::render('screen', [
            'platform_label' => self::platformLabel($platform),
            'title' => $project->title,
            'screen_name' => $screen->name,
            'screen_description' => (string) $screen->description,
            'description' => (string) $project->description,
            'prd' => self::prdSummary($project->prd_markdown, 3500),
            'tables' => $project->dbSchemas
                ->map(fn ($table) => '- ' . $table->table_name . ': ' . $table->columns->pluck('name')->implode(', '))
                ->implode("\n") ?: '-',
            'screens' => $project->screens
                ->map(fn ($item) => '- #screen:' . $item->slug . ' -> ' . $item->name)
                ->implode("\n"),
            'direction' => self::directionBlock($direction, $tokens, $typography),
            'layout' => self::render('layout-' . $platform, $tokens),
            'navigation' => self::navigationRule($project, $screen, $platform, $tokens),
            'standards' => self::standards(),
            'imagery' => self::imageryBlock($direction, $tokens),
            'examples' => self::examples($direction, $tokens, $platform),
            'font_sans' => $typography['sans'],
            'font_display' => $typography['display'],
            'font_mono' => isset($typography['mono']) ? ', font-mono is ' . $typography['mono'] : '',
        ]);
    }

    /**
     * Prompt that applies a change from the chat to a screen that already exists.
     */
    public static function revisePrompt(Project $project, ProjectScreen $screen, string $change): string
    {
        $platform = $project->ui_platform === 'mobile' ? 'mobile' : 'web';
        $direction = self::direction($project);
        $tokens = self::tokens($direction, $platform);
        $typography = self::typography($direction);

        return self::render('revise', [
            'platform_label' => self::platformLabel($platform),
            'title' => $project->title,
            'screen_name' => $screen->name,
            'change' => $change,
            'screens' => $project->screens
                ->map(fn ($item) => '- #screen:' . $item->slug . ' -> ' . $item->name)
                ->implode("\n"),
            'direction' => self::directionBlock($direction, $tokens, $typography),
            // Moving to the other platform: the same layout and navigation rules as for a new screen
            'layout' => str_contains($change, ProjectStudio::CONVERT)
                ? "PLATFORM LAYOUT (the old layout is replaced by this one)\n" . self::render('layout-' . $platform, $tokens) . "\n- " . self::navigationRule($project, $screen, $platform, $tokens) . "\n\n"
                : '',
            'font_sans' => $typography['sans'],
            'font_display' => $typography['display'],
            'font_mono' => isset($typography['mono']) ? ', font-mono is ' . $typography['mono'] : '',
            'code' => (string) $screen->code,
        ]);
    }

    /**
     * The parts of the PRD that matter for screens, within $limit characters. The PRD follows a
     * standard with 11 sections, so cutting it from the start would drop the features. Sections are
     * picked by heading in this order: functional requirements/features, roles/users, flows, scope,
     * summary, user stories; they are returned in document order. A PRD without such headings is cut.
     */
    public static function prdSummary(?string $prd, int $limit): string
    {
        $prd = trim((string) $prd);
        if (mb_strlen($prd) <= $limit) {
            return $prd;
        }

        // Split at level-2 headings when the PRD has them (### stays inside its section), else at any heading
        $pattern = preg_match_all('/^##\s/m', $prd) >= 2 ? '/^(?=##\s)/m' : '/^(?=#{1,3}\s)/m';
        $sections = [];
        foreach (preg_split($pattern, $prd) ?: [] as $index => $text) {
            $text = trim($text);
            if ($text === '') {
                continue;
            }
            $heading = preg_match('/^#{1,6}\s+(.+)$/m', $text, $matches) && str_starts_with($text, '#') ? mb_strtolower($matches[1]) : '';
            $sections[] = ['text' => $text, 'rank' => self::prdRank($heading), 'title' => $index === 0 && str_starts_with($text, '# ')];
        }

        $chosen = [];
        $left = $limit;
        // The "# PRD — Title" line first, when it is short
        foreach ($sections as $index => $section) {
            if ($section['title'] && mb_strlen($section['text']) <= 200) {
                $chosen[$index] = $section['text'];
                $left -= mb_strlen($section['text']) + 2;
            }
        }

        $candidates = array_filter($sections, fn ($section) => $section['rank'] > 0 && ! $section['title']);
        uasort($candidates, fn ($a, $b) => $a['rank'] <=> $b['rank']);
        foreach ($candidates as $index => $section) {
            $length = mb_strlen($section['text']) + 2;
            if ($length <= $left) {
                $chosen[$index] = $section['text'];
                $left -= $length;
            } elseif ($left >= 300) {
                // Too long for what is left: keep its start and stop
                $chosen[$index] = Str::limit($section['text'], $left - 5);
                break;
            }
        }

        if ($candidates === []) {
            return Str::limit($prd, $limit);
        }

        ksort($chosen);
        $summary = implode("\n\n", $chosen);

        return mb_strlen($summary) <= $limit ? $summary : Str::limit($summary, $limit);
    }

    /**
     * Priority of a PRD section for the UI prompts by its (lowercase) heading; 0 = left out.
     */
    protected static function prdRank(string $heading): int
    {
        $story = (bool) preg_match('/stor(y|ies)|cerita pengguna/u', $heading);

        return match (true) {
            $heading === '' => 0,
            preg_match('/fungsional|functional|fitur|feature/u', $heading) && ! preg_match('/non[\s-]*(fung|func)/u', $heading) => 1,
            ! $story && (bool) preg_match('/peran|pengguna|role|user|aktor|actor|persona/u', $heading) => 2,
            (bool) preg_match('/alur|flow|journey/u', $heading) => 3,
            (bool) preg_match('/lingkup|scope|cakupan/u', $heading) => 4,
            (bool) preg_match('/ringkasan|summary|overview|executive|ikhtisar/u', $heading) => 5,
            $story => 6,
            default => 0,
        };
    }

    /**
     * The shared design quality standards, sent with every screen request.
     */
    public static function standards(): string
    {
        return trim(self::template('standards'));
    }

    // ------------------------------------------------------------------
    // Design direction
    // ------------------------------------------------------------------

    /**
     * The validated design direction of a project. Projects generated before directions existed
     * (ui_style is empty) keep the look they were generated with.
     */
    public static function direction(Project $project): array
    {
        return self::resolveDirection($project->ui_style, $project->ui_theme, empty($project->ui_style));
    }

    /**
     * Validate a direction from the AI (or the database) against the allowed options.
     * Unknown values fall back to the defaults, so a bad answer can never break a screen.
     */
    public static function resolveDirection(?array $raw, ?string $primary = null, bool $legacy = false): array
    {
        $config = config('ui_generation');
        $base = $config['default_direction'];
        if ($legacy) {
            $base = array_merge($base, $config['legacy_direction']);
        }
        if ($primary && in_array($primary, $config['palettes'], true)) {
            $base['primary'] = $primary;
        }

        $raw = is_array($raw) ? $raw : [];
        $pick = function (string $key, array $allowed) use ($raw, $base) {
            $value = strtolower(trim((string) ($raw[$key] ?? '')));

            return in_array($value, $allowed, true) ? $value : $base[$key];
        };

        $mood = trim(preg_replace(['/[^\pL\pN ,.\-]/u', '/\s+/'], ['', ' '], (string) ($raw['mood'] ?? '')) ?? '');

        return [
            'primary' => $pick('primary', $config['palettes']),
            'neutral' => $pick('neutral', $config['neutrals']),
            'typography' => $pick('typography', array_keys($config['typography'])),
            'radius' => $pick('radius', array_keys($config['radius'])),
            'surface' => $pick('surface', $config['surfaces']),
            'density' => $pick('density', $config['densities']),
            'imagery' => $pick('imagery', $config['imagery']),
            'mood' => Str::limit($mood, 80, '') ?: $base['mood'],
        ];
    }

    /**
     * Normalize what the user picked before generating: a style preset and a primary color,
     * each either a known key or "auto" (let the AI decide).
     *
     * @return array{style: string, color: string}
     */
    public static function preferences(?string $style, ?string $color): array
    {
        $style = strtolower(trim((string) $style));
        $color = strtolower(trim((string) $color));

        return [
            'style' => array_key_exists($style, config('ui_generation.styles')) ? $style : 'auto',
            'color' => array_key_exists($color, config('ui_generation.colors')) ? $color : 'auto',
        ];
    }

    /**
     * The final direction of a generation: the AI's proposal with the user's choices enforced on top.
     * The choice is kept under "choice" so the picker can show it again next time.
     */
    public static function applyPreferences(array $aiDesign, array $preferences): array
    {
        $preferences = self::preferences($preferences['style'] ?? null, $preferences['color'] ?? null);

        if ($preferences['style'] !== 'auto') {
            $preset = config("ui_generation.styles.{$preferences['style']}");
            $aiDesign = array_merge($aiDesign, $preset['direction'], ['mood' => $preset['mood']]);
        }
        if ($preferences['color'] !== 'auto') {
            $aiDesign['primary'] = $preferences['color'];
        }

        return self::resolveDirection($aiDesign) + ['choice' => $preferences];
    }

    protected static function preferencesBlock(array $preferences): string
    {
        $lines = [];
        if ($preferences['style'] !== 'auto') {
            $preset = config("ui_generation.styles.{$preferences['style']}");
            $direction = collect($preset['direction'])->map(fn ($value, $key) => "{$key} {$value}")->implode(', ');
            $lines[] = "- The user picked the style \"{$preset['label']}\" ({$preset['mood']}). Use exactly: {$direction}.";
        }
        if ($preferences['color'] !== 'auto') {
            $lines[] = "- The user picked {$preferences['color']} as the primary color.";
        }

        return $lines === [] ? '' : "USER CHOICES (they override your own preference):\n" . implode("\n", $lines);
    }

    /**
     * Concrete Tailwind classes for a direction.
     */
    public static function tokens(array $direction, string $platform): array
    {
        $primary = $direction['primary'];
        $neutral = $direction['neutral'];
        $radius = config("ui_generation.radius.{$direction['radius']}");
        $compact = $direction['density'] === 'compact';

        return [
            'primary' => $primary,
            'neutral' => $neutral,
            'page_bg' => match ($direction['surface']) {
                'tinted' => "bg-{$primary}-50/40",
                'white' => 'bg-white',
                default => "bg-{$neutral}-50",
            },
            'card' => $direction['surface'] === 'white'
                ? "{$radius['card']} bg-white ring-1 ring-{$neutral}-200"
                : "{$radius['card']} bg-white ring-1 ring-black/5 shadow-[0_8px_30px_rgba(0,0,0,0.05)]",
            'card_radius' => $radius['card'],
            'inner_radius' => $radius['inner'],
            'control_radius' => $radius['control'],
            'card_padding' => $compact ? 'p-4' : 'p-5',
            'section_gap' => $compact ? 'space-y-5' : ($platform === 'web' ? 'space-y-8' : 'space-y-6'),
            'item_gap' => $compact ? 'gap-2' : 'gap-3',
        ];
    }

    public static function typography(array $direction): array
    {
        return config("ui_generation.typography.{$direction['typography']}");
    }

    // ------------------------------------------------------------------
    // Fonts for the preview and the downloaded file
    // ------------------------------------------------------------------

    public static function fontsUrl(?array $style): string
    {
        $direction = self::resolveDirection($style, null, empty($style));

        return 'https://fonts.bunny.net/css?family=' . self::typography($direction)['fonts'];
    }

    /**
     * Tailwind v4 theme that maps font-sans, font-display (and font-mono) to the project's fonts.
     */
    public static function tailwindTheme(?array $style): string
    {
        $type = self::typography(self::resolveDirection($style, null, empty($style)));
        $displayFallback = $type['display'] !== $type['sans'] ? 'Georgia, serif' : 'ui-sans-serif, system-ui, sans-serif';

        return "@theme { --font-sans: '{$type['sans']}', ui-sans-serif, system-ui, sans-serif; --font-display: '{$type['display']}', {$displayFallback};"
            . (isset($type['mono']) ? " --font-mono: '{$type['mono']}', ui-monospace, monospace;" : '')
            . ' }';
    }

    // ------------------------------------------------------------------
    // Navigation
    // ------------------------------------------------------------------

    public static function isAuthScreen(string $slug): bool
    {
        return (bool) preg_match('/login|masuk|daftar|register|sign-?(in|up)|onboarding|splash|welcome|lupa|forgot|otp|verifikasi-akun/i', $slug);
    }

    /**
     * Screens that belong in the main navigation (everything except login/onboarding screens).
     */
    public static function navigationScreens(Project $project, string $platform): Collection
    {
        return $project->screens
            ->reject(fn ($item) => self::isAuthScreen($item->slug))
            ->take($platform === 'mobile' ? 4 : 6)
            ->values();
    }

    /**
     * Every screen gets the same main navigation so the prototype feels like one app.
     */
    public static function navigationRule(Project $project, ProjectScreen $screen, string $platform, array $tokens): string
    {
        $items = self::navigationScreens($project, $platform);
        if (self::isAuthScreen($screen->slug) || $items->count() < 2) {
            return 'This screen has NO main navigation (only the app logo or name at the top).';
        }

        $p = $tokens['primary'];
        $n = $tokens['neutral'];
        $list = $items
            ->map(fn ($item) => '  - "' . $item->name . '" -> href="#screen:' . $item->slug . '"' . ($item->slug === $screen->slug ? ' (ACTIVE on this screen)' : ''))
            ->implode("\n");

        if ($platform === 'mobile') {
            return "Bottom navigation <nav class=\"fixed inset-x-0 bottom-0 flex justify-around border-t border-{$n}-100 bg-white/95 px-2 pb-5 pt-2 backdrop-blur\"> with EXACTLY these items (each flex-col items-center gap-1, icon h-5 w-5, label text-[11px]; the active item has its icon inside a pill bg-{$p}-100 px-4 py-1 rounded-full and label text-{$p}-700 font-semibold; others text-{$n}-400):\n{$list}";
        }

        return "Left sidebar w-64 shrink-0 bg-white border-r border-{$n}-100 px-4 py-6 (logo: icon tile bg-{$p}-600 plus the app name) with EXACTLY these menu items (h-10 {$tokens['inner_radius']} px-3 text-sm with h-5 w-5 icons; active bg-{$p}-50 text-{$p}-700 font-semibold; others text-{$n}-500) and a small profile row (avatar photo and name) at the bottom:\n{$list}";
    }

    // ------------------------------------------------------------------
    // Prompt parts
    // ------------------------------------------------------------------

    protected static function directionBlock(array $direction, array $tokens, array $typography): string
    {
        $p = $tokens['primary'];
        $n = $tokens['neutral'];

        return implode("\n", [
            "- Mood: {$direction['mood']}. Let it guide composition, imagery and the tone of the copy.",
            "- Primary color ({$p}): primary buttons bg-{$p}-600 hover:bg-{$p}-700 text-white; active states and key numbers text-{$p}-700; soft tints bg-{$p}-50 / bg-{$p}-100 for icon tiles and selected chips. At most one highlight surface in bg-{$p}-700 with white text.",
            "- Neutral ({$n}): headings text-{$n}-900, body text-{$n}-600, muted text-{$n}-500, dividers divide-{$n}-100, input rings ring-{$n}-200, muted fills bg-{$n}-100.",
            "- Page surface ({$direction['surface']}): {$tokens['page_bg']}; cards {$tokens['card']} {$tokens['card_padding']}.",
            "- Typography ({$direction['typography']}): sans {$typography['sans']}, display {$typography['display']}. {$typography['guide']}",
            "- Shape ({$direction['radius']}): cards {$tokens['card_radius']}, images and inner tiles {$tokens['inner_radius']}, buttons, inputs and chips {$tokens['control_radius']}.",
            "- Density ({$direction['density']}): sections {$tokens['section_gap']}, card padding {$tokens['card_padding']}, list gaps {$tokens['item_gap']}.",
            "- Imagery ({$direction['imagery']}): see IMAGERY.",
        ]);
    }

    protected static function imageryBlock(array $direction, array $tokens): string
    {
        $p = $tokens['primary'];
        $lead = match ($direction['imagery']) {
            'photography' => 'Lead with photography that matches the content: a cover or hero image, photo cards (optionally a bottom gradient bg-linear-to-t from-black/60 with white text) and thumbnails on list items. Avatars for people.',
            'data' => "Lead with data visuals: KPI cards with trend chips, bar or line charts (divs or inline SVG), progress bars and rings, tables with avatar columns. Use photos only for people avatars.",
            default => "Lead with icon tiles (h-10 w-10 {$tokens['inner_radius']} bg-{$p}-50 text-{$p}-600), progress indicators and simple shape illustrations. Use photos for people avatars, and for physical items only when the content needs them.",
        };

        $photos = collect(config('ui_generation.photos'))
            ->filter(fn ($ids, $subject) => $direction['imagery'] !== 'data' || preg_match('/avatar|office|technology/', $subject))
            ->map(fn ($ids, $subject) => "- {$subject}: " . implode(', ', $ids))
            ->implode("\n");

        return $lead . "\nPHOTO LIBRARY (use only these IDs and pick ones that match the content): https://images.unsplash.com/photo-ID?w=600&h=400&fit=crop&q=80 (thumbnails and avatars: w=200&h=200)\n" . $photos;
    }

    protected static function examples(array $direction, array $tokens, string $platform): string
    {
        $p = $tokens['primary'];
        $n = $tokens['neutral'];
        $serif = in_array($direction['typography'], ['editorial', 'humanist'], true);
        $headline = $serif
            ? '<h1 class="font-display ' . ($platform === 'web' ? 'text-5xl' : 'text-[34px]') . " leading-[1.05] text-{$n}-900\">Judul utama,<br><span class=\"text-{$p}-700\">kata kunci.</span></h1>"
            : '<h1 class="font-display ' . ($platform === 'web' ? 'text-3xl' : 'text-2xl') . " font-semibold tracking-tight text-{$n}-900\">Judul Halaman</h1>";

        return implode("\n", [
            $headline,
            "<div class=\"flex items-center gap-3 {$tokens['card_radius']} bg-white p-3 ring-1 ring-black/5 shadow-[0_8px_30px_rgba(0,0,0,0.05)]\"><img src=\"https://images.unsplash.com/photo-1494790108377-be9c29b29330?w=200&h=200&fit=crop&q=80\" alt=\"\" class=\"h-12 w-12 shrink-0 rounded-full object-cover\"><div class=\"min-w-0 flex-1\"><p class=\"truncate text-sm font-semibold text-{$n}-900\">Nama Item</p><p class=\"truncate text-xs text-{$n}-500\">Info singkat · 12.15 WIB</p></div><span class=\"shrink-0 whitespace-nowrap rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700\">Aktif</span></div>",
            "<a href=\"#\" class=\"inline-flex h-12 items-center justify-center gap-2 {$tokens['control_radius']} bg-{$p}-600 px-6 text-sm font-semibold text-white hover:bg-{$p}-700\">(icon) Aksi Utama</a>",
            "<div class=\"grid grid-cols-3 divide-x divide-{$n}-100 {$tokens['inner_radius']} bg-{$p}-50/60 py-3 text-center\"><div><p class=\"text-[11px] text-{$n}-500\">Label</p><p class=\"text-sm font-semibold text-{$n}-900\">128</p></div><div><p class=\"text-[11px] text-{$n}-500\">Label</p><p class=\"text-sm font-semibold text-{$n}-900\">12 mnt</p></div><div><p class=\"text-[11px] text-{$n}-500\">Label</p><p class=\"text-sm font-semibold text-{$p}-700\">87%</p></div></div>",
            "<span class=\"flex h-10 w-10 shrink-0 items-center justify-center {$tokens['inner_radius']} bg-{$p}-50 text-{$p}-600\">(icon)</span>",
        ]);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    public static function photoIds(): array
    {
        return array_merge(...array_values(config('ui_generation.photos')));
    }

    public static function platformLabel(string $platform): string
    {
        return $platform === 'mobile' ? 'Mobile' : 'Web';
    }

    protected static function template(string $name): string
    {
        return self::$templates[$name] ??= (string) file_get_contents(resource_path("prompts/ui/{$name}.md"));
    }

    /**
     * Fill {{placeholders}} of a template.
     */
    protected static function render(string $name, array $vars): string
    {
        $pairs = [];
        foreach ($vars as $key => $value) {
            $pairs['{{' . $key . '}}'] = (string) $value;
        }

        return trim(strtr(self::template($name), $pairs));
    }
}
