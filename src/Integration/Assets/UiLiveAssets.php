<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Integration\Assets;

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetType;
use GouveaTech\UiLive\UiLiveResources;

/**
 * gouveatech/assets catalog of the runtime and its stylesheet. Compile it with sourceRoot() (AssetCompiler reads
 * one source root) and publish it beside the application's assets; HtmlAssetRenderer then emits hashed URLs
 * with SRI and the import map ("<prefix>/ui-live.mjs") under the page's CSP nonce, with no inline code.
 */
final class UiLiveAssets
{
    private function __construct()
    {
    }

    public static function sourceRoot(): string
    {
        return UiLiveResources::root();
    }

    /** @return list<AssetDefinition> "<prefix>/ui-live.css" and "<prefix>/ui-live.mjs" */
    public static function definitions(string $prefix = 'gouveatech-ui-live', bool $minify = false): array
    {
        AssetDefinition::assertName($prefix);

        return [
            new AssetDefinition($prefix . '/ui-live.css', UiLiveResources::STYLESHEET, AssetType::Stylesheet, [], $minify),
            new AssetDefinition($prefix . '/ui-live.mjs', UiLiveResources::RUNTIME, AssetType::JavaScript, [], $minify),
        ];
    }

    public static function catalog(string $prefix = 'gouveatech-ui-live', bool $minify = false): AssetCatalog
    {
        $catalog = new AssetCatalog();
        foreach (self::definitions($prefix, $minify) as $definition) {
            $catalog->add($definition);
        }

        return $catalog;
    }
}
