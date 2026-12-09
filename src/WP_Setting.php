<?php

namespace BGoewert\WP_Settings;

// If this file is called directly, abort.
if (!defined('ABSPATH')) {
    die;
}

// Protect against redeclaration errors.
if (class_exists('BGoewert\\WP_Settings\\WP_Setting')) {
    return;
}

/**
 * Setting class used to create an option and define the setting to be displayed in the admin panel.
 */
class WP_Setting
{
    /**
     * The name of the option/setting. Shorthand slug, minus the prefix.
     *
     * @var string
     */
    public $name;

    /**
     * The machine slug for the option/setting.
     *
     * @var string
     */
    public $slug;

    /**
     * The setting's title, or display name.
     *
     * @var string
     */
    public $title;

    /**
     * Default value for the option/setting.
     *
     * @var mixed
     */
    public $default_value;

    /**
     * The setting's description
     *
     * @var string
     */
    public $description;

    /**
     * Whether the setting is required.
     *
     * @var bool
     */
    public $required;

    /**
     * The field type.
     *
     * @var string
     */
    public $type;

    /**
     * Input width.
     *
     * @var string
     */
    public $width;

    /**
     * The page slug
     *
     * @var string
     */
    public $page;

    /**
     * The section slug.
     *
     * @var string
     */
    public $section;

    /**
     * Array of options to use for the select or radio inputs.
     * @var array{value:string,label:string}
     */
    public $options;

    /**
     * The setting's callback used to display in the admin panel.
     *
     * @var callable
     */
    protected $callback;

    /**
     * The setting's sanitize callback for WordPress register_setting.
     *
     * @var callable|null
     */
    protected $sanitize_callback;

    /**
     * The arguments for the setting.
     *
     * Example Keys:
     * - options => _array{value:string,label:string}_ Array of options to use for the select or radio inputs.
     * - children => _WP_Setting[]_ Array of child settings for advanced field type.
     * - sanitize_callback => _callable_ Sanitization callback for register_setting.
     * - encrypted => _bool_ Store the value ciphered. Sanitization still runs first;
     *   reads and renders decrypt.
     * - delimiter => _string_ On `text`/`textarea`, the separator that makes the single
     *   input hold a list: the value is stored and returned as `list<string>`.
     * - actions => _list<array{label:string,action:string,capability?:string}>_ Buttons
     *   rendered with the field, each posting to `admin_post_{action}` with a nonce.
     *   An entry of `array{render:callable,capability?:string}` instead prints the
     *   control the callable returns, given the field, for the consumer's script to bind.
     * - actions_position => _'inline'|'below'_ Where the action buttons go. Text-like
     *   inputs default to beside the input; every other type renders them below.
     * - disabled => _bool_ Render the control disabled and keep the stored value on
     *   every save, for a setting that is inert while a dependency is missing.
     * - value => _string|callable_ On `status`, the reading to show. A callable is called
     *   when the row renders.
     * - email => _WP_Settings_Email|callable_ On `email_preview`, the email to show. A
     *   callable is called when the row renders, after a save on the same request.
     * - watch => _array{subject?:string,body?:string}_ On `email_preview`, the fields
     *   (by name, unprefixed) whose input repaints the preview.
     * - conditions => _array_ Conditional visibility rules. Each condition has:
     *   - 'field' => string - Field name to check
     *   - 'operator' => string - 'equals', 'not_equals', 'in', 'not_in', 'empty', 'not_empty'
     *   - 'value' => mixed - Value(s) to compare (not needed for empty/not_empty)
     *
     * @var array
     */
    public $args;

    /**
     * Child settings for advanced field type.
     *
     * @var WP_Setting[]
     */
    public $children;

    /**
     * Conditional visibility rules for the field.
     *
     * Each condition is an array with:
     * - 'field' => string - The name of the field to check
     * - 'operator' => string - One of: 'equals', 'not_equals', 'in', 'not_in', 'empty', 'not_empty'
     * - 'value' => mixed - The value(s) to compare against (not needed for empty/not_empty)
     *
     * Multiple conditions are combined with AND logic.
     *
     * @var array
     */
    public $conditions;

    /**
     * Whether this field was registered as a top-level WordPress settings row
     * (via add_settings_field). Only true for advanced/fieldset containers that
     * render their own settings row; nested container children (rendered by
     * delegation) leave this false. Used to scope the full-width row fix-up to
     * top-level containers so nested ones don't retarget the wrong <tr>.
     *
     * @var bool
     */
    protected $renders_as_settings_row = false;

    /**
     * Whether this field's value is stored ciphered.
     *
     * Declared once at registration rather than passed per call, so a read and a
     * write cannot disagree about a setting — a forgotten flag on
     * {@see self::set()} writes a secret in plaintext, and neither direction
     * fails loudly.
     *
     * @var bool
     */
    public $encrypted = false;

    /**
     * Message to show in place of a value that would not decrypt, or null.
     *
     * @var string|null
     */
    protected $decrypt_failure = null;

    /**
     * Whether to autoload this option when WordPress loads.
     *
     * Pass true for options needed on every page load (e.g. license keys, global feature flags).
     * Pass false for options only needed on specific admin pages.
     * Pass null to let WordPress decide (defaults to true in older WP, 'on' in WP 6.4+).
     *
     * @var bool|null
     */
    public $autoload;

    /**
     * Plugin text domain. Set by WP_Settings during initialization or via WP_Setting::set_text_domain().
     *
     * @var string
     */
    public static $text_domain;

    protected static $logger = null;

    /**
     * Forms for the field actions rendered this request, keyed by form id.
     *
     * A field renders inside the settings form and forms cannot nest, so each
     * action's form is emitted in the admin footer and its button reaches it
     * through the `form` attribute.
     *
     * @var array<string,array{action:string,setting:string}>
     */
    protected static $pending_action_forms = array();

    /**
     * Whether this render pass already placed the action buttons beside the input.
     *
     * @var bool
     */
    private $actions_rendered = false;

    /**
     * Exception code marking a decrypt failure as a changed key rather than a
     * corrupt value. The two need different messages: one is recoverable by
     * re-entering the value, the other points at the stored data.
     */
    public const CRYPT_KEY_CHANGED = 1;

    /**
     * Attributes a text-like input (text, email, url, number, password, …) accepts
     * through $args and renders verbatim.
     *
     * Constrained to attributes already whitelisted in $allowed_html['input'] so the
     * wp_kses() pass cannot silently drop them.
     *
     * @var string[]
     */
    public const PASSTHROUGH_INPUT_ATTRIBUTES = array(
        'min',
        'max',
        'step',
        'pattern',
        'minlength',
        'maxlength',
        'size',
        'autocomplete',
        'list',
    );

    /**
     * Boolean attributes a text-like input or textarea accepts through $args.
     *
     * Rendered by presence, not value: a browser honours readonly="0" and
     * readonly="false" exactly as it honours readonly, so a falsy arg has to
     * omit the attribute outright instead of emitting it with a falsy value.
     * Truthy arg => bare attribute; anything falsy => nothing.
     *
     * `disabled` is not passed through: browsers omit disabled inputs from the
     * POST and options.php would blank the option. The `disabled` arg handles
     * it on the save side too; see is_disabled().
     *
     * @var string[]
     */
    public const PASSTHROUGH_BOOLEAN_INPUT_ATTRIBUTES = array(
        'readonly',
    );

    /**
     * Field types whose markup carries no single control with the field's own id.
     *
     * A row heading can only become `<label for="{slug}">` when exactly one
     * control answers to that id. These types don't qualify: `radio` renders one
     * wrapped label per option (its inputs have no id at all), `sortable`,
     * `table`, `field_map` and `repeater` render a control per row, `advanced`
     * and `fieldset` delegate to children that label themselves, `hidden`
     * renders no visible control, `richtext` hands its id to a textarea that
     * TinyMCE hides behind an iframe, and `media` keeps its value in a hidden
     * input, which no label can name — its buttons carry the title instead. Pointing a label at an id nothing carries
     * trades a missing label for an orphan one, so these keep a plain heading.
     *
     * Every other type — the text-like inputs, `textarea`, `select`, `checkbox`,
     * and any custom input type falling through to render_text_value() — renders
     * one control whose id is the slug.
     *
     * @var string[]
     */
    /**
     * The dual_list move buttons, keyed by the move the script performs.
     *
     * Each entry is [dashicon, label template]. The button shows the arrow and
     * carries the label as its accessible name, and the label takes the field
     * title — a page with two dual lists otherwise has four buttons called
     * "Add".
     *
     * @var array<string,array{0:string,1:string}>
     */
    public const DUAL_LIST_CONTROLS = array(
        'add'    => array('dashicons-arrow-right-alt2', 'Add to %s'),
        'remove' => array('dashicons-arrow-left-alt2', 'Remove from %s'),
        'up'     => array('dashicons-arrow-up-alt2', 'Move up in %s'),
        'down'   => array('dashicons-arrow-down-alt2', 'Move down in %s'),
    );

    public const UNLABELABLE_TYPES = array(
        'radio',
        'sortable',
        'dual_list',
        'table',
        'field_map',
        'repeater',
        'richtext',
        'advanced',
        'fieldset',
        'hidden',
        'media',
        'status',
        'email_preview',
    );

    /**
     * Array of allowed HTML tags.
     *
     * @var array
     */
    public static $allowed_html = array(
        'p'        => array(
            'class' => array(),
            'id'    => array(),
        ),
        'a'        => array(
            'href'   => array(),
            'target' => array(),
            'title'  => array(),
        ),
        'br'       => array(),
        'span'     => array(
            'class'       => array(),
            'id'          => array(),
            'style'       => array(),
            'aria-hidden' => array(),
        ),
        'code'     => array(),
        'label'   => array(
            'for' => array(),
            'class' => array(),
        ),
        'input'    => array(
            'type'         => array(),
            'name'         => array(),
            'disabled'     => array(),
            'checked'      => array(),
            'class'        => array(),
            'id'           => array(),
            'value'        => array(),
            'autocomplete' => array(),
            'list'         => array(),
            'style'        => array(),
            'required'     => array(),
            'placeholder'  => array(),
            'form'         => array(),
            'max'          => array(),
            'min'          => array(),
            'minlength'    => array(),
            'maxlength'    => array(),
            'multiple'     => array(),
            'pattern'      => array(),
            'readonly'     => array(),
            'size'         => array(),
            'step'         => array(),
            'hidden'       => array(),
            'data-field'   => array(),
            'data-index'   => array(),
        ),
        'textarea' => array(
            'name'         => array(),
            'class'        => array(),
            'rows'         => array(),
            'cols'         => array(),
            'id'           => array(),
            'disabled'     => array(),
            'value'        => array(),
            'required'     => array(),
            'autocomplete' => array(),
            'form'         => array(),
            'minlength'    => array(),
            'maxlength'    => array(),
            'placeholder'  => array(),
            'readonly'     => array(),
            'spellcheck'   => array(),
            'wrap'         => array(),
            'style'        => array(),
            'data-field'   => array(),
            'data-index'   => array(),
        ),
        'select'   => array(
            'id'           => array(),
            'data-role'    => array(),
            'autofocus'    => array(),
            'autocomplete' => array(),
            'name'         => array(),
            'disabled'     => array(),
            'class'        => array(),
            'multiple'     => array(),
            'required'     => array(),
            'size'         => array(),
            'form'         => array(),
            'style'        => array(),
            'data-field'   => array(),
            'data-index'   => array(),
        ),
        'option'   => array(
            'value'    => array(),
            'selected' => array(),
            'disabled' => array(),
            'label'    => array(),
        ),
        'optgroup' => array(
            'label'    => array(),
            'disabled' => array(),
        ),
        'datalist' => array(
            'id'       => array(),
        ),
        'fieldset' => array(
            'class'    => array(),
            'style'    => array(),
            'disabled' => array(),
        ),
        'legend'   => array(
            'class'    => array(),
            'style'    => array(),
        ),
        'table'    => array(
            'autofocus' => array(),
            'class'     => array(),
            'id'        => array(),
            'style'     => array(),
        ),
        'button'   => array(
            'type'         => array(),
            'class'        => array(),
            'id'           => array(),
            'value'        => array(),
            'disabled'     => array(),
            'aria-label'   => array(),
            'aria-expanded' => array(),
            'aria-controls' => array(),
            'aria-hidden'  => array(),
            'style'        => array(),
            'data-toggle'   => array(),
            'data-move'     => array(),
            'hidden'        => array(),
            'form'          => array(),
            'data-*'        => true,
        ),
        'details'  => array(
            'class' => array(),
            'style' => array(),
            'open'  => array(),
        ),
        'summary'  => array(
            'class' => array(),
            'style' => array(),
        ),
        'div'      => array(
            'class'      => array(),
            'style'      => array(),
            'id'         => array(),
            'data-field' => array(),
            'data-index' => array(),
            'data-role'  => array(),
            'data-name'  => array(),
            'data-mime-types'  => array(),
            'data-size'        => array(),
            'data-frame-title' => array(),
        ),
        'img'      => array(
            'src'   => array(),
            'alt'   => array(),
            'class' => array(),
        ),
        'template' => array(
            'class' => array(),
        ),
        'hr'       => array(
            'class' => array(),
            'style' => array(),
        ),
        'h4'       => array(
            'class' => array(),
            'style' => array(),
        ),
        'ul'       => array(
            'class'                 => array(),
            'style'                 => array(),
            'id'                    => array(),
            'role'                  => array(),
            'tabindex'              => array(),
            'aria-multiselectable'  => array(),
            'aria-labelledby'       => array(),
            'aria-describedby'      => array(),
            'data-field'            => array(),
            'data-role'             => array(),
        ),
        'li'       => array(
            'class'         => array(),
            'style'         => array(),
            'id'            => array(),
            'role'          => array(),
            'aria-selected' => array(),
            'draggable'     => array(),
            'data-key'      => array(),
        ),
        'tr'       => array(
            'class'           => array(),
            'style'           => array(),
            'id'              => array(),
            'data-conditions' => array(),
            'data-field'      => array(),
        ),
        'th'       => array(
            'class' => array(),
            'scope' => array(),
        ),
        'td'       => array(
            'class'   => array(),
            'colspan' => array(),
        ),
    );

    /**
     * Normalize text domain by converting hyphens to underscores.
     * WordPress text domains use hyphens but option names use underscores.
     *
     * @param string $text_domain The text domain to normalize.
     * @return string The normalized text domain with underscores.
     */
    public static function normalize_text_domain($text_domain): string
    {
        return \str_replace('-', '_', (string) $text_domain);
    }

    /**
     * Set WP_Setting::$text_domain directly, without constructing a WP_Settings subclass.
     *
     * Equivalent to the normalization WP_Settings::__construct() performs. Use this when
     * WP_Setting::get()/set() need to work outside of admin-page construction — e.g. a
     * frontend/REST/WP-CLI request, or a WP_Settings subclass with non-admin-safe side
     * effects in its constructor.
     *
     * @param string $domain The plugin text domain (hyphens are normalized to underscores).
     * @return void
     */
    public static function set_text_domain(string $domain): void
    {
        self::$text_domain = self::normalize_text_domain($domain);
    }

    /**
     * Signal that WP_Setting::$text_domain is unset when get()/set() is called.
     *
     * Most commonly caused by constructing a WP_Settings subclass only inside
     * `if ( is_admin() )` — its own admin_init hook is already inert outside wp-admin,
     * but that construction is also the only place $text_domain gets set, so gating it
     * silently breaks WP_Setting::get()/set() everywhere else (frontend, REST, WP-CLI).
     *
     * @param string $function_name The calling method, for the _doing_it_wrong() message.
     * @return void
     */
    private static function warn_text_domain_unset(string $function_name): void
    {
        \_doing_it_wrong(
            \esc_html($function_name),
            'WP_Setting::$text_domain is not set, so this call is reading/writing an unprefixed option key ' .
            'instead of the plugin-prefixed one — this usually means your WP_Settings subclass is only ' .
            'constructed inside `if ( is_admin() )`. Construct it unconditionally, or call ' .
            'WP_Setting::set_text_domain( $domain ) before this call.',
            '2.29.0'
        );
    }

    /**
     * Named constructor — preferred over positional new WP_Setting(...) for readability.
     *
     * Accepts the same parameters as the constructor but with named-argument-friendly
     * ordering: type-specific $args is promoted above the rarely-used display params,
     * and $sanitize_callback is a first-class param instead of being buried in $args.
     *
     * @param string        $name              The name of the setting (shorthand slug, no prefix).
     * @param string        $title             Display title.
     * @param string        $type              Field type (text, select, checkbox, textarea, …).
     * @param string        $page              Page/tab slug.
     * @param string        $section           Section slug.
     * @param array         $args              Type-specific args (options, children, rows, …).
     * @param string|null   $width             Input width (e.g. '300px').
     * @param string|null   $description       Help text shown below the field.
     * @param bool          $required          Whether the field is required.
     * @param mixed         $default_value     Default option value.
     * @param callable|null $sanitize_callback Custom sanitization callback.
     * @param bool|null     $autoload          Whether WordPress should autoload the option.
     * @return static
     */
    public static function make(
        string $name,
        string $title,
        string $type,
        string $page,
        string $section,
        array $args = [],
        ?string $width = null,
        ?string $description = null,
        bool $required = false,
        mixed $default_value = null,
        ?callable $sanitize_callback = null,
        ?bool $autoload = null,
    ): static {
        if ($sanitize_callback !== null && !isset($args['sanitize_callback'])) {
            $args['sanitize_callback'] = $sanitize_callback;
        }

        return new static($name, $title, $type, $page, $section, $width, $description, $required, $default_value, null, $args, $autoload);
    }

    /**
     * Creates an option/setting.
     *
     * Note: text_domain is no longer a parameter. Use WP_Setting::set_text_domain() or WP_Settings class to configure.
     *
     * @param string        $name          The name of the setting. Shorthand slug, minus the plugin's prefix.
     * @param string        $title         The title (display name) of the setting.
     * @param string        $type          The type of the input to be used for the setting.
     * @param string        $page          Page name for where to display the setting.
     * @param string        $section       Section name under which to display the setting.
     * @param string|null   $width         Width of the input.
     * @param string|null   $description   Description to use for the setting.
     * @param bool          $required      Whether the field is required.
     * @param mixed|null    $default_value Default value to use for the option/setting.
     * @param callable|null $callback      Callback function that displays the input for the setting.
     * @param array|null    $args          Array of options to use for the select or radio inputs.
     */
    public function __construct($name, $title, $type, $page, $section, $width = \null, $description = \null, $required = \false, $default_value = \null, $callback = \null, $args = array(), $autoload = \null)
    {
        $this->name          = $name;
        $prefix              = !array_key_exists('prefix', $args) ? self::normalize_text_domain(self::$text_domain) : ($args['prefix'] ?? '');
        $this->slug          = ($prefix === '' ? '' : $prefix . '_') . $this->name;
        $this->title         = $title;
        $this->type          = $type;
        $this->width         = $width;
        $this->page          = $page;
        $this->section       = preg_replace('/\s+/', '_', strtolower($section ?? ''));
        $this->default_value = $default_value;
        $this->description   = $description;
        $this->required      = $required;
        $this->callback      = $callback;
        $this->args          = $args;

        // Extract children from args for advanced field type
        $this->children = isset($args['children']) ? $args['children'] : array();

        // Extract conditions from args for conditional visibility
        $this->conditions = isset($args['conditions']) ? $args['conditions'] : array();

        // Extract autoload from args or use the dedicated param
        $this->autoload = isset($args['autoload']) ? $args['autoload'] : $autoload;

        $this->encrypted = !empty($args['encrypted']);

        // Extract sanitize_callback from args if provided
        $this->sanitize_callback = isset($args['sanitize_callback']) ? $args['sanitize_callback'] : null;

        // Set default sanitize_callback based on field type if not provided
        if (null === $this->sanitize_callback) {
            switch ($this->type) {
                case 'email':
                    $this->sanitize_callback = array(__CLASS__, 'sanitize_email');
                    break;

                case 'url':
                    $this->sanitize_callback = array(__CLASS__, 'sanitize_url');
                    break;

                case 'color':
                    $this->sanitize_callback = array(__CLASS__, 'sanitize_color');
                    break;

                case 'number':
                    $this->sanitize_callback = function ($value) {
                        if (empty($value) && $value !== '0' && $value !== 0) {
                            return '';
                        }
                        return is_numeric($value) ? $value : '';
                    };
                    break;

                case 'sortable':
                    $this->sanitize_callback = function ($value) {
                        if (!is_array($value)) {
                            return array();
                        }

                        $options = $this->resolve_options();
                        $allowed_keys = array_map('strval', array_keys($options));

                        $sanitized = array();
                        foreach ($value as $item) {
                            if (!is_scalar($item)) {
                                continue;
                            }
                            $item = \sanitize_text_field((string) $item);
                            if ($item === '') {
                                continue;
                            }
                            if (!empty($allowed_keys) && !in_array($item, $allowed_keys, true)) {
                                continue;
                            }
                            if (!in_array($item, $sanitized, true)) {
                                $sanitized[] = $item;
                            }
                        }

                        if (!empty($allowed_keys)) {
                            $missing = array_values(array_diff($allowed_keys, $sanitized));
                            $sanitized = array_merge($sanitized, $missing);
                        }

                        return array_values($sanitized);
                    };
                    break;

                case 'text':
                case 'textarea':
                    if (null !== $this->list_delimiter()) {
                        $this->sanitize_callback = array($this, 'sanitize_delimited_list');
                        // The default is seeded into the option row by add_option(), so it
                        // has to be stored in the list shape the field reads back — even
                        // when it was written as the string an admin would have typed.
                        if (null !== $this->default_value) {
                            $this->default_value = $this->sanitize_delimited_list($this->default_value);
                        }
                    } elseif ('text' === $this->type) {
                        $this->sanitize_callback = array(__CLASS__, 'sanitize_text');
                    } else {
                        $this->sanitize_callback = array(__CLASS__, 'sanitize_textarea');
                    }
                    break;

                case 'richtext':
                    $this->sanitize_callback = 'wp_kses_post';
                    break;

                case 'repeater':
                    $this->sanitize_callback = array($this, 'sanitize_repeater');
                    break;

                case 'dual_list':
                    $this->sanitize_callback = array($this, 'sanitize_dual_list');
                    break;

                case 'media':
                    $this->sanitize_callback = array($this, 'sanitize_media');
                    break;
            }
        }

        if (null === $this->callback) {
            switch ($this->type) {
                case 'checkbox':
                    $this->callback = array($this, 'init_checkbox');
                    if ($this->default_value && 'on' !== $this->default_value) {
                        $this->default_value = 'on';
                    }
                    break;

                case 'textarea':
                    $this->callback = array($this, 'init_textarea');
                    break;

                case 'richtext':
                    $this->callback = array($this, 'init_richtext');
                    break;

                /* case 'password':
                $this->callback = array($this, 'init_password');
                break; */
                case 'select':
                    $this->callback = array($this, 'init_select');
                    break;

                case 'radio':
                    $this->callback = array($this, 'init_radio');
                    break;

                case 'hidden':
                    $this->callback = array($this, 'init_hidden');
                    break;

                case 'advanced':
                    $this->callback = array($this, 'init_advanced');
                    break;

                case 'fieldset':
                    $this->callback = array($this, 'init_fieldset');
                    break;

                case 'field_map':
                    $this->callback = array($this, 'init_field_map');
                    break;

                case 'repeater':
                    $this->callback = array($this, 'init_repeater');
                    break;

                case 'status':
                    $this->callback = array($this, 'init_status');
                    break;

                case 'email_preview':
                    $this->callback = array($this, 'init_email_preview');
                    break;

                default:
                    $this->callback = array($this, 'init_type');
                    break;
            }
        }
    }

    /**
     * Initialize the setting.
     *
     * @return void
     */
    public function init(bool $register_field = true): void
    {
        $this->add_setting($register_field);
        $this->register_actions();

        if (($this->type === 'fieldset' || $this->type === 'advanced') && !empty($this->children)) {
            foreach ($this->children as $child) {
                $child->init(false);
            }
        }
    }

    public static function set_logger($logger): void
    {
        self::$logger = $logger;
    }

    /**
     * Create the option/setting.
     *
     * @return void
     */
    private function add_setting(bool $register_field = true): void
    {
        // A status row reports a value that lives elsewhere, and an email preview
        // shows one, so there is no option to seed, and registering one would let
        // options.php write it.
        if (!in_array($this->type, array('status', 'email_preview'), \true)) {
            $this->register_option();
        }

        if (!$register_field) {
            return;
        }

        // Skip add_settings_field for hidden fields to avoid empty table rows
        // Advanced and fieldset fields handle their own rendering including child fields
        if ($this->type !== 'hidden' && $this->type !== 'advanced' && $this->type !== 'fieldset') {
            \add_settings_field($this->slug . '_field', $this->title . ($this->required ? ' <span class="required">*</span>' : ''), $this->callback, self::$text_domain . '_' . $this->page, self::$text_domain . '_section_' . $this->section, $this->settings_field_args());
        } elseif ($this->type === 'advanced' || $this->type === 'fieldset') {
            // For advanced/fieldset fields, only register the parent field (not children)
            // Children will be registered separately when their init() is called
            $this->renders_as_settings_row = true;
            \add_settings_field($this->slug . '_field', '', $this->callback, self::$text_domain . '_' . $this->page, self::$text_domain . '_section_' . $this->section, $this->args);
        }
    }

    /**
     * Seed the field's option and register it with the Settings API.
     *
     * @return void
     */
    private function register_option(): void
    {
        \add_option($this->slug, $this->default_value, '', $this->autoload === null ? null : ($this->autoload ? 'yes' : 'no'));

        $register_args = array('default' => $this->default_value);
        if ($this->sanitize_callback !== null) {
            $register_args['sanitize_callback'] = $this->sanitize_callback;
        }

        if ($this->encrypted) {
            $register_args['sanitize_callback'] = $this->encrypting_sanitizer($this->sanitize_callback);
        }

        // A disabled control is missing from the POST, so options.php would write
        // null; answering with the stored value makes update_option() a no-op,
        // and a forged POST cannot change it either.
        if ($this->is_disabled()) {
            $register_args['sanitize_callback'] = fn() => \get_option($this->slug, $this->default_value);
        }

        \register_setting(self::$text_domain . '_' . $this->page, $this->slug, $register_args);
    }

    /**
     * Wrap a sanitizer so the sanitized value is stored ciphered.
     *
     * Sanitizing first keeps the declared rules meaningful — an email field
     * still rejects a non-email — and ciphertext is opaque to every sanitizer
     * anyway. The pass is skipped for a value already under the current key, so
     * a resave, or a migration writing ciphertext back, cannot double-encrypt.
     *
     * @param callable|null $sanitize The field's own sanitizer, if any.
     * @return callable
     */
    private function encrypting_sanitizer($sanitize): callable
    {
        return static function ($value) use ($sanitize) {
            if (is_callable($sanitize)) {
                $value = call_user_func($sanitize, $value);
            }

            if (!is_scalar($value) || '' === (string) $value) {
                return $value;
            }

            if (WP_Setting_Encryption::KEY_CURRENT === self::encryption()->key_state((string) $value)) {
                return $value;
            }

            return self::encrypt((string) $value);
        };
    }

    /**
     * Whether this field's row heading can be a `<label for="{slug}">`.
     *
     * @return bool True when the field renders one control whose id is its slug.
     */
    public function renders_labelable_control(): bool
    {
        return !\in_array($this->type, self::UNLABELABLE_TYPES, \true);
    }

    /**
     * Whether this field's own renderer already emits a `<label for>`.
     *
     * A checkbox labels itself with its description, so a second label for the
     * same control would trip axe's `form-field-multiple-labels`.
     *
     * @return bool
     */
    public function renders_own_label(): bool
    {
        return $this->type === 'checkbox' && !empty($this->description);
    }

    /**
     * The args handed to add_settings_field().
     *
     * Defaults `label_for` to the field's slug, because do_settings_fields()
     * wraps a row's `<th>` text in `<label for>` only when that arg is present.
     * Without it every control on the screen has a visible heading assistive
     * technology cannot associate with its input — a WCAG 1.3.1/4.1.2 failure
     * (axe: `label`, plus `select-name` for selects, which have no other naming
     * source). A consumer passing its own `label_for` keeps it, and an explicit
     * empty string opts out, since WordPress tests the arg with `! empty()`.
     *
     * @return array
     */
    private function settings_field_args(): array
    {
        $args = $this->args;

        if (!isset($args['label_for']) && $this->renders_labelable_control()) {
            $args['label_for'] = $this->slug;
        }

        return $args;
    }

    /**
     * Get a defined option.
     *
     * @param string $setting The name of the setting. Expected not to be SQL-escaped.
     * @param mixed $default_value The default value for the setting if no value exists.
     * @param bool $decrypt Whether to decrypt the value before returning (for encrypted settings).
     * @return mixed The option value, or default_value if not found.
     */
    public static function get(
        $setting,
        $default_value = \false,
        $decrypt = \false,
    ): mixed {
        $setting = (string) $setting;
        if (empty(self::$text_domain)) {
            self::warn_text_domain_unset('WP_Setting::get');
        }
        $normalized_domain = self::normalize_text_domain(self::$text_domain);
        if (
            self::$text_domain &&
            \false === strpos($setting, self::$text_domain) &&
            \false === strpos($setting, $normalized_domain)
        ) {
            $setting = $normalized_domain . '_' . $setting;
        }
        if ($decrypt && self::$text_domain) {
            // A front-end read can be the first request after the legacy constants are removed.
            WP_Settings_Key_Migration::apply_staged_for((string) self::$text_domain);
        }
        $value = \get_option($setting, $default_value);
        if ($decrypt) {
            return self::decrypt($value);
        }
        return $value;
    }

    /**
     * Set an option to a defined value.
     *
     * @param string    $setting  The name of the setting. Expected not to be SQL-escaped.
     * @param mixed     $value    Option value. Must be serializable if non-scalar. Expected to not be SQL-escaped.
     * @param bool      $encrypt  Whether to encrypt the value before saving (for sensitive settings).
     * @param bool|null $autoload Whether to autoload the option on every WordPress page load. Null preserves the existing value (WP 6.4+).
     * @return bool True if the value was updated, false otherwise.
     */
    public static function set($setting, $value, $encrypt = \false, $autoload = \null): bool
    {
        $setting = (string) $setting;
        if (empty(self::$text_domain)) {
            self::warn_text_domain_unset('WP_Setting::set');
        }
        if ($encrypt) {
            $value = self::encrypt($value);
        }
        $normalized_domain = self::normalize_text_domain(self::$text_domain);
        if (
            self::$text_domain &&
            \false === strpos($setting, self::$text_domain) &&
            \false === strpos($setting, $normalized_domain)
        ) {
            $setting = $normalized_domain . '_' . $setting;
        }
        // Normalize any hyphenated text domain prefix to underscores
        if (self::$text_domain !== $normalized_domain) {
            $setting = str_replace(self::$text_domain . '_', $normalized_domain . '_', $setting);
        }
        return \update_option($setting, $value, $autoload);
    }

    /**
     * Delete an option.
     *
     * @param string $setting The name of the setting. Expected not to be SQL-escaped.
     * @return bool True if the option was deleted, false otherwise.
     */
    public static function delete($setting): bool
    {
        $setting = (string) $setting;
        $normalized_domain = self::normalize_text_domain(self::$text_domain);
        if (
            self::$text_domain &&
            \false === strpos($setting, self::$text_domain) &&
            \false === strpos($setting, $normalized_domain)
        ) {
            $setting = $normalized_domain . '_' . $setting;
        }
        if (self::$text_domain !== $normalized_domain) {
            $setting = str_replace(self::$text_domain . '_', $normalized_domain . '_', $setting);
        }
        return \delete_option($setting);
    }

    /**
     * The URL of the attachment a `media` setting holds.
     *
     * The stored value is an attachment id; this is the read a consumer wants.
     *
     * @param string       $setting The name of the setting.
     * @param string|int[] $size    Registered image size, or [width, height]. Ignored for non-images.
     * @return string The URL, or '' when nothing is chosen or the attachment is gone.
     */
    public static function get_attachment_url($setting, $size = 'full'): string
    {
        $value = self::get($setting, '');
        $attachment_id = is_scalar($value)
            ? filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)))
            : false;

        if (false === $attachment_id || 'attachment' !== \get_post_type($attachment_id)) {
            return '';
        }

        $url = \wp_attachment_is_image($attachment_id)
            ? \wp_get_attachment_image_url($attachment_id, $size)
            : \wp_get_attachment_url($attachment_id);

        return is_string($url) ? $url : '';
    }

    /**
     * Migrate options that were stored under the un-normalized prefix (with hyphens) to the
     * normalized prefix (with underscores). Call this from a plugin's upgrade routine after
     * updating to a version that normalizes the text_domain prefix in the constructor.
     *
     * This is a no-op when the text_domain contains no hyphens.
     *
     * @return void
     */
    public static function migrate_option_prefix(): void
    {
        $old_prefix = self::$text_domain . '_';
        $new_prefix = self::normalize_text_domain(self::$text_domain) . '_';
        if ($old_prefix === $new_prefix) {
            return; // text_domain has no hyphens — no-op
        }
        global $wpdb;
        $like = $wpdb->esc_like($old_prefix) . '%';
        $rows = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $like
            )
        );
        foreach ($rows as $old) {
            $new = $new_prefix . substr($old, strlen($old_prefix));
            if (false === get_option($new, false)) {
                update_option($new, get_option($old));
            }
            delete_option($old);
        }
    }

    /**
     * Save the setting value from POST data.
     *
     * @return void
     */
    public function save(): void
    {
        if ($this->is_disabled()) {
            return;
        }

        // The nonce is checked before WP_Settings::save_tab_settings() calls this; each type sanitizes below.
        $value = isset($_POST[$this->slug]) ? \wp_unslash($_POST[$this->slug]) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        switch ($this->type) {
            case 'checkbox':
                // Store strings, not booleans: update_option() with boolean false
                // can leave no usable row, and add_setting()'s add_option() call
                // then re-seeds the default on the next page load — an unchecked
                // box would silently turn itself back on.
                self::set($this->slug, $value == 'on' ? '1' : '0');
                break;

            case 'password':
                // Only save password if a value was provided (don't overwrite with empty)
                if (!empty($value)) {
                    self::set($this->slug, $value, \true);
                }
                break;

            case 'repeater':
                // Skip saving if the field was not submitted (prevents accidental data wipe).
                if ($value === null) {
                    break;
                }
                if ($this->sanitize_callback && is_callable($this->sanitize_callback)) {
                    $value = call_user_func($this->sanitize_callback, $value);
                }
                self::set($this->slug, $value);
                break;

            case 'status':
            case 'email_preview':
                break;

            case 'advanced':
            case 'fieldset':
                // Save all child settings
                if (!empty($this->children)) {
                    foreach ($this->children as $child) {
                        $child->save();
                    }
                }
                break;

            default:
                // Apply sanitize_callback if defined
                if ($this->sanitize_callback && is_callable($this->sanitize_callback)) {
                    $value = call_user_func($this->sanitize_callback, $value);
                }
                self::set($this->slug, $value);
                break;
        }
    }

    /**
     * The stored value as the field should render it.
     *
     * An encrypted field that will not decrypt renders empty with a notice: the
     * ciphertext is not a value the admin can edit, and the usual cause is a
     * rotated key, not a bad password on the far end.
     *
     * @return mixed
     */
    protected function current_value(): mixed
    {
        $value = self::get($this->slug, $this->default_value);

        if (!$this->encrypted || empty($value) || $value === $this->default_value) {
            return $value;
        }

        try {
            $this->decrypt_failure = null;
            return self::try_decrypt($value);
        } catch (\RuntimeException $e) {
            $this->decrypt_failure = self::decrypt_failure_message($value);
            return '';
        }
    }

    /**
     * Create an input using a defined type.
     *
     * @return void
     */
    public function init_type(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }
    /**
     * Create a textarea.
     *
     * @return void
     */
    public function init_textarea(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }

    /**
     * Create a richtext (wp_editor) field.
     *
     * @return void
     */
    public function init_richtext(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }

    /**
     * Create a checkbox input.
     *
     * @return void
     */
    public function init_checkbox(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }

    /**
     * Create a select input.
     *
     * @return void
     */
    public function init_select(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }

    /**
     * Create a radio input. If there are more than one option, it will create a field set.
     *
     * @return void
     */
    public function init_radio(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }

    /**
     * Create a hidden input field.
     *
     * @return void
     */
    public function init_hidden(): void
    {
        $value = $this->current_value();
        $this->render_bound($value);
    }

    /**
     * Create a status row showing the field's `value`.
     *
     * @return void
     */
    public function init_status(): void
    {
        $value = $this->args['value'] ?? '';
        $this->render_unbound(is_callable($value) ? call_user_func($value) : $value, $this->slug, $this->slug);
    }

    /**
     * Show the field's `email` as it will be sent, repainting as the fields `watch` names change.
     *
     * `watch` names fields as their constructors do, without the prefix, so it is
     * resolved here to the ids those fields render. A callable `email` is called
     * here, because the page saves and renders in one request: an email built
     * from the options at construction would show the values from before the save.
     *
     * @return void
     */
    public function init_email_preview(): void
    {
        $email = $this->args['email'] ?? null;
        if (is_callable($email)) {
            $email = call_user_func($email);
        }
        if (!$email instanceof WP_Settings_Email) {
            return;
        }

        $prefix = substr($this->slug, 0, strlen($this->slug) - strlen((string) $this->name));
        $watch  = array_map(
            static fn($name): string => $prefix . $name,
            array_filter(array_map('strval', (array) ($this->args['watch'] ?? array())))
        );

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- preview_markup() escapes each part; kses would strip the frame and its data.
        echo $email->preview_markup(array('watch' => $watch, 'title' => sprintf('Preview: %s', $this->title)));

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * Render the field's own option-backed control, inside a disabled fieldset
     * when the field is disabled.
     *
     * @param mixed         $value  The stored value.
     * @param callable|null $render Renders the control; defaults to render_unbound().
     * @return void
     */
    private function render_bound($value, ?callable $render = null): void
    {
        $render ??= fn() => $this->render_unbound($value, $this->slug, $this->slug);

        if (!$this->is_disabled()) {
            $render();
            return;
        }

        // One disabled fieldset disables every control a type renders, buttons included.
        echo '<fieldset class="wps-disabled" disabled style="border:0;margin:0;padding:0;min-width:0">';
        $render();
        echo '</fieldset>';
    }

    /**
     * Whether the field is shown disabled and its stored value kept on save.
     *
     * @return bool
     */
    public function is_disabled(): bool
    {
        // A container stores nothing itself; skipping its save would skip its children's.
        return !empty($this->args['disabled']) && !in_array($this->type, array('advanced', 'fieldset'), true);
    }

    /**
     * Render the setting without binding to an option value.
     *
     * @param mixed       $value Optional value override. Null falls back to the default value.
     * @param string|null $name  Optional field name override.
     * @param string|null $id    Optional field id override.
     * @return void
     */
    public function render_unbound($value = null, $name = null, $id = null): void
    {
        $field_name = $name ?? $this->name;
        $field_id   = $id ?? $field_name;
        // Null is "no value here" - an unbound control, or a table row saved
        // before this field existed - so the default seeds it. An empty string
        // is a value the admin chose and renders as-is (#17).
        $value      = $value ?? $this->default_value;

        // Wrap field in container with conditions data if applicable.
        if ($this->has_conditions()) {
            echo '<div class="wps-field-wrapper" data-field="' . \esc_attr($field_name) . '" data-conditions="' . \esc_attr($this->get_conditions_json()) . '">';
        }

        $this->actions_rendered = false;
        $this->render_with_value($field_name, $field_id, $value);
        if (!$this->actions_rendered) {
            $this->render_actions($field_id);
        }

        if ($this->has_conditions()) {
            echo '</div>';
        }
    }

    /**
     * Sanitize a value using the setting's sanitize callback (if any).
     *
     * @param mixed $value Raw value.
     * @return mixed
     */
    public function sanitize_value($value): mixed
    {
        // Custom sanitize callback takes precedence.
        if ($this->sanitize_callback && is_callable($this->sanitize_callback)) {
            return call_user_func($this->sanitize_callback, $value);
        }

        // Default sanitization for field_map type.
        if ($this->type === 'field_map') {
            // Decode JSON string to array.
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            }

            // Ensure we have an array.
            if (!is_array($value)) {
                return array();
            }

            // Sanitize each mapping - only include if BOTH key and value are filled.
            $sanitized = array();
            foreach ($value as $mapping) {
                if (is_array($mapping) && isset($mapping['key']) && isset($mapping['value'])) {
                    $key = \sanitize_text_field($mapping['key']);
                    $val = \sanitize_textarea_field($mapping['value']);

                    // Only include mapping if both destination and source are non-empty.
                    if (!empty($key) && !empty($val)) {
                        $sanitized[] = array(
                            'key'   => $key,
                            'value' => $val,
                        );
                    }
                }
            }

            return $sanitized;
        }

        // Default sanitization for repeater type.
        if ($this->type === 'repeater') {
            return $this->sanitize_repeater($value);
        }

        return $value;
    }

    /**
     * Check if this field has conditional visibility rules.
     *
     * @return bool
     */
    public function has_conditions(): bool
    {
        return !empty($this->conditions);
    }

    /**
     * Get the conditions as a JSON-encoded string for use in data attributes.
     *
     * @return string JSON-encoded conditions or empty string if none.
     */
    public function get_conditions_json(): string
    {
        if (empty($this->conditions)) {
            return '';
        }
        return \wp_json_encode($this->conditions);
    }

    /**
     * Render a field using the provided value.
     *
     * A saved value renders verbatim. `default_value` reaches a field through
     * the option row `add_setting()` creates, not through a substitution for an
     * empty value here - that one also fired on a value the admin deliberately
     * saved empty, making an empty setting impossible to keep (#17).
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_with_value($name, $id, $value): void
    {
        if (null !== $this->decrypt_failure) {
            echo \wp_kses(sprintf('<p class="description wps-decrypt-failure">%s</p>', $this->decrypt_failure), self::$allowed_html);
        }

        switch ($this->type) {
            case 'textarea':
                $this->render_textarea_value($name, $id, $value);
                break;
            case 'checkbox':
                $this->render_checkbox_value($name, $id, $value);
                break;
            case 'select':
                $this->render_select_value($name, $id, $value);
                break;
            case 'radio':
                $this->render_radio_value($name, $id, $value);
                break;
            case 'sortable':
                $this->render_sortable_value($name, $id, $value);
                break;
            case 'dual_list':
                $this->render_dual_list_value($name, $id, $value);
                break;
            case 'media':
                $this->render_media_value($name, $id, $value);
                break;
            case 'status':
                $this->render_status_value($id, $value);
                break;
            case 'table':
                $this->render_table_value($name, $id, $value);
                break;
            case 'hidden':
                $this->render_hidden_value($name, $id, $value);
                break;
            case 'advanced':
                $this->init_advanced();
                break;
            case 'field_map':
                $this->render_field_map($value, $name, $id);
                break;
            case 'repeater':
                $this->render_repeater($value, $name, $id);
                break;
            case 'richtext':
                $this->render_richtext_value($name, $id, $value);
                break;
            default:
                $this->render_text_value($name, $id, $value);
                break;
        }
    }

    /**
     * The separator that makes a single `text`/`textarea` input hold a list.
     *
     * Opt-in and null by default, so a field without it stays a plain string
     * end to end. Only these two types honour it: they are the ones whose
     * default sanitizer is a bare string cast, which is what turns a list
     * stored in them into `''`.
     *
     * @return string|null
     */
    private function list_delimiter(): ?string
    {
        if (!in_array($this->type, array('text', 'textarea'), true)) {
            return null;
        }

        $delimiter = $this->args['delimiter'] ?? null;

        return (is_string($delimiter) && '' !== $delimiter) ? $delimiter : null;
    }

    /**
     * Join a stored list back into the string the input displays.
     *
     * Joins on the delimiter plus a space — `a, b` rather than `a,b` — because
     * that is what an admin types, and the sanitizer trims each part back off,
     * so the array still round-trips. A delimiter that is already whitespace
     * (`"\n"`, one item per line) joins verbatim.
     *
     * @param array  $value     Stored list.
     * @param string $delimiter Configured delimiter.
     * @return string
     */
    private function join_list(array $value, string $delimiter): string
    {
        $separator = '' === trim($delimiter) ? $delimiter : rtrim($delimiter) . ' ';

        return implode($separator, array_filter($value, 'is_scalar'));
    }

    /**
     * Split a delimited string into the list a `delimiter` field stores.
     *
     * Accepts the array back as well as the string, because `save()` sanitizes
     * before `set()` and `register_setting()` sanitizes again inside it — a
     * pass that only understood the string would throw the value away on the
     * second run.
     *
     * @param mixed $value Raw submitted string, or an already-split list.
     * @return list<string>
     */
    public function sanitize_delimited_list($value): array
    {
        $delimiter = $this->list_delimiter();

        if (null === $delimiter) {
            return array();
        }

        $parts = is_array($value) ? $value : explode($delimiter, (string) $value);

        $sanitized = array();
        foreach ($parts as $part) {
            if (!is_scalar($part)) {
                continue;
            }
            $part = \sanitize_text_field(trim((string) $part));
            if ('' !== $part) {
                $sanitized[] = $part;
            }
        }

        return $sanitized;
    }

    /**
     * Render a text-like input field (text, email, url, number, password).
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_text_value($name, $id, $value): void
    {
        $delimiter = $this->list_delimiter();
        if (null !== $delimiter && is_array($value)) {
            $value = $this->join_list($value, $delimiter);
        }

        $has_existing_value = !is_array($value) && !empty($value);

        // An array is a type error, not a value the admin saved, so the default
        // still renders here - unlike an empty string, which is a choice (#17).
        if (is_array($value)) {
            $value = $this->default_value;
        }
        $value = $value ?? '';

        // For password fields, don't pre-fill the value for security reasons
        if ('password' === $this->type) {
            $placeholder = $has_existing_value ? 'placeholder="Value saved. Not displayed for security."' : '';
            $value = '';
        } else {
            $placeholder = '';
        }

        $atts = '';
        if ($this->width) {
            $atts .= ' style="width:' . $this->width . ';"';
        }
        if ($this->required && !$has_existing_value) {
            $atts .= ' required';
        }
        if ($placeholder) {
            $atts .= ' ' . $placeholder;
        }
        $atts .= $this->get_passthrough_input_attributes();
        // Pressing Enter in a single-line input submits the containing form.
        $atts .= $this->get_enter_submit_attribute();

        // An explicit `list` names a datalist the consumer renders, so it wins.
        $datalist = '';
        if ('color' === $this->type && isset($this->args['palette']) && empty($this->args['list'])) {
            $datalist = self::color_palette_datalist($id . '-palette', $this->args['palette']);
            if ('' !== $datalist) {
                $atts .= sprintf(' list="%s"', \esc_attr($id . '-palette'));
            }
        }

        echo \wp_kses(sprintf('<input type="%s" name="%s" id="%s" value="%s"%s>', $this->type, $name, $id, $value, $atts), self::$allowed_html);
        echo \wp_kses($datalist, self::$allowed_html);
        if ('password' === $this->type) {
            echo \wp_kses('<button type="button" class="button wp-hide-pw hide-if-no-js" data-toggle="0" aria-label="Show password"><span class="text">Show</span></button>', self::$allowed_html);
        }
        if ('below' !== ($this->args['actions_position'] ?? 'inline')) {
            $this->render_actions($id, true);
        }
        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
        if (!empty($this->args['merge_tags']) || (!empty($this->args['reset_button']) && $this->default_value !== null)) {
            echo '<div style="margin-top:6px;">';
            if (!empty($this->args['merge_tags'])) {
                $this->render_merge_tag_dropdown($id, false);
            }
            if (!empty($this->args['reset_button']) && $this->default_value !== null) {
                $this->render_reset_button($id, false);
            }
            echo '</div>';
        }
    }

    /**
     * Render a textarea field.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_textarea_value($name, $id, $value): void
    {
        $delimiter = $this->list_delimiter();
        if (null !== $delimiter && is_array($value)) {
            $value = $this->join_list($value, $delimiter);
        }

        $value = $value ?? '';

        $atts = '';
        if ($this->width) {
            $atts .= ' style="width:' . $this->width . ';"';
        }
        if ($this->required) {
            $atts .= ' required';
        }
        if (isset($this->args['rows'])) {
            $atts .= ' rows="' . (int) $this->args['rows'] . '"';
        }
        if (isset($this->args['class'])) {
            $atts .= ' class="' . esc_attr($this->args['class']) . '"';
        }
        if (isset($this->args['placeholder'])) {
            $atts .= ' placeholder="' . esc_attr($this->args['placeholder']) . '"';
        }
        $atts .= $this->get_passthrough_boolean_attributes();

        echo \wp_kses(sprintf('<textarea name="%s" id="%s"%s>%s</textarea>', $name, $id, $atts, $value), self::$allowed_html);
        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
        if (!empty($this->args['merge_tags']) || (!empty($this->args['reset_button']) && $this->default_value !== null)) {
            echo '<div style="margin-top:6px;">';
            if (!empty($this->args['merge_tags'])) {
                $this->render_merge_tag_dropdown($id, false);
            }
            if (!empty($this->args['reset_button']) && $this->default_value !== null) {
                $this->render_reset_button($id, false);
            }
            echo '</div>';
        }
    }

    /**
     * Render a richtext (wp_editor) field.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_richtext_value($name, $id, $value): void
    {
        $value = $value ?? '';
        $settings = [
            'textarea_name' => $name,
            'media_buttons' => false,
            'tinymce'       => [
                'wp_autoresize_on'    => true,
                'add_unload_trigger'  => false,
            ],
        ];
        if ($this->width) {
            $settings['editor_css'] = '<style>#wp-' . $id . '-editor-container{width:' . $this->width . ';}</style>';
        }
        \wp_editor(\wp_kses_post($value), $id, $settings);
        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
        if (!empty($this->args['merge_tags']) || (!empty($this->args['reset_button']) && $this->default_value !== null)) {
            echo '<div style="margin-top:6px;">';
            if (!empty($this->args['merge_tags'])) {
                $this->render_merge_tag_dropdown($id, true);
            }
            if (!empty($this->args['reset_button']) && $this->default_value !== null) {
                $this->render_reset_button($id, true);
            }
            echo '</div>';
        }
    }

    /**
     * Render an "Insert Merge Tag" dropdown button scoped to a single field.
     *
     * @param string $field_id    The HTML id of the target input/textarea.
     * @param bool   $is_richtext Whether the target is a TinyMCE (wp_editor) field.
     * @return void
     */
    private function render_merge_tag_dropdown(string $field_id, bool $is_richtext): void
    {
        $tags      = $this->args['merge_tags'];
        $toggle_id = 'wps-mtd-toggle-' . $field_id;
        $list_id   = 'wps-mtd-list-' . $field_id;

        printf(
            '<div style="position:relative;display:inline-block;"><button type="button" id="%s" class="button" aria-haspopup="true" aria-expanded="false" aria-controls="%s">%s &#9660;</button>',
            esc_attr($toggle_id),
            esc_attr($list_id),
            esc_html__('Insert Merge Tag', self::$text_domain)
        );
        printf(
            '<ul id="%s" role="menu" style="display:none;position:absolute;z-index:999;background:#fff;border:1px solid #c3c4c7;box-shadow:0 2px 6px rgba(0,0,0,.15);margin:2px 0 0;padding:4px 0;list-style:none;min-width:260px;">',
            esc_attr($list_id)
        );
        foreach ($tags as $tag => $label) {
            printf(
                '<li role="menuitem"><button type="button" class="wps-merge-tag" data-tag="%s" style="display:block;width:100%%;text-align:left;background:none;border:none;padding:6px 12px;cursor:pointer;font-size:13px;line-height:1.4;"><code style="font-size:12px;">%s</code> &mdash; %s</button></li>',
                esc_attr($tag),
                esc_html($tag),
                esc_html($label)
            );
        }
        echo '</ul></div>';
        ?>
        <script>
        (function() {
            var toggleId   = <?php echo wp_json_encode($toggle_id); ?>;
            var listId     = <?php echo wp_json_encode($list_id); ?>;
            var fieldId    = <?php echo wp_json_encode($field_id); ?>;
            var isRichtext = <?php echo $is_richtext ? 'true' : 'false'; ?>;

            document.addEventListener('DOMContentLoaded', function() {
                var toggle = document.getElementById(toggleId);
                var list   = document.getElementById(listId);
                if (!toggle || !list) return;

                toggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    var open = list.style.display !== 'none';
                    list.style.display = open ? 'none' : 'block';
                    toggle.setAttribute('aria-expanded', String(!open));
                });

                document.addEventListener('click', function() {
                    list.style.display = 'none';
                    toggle.setAttribute('aria-expanded', 'false');
                });

                list.addEventListener('click', function(e) { e.stopPropagation(); });

                list.querySelectorAll('.wps-merge-tag').forEach(function(btn) {
                    btn.addEventListener('mouseenter', function() { this.style.background = '#f0f0f1'; });
                    btn.addEventListener('mouseleave', function() { this.style.background = 'none'; });
                    btn.addEventListener('click', function() {
                        var tag = this.dataset.tag;

                        if (isRichtext && typeof tinymce !== 'undefined') {
                            var editor = tinymce.get(fieldId);
                            if (editor && !editor.isHidden()) {
                                editor.insertContent(tag);
                                list.style.display = 'none';
                                toggle.setAttribute('aria-expanded', 'false');
                                return;
                            }
                        }

                        var textarea = document.getElementById(fieldId);
                        if (!textarea) return;
                        var start = textarea.selectionStart;
                        var end   = textarea.selectionEnd;
                        textarea.value = textarea.value.slice(0, start) + tag + textarea.value.slice(end);
                        textarea.selectionStart = textarea.selectionEnd = start + tag.length;
                        textarea.focus();
                        textarea.dispatchEvent(new Event('input'));
                        list.style.display = 'none';
                        toggle.setAttribute('aria-expanded', 'false');
                    });
                });
            });
        })();
        </script>
        <?php
    }

    /**
     * Render a "Reset to Default" button scoped to a single field.
     *
     * @param string $field_id    The HTML id of the target input/textarea.
     * @param bool   $is_richtext Whether the target is a TinyMCE (wp_editor) field.
     * @return void
     */
    private function render_reset_button(string $field_id, bool $is_richtext): void
    {
        $btn_id = 'wps-rb-' . $field_id;
        // A delimited field's default is a list. Handing it to the script as one
        // would set the input to Array.toString() — comma-joined whatever the
        // delimiter is — so it is joined here the same way the field renders it.
        $delimiter     = $this->list_delimiter();
        $default_value = (null !== $delimiter && is_array($this->default_value))
            ? $this->join_list($this->default_value, $delimiter)
            : $this->default_value;
        printf(
            '<button type="button" id="%s" class="button" style="margin-left:6px;">%s</button>',
            esc_attr($btn_id),
            esc_html__('Reset to Default', self::$text_domain)
        );
        ?>
        <script>
        (function() {
            var btnId        = <?php echo wp_json_encode($btn_id); ?>;
            var fieldId      = <?php echo wp_json_encode($field_id); ?>;
            var isRichtext   = <?php echo $is_richtext ? 'true' : 'false'; ?>;
            var defaultValue = <?php echo wp_json_encode($default_value ?? ''); ?>;

            document.addEventListener('DOMContentLoaded', function() {
                var btn = document.getElementById(btnId);
                if (!btn) return;

                btn.addEventListener('click', function() {
                    if (isRichtext && typeof tinymce !== 'undefined') {
                        var editor = tinymce.get(fieldId);
                        if (editor && !editor.isHidden()) {
                            editor.setContent(defaultValue);
                            return;
                        }
                    }
                    var textarea = document.getElementById(fieldId);
                    if (textarea) {
                        textarea.value = defaultValue;
                        textarea.dispatchEvent(new Event('input'));
                    }
                });
            });
        })();
        </script>
        <?php
    }

    /**
     * Render a checkbox field.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_checkbox_value($name, $id, $value): void
    {
        $checked = !empty($value) && $value !== '0' && $value !== 0 && $value !== false;
        $atts = ' ' . \checked($checked, true, false);
        if ($this->required) {
            $atts .= ' required';
        }
        // Hidden field ensures unchecked boxes send a value (0)
        echo \wp_kses(sprintf('<input type="hidden" name="%s" value="0">', $name), self::$allowed_html);
        echo \wp_kses(sprintf('<input id="%s" type="checkbox" name="%s" value="on"%s>', $id, $name, $atts), self::$allowed_html);
        if ($this->description) {
            echo \wp_kses(sprintf('<label for="%s" class="description" style="vertical-align:middle;margin-left:1em;">%s</label>', $id, $this->description), self::$allowed_html);
        }
    }

    /**
     * Render a select dropdown field.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_select_value($name, $id, $value): void
    {
        $options = $this->resolve_options();
        ob_start();
        echo sprintf('<select name="%s" id="%s">', \esc_attr($name), \esc_attr($id));
        foreach ($options as $option => $label) {
            printf(
                '<option value="%s" %s%s>%s</option>',
                \esc_attr($option),
                \selected($value, $option, false),
                $this->required ? ' required' : '',
                \esc_html($label)
            );
        }
        echo '</select>';
        $html = ob_get_clean();
        echo \wp_kses($html, self::$allowed_html);
        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * Render a radio button group.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_radio_value($name, $id, $value): void
    {
        $options = $this->resolve_options();
        $option_count = count($options);

        ob_start();

        if ($option_count > 1) {
            echo '<fieldset>';
        }

        foreach ($options as $option => $label) {
            printf(
                '<label><input type="radio" name="%s" value="%s" %s%s>%s</label><br>',
                \esc_attr($name),
                \esc_attr($option),
                \checked($value, $option, false),
                $this->required ? ' required' : '',
                \esc_html($label)
            );
        }

        if ($option_count > 1) {
            echo '</fieldset>';
        }

        $html = ob_get_clean();
        echo \wp_kses($html, self::$allowed_html);

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * Render a hidden input field.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_hidden_value($name, $id, $value): void
    {
        // An array is a type error, not a value the admin saved, so the default
        // still renders here - unlike an empty string, which is a choice (#17).
        if (is_array($value)) {
            $value = $this->default_value;
        }
        $value = $value ?? '';

        // Output hidden field with no visible markup
        echo \wp_kses(sprintf('<input type="hidden" name="%s" id="%s" value="%s">', $name, $id, \esc_attr($value)), self::$allowed_html);
    }

    /**
     * Render a sortable list field.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_sortable_value($name, $id, $value): void
    {
        $options = $this->resolve_options();
        if (empty($options)) {
            return;
        }

        if (!is_array($value)) {
            $value = array();
        }

        $ordered_keys = $this->normalize_sortable_value($value, $options);
        $count = count($ordered_keys);

        echo \wp_kses(
            sprintf('<ul class="wps-sortable-list" data-field="%s">', \esc_attr($id)),
            self::$allowed_html
        );

        // Get item metadata (badges, classes, etc.).
        $item_meta = $this->args['item_meta'] ?? array();

        foreach ($ordered_keys as $index => $key) {
            $label = $options[$key] ?? $key;
            $order_id = $id . '_order_' . $index;
            $label_text = \sprintf('%s %s', $this->title, $label);

            // Build item classes.
            $item_classes = array('wps-sortable-item');
            if (isset($item_meta[$key]['class'])) {
                $item_classes[] = \esc_attr($item_meta[$key]['class']);
            }
            $item_class_attr = implode(' ', $item_classes);

            echo \wp_kses(
                sprintf('<li class="%s" data-key="%s">', $item_class_attr, \esc_attr($key)),
                self::$allowed_html
            );
            echo \wp_kses('<span class="wps-sortable-handle dashicons dashicons-menu" aria-hidden="true"></span>', self::$allowed_html);
            echo \wp_kses(sprintf('<span class="wps-sortable-label">%s</span>', \esc_html($label)), self::$allowed_html);

            // Render badge if provided.
            if (isset($item_meta[$key]['badge'])) {
                $badge_class = 'wps-sortable-badge';
                if (isset($item_meta[$key]['badge_class'])) {
                    $badge_class .= ' ' . \esc_attr($item_meta[$key]['badge_class']);
                }
                echo \wp_kses(
                    sprintf('<span class="%s">%s</span>', $badge_class, \esc_html($item_meta[$key]['badge'])),
                    self::$allowed_html
                );
            }

            echo \wp_kses(
                sprintf('<label class="screen-reader-text" for="%s">%s</label>', \esc_attr($order_id), \esc_html($label_text)),
                self::$allowed_html
            );
            echo \wp_kses(
                sprintf(
                    '<input type="number" class="wps-sortable-order" id="%s" min="1" max="%s" value="%s" inputmode="numeric">',
                    \esc_attr($order_id),
                    \esc_attr($count),
                    \esc_attr($index + 1)
                ),
                self::$allowed_html
            );
            echo \wp_kses(
                sprintf('<input type="hidden" name="%s[]" value="%s">', \esc_attr($name), \esc_attr($key)),
                self::$allowed_html
            );
            echo '</li>';
        }

        echo '</ul>';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * Render a table field (embeds a WP_Settings_Table).
     *
     * @param string $name  Field name (unused for tables).
     * @param string $id    Field id (unused for tables).
     * @param mixed  $value Field value (unused for tables).
     * @return void
     */
    protected function render_table_value($name, $id, $value): void
    {
        // Get the table instance from args.
        $table = $this->args['table'] ?? null;

        if (!$table || !($table instanceof \BGoewert\WP_Settings\WP_Settings_Table)) {
            echo \wp_kses('<p class="description" style="color: red;">Error: Invalid table configuration.</p>', self::$allowed_html);
            return;
        }

        // Extract text_domain and tab from the current context if available.
        // These are typically set by the parent WP_Settings class during rendering.
        $text_domain = static::$text_domain ?? '';
        $tab = $this->page ?? '';

        // Strip prefix from tab if it exists (e.g., 'prefix_tab' -> 'tab').
        if ($text_domain && strpos($tab, $text_domain . '_') === 0) {
            $tab = substr($tab, strlen($text_domain) + 1);
        }

        // Render description before table if provided.
        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }

        // Render the table.
        $table->render($text_domain, $tab);
    }

    /**
     * Resolve the options for select, radio, or sortable fields.
     *
     * @return array Array of options.
     */
    protected function resolve_options(): array
    {
        $options = $this->args['options'] ?? $this->options ?? array();

        if (is_callable($options)) {
            $options = call_user_func($options);
        }

        return is_array($options) ? $options : array();
    }

    /**
     * Normalize a sortable field value, merging missing option keys in order.
     *
     * @param mixed $value   Current field value.
     * @param array $options Allowed option keys.
     * @return array Normalized sorted array of option keys.
     */
    protected function normalize_sortable_value($value, $options): array
    {
        $ordered = array();
        $option_keys = array_map('strval', array_keys($options));

        if (is_array($value)) {
            foreach ($value as $item) {
                if (!is_scalar($item)) {
                    continue;
                }
                $item = (string) $item;
                if (in_array($item, $option_keys, true) && !in_array($item, $ordered, true)) {
                    $ordered[] = $item;
                }
            }
        }

        foreach ($option_keys as $key) {
            if (!in_array($key, $ordered, true)) {
                $ordered[] = $key;
            }
        }

        return $ordered;
    }

    /**
     * Reduce a submitted dual_list value to the chosen keys, in the chosen order.
     *
     * Order is the point of the field, so the submitted order wins over the
     * option order — the opposite of normalize_sortable_value(), which merges
     * every option back in because a sortable's membership is fixed. Here an
     * option left out is simply off.
     *
     * @param mixed $value Raw submitted value, or an already-reduced list.
     * @return list<string>
     */
    public function sanitize_dual_list($value): array
    {
        if (!is_array($value)) {
            return array();
        }

        $options = $this->resolve_options();
        $allowed_keys = array_map('strval', array_keys($options));

        $chosen = array();
        foreach ($value as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $item = \sanitize_text_field((string) $item);
            if ('' === $item || in_array($item, $chosen, true)) {
                continue;
            }
            // An empty option list means the options could not be resolved at
            // save time (a callable that needs a later hook, say). Filtering
            // against nothing would wipe a valid selection, so it is skipped.
            if (!empty($allowed_keys) && !in_array($item, $allowed_keys, true)) {
                continue;
            }
            $chosen[] = $item;
        }

        return $chosen;
    }

    /**
     * Render a dual listbox: Available on the left, chosen on the right.
     *
     * The lists are the interface, not the storage: the chosen list — not a
     * selection within it — is the value, so it is mirrored into hidden inputs
     * that the script rewrites on every change. One of those inputs is an empty
     * sentinel: it keeps the field present in $_POST when nothing is chosen, so
     * "display nothing" saves as an empty list instead of silently keeping the
     * old one.
     *
     * Each side is a `ul[role=listbox]` rather than a `select[multiple]` because
     * an `<option>` cannot be dragged — Firefox and Safari fire no drag events
     * on one — and dragging is how people order a list whose order is the data
     * (#23). Selection, roving focus and the keyboard therefore belong to the
     * script; what it implements is the WAI-ARIA listbox pattern.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_dual_list_value($name, $id, $value): void
    {
        $options = $this->resolve_options();
        if (empty($options)) {
            return;
        }

        $chosen = $this->sanitize_dual_list(is_array($value) ? $value : array());
        $available = array_values(array_diff(array_map('strval', array_keys($options)), $chosen));

        $available_label = $this->args['available_label'] ?? 'Available';
        $chosen_label    = $this->args['chosen_label'] ?? 'Chosen';
        $size            = max(4, (int) ($this->args['size'] ?? 8));

        // Item ids come from the option's position, not its key: two fields on
        // one page would otherwise share ids, and a key is arbitrary consumer
        // text that aria-activedescendant has to point at.
        $item_ids = array();
        foreach (array_map('strval', array_keys($options)) as $index => $key) {
            $item_ids[$key] = $id . '_opt_' . $index;
        }

        echo \wp_kses(
            sprintf(
                '<div class="wps-dual-list" data-field="%s" data-name="%s">',
                \esc_attr($id),
                \esc_attr($name)
            ),
            self::$allowed_html
        );

        $this->render_dual_list_side($id, 'available', $available_label, $available, $options, $item_ids, $size);

        echo '<div class="wps-dual-list-controls">';
        foreach (self::DUAL_LIST_CONTROLS as $move => $control) {
            list($icon, $label) = $control;
            echo \wp_kses(
                sprintf(
                    '<button type="button" class="button wps-dual-list-move" data-move="%s">' .
                    '<span class="dashicons %s" aria-hidden="true"></span>' .
                    '<span class="screen-reader-text">%s</span></button>',
                    \esc_attr($move),
                    \esc_attr($icon),
                    \esc_html(sprintf($label, $this->title))
                ),
                self::$allowed_html
            );
        }
        echo '</div>';

        $this->render_dual_list_side($id, 'chosen', $chosen_label, $chosen, $options, $item_ids, $size);

        echo '<div class="wps-dual-list-inputs" data-role="inputs">';
        echo \wp_kses(
            sprintf('<input type="hidden" name="%s[]" value="">', \esc_attr($name)),
            self::$allowed_html
        );
        foreach ($chosen as $key) {
            echo \wp_kses(
                sprintf('<input type="hidden" name="%s[]" value="%s">', \esc_attr($name), \esc_attr($key)),
                self::$allowed_html
            );
        }
        echo '</div>';

        // A listbox offers no affordance of its own, so the two ways to work it
        // are stated once for anyone who cannot see the arrows.
        echo \wp_kses(
            sprintf(
                '<p class="screen-reader-text" id="%s">%s</p>',
                \esc_attr($id . '_help'),
                \esc_html(
                    'Drag an item, or select it and use the arrow buttons. ' .
                    'Space toggles selection, up and down arrows move through the list, ' .
                    'and Enter moves the selection to the other list.'
                )
            ),
            self::$allowed_html
        );

        echo '</div>';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * Render one side of a dual listbox.
     *
     * The visible label is a `<span>` the list points at with
     * `aria-labelledby`: a `<ul>` is not labelable, so `<label for>` would name
     * nothing.
     *
     * @param string $id       Field id, which the side's own ids hang off.
     * @param string $role     'available' or 'chosen'.
     * @param string $label    Visible label for the side.
     * @param array  $keys     Option keys on this side, in display order.
     * @param array  $options  All options, key => label.
     * @param array  $item_ids Option key => item id, shared by both sides.
     * @param int    $size     Rows to show.
     * @return void
     */
    private function render_dual_list_side($id, $role, $label, array $keys, array $options, array $item_ids, int $size): void
    {
        $list_id  = $id . '_' . $role;
        $label_id = $list_id . '_label';

        echo '<div class="wps-dual-list-side">';
        echo \wp_kses(
            sprintf(
                '<span class="wps-dual-list-label" id="%s">%s</span>',
                \esc_attr($label_id),
                \esc_html($label)
            ),
            self::$allowed_html
        );
        // The height is the `size` rows a <select size> used to show; a <ul> has
        // no such attribute, so the rows are turned into a height here.
        echo \wp_kses(
            sprintf(
                '<ul class="wps-dual-list-list" id="%s" data-role="%s" role="listbox"' .
                ' aria-multiselectable="true" aria-labelledby="%s" aria-describedby="%s"' .
                ' tabindex="0" style="height:%sem">',
                \esc_attr($list_id),
                \esc_attr($role),
                \esc_attr($label_id),
                \esc_attr($id . '_help'),
                \esc_attr((string) round($size * 1.8, 1))
            ),
            self::$allowed_html
        );
        foreach ($keys as $key) {
            echo \wp_kses(
                sprintf(
                    '<li class="wps-dual-list-item" id="%s" role="option" data-key="%s"' .
                    ' aria-selected="false" draggable="true">%s</li>',
                    \esc_attr($item_ids[$key] ?? $list_id . '_opt'),
                    \esc_attr($key),
                    \esc_html($options[$key] ?? $key)
                ),
                self::$allowed_html
            );
        }
        echo '</ul>';
        echo '</div>';
    }

    /**
     * The MIME types a `media` field accepts, as `wp.media` takes them.
     *
     * An entry without a slash is a family (`image` accepts `image/png`); an
     * empty list accepts any attachment.
     *
     * @return list<string>
     */
    private function media_mime_types(): array
    {
        $types = $this->args['mime_types'] ?? array('image');

        return array_values(array_filter(
            array_map(static fn($type) => strtolower(trim((string) $type)), (array) $types),
            static fn($type) => '' !== $type
        ));
    }

    /**
     * Whether an attachment id still resolves, to a type this field accepts.
     *
     * @param int $attachment_id Attachment post id.
     * @return bool
     */
    private function media_accepts(int $attachment_id): bool
    {
        if ('attachment' !== \get_post_type($attachment_id)) {
            return false;
        }

        $accepted = $this->media_mime_types();
        if (empty($accepted)) {
            return true;
        }

        $mime = strtolower((string) \get_post_mime_type($attachment_id));
        foreach ($accepted as $type) {
            if ($mime === $type || (!str_contains($type, '/') && str_starts_with($mime, $type . '/'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reduce a submitted `media` value to an attachment id this field accepts.
     *
     * A deleted attachment, or one of a type the field does not take, reads as
     * no choice — an id pointing at nothing would render as a broken image.
     *
     * @param mixed $value Raw submitted value.
     * @return int|string The attachment id, or '' for none.
     */
    public function sanitize_media($value): int|string
    {
        $attachment_id = is_scalar($value)
            ? filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)))
            : false;

        if (false === $attachment_id || !$this->media_accepts($attachment_id)) {
            return '';
        }

        return $attachment_id;
    }

    /**
     * The markup previewing an attachment: the image, or the file name.
     *
     * The image's alt text is the attachment's own, falling back to its title,
     * because the field title says what the slot is for, not what fills it.
     *
     * @param int $attachment_id Attachment post id.
     * @return string
     */
    private function media_preview(int $attachment_id): string
    {
        if (\wp_attachment_is_image($attachment_id)) {
            $alt = (string) \get_post_meta($attachment_id, '_wp_attachment_image_alt', true);

            return sprintf(
                '<img class="wps-media-image" src="%s" alt="%s">',
                \esc_url((string) \wp_get_attachment_image_url($attachment_id, $this->args['size'] ?? 'medium')),
                \esc_attr('' !== $alt ? $alt : \get_the_title($attachment_id))
            );
        }

        return sprintf(
            '<span class="wps-media-filename">%s</span>',
            \esc_html(\wp_basename((string) \get_attached_file($attachment_id)))
        );
    }

    /**
     * Render a media library picker storing an attachment id.
     *
     * The id is the value, not the URL, so the setting survives a domain or CDN
     * change. A stored id that no longer resolves renders as no choice, so the
     * next save clears it.
     *
     * @param string $name  Field name.
     * @param string $id    Field id.
     * @param mixed  $value Field value.
     * @return void
     */
    protected function render_media_value($name, $id, $value): void
    {
        $attachment_id = $this->sanitize_media($value);

        echo \wp_kses(
            sprintf(
                '<div class="wps-media" data-field="%s" data-mime-types="%s" data-size="%s" data-frame-title="%s">',
                \esc_attr($id),
                \esc_attr(\wp_json_encode($this->media_mime_types())),
                \esc_attr($this->args['size'] ?? 'medium'),
                \esc_attr(sprintf('Choose %s', $this->title))
            ),
            self::$allowed_html
        );
        echo \wp_kses(
            sprintf(
                '<input type="hidden" class="wps-media-value" name="%s" id="%s" value="%s">',
                \esc_attr($name),
                \esc_attr($id),
                \esc_attr((string) $attachment_id)
            ),
            self::$allowed_html
        );
        echo \wp_kses(
            sprintf(
                '<div class="wps-media-preview">%s</div>',
                '' === $attachment_id ? '' : $this->media_preview($attachment_id)
            ),
            self::$allowed_html
        );
        // The visible word is the start of the accessible name, so speech input
        // can still say "Choose" (WCAG 2.5.3), and the title tells two pickers
        // on one page apart.
        echo \wp_kses(
            sprintf(
                '<button type="button" class="button wps-media-choose hide-if-no-js">Choose' .
                '<span class="screen-reader-text"> %1$s</span></button>' .
                '<button type="button" class="button wps-media-remove hide-if-no-js"%2$s>Remove' .
                '<span class="screen-reader-text"> %1$s</span></button>',
                \esc_html($this->title),
                '' === $attachment_id ? ' hidden' : ''
            ),
            self::$allowed_html
        );
        echo '</div>';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * Render a status reading as text, with its actions beside it.
     *
     * @param string $id    Field id.
     * @param mixed  $value The reading.
     * @return void
     */
    protected function render_status_value($id, $value): void
    {
        echo \wp_kses(
            sprintf('<span class="wps-status" id="%s">%s</span>', \esc_attr($id), is_scalar($value) ? (string) $value : ''),
            self::$allowed_html
        );
        if ('below' !== ($this->args['actions_position'] ?? 'inline')) {
            $this->render_actions($id, true);
        }
        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }
    }

    /**
     * The field's declared admin-post actions, dropping any entry missing a
     * label or a usable hook name.
     *
     * @return list<array{label:string,action:string,capability:string}>
     */
    public function field_actions(): array
    {
        return array_values(array_filter(array_map(array($this, 'normalize_action'), (array) ($this->args['actions'] ?? array()))));
    }

    /**
     * One `actions` entry as an admin-post action, or null if it is not one.
     *
     * @param mixed $action The declared entry.
     * @return array{label:string,action:string,capability:string}|null
     */
    private function normalize_action($action): ?array
    {
        if (!is_array($action) || empty($action['label']) || !is_string($action['action'] ?? null)) {
            return null;
        }
        // The name becomes a hook, a form value and part of an id.
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $action['action'])) {
            return null;
        }

        return array(
            'label'      => (string) $action['label'],
            'action'     => $action['action'],
            'capability' => (string) ($action['capability'] ?? 'manage_options'),
        );
    }

    /**
     * Bracket each action's `admin_post_{action}` handlers with the checks and
     * the redirect, so the consumer's handler only does the work.
     *
     * @return void
     */
    private function register_actions(): void
    {
        foreach ($this->field_actions() as $action) {
            $hook = 'admin_post_' . $action['action'];
            \add_action($hook, fn() => self::authorize_action($action), 0);
            \add_action($hook, array(__CLASS__, 'return_from_action'), PHP_INT_MAX);
        }
    }

    /**
     * Stop an action request that lacks the action's nonce or capability.
     *
     * @param array{action:string,capability:string} $action The declared action.
     * @return void
     */
    public static function authorize_action(array $action): void
    {
        \check_admin_referer($action['action']);

        if (!\current_user_can($action['capability'])) {
            \wp_die('Sorry, you are not allowed to do that.', '', array('response' => 403));
        }
    }

    /**
     * Send the admin back to the page the action was pressed on.
     *
     * Runs last, so a handler that redirects with its own notice wins.
     *
     * @return void
     */
    public static function return_from_action(): void
    {
        \wp_safe_redirect(\wp_get_referer() ?: \admin_url());
        exit;
    }

    /**
     * Render the buttons for the actions the current user may run.
     *
     * @param string $id     Field id, which keeps two fields' forms apart.
     * @param bool   $inline Beside the input rather than in a paragraph below it.
     * @return void
     */
    protected function render_actions($id, bool $inline = false): void
    {
        $this->actions_rendered = true;

        $buttons = '';
        foreach ((array) ($this->args['actions'] ?? array()) as $entry) {
            // A rendered entry prints a control the consumer's own script binds,
            // so it gets no form, nonce or hook.
            if (is_array($entry) && is_callable($entry['render'] ?? null)) {
                if (\current_user_can((string) ($entry['capability'] ?? 'manage_options'))) {
                    $buttons .= (string) call_user_func($entry['render'], $this) . ' ';
                }
                continue;
            }

            $action = $this->normalize_action($entry);
            if (null === $action || !\current_user_can($action['capability'])) {
                continue;
            }

            $form_id = 'wps-action-' . $id . '-' . $action['action'];
            if (empty(self::$pending_action_forms)) {
                \add_action('admin_footer', array(__CLASS__, 'render_action_forms'));
            }
            self::$pending_action_forms[$form_id] = array('action' => $action['action'], 'setting' => $this->slug);

            // The visible word leads the accessible name (WCAG 2.5.3), and the
            // title tells two fields' Generate buttons apart.
            $buttons .= sprintf(
                '<button type="submit" class="button wps-field-action" form="%s">%s<span class="screen-reader-text"> %s</span></button> ',
                \esc_attr($form_id),
                \esc_html($action['label']),
                \esc_html($this->title)
            );
        }

        if ('' !== $buttons) {
            echo \wp_kses(sprintf($inline ? ' <span class="wps-field-actions">%s</span>' : '<p class="wps-field-actions">%s</p>', trim($buttons)), self::$allowed_html);
        }
    }

    /**
     * Emit the forms the rendered action buttons submit.
     *
     * @return void
     */
    public static function render_action_forms(): void
    {
        foreach (self::$pending_action_forms as $form_id => $form) {
            printf(
                '<form id="%s" method="post" action="%s" hidden><input type="hidden" name="action" value="%s"><input type="hidden" name="setting" value="%s">',
                \esc_attr($form_id),
                \esc_url(\admin_url('admin-post.php')),
                \esc_attr($form['action']),
                \esc_attr($form['setting'])
            );
            \wp_nonce_field($form['action']);
            echo '</form>';
        }

        self::$pending_action_forms = array();
    }

    /**
     * Create an advanced collapsible field with child settings.
     *
     * @return void
     */
    public function init_advanced(): void
    {
        // Create collapsible details section
        // Note: We don't render hidden fields for children because the visible inputs
        // inside the details section are the actual form inputs that WordPress will save

        // Check if collapsed parameter is set (defaults to true).
        $collapsed = $this->args['collapsed'] ?? true;

        $details_style = $this->args['style'] ?? 'margin-top: 20px; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;';
        echo '<details style="' . \esc_attr($details_style) . '"' . ($collapsed ? '' : ' open') . '>';
        echo '<summary style="cursor: pointer; font-weight: 600; font-size: 14px;">' . \esc_html($this->title) . ' (click to expand)</summary>';
        echo '<div style="margin-top: 15px; padding-left: 10px;">';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }

        // Render each child by delegating to its own field callback — the exact
        // path a top-level field of that type uses (init_<type> → render_unbound
        // → render_with_value). This supports every field type as a child
        // (checkbox, text, select, repeater, field_map, radio, richtext, and a
        // nested advanced/fieldset), instead of a hardcoded per-type switch. The
        // container supplies the child's title heading; the child renderer
        // supplies the control and its own description.
        foreach ($this->children as $child) {
            echo '<div class="wps-advanced-child" style="margin-bottom: 15px;">';
            if ($child->title) {
                // Bind the heading to the child's control where one carries the id,
                // so the visible title is also the control's accessible name.
                if ($child->renders_labelable_control()) {
                    echo '<p><label for="' . \esc_attr($child->slug) . '"><strong>' . \esc_html($child->title) . '</strong></label></p>';
                } else {
                    echo '<p><strong>' . \esc_html($child->title) . '</strong></p>';
                }
            }
            // Pass $child->args, mirroring WP's field-callback contract
            // (add_settings_field hands $args to the callback). Built-in
            // callbacks ignore it; custom callbacks may require it.
            \call_user_func($child->callback, $child->args);
            echo '</div>';
        }

        echo '</div></details>';

        $this->render_container_fullwidth_fix();
    }

    /**
     * Let a top-level container field span the full width of the settings table
     * by reclaiming the empty label column.
     *
     * WordPress's do_settings_fields() renders every field as a two-column
     * `<tr><th>label</th><td>field</td></tr>`. Container fields register with an
     * empty title, so the label `<th>` is blank yet still holds ~200px of the
     * row, leaving the container indented and narrower than the page. This hides
     * that empty `<th>` and spans the field `<td>` across both columns. The
     * colspan is an attribute WordPress won't emit for us, so it is set
     * client-side. Only emitted for top-level containers (not nested ones, whose
     * `<tr>`/`<td>` belong to an enclosing container).
     *
     * @return void
     */
    private function render_container_fullwidth_fix(): void
    {
        if (!$this->renders_as_settings_row) {
            return;
        }
        echo '<script>(function(){var s=document.currentScript;if(!s)return;'
            . 'var tr=s.closest("tr"),td=s.closest("td");if(!tr||!td)return;'
            . 'var th=tr.querySelector(":scope > th");if(th)th.style.display="none";'
            . 'td.setAttribute("colspan","2");td.style.paddingLeft="0";})();</script>';
    }

    /**
     * Build the HTML attributes a text-like input accepts through $args.
     *
     * Every attribute here is already whitelisted in self::$allowed_html['input'],
     * so the wp_kses() pass at render time lets them through unchanged. Anything
     * non-scalar or empty-string is skipped; `0` is a legitimate value (min="0").
     *
     * @param array|null $args A repeater child's definition, or null for this field's own $args.
     * @return string Leading-space-prefixed attributes, or '' if none apply.
     */
    protected function get_passthrough_input_attributes(?array $args = null): string
    {
        $args ??= $this->args;
        $atts = '';

        foreach (self::PASSTHROUGH_INPUT_ATTRIBUTES as $attr) {
            if (!isset($args[$attr]) || !is_scalar($args[$attr])) {
                continue;
            }

            $value = (string) $args[$attr];
            if ('' === $value) {
                continue;
            }

            $atts .= sprintf(' %s="%s"', $attr, \esc_attr($value));
        }

        return $atts . $this->get_passthrough_boolean_attributes($args);
    }

    /**
     * Build the boolean HTML attributes a field accepts through $args.
     *
     * Emitted bare (no value) when the arg is truthy and omitted entirely when
     * it is falsy, because presence is what the browser acts on. See
     * self::PASSTHROUGH_BOOLEAN_INPUT_ATTRIBUTES.
     *
     * @param array|null $args A repeater child's definition, or null for this field's own $args.
     * @return string Leading-space-prefixed attributes, or '' if none apply.
     */
    protected function get_passthrough_boolean_attributes(?array $args = null): string
    {
        $args ??= $this->args;
        $atts = '';

        foreach (self::PASSTHROUGH_BOOLEAN_INPUT_ATTRIBUTES as $attr) {
            if (empty($args[$attr])) {
                continue;
            }

            $atts .= ' ' . $attr;
        }

        return $atts;
    }

    /**
     * Build the onkeydown attribute that submits the containing form when Enter
     * is pressed in a single-line input (Shift+Enter is ignored).
     *
     * @return string Leading-space-prefixed attribute, or '' if not applicable.
     */
    protected function get_enter_submit_attribute(): string
    {
        return ' onkeydown="if(event.key===\'Enter\'&&!event.shiftKey){event.preventDefault();if(this.form&&this.form.requestSubmit){this.form.requestSubmit();}else if(this.form){this.form.submit();}}"';
    }

    /**
     * Create a fieldset grouping with child settings.
     *
     * @return void
     */
    public function init_fieldset(): void
    {
        // Create fieldset grouping
        echo '<fieldset style="border: 1px solid #ddd; padding: 15px; margin: 20px 0; border-radius: 4px;">';
        echo '<legend style="padding: 0 10px; font-weight: 600;">' . \esc_html($this->title) . '</legend>';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }

        // Render each child as a table row, delegating the control to the
        // child's own field callback (the same path top-level fields use) so any
        // field type is supported as a child. The <th> supplies the child's
        // title; the child renderer supplies the control and its description.
        //
        // With hide_child_labels, the per-child <th> label is dropped and the
        // control spans the full width — useful when a child's title merely
        // repeats the fieldset legend (e.g. a lone repeater).
        $hide_child_labels = !empty($this->args['hide_child_labels']);
        echo '<table class="form-table" role="presentation">';
        foreach ($this->children as $child) {
            echo '<tr>';
            if ($hide_child_labels) {
                echo '<td colspan="2">';
                // Hiding the visible heading is a layout choice and must not
                // also drop the control's accessible name: the legend names the
                // group, not a child whose title differs from it (issue #14 —
                // axe: label, select-name). Children that label themselves are
                // skipped so the control keeps exactly one label.
                if ($child->renders_labelable_control() && !$child->renders_own_label()) {
                    echo '<label class="screen-reader-text" for="' . \esc_attr($child->slug) . '">' . \esc_html($child->title) . '</label>';
                }
            } else {
                // Only bind the heading to the child's id when the child renders a
                // single control carrying it; otherwise the label is an orphan.
                if ($child->renders_labelable_control()) {
                    echo '<th scope="row"><label for="' . \esc_attr($child->slug) . '">' . \esc_html($child->title) . '</label></th>';
                } else {
                    echo '<th scope="row">' . \esc_html($child->title) . '</th>';
                }
                echo '<td>';
            }
            // Pass $child->args, mirroring WP's field-callback contract
            // (add_settings_field hands $args to the callback). Built-in
            // callbacks ignore it; custom callbacks may require it.
            \call_user_func($child->callback, $child->args);
            echo '</td>';
            echo '</tr>';
        }
        echo '</table>';

        echo '</fieldset>';

        $this->render_container_fullwidth_fix();
    }

    /**
     * Create a field map with dynamic add/remove rows.
     *
     * @return void
     */
    public function init_field_map(): void
    {
        $value = $this->current_value();
        $this->render_bound($value, fn() => $this->render_field_map($value, $this->slug, $this->slug));
    }

    /**
     * Create a repeater field with dynamic add/remove rows.
     *
     * @return void
     */
    public function init_repeater(): void
    {
        $value = $this->current_value();
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }
        if (!is_array($value)) {
            $value = array();
        }
        $this->render_bound($value, fn() => $this->render_repeater($value, $this->slug, $this->slug));
    }

    /**
     * Sanitize a string for storage while preserving percent-encoded sequences.
     *
     * WordPress's sanitize_text_field / sanitize_textarea_field strip any
     * %XX (hex) sequence — a long-standing safety net against decoded-payload
     * XSS, but data-destructive for fields that legitimately hold SOQL LIKE
     * patterns ("DA2%"), URL-encoded values, MySQL collation names, etc.
     *
     * This sanitizer keeps percent sequences intact while still dropping HTML
     * tags. Use only when the consuming code escapes the value at output and
     * doesn't render it as HTML.
     *
     * @param string $raw            Input.
     * @param bool   $keep_newlines  Preserve line breaks (textarea-style).
     */
    private function sanitize_keep_percent(string $raw, bool $keep_newlines): string
    {
        $filtered = \wp_check_invalid_utf8($raw);
        $filtered = \wp_strip_all_tags($filtered, false);

        if (!$keep_newlines) {
            $filtered = preg_replace('/[\r\n\t ]+/', ' ', $filtered);
        }

        return trim((string) $filtered);
    }

    /**
     * Sanitize repeater field value.
     *
     * @param mixed $value Raw value (JSON string or array).
     * @return array Sanitized array of row objects.
     */
    public function sanitize_repeater(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $value = $decoded;
            }
        }

        if (!is_array($value)) {
            return array();
        }

        $children = $this->args['children'] ?? array();
        $sanitized = array();

        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }

            $clean_row = array();
            foreach ($children as $child) {
                $field_name = $child['name'] ?? '';
                $field_type = $child['type'] ?? 'text';
                if ($field_name === '') {
                    continue;
                }
                $raw = $row[$field_name] ?? '';

                $preserve_percent = ! empty($child['preserve_percent_encoded']);

                switch ($field_type) {
                    case 'email':
                        $clean_row[$field_name] = \sanitize_email($raw);
                        break;
                    case 'url':
                        $clean_row[$field_name] = \esc_url_raw($raw);
                        break;
                    case 'color':
                        // An invalid color is dropped, not stored: a row field
                        // holds a string, and false would read back as ''.
                        $color = self::sanitize_color($raw);
                        $clean_row[$field_name] = false === $color ? '' : $color;
                        break;
                    case 'textarea':
                        $clean_row[$field_name] = $preserve_percent
                            ? $this->sanitize_keep_percent($raw, true)
                            : \sanitize_textarea_field($raw);
                        break;
                    case 'select':
                        $allowed_options = array_keys($child['options'] ?? array());
                        $clean_row[$field_name] = in_array($raw, $allowed_options, true) ? $raw : '';
                        break;
                    default:
                        $clean_row[$field_name] = $preserve_percent
                            ? $this->sanitize_keep_percent($raw, false)
                            : \sanitize_text_field($raw);
                        break;
                }
            }

            // Skip rows where all fields are empty.
            $non_empty = array_filter($clean_row, function ($v) {
                return $v !== '';
            });
            if (empty($non_empty)) {
                continue;
            }

            $sanitized[] = $clean_row;
        }

        return $sanitized;
    }

    /**
     * The naming attributes for one repeater cell control.
     *
     * A repeater cell has no `<label>` to point at, and a column `<th>` is not
     * an accessible name for a control — axe (`label`, `select-name`) and forms
     * mode both ignore it, so every cell rendered unnamed (issue #14). The
     * column label plus the row position is the name; `data-label` carries the
     * unnumbered half so the row script can renumber after an add or remove.
     *
     * @param array      $child Child field definition.
     * @param int|string $index Row index, or a template placeholder.
     * @return string Attributes to interpolate, leading space included.
     */
    private function repeater_field_naming_atts(array $child, $index): string
    {
        $label = (string) ($child['label'] ?? '');
        if ($label === '') {
            $label = (string) ($child['name'] ?? '');
        }
        if ($label === '') {
            return '';
        }

        // The template row has no position yet; the script names it on insert.
        $name = is_numeric($index)
            ? sprintf(self::repeater_row_label_format(), $label, (int) $index + 1)
            : $label;

        return ' data-label="' . \esc_attr($label) . '" aria-label="' . \esc_attr($name) . '"';
    }

    /**
     * The sprintf format naming a repeater cell by column and row position.
     *
     * Shared with the row script so a row added in the browser is named the
     * same way one rendered by PHP is.
     *
     * @return string
     */
    private static function repeater_row_label_format(): string
    {
        /* translators: 1: repeater column label, 2: row number. */
        return \__('%1$s, row %2$d', 'wp-settings');
    }

    /**
     * Whether this repeater renders per-row move controls.
     *
     * Any truthy `reorder` opts in. The affordance is a pair of buttons rather
     * than a drag handle because row order is data here, and a keyboard has to
     * be able to change it without a pointer.
     *
     * @return bool
     */
    private function reorder_enabled(): bool
    {
        return !empty($this->args['reorder']);
    }

    /**
     * The sprintf formats naming a row's move controls by position.
     *
     * Shared with the row script so a row moved in the browser is named the
     * same way one rendered by PHP is.
     *
     * @return array<string, string>
     */
    private static function repeater_move_label_formats(): array
    {
        return array(
            /* translators: %d: row number. */
            'up' => \__('Move row %d up', 'wp-settings'),
            /* translators: %d: row number. */
            'down' => \__('Move row %d down', 'wp-settings'),
        );
    }

    /**
     * Render a single repeater row.
     *
     * @param array      $children  Child field definitions.
     * @param array      $row_data  Row data values.
     * @param int|string $index     Row index.
     * @param int        $total     Number of rows rendered, so the first and
     *                              last row can disable the move that would
     *                              take them nowhere.
     * @return void
     */
    private function render_repeater_row(array $children, array $row_data, $index, int $total = 0): void
    {
        echo '<tr class="wps-repeater-row" data-index="' . \esc_attr($index) . '">';

        if (!empty($this->args['numbered_rows'])) {
            echo '<td class="wps-repeater-row-number"></td>';
        }

        if ($this->reorder_enabled()) {
            $formats = self::repeater_move_label_formats();
            // The template row has no position until it is inserted; the script
            // names and enables it on add, and <template> is out of the a11y tree.
            $position = is_numeric($index) ? (int) $index + 1 : 1;

            echo '<td class="wps-repeater-cell--move" style="padding: 6px; width: 4.5em; white-space: nowrap; text-align: center;">';
            foreach (array('up', 'down') as $direction) {
                $at_end = 'up' === $direction
                    ? 1 === $position
                    : ($total > 0 && $position === $total);
                echo '<button type="button" class="button wps-repeater-move" data-move="' . \esc_attr($direction) . '"'
                    . ' aria-label="' . \esc_attr(sprintf($formats[$direction], $position)) . '"'
                    . (is_numeric($index) && $at_end ? ' disabled' : '') . '>'
                    . '<span aria-hidden="true">' . ('up' === $direction ? '&uarr;' : '&darr;') . '</span></button>';
            }
            echo '</td>';
        }

        foreach ($children as $child) {
            $field_name = $child['name'] ?? '';
            $field_type = $child['type'] ?? 'text';
            $field_value = $row_data[$field_name] ?? '';

            echo '<td class="wps-repeater-cell" style="padding: 6px;">';

            switch ($field_type) {
                case 'textarea':
                    echo '<textarea class="wps-repeater-field" data-field="' . \esc_attr($field_name) . '"' . $this->repeater_field_naming_atts($child, $index) . ' style="width: 100%;">' . \esc_textarea($field_value) . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute helpers return esc_attr()'d strings.
                    break;

                case 'select':
                    $options = $child['options'] ?? array();
                    echo '<select class="wps-repeater-field" data-field="' . \esc_attr($field_name) . '"' . $this->repeater_field_naming_atts($child, $index) . ' style="width: 100%;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute helpers return esc_attr()'d strings.
                    foreach ($options as $opt_value => $opt_label) {
                        echo sprintf(
                            '<option value="%s"%s>%s</option>',
                            \esc_attr($opt_value),
                            \selected($field_value, $opt_value, false),
                            \esc_html($opt_label)
                        );
                    }
                    echo '</select>';
                    break;

                default:
                    $placeholder = $child['placeholder'] ?? '';
                    echo '<input type="' . \esc_attr($field_type) . '" class="wps-repeater-field" data-field="' . \esc_attr($field_name) . '"' . $this->repeater_field_naming_atts($child, $index) . ' value="' . \esc_attr($field_value) . '"' . ($placeholder ? ' placeholder="' . \esc_attr($placeholder) . '"' : '') . $this->get_passthrough_input_attributes($child) . ' style="width: 100%;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute helpers return esc_attr()'d strings.
                    break;
            }

            echo '</td>';
        }

        echo '<td class="wps-repeater-cell--remove" style="padding: 6px; width: 40px; text-align: center;">';
        echo '<button type="button" class="button wps-repeater-remove" style="color: #b32d2e;">&times;</button>';
        echo '</td>';

        echo '</tr>';
    }

    /**
     * Render inline JavaScript for repeater functionality.
     *
     * @param string $uid Unique container ID.
     * @return void
     */
    private function render_repeater_script(string $uid): void
    {
        ?>
        <script type="text/javascript">
        (function($) {
            $(document).ready(function() {
                var container = $('#<?php echo \esc_js($uid); ?>');
                var dataInput = container.find('.wps-repeater-data');
                var labelFormat = <?php echo \wp_json_encode(self::repeater_row_label_format()); ?>;
                var moveFormats = <?php echo \wp_json_encode(self::repeater_move_label_formats()); ?>;

                // Row position is part of each control's accessible name, so it
                // has to follow the DOM after an add or remove — same numbering
                // the visible counter uses.
                function relabelRows() {
                    var rows = container.find('.wps-repeater-rows .wps-repeater-row');
                    var count = rows.length;
                    rows.each(function(rowIndex) {
                        $(this).find('.wps-repeater-field').each(function() {
                            var label = $(this).attr('data-label');
                            if (!label) return;
                            $(this).attr('aria-label', labelFormat
                                .replace('%1$s', function() { return label; })
                                .replace('%2$d', rowIndex + 1));
                        });
                        $(this).find('.wps-repeater-move').each(function() {
                            var direction = $(this).attr('data-move');
                            if (!moveFormats[direction]) return;
                            $(this).attr('aria-label', moveFormats[direction].replace('%d', rowIndex + 1));
                            $(this).prop('disabled', direction === 'up' ? rowIndex === 0 : rowIndex === count - 1);
                        });
                    });
                }

                function updateData() {
                    var rows = [];
                    container.find('.wps-repeater-rows .wps-repeater-row').each(function() {
                        var row = {};
                        $(this).find('.wps-repeater-field').each(function() {
                            var field = $(this).data('field');
                            if (field) {
                                row[field] = $(this).val();
                            }
                        });
                        rows.push(row);
                    });
                    dataInput.val(JSON.stringify(rows));
                }

                container.on('click', '.wps-repeater-add', function(e) {
                    e.preventDefault();
                    var tmpl = container.find('.wps-repeater-row-template')[0];
                    if (!tmpl) return;
                    var newIndex = container.find('.wps-repeater-rows .wps-repeater-row').length;
                    var clone = document.importNode(tmpl.content, true);
                    var rowEl = $(clone).find('.wps-repeater-row').addBack('.wps-repeater-row');
                    if (!rowEl.length) {
                        rowEl = $(clone);
                    }
                    rowEl.attr('data-index', newIndex);
                    container.find('.wps-repeater-rows').append(clone);
                    relabelRows();
                    updateData();
                });

                container.on('click', '.wps-repeater-remove', function(e) {
                    e.preventDefault();
                    $(this).closest('.wps-repeater-row').remove();
                    relabelRows();
                    updateData();
                });

                container.on('click', '.wps-repeater-move', function(e) {
                    e.preventDefault();
                    var button = $(this);
                    var row = button.closest('.wps-repeater-row');

                    if (button.attr('data-move') === 'up') {
                        row.prev('.wps-repeater-row').before(row);
                    } else {
                        row.next('.wps-repeater-row').after(row);
                    }

                    relabelRows();
                    updateData();

                    // A row moved to either end disables the button that moved
                    // it, which would drop focus to the document.
                    (button.prop('disabled')
                        ? row.find('.wps-repeater-move').not(button)
                        : button).trigger('focus');
                });

                container.on('change input', '.wps-repeater-field', function() {
                    updateData();
                });

                container.closest('form').on('submit', function() {
                    updateData();
                });

                // Saved rows can come back with non-sequential keys.
                relabelRows();
            });
        })(jQuery);
        </script>
        <?php
    }

    /**
     * Render repeater interface.
     *
     * @param mixed  $value Current value (array of rows).
     * @param string $name  Field name.
     * @param string $id    Field ID.
     * @return void
     */
    private function render_repeater($value, string $name, string $id): void
    {
        $children = $this->args['children'] ?? array();

        if (empty($children)) {
            echo \wp_kses('<p class="description" style="color: red;">Error: Repeater field requires children definitions.</p>', self::$allowed_html);
            return;
        }

        if (!is_array($value)) {
            $value = array();
        }

        $uid = 'wps_repeater_' . uniqid();

        $wrapper_class = 'wps-repeater';
        if (!empty($this->args['numbered_rows'])) {
            $wrapper_class .= ' wps-repeater-numbered';
        }

        echo '<div class="' . \esc_attr($wrapper_class) . '" id="' . \esc_attr($uid) . '">';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }

        echo '<table class="wps-repeater-table" style="width: 100%; margin-bottom: 10px;">';
        echo '<thead><tr>';
        if (!empty($this->args['numbered_rows'])) {
            echo '<th class="wps-repeater-number-header" style="width: 2.5em; border-bottom: 1px solid #ddd;"></th>';
        }
        if ($this->reorder_enabled()) {
            echo '<th class="wps-repeater-move-header" style="width: 4.5em; border-bottom: 1px solid #ddd;">' . \esc_html__('Order', 'wp-settings') . '</th>';
        }
        foreach ($children as $child) {
            $th_style = 'text-align: left; padding: 6px 8px; border-bottom: 1px solid #ddd;';
            if (!empty($child['width'])) {
                $th_style .= ' width: ' . \esc_attr($child['width']) . ';';
            }
            echo '<th style="' . \esc_attr($th_style) . '">' . \esc_html($child['label'] ?? '') . '</th>';
        }
        echo '<th style="width: 40px; border-bottom: 1px solid #ddd;"></th>';
        echo '</tr></thead>';

        echo '<tbody class="wps-repeater-rows">';

        // Saved rows can come back keyed non-sequentially, and the row position
        // is both the visible counter and part of every control's name.
        $rows = array_values($value);
        if (empty($rows)) {
            $rows = array(array());
        }
        $total = count($rows);
        foreach ($rows as $index => $row) {
            $this->render_repeater_row($children, (array) $row, $index, $total);
        }

        echo '</tbody></table>';

        // Add row button.
        echo '<button type="button" class="button wps-repeater-add">' . \esc_html__('Add Row', 'wp-settings') . '</button>';

        // Hidden input to store JSON.
        echo '<input type="hidden" name="' . \esc_attr($name) . '" value="' . \esc_attr(json_encode($value)) . '" class="wps-repeater-data">';

        // Template for new rows.
        echo '<template class="wps-repeater-row-template">';
        $this->render_repeater_row($children, array(), '__INDEX__');
        echo '</template>';

        echo '</div>';

        $this->render_repeater_script($uid);
    }

    /**
     * Render field map interface.
     *
     * @param mixed  $value Current value (array of mappings).
     * @param string $name  Field name.
     * @param string $id    Field ID.
     * @return void
     */
    private function render_field_map($value, $name, $id): void
    {
        // Ensure value is an array.
        if (!is_array($value)) {
            $value = array();
        }

        // Get source field options from args.
        $options = $this->args['options'] ?? array();

        // Unique ID for this field map instance.
        $unique_id = 'wps_field_map_' . uniqid();

        echo '<div class="wps-field-map" id="' . \esc_attr($unique_id) . '">';

        if ($this->description) {
            echo \wp_kses(sprintf('<p class="description">%s</p>', $this->description), self::$allowed_html);
        }

        // Build style for source field column width.
        $source_col_style = 'text-align: left; padding: 8px; border-bottom: 1px solid #ddd;';
        if ($this->width) {
            $source_col_style .= ' width: ' . $this->width . ';';
        }

        echo '<table class="wps-field-map-table" style="width: 100%; margin-bottom: 10px;">';
        echo '<thead>';
        echo '<tr>';
        echo '<th style="text-align: left; padding: 8px; border-bottom: 1px solid #ddd;">' . \esc_html__('Destination Field', 'wp-settings') . '</th>';
        echo '<th style="' . \esc_attr($source_col_style) . '">' . \esc_html__('Source Field', 'wp-settings') . '</th>';
        echo '<th style="width: 40px; border-bottom: 1px solid #ddd;"></th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody class="wps-field-map-rows">';

        // Render existing mappings.
        if (!empty($value)) {
            foreach ($value as $mapping) {
                $dest = $mapping['key'] ?? '';
                $source = $mapping['value'] ?? '';
                $this->render_field_map_row($options, $dest, $source, $this->width);
            }
        }

        // Always render one empty row if no mappings exist.
        if (empty($value)) {
            $this->render_field_map_row($options, '', '', $this->width);
        }

        echo '</tbody>';
        echo '</table>';

        // Add row button.
        echo '<button type="button" class="button wps-field-map-add" style="margin-bottom: 10px;">';
        echo \esc_html__('Add Mapping', 'wp-settings');
        echo '</button>';

        // Hidden input to store the JSON data.
        echo '<input type="hidden" name="' . \esc_attr($name) . '" value="' . \esc_attr(json_encode($value)) . '" class="wps-field-map-data">';

        echo '</div>';

        // Add inline JavaScript for add/remove functionality.
        $this->render_field_map_script($unique_id, $options, $this->width);
    }

    /**
     * Render a single field map row.
     *
     * @param array  $options Source field options.
     * @param string $dest    Destination field name.
     * @param string $source  Source field key or custom pattern.
     * @param string $width   Optional width for source field column.
     * @return void
     */
    private function render_field_map_row($options, $dest, $source, $width = ''): void
    {
        // Check if source is a custom value (not in options or contains merge tags).
        $is_custom = !empty($source) && (!isset($options[$source]) || strpos($source, '{') !== false);
        $selected_option = $is_custom ? '__custom__' : $source;

        echo '<tr class="wps-field-map-row">';

        // Destination field text input.
        echo '<td style="padding: 8px;">';
        echo '<input type="text" class="wps-field-map-key" value="' . \esc_attr($dest) . '" placeholder="' . \esc_attr__('Destination field name', 'wp-settings') . '"' . $this->get_passthrough_input_attributes() . ' style="width: 100%;">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute helpers return esc_attr()'d strings.
        echo '</td>';

        // Source field dropdown or custom input.
        $source_td_style = 'padding: 8px;';
        if ($width) {
            $source_td_style .= ' width: ' . $width . ';';
        }
        echo '<td style="' . \esc_attr($source_td_style) . '">';

        // Dropdown for field selection.
        echo '<select class="wps-field-map-source-select" style="width: 100%;">';
        echo '<option value="">' . \esc_html__('Select a field...', 'wp-settings') . '</option>';
        foreach ($options as $option_key => $option_label) {
            echo sprintf(
                '<option value="%s"%s>%s</option>',
                \esc_attr($option_key),
                \selected($selected_option, $option_key, false),
                \esc_html($option_label)
            );
        }
        echo '<option value="__custom__"' . \selected($selected_option, '__custom__', false) . '>' . \esc_html__('Custom...', 'wp-settings') . '</option>';
        echo '</select>';

        // Custom input (shown when <custom> is selected).
        echo '<div class="wps-field-map-custom-wrapper" style="display: ' . ($is_custom ? 'block' : 'none') . '; margin-top: 5px; position: relative;">';
        echo '<textarea class="wps-field-map-custom-input" placeholder="' . \esc_attr__('e.g., {first_name} {last_name}', 'wp-settings') . '"' . $this->get_field_map_custom_input_attributes() . ' style="width: calc(100% - 40px); padding-right: 35px; min-height: 60px; resize: vertical;">' . \esc_textarea($is_custom ? $source : '') . '</textarea>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the attribute helpers return esc_attr()'d strings.

        // Merge tag button.
        echo '<button type="button" class="button wps-field-map-merge-tag-btn" style="position: absolute; right: 5px; top: 5px; padding: 3px 8px; height: 28px;" title="' . \esc_attr__('Insert merge tag', 'wp-settings') . '">';
        echo '<span class="dashicons dashicons-editor-code" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: baseline;"></span>';
        echo '</button>';

        // Merge tag dropdown (hidden by default).
        echo '<div class="wps-field-map-merge-tags" style="display: none; position: absolute; z-index: 1000; background: white; border: 1px solid #ccc; box-shadow: 0 2px 5px rgba(0,0,0,0.1); max-height: 200px; overflow-y: auto; width: 250px; bottom: 100%; margin-bottom: 2px;">';
        foreach ($options as $option_key => $option_label) {
            echo '<div class="wps-merge-tag-item" data-tag="{' . \esc_attr($option_key) . '}" style="padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f0;">';
            echo '<strong>' . \esc_html($option_label) . '</strong><br>';
            echo '<code style="font-size: 11px; color: #666;">{' . \esc_html($option_key) . '}</code>';
            echo '</div>';
        }
        echo '</div>';

        echo '</div>';

        // Hidden input to store the actual value.
        echo '<input type="hidden" class="wps-field-map-value" value="' . \esc_attr($source) . '">';

        echo '</td>';

        // Remove button.
        echo '<td style="padding: 8px; text-align: center;">';
        echo '<button type="button" class="button wps-field-map-remove" style="color: #b32d2e;">&times;</button>';
        echo '</td>';

        echo '</tr>';
    }

    /**
     * Input attributes for a field map's custom-value textarea.
     *
     * Only autocomplete applies: the rest (list, pattern, min…) describe the destination name, not a merge-tag template.
     *
     * @return string Leading-space-prefixed attributes, or '' if none apply.
     */
    private function get_field_map_custom_input_attributes(): string
    {
        return $this->get_passthrough_input_attributes(array_intersect_key($this->args, array('autocomplete' => true)));
    }

    /**
     * Render JavaScript for field map functionality.
     *
     * @param string $unique_id Unique ID for this field map instance.
     * @param array  $options   Source field options.
     * @param string $width     Optional width for source field column.
     * @return void
     */
    private function render_field_map_script($unique_id, $options, $width = ''): void
    {
        // Build options HTML for new rows.
        $options_html = '<option value="">' . \esc_html__('Select a field...', 'wp-settings') . '</option>';
        foreach ($options as $option_key => $option_label) {
            $options_html .= sprintf(
                '<option value="%s">%s</option>',
                \esc_attr($option_key),
                \esc_html($option_label)
            );
        }

        // Build merge tags HTML for new rows.
        $merge_tags_html = '';
        foreach ($options as $option_key => $option_label) {
            $merge_tags_html .= '<div class="wps-merge-tag-item" data-tag="{' . \esc_attr($option_key) . '}" style="padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #f0f0f0;">';
            $merge_tags_html .= '<strong>' . \esc_html($option_label) . '</strong><br>';
            $merge_tags_html .= '<code style="font-size: 11px; color: #666;">{' . \esc_html($option_key) . '}</code>';
            $merge_tags_html .= '</div>';
        }

        // Slashed because they land inside single-quoted JS strings; a pattern's backslashes would otherwise be eaten.
        $key_atts = addslashes($this->get_passthrough_input_attributes());
        $custom_atts = addslashes($this->get_field_map_custom_input_attributes());

        // Build style for source field column.
        $source_td_style = 'padding: 8px;';
        if ($width) {
            $source_td_style .= ' width: ' . $width . ';';
        }

        ?>
        <script type="text/javascript">
        (function($) {
            $(document).ready(function() {
                var container = $('#<?php echo \esc_js($unique_id); ?>');
                var tbody = container.find('.wps-field-map-rows');
                var dataInput = container.find('.wps-field-map-data');

                // Update hidden input with current mappings.
                function updateData() {
                    var mappings = [];
                    tbody.find('.wps-field-map-row').each(function() {
                        var key = $(this).find('.wps-field-map-key').val();
                        var value = $(this).find('.wps-field-map-value').val();
                        if (key && value) {
                            mappings.push({key: key, value: value});
                        }
                    });
                    dataInput.val(JSON.stringify(mappings));
                }

                // Handle source field dropdown/custom toggle.
                function updateSourceValue(row) {
                    var select = row.find('.wps-field-map-source-select');
                    var customWrapper = row.find('.wps-field-map-custom-wrapper');
                    var customInput = row.find('.wps-field-map-custom-input');
                    var hiddenValue = row.find('.wps-field-map-value');

                    if (select.val() === '__custom__') {
                        customWrapper.show();
                        hiddenValue.val(customInput.val());
                    } else {
                        customWrapper.hide();
                        hiddenValue.val(select.val());
                    }
                }

                // Insert text at cursor position.
                function insertAtCursor(input, text) {
                    var startPos = input.selectionStart;
                    var endPos = input.selectionEnd;
                    var value = input.value;
                    input.value = value.substring(0, startPos) + text + value.substring(endPos);
                    input.selectionStart = input.selectionEnd = startPos + text.length;
                    $(input).trigger('change');
                }

                // Add new row.
                container.on('click', '.wps-field-map-add', function(e) {
                    e.preventDefault();
                    var newRow = $('<tr class="wps-field-map-row">' +
                        '<td style="padding: 8px;"><input type="text" class="wps-field-map-key" placeholder="<?php echo \esc_attr__('Destination field name', 'wp-settings'); ?>"<?php echo $key_atts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?> style="width: 100%;"></td>' +
                        '<td style="<?php echo \esc_js($source_td_style); ?>">' +
                        '<select class="wps-field-map-source-select" style="width: 100%;"><?php echo $options_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?><option value="__custom__"><?php echo \esc_html__('Custom...', 'wp-settings'); ?></option></select>' +
                        '<div class="wps-field-map-custom-wrapper" style="display: none; margin-top: 5px; position: relative;">' +
                        '<textarea class="wps-field-map-custom-input" placeholder="<?php echo \esc_attr__('e.g., {first_name} {last_name}', 'wp-settings'); ?>"<?php echo $custom_atts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?> style="width: calc(100% - 40px); padding-right: 35px; min-height: 60px; resize: vertical;"></textarea>' +
                        '<button type="button" class="button wps-field-map-merge-tag-btn" style="position: absolute; right: 5px; top: 5px; padding: 3px 8px; height: 28px;" title="<?php echo \esc_attr__('Insert merge tag', 'wp-settings'); ?>">' +
                        '<span class="dashicons dashicons-editor-code" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: baseline;"></span>' +
                        '</button>' +
                        '<div class="wps-field-map-merge-tags" style="display: none; position: absolute; z-index: 1000; background: white; border: 1px solid #ccc; box-shadow: 0 2px 5px rgba(0,0,0,0.1); max-height: 200px; overflow-y: auto; width: 250px; bottom: 100%; margin-bottom: 2px;">' +
                        '<?php echo addslashes($merge_tags_html); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?>' +
                        '</div>' +
                        '</div>' +
                        '<input type="hidden" class="wps-field-map-value">' +
                        '</td>' +
                        '<td style="padding: 8px; text-align: center;"><button type="button" class="button wps-field-map-remove" style="color: #b32d2e;">&times;</button></td>' +
                        '</tr>');
                    tbody.append(newRow);
                });

                // Remove row.
                container.on('click', '.wps-field-map-remove', function(e) {
                    e.preventDefault();
                    $(this).closest('.wps-field-map-row').remove();
                    updateData();
                });

                // Handle source dropdown change.
                container.on('change', '.wps-field-map-source-select', function() {
                    var row = $(this).closest('.wps-field-map-row');
                    updateSourceValue(row);
                    updateData();
                });

                // Handle custom input change.
                container.on('change keyup', '.wps-field-map-custom-input', function() {
                    var row = $(this).closest('.wps-field-map-row');
                    row.find('.wps-field-map-value').val($(this).val());
                    updateData();
                });

                // Update data on destination field change.
                container.on('change keyup', '.wps-field-map-key', function() {
                    updateData();
                });

                // Toggle merge tag dropdown.
                container.on('click', '.wps-field-map-merge-tag-btn', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var dropdown = $(this).siblings('.wps-field-map-merge-tags');
                    // Close all other dropdowns.
                    container.find('.wps-field-map-merge-tags').not(dropdown).hide();
                    dropdown.toggle();
                });

                // Insert merge tag at cursor.
                container.on('click', '.wps-merge-tag-item', function(e) {
                    e.preventDefault();
                    var tag = $(this).data('tag');
                    var input = $(this).closest('.wps-field-map-custom-wrapper').find('.wps-field-map-custom-input')[0];
                    insertAtCursor(input, tag);
                    $(this).closest('.wps-field-map-merge-tags').hide();
                });

                // Hover effect for merge tag items.
                container.on('mouseenter', '.wps-merge-tag-item', function() {
                    $(this).css('background-color', '#f0f0f0');
                });
                container.on('mouseleave', '.wps-merge-tag-item', function() {
                    $(this).css('background-color', 'white');
                });

                // Close dropdowns when clicking outside.
                $(document).on('click', function(e) {
                    if (!$(e.target).closest('.wps-field-map-custom-wrapper').length) {
                        container.find('.wps-field-map-merge-tags').hide();
                    }
                });

                // Initialize source value displays on load.
                tbody.find('.wps-field-map-row').each(function() {
                    updateSourceValue($(this));
                });

                // Initialize data on load.
                updateData();

                // Listen for load event (triggered when editing existing row in modal).
                dataInput.on('wps-field-map-load', function() {
                    // Clear existing rows.
                    tbody.empty();

                    // Get data from hidden input.
                    var data = $(this).val();
                    if (!data) return;

                    try {
                        var mappings = JSON.parse(data);
                        if (!Array.isArray(mappings)) return;

                        // Create rows for each mapping.
                        mappings.forEach(function(mapping) {
                            if (!mapping.key || !mapping.value) return;

                            // Determine if it's a custom value.
                            var isCustom = mapping.value.indexOf('{') !== -1;
                            var selectedOption = isCustom ? '__custom__' : mapping.value;

                            var newRow = $('<tr class="wps-field-map-row">' +
                                '<td style="padding: 8px;"><input type="text" class="wps-field-map-key" value="' + mapping.key + '" placeholder="<?php echo \esc_attr__('Destination field name', 'wp-settings'); ?>"<?php echo $key_atts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?> style="width: 100%;"></td>' +
                                '<td style="<?php echo \esc_js($source_td_style); ?>">' +
                                '<select class="wps-field-map-source-select" style="width: 100%;"><?php echo $options_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?><option value="__custom__"><?php echo \esc_html__('Custom...', 'wp-settings'); ?></option></select>' +
                                '<div class="wps-field-map-custom-wrapper" style="display: none; margin-top: 5px; position: relative;">' +
                                '<textarea class="wps-field-map-custom-input" placeholder="<?php echo \esc_attr__('e.g., {first_name} {last_name}', 'wp-settings'); ?>"<?php echo $custom_atts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?> style="width: calc(100% - 40px); padding-right: 35px; min-height: 60px; resize: vertical;"></textarea>' +
                                '<button type="button" class="button wps-field-map-merge-tag-btn" style="position: absolute; right: 5px; top: 5px; padding: 3px 8px; height: 28px;" title="<?php echo \esc_attr__('Insert merge tag', 'wp-settings'); ?>">' +
                                '<span class="dashicons dashicons-editor-code" style="font-size: 16px; width: 16px; height: 16px; line-height: 1; vertical-align: baseline;"></span>' +
                                '</button>' +
                                '<div class="wps-field-map-merge-tags" style="display: none; position: absolute; z-index: 1000; background: white; border: 1px solid #ccc; box-shadow: 0 2px 5px rgba(0,0,0,0.1); max-height: 200px; overflow-y: auto; width: 250px; bottom: 100%; margin-bottom: 2px;">' +
                                '<?php echo addslashes($merge_tags_html); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built. ?>' +
                                '</div>' +
                                '</div>' +
                                '<input type="hidden" class="wps-field-map-value" value="' + mapping.value + '">' +
                                '</td>' +
                                '<td style="padding: 8px; text-align: center;"><button type="button" class="button wps-field-map-remove" style="color: #b32d2e;">&times;</button></td>' +
                                '</tr>');

                            // Set the select value and show custom input if needed.
                            newRow.find('.wps-field-map-source-select').val(selectedOption);
                            if (isCustom) {
                                newRow.find('.wps-field-map-custom-wrapper').show();
                                newRow.find('.wps-field-map-custom-input').val(mapping.value);
                            }

                            tbody.append(newRow);
                        });

                        // If no mappings, add one empty row.
                        if (mappings.length === 0) {
                            container.find('.wps-field-map-add').click();
                        }
                    } catch (e) {
                        console.error('Failed to parse field map data:', e);
                    }
                });
            });
        })(jQuery);
        </script>
        <?php
    }

    /**
     * Generate cryptographically secure random bytes as a hex string.
     *
     * @param int $length Number of random bytes to generate.
     * @return string Hex-encoded random bytes.
     */
    public static function random_bytes($length): string
    {
        if (function_exists('random_bytes')) {
            /** @disregard p1010 Undefined function */
            return \random_bytes($length);
        }

        return openssl_random_pseudo_bytes($length);
    }

    /**
     * Build an encryption handle keyed to the current text domain.
     *
     * Kept private so the key/nonce constant naming stays derived in one place —
     * a caller that reimplements it can drift from what was used to write.
     *
     * @return WP_Setting_Encryption
     */
    private static function encryption(): WP_Setting_Encryption
    {
        return new WP_Setting_Encryption(
            strtoupper(self::normalize_text_domain(self::$text_domain . '_key')),
            strtoupper(self::normalize_text_domain(self::$text_domain . '_nonce'))
        );
    }

    /**
     * Log a crypto failure and normalize it to a \RuntimeException.
     *
     * Everything is wrapped, including \Error, so a caller only ever has to
     * catch \RuntimeException; the original is kept as the previous exception.
     *
     * @param string     $operation Either 'encrypt' or 'decrypt'.
     * @param \Throwable $e         The failure to wrap.
     * @param int        $code      self::CRYPT_KEY_CHANGED when the value was written
     *                              under another key, 0 otherwise.
     *
     * @return \RuntimeException
     */
    private static function crypt_failure(string $operation, \Throwable $e, int $code = 0): \RuntimeException
    {
        $label = 'decrypt' === $operation ? 'Decryption failed' : 'Encryption failed';

        if (self::$logger !== null) {
            self::$logger->warning($label, array('operation' => $operation));
        }

        return new \RuntimeException($label . ': ' . $e->getMessage(), $code, $e);
    }

    /**
     * Decrypt a value, degrading to the value itself on failure.
     *
     * A corrupt payload or a missing extension must not white-screen a settings
     * page, so the failure is logged and the input handed back. Because that
     * makes a failed decrypt indistinguishable from a successful one, callers
     * that need to tell them apart should use {@see self::try_decrypt()}.
     *
     * @param string $value The value to decrypt.
     *
     * @return string The decrypted value, or $value if decryption failed.
     */
    public static function decrypt($value): mixed
    {
        try {
            return self::try_decrypt($value);
        } catch (\RuntimeException $e) {
            trigger_error($e->getMessage(), E_USER_WARNING); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- a PHP warning, not HTML.
            return $value;
        }
    }

    /**
     * Decrypt a value, throwing on failure.
     *
     * Same key/nonce derivation and logging as {@see self::decrypt()}, but the
     * failure reaches the caller instead of being swallowed — for cases where
     * "this could not be decrypted" and "this decrypted and is wrong" need
     * different handling.
     *
     * @param string $value The value to decrypt.
     *
     * @return string The decrypted value. An empty value is returned as-is.
     *
     * @throws \RuntimeException When decryption fails. The underlying failure,
     *                           which may be an \Error, is the previous exception,
     *                           and the code is self::CRYPT_KEY_CHANGED when the
     *                           value was written under a different key.
     */
    public static function try_decrypt($value): mixed
    {
        if (empty($value)) {
            return $value;
        }

        $encryption = null;

        try {
            // Construct inside the try: a missing extension or constant can fail
            // here too, and that must surface as a \RuntimeException like the rest.
            $encryption = self::encryption();
            return $encryption->decrypt($value);
        } catch (\Throwable $e) {
            $key_changed = null !== $encryption
                && WP_Setting_Encryption::KEY_DIFFERENT === $encryption->key_state($value);

            throw self::crypt_failure('decrypt', $e, $key_changed ? self::CRYPT_KEY_CHANGED : 0); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- callers log or rethrow it; it is never printed.
        }
    }

    /**
     * A message fit to show an administrator whose stored value will not decrypt.
     *
     * A value written under a rotated salt is unrecoverable, so the only useful
     * instruction is to re-enter it — telling the admin their credential was
     * rejected sends them to the wrong system entirely.
     *
     * @param string $value The stored value that failed to decrypt.
     *
     * @return string A translated, human-readable explanation.
     */
    public static function decrypt_failure_message($value): string
    {
        $key_changed = false;

        try {
            $key_changed = WP_Setting_Encryption::KEY_DIFFERENT === self::encryption()->key_state($value);
        } catch (\Throwable $e) {
            // No usable key at all is its own kind of unreadable; fall through.
        }

        if ($key_changed) {
            return \__('The encryption key changed, so this value can no longer be read. Re-enter it to save it under the current key.', self::$text_domain);
        }

        return \__('This value could not be decrypted. It may be corrupt; re-enter it to replace it.', self::$text_domain);
    }

    /**
     * Re-encrypt stored values that were written under a different key.
     *
     * For a plugin sunsetting its own key constant in favour of the WordPress
     * salts, or moving between constants. Call it from an upgrade hook with the
     * key material the values were written under; it is a one-shot pass, but
     * safe to repeat, since a value already under the current key is recognized
     * before any crypto runs.
     *
     * @param array       $settings     Setting names to migrate.
     * @param string      $legacy_key   The key the values were encrypted with.
     * @param string|null $legacy_nonce The nonce they were encrypted with. Only
     *                                  read for sodium-era payloads.
     *
     * @return array Setting name => 'rewrapped', 'current', 'empty' or 'failed'.
     */
    public static function rewrap_encrypted(array $settings, string $legacy_key, ?string $legacy_nonce = null): array
    {
        $current = self::encryption();
        $legacy = new WP_Setting_Encryption(null, null, null, null, null, $legacy_key, (string) $legacy_nonce);
        $results = array();

        foreach ($settings as $setting) {
            $stored = self::get($setting);

            if (empty($stored)) {
                $results[$setting] = 'empty';
                continue;
            }

            if (WP_Setting_Encryption::KEY_CURRENT === $current->key_state($stored)) {
                $results[$setting] = 'current';
                continue;
            }

            try {
                $plaintext = $legacy->decrypt($stored);
            } catch (\Throwable $e) {
                // Leave it alone: a value we cannot read is still the only copy.
                $results[$setting] = 'failed';
                continue;
            }

            $results[$setting] = self::set($setting, $current->encrypt($plaintext)) ? 'rewrapped' : 'failed';
        }

        return $results;
    }

    /**
     * Encrypt a value, degrading to the value itself on failure.
     *
     * Note the fallback stores plaintext. Callers that must not persist an
     * unencrypted secret should use {@see self::try_encrypt()} instead.
     *
     * @param string $value The value to encrypt.
     *
     * @return string The encrypted value, or $value if encryption failed.
     */
    public static function encrypt($value): mixed
    {
        try {
            return self::try_encrypt($value);
        } catch (\RuntimeException $e) {
            trigger_error($e->getMessage(), E_USER_WARNING); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- a PHP warning, not HTML.
            return $value;
        }
    }

    /**
     * Encrypt a value, throwing on failure.
     *
     * @param string $value The value to encrypt.
     *
     * @return string The encrypted value.
     *
     * @throws \RuntimeException When encryption fails. The underlying failure,
     *                           which may be an \Error, is the previous exception.
     */
    public static function try_encrypt($value): mixed
    {
        try {
            return self::encryption()->encrypt($value);
        } catch (\Throwable $e) {
            throw self::crypt_failure('encrypt', $e); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- callers log or rethrow it; it is never printed.
        }
    }

    /**
     * Validates if a value is a valid URL.
     *
     * @param string $value The value to validate.
     *
     * @return bool True if valid URL, false otherwise.
     */
    public static function is_valid_url($value): bool
    {
        if (empty($value)) {
            return false;
        }
        return filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Validates if a value is a valid email address.
     *
     * @param string $value The value to validate.
     *
     * @return bool True if valid email, false otherwise.
     */
    public static function is_valid_email($value): bool
    {
        if (empty($value)) {
            return false;
        }
        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validates if a value is a valid hex color.
     *
     * Accepts what `<input type="color">` submits: a leading `#` followed by 3
     * or 6 hex digits. `rgb()`, `hsl()` and named colors are not valid.
     *
     * @param mixed $value The value to validate.
     *
     * @return bool True if valid hex color, false otherwise.
     */
    public static function is_valid_hex_color($value): bool
    {
        if (!is_scalar($value)) {
            return false;
        }
        return (bool) preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', (string) $value);
    }

    /**
     * Build a <datalist> of suggested colors for an `<input type="color" list="...">`.
     *
     * @param string       $id      The datalist id the input's `list` names.
     * @param string|array $palette 'theme' for the theme.json palette, or a list of hex colors.
     * @return string The datalist HTML, or '' when no color in the palette is usable.
     */
    public static function color_palette_datalist(string $id, $palette): string
    {
        $colors = 'theme' === $palette ? self::theme_palette_colors() : array();
        if (is_array($palette)) {
            foreach ($palette as $color) {
                $colors[] = array('color' => $color, 'name' => '');
            }
        }

        $options = '';
        $seen    = array();
        foreach ($colors as $color) {
            $hex = self::simple_color($color['color']);
            if (null === $hex || isset($seen[$hex])) {
                continue;
            }
            $seen[$hex] = true;
            $label      = '' === $color['name'] ? '' : sprintf(' label="%s"', \esc_attr($color['name']));
            $options   .= sprintf('<option value="%s"%s></option>', $hex, $label);
        }

        return '' === $options ? '' : sprintf('<datalist id="%s">%s</datalist>', \esc_attr($id), $options);
    }

    /**
     * The theme.json palette and the Site Editor's custom colors, skipping core's default palette.
     *
     * @return list<array{color: mixed, name: string}>
     */
    public static function theme_palette_colors(): array
    {
        if (!function_exists('wp_get_global_settings')) {
            return array();
        }

        $palette = \wp_get_global_settings(array('color', 'palette'));
        $colors  = array();
        foreach (array('theme', 'custom') as $origin) {
            foreach ((array) ($palette[$origin] ?? array()) as $preset) {
                if (is_array($preset) && isset($preset['color'])) {
                    $colors[] = array('color' => $preset['color'], 'name' => (string) ($preset['name'] ?? ''));
                }
            }
        }

        return $colors;
    }

    /**
     * Normalize a hex color to the lowercase #rrggbb a datalist suggestion requires.
     *
     * @param mixed $value A candidate color.
     * @return string|null The normalized color, or null if it is not a hex color.
     */
    private static function simple_color($value): ?string
    {
        if (!self::is_valid_hex_color($value)) {
            return null;
        }

        $hex = strtolower(substr((string) $value, 1));
        if (3 === strlen($hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return '#' . $hex;
    }

    /**
     * Validates if a value is not empty.
     *
     * @param mixed $value The value to validate.
     *
     * @return bool True if not empty, false otherwise.
     */
    public static function is_not_empty($value): bool
    {
        if (is_string($value)) {
            return trim($value) !== '';
        }
        return !empty($value);
    }

    /**
     * Sanitizes and validates a URL.
     *
     * @param string $value The URL to sanitize.
     *
     * @return string|false Sanitized URL or false if invalid.
     */
    public static function sanitize_url($value): string|false
    {
        if (empty($value)) {
            return '';
        }

        $sanitized = \esc_url_raw($value);

        if (self::is_valid_url($sanitized)) {
            return $sanitized;
        }

        return false;
    }

    /**
     * Sanitizes and validates an email address.
     *
     * @param string $value The email to sanitize.
     *
     * @return string|false Sanitized email or false if invalid.
     */
    public static function sanitize_email($value): string|false
    {
        if (empty($value)) {
            return '';
        }

        $sanitized = \sanitize_email($value);

        if (self::is_valid_email($sanitized)) {
            return $sanitized;
        }

        return false;
    }

    /**
     * Sanitizes and validates a hex color.
     *
     * @param mixed $value The color to sanitize.
     *
     * @return string|false Sanitized `#rrggbb`/`#rgb` color, an empty string if
     *                      no value was submitted, or false if invalid.
     */
    public static function sanitize_color($value): string|false
    {
        if (null === $value || '' === $value) {
            return '';
        }

        if (!is_scalar($value)) {
            return false;
        }

        $value = trim((string) $value);

        if ('' === $value) {
            return '';
        }

        if (self::is_valid_hex_color($value)) {
            return $value;
        }

        return false;
    }

    /**
     * Sanitizes text input.
     *
     * @param string $value The text to sanitize.
     *
     * @return string Sanitized text.
     */
    public static function sanitize_text($value): string
    {
        if (is_array($value)) {
            self::warn_array_to_string_sanitizer(__FUNCTION__);
            return '';
        }

        return \sanitize_text_field($value);
    }

    /**
     * Signal that a string sanitizer was handed an array.
     *
     * The sanitizer runs on `sanitize_option_{$option}` for every writer, so an
     * array stored in a string-typed setting is discarded inside `update_option()`:
     * the write reports success, the value is gone and the field re-renders empty.
     * Without this the misuse only surfaces as "the setting won't save".
     *
     * @param string $function_name The calling sanitizer.
     * @return void
     */
    private static function warn_array_to_string_sanitizer(string $function_name): void
    {
        \_doing_it_wrong(
            'WP_Setting::' . \esc_html($function_name),
            'An array was passed to a string sanitizer, so the value was discarded and the option saved empty. ' .
            'A text or textarea field that holds a list needs the "delimiter" arg, which stores and returns it ' .
            'as an array; otherwise pass your own "sanitize_callback".',
            '4.3.0'
        );
    }

    /**
     * Sanitize textarea field value.
     *
     * @param mixed $value Field value to sanitize.
     *
     * @return string Sanitized textarea text.
     */
    public static function sanitize_textarea($value): string
    {
        if (is_array($value)) {
            self::warn_array_to_string_sanitizer(__FUNCTION__);
            return '';
        }

        return \sanitize_textarea_field($value);
    }
}
