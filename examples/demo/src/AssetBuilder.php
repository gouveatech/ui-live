<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Assets\AssetCatalog;
use GouveaTech\Assets\AssetCompiler;
use GouveaTech\Assets\AssetDefinition;
use GouveaTech\Assets\AssetManifest;
use GouveaTech\Assets\AssetPublisher;
use GouveaTech\Assets\AssetType;
use GouveaTech\FormBuilder\FormBuilderResources;
use GouveaTech\Ui\UiResources;
use GouveaTech\UiLive\Integration\Assets\UiLiveAssets;
use GouveaTech\UiLive\UiLiveResources;
use RuntimeException;

/**
 * Build step of the demo (never per request): stages the Design System foundation, the UI, the Form Builder,
 * UI Live and the demo's own files into one source root, then compiles and publishes them with the official
 * Assets pipeline (content-hashed names, manifest, Subresource Integrity, import map).
 */
final class AssetBuilder
{
    public const PREFIX = 'gouveatech-ui-live';
    public const RUNTIME = self::PREFIX . '/ui-live.mjs';
    public const STYLESHEETS = ['foundation.css', 'ui.css', 'form-builder.css', self::PREFIX . '/ui-live.css', 'demo.css'];
    public const MODULES = [self::RUNTIME, 'demo.mjs'];

    public function __construct(private readonly string $buildDirectory)
    {
    }

    public function build(string $publicAssetsDirectory): AssetManifest
    {
        $source = $this->buildDirectory . '/demo-assets-src';
        $this->stage($source);
        if (!is_dir($publicAssetsDirectory) && !mkdir($publicAssetsDirectory, 0775, true) && !is_dir($publicAssetsDirectory)) {
            throw new RuntimeException('The public assets directory could not be created.');
        }

        return (new AssetPublisher($publicAssetsDirectory))->publish((new AssetCompiler($source))->compile(self::catalog()));
    }

    public static function catalog(): AssetCatalog
    {
        $catalog = (new AssetCatalog())
            ->add(new AssetDefinition('foundation.css', 'css/foundation.css', AssetType::Stylesheet))
            ->add(new AssetDefinition('ui.css', 'css/ui.css', AssetType::Stylesheet))
            ->add(new AssetDefinition('form-builder.css', 'css/form-builder.css', AssetType::Stylesheet));
        foreach (UiLiveAssets::definitions(self::PREFIX) as $definition) {
            $catalog->add($definition);
        }
        $catalog
            ->add(new AssetDefinition('demo.css', 'css/demo.css', AssetType::Stylesheet))
            ->add(new AssetDefinition('demo.mjs', 'js/demo.mjs', AssetType::JavaScript, [self::RUNTIME]));
        foreach (array_keys(Themes::TENANTS) as $tenant) {
            $catalog->add(new AssetDefinition('tenant-' . $tenant . '.css', 'css/tenant-' . $tenant . '.css', AssetType::Stylesheet));
        }

        return $catalog;
    }

    private function stage(string $source): void
    {
        $assets = dirname(__DIR__) . '/assets';
        $files = [
            'css/foundation.css' => UiResources::foundation()->css,
            'css/ui.css' => UiResources::stylesheet()->css,
            'css/form-builder.css' => FormBuilderResources::stylesheet(),
            UiLiveResources::STYLESHEET => self::read(UiLiveResources::stylesheetPath()),
            UiLiveResources::RUNTIME => self::read(UiLiveResources::runtimePath()),
            'css/demo.css' => self::read($assets . '/demo.css'),
            'js/demo.mjs' => self::read($assets . '/demo.mjs'),
        ];
        $themes = Themes::ui()->configuration()->tenantThemes;
        foreach (array_keys(Themes::TENANTS) as $tenant) {
            $files['css/tenant-' . $tenant . '.css'] = $themes->stylesheet($tenant)->css;
        }
        foreach ($files as $relative => $contents) {
            $path = $source . '/' . $relative;
            if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0775, true) && !is_dir(dirname($path))) {
                throw new RuntimeException('The asset staging directory could not be created.');
            }
            if (file_put_contents($path, $contents, LOCK_EX) === false) {
                throw new RuntimeException('An asset could not be staged.');
            }
        }
    }

    private static function read(string $path): string
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('An asset source could not be read.');
        }

        return $contents;
    }
}
