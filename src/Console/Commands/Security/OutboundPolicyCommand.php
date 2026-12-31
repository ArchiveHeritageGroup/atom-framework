<?php

namespace AtomFramework\Console\Commands\Security;

use AtomExtensions\Services\AhgSettingsService;
use AtomFramework\Console\BaseCommand;
use AtomFramework\Services\OutboundPolicy;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * #294: show and edit the outbound HTTP allow list, and read the call log.
 */
class OutboundPolicyCommand extends BaseCommand
{
    protected string $name = 'outbound:policy';
    protected string $description = 'Show or change the outbound HTTP allow list and read the call log';
    protected string $detailedDescription = <<<'EOF'
Every outside call made through the framework HTTP client is checked against
the allow list and written to outbound_http_log. Internal addresses are always
refused unless the host is listed with --allow-internal.

  php bin/atom outbound:policy                       mode, allow list, last 24 hours
  php bin/atom outbound:policy --add=api.example.org (or *.example.org)
  php bin/atom outbound:policy --remove=api.example.org
  php bin/atom outbound:policy --allow-internal=fuseki.local
  php bin/atom outbound:policy --deny-internal=fuseki.local
  php bin/atom outbound:policy --mode=enforce        (or monitor)
  php bin/atom outbound:policy --log=50 [--refused]  latest calls
  php bin/atom outbound:policy --unlisted            hosts called in monitor mode that are not on the list
EOF;

    protected function configure(): void
    {
        $this->addOption('add', null, 'Add a host to the allow list');
        $this->addOption('remove', null, 'Remove a host from the allow list');
        $this->addOption('allow-internal', null, 'Let a host resolve to an internal address');
        $this->addOption('deny-internal', null, 'Take a host off the internal list');
        $this->addOption('mode', null, 'monitor or enforce');
        $this->addOption('log', null, 'Show the latest N calls');
        $this->addOption('refused', null, 'With --log: refused calls only');
        $this->addOption('unlisted', null, 'Hosts let through in monitor mode that are not on the list');
    }

    protected function handle(): int
    {
        foreach (['add' => ['outbound_allowed_hosts', true], 'remove' => ['outbound_allowed_hosts', false],
            'allow-internal' => ['outbound_internal_hosts', true], 'deny-internal' => ['outbound_internal_hosts', false]] as $opt => [$key, $add]) {
            $host = strtolower(trim((string) $this->option($opt)));
            if ('' === $host) {
                continue;
            }
            if (!preg_match('/^(\*\.)?[a-z0-9.-]+$|^[0-9a-f:.]+$/', $host)) {
                $this->error("Not a host name: {$host}");

                return 1;
            }
            $list = array_values(array_filter(preg_split('/[\s,]+/', (string) AhgSettingsService::get($key, ''))));
            $list = $add ? array_values(array_unique(array_merge($list, [$host]))) : array_values(array_diff($list, [$host]));
            AhgSettingsService::set($key, implode("\n", $list), 'outbound');
            $this->success(($add ? 'Added ' : 'Removed ')."{$host} ({$key})");
        }
        if (null !== ($mode = $this->option('mode'))) {
            if (!in_array($mode, ['monitor', 'enforce'], true)) {
                $this->error('Mode is monitor or enforce');

                return 1;
            }
            AhgSettingsService::set('outbound_policy_mode', $mode, 'outbound');
            $this->success("Mode: {$mode}");
        }
        if (!DB::schema()->hasTable(OutboundPolicy::TABLE)) {
            $this->warning('Table '.OutboundPolicy::TABLE.' is missing: run database/migrations/2026_12_31_outbound_http_log.sql');
        }

        if ($n = (int) $this->option('log')) {
            $q = DB::table(OutboundPolicy::TABLE)->orderByDesc('id')->limit($n);
            if ($this->hasOption('refused')) {
                $q->where('decision', 'refused');
            }
            $this->table(['Time', 'Decision', 'Method', 'Host', 'Path', 'Status', 'Caller', 'Reason'], $q->get()->map(fn ($r) => [
                $r->created_at, $r->decision, $r->method, $r->host, mb_substr((string) $r->path, 0, 40), $r->status_code, $r->caller, $r->reason ?? $r->error,
            ])->all());

            return 0;
        }
        if ($this->hasOption('unlisted')) {
            $this->table(['Host', 'Calls', 'Last'], DB::table(OutboundPolicy::TABLE)->where('decision', 'unlisted')
                ->groupBy('host')->selectRaw('host, COUNT(*) AS n, MAX(created_at) AS last')->orderByDesc('n')->get()
                ->map(fn ($r) => [$r->host, $r->n, $r->last])->all());

            return 0;
        }

        $this->bold('Mode: '.OutboundPolicy::mode());
        $this->line('Allow list: '.implode(', ', OutboundPolicy::allowedHosts()));
        $this->line('May resolve internally: '.(trim((string) AhgSettingsService::get('outbound_internal_hosts', '')) ?: '(none)'));
        if (DB::schema()->hasTable(OutboundPolicy::TABLE)) {
            $rows = DB::table(OutboundPolicy::TABLE)->where('created_at', '>=', date('Y-m-d H:i:s', time() - 86400))
                ->groupBy('decision')->selectRaw('decision, COUNT(*) AS n')->pluck('n', 'decision')->all();
            $this->line('Last 24 hours: '.($rows ? http_build_query($rows, '', ', ') : 'no calls'));
        }

        return 0;
    }
}
