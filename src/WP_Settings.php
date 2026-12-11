<?php

namespace BGoewert\WP_Settings;

// If this file is called directly, abort.
if (!defined("ABSPATH")) {
    die();
}

// Protect against redeclaration errors.
if (class_exists("BGoewert\\WP_Settings\\WP_Settings")) {
    return;
}

/**
 * Defines all the settings to be used.
 */
class WP_Settings
{
    /**
     * Array of defined settings.
     *
     * @var WP_Setting[]
     */
    protected $settings;

    /**
     * Array of setting sections.
     *
     * @var array
     */
    protected $sections;

    /**
     * Array of settings tables.
     *
     * @var WP_Settings_Table[]
     */
    protected $tables = [];

    /**
     * Parent admin page hook.
     *
     * @var string
     */
    protected $menu_page_hook;

    /**
     * Submenu page hook.
     *
     * @var string
     */
    protected $submenu_page_hook;

    /**
     * Plugin metadata.
     *
     * @var array
     */
    protected $plugin_data;

    /**
     * Plugin text domain.
     *
     * @var string
     */
    protected $text_domain;

    /**
     * Admin menu the settings page is registered under.
     *
     * @var string
     */
    protected $parent_slug = "options-general.php";

    /**
     * Capability required to view and save the settings page.
     *
     * @var string
     */
    protected $capability = "manage_options";

    /**
     * Whether admin_menu() declined to register because the slug was taken.
     *
     * @var bool
     */
    private $menu_already_registered = false;

    /**
     * Whether the missing-hook notice has already gone out this request.
     *
     * @var bool
     */
    private $missing_hook_reported = false;

    /**
     * Plugin version to display in footer.
     *
     * @var string|null
     */
    protected $version = null;

    /**
     * Custom footer text to display on left side of admin footer.
     *
     * @var string|null
     */
    protected $footer_text = null;

    protected $logging_config = array();

    protected $logger = null;

    protected $uses_builtin_logging_tab = false;

    private $logging_initialized = false;

    /**
     * Key and nonce names set as both an environment variable and a constant, to different values.
     *
     * @var string[]
     */
    private $key_source_conflicts = array();

    /**
     * Initialize plugin settings.
     *
     * @param array|string $plugin_data Either plugin data array with 'Name' and 'TextDomain' keys,
     *                                   optionally 'Parent' and 'Capability' to place the page
     *                                   somewhere other than Settings, or a simple text domain string.
     */
    protected function __construct($plugin_data = null)
    {
        // Support both plugin data array and simple text domain string
        if (is_string($plugin_data)) {
            // Convert text domain to a friendly name
            $this->text_domain = WP_Setting::normalize_text_domain(
                $plugin_data,
            );
            $this->plugin_data = [
                "Name" => ucwords(str_replace(["-", "_"], " ", $plugin_data)),
                "TextDomain" => $this->text_domain,
            ];
        } elseif (is_array($plugin_data)) {
            $this->plugin_data = $plugin_data;
            $this->text_domain = WP_Setting::normalize_text_domain(
                $plugin_data["TextDomain"],
            );
        } elseif ($plugin_data === null && $this->text_domain) {
            // Allow using the class property if set by a child class before calling parent constructor
            $this->text_domain = WP_Setting::normalize_text_domain(
                $this->text_domain,
            );
            $this->plugin_data = [
                "Name" => ucwords(
                    str_replace(["-", "_"], " ", $this->text_domain),
                ),
                "TextDomain" => $this->text_domain,
            ];
        } else {
            throw new \InvalidArgumentException(
                "Invalid plugin data provided. Must be an array with Name and TextDomain keys, a string text domain, or null.",
            );
        }

        // Placement is data, not behavior: a page that belongs under a post
        // type's menu used to mean overriding admin_menu(), which drops the
        // submenu hook and silently disables the asset enqueue and every
        // screen check that reads it (#30).
        foreach (["Parent" => "parent_slug", "Capability" => "capability"] as $key => $property) {
            if (
                isset($this->plugin_data[$key]) &&
                is_string($this->plugin_data[$key]) &&
                $this->plugin_data[$key] !== ""
            ) {
                $this->$property = $this->plugin_data[$key];
            }
        }

        // Set static text_domain for all WP_Setting instances
        WP_Setting::$text_domain = $this->text_domain;
        $this->key_source_conflicts = (new WP_Setting_Encryption(
            strtoupper(WP_Setting::normalize_text_domain($this->text_domain . "_key")),
            strtoupper(WP_Setting::normalize_text_domain($this->text_domain . "_nonce")),
        ))->source_conflicts();
        (new WP_Settings_Key_Migration(
            $this->text_domain,
            (string) ($this->plugin_data["Name"] ?? ""),
            fn() => $this->encrypted_option_names(),
        ))->register();
        $this->initialize_logging_support();

        \add_action("admin_notices", [$this, "report_key_source_conflicts"]);
        \add_action("admin_init", [__CLASS__, "warn_duplicate_copies"], 0);
        \add_action("admin_init", [$this, "init"]);
        \add_action("admin_menu", [$this, "admin_menu"]);
        \add_filter("set-screen-option", [$this, "set_screen_option"], 10, 3);
        \add_action("admin_enqueue_scripts", [$this, "enqueue_admin"]);
        \add_filter("admin_footer_text", [$this, "admin_footer_text"], 11);
        \add_filter("update_footer", [$this, "admin_footer_version"], 11);
    }

    /**
     * Init the admin page.
     *
     * Automatically prevents duplicate menu registration by checking if a submenu
     * with the same slug already exists under the same parent menu.
     */
    public function admin_menu(): void
    {
        global $submenu;

        $slug = $this->text_domain;
        $parent = $this->parent_slug;

        // Check if a submenu with this slug already exists under this parent
        if (isset($submenu[$parent])) {
            foreach ($submenu[$parent] as $item) {
                // $item[2] is the menu slug (see WordPress core add_submenu_page)
                if (isset($item[2]) && $item[2] === $slug) {
                    // Menu already registered, skip to prevent duplicates
                    $this->menu_already_registered = true;
                    return;
                }
            }
        }

        // Safe to register - no duplicate found
        $this->submenu_page_hook = \add_submenu_page(
            $parent,
            $this->plugin_data["Name"],
            $this->plugin_data["Name"],
            $this->capability,
            $slug,
            [$this, "menu_page_callback"],
        );

        \add_action("load-" . $this->submenu_page_hook, [
            $this,
            "load_menu_screen",
        ]);
    }

    /**
     * Whether the duplicate-copy notice has already gone out this request.
     *
     * @var bool
     */
    private static $duplicate_copies_reported = false;

    /**
     * Report a second unscoped copy of this library on the same site.
     *
     * Two consumers that each vendor this library unscoped share one class and
     * one `WP_Setting::$text_domain`, so whichever constructed last owns every
     * `get()`, `set()` and `register_setting()` — one plugin's fields register
     * under the other's prefix and nothing errors (#28). Scoping the vendored
     * copy is the fix; this only makes the collision visible on the first admin
     * page load instead of months later.
     *
     * The `class_exists()` guards cannot report it themselves: under PSR-4 the
     * losing copy's file is never included, because PHP only calls an
     * autoloader for a class that is not already declared.
     *
     * @return void
     */
    public static function warn_duplicate_copies(): void
    {
        if (self::$duplicate_copies_reported) {
            return;
        }
        self::$duplicate_copies_reported = true;

        $copies = self::registered_copies();

        if (count($copies) < 2) {
            return;
        }

        $active = realpath(dirname(__DIR__));
        $others = array_values(array_diff($copies, array($active)));

        \_doing_it_wrong(
            __METHOD__,
            sprintf(
                'More than one unscoped copy of bgoewert/wp-settings is installed on this site, so both ' .
                'consumers share one class and one WP_Setting::$text_domain — whichever constructs last owns ' .
                'every get(), set() and register_setting(), and the other plugin\'s options resolve under the ' .
                'wrong prefix. In use: %s. Also installed: %s. Scope your vendored copy with php-scoper, or ' .
                'require the library as a shared dependency.',
                \esc_html(self::describe_copy($active)),
                \esc_html(implode('; ', array_map(array(__CLASS__, 'describe_copy'), $others)))
            ),
            '4.8.0'
        );
    }

    /**
     * Every distinct directory registering this library's namespace.
     *
     * Asks the registered autoloaders rather than the filesystem: a copy nobody
     * loaded is not a collision, and a copy outside wp-content still is.
     * Canonicalized, so one directory registered by two autoloaders — or
     * reached through a symlink — counts once.
     *
     * @return string[] Absolute package directories.
     */
    private static function registered_copies(): array
    {
        $namespace = __NAMESPACE__ . '\\';
        $copies = array();

        foreach (spl_autoload_functions() ?: array() as $autoloader) {
            $loader = is_array($autoloader) ? ($autoloader[0] ?? null) : null;

            if (!is_object($loader) || !method_exists($loader, 'getPrefixesPsr4')) {
                continue;
            }

            foreach ($loader->getPrefixesPsr4()[$namespace] ?? array() as $source_dir) {
                // The registered directory is src/; the package is its parent.
                $package = realpath(dirname($source_dir));

                if (false !== $package) {
                    $copies[$package] = true;
                }
            }
        }

        return array_keys($copies);
    }

    /**
     * A copy's directory and version, for the duplicate notice.
     *
     * The version comes from the manifest rather than a constant in the source:
     * a losing copy's classes are never loaded, so its manifest is the only
     * place its version can be read at all.
     *
     * @param string $package_dir Absolute package directory.
     * @return string
     */
    private static function describe_copy(string $package_dir): string
    {
        $manifest = $package_dir . '/composer.json';
        $version = 'unknown version';

        if (is_readable($manifest)) {
            $decoded = json_decode((string) file_get_contents($manifest), true);

            if (is_array($decoded) && !empty($decoded['version'])) {
                $version = 'v' . $decoded['version'];
            }
        }

        return $package_dir . ' (' . $version . ')';
    }

    /**
     * Init all the options/settings.
     */
    public function init(): void
    {
        // A condition names the field it watches the way that field was
        // declared, but on a settings page every input renders under its
        // prefixed slug — so the reference is rewritten to the name the browser
        // will see before anything emits it.
        $this->resolve_setting_condition_fields();

        foreach ($this->sections as $key => $section) {
            // Use array key as slug if slug property not defined (backward compatible).
            $slug = $section["slug"] ?? $key;
            // translators: Placeholder is for the settings section name. This should have already been defined. This can be ignored.
            \add_settings_section(
                $this->text_domain . "_section_" . $slug,
                $section["name"] ?? "",
                $section["callback"],
                $this->text_domain . "_" . $section["tab"],
                $this->section_args($slug, $section),
            );
        }

        foreach ($this->settings as $setting) {
            $setting->init();
        }

        if (!empty($this->tables)) {
            foreach ($this->tables as $table) {
                if ($table instanceof WP_Settings_Table) {
                    $table->set_text_domain($this->text_domain);
                    if ($this->logger !== null) {
                        $table->set_logger($this->logger);
                    }
                    $table->init();
                }
            }
        }
    }

    /**
     * Callback for the plugin's admin page.
     */
    public function menu_page_callback(): void
    {
        // Check user capabilities.
        if (!\current_user_can($this->capability)) {
            return;
        }

        // Get the active tab.
        $first_section = reset($this->sections);
        $tab = isset($_GET["tab"])
            ? \sanitize_text_field(\wp_unslash($_GET["tab"]))
            : $first_section["tab"];

        // Get all tabs
        $tabs = [];
        $tab_labels = [];
        foreach ($this->sections as $section) {
            if (in_array($section["tab"], $tabs, true)) {
                continue;
            } else {
                $tabs[] = $section["tab"];
                $tab_labels[$section["tab"]] =
                    $section["tab_name"] ??
                    ($section["tab_title"] ?? ucwords($section["tab"]));
            }
        }

        $tab_label = $tab_labels[$tab] ?? ucwords($tab);

        // Check if the user have submitted the settings.
        // WordPress will add the "settings-updated" $_GET parameter to the url.
        if (
            isset($_GET["settings-updated"]) &&
            \check_admin_referer("update", "sbp_nonce")
        ) {
            // Add settings saved message with the class of "updated".
            \add_settings_error(
                $this->text_domain . "_messages",
                $this->text_domain . "_message",
                $tab_label . " Saved",
                "updated",
            );
        }

        if (
            isset($_POST["submit"]) &&
            \check_admin_referer("update", "sbp_nonce")
        ) {
            try {
                $this->save_tab_settings($tab);

                \add_settings_error(
                    $this->text_domain . "_messages",
                    $this->text_domain . "_message",
                    $tab_label . " settings saved",
                    "updated",
                );
            } catch (\Throwable $th) {
                if ($this->logger !== null) {
                    $this->logger->error(
                        $tab_label . ' failed to save',
                        array('exception' => $th->getMessage(), 'tab' => $tab),
                    );
                }
                \add_settings_error(
                    $this->text_domain . "_messages",
                    $this->text_domain . "_message",
                    $tab_label . " failed to save.",
                );
            }
        }

        $table = $this->get_table_for_tab($tab);
        if ($table) {
            $table->handle_post($tab);
        }
        ?>
        <h1 style="display:inline-block;"><?php echo \esc_html($this->plugin_data["Name"]); ?></h1>

        <?php \settings_errors($this->text_domain . "_messages"); ?>

        <?php // A lone tab links to the page already on screen, so there is nothing to navigate. ?>
        <?php if (count($tabs) > 1) : ?>
            <?php
            // Build from the current request: a page registered under a CPT menu
            // resolves its links against edit.php, so dropping post_type 404s (#29).
            $tab_base = \remove_query_arg([
                "settings-updated",
                "sbp_nonce",
                "_wpnonce",
                "_wp_http_referer",
            ]);
            ?>
            <nav class="nav-tab-wrapper">
                <?php foreach ($tabs as $t) : ?>
                    <?php $tab_class = "nav-tab" . ($t === $tab ? " nav-tab-active" : ""); ?>
                    <a href="<?php echo \esc_url(\add_query_arg("tab", $t, $tab_base)); ?>"
                        class="<?php echo \esc_attr($tab_class); ?>"
                    ><?php echo \esc_html($tab_labels[$t] ?? ucwords($t)); ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <div class="tab-content">

            <?php // A table cannot go inside the form: its row actions are forms of their own. ?>
            <?php if ($table && $table->get_position() === "before") : ?>
                <?php $table->render($this->text_domain, $tab); ?>
            <?php endif; ?>

            <?php
            $has_settings = $this->has_settings_for_tab($tab);
            $has_sections = $this->has_any_sections_for_tab($tab);
            ?>

            <?php if ($has_sections) : ?>
                <?php if ($has_settings) : ?>
                    <form method="post" class="<?php echo \esc_attr($this->text_domain . "-" . $tab); ?>"
                        <?php echo "settings" === $tab ? ' enctype="multipart/form-data"' : ""; ?>>
                        <?php
                        \wp_nonce_field("update", "sbp_nonce");
                        \settings_fields($this->text_domain . "_" . $tab);
                        \do_settings_sections($this->text_domain . "_" . $tab);
                        \submit_button("Save");
                        ?>
                    </form>
                <?php else : ?>
                    <?php \do_settings_sections($this->text_domain . "_" . $tab); ?>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($table && $table->get_position() === "after") : ?>
                <?php $table->render($this->text_domain, $tab); ?>
            <?php endif; ?>

            <?php if ($this->should_render_logging_viewer($tab)) : ?>
                <?php $this->render_logging_viewer(); ?>
            <?php endif; ?>
        <?php
    }

    public function logging(array $config): void
    {
        $this->logging_config = array_merge(
            array(
                'enabled' => true,
                'plugin_dir_path' => '',
                'log_dir' => '',
                'tab_slug' => 'logging',
                'tab_name' => 'Logging',
                'retention_days_default' => 14,
                'auto_refresh_default' => 0,
                'default_level' => 'error',
            ),
            $config,
        );
    }

    public function get_logger()
    {
        return $this->logger;
    }

    /**
     * Load table list screens.
     */
    public function load_menu_screen(): void
    {
    }

    /**
     * Set the screen options for settings pages/tabs.
     *
     * @param mixed  $status The value to save instead of the option value.
     * @param string $option The option name.
     * @param int    $value The option value.
     * @return int The value to save as the option value.
     */
    public function set_screen_option($status, $option, $value): int
    {
        return $value;
    }

    /**
     * Get all the settings.
     * @return WP_Setting[] Array of settings.
     */
    public function get_settings(): array
    {
        return $this->settings;
    }

    /**
     * Option names of the fields stored encrypted: declared `encrypted`, or a `password` field.
     *
     * @return string[]
     */
    protected function encrypted_option_names(): array
    {
        $names = [];

        foreach ((array) $this->settings as $setting) {
            if ($setting instanceof WP_Setting && ($setting->encrypted || "password" === $setting->type)) {
                $names[] = $setting->slug;
            }
        }

        return $names;
    }

    /**
     * Report a key or nonce set as both an environment variable and a constant, to different values.
     *
     * Logged once per change in the conflicting names, since the notice repeats
     * on every admin page. The option holds names only, never values.
     *
     * @internal Called via admin_notices; not part of the public API.
     * @return void
     */
    public function report_key_source_conflicts(): void
    {
        $option = WP_Setting::normalize_text_domain($this->text_domain) . "_key_source_conflicts";
        $conflicts = $this->key_source_conflicts;

        if (empty($conflicts)) {
            if (false !== \get_option($option, false)) {
                \delete_option($option);
            }
            return;
        }

        if (\get_option($option, false) !== $conflicts) {
            \update_option($option, $conflicts, true);

            $message = sprintf(
                "%s is set as both an environment variable and a constant, with different values; the environment variable is used.",
                implode(", ", $conflicts)
            );

            if (null !== $this->logger) {
                $this->logger->warning($message);
            } else {
                error_log("wp-settings: " . $message);
            }
        }

        if (!\current_user_can("manage_options")) {
            return;
        }

        foreach ($conflicts as $name) {
            $message = sprintf(
                /* translators: 1: plugin name, 2: constant/environment variable name, 3: wp-config.php */
                \esc_html__('%1$s: %2$s is set as both an environment variable and a constant, with different values. The environment variable is used. Delete the constant from %3$s, or give the two the same value.', $this->text_domain),
                \esc_html((string) ($this->plugin_data["Name"] ?? $this->text_domain)),
                "<code>" . \esc_html($name) . "</code>",
                "<code>wp-config.php</code>"
            );

            echo '<div class="notice notice-warning"><p>' . \wp_kses($message, array("code" => array())) . "</p></div>";
        }
    }

    /**
     * Report a settings page registered without the library's own admin_menu().
     *
     * An override that calls `add_submenu_page()` itself leaves
     * `$submenu_page_hook` empty, which turns off the stylesheet, the scripts
     * and every screen check without a word — the password field's Show button
     * still renders and does nothing (#30). Pass `Parent` and `Capability` to
     * the constructor instead of overriding.
     *
     * @return void
     */
    protected function warn_missing_submenu_hook(): void
    {
        if (
            $this->missing_hook_reported ||
            $this->menu_already_registered ||
            !empty($this->submenu_page_hook)
        ) {
            return;
        }
        $this->missing_hook_reported = true;

        \_doing_it_wrong(
            __METHOD__,
            sprintf(
                'The settings page for %s was registered without WP_Settings::admin_menu(), so the submenu ' .
                'page hook is empty and this page gets no stylesheet, no scripts and no screen checks — the ' .
                'password field\'s Show button renders and does nothing. Pass Parent and Capability in the ' .
                'constructor\'s plugin data instead of overriding admin_menu().',
                \esc_html((string) ($this->plugin_data["Name"] ?? $this->text_domain))
            ),
            '4.9.0'
        );
    }

    /**
     * Enqueue the styles/scripts for the admin panel.
     * @param string $hook The current admin page.
     */
    public function enqueue_admin($hook): void
    {
        $this->warn_missing_submenu_hook();

        // Only load on the plugin's admin page.
        if ($hook !== $this->submenu_page_hook) {
            return;
        }

        $has_tables = !empty($this->tables);
        $has_conditionals =
            $this->has_conditional_settings() ||
            $this->has_conditional_sections();

        if ($has_tables || $has_conditionals) {
            \wp_enqueue_style(
                "wp-settings-admin",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin.css"),
                [],
                $this->version ?? false,
            );
            \wp_enqueue_script(
                "wp-settings-admin",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin.js"),
                ["jquery"],
                $this->version ?? false,
                true,
            );

            // If we have conditional settings (not in tables), add inline script for initialization.
            //
            // Printed before the script, not after it: admin.js reads this at
            // parse time rather than on ready, so data appended after the tag
            // arrives too late and the page loads with no listeners bound.
            if ($has_conditionals) {
                $controlling_fields = $this->get_controlling_fields();
                \wp_add_inline_script(
                    "wp-settings-admin",
                    "window.wpsSettingsConditionals = " .
                        \wp_json_encode([
                            "controllingFields" => $controlling_fields,
                        ]) .
                        ";",
                    "before",
                );
            }
        }

        if ($this->has_password_settings()) {
            // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.NoExplicitVersion -- inline-only handle, no file to version.
            \wp_register_script("wps-password-toggle", false, ["jquery"], false, true);
            \wp_enqueue_script("wps-password-toggle");
            \wp_add_inline_script(
                "wps-password-toggle",
                "jQuery(function($){" .
                    "$('.wp-hide-pw').on('click',function(){" .
                        "var btn=$(this),input=btn.prev('input');" .
                        "if(input.attr('type')==='password'){" .
                            "input.attr('type','text');" .
                            "btn.find('.text').text('Hide');" .
                            "btn.attr('data-toggle','1');" .
                        "}else{" .
                            "input.attr('type','password');" .
                            "btn.find('.text').text('Show');" .
                            "btn.attr('data-toggle','0');" .
                        "}" .
                    "});" .
                "});",
            );
        }

        if ($this->has_sortable_settings()) {
            \wp_enqueue_style(
                "wp-settings-admin-sortable",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin-sortable.css"),
                [],
                $this->version ?? false,
            );
            \wp_enqueue_script(
                "wp-settings-admin-sortable",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin-sortable.js"),
                ["jquery", "jquery-ui-sortable"],
                $this->version ?? false,
                true,
            );
        }

        if ($this->has_dual_list_settings()) {
            \wp_enqueue_style(
                "wp-settings-admin-dual-list",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin-dual-list.css"),
                [],
                $this->version ?? false,
            );
            \wp_enqueue_script(
                "wp-settings-admin-dual-list",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin-dual-list.js"),
                // The listbox is plain DOM — dragging, selection and the
                // keyboard are all hand-rolled — so jQuery buys it nothing.
                [],
                $this->version ?? false,
                true,
            );
        }

        if ($this->has_media_settings()) {
            // Registers the modal's views, templates and settings, and only
            // then is wp.media defined. It is heavy, so it stays off pages
            // without a picker.
            \wp_enqueue_media();
            \wp_enqueue_style(
                "wp-settings-admin-media",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin-media.css"),
                [],
                $this->version ?? false,
            );
            \wp_enqueue_script(
                "wp-settings-admin-media",
                WP_Settings_Assets::url(__DIR__ . "/assets/admin-media.js"),
                ["media-editor"],
                $this->version ?? false,
                true,
            );
        }

        if ($this->has_richtext_settings()) {
            \wp_enqueue_editor();
        }
    }

    /**
     * Get all field names that fields or sections depend on (controlling fields).
     *
     * @return array Array of unique controlling field slugs.
     */
    protected function get_controlling_fields()
    {
        $controlling_fields = [];

        foreach ($this->all_conditions() as $condition) {
            if (empty($condition["field"])) {
                continue;
            }

            $field_slug = $this->find_field_slug($condition["field"]);
            if ($field_slug && !in_array($field_slug, $controlling_fields, true)) {
                $controlling_fields[] = $field_slug;
            }
        }

        return $controlling_fields;
    }

    /**
     * Every condition declared on this page, on a field or on a section.
     *
     * @return array Flat list of condition arrays.
     */
    protected function all_conditions(): array
    {
        $conditions = [];

        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }

            if ($setting->has_conditions()) {
                $conditions = array_merge($conditions, $setting->conditions);
            }

            foreach ($this->child_settings($setting) as $child) {
                if ($child->has_conditions()) {
                    $conditions = array_merge($conditions, $child->conditions);
                }
            }
        }

        foreach ((array) $this->sections as $section) {
            if (!empty($section["conditions"]) && is_array($section["conditions"])) {
                $conditions = array_merge($conditions, $section["conditions"]);
            }
        }

        return $conditions;
    }

    /**
     * The WP_Setting children a container field holds, if any.
     *
     * @param WP_Setting $setting Parent setting.
     * @return WP_Setting[]
     */
    protected function child_settings(WP_Setting $setting): array
    {
        if (empty($setting->children) || !is_array($setting->children)) {
            return [];
        }

        return array_values(
            array_filter($setting->children, static function ($child) {
                return $child instanceof WP_Setting;
            }),
        );
    }

    /**
     * Rewrite every condition on a field so it names the input that field renders under.
     *
     * A settings page renders each field under its prefixed slug, so a
     * condition written against the declared name — the way the README has
     * always shown it — matches nothing in the browser and leaves the field
     * hidden for good. Table modals render their own fields under the bare
     * name and hold them outside `$this->settings`, so they are untouched.
     */
    protected function resolve_setting_condition_fields(): void
    {
        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }

            if ($setting->has_conditions()) {
                $setting->conditions = $this->resolve_conditions(
                    $setting->conditions,
                );
            }

            foreach ($this->child_settings($setting) as $child) {
                if ($child->has_conditions()) {
                    $child->conditions = $this->resolve_conditions(
                        $child->conditions,
                    );
                }
            }
        }
    }

    /**
     * Resolve each condition's field reference to the input name it renders under.
     *
     * Resolution is idempotent: a reference that already names an input comes
     * back unchanged, so running it twice cannot double-prefix it.
     *
     * @param array $conditions Conditions as declared.
     * @return array Conditions naming rendered inputs.
     */
    protected function resolve_conditions(array $conditions): array
    {
        foreach ($conditions as $index => $condition) {
            if (!empty($condition["field"])) {
                $conditions[$index]["field"] = $this->find_field_slug(
                    $condition["field"],
                );
            }
        }

        return $conditions;
    }

    /**
     * Find the input name a field renders under, given its name or its slug.
     *
     * @param string $field_name The field name to find.
     * @return string The full slug.
     */
    protected function find_field_slug($field_name)
    {
        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }

            if (
                $setting->name === $field_name ||
                $setting->slug === $field_name
            ) {
                return $setting->slug;
            }

            foreach ($this->child_settings($setting) as $child) {
                if (
                    $child->name === $field_name ||
                    $child->slug === $field_name
                ) {
                    return $child->slug;
                }
            }
        }

        // Nothing on the page answers to that reference — a condition may name
        // a field this class never sees — so the naming convention is the best
        // guess left, and a reference already carrying the prefix is one.
        $prefix = $this->text_domain . "_";

        return str_starts_with($field_name, $prefix)
            ? $field_name
            : $prefix . $field_name;
    }

    /**
     * Build the `add_settings_section()` args for a section definition.
     *
     * A conditional section has to hide its heading along with its fields, so
     * it needs one element wrapping both — which is what core's
     * `before_section`/`after_section` (WP 5.3+) give without owning the
     * rendering. `section_class` is deliberately left unset: core runs
     * `before_section` through `sprintf()` when a class is present, and a `%`
     * inside a condition value would be read as a placeholder.
     *
     * @param string $slug    Section slug.
     * @param array  $section Section definition.
     * @return array Args for add_settings_section().
     */
    protected function section_args($slug, array $section): array
    {
        if (
            empty($section["conditions"]) ||
            !is_array($section["conditions"])
        ) {
            return [];
        }

        $conditions = $this->resolve_conditions($section["conditions"]);

        return [
            "before_section" =>
                '<div class="wps-section-wrapper" data-section="' .
                \esc_attr($slug) .
                '" data-conditions="' .
                \esc_attr((string) \wp_json_encode($conditions)) .
                '">',
            "after_section" => "</div>",
        ];
    }

    /**
     * Empty section callback because it required for some reason.
     */
    public function empty_section_callback()
    {
    }

    /**
     * Get a table for the active tab.
     *
     * @param string $tab Tab slug.
     * @return WP_Settings_Table|null
     */
    protected function get_table_for_tab($tab)
    {
        if (empty($this->tables)) {
            return null;
        }

        foreach ($this->tables as $table) {
            if (
                $table instanceof WP_Settings_Table &&
                $table->handles_tab($tab)
            ) {
                return $table;
            }
        }

        return null;
    }

    protected function initialize_logging_support(): void
    {
        if (!$this->is_logging_feature_enabled()) {
            return;
        }

        $this->logger = new WP_Settings_Logger(
            array(
                'plugin_dir_path' => $this->logging_config['plugin_dir_path'],
                'log_dir' => $this->logging_config['log_dir'] ?? '',
                'text_domain' => $this->text_domain,
                'default_level' => $this->logging_config['default_level'] ?? 'error',
            )
        );

        WP_Setting::set_logger($this->logger);

        // Defer appending sections/settings until admin_init priority 0 so the
        // child constructor has fully run and populated its own arrays first.
        \add_action('admin_init', array($this, '_append_logging_definitions_once'), 0);

        \add_action('wp_ajax_' . $this->get_logging_ajax_action('view'), array($this, 'ajax_view_log'));
        \add_action('wp_ajax_' . $this->get_logging_ajax_action('tail'), array($this, 'ajax_tail_log'));
        \add_action('wp_ajax_' . $this->get_logging_ajax_action('clear'), array($this, 'ajax_clear_log'));
    }

    /** @internal Called via admin_init hook; not part of the public API. */
    public function _append_logging_definitions_once(): void // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- hooked; renaming breaks callers.
    {
        if ($this->logging_initialized) {
            return;
        }
        $this->logging_initialized = true;

        if (!$this->has_logging_tab_conflict()) {
            $this->append_logging_definitions();
        }
    }

    protected function is_logging_feature_enabled(): bool
    {
        return !empty($this->logging_config['enabled']) && !empty($this->logging_config['plugin_dir_path']);
    }

    protected function get_logging_tab_slug(): string
    {
        return $this->logging_config['tab_slug'] ?? 'logging';
    }

    protected function get_logging_section_slug(): string
    {
        return $this->get_logging_tab_slug() . '_settings';
    }

    protected function get_logging_ajax_action(string $action): string
    {
        return $this->text_domain . '_logging_' . $action;
    }

    protected function get_logging_nonce_action(string $action): string
    {
        return $this->get_logging_ajax_action($action);
    }

    protected function has_logging_tab_conflict(): bool
    {
        if (empty($this->sections)) {
            return false;
        }

        foreach ($this->sections as $section) {
            if (($section['tab'] ?? '') === $this->get_logging_tab_slug()) {
                return true;
            }
        }

        return false;
    }

    protected function append_logging_definitions(): void
    {
        if (!is_array($this->sections)) {
            $this->sections = array();
        }

        if (!is_array($this->settings)) {
            $this->settings = array();
        }

        $tab_slug = $this->get_logging_tab_slug();
        $section_slug = $this->get_logging_section_slug();

        $this->sections[$section_slug] = array(
            'name' => 'Logging Settings',
            'tab' => $tab_slug,
            'tab_name' => $this->logging_config['tab_name'] ?? 'Logging',
            'callback' => array($this, 'empty_section_callback'),
        );
        $this->uses_builtin_logging_tab = true;

        $settings = array(
            'logging_enabled' => new WP_Setting('logging_enabled', 'Enable Logging', 'checkbox', $tab_slug, $section_slug, null, 'Enable file-based logging for this plugin.', false, ''),
            'log_destination' => new WP_Setting('log_destination', 'Log Destination', 'select', $tab_slug, $section_slug, '280px', 'Choose where new log entries are written.', false, 'plugin', null, array('options' => array('plugin' => 'Plugin Log File', 'wordpress' => 'WordPress Debug Log'))),
            'log_level' => new WP_Setting('log_level', 'Log Level', 'select', $tab_slug, $section_slug, '220px', 'Only messages at or above this level are written.', false, $this->logging_config['default_level'] ?? 'error', null, array('options' => array('error' => 'Error', 'warning' => 'Warning', 'info' => 'Info', 'debug' => 'Debug'))),
            'log_retention_days' => new WP_Setting('log_retention_days', 'Retention Days', 'number', $tab_slug, $section_slug, '120px', 'Delete plugin log files older than this many days.', false, (string) ($this->logging_config['retention_days_default'] ?? 14)),
            'log_auto_refresh' => new WP_Setting('log_auto_refresh', 'Auto Refresh', 'select', $tab_slug, $section_slug, '220px', 'Automatically refresh the log viewer on this interval.', false, (string) ($this->logging_config['auto_refresh_default'] ?? 0), null, array('options' => array('0' => 'Disabled', '2' => '2 seconds', '5' => '5 seconds', '10' => '10 seconds', '30' => '30 seconds'))),
            'log_notify_errors' => new WP_Setting('log_notify_errors', 'Notify on Errors', 'checkbox', $tab_slug, $section_slug, null, 'Send an email when an error-level log entry is written.', false, ''),
            'log_notify_emails' => new WP_Setting('log_notify_emails', 'Alert Email Addresses', 'text', $tab_slug, $section_slug, '400px', 'Comma-separated list of email addresses to notify.', false, '', null, array('conditions' => array(array('field' => 'log_notify_errors', 'operator' => 'not_empty')))),
        );

        foreach ($settings as $key => $setting) {
            if (!isset($this->settings[$key])) {
                $this->settings[$key] = $setting;
            }
        }
    }

    protected function should_render_logging_viewer($tab): bool
    {
        return $this->logger !== null && $this->uses_builtin_logging_tab && $tab === $this->get_logging_tab_slug();
    }

    protected function render_logging_viewer(): void
    {
        $files = $this->logger->get_log_files();
        $selected_file = isset($_GET['log_file']) ? \sanitize_text_field(\wp_unslash($_GET['log_file'])) : '';
        if ($selected_file === '' || !in_array($selected_file, $files, true)) {
            $selected_file = $files[0] ?? '';
        }

        $destination = $this->logger->get_destination();
        $contents = $destination === 'plugin'
            ? $this->logger->get_log_contents($selected_file, 200)
            : 'Log destination is set to WordPress debug log. Switch destination to Plugin Log File to use the built-in viewer.';
        $ajax_url = \admin_url('admin-ajax.php');
        $view_nonce = \wp_create_nonce($this->get_logging_nonce_action('view'));
        $clear_nonce = \wp_create_nonce($this->get_logging_nonce_action('clear'));
        $refresh = $this->logger->get_auto_refresh_interval();
        ?>
        <hr>
        <h2><?php echo \esc_html__('Log Viewer', 'wp-settings'); ?></h2>
        <p><?php echo \esc_html($this->logger->get_log_dir()); ?></p>
        <div style="margin: 0 0 12px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <label class="screen-reader-text" for="wps-log-file"><?php echo \esc_html__('Log file', 'wp-settings'); ?></label>
            <select id="wps-log-file">
                <option value=""><?php echo \esc_html__('Current Log', 'wp-settings'); ?></option>
                <?php foreach ($files as $file) : ?>
                    <option value="<?php echo \esc_attr($file); ?>"<?php echo \selected($selected_file, $file, false); ?>><?php echo \esc_html($file); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="button" id="wps-log-open"><?php echo \esc_html__('Open', 'wp-settings'); ?></button>
            <button type="button" class="button" id="wps-log-refresh"><?php echo \esc_html__('Refresh', 'wp-settings'); ?></button>
            <button type="button" class="button" id="wps-log-copy"><?php echo \esc_html__('Copy', 'wp-settings'); ?></button>
            <button type="button" class="button" id="wps-log-clear"><?php echo \esc_html__('Clear Logs', 'wp-settings'); ?></button>
            <span id="wps-log-status"></span>
        </div>
        <pre id="wps-log-viewer" tabindex="0" role="region" aria-label="<?php echo \esc_attr__('Log contents', 'wp-settings'); ?>" data-file="<?php echo \esc_attr($selected_file); ?>" style="background:#1e1e1e;color:#d4d4d4;padding:16px;max-height:480px;overflow:auto;white-space:pre-wrap;"><?php echo \esc_html($contents); ?></pre>
        <script>
            (function() {
                var viewer = document.getElementById('wps-log-viewer');
                var fileSelect = document.getElementById('wps-log-file');
                var openButton = document.getElementById('wps-log-open');
                var refreshButton = document.getElementById('wps-log-refresh');
                var clearButton = document.getElementById('wps-log-clear');
                var copyButton = document.getElementById('wps-log-copy');
                var status = document.getElementById('wps-log-status');
                if (!viewer || !fileSelect || !openButton || !refreshButton || !clearButton || !copyButton) {
                    return;
                }

                function post(action, nonce, extra, done) {
                    var body = new URLSearchParams();
                    body.append('action', action);
                    body.append('nonce', nonce);
                    body.append('file', viewer.getAttribute('data-file') || '');
                    if (extra) {
                        Object.keys(extra).forEach(function(key) {
                            body.append(key, extra[key]);
                        });
                    }
                    fetch('<?php echo \esc_url($ajax_url); ?>', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: body.toString()
                    }).then(function(response) {
                        return response.json();
                    }).then(done);
                }

                openButton.addEventListener('click', function() {
                    viewer.setAttribute('data-file', fileSelect.value);
                    refreshButton.click();
                });

                refreshButton.addEventListener('click', function() {
                    status.textContent = 'Refreshing...';
                    post('<?php echo \esc_attr($this->get_logging_ajax_action('view')); ?>', '<?php echo \esc_attr($view_nonce); ?>', null, function(result) {
                        if (result && result.success && result.data) {
                            viewer.textContent = result.data.content || '';
                            status.textContent = 'Updated';
                        } else {
                            status.textContent = 'Refresh failed';
                        }
                    });
                });

                function selectViewer() {
                    var range = document.createRange();
                    range.selectNodeContents(viewer);
                    var selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);
                }

                // Ctrl/Cmd+A inside the viewer selects the log only, not the whole settings page.
                viewer.addEventListener('keydown', function(event) {
                    if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'a') {
                        event.preventDefault();
                        selectViewer();
                    }
                });

                copyButton.addEventListener('click', function() {
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(viewer.textContent).then(function() {
                            status.textContent = 'Copied';
                        }, function() {
                            status.textContent = 'Copy failed';
                        });
                        return;
                    }

                    // The Clipboard API needs HTTPS; fall back to selecting the log for a manual copy.
                    selectViewer();
                    viewer.focus();
                    status.textContent = document.execCommand('copy') ? 'Copied' : 'Press Ctrl+C to copy';
                });

                clearButton.addEventListener('click', function() {
                    status.textContent = 'Clearing...';
                    post('<?php echo \esc_attr($this->get_logging_ajax_action('clear')); ?>', '<?php echo \esc_attr($clear_nonce); ?>', null, function(result) {
                        if (result && result.success) {
                            viewer.textContent = '';
                            status.textContent = 'Cleared';
                        } else {
                            status.textContent = 'Clear failed';
                        }
                    });
                });

                <?php if ($destination === 'plugin' && $refresh > 0) : ?>
                window.setInterval(function() {
                    refreshButton.click();
                }, <?php echo (int) $refresh * 1000; ?>);
                <?php endif; ?>
            }());
        </script>
        <?php
    }

    public function ajax_view_log()
    {
        if (!$this->can_manage_logging_request('view')) {
            return \wp_send_json_error(array('message' => __('Invalid logging request', 'wp-settings')));
        }

        $file = isset($_POST['file']) ? \sanitize_text_field(\wp_unslash($_POST['file'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- can_manage_logging_request() verified it.

        return \wp_send_json_success(
            array(
                'content' => $this->logger->get_destination() === 'plugin' ? $this->logger->get_log_contents($file, 200) : '',
                'file' => $file,
                'file_size' => $this->logger->get_log_size($file),
                'files' => $this->logger->get_log_files(),
            )
        );
    }

    public function ajax_tail_log()
    {
        if (!$this->can_manage_logging_request('tail')) {
            return \wp_send_json_error(array('message' => __('Invalid logging request', 'wp-settings')));
        }

        $file = isset($_POST['file']) ? \sanitize_text_field(\wp_unslash($_POST['file'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- can_manage_logging_request() verified it.
        $offset = isset($_POST['offset']) ? (int) $_POST['offset'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- can_manage_logging_request() verified it.

        return \wp_send_json_success($this->logger->get_log_tail($file, $offset));
    }

    public function ajax_clear_log()
    {
        if (!$this->can_manage_logging_request('clear')) {
            return \wp_send_json_error(array('message' => __('Invalid logging request', 'wp-settings')));
        }

        return \wp_send_json_success(array('cleared' => $this->logger->clear_logs()));
    }

    protected function can_manage_logging_request(string $action): bool
    {
        if ($this->logger === null || !\current_user_can('manage_options')) {
            return false;
        }

        if (!isset($_POST['nonce'])) {
            return false;
        }

        return \wp_verify_nonce(
            \sanitize_text_field(\wp_unslash($_POST['nonce'])),
            $this->get_logging_nonce_action($action)
        );
    }

    /**
     * Check if a tab has any actual settings (fields).
     *
     * @param string $tab Tab slug.
     * @return bool
     */
    protected function save_tab_settings(string $tab): void
    {
        foreach ($this->settings as $setting) {
            if (
                $setting->page === $tab ||
                $setting->page === $this->text_domain . '_' . $tab
            ) {
                $setting->save();
            }
        }
    }

    /**
     * @param string $tab Tab slug.
     * @return bool
     */
    protected function has_settings_for_tab($tab)
    {
        foreach ($this->settings as $setting) {
            // Check both prefixed and non-prefixed page values
            if (
                $setting->page === $tab ||
                $setting->page === $this->text_domain . "_" . $tab
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a tab has any sections (for rendering callbacks).
     *
     * @param string $tab Tab slug.
     * @return bool
     */
    protected function has_any_sections_for_tab($tab)
    {
        foreach ($this->sections as $section) {
            if ($section["tab"] === $tab) {
                return true;
            }
        }

        return false;
    }

    protected function has_password_settings()
    {
        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }

            if ($setting->type === "password") {
                return true;
            }

            if ($setting->type === "advanced" && !empty($setting->children)) {
                foreach ($setting->children as $child) {
                    if ($child instanceof WP_Setting && $child->type === "password") {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Whether any field on the page is a dual_list, including inside a container.
     *
     * @return bool
     */
    protected function has_dual_list_settings()
    {
        return $this->has_setting_of_type("dual_list");
    }

    /**
     * Whether any field on the page is of the given type, including one nested
     * in an advanced container.
     *
     * @param string $type Field type to look for.
     * @return bool
     */
    private function has_setting_of_type(string $type)
    {
        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }

            if ($setting->type === $type) {
                return true;
            }

            if ($setting->type === "advanced" && !empty($setting->children)) {
                foreach ($setting->children as $child) {
                    if ($child instanceof WP_Setting && $child->type === $type) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Whether any field on the page is a media picker, including inside a container.
     *
     * @return bool
     */
    protected function has_media_settings()
    {
        return $this->has_setting_of_type("media");
    }

    protected function has_sortable_settings()
    {
        return $this->has_setting_of_type("sortable");
    }

    protected function has_richtext_settings()
    {
        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }
            if ($setting->type === "richtext") {
                return true;
            }
            if ($setting->type === "advanced" && !empty($setting->children)) {
                foreach ($setting->children as $child) {
                    if ($child instanceof WP_Setting && $child->type === "richtext") {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * Check if any settings have conditional visibility rules.
     *
     * @return bool
     */
    protected function has_conditional_settings()
    {
        foreach ($this->settings as $setting) {
            if (!$setting instanceof WP_Setting) {
                continue;
            }

            if ($setting->has_conditions()) {
                return true;
            }

            if ($setting->type === "advanced" && !empty($setting->children)) {
                foreach ($setting->children as $child) {
                    if (
                        $child instanceof WP_Setting &&
                        $child->has_conditions()
                    ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Check if any section has conditional visibility rules.
     *
     * @return bool
     */
    protected function has_conditional_sections()
    {
        foreach ((array) $this->sections as $section) {
            if (
                is_array($section) &&
                !empty($section["conditions"]) &&
                is_array($section["conditions"])
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Display custom footer text on left side of admin footer if on plugin's settings page.
     *
     * @param string $text The current footer text.
     * @return string Modified footer text.
     */
    public function admin_footer_text($text)
    {
        $current_screen = \get_current_screen();

        // On plugin's settings page, use custom footer_text (defaults to empty string)
        if (
            $current_screen &&
            $current_screen->id === $this->submenu_page_hook
        ) {
            return $this->footer_text ?? "";
        }

        return $text;
    }

    /**
     * Display plugin version in admin footer if on plugin's settings page.
     *
     * @param string $footer_text The current footer text.
     * @return string Modified footer text with version.
     */
    public function admin_footer_version($footer_text)
    {
        $current_screen = \get_current_screen();

        // Only show version on plugin's settings page
        if (
            $current_screen &&
            $current_screen->id === $this->submenu_page_hook &&
            !empty($this->version)
        ) {
            return sprintf(
                /* translators: %s: Plugin version number */
                \esc_html__("Version %s", "wp-settings"),
                \esc_html($this->version),
            );
        }

        return $footer_text;
    }
}
