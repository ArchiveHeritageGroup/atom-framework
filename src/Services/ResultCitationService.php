<?php

namespace AtomFramework\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * "Cite these results" (catalogue#321, PSIS twin of heratio#1585).
 *
 * Stores a short-coded snapshot of a GLAM browse view or a catalogue-assistant
 * answer and writes its citation in Chicago, APA, BibTeX and RIS. A snapshot
 * keeps the browse parameters, the date, the result count, the software
 * versions and the search-index generation; for an AI answer also the model,
 * the inference receipt and the ids of the records it rested on.
 *
 * It never keeps a record title. A citation link re-runs the browse under the
 * reader's own rights, and the records an AI answer cites are listed only
 * where the reader may read them (published unless they may see drafts,
 * outside every restriction, and allowed by AtoM's own permissions).
 */
class ResultCitationService
{
    public const FORMATS = ['chicago', 'apa', 'bibtex', 'ris'];

    /** Browse parameters that are page state, not part of the result set. */
    private const DROP = ['page', '_token', '_ahg_csrf_token', 'ajax', 'cite', 'module', 'action', 'sf_culture'];

    private const PUBLICATION_STATUS_TYPE = 158;
    private const PUBLISHED = 160;

    /**
     * Browse parameters reduced to the ones that decide the result set, sorted
     * so the same view always gives the same key.
     *
     * @return array<string, string|string[]>
     */
    public static function cleanParams(array $params): array
    {
        $out = [];
        foreach ($params as $k => $v) {
            if (!is_string($k) || in_array($k, self::DROP, true) || strlen($k) > 40 || null === $v || '' === $v) {
                continue;
            }
            if (is_array($v)) {
                $v = array_values(array_map(static fn ($x) => mb_substr((string) $x, 0, 200), array_filter($v, 'is_scalar')));
                if ([] === $v) {
                    continue;
                }
            } elseif (is_scalar($v)) {
                $v = mb_substr((string) $v, 0, 500);
            } else {
                continue;
            }
            $out[$k] = $v;
        }
        ksort($out);

        return $out;
    }

    /** The key a browse view is remembered under in the viewer's session. */
    public static function browseKey(array $cleanParams): string
    {
        return substr(hash('sha256', json_encode($cleanParams, JSON_UNESCAPED_UNICODE)), 0, 16);
    }

    /**
     * Snapshot a GLAM browse view. The count is the one the browse page itself
     * worked out for this viewer, never one sent by the browser.
     */
    public static function citeBrowse(array $cleanParams, int $resultCount, ?int $userId): object
    {
        $query = trim((string) ($cleanParams['query'] ?? $cleanParams['subquery'] ?? ''));

        return self::store([
            'kind' => 'browse',
            'params' => json_encode($cleanParams, JSON_UNESCAPED_UNICODE),
            'query_text' => '' !== $query ? mb_substr($query, 0, 500) : null,
            'result_count' => max(0, $resultCount),
        ], $userId);
    }

    /**
     * Snapshot a catalogue-assistant answer. Only the holder of the chat
     * session may cite it: the message must belong to $sessionId. Null otherwise.
     */
    public static function citeAnswer(int $messageId, string $sessionId, ?int $userId): ?object
    {
        if ('' === $sessionId || !self::tableReady()) {
            return null;
        }
        $msg = DB::table('ahg_ai_chatbot_message')->where('id', $messageId)->where('role', 'assistant')->first();
        if (null === $msg || !hash_equals((string) $msg->session_id, $sessionId)) {
            return null;
        }
        $existing = DB::table('ahg_cited_view')->where('kind', 'answer')->where('source_id', $messageId)->first();
        if (null !== $existing) {
            return $existing;
        }
        $question = DB::table('ahg_ai_chatbot_message')->where('session_id', $msg->session_id)
            ->where('role', 'user')->where('id', '<', $messageId)->orderByDesc('id')->value('content');
        $slugs = array_values(array_filter(array_map(static fn ($s) => is_array($s) ? ($s['slug'] ?? null) : null, (array) json_decode((string) $msg->sources, true))));
        $ids = $slugs ? array_values(array_unique(array_map('intval', DB::table('slug')->whereIn('slug', $slugs)->pluck('object_id')->all()))) : [];

        // The provenance receipt the answer was recorded under (ahgProvenancePlugin).
        $receipt = null;
        try {
            $receipt = DB::table('ahg_ai_inference')->where('target_entity_type', 'ai_chatbot_message')
                ->where('target_entity_id', $messageId)->orderByDesc('id')->first(['uuid', 'model_name', 'output_hash']);
        } catch (\Throwable $e) {
            // no provenance table on this site: the citation says no receipt was recorded
        }

        return self::store([
            'kind' => 'answer',
            'query_text' => null !== $question ? mb_substr((string) $question, 0, 500) : null,
            'result_count' => count($ids),
            'ai_model' => $receipt->model_name ?? ($msg->model ?: null),
            'ai_receipt' => $receipt->uuid ?? null,
            'ai_receipt_hash' => $receipt->output_hash ?? null,
            'record_ids' => json_encode($ids),
            'source_id' => $messageId,
        ], $userId);
    }

    public static function find(string $code): ?object
    {
        if (1 !== preg_match('/^[a-z0-9]{8}$/', $code) || !self::tableReady()) {
            return null;
        }

        return DB::table('ahg_cited_view')->where('code', $code)->first();
    }

    /**
     * The cited records the current reader may read, with their live titles,
     * in the order cited.
     *
     * @return list<object>
     */
    public static function visibleRecords(object $cite, string $culture = 'en'): array
    {
        $ids = array_map('intval', (array) json_decode((string) $cite->record_ids, true));
        if ([] === $ids) {
            return [];
        }
        $published = array_flip(array_map('intval', DB::table('status')->whereIn('object_id', $ids)
            ->where('type_id', self::PUBLICATION_STATUS_TYPE)->where('status_id', self::PUBLISHED)->pluck('object_id')->all()));
        $readable = [];
        foreach (\AtomExtensions\Services\RecordAccess::readableRecordIds($ids) as $id) {
            if (isset($published[$id]) || self::canViewDraft($id)) {
                $readable[] = $id;
            }
        }
        if ([] === $readable) {
            return [];
        }
        $rows = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as i', static function ($j) use ($culture) {
                $j->on('i.id', '=', 'io.id')->where('i.culture', '=', $culture);
            })
            ->leftJoin('information_object_i18n as f', 'f.id', '=', 'io.id')
            ->leftJoin('slug', 'slug.object_id', '=', 'io.id')
            ->whereIn('io.id', $readable)
            ->whereRaw('f.culture = io.source_culture')
            ->get(['io.id', 'io.identifier', 'slug.slug', DB::raw("COALESCE(NULLIF(i.title, ''), f.title) AS title")])
            ->keyBy('id');

        return array_values(array_filter(array_map(static fn ($id) => $rows[$id] ?? null, $readable)));
    }

    /** The citation in one format. */
    public static function format(object $cite, string $format, string $baseUrl, string $culture = 'en'): string
    {
        $f = self::facts($cite, $baseUrl);
        switch ($format) {
            case 'chicago':
                return "{$f['repo']}. \u{201C}{$f['title']}.\u{201D} {$f['what']}, {$f['version']}. Accessed {$f['accessedLong']}. {$f['url']}.";
            case 'apa':
                return "{$f['repo']}. ({$f['year']}). {$f['title']} [{$f['what']}]. {$f['version']}. Retrieved {$f['accessedLong']}, from {$f['url']}";
            case 'bibtex':
                return self::bibtex($cite, $f, $culture);
            case 'ris':
                return self::ris($cite, $f, $culture);
        }

        return '';
    }

    /** @return array<string, string> */
    public static function facts(object $cite, string $baseUrl): array
    {
        $t = strtotime((string) $cite->created_at) ?: time();
        $count = (int) $cite->result_count;
        $q = (string) $cite->query_text;
        $short = mb_strlen($q) > 160 ? mb_substr($q, 0, 159)."\u{2026}" : $q;
        if ('answer' === $cite->kind) {
            $title = 'Answer by the catalogue assistant'.('' !== $q ? " to \u{2018}{$short}\u{2019}" : '');
            $what = 'AI-generated answer, model '.($cite->ai_model ?: 'unrecorded').', resting on '.$count.' '.(1 === $count ? 'record' : 'records');
        } else {
            $title = ('' !== $q ? "Search for \u{2018}{$short}\u{2019}" : 'Catalogue browse').self::filterText($cite);
            $what = 'Search results, '.number_format($count).' '.(1 === $count ? 'record' : 'records').('staff' === $cite->viewer_scope ? ' (signed-in view)' : '');
        }

        return [
            'repo' => self::repositoryName(),
            'title' => $title,
            'what' => $what,
            'version' => (string) $cite->software_version,
            'year' => date('Y', $t),
            'date' => date('Y-m-d', $t),
            'accessedLong' => date('F j, Y', $t),
            'url' => rtrim($baseUrl, '/').'/glam/cite/'.$cite->code,
            'receipt' => $cite->ai_receipt ? 'inference receipt '.$cite->ai_receipt : '',
        ];
    }

    /**
     * The software that produced the view: AtoM, the AHG Extensions and the
     * framework, as installed now.
     */
    public static function softwareVersion(): string
    {
        $root = class_exists('\sfConfig') ? (string) \sfConfig::get('sf_root_dir') : dirname(__DIR__, 3);
        $read = static function (string $file): string {
            $v = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;

            return is_array($v) && isset($v['version']) ? (string) $v['version'] : '';
        };
        $parts = [];
        if (class_exists('\qubitConfiguration') && defined('\qubitConfiguration::VERSION')) {
            $parts[] = 'AtoM '.\qubitConfiguration::VERSION;
        }
        // ponytail: the plugins' version.json is written by their release script and
        // is not in git, so a site updated by checking out a tag has none and the
        // citation names AtoM and the framework only. Reading the tag from .git
        // would close that if it matters.
        if ('' !== ($p = $read($root.'/atom-ahg-plugins/version.json'))) {
            $parts[] = 'AHG Extensions '.$p;
        }
        if ('' !== ($fw = $read($root.'/atom-framework/version.json'))) {
            $parts[] = 'framework '.$fw;
        }

        return mb_substr($parts ? implode(', ', $parts) : 'unknown', 0, 100);
    }

    /**
     * The search index's generation: Elasticsearch's uuid for the description
     * index, which changes whenever the index is rebuilt. Null when unreadable.
     */
    public static function indexGeneration(): ?string
    {
        $cacheKey = 'ahg_cite_index_generation';
        if (function_exists('apcu_fetch')) {
            $hit = apcu_fetch($cacheKey, $ok);
            if ($ok) {
                return '' === $hit ? null : $hit;
            }
        }
        $uuid = null;
        try {
            $host = class_exists('\sfConfig') ? (string) \sfConfig::get('app_opensearch_host', 'localhost') : 'localhost';
            $port = class_exists('\sfConfig') ? (int) \sfConfig::get('app_opensearch_port', 9200) : 9200;
            $prefix = class_exists('\sfConfig') ? (string) \sfConfig::get('app_opensearch_index_name', '') : '';
            if ('' === $prefix) {
                $prefix = (string) DB::connection()->getDatabaseName();
            }
            $ch = curl_init("http://{$host}:{$port}/{$prefix}_qubitinformationobject/_settings");
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 1]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $json = 200 === $code ? json_decode((string) $body, true) : null;
            $first = is_array($json) ? reset($json) : null;
            $uuid = is_array($first) && is_string($first['settings']['index']['uuid'] ?? null) ? $first['settings']['index']['uuid'] : null;
        } catch (\Throwable $e) {
            $uuid = null;
        }
        if (function_exists('apcu_store')) {
            apcu_store($cacheKey, (string) $uuid, 600);
        }

        return $uuid;
    }

    public static function tableReady(): bool
    {
        static $ready = null;
        if (null === $ready) {
            try {
                $ready = DB::schema()->hasTable('ahg_cited_view');
            } catch (\Throwable $e) {
                $ready = false;
            }
        }

        return $ready;
    }

    private static function store(array $row, ?int $userId): object
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; ++$i) {
                $code .= 'abcdefghijklmnopqrstuvwxyz0123456789'[random_int(0, 35)];
            }
        } while (DB::table('ahg_cited_view')->where('code', $code)->exists());

        $row += [
            'code' => $code,
            'viewer_scope' => $userId ? 'staff' : 'public',
            'software_version' => self::softwareVersion(),
            'index_generation' => self::indexGeneration(),
            'created_by' => $userId,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $id = DB::table('ahg_cited_view')->insertGetId($row);

        return DB::table('ahg_cited_view')->where('id', $id)->first();
    }

    private static function canViewDraft(int $id): bool
    {
        try {
            $resource = class_exists('\QubitInformationObject') ? \QubitInformationObject::getById($id) : null;

            return null !== $resource && class_exists('\QubitAcl') && \QubitAcl::check($resource, 'viewDraft');
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function filterText(object $cite): string
    {
        $params = (array) json_decode((string) $cite->params, true);
        unset($params['query'], $params['subquery'], $params['view'], $params['sort'], $params['sortDir'], $params['dir'], $params['limit']);
        $parts = [];
        foreach ($params as $k => $v) {
            $parts[] = $k.': '.(is_array($v) ? implode('|', $v) : $v);
        }

        return $parts ? ' ('.implode('; ', $parts).')' : '';
    }

    private static function note(object $cite, array $f, string $culture): string
    {
        $bits = [$f['what'], $f['version']];
        if ($cite->index_generation) {
            $bits[] = 'search index generation '.$cite->index_generation;
        }
        if ('' !== $f['receipt']) {
            $bits[] = $f['receipt'];
        }
        if ('answer' === $cite->kind) {
            $ids = array_filter(array_map(static fn ($r) => $r->identifier ?: $r->slug, self::visibleRecords($cite, $culture)));
            if ($ids) {
                $bits[] = 'records: '.implode(', ', $ids);
            }
        }

        return implode('; ', $bits);
    }

    private static function bibtex(object $cite, array $f, string $culture): string
    {
        $e = static fn (string $s) => str_replace(['\\', '{', '}', '%', '&', '#', '_'], ['\\textbackslash{}', '\\{', '\\}', '\\%', '\\&', '\\#', '\\_'], $s);

        return "@misc{cite-{$cite->code},\n"
            ."  author = {{{$e($f['repo'])}}},\n"
            ."  title = {{$e($f['title'])}},\n"
            ."  year = {{$f['year']}},\n"
            ."  howpublished = {\\url{{$f['url']}}},\n"
            ."  urldate = {{$f['date']}},\n"
            ."  note = {{$e(self::note($cite, $f, $culture))}}\n}";
    }

    private static function ris(object $cite, array $f, string $culture): string
    {
        $v = static fn (string $s) => preg_replace('/\s+/', ' ', $s);

        return implode("\r\n", [
            'TY  - '.('answer' === $cite->kind ? 'GEN' : 'DBASE'),
            'AU  - '.$v($f['repo']),
            'TI  - '.$v($f['title']),
            'PY  - '.$f['year'],
            'DA  - '.str_replace('-', '/', $f['date']),
            'Y2  - '.str_replace('-', '/', $f['date']),
            'UR  - '.$f['url'],
            'N1  - '.$v(self::note($cite, $f, $culture)),
            'ER  - ',
        ])."\r\n";
    }

    private static function repositoryName(): string
    {
        try {
            $id = DB::table('setting')->where('name', 'siteTitle')->value('id');
            $name = $id ? trim((string) DB::table('setting_i18n')->where('id', $id)->where('culture', 'en')->value('value')) : '';
        } catch (\Throwable $e) {
            $name = '';
        }

        return '' !== $name ? $name : 'Archival catalogue';
    }
}
