<?php

namespace AtomFramework\Services\AI;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Which archival descriptions may AI tools use? (catalogue#334, AI4LAM principle 4)
 *
 * A record is excluded from AI processing when the nearest rule covering it says so.
 * Rules come from two places:
 *
 *   - ahg_ai_exclusion: an editor's choice on a record, "exclude" or "allow", with a
 *     reason, optionally covering the record's lower levels;
 *   - ICIP (if installed): an active access restriction or cultural notice on the
 *     record, or on a higher level whose entry covers lower levels; or a TK label or
 *     community consent record on the record itself. These exclude by default.
 *
 * The nearest level wins, so an editor can allow AI on one item inside an excluded
 * fonds, or exclude one item inside an open one. On the same record an editor's
 * choice beats the ICIP default, which is how a community's agreement to AI use is
 * recorded.
 *
 * Every AI path asks here before it reads a record or writes AI output to it. On a
 * database error everything counts as excluded (fail closed). A site that has not
 * yet got the table simply has no editor rules.
 */
final class AiExclusionService
{
    public const EXCLUDE = 'exclude';
    public const ALLOW = 'allow';

    private const ROOT_ID = 1;

    private static bool $failing = false;

    /** True when the last check failed and everything was treated as excluded. */
    public static function failing(): bool
    {
        return self::$failing;
    }

    /**
     * The subset of $ids that AI tools may use, in the order given.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    public static function allowedIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        if (!$ids) {
            return [];
        }

        $out = [];
        foreach (array_chunk($ids, 2000) as $chunk) {
            try {
                $decisions = self::decide($chunk);
                self::$failing = false;
            } catch (\Throwable $e) {
                error_log('AiExclusionService: deciding failed, treating records as excluded: '.$e->getMessage());
                self::$failing = true;

                return [];
            }
            foreach ($chunk as $id) {
                if (!$decisions[$id]['excluded']) {
                    $out[] = $id;
                }
            }
        }

        return $out;
    }

    /**
     * Run a batch command's record query and return up to $limit ids that AI tools may
     * use. Pages through the query instead of applying the limit first, so a large
     * excluded fonds at the front cannot use up every run.
     *
     * @param \Illuminate\Database\Query\Builder $query    selects the records; its own limit is ignored
     * @param string                              $idColumn the id column as selected, e.g. 'io.id'
     * @param int|null                            $skipped  set to the number of excluded records passed over
     *
     * @return int[]
     */
    public static function takeAllowed($query, string $idColumn, int $limit, ?int &$skipped = null): array
    {
        $skipped = 0;
        $out = [];
        $page = 1;
        $size = 500;
        $query = (clone $query)->orderBy($idColumn);
        while (count($out) < $limit) {
            $batch = array_map('intval', (clone $query)->forPage($page++, $size)->pluck($idColumn)->all());
            if (!$batch) {
                break;
            }
            $allowed = self::allowedIds($batch);
            $skipped += count($batch) - count($allowed);
            if ([] === $allowed && self::failing()) {
                break; // the check itself is failing: stop rather than page through everything
            }
            foreach ($allowed as $id) {
                if (count($out) >= $limit) {
                    break 2;
                }
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * Every record currently excluded from AI processing, for tools outside PHP (the
     * discovery indexers). Gathers the records any exclude rule or ICIP marker could
     * cover, then decides them with the same rule as allowedIds(), so an "allow"
     * nearer the record still wins. Throws if the rule tables cannot be read; callers
     * must then not index anything.
     *
     * @return int[]
     */
    public static function excludedIds(): array
    {
        $cand = [];
        $cover = function ($lft, $rgt, $desc, $id) use (&$cand) {
            if (!$desc) {
                $cand[(int) $id] = true;

                return;
            }
            foreach (DB::table('information_object')->whereBetween('lft', [(int) $lft, (int) $rgt])->pluck('id') as $i) {
                $cand[(int) $i] = true;
            }
        };
        if (self::hasTable('ahg_ai_exclusion')) {
            foreach (DB::table('ahg_ai_exclusion as e')->join('information_object as io', 'io.id', '=', 'e.object_id')
                ->where('e.mode', self::EXCLUDE)->get(['e.object_id', 'io.lft', 'io.rgt', 'e.include_descendants']) as $r) {
                $cover($r->lft, $r->rgt, $r->include_descendants, $r->object_id);
            }
        }
        foreach (['icip_access_restriction', 'icip_cultural_notice'] as $table) {
            if (self::hasTable($table)) {
                foreach (DB::table($table.' as r')->join('information_object as io', 'io.id', '=', 'r.information_object_id')
                    ->get(['r.information_object_id', 'io.lft', 'io.rgt', 'r.applies_to_descendants']) as $r) {
                    $cover($r->lft, $r->rgt, $r->applies_to_descendants, $r->information_object_id);
                }
            }
        }
        foreach (['object_tk_label' => 'object_id', 'icip_tk_label' => 'information_object_id', 'icip_consent' => 'information_object_id'] as $table => $col) {
            if (self::hasTable($table)) {
                foreach (DB::table($table)->distinct()->pluck($col) as $i) {
                    $cand[(int) $i] = true;
                }
            }
        }
        $ids = array_keys($cand);
        $allowed = array_flip(self::allowedIds($ids));
        if (self::$failing) {
            throw new \RuntimeException('AI exclusion check failed');
        }

        return array_values(array_filter($ids, static fn ($i) => !isset($allowed[$i])));
    }

    public static function isExcluded(int $objectId): bool
    {
        return [] === self::allowedIds([$objectId]);
    }

    /**
     * Why a record is or is not excluded, for the "AI use" page and AI screens.
     *
     * @return array{excluded: bool, source: ?string, source_id: ?int, reason: ?string}
     *               source: 'record' (an editor's rule on this record), 'parent' (an
     *               editor's rule on a higher level), 'icip', or null when no rule applies
     */
    public static function explain(int $objectId): array
    {
        try {
            return self::decide([$objectId])[$objectId];
        } catch (\Throwable $e) {
            error_log('AiExclusionService: explaining failed: '.$e->getMessage());

            return ['excluded' => true, 'source' => 'error', 'source_id' => null, 'reason' => 'The AI exclusion check failed; AI tools are held back until it works.'];
        }
    }

    /** The editor's own rule on this record, if any. */
    public static function ruleFor(int $objectId): ?object
    {
        if (!self::hasTable('ahg_ai_exclusion')) {
            return null;
        }

        return DB::table('ahg_ai_exclusion')->where('object_id', $objectId)->first() ?: null;
    }

    /**
     * Set or replace the editor's rule on a record. Every change is kept in
     * ahg_ai_exclusion_history.
     */
    public static function setRule(int $objectId, string $mode, bool $includeDescendants, string $reason, ?int $userId): void
    {
        if (!in_array($mode, [self::EXCLUDE, self::ALLOW], true)) {
            throw new \InvalidArgumentException('mode must be exclude or allow');
        }
        $reason = trim($reason);
        if ('' === $reason) {
            throw new \InvalidArgumentException('A reason is required');
        }
        $row = [
            'mode' => $mode,
            'include_descendants' => $includeDescendants ? 1 : 0,
            'reason' => $reason,
            'set_by' => $userId,
            'set_at' => date('Y-m-d H:i:s'),
        ];
        DB::table('ahg_ai_exclusion')->updateOrInsert(['object_id' => $objectId], $row);
        self::history($objectId, 'set', $row);
    }

    /** Remove the editor's rule on a record (the record then follows its parents and ICIP). */
    public static function clearRule(int $objectId, string $reason, ?int $userId): void
    {
        $old = self::ruleFor($objectId);
        if (!$old) {
            return;
        }
        DB::table('ahg_ai_exclusion')->where('object_id', $objectId)->delete();
        self::history($objectId, 'cleared', [
            'mode' => $old->mode,
            'include_descendants' => $old->include_descendants,
            'reason' => trim($reason) ?: 'cleared',
            'set_by' => $userId,
            'set_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param int[] $ids
     *
     * @return array<int, array{excluded: bool, source: ?string, source_id: ?int, reason: ?string}>
     */
    private static function decide(array $ids): array
    {
        $nodes = DB::table('information_object')->whereIn('id', $ids)->get(['id', 'lft', 'rgt'])->keyBy('id');

        // Candidate rules: [node id => [lft, rgt, covers lower levels, kind, mode, reason]].
        $rules = [];
        $add = function ($id, $lft, $rgt, $desc, string $kind, string $mode, ?string $reason) use (&$rules) {
            $rules[] = ['id' => (int) $id, 'lft' => (int) $lft, 'rgt' => (int) $rgt, 'desc' => (bool) $desc,
                'kind' => $kind, 'mode' => $mode, 'reason' => $reason];
        };

        if (self::hasTable('ahg_ai_exclusion')) {
            foreach (DB::table('ahg_ai_exclusion as e')->join('information_object as io', 'io.id', '=', 'e.object_id')
                ->get(['e.object_id', 'io.lft', 'io.rgt', 'e.include_descendants', 'e.mode', 'e.reason']) as $r) {
                $add($r->object_id, $r->lft, $r->rgt, $r->include_descendants, 'editor', $r->mode, $r->reason);
            }
        }

        $today = date('Y-m-d');
        foreach (['icip_access_restriction' => 'ICIP access restriction', 'icip_cultural_notice' => 'ICIP cultural notice'] as $table => $label) {
            if (!self::hasTable($table)) {
                continue;
            }
            $active = DB::table($table.' as r')->join('information_object as io', 'io.id', '=', 'r.information_object_id')
                ->where(fn ($q) => $q->whereNull('r.start_date')->orWhere('r.start_date', '<=', $today))
                ->where(fn ($q) => $q->whereNull('r.end_date')->orWhere('r.end_date', '>=', $today))
                ->get(['r.information_object_id', 'io.lft', 'io.rgt', 'r.applies_to_descendants']);
            foreach ($active as $r) {
                $add($r->information_object_id, $r->lft, $r->rgt, $r->applies_to_descendants, 'icip', self::EXCLUDE, $label);
            }
        }

        // Own-record ICIP markers: these never cover lower levels.
        foreach (['object_tk_label' => ['object_id', 'TK label'], 'icip_tk_label' => ['information_object_id', 'TK label'],
            'icip_consent' => ['information_object_id', 'community consent record']] as $table => [$col, $label]) {
            if (!self::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->whereIn($col, $ids)->distinct()->pluck($col) as $oid) {
                if (isset($nodes[(int) $oid])) {
                    $n = $nodes[(int) $oid];
                    $add($oid, $n->lft, $n->rgt, 0, 'icip', self::EXCLUDE, $label);
                }
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['excluded' => false, 'source' => null, 'source_id' => null, 'reason' => null];
            $n = $nodes[$id] ?? null;
            if (!$n || $id === self::ROOT_ID) {
                continue; // not a description: nothing to decide
            }
            $best = null;
            foreach ($rules as $r) {
                $own = $r['id'] === $id;
                $covers = $own || ($r['desc'] && $r['lft'] < $n->lft && $r['rgt'] > $n->rgt);
                if (!$covers) {
                    continue;
                }
                // Nearest level first (the deepest node has the largest lft); on the same
                // node an editor's choice beats the ICIP default.
                if (null === $best || $r['lft'] > $best['lft']
                    || ($r['lft'] === $best['lft'] && 'editor' === $r['kind'] && 'icip' === $best['kind'])) {
                    $best = $r;
                }
            }
            if ($best) {
                $out[$id] = [
                    'excluded' => self::EXCLUDE === $best['mode'],
                    'source' => 'icip' === $best['kind'] ? 'icip' : ($best['id'] === $id ? 'record' : 'parent'),
                    'source_id' => $best['id'],
                    'reason' => $best['reason'],
                ];
            }
        }

        return $out;
    }

    private static function history(int $objectId, string $action, array $row): void
    {
        if (!self::hasTable('ahg_ai_exclusion_history')) {
            return;
        }
        DB::table('ahg_ai_exclusion_history')->insert(['object_id' => $objectId, 'action' => $action] + $row);
    }

    private static function hasTable(string $table): bool
    {
        static $seen = [];

        return $seen[$table] ??= DB::schema()->hasTable($table);
    }
}
