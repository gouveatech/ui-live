<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\Ui\Theme\TenantThemes;
use GouveaTech\Ui\Ui;
use GouveaTech\Ui\UiConfiguration;

/** Tenant themes of the two synthetic tenants (Design System tokens only; contrast validated by the UI). */
final class Themes
{
    /** @var array<string, array<string, array<string, string>>> */
    public const TENANTS = [
        'aurora' => [
            'shared' => ['--gt-radius-md' => '0.25rem', '--gt-radius-lg' => '0.375rem'],
            'light' => [
                '--gt-color-brand' => '#0b5d1e', '--gt-color-link' => '#0b5d1e', '--gt-color-link-hover' => '#084a17',
                '--gt-color-action-bg' => '#0b5d1e', '--gt-color-action-bg-hover' => '#084a17', '--gt-color-action-bg-active' => '#063812',
                '--gt-color-focus-ring' => '#0b5d1e',
            ],
            'dark' => [
                '--gt-color-brand' => '#7fd69a', '--gt-color-link' => '#8fe0a8', '--gt-color-link-hover' => '#b5ecc6',
                '--gt-color-action-bg' => '#7fd69a', '--gt-color-action-bg-hover' => '#a3e3b6', '--gt-color-action-bg-active' => '#c4eecf',
                '--gt-color-focus-ring' => '#7fd69a',
            ],
        ],
        'boreal' => [
            'shared' => ['--gt-radius-md' => '0.75rem', '--gt-radius-lg' => '1rem'],
            'light' => [
                '--gt-color-brand' => '#6b1d7a', '--gt-color-link' => '#6b1d7a', '--gt-color-link-hover' => '#57166a',
                '--gt-color-action-bg' => '#6b1d7a', '--gt-color-action-bg-hover' => '#57166a', '--gt-color-action-bg-active' => '#45105a',
                '--gt-color-focus-ring' => '#6b1d7a',
            ],
            'dark' => [
                '--gt-color-brand' => '#d9a6e6', '--gt-color-link' => '#e3bdee', '--gt-color-link-hover' => '#efd8f5',
                '--gt-color-action-bg' => '#d9a6e6', '--gt-color-action-bg-hover' => '#e6c3ef', '--gt-color-action-bg-active' => '#f0dcf5',
                '--gt-color-focus-ring' => '#d9a6e6',
            ],
        ],
    ];

    public static function ui(): Ui
    {
        return Ui::create(UiConfiguration::defaults()->withIdPrefix('demo')->withTenantThemes(TenantThemes::fromConfig(self::TENANTS)));
    }
}
