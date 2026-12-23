<?php

declare(strict_types=1);

namespace GouveaTech\UiLive;

/** Paths of the files the package ships: the ES module runtime and its stylesheet. */
final class UiLiveResources
{
    public const VERSION = '0.1.0';
    public const RUNTIME = 'js/ui-live.mjs';
    public const STYLESHEET = 'css/gouveatech-ui-live.css';

    private function __construct()
    {
    }

    public static function root(): string
    {
        return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'resources';
    }

    public static function runtimePath(): string
    {
        return self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::RUNTIME);
    }

    public static function stylesheetPath(): string
    {
        return self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::STYLESHEET);
    }
}
