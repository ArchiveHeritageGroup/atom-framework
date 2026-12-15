<?php
// Which CSRF refusals reach the admin error log: only requests from this site's own pages.
// Run: php tests/csrf-scanner-log-check.php
require_once __DIR__.'/../src/Services/CsrfService.php';
require is_file(__DIR__.'/../vendor/autoload.php') ? __DIR__.'/../vendor/autoload.php' : '/usr/share/nginx/archive/atom-framework/vendor/autoload.php';
use AtomFramework\Services\CsrfService;
$cases = [
  // [cookies, headers, listed?]
  [[], ['HTTP_REFERER' => 'https://psis.theahg.co.za/heritage'], false],          // no cookie: scanner
  [['s' => 1], [], false],                                                         // cookie, no origin: the /heritage bots
  [['s' => 1], ['HTTP_REFERER' => 'https://evil.example/x'], false],               // another site
  [['s' => 1], ['HTTP_REFERER' => 'https://psis.theahg.co.za/heritage'], true],    // our page, broken form
  [['s' => 1], ['HTTP_ORIGIN' => 'https://psis.theahg.co.za'], true],
];
$fail = 0;
foreach ($cases as [$cookie, $hdr, $want]) {
  $_SERVER = ['HTTP_HOST' => 'psis.theahg.co.za'] + $hdr; $_COOKIE = $cookie;
  $scanner = empty($_COOKIE) || !CsrfService::isSameOrigin();   // same rule as enforce() in mode enforce
  $got = !$scanner; $fail += $got !== $want;
  echo ($got === $want ? 'PASS' : 'FAIL'), ' cookie=', $cookie ? 'yes' : 'no', ' ', json_encode($hdr), ' listed=', var_export($got, true), "\n";
}
exit($fail ? 1 : 0);
