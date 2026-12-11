<?php

namespace BGoewert\WP_Settings;

if (!defined('ABSPATH')) {
    die();
}

if (class_exists('BGoewert\\WP_Settings\\WP_Settings_Assets')) {
    return;
}

/**
 * Public URL for a file the library ships, wherever it was installed.
 *
 * @internal
 */
final class WP_Settings_Assets
{
    /**
     * URL of the library file at $path, an absolute filesystem path.
     *
     * plugin_dir_url() only resolves files under the plugin directories; vendored
     * into a theme, it glues the whole filesystem path onto the plugins URL.
     */
    public static function url(string $path): string
    {
        $path = \wp_normalize_path($path);

        // plugin_basename() maps symlinked plugins back to their plugins-dir path and
        // leaves anything it does not recognize as the full path, minus slashes.
        if (\plugin_basename($path) !== trim($path, '/')) {
            return \plugins_url(basename($path), $path);
        }

        $content_dir = rtrim(\wp_normalize_path(WP_CONTENT_DIR), '/') . '/';
        if (str_starts_with($path, $content_dir)) {
            return \content_url(substr($path, strlen($content_dir)));
        }

        // Outside wp-content (a Bedrock-style vendor/ above the web root) there is no
        // public URL to build; keep the old result rather than guess one.
        return \plugins_url(basename($path), $path);
    }
}
