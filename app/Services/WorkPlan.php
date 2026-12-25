<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\Roadmap;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The work plan of a project, in the style of Odoo Project: milestones (name + target day + goal) and
 * tasks (the roadmaps table) with priority ★, allocated hours, a "Hari X-Y" deadline, an assignee role,
 * tags, sub-tasks, the FR IDs they fulfil and the tasks they are blocked by.
 *
 * - save()      cleans up the AI answer and stores it
 * - overview()  groups tasks per milestone and adds the totals and the "blocks" links
 * - markdown()  the plan as Markdown for the AI context file (en) and the public link (id)
 * - forPrompt() the current plan as compact JSON for a change request
 *
 * Projects generated before milestones existed only have title, time, icon and description per task;
 * every method keeps showing those as a plain numbered list.
 */
class WorkPlan
{
    public const MAX_TAGS = 5;

    public const MAX_REQUIREMENTS = 10;

    public const MAX_SUB_TASKS = 8;

    public const DEFAULT_ICON = '📋';

    // ------------------------------------------------------------------
    // Save
    // ------------------------------------------------------------------

    /**
     * Store $data['milestones'] and $data['roadmaps'] of an AI answer: milestones first, then their tasks.
     */
    public static function save(Project $project, array $data): void
    {
        // 1. Milestones become M1, M2, … in the order given
        $milestones = [];   // number => Milestone
        $byCode = [];       // number from the AI's own code => Milestone
        $byName = [];       // lowercase name => Milestone
        $number = 0;
        foreach (self::items($data['milestones'] ?? []) as $raw) {
            $number++;
            $name = self::line($raw['name'] ?? $raw['title'] ?? '', 255);
            // "M1 · Fondasi" as a name keeps only "Fondasi"
            $name = trim(preg_replace('/^(?:m|milestone)\s*-?\s*\d+\s*[·:\-–—|]\s*/iu', '', $name) ?? $name) ?: "Milestone {$number}";

            $milestone = Milestone::create([
                'project_id' => $project->id,
                'code' => "M{$number}",
                'name' => $name,
                'deadline_day' => self::day($raw['deadline_day'] ?? $raw['deadline'] ?? null),
                'goal' => self::text($raw['goal'] ?? '', 1000) ?: null,
            ]);

            $milestones[$number] = $milestone;
            $byName[mb_strtolower($name)] ??= $milestone;
            $aiNumber = self::milestoneNumber($raw['code'] ?? null);
            if ($aiNumber !== null) {
                $byCode[$aiNumber] ??= $milestone;
            }
        }

        // 2. Tasks: skip the ones without a title and read the AI's codes
        $tasks = [];
        foreach (self::items($data['roadmaps'] ?? $data['tasks'] ?? []) as $raw) {
            $title = self::line($raw['title'] ?? $raw['name'] ?? '', 255);
            if ($title === '') {
                continue;
            }
            $tasks[] = ['raw' => $raw, 'title' => $title, 'given' => self::taskCode($raw['code'] ?? null)];
        }

        // 3. Codes become T-01, T-02, …; missing or duplicate codes renumber every task in order
        $given = array_column($tasks, 'given');
        $renumber = in_array(null, $given, true) || count(array_unique($given)) !== count($given);
        $map = [];
        foreach ($tasks as $index => $task) {
            $code = $renumber ? self::formatTaskCode($index + 1) : $task['given'];
            $tasks[$index]['code'] = $code;
            if ($task['given'] !== null) {
                $map[$task['given']] ??= $code;
            }
        }
        $existing = array_flip(array_column($tasks, 'code'));

        // 4. Store every task
        foreach ($tasks as $task) {
            $raw = $task['raw'];

            $blockedBy = [];
            foreach (self::listOf($raw['blocked_by'] ?? $raw['depends_on'] ?? []) as $ref) {
                // Through the map only: after renumbering, an unknown "T-09" must not hit the new T-09
                $code = $map[self::taskCode($ref) ?? ''] ?? null;
                if ($code !== null && $code !== $task['code'] && isset($existing[$code])) {
                    $blockedBy[$code] = true;
                }
            }

            Roadmap::create([
                'project_id' => $project->id,
                'milestone_id' => self::resolveMilestone($raw['milestone'] ?? $raw['milestone_code'] ?? null, $milestones, $byCode, $byName)?->id,
                'code' => $task['code'],
                'title' => $task['title'],
                'time' => self::line($raw['time'] ?? $raw['deadline'] ?? '', 255),
                'icon' => self::line($raw['icon'] ?? '', 16) ?: self::DEFAULT_ICON,
                'priority' => self::priority($raw['priority'] ?? null),
                'allocated_hours' => self::hours($raw['allocated_hours'] ?? $raw['hours'] ?? null),
                'assignee_role' => self::line($raw['assignee_role'] ?? $raw['assignee'] ?? $raw['role'] ?? '', 100) ?: null,
                'tags' => self::tags($raw['tags'] ?? []) ?: null,
                'requirement_refs' => self::requirements($raw['requirements'] ?? $raw['requirement_refs'] ?? []) ?: null,
                'blocked_by' => array_keys($blockedBy) ?: null,
                'sub_tasks' => self::subTasks($raw['sub_tasks'] ?? $raw['subtasks'] ?? []) ?: null,
                'description' => self::text($raw['description'] ?? '', 5000),
            ]);
        }
    }

    // ------------------------------------------------------------------
    // Overview
    // ------------------------------------------------------------------

    /**
     * Tasks grouped per milestone (tasks without one form the last group), the reverse of blocked_by
     * ("blocks") and the totals.
     *
     * @return array{groups: array<int, array{milestone: ?Milestone, tasks: Collection, hours: float}>, blocks: array<string, array<int, string>>, total_hours: float, total_days: int, milestone_count: int, task_count: int, high_count: int, detailed: bool}
     */
    public static function overview(iterable $milestones, iterable $tasks): array
    {
        $milestones = collect($milestones)->values();
        $tasks = collect($tasks)->values();
        $hoursOf = fn (Collection $items) => (float) $items->sum(fn ($task) => (float) $task->allocated_hours);

        $groups = [];
        foreach ($milestones as $milestone) {
            $items = $tasks->filter(fn ($task) => (int) $task->milestone_id === (int) $milestone->id)->values();
            $groups[] = ['milestone' => $milestone, 'tasks' => $items, 'hours' => $hoursOf($items)];
        }

        $known = $milestones->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rest = $tasks->reject(fn ($task) => $task->milestone_id && in_array((int) $task->milestone_id, $known, true))->values();
        if ($rest->isNotEmpty()) {
            $groups[] = ['milestone' => null, 'tasks' => $rest, 'hours' => $hoursOf($rest)];
        }

        $blocks = [];
        foreach ($tasks as $task) {
            foreach ((array) $task->blocked_by as $code) {
                if (filled($task->code)) {
                    $blocks[$code][] = $task->code;
                }
            }
        }

        $days = (int) $milestones->max(fn ($milestone) => (int) $milestone->deadline_day);
        if ($days === 0) {
            $days = (int) $tasks->max(fn ($task) => self::lastDay((string) $task->time));
        }

        return [
            'groups' => $groups,
            'blocks' => $blocks,
            'total_hours' => $hoursOf($tasks),
            'total_days' => $days,
            'milestone_count' => $milestones->count(),
            'task_count' => $tasks->count(),
            'high_count' => $tasks->filter(fn ($task) => (int) $task->priority > 0)->count(),
            'detailed' => $milestones->isNotEmpty()
                || $tasks->contains(fn ($task) => filled($task->code) || (float) $task->allocated_hours > 0),
        ];
    }

    // ------------------------------------------------------------------
    // Markdown
    // ------------------------------------------------------------------

    /**
     * The plan as Markdown: English for the AI context file, Indonesian for the public link.
     * Returns '' when there are no tasks.
     */
    public static function markdown(iterable $milestones, iterable $tasks, string $lang = 'en'): string
    {
        $id = $lang === 'id';
        $plan = self::overview($milestones, $tasks);
        if ($plan['task_count'] === 0) {
            return '';
        }

        $lines = [];

        // Plans from before milestones and hours keep the old numbered steps
        if (! $plan['detailed']) {
            foreach ($plan['groups'][0]['tasks'] as $index => $task) {
                $lines[] = '### ' . ($id ? 'Langkah ' : 'Step ') . ($index + 1) . ': ' . self::flat($task->title)
                    . (filled($task->time) ? ' (' . self::flat($task->time) . ')' : '');
                if (filled($task->description)) {
                    $lines[] = trim($task->description);
                }
                $lines[] = '';
            }

            return rtrim(implode("\n", $lines));
        }

        $summary = [];
        if ($plan['milestone_count'] > 0) {
            $summary[] = ($id ? 'Milestone: ' : 'Milestones: ') . $plan['milestone_count'];
        }
        $summary[] = ($id ? 'Task: ' : 'Tasks: ') . $plan['task_count'];
        if ($plan['total_hours'] > 0) {
            $summary[] = ($id ? 'Estimasi: ' : 'Estimate: ') . self::formatHours($plan['total_hours'], $lang) . ($id ? ' jam' : ' h');
        }
        if ($plan['total_days'] > 0) {
            $summary[] = $id ? "Durasi: ±{$plan['total_days']} hari kerja" : "Duration: ~{$plan['total_days']} working days";
        }
        array_push($lines, implode(' · ', $summary), '');

        foreach ($plan['groups'] as $group) {
            $milestone = $group['milestone'];
            if ($milestone) {
                $target = $milestone->deadline_day
                    ? ($id ? " (target hari ke-{$milestone->deadline_day})" : " (target: day {$milestone->deadline_day})")
                    : '';
                $lines[] = '### ' . trim(self::flat($milestone->code) . ' · ' . self::flat($milestone->name), ' ·') . $target;
                if (filled($milestone->goal)) {
                    $lines[] = ($id ? 'Selesai saat: ' : 'Done when: ') . self::flat($milestone->goal);
                }
                $lines[] = '';
            } elseif (count($plan['groups']) > 1) {
                array_push($lines, $id ? '### Task lainnya' : '### Other tasks', '');
            }

            foreach ($group['tasks'] as $task) {
                $heading = trim(self::flat($task->code) . ((int) $task->priority > 0 ? ' ★' : '') . ' ' . self::flat($task->title));
                $lines[] = '#### ' . $heading . (filled($task->time) ? ' (' . self::flat($task->time) . ')' : '');

                $meta = [];
                if ((float) $task->allocated_hours > 0) {
                    $meta[] = ($id ? 'Estimasi: ' : 'Estimate: ') . self::formatHours((float) $task->allocated_hours, $lang) . ($id ? ' jam' : ' h');
                }
                if (filled($task->assignee_role)) {
                    $meta[] = 'Role: ' . self::flat($task->assignee_role);
                }
                if (! empty($task->tags)) {
                    $meta[] = ($id ? 'Tag: ' : 'Tags: ') . implode(', ', $task->tags);
                }
                if ($meta !== []) {
                    $lines[] = implode(' · ', $meta);
                }
                if (! empty($task->requirement_refs)) {
                    $lines[] = ($id ? 'Memenuhi: ' : 'Fulfils: ') . implode(', ', $task->requirement_refs);
                }
                if (! empty($task->blocked_by)) {
                    $lines[] = ($id ? 'Diblokir oleh: ' : 'Blocked by: ') . implode(', ', $task->blocked_by);
                }
                if (filled($task->code) && ! empty($plan['blocks'][$task->code])) {
                    $lines[] = ($id ? 'Memblokir: ' : 'Blocks: ') . implode(', ', $plan['blocks'][$task->code]);
                }
                $lines[] = '';

                if (filled($task->description)) {
                    array_push($lines, trim($task->description), '');
                }
                if (! empty($task->sub_tasks)) {
                    $lines[] = $id ? 'Sub-task:' : 'Sub-tasks:';
                    foreach ($task->sub_tasks as $subTask) {
                        $lines[] = '- [ ] ' . self::flat($subTask);
                    }
                    $lines[] = '';
                }
            }
        }

        return rtrim(implode("\n", $lines));
    }

    /**
     * The current plan as compact JSON, in the same shape the AI answers with.
     */
    public static function forPrompt(Project $project): string
    {
        $project->loadMissing(['milestones', 'roadmaps']);
        $codes = $project->milestones->pluck('code', 'id');
        $compact = fn (array $values) => array_filter($values, fn ($value) => $value !== null && $value !== '' && $value !== []);

        return (string) json_encode([
            'milestones' => $project->milestones->map(fn ($milestone) => $compact([
                'code' => $milestone->code,
                'name' => $milestone->name,
                'deadline_day' => $milestone->deadline_day,
                'goal' => $milestone->goal,
            ]))->values(),
            'roadmaps' => $project->roadmaps->map(fn ($task) => $compact([
                'code' => $task->code,
                'milestone' => $codes[$task->milestone_id] ?? null,
                'title' => $task->title,
                'time' => $task->time,
                'allocated_hours' => $task->allocated_hours,
                'priority' => filled($task->code) ? ((int) $task->priority > 0 ? 'high' : 'normal') : null,
                'assignee_role' => $task->assignee_role,
                'tags' => $task->tags,
                'requirements' => $task->requirement_refs,
                'blocked_by' => $task->blocked_by,
                'sub_tasks' => $task->sub_tasks,
                'description' => $task->description,
                'icon' => $task->icon,
            ]))->values(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * "19" / "6,5" (id) or "6.5" (en).
     */
    public static function formatHours(float $hours, string $lang = 'id'): string
    {
        return floor($hours) == $hours
            ? (string) (int) $hours
            : number_format($hours, 1, $lang === 'id' ? ',' : '.', '');
    }

    // ------------------------------------------------------------------
    // Normalizers
    // ------------------------------------------------------------------

    /** The array items of a list from the AI (anything else is skipped). */
    protected static function items(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /** A list from the AI: an array, or a string separated by commas, semicolons or new lines. */
    protected static function listOf(mixed $value, string $separators = '/[,;\n]+/'): array
    {
        if (is_string($value)) {
            $value = preg_split($separators, $value) ?: [];
        }

        return is_array($value) ? array_values($value) : [];
    }

    protected static function text(mixed $value, int $limit): string
    {
        return is_scalar($value) ? Str::limit(trim((string) $value), $limit, '') : '';
    }

    /** One line of text: whitespace and new lines collapsed. */
    protected static function line(mixed $value, int $limit): string
    {
        return is_scalar($value) ? Str::limit(self::flat((string) $value), $limit, '') : '';
    }

    protected static function flat(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }

    /** "T-1", "t01", "T1", "task 1" or 1 → "T-01". Anything else → null. */
    protected static function taskCode(mixed $value): ?string
    {
        if (! is_scalar($value) || ! preg_match('/^\s*(?:t(?:ask)?\s*-?\s*)?(\d{1,3})\s*$/i', (string) $value, $matches)) {
            return null;
        }

        return (int) $matches[1] > 0 ? self::formatTaskCode((int) $matches[1]) : null;
    }

    protected static function formatTaskCode(int $number): string
    {
        return sprintf('T-%02d', $number);
    }

    /** "M1", "m1", "Milestone 1", "1", "M1 · Nama" → 1. */
    protected static function milestoneNumber(mixed $value): ?int
    {
        if (! is_scalar($value) || ! preg_match('/^\s*(?:m(?:ilestone)?\s*-?\s*)?(\d{1,3})(?!\d)/iu', (string) $value, $matches)) {
            return null;
        }

        return (int) $matches[1] > 0 ? (int) $matches[1] : null;
    }

    /**
     * The milestone a task refers to by code ("M1", "m1", "Milestone 1", "1", "M1 · Nama") or by name.
     *
     * @param  array<int, Milestone>  $milestones
     * @param  array<int, Milestone>  $byCode
     * @param  array<string, Milestone>  $byName
     */
    protected static function resolveMilestone(mixed $ref, array $milestones, array $byCode, array $byName): ?Milestone
    {
        if (! is_scalar($ref) || $milestones === []) {
            return null;
        }
        $ref = self::flat((string) $ref);
        if ($ref === '') {
            return null;
        }

        $number = self::milestoneNumber($ref);
        if ($number !== null) {
            return $byCode[$number] ?? $milestones[$number] ?? null;
        }

        $name = mb_strtolower(trim(preg_replace('/^.*?[·|]\s*/u', '', $ref) ?? $ref));

        return $byName[mb_strtolower($ref)] ?? $byName[$name] ?? null;
    }

    /** "high", "tinggi", 1 or true → 1, anything else → 0. */
    protected static function priority(mixed $value): int
    {
        if ($value === true) {
            return 1;
        }

        return is_scalar($value) && in_array(mb_strtolower(trim((string) $value)), ['high', 'tinggi', '1', 'true'], true) ? 1 : 0;
    }

    /** 6, "6", "6 jam", "1,5 jam" → hours rounded to 0.5, or null. */
    protected static function hours(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            $hours = (float) $value;
        } elseif (is_string($value) && preg_match('/\d+(?:[.,]\d+)?/', $value, $matches)) {
            $hours = (float) str_replace(',', '.', $matches[0]);
        } else {
            return null;
        }

        $hours = round($hours * 2) / 2;

        return $hours > 0 ? min($hours, 9999.5) : null;
    }

    /** A day number: 12, "12", "Hari 10-12" → the largest number. */
    protected static function day(mixed $value): ?int
    {
        if (! is_scalar($value) || ! preg_match_all('/\d+/', (string) $value, $matches)) {
            return null;
        }
        $day = max(array_map('intval', $matches[0]));

        return $day > 0 ? min($day, 65535) : null;
    }

    /** The last day of a "Hari X-Y" / "Day X-Y" text, 0 when it has none. */
    protected static function lastDay(string $time): int
    {
        if (! preg_match('/hari|day/i', $time) || ! preg_match_all('/\d+/', $time, $matches)) {
            return 0;
        }

        return max(array_map('intval', $matches[0]));
    }

    /** Lowercase, without "#", unique, at most 5. */
    protected static function tags(mixed $value): array
    {
        $tags = [];
        foreach (self::listOf($value) as $tag) {
            $tag = mb_strtolower(ltrim(self::line($tag, 40), '#'));
            $tag = trim($tag);
            if ($tag !== '' && ! in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }
        }

        return array_slice($tags, 0, self::MAX_TAGS);
    }

    /** Only FR-NN / NFR-NN IDs ("fr-1" → "FR-01"), unique, at most 10. */
    protected static function requirements(mixed $value): array
    {
        $refs = [];
        foreach (self::listOf($value) as $ref) {
            if (is_scalar($ref) && preg_match('/^\s*(N?FR)\s*-?\s*(\d{1,3})\s*$/i', (string) $ref, $matches)) {
                $id = sprintf('%s-%02d', strtoupper($matches[1]), (int) $matches[2]);
                if (! in_array($id, $refs, true)) {
                    $refs[] = $id;
                }
            }
        }

        return array_slice($refs, 0, self::MAX_REQUIREMENTS);
    }

    /** Checklist items without bullets ("- ", "* ", "• ", "1. ", "[ ] "), at most 8. */
    protected static function subTasks(mixed $value): array
    {
        $items = [];
        foreach (self::listOf($value, '/\n+/') as $item) {
            if (is_array($item)) {
                $item = $item['title'] ?? $item['name'] ?? '';
            }
            $item = self::line($item, 200);
            $item = trim(preg_replace('/^(?:(?:[-*•▪◦]|\d+[.)]|\[[ xX]?\])\s*)+/u', '', $item) ?? $item);
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return array_slice($items, 0, self::MAX_SUB_TASKS);
    }
}
