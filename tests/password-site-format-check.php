<?php
// PasswordService::hashForSite(): stock base gets the salted shape its basic auth verifies;
// a base that verifies through PasswordService (PSIS) keeps empty-salt Argon2id.
// Run: php tests/password-site-format-check.php
require_once __DIR__.'/../src/Helpers/PathResolver.php';
require_once __DIR__.'/../src/Core/Security/PasswordService.php';
use AtomFramework\Core\Security\PasswordService as P;

if ('case' === ($argv[1] ?? '')) {   // child: one base flavour, ATOM_ROOT set by the parent
  $pw = 'Right-pass-1'; $ph = P::hashForSite($pw);
  $stock = '' !== $ph['salt'] && password_verify(sha1($ph['salt'].$pw), $ph['password_hash']); // base QubitUser::checkCredentials
  $legacy = P::hashForSite('x'); // a salted row, as base setPassword() writes
  echo json_encode([
    'base_new' => P::baseVerifiesNewScheme(),
    'salt_empty' => '' === $ph['salt'],
    'stock_base_ok' => $stock,
    'form_ok' => P::verify($pw, $ph['password_hash'], $ph['salt']),
    'form_wrong' => P::verify('wrong', $ph['password_hash'], $ph['salt']),
    'algo' => explode('$', $ph['password_hash'])[1] ?? '',
    'rehash_legacy' => P::shouldRehashOnLogin($legacy['password_hash'], 'abc'),
  ]), "\n";
  exit(0);
}

$tmp = sys_get_temp_dir().'/pwcheck'.getmypid();
$bodies = [
  'stock' => "<?php class X {\n    public static function checkCredentials(\$u, \$p, &\$e)\n    {\n        return password_verify(sha1(\$s.\$p), \$h);\n    }\n\n    public function other()\n    {\n        // PasswordService::verify mentioned elsewhere\n    }\n}\n",
  'patched' => "<?php class X {\n    public static function checkCredentials(\$u, \$p, &\$e)\n    {\n        return \\AtomFramework\\Core\\Security\\PasswordService::verify(\$p, \$h, \$s);\n    }\n}\n",
];
$want = [
  'stock' => ['base_new' => false, 'salt_empty' => false, 'stock_base_ok' => true, 'rehash_legacy' => false],
  'patched' => ['base_new' => true, 'salt_empty' => true, 'stock_base_ok' => false, 'rehash_legacy' => true],
];
$fail = 0;
foreach ($bodies as $name => $src) {
  @mkdir("$tmp/$name/lib/model", 0700, true);
  file_put_contents("$tmp/$name/lib/model/QubitUser.php", $src);
  $out = json_decode((string) shell_exec('ATOM_ROOT='.escapeshellarg("$tmp/$name").' '.escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' case'), true) ?: [];
  $ok = $out && $out['form_ok'] && !$out['form_wrong'] && in_array($out['algo'], ['argon2id', 'argon2i'], true);
  foreach ($want[$name] as $k => $v) { $ok = $ok && ($out[$k] ?? null) === $v; }
  $fail += !$ok;
  echo $ok ? 'PASS' : 'FAIL', " $name ", json_encode($out), "\n";
  unlink("$tmp/$name/lib/model/QubitUser.php"); rmdir("$tmp/$name/lib/model"); rmdir("$tmp/$name/lib"); rmdir("$tmp/$name");
}
@rmdir($tmp);
exit($fail ? 1 : 0);
