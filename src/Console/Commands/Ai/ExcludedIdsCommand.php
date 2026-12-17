<?php

namespace AtomFramework\Console\Commands\Ai;

use AtomFramework\Console\BaseCommand;
use AtomFramework\Services\AI\AiExclusionService;

/**
 * Prints the ids of records excluded from AI processing, one per line (catalogue#334).
 * Read by the discovery indexers, which are Python and cannot run the rule themselves.
 * Exits 1 when the check fails, so a caller indexes nothing rather than too much.
 */
class ExcludedIdsCommand extends BaseCommand
{
    protected string $name = 'ai:excluded-ids';
    protected string $description = 'List records excluded from AI processing (one id per line)';

    protected function handle(): int
    {
        try {
            $ids = AiExclusionService::excludedIds();
        } catch (\Throwable $e) {
            fwrite(STDERR, 'AI exclusion check failed: '.$e->getMessage()."\n");

            return 1;
        }
        sort($ids);
        foreach ($ids as $id) {
            echo $id, "\n";
        }

        return 0;
    }
}
