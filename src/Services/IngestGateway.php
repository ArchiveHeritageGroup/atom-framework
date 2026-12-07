<?php

namespace AtomFramework\Services;

use AtomFramework\Contracts\IngestGatewayInterface;

/**
 * Where other plugins find the ingest pipeline.
 *
 * ahgIngestPlugin registers its implementation in its plugin configuration. When
 * it is not enabled nothing is registered, and get() throws a RuntimeException
 * with a message fit to show the user, instead of a fatal "class not found".
 */
final class IngestGateway
{
    private static ?IngestGatewayInterface $impl = null;

    public static function register(?IngestGatewayInterface $impl): void
    {
        self::$impl = $impl;
    }

    public static function available(): bool
    {
        return null !== self::$impl;
    }

    public static function get(): IngestGatewayInterface
    {
        if (null === self::$impl) {
            throw new \RuntimeException('The Ingest plugin (ahgIngestPlugin) is not enabled, so nothing can be ingested. An administrator can enable it under Admin > Plugins.');
        }

        return self::$impl;
    }
}
