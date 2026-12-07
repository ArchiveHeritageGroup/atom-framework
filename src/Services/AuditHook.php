<?php

namespace AtomFramework\Services;

/**
 * One door for plugins to write to the audit trail without knowing who keeps it.
 *
 * Plugins may not call each other's classes, and the audit trail
 * (ahgAuditTrailPlugin) appends to a hash chain through its own writer, so a
 * plugin can neither call it nor insert into its table. Instead the audit trail
 * registers itself here in its plugin configuration, and every other plugin calls
 * record(). With no handler registered (audit trail disabled or not installed)
 * record() does nothing.
 *
 *   AuditHook::record('create', 'Vendor', $id, ['title' => $name, 'new_values' => $row]);
 *
 * $details uses the audit trail's option keys: title, slug, module, action_name,
 * old_values, new_values, changed_fields, metadata, status ('success'/'failure'),
 * error_message, user_id, username.
 *
 * Recording never throws: a failing audit trail must not lose the caller's save.
 */
final class AuditHook
{
    /** @var callable|null fn(string $action, string $entityType, ?int $entityId, array $details): void */
    private static $handler = null;

    /** Called by the audit trail plugin. Pass null to remove the handler. */
    public static function setHandler(?callable $handler): void
    {
        self::$handler = $handler;
    }

    public static function hasHandler(): bool
    {
        return null !== self::$handler;
    }

    public static function record(string $action, string $entityType, ?int $entityId = null, array $details = []): void
    {
        if (null === self::$handler) {
            return;
        }

        try {
            (self::$handler)($action, $entityType, $entityId, $details);
        } catch (\Throwable $e) {
            error_log('AuditHook: '.$e->getMessage());
        }
    }
}
