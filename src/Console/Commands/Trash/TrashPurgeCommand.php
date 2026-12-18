<?php

namespace AtomFramework\Console\Commands\Trash;

use AtomFramework\Console\BaseCommand;
use AtomExtensions\Services\DigitalObjectTrashService;

/**
 * #233: remove deleted digital object files whose time in the trash is up.
 */
class TrashPurgeCommand extends BaseCommand
{
    protected string $name = 'trash:purge';
    protected string $description = 'Remove deleted digital object files whose time in the trash is up';
    protected string $detailedDescription = <<<'EOF'
Deleted digital object files wait in the trash folder (setting trash_path) for
trash_retention_days (default 90) so an administrator can restore them under
Preservation > Deleted files. This removes the ones past that time. Run it daily:

  20 2 * * *  php /path/to/atom/atom-framework/bin/atom trash:purge
EOF;

    protected function configure(): void
    {
        $this->addOption('dry-run', 'd', 'Only say how many are due');
    }

    protected function handle(): int
    {
        if ($this->hasOption('dry-run')) {
            $due = \Illuminate\Database\Capsule\Manager::schema()->hasTable(DigitalObjectTrashService::TABLE)
                ? \Illuminate\Database\Capsule\Manager::table(DigitalObjectTrashService::TABLE)->where('status', 'trashed')->where('purge_after', '<=', date('Y-m-d H:i:s'))->count()
                : 0;
            $this->info("Due for purging: {$due}");

            return 0;
        }
        $this->info('Purged: '.DigitalObjectTrashService::purgeExpired());

        return 0;
    }
}
