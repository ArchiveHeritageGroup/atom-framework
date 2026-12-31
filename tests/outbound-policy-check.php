<?php
// Outbound HTTP policy (#294): internal-address refusal, allow list, monitor/enforce, redirects.
// No database, no network. Run: php tests/outbound-policy-check.php
require_once __DIR__.'/../src/Services/OutboundPolicy.php';
require_once __DIR__.'/../src/Services/HttpClientService.php';
use AtomFramework\Services\HttpClientService;
use AtomFramework\Services\OutboundPolicy as P;

$fail = 0;
$ok = function (bool $c, string $what) use (&$fail) { $fail += !$c; echo ($c ? 'PASS ' : 'FAIL '), $what, "\n"; };

// Address checks
foreach (['127.0.0.1', '127.8.8.8', '10.1.2.3', '172.16.0.1', '172.31.255.255', '192.168.0.115', '169.254.169.254', '169.254.1.1',
    '100.64.0.1', '100.127.255.255', '0.0.0.0', '224.0.0.1', '239.255.255.250', '255.255.255.255', '198.18.0.1',
    '::1', '::', 'fc00::1', 'fd12:3456::1', 'fe80::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '::ffff:7f00:1',
    '[::1]', 'not-an-ip', ''] as $ip) {
    $ok(P::isInternalIp($ip), "internal: {$ip}");
}
foreach (['8.8.8.8', '1.1.1.1', '172.32.0.1', '100.128.0.1', '192.169.0.1', '208.80.154.224', '2606:4700::1111', '::ffff:8.8.8.8'] as $ip) {
    $ok(!P::isInternalIp($ip), "public: {$ip}");
}
$ok(P::isMetadataAddress('169.254.169.254') && P::isMetadataAddress('METADATA.google.internal.') && P::isMetadataAddress('fd00:ec2::254'), 'metadata addresses');
$ok(HttpClientService::isPrivateIp('10.0.0.1') && !HttpClientService::isPrivateIp('8.8.8.8'), 'HttpClientService::isPrivateIp delegates');

// Host matching
$ok(P::hostMatches('WWW.Wikidata.org.', ['www.wikidata.org']), 'host match is case and trailing-dot blind');
$ok(P::hostMatches('tenant.sharepoint.com', ['*.sharepoint.com']) && !P::hostMatches('sharepoint.com', ['*.sharepoint.com']), 'wildcard matches subdomains only');
$ok(!P::hostMatches('evilsharepoint.com', ['*.sharepoint.com']), 'wildcard needs the dot');
$ok(!P::hostMatches('viaf.org.evil.example', ['viaf.org']), 'no suffix tricks');

// Decisions
$allow = P::DEFAULT_HOSTS;
$pub = ['208.80.154.224'];
$d = fn ($host, $ips, $opt = [], $internal = [], $mode = 'enforce') => P::decide($host, $ips, $opt, $allow, $internal, $mode)['decision'];
$ok('allowed' === $d('www.wikidata.org', $pub), 'listed host, public address: allowed');
$ok('refused' === $d('evil.example', $pub), 'unlisted host in enforce mode: refused');
$ok('unlisted' === $d('evil.example', $pub, [], [], 'monitor'), 'unlisted host in monitor mode: let through, marked');
$ok('refused' === $d('www.wikidata.org', ['10.0.0.5']), 'listed host resolving internal: refused (rebinding)');
$ok('refused' === $d('www.wikidata.org', ['208.80.154.224', '127.0.0.1']), 'any internal address in the set: refused');
$ok('refused' === $d('evil.example', ['127.0.0.1'], [], [], 'monitor'), 'internal refused in monitor mode too');
$ok('refused' === $d('hooks.example', ['192.168.1.9'], ['configuredTarget' => true]), 'webhook to internal address: refused');
$ok('allowed' === $d('hooks.example', $pub, ['configuredTarget' => true]), 'webhook to unlisted public host: allowed by its own configuration');
$ok('allowed' === $d('ai.theahg.co.za', ['127.0.0.1'], ['trustedHost' => 'ai.theahg.co.za']), 'AI gateway pinned to loopback via trustedHost');
$ok('refused' === $d('other.example', ['127.0.0.1'], ['trustedHost' => 'ai.theahg.co.za']), 'trustedHost covers only its own host');
$ok('allowed' === $d('fuseki.local', ['127.0.0.1'], [], ['fuseki.local']), 'host on the internal list may resolve internally');
$ok('refused' === $d('fuseki.local', ['169.254.169.254'], [], ['fuseki.local']), 'metadata address never allowed');
$ok('refused' === $d('metadata.google.internal', $pub, ['configuredTarget' => true]), 'metadata host name never allowed');
$ok('refused' === $d('www.wikidata.org', []), 'DNS failure: refused');

// Settings: allow list extension, mode
P::useSettings(['outbound_allowed_hosts' => "api.example.org, *.museum.example\n", 'outbound_policy_mode' => 'ENFORCE']);
$ok(in_array('api.example.org', P::allowedHosts(), true) && in_array('*.museum.example', P::allowedHosts(), true), 'outbound_allowed_hosts extends the defaults');
$ok('enforce' === P::mode(), 'mode setting read');
$ok('allowed' === P::check('x.museum.example', $pub)['decision'], 'check() uses live settings');
P::useSettings([]);
$ok('monitor' === P::mode(), 'default mode is monitor');

// Through HttpClientService: refusals happen before any connection (no network needed for IP literals)
P::useSettings(['outbound_policy_mode' => 'enforce']);
$r = HttpClientService::get('http://127.0.0.1:9/');
$ok(!empty($r['refused']) && str_contains((string) $r['error'], 'internal'), 'HttpClientService refuses loopback');
$r = HttpClientService::get('http://[::1]/');
$ok(!empty($r['refused']), 'HttpClientService refuses IPv6 loopback literal');
$r = HttpClientService::get('http://169.254.169.254/latest/meta-data/');
$ok(!empty($r['refused']), 'HttpClientService refuses the metadata address');
$r = HttpClientService::post('https://8.8.8.8/hook', '{}', [], ['configuredTarget' => false]);
$ok(!empty($r['refused']) && str_contains((string) $r['error'], 'allow list'), 'HttpClientService enforces the allow list');

exit($fail ? 1 : 0);
