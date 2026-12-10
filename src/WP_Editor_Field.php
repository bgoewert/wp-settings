<?php

namespace BGoewert\WP_Settings;

if (!defined('ABSPATH')) {
    die();
}

if (class_exists('BGoewert\\WP_Settings\\WP_Editor_Field')) {
    return;
}

/**
 * A block-editor control for one post meta key or one taxonomy, with an optional publish-time required rule.
 *
 * Declared in PHP the way a settings field is: the library registers the
 * storage for REST, renders the control and refuses a publish without a value.
 */
class WP_Editor_Field
{
    public const ERROR_CODE = 'wp_settings_editor_field_required';

    /** Each type, and the storage it can hold. */
    public const TYPES = array(
        'single_term' => 'taxonomy',
        'text'        => 'meta',
        'number'      => 'meta',
        'toggle'      => 'meta',
        'select'      => 'meta',
        'media'       => 'meta',
    );

    public const PLACEMENTS = array('summary', 'panel');

    /** The statuses the editor's Publish button can produce. */
    private const PUBLISHED = array('publish', 'future', 'private');

    private const NOTICE_TRANSIENT = 'wp_settings_editor_field_notice_';

    /** @var array<string,self[]> Fields by post type. */
    private static $fields = array();

    /** @var bool */
    private static $hooked = false;

    /**
     * The post type and id refuse_rest() accepted, for the insert that follows it.
     *
     * Cleared when the REST callback returns, so a save another filter refuses exempts no later insert.
     *
     * @var array{0:string,1:int}|null
     */
    private static $rest_judged = null;

    /** @var string */
    public $post_type;

    /** @var string|null */
    public $meta;

    /** @var string|null */
    public $taxonomy;

    /** @var string */
    public $type;

    /** @var string */
    public $label;

    /** @var string */
    public $placement;

    /** @var string */
    public $panel;

    /** @var bool */
    public $required;

    /** @var array<string,string> Value => label, for `select`. */
    public $options;

    /** @var string */
    public $help;

    /** @var string */
    public $message;

    /** @var string */
    public $multiple_message;

    /**
     * @param array{post_type:string,meta?:string,taxonomy?:string,type:string,label:string,placement?:string,panel?:string,required?:false|string,options?:array<string,string>,help?:string,message?:string,text_domain?:string} $args
     * @throws \InvalidArgumentException When the declaration cannot describe one control.
     */
    public function __construct(array $args)
    {
        $this->post_type = trim((string) ($args['post_type'] ?? ''));
        $this->meta      = isset($args['meta']) ? trim((string) $args['meta']) : null;
        $this->taxonomy  = isset($args['taxonomy']) ? trim((string) $args['taxonomy']) : null;
        $this->type      = (string) ($args['type'] ?? '');
        $this->label     = trim((string) ($args['label'] ?? ''));
        $this->placement = (string) ($args['placement'] ?? 'panel');
        $this->panel     = trim((string) ($args['panel'] ?? '')) ?: $this->label;
        $this->required  = 'publish' === ($args['required'] ?? false);
        $this->options   = array_map('strval', (array) ($args['options'] ?? array()));
        $this->help      = (string) ($args['help'] ?? '');

        $this->validate($args);

        $domain = $args['text_domain'] ?? (class_exists(WP_Setting::class) ? WP_Setting::$text_domain : null);
        $domain = $domain ?: 'default';

        $this->message = (string) ($args['message'] ?? sprintf(
            /* translators: %s: the field's label. */
            \__('%s is required to publish.', $domain),
            $this->label
        ));
        $this->multiple_message = sprintf(
            /* translators: %s: the field's label. */
            \__('Choose one %s, then publish again.', $domain),
            $this->label
        );

        $this->hook();
    }

    /**
     * @param array<string,mixed> $args
     * @throws \InvalidArgumentException
     */
    private function validate(array $args): void
    {
        if ('' === $this->post_type) {
            throw new \InvalidArgumentException('A WP_Editor_Field needs a post_type.');
        }
        if ('' === $this->label) {
            throw new \InvalidArgumentException('A WP_Editor_Field needs a label.');
        }
        if ((null === $this->meta) === (null === $this->taxonomy) || '' === $this->key()) {
            throw new \InvalidArgumentException('A WP_Editor_Field needs exactly one of meta or taxonomy.');
        }
        if (!isset(self::TYPES[$this->type])) {
            throw new \InvalidArgumentException(sprintf('Unknown WP_Editor_Field type "%s".', \esc_html($this->type)));
        }
        if (self::TYPES[$this->type] !== $this->storage()) {
            throw new \InvalidArgumentException(sprintf('A %s field is stored in %s, not %s.', \esc_html($this->type), \esc_html(self::TYPES[$this->type]), \esc_html($this->storage())));
        }
        if (!in_array($this->placement, self::PLACEMENTS, true)) {
            throw new \InvalidArgumentException(sprintf('Unknown WP_Editor_Field placement "%s".', \esc_html($this->placement)));
        }
        if (isset($args['required']) && false !== $args['required'] && 'publish' !== $args['required']) {
            throw new \InvalidArgumentException('A WP_Editor_Field\'s required is false or "publish".');
        }
        if ('select' === $this->type && array() === $this->options) {
            throw new \InvalidArgumentException('A select WP_Editor_Field needs options.');
        }
    }

    /** The meta key or taxonomy this field edits. */
    public function key(): string
    {
        return (string) ($this->meta ?? $this->taxonomy);
    }

    public function storage(): string
    {
        return null !== $this->meta ? 'meta' : 'taxonomy';
    }

    /**
     * Script and style handle, carrying the namespace so a scoped copy of the library gets its own.
     */
    public static function handle(): string
    {
        return 'wp-settings-editor-fields-' . strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '-', __NAMESPACE__));
    }

    /**
     * The fields declared for a post type.
     *
     * @return self[]
     */
    public static function for_post_type(string $post_type): array
    {
        return self::$fields[$post_type] ?? array();
    }

    /**
     * A declared field's value for a post, typed by the field and sanitized as it would be stored today.
     *
     * Like get_post_meta(), it checks no capability: a template printing the value decides who sees it.
     *
     * @param int|\WP_Post $post
     * @return string|int|bool|\WP_Term|null Null for a missing post, an undeclared key, or a single_term field with no term.
     */
    public static function get($post, string $key)
    {
        $post = \get_post($post);
        if (!$post) {
            return null;
        }

        foreach (self::for_post_type($post->post_type) as $field) {
            if ($field->key() !== $key) {
                continue;
            }
            if ('meta' === $field->storage()) {
                return $field->sanitize($field->stored((int) $post->ID));
            }
            $ids = $field->stored((int) $post->ID);
            if (array() === $ids) {
                return null;
            }
            // A post filed before the field was declared can hold several; the lowest id keeps the answer stable.
            $term = \get_term(min(array_map('intval', $ids)), (string) $field->taxonomy);
            return $term instanceof \WP_Term ? $term : null;
        }

        \_doing_it_wrong(
            \esc_html(__METHOD__),
            sprintf('No editor field declares %1$s for the %2$s post type.', \esc_html($key), \esc_html($post->post_type)),
            '4.20.0'
        );
        return null;
    }

    private function hook(): void
    {
        if (!isset(self::$fields[$this->post_type])) {
            \add_filter('rest_pre_insert_' . $this->post_type, array(self::class, 'refuse_rest'), 10, 2);
        }
        self::$fields[$this->post_type][] = $this;

        if ('taxonomy' === $this->storage()) {
            \add_filter('register_taxonomy_args', array($this, 'open_taxonomy_to_rest'), 10, 2);
        }

        // A field declared during or after init would miss it, so it registers at once.
        if (\did_action('init')) {
            $this->register();
        } else {
            \add_action('init', array($this, 'register'), 99);
        }

        if (self::$hooked) {
            return;
        }
        self::$hooked = true;

        \add_filter('wp_insert_post_data', array(self::class, 'demote_insert'), 10, 2);
        \add_action('enqueue_block_editor_assets', array(self::class, 'enqueue'));
        \add_action('admin_notices', array(self::class, 'print_notice'));
        \add_filter('rest_request_after_callbacks', array(self::class, 'forget_rest_judgment'));
    }

    /**
     * @param array<string,mixed> $args
     * @return array<string,mixed>
     */
    public function open_taxonomy_to_rest($args, $taxonomy)
    {
        // A private taxonomy is not opened: that would list its terms to anyone. Its owner decides.
        if ($taxonomy === $this->taxonomy && ($args['public'] ?? true)) {
            $args['show_in_rest'] = true;
        }

        return $args;
    }

    /**
     * Register the meta for REST, or check the taxonomy is in it.
     */
    public function register(): void
    {
        if ('taxonomy' === $this->storage()) {
            $taxonomy = \get_taxonomy((string) $this->taxonomy);
            if (!$taxonomy || !$taxonomy->show_in_rest) {
                \_doing_it_wrong(
                    \esc_html(__CLASS__),
                    sprintf('The %s taxonomy must be in REST for its editor field. Declare the field before registering the taxonomy, or register it with show_in_rest. A taxonomy that is not public is never opened for you.', \esc_html((string) $this->taxonomy)),
                    '4.20.0'
                );
            }
            return;
        }

        // REST leaves meta out of a post type's response without this.
        \add_post_type_support($this->post_type, 'custom-fields');

        \register_post_meta($this->post_type, (string) $this->meta, array(
            'type'              => $this->meta_type(),
            'single'            => true,
            // Edit context only: the editor reads it there, and a public post's view would publish it.
            'show_in_rest'      => array('schema' => array('context' => array('edit'))),
            'sanitize_callback' => array($this, 'sanitize'),
            // A protected `_` key is denied by default; editing the post is the right bar.
            'auth_callback'     => static function ($allowed, $meta_key, $post_id) {
                return \current_user_can('edit_post', (int) $post_id);
            },
        ));
    }

    private function meta_type(): string
    {
        switch ($this->type) {
            case 'number':
            case 'media':
                return 'integer';
            case 'toggle':
                return 'boolean';
            default:
                return 'string';
        }
    }

    /**
     * Keep only what this field's type can hold.
     *
     * @param mixed $value
     * @return mixed
     */
    public function sanitize($value)
    {
        switch ($this->type) {
            case 'number':
                return (int) $value;
            case 'media':
                $id = \absint($value);
                // An id that is no attachment shows nothing, so it is no value.
                return $id && 'attachment' === \get_post_type($id) ? $id : 0;
            case 'toggle':
                return (bool) $value;
            case 'select':
                $value = (string) $value;
                return isset($this->options[$value]) ? $value : '';
            default:
                return \sanitize_text_field((string) $value);
        }
    }

    /**
     * Refuse a REST save that would publish without a required value, before anything is written.
     *
     * @param \stdClass|\WP_Error $prepared
     * @param \WP_REST_Request    $request
     * @return \stdClass|\WP_Error
     */
    public static function refuse_rest($prepared, $request)
    {
        if (\is_wp_error($prepared)) {
            return $prepared;
        }

        $post_id  = (int) ($prepared->ID ?? 0);
        $existing = $post_id ? \get_post($post_id) : null;
        $status   = (string) ($prepared->post_status ?? ($existing->post_status ?? 'draft'));
        $type     = (string) ($prepared->post_type ?? ($existing->post_type ?? ''));

        $refusal = self::judge($type, $status, $post_id, static function (self $field) use ($request) {
            if ('taxonomy' === $field->storage()) {
                $taxonomy = \get_taxonomy((string) $field->taxonomy);
                $base     = $taxonomy ? ($taxonomy->rest_base ?: $taxonomy->name) : (string) $field->taxonomy;
                return isset($request[$base]) ? array('value' => (array) $request[$base]) : null;
            }
            $meta = $request['meta'];
            return is_array($meta) && array_key_exists((string) $field->meta, $meta)
                ? array('value' => $meta[$field->meta])
                : null;
        });

        if (null === $refusal) {
            self::$rest_judged = array($type, $post_id);
            return $prepared;
        }

        return new \WP_Error(self::ERROR_CODE, implode(' ', $refusal['messages']), array(
            'status' => 400,
            'fields' => $refusal['fields'],
        ));
    }

    /**
     * @param mixed $response
     * @return mixed
     */
    public static function forget_rest_judgment($response)
    {
        self::$rest_judged = null;
        return $response;
    }

    /**
     * Store a non-REST save that would publish without a required value as a draft instead.
     *
     * @param array<string,mixed> $data
     * @param array<string,mixed> $postarr
     * @return array<string,mixed>
     */
    public static function demote_insert($data, $postarr)
    {
        // A REST write sets its terms and meta after this insert, so judging it here would read
        // the values it is about to replace. refuse_rest() judged the request already.
        $judged = self::$rest_judged;
        self::$rest_judged = null;
        if (array((string) ($data['post_type'] ?? ''), (int) ($postarr['ID'] ?? 0)) === $judged) {
            return $data;
        }

        $refusal = self::judge(
            (string) ($data['post_type'] ?? ''),
            (string) ($data['post_status'] ?? ''),
            (int) ($postarr['ID'] ?? 0),
            static function (self $field) use ($postarr) {
                if ('taxonomy' === $field->storage()) {
                    $taxonomy = \get_taxonomy((string) $field->taxonomy);
                    // wp_insert_post() drops tax_input a user cannot assign, so the stored terms stand.
                    if (!isset($postarr['tax_input'][$field->taxonomy]) || !$taxonomy || !\current_user_can($taxonomy->cap->assign_terms)) {
                        return null;
                    }
                    $terms = $postarr['tax_input'][$field->taxonomy];
                    // A non-hierarchical box posts a comma-separated string.
                    return array('value' => is_array($terms) ? $terms : explode(',', (string) $terms));
                }
                return isset($postarr['meta_input']) && is_array($postarr['meta_input']) && array_key_exists((string) $field->meta, $postarr['meta_input'])
                    ? array('value' => $postarr['meta_input'][$field->meta])
                    : null;
            }
        );

        if (null === $refusal) {
            return $data;
        }

        $data['post_status'] = 'draft';

        $user = \get_current_user_id();
        if ($user) {
            \set_transient(self::NOTICE_TRANSIENT . $user, $refusal['messages'], 60);
        }

        return $data;
    }

    /**
     * Each field of the post type that a publish would break, with its message.
     *
     * @param callable(self):(array{value:mixed}|null) $submitted The value a save carries for a field, or null when it carries none.
     * @return array{fields:string[],messages:string[]}|null
     */
    private static function judge(string $post_type, string $status, int $post_id, callable $submitted): ?array
    {
        if (!in_array($status, self::PUBLISHED, true)) {
            return null;
        }

        $fields   = array();
        $messages = array();

        foreach (self::for_post_type($post_type) as $field) {
            $carried = $submitted($field);
            $value   = null !== $carried ? $carried['value'] : $field->stored($post_id);

            if ('taxonomy' === $field->storage()) {
                $terms = $field->terms($value);
                if ('single_term' === $field->type && count($terms) > 1) {
                    $fields[]   = $field->key();
                    $messages[] = $field->multiple_message;
                    continue;
                }
                $empty = array() === $terms;
            } else {
                // Judge what will be stored: a value the sanitizer drops would publish the field empty.
                $empty = self::is_empty($field->sanitize($value));
            }

            if ($field->required && $empty) {
                $fields[]   = $field->key();
                $messages[] = $field->message;
            }
        }

        return array() === $fields ? null : array('fields' => $fields, 'messages' => $messages);
    }

    /**
     * @return mixed
     */
    private function stored(int $post_id)
    {
        if (!$post_id) {
            return 'taxonomy' === $this->storage() ? array() : null;
        }

        if ('taxonomy' === $this->storage()) {
            $terms = \wp_get_object_terms($post_id, (string) $this->taxonomy, array('fields' => 'ids'));
            return \is_wp_error($terms) ? array() : $terms;
        }

        return \get_post_meta($post_id, (string) $this->meta, true);
    }

    /**
     * The distinct terms a save would leave on the post, as core will apply them.
     *
     * Judging the raw submission let an id that is no term, or one term twice, pass as a choice
     * while core stored nothing, or one. A hierarchical taxonomy takes ids; a flat one takes names
     * too, and core creates a name it does not find, so a new name counts.
     *
     * @param mixed $value
     * @return array<int,int|string>
     */
    private function terms($value): array
    {
        $taxonomy     = (string) $this->taxonomy;
        $hierarchical = \is_taxonomy_hierarchical($taxonomy);
        $terms        = array();

        foreach ((array) $value as $term) {
            $term = is_string($term) ? trim($term) : $term;
            if ($hierarchical || is_int($term)) {
                $id = (int) $term;
                if ($id > 0 && \term_exists($id, $taxonomy)) {
                    $terms[$id] = $id;
                }
                continue;
            }
            if (is_string($term) && '' !== $term) {
                $found = \term_exists($term, $taxonomy);
                $key   = is_array($found) ? (int) $found['term_id'] : 'name:' . $term;
                $terms[$key] = $term;
            }
        }

        return array_values($terms);
    }

    /**
     * A required value counts as missing when it is blank, zero or off.
     *
     * Zero is "no value" because REST reports an unset integer meta as 0, and an unset media field is attachment 0.
     *
     * @param mixed $value
     */
    private static function is_empty($value): bool
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return null === $value || '' === $value || false === $value || 0 === $value || '0' === $value || array() === $value;
    }

    /**
     * Load the editor script on a screen editing a post type with declared fields.
     */
    public static function enqueue(): void
    {
        $screen    = \get_current_screen();
        $post_type = (string) ($screen->post_type ?? '');
        $fields    = self::for_post_type($post_type);

        if (array() === $fields) {
            return;
        }

        $handle = self::handle();
        $script = __DIR__ . '/assets/editor-fields.js';
        $style  = __DIR__ . '/assets/editor-fields.css';

        // No loading strategy: the script finds its config through document.currentScript, which a deferred script lacks.
        \wp_enqueue_script(
            $handle,
            \plugin_dir_url(__FILE__) . 'assets/editor-fields.js',
            array('wp-plugins', 'wp-editor', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-dom-ready', 'wp-i18n'),
            file_exists($script) ? (string) filemtime($script) : false,
            true
        );

        \wp_enqueue_style(
            $handle,
            \plugin_dir_url(__FILE__) . 'assets/editor-fields.css',
            // wp-theme carries the design tokens the invalid state reads; older cores fall back to a literal color.
            \wp_style_is('wp-theme', 'registered') ? array('wp-components', 'wp-theme') : array('wp-components'),
            file_exists($style) ? (string) filemtime($style) : false
        );

        \wp_add_inline_script(
            $handle,
            'window.wpSettingsEditorFields = window.wpSettingsEditorFields || {};'
                . 'window.wpSettingsEditorFields[' . \wp_json_encode($handle) . '] = '
                . \wp_json_encode(self::config($post_type), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) . ';',
            'before'
        );
    }

    /**
     * What the editor script needs for a post type's fields.
     *
     * @return array<string,mixed>
     */
    public static function config(string $post_type): array
    {
        $fields = array();

        foreach (self::for_post_type($post_type) as $field) {
            $rest_base = null;
            if ('taxonomy' === $field->storage()) {
                $taxonomy = \get_taxonomy((string) $field->taxonomy);
                if (!$taxonomy || !$taxonomy->show_in_rest) {
                    continue;
                }
                $rest_base = $taxonomy->rest_base ?: $taxonomy->name;
            }

            $options = array();
            foreach ($field->options as $value => $label) {
                $options[] = array('value' => (string) $value, 'label' => $label);
            }

            $fields[] = array(
                'key'       => $field->key(),
                'storage'   => $field->storage(),
                'restBase'  => $rest_base,
                'type'      => $field->type,
                'label'     => $field->label,
                'placement' => $field->placement,
                'panel'     => $field->panel,
                'required'  => $field->required,
                'options'   => $options,
                'help'      => $field->help,
                'message'   => $field->message,
            );
        }

        // Core's own words, so they read as core's controls do in every locale.
        return array(
            'errorCode' => self::ERROR_CODE,
            'postType'  => $post_type,
            'fields'    => $fields,
            'strings'   => array(
                'required' => \__('Required'),
                'none'     => \__('None'),
                'select'   => \__('Select'),
                'replace'  => \__('Replace'),
                'remove'   => \__('Remove'),
                'yes'      => \__('Yes'),
                'edit'     => \__('Edit %s'),
                'no'       => \__('No'),
            ),
        );
    }

    /**
     * Say why a classic publish was stored as a draft.
     */
    public static function print_notice(): void
    {
        $user = \get_current_user_id();
        if (!$user) {
            return;
        }

        $messages = \get_transient(self::NOTICE_TRANSIENT . $user);
        if (!is_array($messages) || array() === $messages) {
            return;
        }
        \delete_transient(self::NOTICE_TRANSIENT . $user);

        echo '<div class="notice notice-error"><p>' . \esc_html(implode(' ', array_map('strval', $messages))) . '</p></div>';
    }
}
