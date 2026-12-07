<?php

namespace AtomFramework\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Create and delete rows in AtoM's `relation` table, for any plugin.
 *
 * relation.id is a QubitObject id and is not auto_increment, so a relation needs
 * its `object` row first; a bare insert fails under MySQL STRICT mode.
 */
final class RelationWriter
{
    /** @return int the new relation id */
    public static function create(int $subjectId, int $objectId, int $typeId, string $sourceCulture = 'en'): int
    {
        $id = (int) DB::table('object')->insertGetId([
            'class_name' => 'QubitRelation',
            'created_at' => DB::raw('NOW()'),
            'updated_at' => DB::raw('NOW()'),
            'serial_number' => 0,
        ]);
        DB::table('relation')->insert([
            'id' => $id,
            'subject_id' => $subjectId,
            'object_id' => $objectId,
            'type_id' => $typeId,
            'source_culture' => $sourceCulture,
        ]);

        return $id;
    }

    /** Delete a relation with its i18n rows and its `object` row. */
    public static function delete(int $id): void
    {
        DB::table('relation_i18n')->where('id', $id)->delete();
        DB::table('relation')->where('id', $id)->delete();
        DB::table('object')->where('id', $id)->where('class_name', 'QubitRelation')->delete();
    }
}
