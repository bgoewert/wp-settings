<?php

declare(strict_types=1);

namespace BGoewert\WP_Settings\Tests\Integration;

use BGoewert\WP_Settings\WP_Settings_Assets;
use PHPUnit\Framework\Attributes\Group;
use Seiler\Test\IntegrationTestCase;

/**
 * Asset URLs for each place the library can be installed, resolved by real WordPress.
 */
#[Group('integration')]
final class AssetUrlTest extends IntegrationTestCase
{
    protected bool $runInIntegration = true;

    private const ASSET = 'vendor/bgoewert/wp-settings/src/assets/editor-fields.js';

    public function testALibraryVendoredIntoAThemeResolvesUnderThatTheme(): void
    {
        $url = WP_Settings_Assets::url(WP_CONTENT_DIR . '/themes/acme/' . self::ASSET);

        $this->assertSame(content_url('themes/acme/' . self::ASSET), $url);
    }

    public function testALibraryVendoredIntoAPluginResolvesUnderThatPlugin(): void
    {
        $url = WP_Settings_Assets::url(WP_PLUGIN_DIR . '/acme/' . self::ASSET);

        $this->assertSame(plugins_url('acme/' . self::ASSET), $url);
    }

    public function testALibraryVendoredIntoAMustUsePluginResolvesUnderMuPlugins(): void
    {
        $url = WP_Settings_Assets::url(WPMU_PLUGIN_DIR . '/acme/' . self::ASSET);

        $this->assertSame(set_url_scheme(WPMU_PLUGIN_URL . '/acme/' . self::ASSET), $url);
    }

    public function testAWindowsPathUnderWpContentResolvesWithForwardSlashes(): void
    {
        $path = str_replace('/', '\\', WP_CONTENT_DIR . '/themes/acme/' . self::ASSET);

        $this->assertSame(content_url('themes/acme/' . self::ASSET), WP_Settings_Assets::url($path));
    }
}
