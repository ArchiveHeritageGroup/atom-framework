<?php

namespace AtomExtensions\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * #233: a deleted digital object's files are moved to a trash folder, not
 * unlinked, and its rows are kept as JSON in ahg_trash. An administrator can
 * restore it (Preservation > Deleted files) until the retention has passed;
 * then trash:purge removes the files for good. Twin of Heratio's
 * DigitalObjectTrash (heratio#1734), same table shape.
 *
 * Off unless the setting trash_path names a folder (it should sit outside the
 * web root and on the same volume as uploads/r, so a move is a rename), and
 * trash_retention_days is above 0 (default 90, as agreed with Heratio on
 * 20 Nov 2026). Off means deletes work as before.
 */
class DigitalObjectTrashService
{
    public const TABLE = 'ahg_trash';

    public static function enabled(): bool
    {
        try {
            return '' !== self::root() && self::retentionDays() > 0
                && DB::schema()->hasTable(self::TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function retentionDays(): int
    {
        return max(0, AhgSettingsService::getInt('trash_retention_days', 90));
    }

    public static function root(): string
    {
        return rtrim((string) AhgSettingsService::get('trash_path', ''), '/');
    }

    /** The file of a digital_object row on disk, or null when it has no file. */
    public static function diskPath(object $do, string $uploadDir): ?string
    {
        if (empty($do->path) || empty($do->name)) {
            return null;
        }
        $path = (string) $do->path;
        if (0 === strpos($path, '/uploads/')) {
            $path = substr($path, 9);
        }

        return rtrim($uploadDir, '/').'/'.ltrim($path, '/').$do->name;
    }

    /**
     * Move a digital object (master and derivatives) to the trash and keep its
     * rows. Returns the trash id, or null when it could not be moved (nothing is
     * moved then, and the caller must not delete). The caller still deletes the
     * rows itself, and must not unlink the files.
     */
    public static function put(int $digitalObjectId, string $uploadDir, ?int $userId = null): ?int
    {
        $master = DB::table('digital_object')->where('id', $digitalObjectId)->first();
        if (!$master) {
            return null;
        }
        $objects = array_merge([$master], DB::table('digital_object')->where('parent_id', $digitalObjectId)->orderBy('id')->get()->all());
        $ids = array_map(fn ($o) => (int) $o->id, $objects);

        $dir = self::root().'/'.date('Y-m-d').'/'.$digitalObjectId;
        $files = [];
        $undo = function () use (&$files) {
            foreach ($files as $f) {
                @rename($f['to'], $f['from']);
            }
        };
        foreach ($objects as $obj) {
            $from = self::diskPath($obj, $uploadDir);
            if (!$from || !is_file($from)) {
                continue;
            }
            // A file another digital object also uses (one upload on several
            // records) stays where it is, as the plain delete leaves it.
            if (DB::table('digital_object')->where('path', $obj->path)->where('name', $obj->name)->whereNotIn('id', $ids)->exists()) {
                continue;
            }
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                $undo();
                error_log('[trash] cannot create '.$dir);

                return null;
            }
            $to = $dir.'/'.$obj->id.'-'.basename($from);
            $sha = @hash_file('sha256', $from) ?: null;
            if (!@rename($from, $to)) {
                $undo();
                error_log('[trash] cannot move '.$from.' to '.$to);

                return null;
            }
            $files[] = ['digital_object_id' => (int) $obj->id, 'from' => $from, 'to' => $to, 'sha256' => $sha];
        }

        $propIds = DB::table('property')->whereIn('object_id', $ids)->pluck('id')->all();
        $rows = [
            'object' => self::rows(DB::table('object')->whereIn('id', $ids)),
            'digital_object' => array_map(fn ($o) => (array) $o, $objects),
            'property' => self::rows(DB::table('property')->whereIn('id', $propIds)),
            'property_i18n' => $propIds ? self::rows(DB::table('property_i18n')->whereIn('id', $propIds)) : [],
            'slug' => self::rows(DB::table('slug')->whereIn('object_id', $ids)),
        ];

        try {
            $trashId = (int) DB::table(self::TABLE)->insertGetId([
                'digital_object_id' => $digitalObjectId,
                'information_object_id' => $master->object_id ?? null,
                'name' => mb_substr((string) ($master->name ?? ''), 0, 500),
                'rows_json' => json_encode($rows),
                'files_json' => json_encode($files),
                'status' => 'trashed',
                'deleted_by' => $userId,
                'deleted_at' => date('Y-m-d H:i:s'),
                'purge_after' => date('Y-m-d H:i:s', time() + 86400 * self::retentionDays()),
            ]);
        } catch (\Throwable $e) {
            $undo();
            error_log('[trash] cannot record trash for digital object '.$digitalObjectId.': '.$e->getMessage());

            return null;
        }
        self::premis($digitalObjectId, $master->object_id ?? null, 'Moved to the trash for '.self::retentionDays().' days', $userId);

        return $trashId;
    }

    /**
     * Put the files and rows back. Returns null on success, else the reason it
     * could not (nothing is changed then).
     */
    public static function restore(int $trashId, ?int $userId = null): ?string
    {
        $t = DB::table(self::TABLE)->where('id', $trashId)->where('status', 'trashed')->first();
        if (!$t) {
            return 'not in the trash';
        }
        $rows = json_decode((string) $t->rows_json, true) ?: [];
        $files = json_decode((string) $t->files_json, true) ?: [];
        if ($t->information_object_id && !DB::table('object')->where('id', $t->information_object_id)->exists()) {
            return 'the record it belonged to has been deleted';
        }
        if ($t->information_object_id && DB::table('digital_object')->where('object_id', $t->information_object_id)->whereNull('parent_id')->exists()) {
            return 'the record has another digital object now; delete that first';
        }
        if (DB::table('object')->whereIn('id', array_column($rows['object'] ?? [], 'id'))->exists()) {
            return 'its ids are in use again';
        }
        foreach ($files as $f) {
            if (!is_file($f['to'])) {
                return 'a file is missing from the trash: '.basename($f['to']);
            }
            if (file_exists($f['from'])) {
                return 'a file already exists where it would go back: '.basename($f['from']);
            }
        }

        $moved = [];
        foreach ($files as $f) {
            if (!is_dir(dirname($f['from'])) && !@mkdir(dirname($f['from']), 0775, true) && !is_dir(dirname($f['from']))) {
                break;
            }
            if (!@rename($f['to'], $f['from'])) {
                break;
            }
            $moved[] = $f;
        }
        if (count($moved) !== count($files)) {
            foreach ($moved as $f) {
                @rename($f['from'], $f['to']);
            }

            return 'a file could not be moved back';
        }

        try {
            DB::connection()->transaction(function () use ($rows) {
                // Masters before derivatives (parent_id), objects before their rows.
                foreach (['object', 'digital_object', 'property', 'property_i18n', 'slug'] as $table) {
                    foreach ($rows[$table] ?? [] as $row) {
                        DB::table($table)->insert($row);
                    }
                }
            });
        } catch (\Throwable $e) {
            foreach ($files as $f) {
                @rename($f['from'], $f['to']);
            }
            error_log('[trash] restore of trash#'.$trashId.' failed: '.$e->getMessage());

            return 'the rows could not be put back';
        }
        DB::table(self::TABLE)->where('id', $trashId)->update(['status' => 'restored', 'restored_at' => date('Y-m-d H:i:s')]);
        self::premis((int) $t->digital_object_id, $t->information_object_id, 'Restored from the trash', $userId, 'restoration');

        return null;
    }

    /** Remove the files for good. False when it is not in the trash. */
    public static function purge(int $trashId, ?int $userId = null): bool
    {
        $t = DB::table(self::TABLE)->where('id', $trashId)->where('status', 'trashed')->first();
        if (!$t) {
            return false;
        }
        foreach (json_decode((string) $t->files_json, true) ?: [] as $f) {
            if (is_file($f['to'])) {
                @unlink($f['to']);
            }
            @rmdir(dirname($f['to']));
            @rmdir(dirname($f['to'], 2));
        }
        DB::table(self::TABLE)->where('id', $trashId)->update(['status' => 'purged', 'purged_at' => date('Y-m-d H:i:s')]);
        self::premis((int) $t->digital_object_id, $t->information_object_id, 'Purged from the trash', $userId);

        return true;
    }

    /** Purge everything past its retention. Returns how many were purged. */
    public static function purgeExpired(): int
    {
        if (!DB::schema()->hasTable(self::TABLE)) {
            return 0;
        }
        $n = 0;
        foreach (DB::table(self::TABLE)->where('status', 'trashed')->where('purge_after', '<=', date('Y-m-d H:i:s'))->pluck('id') as $id) {
            $n += self::purge((int) $id) ? 1 : 0;
        }

        return $n;
    }

    private static function rows($query): array
    {
        return array_map(fn ($r) => (array) $r, $query->get()->all());
    }

    /** A PREMIS event, when the preservation plugin's table is there. */
    private static function premis(int $doId, $ioId, string $detail, ?int $userId, string $type = 'deletion'): void
    {
        try {
            if (!DB::schema()->hasTable('preservation_event')) {
                return;
            }
            // preservation_event has cascading foreign keys to digital_object and
            // information_object, so the deleted object is named in linking_object
            // (a row keyed on it would be refused, or vanish with it).
            $isDescription = $ioId && DB::table('information_object')->where('id', (int) $ioId)->exists();
            DB::table('preservation_event')->insert([
                'digital_object_id' => null,
                'information_object_id' => $isDescription ? (int) $ioId : null,
                'linking_object_type' => 'digital_object',
                'linking_object_value' => (string) $doId,
                'event_type' => $type,
                'event_datetime' => date('Y-m-d H:i:s'),
                'event_detail' => $detail,
                'event_outcome' => 'success',
                'linking_agent_type' => $userId ? 'user' : 'system',
                'linking_agent_value' => $userId ? (string) $userId : php_uname('n'),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            error_log('[trash] PREMIS event not written: '.$e->getMessage());
        }
    }
}
