<?php

declare(strict_types=1);

namespace AtomExtensions\Services\Search;

use Illuminate\Database\Capsule\Manager as DB;

class SearchAccessFilterService
{
    private static ?self $instance = null;

    /** @var callable[] fn(?int $userId): int[] - extra ids to hide, from plugins */
    private static array $sources = [];

    /**
     * Let a plugin hide further descriptions from non-administrators (for
     * example ahgMultiTenantPlugin: other tenants' records). The source gets
     * the user id and returns description ids. Every list, search, API and
     * record-page check that uses this service then applies it too.
     */
    public static function addRestrictionSource(callable $source): void
    {
        self::$sources[] = $source;
    }

    public static function getInstance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Descriptions hidden from this user in lists and search.
     *
     * @param bool $withIcipOdrl include ICIP restrictions/notices and ODRL
     *                           prohibitions. Lists pass true. A record page
     *                           passes false: ahgICIPPlugin and ahgResearchPlugin
     *                           run their own page flows there (an ICIP notice
     *                           is lifted by acknowledging it on that page).
     */
    public function getRestrictedObjectIds(?int $userId, bool $withIcipOdrl = true): array
    {
        $userContext = $this->getUserContext($userId);

        if ($userContext['is_administrator']) {
            return [];
        }

        $today = date('Y-m-d');

        // Classification restricted
        // Each source of restriction belongs to an optional plugin. Where its
        // tables are absent that plugin cannot have restricted anything, so the
        // source contributes no ids - it must not throw and take search down (#302).
        $classRestricted = !$this->has('object_security_classification', 'security_classification') ? [] : DB::table('object_security_classification as osc')
            ->join('security_classification as sc', 'sc.id', '=', 'osc.classification_id')
            ->where('osc.active', 1)
            ->where('sc.level', '>', $userContext['clearance_level'])
            ->pluck('osc.object_id')
            ->toArray();
        $classRestricted = $this->withDescendants($classRestricted);
        // An approved access request (ahgAccessRequestPlugin) lifts the classification
        // for that user and record - only the classification, never a closure or embargo.
        // Without this an approved request changed nothing: the record stayed denied.
        if ($classRestricted && $userId) {
            $classRestricted = array_values(array_diff($classRestricted, $this->grantedObjectIds($userId)));
        }

        // Donor restricted (closed items)
        $donorRestricted = !$this->has('object_rights_holder', 'donor_agreement', 'donor_agreement_restriction') ? [] : DB::table('object_rights_holder as orh')
            ->join('donor_agreement as da', 'da.donor_id', '=', 'orh.donor_id')
            ->join('donor_agreement_restriction as dar', 'dar.donor_agreement_id', '=', 'da.id')
            ->whereIn('dar.restriction_type', ['closure', 'permission_only', 'time_embargo', 'popia_restricted', 'legal_hold'])
            ->where(function ($q) use ($today) {
                $q->whereNull('dar.start_date')->orWhere('dar.start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('dar.end_date')->orWhere('dar.end_date', '>=', $today);
            })
            ->pluck('orh.object_id')
            ->toArray();
        $donorRestricted = $this->withDescendants($donorRestricted);

        $icipRestricted = $withIcipOdrl ? $this->icipRestricted($today, $userId) : [];
        $odrlRestricted = $withIcipOdrl ? $this->odrlRestricted() : [];

        if (!$this->has('rights_embargo')) {
            return array_values(array_unique(array_merge($classRestricted, $donorRestricted, $icipRestricted, $odrlRestricted)));
        }

        // Embargoed - query rights_embargo table for full embargoes
        // Only full embargoes should hide from search; other types allow metadata viewing
        $embargoedQuery = DB::table('rights_embargo')
            ->where('status', 'active')
            ->where('embargo_type', 'full')
            ->where('start_date', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date') // Perpetual embargo
                    ->orWhere('end_date', '>=', $today);
            });

        // If user is authenticated, check for embargo exceptions
        if ($userId && $this->has('embargo_exception')) {
            // An exception can name the user or one of their groups.
            $userExceptions = DB::table('embargo_exception as ee')
                ->join('rights_embargo as re', 're.id', '=', 'ee.embargo_id')
                ->where(function ($q) use ($userId) {
                    $q->where(function ($u) use ($userId) {
                        $u->where('ee.exception_type', 'user')->where('ee.exception_id', $userId);
                    })->orWhere(function ($g) use ($userId) {
                        $g->where('ee.exception_type', 'group')
                            ->whereIn('ee.exception_id', DB::table('acl_user_group')->where('user_id', $userId)->select('group_id'));
                    });
                })
                ->where(function ($q) {
                    $now = date('Y-m-d');
                    $q->whereNull('ee.valid_from')->orWhere('ee.valid_from', '<=', $now);
                })
                ->where(function ($q) {
                    $now = date('Y-m-d');
                    $q->whereNull('ee.valid_until')->orWhere('ee.valid_until', '>=', $now);
                })
                ->pluck('re.object_id')
                ->toArray();

            // Exclude objects where user has an exception
            if (!empty($userExceptions)) {
                $embargoedQuery->whereNotIn('object_id', $userExceptions);
            }
        }

        $embargoed = $this->withDescendants($embargoedQuery->pluck('object_id')->toArray());

        $fromSources = [];
        foreach (self::$sources as $source) {
            // Not caught: like the sources above, a failure propagates, and the
            // record-page check fails closed on it rather than showing the record.
            $fromSources = array_merge($fromSources, array_map('intval', (array) $source($userId)));
        }

        return array_values(array_unique(array_merge($classRestricted, $donorRestricted, $embargoed, $icipRestricted, $odrlRestricted, $fromSources)));
    }

    /** @var array<string, int[]> restricted ids per viewer, for this request */
    private array $listCache = [];

    /**
     * Of these description ids, the ones this viewer may see in any list, search helper, feed or record
     * reference: published (unless the viewer sees drafts) and not hidden by classification, donor
     * restriction, full embargo, ICIP or ODRL (#252). Order is kept.
     */
    public function visibleIds(array $ids, ?int $userId, bool $seesDrafts): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        if (!$seesDrafts) {
            $published = array_map('intval', DB::table('status')->whereIn('object_id', $ids)
                ->where('type_id', 158)->where('status_id', 160)->pluck('object_id')->all());
            $ids = array_values(array_intersect($ids, $published));
        }
        $key = (string) $userId;
        $hidden = $this->listCache[$key] ??= $this->getRestrictedObjectIds($userId);

        return $hidden ? array_values(array_diff($ids, $hidden)) : $ids;
    }

    /** visibleIds() for one description. */
    public function canSee(int $id, ?int $userId, bool $seesDrafts): bool
    {
        return [] !== $this->visibleIds([$id], $userId, $seesDrafts);
    }

    /**
     * The signed-in viewer of this request: [user id or null, sees drafts]. Drafts are for staff
     * (administrator, editor, contributor) and groups granted "View draft", as in the description
     * browse and the treeview; being signed in is not enough.
     */
    public static function viewer(): array
    {
        try {
            $user = \sfContext::getInstance()->getUser();
        } catch (\Throwable $e) {
            return [null, false];
        }
        $id = $user->isAuthenticated() ? (int) $user->getAttribute('user_id') : 0;
        if (!$id) {
            return [null, false];
        }
        try {
            $drafts = $user->hasCredential(['administrator', 'editor', 'contributor'], false)
                || \AtomExtensions\Services\AclService::check((object) ['id' => 1], 'viewDraft', $user->user ?? null);
        } catch (\Throwable $e) {
            $drafts = false; // fail closed
        }

        return [$id, $drafts];
    }

    /** visibleIds() for the viewer of this request. */
    public function visibleToViewer(array $ids): array
    {
        [$userId, $drafts] = self::viewer();

        return $this->visibleIds($ids, $userId, $drafts);
    }

    /** Whether the viewer of this request may see this record's draft status: published, or staff (#252). */
    public function viewerMaySeeDraftState(int $id): bool
    {
        return self::viewer()[1]
            || DB::table('status')->where('object_id', $id)->where('type_id', 158)->where('status_id', 160)->exists();
    }

    /**
     * Keep only the records (objects with an id) the viewer of this request may see, in order (#252).
     *
     * @return object[]
     */
    public function filterVisible($items): array
    {
        $items = is_array($items) ? array_values($items) : iterator_to_array($items, false);
        $keep = array_flip($this->visibleToViewer(array_map(static fn ($i) => (int) $i->id, $items)));

        return array_values(array_filter($items, static fn ($i) => isset($keep[(int) $i->id])));
    }

    /** canSee() for the viewer of this request. */
    public function viewerCanSee(int $id): bool
    {
        return [] !== $this->visibleToViewer([$id]);
    }

    /**
     * Whether a record page must be refused: classification, donor
     * restriction, full embargo, and an ODRL prohibition on use (search already
     * hides those records; no research plugin page flow guards the record page,
     * its exports or its files, so they leaked on 30 Nov 2026). ICIP is left to
     * its own flow, which carries the steward and acknowledgement exceptions.
     */
    public function isRestricted(int $objectId, ?int $userId): bool
    {
        return in_array($objectId, $this->getRestrictedObjectIds($userId, false), true)
            || (!$this->getUserContext($userId)['is_administrator'] && in_array($objectId, $this->odrlRestricted(), true));
    }

    /**
     * Whether an embargo withholds this kind of file (140 master, 141 reference,
     * 142 thumbnail) of a record. An embargo also covers everything below its
     * record (Dr Pieterse, 30 Nov 2026), except one on the root. The types follow
     * EmbargoService: thumbnails are withheld by full and metadata_only, the other
     * files by every type except partial. A user with an exception on that embargo
     * is not held back by it. Staff bypass is the caller's decision.
     */
    public function isFileEmbargoed(int $objectId, int $usageId, ?int $userId = null): bool
    {
        if ($objectId <= 1 || !$this->has('rights_embargo')) {
            return false;
        }
        $node = DB::table('information_object')->where('id', $objectId)->first(['lft', 'rgt']);
        if (!$node) {
            return false;
        }
        $today = date('Y-m-d');
        $embargoes = DB::table('rights_embargo as e')
            ->join('information_object as io', 'io.id', '=', 'e.object_id')
            ->where('io.id', '<>', 1)->where('io.lft', '<=', $node->lft)->where('io.rgt', '>=', $node->rgt)
            ->where('e.status', 'active')
            ->where(function ($q) use ($today) {
                $q->whereNull('e.start_date')->orWhere('e.start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('e.end_date')->orWhere('e.end_date', '>=', $today);
            })
            ->get(['e.id', 'e.embargo_type']);
        foreach ($embargoes as $e) {
            $withholds = 142 === $usageId ? in_array($e->embargo_type, ['full', 'metadata_only'], true) : 'partial' !== $e->embargo_type;
            if ($withholds && !($userId && $this->hasEmbargoException((int) $e->id, $userId))) {
                return true;
            }
        }

        return false;
    }

    private function hasEmbargoException(int $embargoId, int $userId): bool
    {
        if (!$this->has('embargo_exception')) {
            return false;
        }
        $today = date('Y-m-d');

        return DB::table('embargo_exception')->where('embargo_id', $embargoId)
            ->where(function ($q) use ($userId) {
                $q->where(function ($u) use ($userId) {
                    $u->where('exception_type', 'user')->where('exception_id', $userId);
                })->orWhere(function ($g) use ($userId) {
                    $g->where('exception_type', 'group')
                        ->whereIn('exception_id', DB::table('acl_user_group')->where('user_id', $userId)->select('group_id'));
                });
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('valid_from')->orWhere('valid_from', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today);
            })
            ->exists();
    }

    /**
     * Records the user holds an active object access grant for (approved access
     * requests), with descendants where the grant includes them.
     *
     * @return int[]
     */
    private function grantedObjectIds(int $userId): array
    {
        if (!$this->has('object_access_grant')) {
            return [];
        }
        $ids = [];
        $grants = DB::table('object_access_grant')
            ->where('user_id', $userId)->where('object_type', 'information_object')
            ->where('active', 1)->whereNull('revoked_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', date('Y-m-d'));
            })
            ->get(['object_id', 'include_descendants']);
        foreach ($grants as $g) {
            $ids[(int) $g->object_id] = true;
            if ((int) $g->include_descendants) {
                $node = DB::table('information_object')->where('id', $g->object_id)->first(['lft', 'rgt']);
                if ($node) {
                    foreach (DB::table('information_object')->whereBetween('lft', [$node->lft, $node->rgt])->pluck('id') as $id) {
                        $ids[(int) $id] = true;
                    }
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * A restriction on a description also covers everything below it. The
     * root description is never expanded, so a stray row cannot hide the catalogue.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    private function withDescendants(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $nodes = DB::table('information_object')->whereIn('id', $ids)->where('id', '<>', 1)
            ->whereRaw('rgt > lft + 1')->orderBy('lft')->get(['lft', 'rgt']);
        $ranges = [];
        $end = 0;
        foreach ($nodes as $node) {
            if ((int) $node->lft > $end) { // skips nodes already inside a wider range
                $ranges[] = [(int) $node->lft, (int) $node->rgt];
                $end = (int) $node->rgt;
            }
        }
        if (!$ranges) {
            return $ids;
        }
        $below = DB::table('information_object')->where(function ($q) use ($ranges) {
            foreach ($ranges as $range) {
                $q->orWhereBetween('lft', $range);
            }
        })->pluck('id')->all();

        return array_values(array_unique(array_merge(array_map('intval', $ids), array_map('intval', $below))));
    }

    /**
     * ICIP (Indigenous cultural and intellectual property, ahgICIPPlugin): an
     * active access restriction, or an active cultural notice whose type
     * blocks access, on the record or on an ancestor whose entry applies to
     * descendants. A blocking notice the user has already acknowledged no
     * longer hides the record from them.
     *
     * @return int[]
     */
    private function icipRestricted(string $today, ?int $userId): array
    {
        $ids = [];
        $sources = [];
        if ($this->has('icip_access_restriction')) {
            $sources[] = DB::table('icip_access_restriction as e')
                ->where(function ($q) use ($today) {
                    $q->whereNull('e.start_date')->orWhere('e.start_date', '<=', $today);
                })
                ->where(function ($q) use ($today) {
                    $q->whereNull('e.end_date')->orWhere('e.end_date', '>=', $today);
                });
        }
        if ($this->has('icip_cultural_notice', 'icip_cultural_notice_type')) {
            $sources[] = DB::table('icip_cultural_notice as e')
                ->join('icip_cultural_notice_type as t', 't.id', '=', 'e.notice_type_id')
                ->where('t.is_active', 1)->where('t.blocks_access', 1)
                ->when($userId && $this->has('icip_notice_acknowledgement'), function ($q) use ($userId) {
                    $q->whereNotExists(function ($a) use ($userId) {
                        $a->select(DB::raw(1))->from('icip_notice_acknowledgement as ack')
                            ->whereColumn('ack.notice_id', 'e.id')->where('ack.user_id', $userId);
                    });
                })
                ->where(function ($q) use ($today) {
                    $q->whereNull('e.start_date')->orWhere('e.start_date', '<=', $today);
                })
                ->where(function ($q) use ($today) {
                    $q->whereNull('e.end_date')->orWhere('e.end_date', '>=', $today);
                });
        }

        // A steward is exempt only from their own community's entries, so a record
        // also restricted by another community stays hidden from them.
        $stewarded = $userId && $this->has('icip_community_steward');

        foreach ($sources as $source) {
            $rows = (clone $source)
                ->when($stewarded, function ($q) use ($userId) {
                    $q->whereNotExists(function ($s) use ($userId) {
                        $s->select(DB::raw(1))->from('icip_community_steward as cs')
                            ->whereColumn('cs.community_id', 'e.community_id')
                            ->where('cs.user_id', $userId);
                    });
                })
                ->get(['e.information_object_id', 'e.applies_to_descendants']);
            foreach ($rows as $row) {
                $ids[(int) $row->information_object_id] = true;
                if ((int) $row->applies_to_descendants) {
                    $node = DB::table('information_object')->where('id', $row->information_object_id)->first(['lft', 'rgt']);
                    if ($node) {
                        foreach (DB::table('information_object')->whereBetween('lft', [$node->lft, $node->rgt])->pluck('id') as $id) {
                            $ids[(int) $id] = true;
                        }
                    }
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * ODRL "use" prohibitions (ahgResearchPlugin research_rights_policy) - the
     * rule ahgPortableExportPlugin's DisclosureGate already applies.
     *
     * @return int[]
     */
    private function odrlRestricted(): array
    {
        if (!$this->has('research_rights_policy')) {
            return [];
        }

        return array_map('intval', DB::table('research_rights_policy')
            ->whereIn('target_type', ['archival_description', 'information_object'])
            ->where('policy_type', 'prohibition')
            ->where('action_type', 'use')
            ->pluck('target_id')->all());
    }

    /** Table presence, cached for the request. */
    private function has(string ...$tables): bool
    {
        static $known = [];

        foreach ($tables as $t) {
            if (!isset($known[$t])) {
                try {
                    $known[$t] = DB::schema()->hasTable($t);
                } catch (\Throwable $e) {
                    $known[$t] = false;
                }
            }
            if (!$known[$t]) {
                return false;
            }
        }

        return true;
    }

    private function getUserContext(?int $userId): array
    {
        if (null === $userId) {
            return ['user_id' => null, 'is_administrator' => false, 'clearance_level' => 0];
        }

        $clearance = !$this->has('user_security_clearance', 'security_classification') ? 0 : DB::table('user_security_clearance as usc')
            ->join('security_classification as sc', 'sc.id', '=', 'usc.classification_id')
            ->where('usc.user_id', $userId)
            ->where(function ($q) {
                $q->whereNull('usc.expires_at')->orWhere('usc.expires_at', '>', date('Y-m-d H:i:s'));
            })
            ->value('sc.level') ?? 0;

        $isAdmin = DB::table('acl_user_group')
            ->where('user_id', $userId)
            ->where('group_id', 100)
            ->exists();

        return ['user_id' => $userId, 'is_administrator' => $isAdmin, 'clearance_level' => $clearance];
    }
}
