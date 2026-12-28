<?php

declare(strict_types=1);

namespace AtomFramework\Extensions;

/**
 * Plugin maturity, read from the "maturity" key of a plugin's extension.json.
 *
 *   stable      the default when the key is absent or unknown
 *   preview     off on new installs; an administrator may switch it on
 *   deprecated  still working; removed no earlier than 5.0
 *
 * The separate "status" key records packaging (source, packaged, tested) and is
 * not read here. No dependencies, so bin/install can require this file directly.
 */
final class PluginMaturity
{
    public const STABLE = 'stable';
    public const PREVIEW = 'preview';
    public const DEPRECATED = 'deprecated';

    public static function of(array $manifest): string
    {
        $m = strtolower(trim((string) ($manifest['maturity'] ?? '')));

        return in_array($m, [self::PREVIEW, self::DEPRECATED], true) ? $m : self::STABLE;
    }

    /** Maturity of the plugin in $pluginDir; stable when it has no readable extension.json. */
    public static function ofDir(string $pluginDir): string
    {
        $file = rtrim($pluginDir, '/').'/extension.json';
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return self::of(is_array($manifest) ? $manifest : []);
    }

    /**
     * Names of the plugins under $pluginsRoot marked preview, sorted.
     *
     * @return string[]
     */
    public static function previewNames(string $pluginsRoot): array
    {
        $names = [];
        foreach (glob(rtrim($pluginsRoot, '/').'/*Plugin', GLOB_ONLYDIR) ?: [] as $dir) {
            // Names go into SQL in bin/install, so plain identifiers only.
            if (preg_match('/^[A-Za-z0-9_]+$/', basename($dir)) && self::PREVIEW === self::ofDir($dir)) {
                $names[] = basename($dir);
            }
        }
        sort($names);

        return $names;
    }
}
