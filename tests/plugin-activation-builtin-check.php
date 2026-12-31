<?php
// PluginActivation::compute(): base AtoM's built-in plugins never reach the `plugins` setting, even when
// atom_plugin has enabled rows for them or the setting already holds one. sfPluginAdminPlugin in that
// setting recurses into itself and hangs every request on a stock base (30 Dec 2026).
// Run: php tests/plugin-activation-builtin-check.php
require_once __DIR__.'/../src/Config/PluginLoader.php';
require_once __DIR__.'/../src/Config/PluginActivation.php';
use AtomFramework\Config\PluginActivation as PA;

$root = sys_get_temp_dir().'/pacheck'.getmypid();
foreach (['sfIsadPlugin', 'arDominionB5Plugin', 'ahgCorePlugin', 'ahgThemeB5Plugin', 'ahgMuseumPlugin', 'ahgLibraryPlugin'] as $p) { @mkdir("$root/plugins/$p", 0700, true); }
// Where stock 2.10.2 keeps them: qbAclPlugin, qtAccessionPlugin, sfPluginAdminPlugin in plugins/, the rest under vendor.
foreach (['qbAclPlugin', 'sfPluginAdminPlugin'] as $p) { @mkdir("$root/plugins/$p", 0700, true); }
foreach (['sfPropelPlugin', 'sfTranslatePlugin'] as $p) { @mkdir("$root/vendor/symfony/lib/plugins/$p", 0700, true); }
@mkdir("$root/plugins/qtAccessionPlugin", 0700, true);
// A plugin that names a built-in as a dependency must survive.
file_put_contents("$root/plugins/ahgLibraryPlugin/extension.json", json_encode(['dependencies' => ['qbAclPlugin']]));

$fail = 0;
$check = function ($label, $ok) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ').$label."\n"; $fail += $ok ? 0 : 1; };

// Stock install: setting has the base theme and standards; atom_plugin has locked built-in rows on.
$current = ['sfIsadPlugin', 'arDominionB5Plugin'];
$enabled = ['qbAclPlugin', 'sfPluginAdminPlugin', 'sfPropelPlugin', 'qtAccessionPlugin', 'ahgThemeB5Plugin', 'ahgCorePlugin', 'ahgMuseumPlugin', 'ahgLibraryPlugin'];
$out = PA::compute($current, $enabled, [], $root);
$check('no built-in in the result', [] === array_intersect($out, PA::BUILT_IN));
$check('AHG plugins added', [] === array_diff(['ahgCorePlugin', 'ahgThemeB5Plugin', 'ahgMuseumPlugin'], $out));
$check('plugin depending on a built-in kept', in_array('ahgLibraryPlugin', $out, true));
$check('existing entries kept in order', array_slice($out, 0, 2) === $current);
$check('ahgCorePlugin before other AHG plugins', array_search('ahgCorePlugin', $out, true) < array_search('ahgThemeB5Plugin', $out, true));

// A setting the old sync already broke heals.
$out = PA::compute(['sfIsadPlugin', 'sfPluginAdminPlugin', 'sfTranslatePlugin', 'ahgCorePlugin'], $enabled, [], $root);
$check('built-ins already in the setting removed', [] === array_intersect($out, PA::BUILT_IN));

// Behaviour kept: no prune keeps a table-disabled loading plugin, prune drops it.
$check('disabled but loading kept without prune', in_array('ahgMuseumPlugin', PA::compute(['ahgMuseumPlugin'], [], ['ahgMuseumPlugin'], $root), true));
$check('disabled dropped with prune', !in_array('ahgMuseumPlugin', PA::compute(['ahgMuseumPlugin'], [], ['ahgMuseumPlugin'], $root, true), true));
$check('name with no directory dropped', !in_array('ahgGonePlugin', PA::compute([], ['ahgGonePlugin'], [], $root), true));
$check('built-in list matches stock ProjectConfiguration (10)', 10 === count(PA::BUILT_IN));

exec('rm -rf '.escapeshellarg($root));
echo $fail ? "$fail FAILED\n" : "all passed\n";
exit($fail ? 1 : 0);
