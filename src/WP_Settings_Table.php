<?php

namespace BGoewert\WP_Settings;

// If this file is called directly, abort.
if (!defined('ABSPATH')) {
    die;
}

// Protect against redeclaration errors.
if (class_exists('BGoewert\\WP_Settings\\WP_Settings_Table')) {
    return;
}

/**
 * Reusable settings table with modal editing and AJAX CRUD.
 */
class WP_Settings_Table
{
    /**
     * Table id.
     *
     * @var string
     */
    protected $id;

    /**
     * Tab slug to render in.
     *
     * @var string
     */
    protected $tab;

    /**
     * Where the table renders relative to its tab's settings form: 'before' or 'after'.
     *
     * @var string
     */
    protected $position;

    /**
     * Option name (without text domain prefix).
     *
     * @var string
     */
    protected $option;

    /**
     * Table title.
     *
     * @var string
     */
    protected $title;

    /**
     * Table description.
     *
     * @var string|null
     */
    protected $description;

    /**
     * Column definitions.
     *
     * @var array
     */
    protected $columns;

    /**
     * Field definitions (WP_Setting instances).
     *
     * @var WP_Setting[]
     */
    protected $fields;

    /**
     * Status definitions.
     *
     * @var array
     */
    protected $statuses;

    /**
     * Status key in each row.
     *
     * @var string
     */
    protected $status_key;

    /**
     * Required capability.
     *
     * @var string
     */
    protected $capability;

    /**
     * Plugin text domain.
     *
     * @var string
     */
    protected $text_domain;

    protected $logger;

    /**
     * Row id key in each row.
     *
     * @var string
     */
    protected $row_id_key;

    /**
     * Bulk actions list.
     *
     * @var array|null
     */
    protected $bulk_actions;

    /**
     * Whether to show individual status toggle buttons.
     *
     * @var bool
     */
    protected $show_status_toggle;

    /**
     * Row storage adapter, or null until it is resolved.
     *
     * @var WP_Settings_Table_Storage|null
     */
    protected $storage;

    /**
     * Adapter to build when the table resolves its own: 'option' or 'table'.
     *
     * Null when the consumer passed an adapter in, which is never replaced.
     *
     * @var string|null
     */
    protected $storage_type;

    /**
     * Whether the table lists rows without offering to change them.
     *
     * @var bool
     */
    protected $read_only;

    /**
     * Row keys the search box matches. Empty for no search box.
     *
     * @var string[]
     */
    protected $search_keys;

    /**
     * Select filters: row key => array('label' => ..., 'options' => value => label or a Closure).
     *
     * @var array
     */
    protected $filters;

    /**
     * Rows per page, or 0 to list every row.
     *
     * @var int
     */
    protected $per_page;

    /**
     * 'asc' for the adapter's order, 'desc' for its reverse.
     *
     * @var string
     */
    protected $order;

    /**
     * Request parameters the table's query controls own.
     */
    const QUERY_PARAMS = array('wps_search', 'wps_filter', 'wps_paged');

    /**
     * Unslashed query arguments of the admin page the table renders on.
     *
     * @var array
     */
    protected $page_source = array();

    /**
     * Whether the rows being rendered were narrowed by a search or filter.
     *
     * @var bool
     */
    protected $is_filtered = false;

    /**
     * Create a settings table.
     *
     * @param array $args Table configuration.
     */
    public function __construct(array $args)
    {
        $this->id          = $args['id'] ?? '';
        $this->tab         = $args['tab'] ?? '';
        $this->position    = ($args['position'] ?? '') === 'after' ? 'after' : 'before';
        $this->option      = $args['option'] ?? $this->id;
        $this->title       = $args['title'] ?? '';
        $this->description = $args['description'] ?? null;
        $this->columns     = $args['columns'] ?? array();
        $this->fields      = $args['fields'] ?? array();
        $this->statuses    = $args['statuses'] ?? array(
            'enabled' => array('label' => 'Enabled'),
            'disabled' => array('label' => 'Disabled'),
        );
        $this->status_key  = $args['status_key'] ?? 'enabled';
        $this->capability  = $args['capability'] ?? 'manage_options';
        $this->row_id_key  = $args['row_id_key'] ?? 'id';
        $this->bulk_actions = $args['bulk_actions'] ?? null;
        $this->show_status_toggle = $args['show_status_toggle'] ?? false;
        $this->read_only   = !empty($args['read_only']);
        $this->search_keys = array_values(array_filter(array_map('strval', (array) ($args['search'] ?? array())), 'strlen'));
        $this->filters     = is_array($args['filters'] ?? null) ? $args['filters'] : array();
        $this->per_page    = max(0, (int) ($args['per_page'] ?? 0));
        $this->order       = ($args['order'] ?? '') === 'desc' ? 'desc' : 'asc';

        $storage = $args['storage'] ?? 'option';

        if ($storage instanceof WP_Settings_Table_Storage) {
            $this->storage      = $storage;
            $this->storage_type = null;
        } else {
            $this->storage      = null;
            $this->storage_type = $storage === 'table' ? 'table' : 'option';
        }
    }

    /**
     * Set the text domain from the parent WP_Settings.
     *
     * @param string $text_domain Plugin text domain.
     */
    public function set_text_domain($text_domain)
    {
        $this->text_domain = $text_domain;

        // The option and table names carry the text domain, so an adapter this
        // table built for itself was built against the wrong name.
        if ($this->storage_type !== null) {
            $this->storage = null;
        }
    }

    /**
     * Create or upgrade the storage the table needs, for an activation hook.
     *
     * A no-op for the option adapter, which has no schema.
     */
    public function install_storage()
    {
        $storage = $this->get_storage();

        if (method_exists($storage, 'install')) {
            $storage->install();
        }
    }

    /**
     * Resolve the row storage adapter.
     *
     * Built on first use rather than in the constructor, because the name it
     * addresses is only known once set_text_domain() has run.
     *
     * @return WP_Settings_Table_Storage
     */
    protected function get_storage()
    {
        if ($this->storage === null) {
            $this->storage = $this->storage_type === 'table'
                ? new WP_Settings_Table_Custom_Table_Storage($this->get_option_name(), $this->status_key)
                : new WP_Settings_Table_Option_Storage($this->get_option_name(), $this->status_key);
        }

        return $this->storage;
    }

    public function set_logger($logger)
    {
        $this->logger = $logger;
    }

    /**
     * Initialize hooks.
     */
    public function init()
    {
        \add_action('wp_ajax_' . $this->get_ajax_action(), array($this, 'ajax_handler'));
    }

    /**
     * Check whether the table is assigned to a tab.
     *
     * @param string $tab Tab slug.
     * @return bool
     */
    public function handles_tab($tab)
    {
        return $this->tab === $tab;
    }

    /**
     * Where the table renders relative to its tab's settings form.
     *
     * @return string 'before' or 'after'.
     */
    public function get_position()
    {
        return $this->position;
    }

    /**
     * Render the table UI.
     *
     * @param string $page_slug Page slug for query args.
     * @param string $active_tab Active tab slug.
     */
    public function render($page_slug, $active_tab)
    {
        // A GET read that only narrows the list, so there is no nonce to check.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $this->page_source = \wp_unslash($_GET);

        $query  = $this->read_query($this->page_source);
        $result = $this->query($query);
        $rows   = $result['rows'];

        $notice = $this->get_notice_message();
        if ($notice) {
            echo '<div class="notice notice-success is-dismissible"><p>' . \esc_html($notice) . '</p></div>';
        }

        echo '<div class="wps-table" data-table-id="' . \esc_attr($this->id) . '" data-ajax-action="' . \esc_attr($this->get_ajax_action()) . '" data-ajax-nonce="' . \esc_attr($this->get_nonce()) . '">';
        echo '<h2>' . \esc_html($this->title) . '</h2>';
        if ($this->description) {
            echo '<p>' . \esc_html($this->description) . '</p>';
        }

        if (!$this->read_only) {
            echo '<button type="button" class="button button-primary wps-add-row">' . \esc_html__('Add New', 'wp-settings') . '</button>';
        }

        $this->render_query_form($query);

        // Outside the results region, so a refresh changes its text rather than
        // replacing it, which is what a screen reader announces.
        if ($this->has_query_controls()) {
            echo '<p class="wps-table-count" role="status">' . \esc_html($this->count_message($result['total'])) . '</p>';
        }

        echo '<div class="wps-table-results">';
        $this->render_results($result, $query, $page_slug, $active_tab);
        echo '</div>';

        if (!$this->read_only) {
            $edit_id  = isset($this->page_source['edit']) && is_scalar($this->page_source['edit']) ? \sanitize_text_field((string) $this->page_source['edit']) : '';
            $edit_row = $edit_id !== '' ? ($this->get_storage()->get_row($edit_id) ?? array()) : array();

            $this->render_modal();
            $this->render_fallback_form($edit_row, $rows);
            $this->render_data_script($rows);
        }

        echo '</div>';
    }

    /**
     * Whether the table renders a search box, filters or page links.
     *
     * @return bool
     */
    protected function has_query_controls()
    {
        return $this->search_keys !== array() || $this->filters !== array() || $this->per_page > 0;
    }

    /**
     * The query a request asks for, keeping only what the table declares.
     *
     * @param array $source Unslashed request data.
     * @return array
     */
    protected function read_query(array $source)
    {
        $search = '';
        if ($this->search_keys !== array() && isset($source['wps_search']) && is_scalar($source['wps_search'])) {
            $search = trim(\sanitize_text_field((string) $source['wps_search']));
        }

        $filters   = array();
        $requested = isset($source['wps_filter']) && is_array($source['wps_filter']) ? $source['wps_filter'] : array();

        foreach ($this->filters as $key => $filter) {
            if (!isset($requested[$key]) || !is_scalar($requested[$key])) {
                continue;
            }

            $value = \sanitize_text_field((string) $requested[$key]);

            if ($value !== '' && array_key_exists($value, $this->filter_options($filter))) {
                $filters[(string) $key] = $value;
            }
        }

        $page = isset($source['wps_paged']) && is_scalar($source['wps_paged']) ? \absint($source['wps_paged']) : 1;

        return array(
            'search'      => $search,
            'search_keys' => $this->search_keys,
            'filters'     => $filters,
            'page'        => max(1, $page),
            'per_page'    => $this->per_page,
            'order'       => $this->order,
        );
    }

    /**
     * One page of matching rows, the total, and the page actually listed.
     *
     * A page past the end lists the last page, so narrowing a search from page
     * 4 does not leave an empty table.
     *
     * @param array $query Query from read_query().
     * @return array `rows`, `total` and `page`.
     */
    protected function query(array $query)
    {
        $result = $this->fetch($query);
        $pages  = $this->per_page > 0 ? max(1, (int) ceil($result['total'] / $this->per_page)) : 1;

        if ($query['page'] > $pages) {
            $query['page'] = $pages;

            if ($result['total'] > 0) {
                $result = $this->fetch($query);
            }
        }

        $result['page'] = $query['page'];

        return $result;
    }

    /**
     * Ask the adapter for the query, or filter every row here when it cannot answer.
     *
     * @param array $query Query from read_query().
     * @return array `rows` and `total`.
     */
    protected function fetch(array $query)
    {
        $storage = $this->get_storage();

        if ($storage instanceof WP_Settings_Table_Queryable_Storage) {
            $answer = $storage->query_rows($query);

            if (is_array($answer) && isset($answer['rows']) && is_array($answer['rows'])) {
                return array(
                    'rows'  => $answer['rows'],
                    'total' => (int) ($answer['total'] ?? count($answer['rows'])),
                );
            }
        }

        return $this->filter_rows($storage->get_rows(), $query);
    }

    /**
     * Search, filter, order and page rows in PHP.
     *
     * @param array $rows  Rows keyed by id, in the adapter's order.
     * @param array $query Query from read_query().
     * @return array `rows` and `total`.
     */
    protected function filter_rows(array $rows, array $query)
    {
        $matched = array();

        foreach ($rows as $row_id => $row) {
            if (!is_array($row)) {
                continue;
            }

            if ($query['search'] !== '' && !$this->matches_search($row, $query['search_keys'], $query['search'])) {
                continue;
            }

            foreach ($query['filters'] as $key => $value) {
                if ($this->filter_value($row, $key) !== (string) $value) {
                    continue 2;
                }
            }

            $matched[$row_id] = $row;
        }

        if ($query['order'] === 'desc') {
            $matched = array_reverse($matched, true);
        }

        $total = count($matched);

        if ($query['per_page'] > 0) {
            $matched = array_slice($matched, ($query['page'] - 1) * $query['per_page'], $query['per_page'], true);
        }

        return array('rows' => $matched, 'total' => $total);
    }

    /**
     * Whether any of the keys holds the search text, ignoring case.
     *
     * @param array    $row    Row data.
     * @param string[] $keys   Row keys to search.
     * @param string   $search Search text.
     * @return bool
     */
    protected function matches_search(array $row, array $keys, $search)
    {
        foreach ($keys as $key) {
            $haystack = $this->stringify($row[$key] ?? '');

            $found = function_exists('mb_stripos') ? mb_stripos($haystack, $search) : stripos($haystack, $search);

            if ($found !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * A row's value for a filter, as the database adapter stores it.
     *
     * @param array  $row Row data.
     * @param string $key Row key.
     * @return string
     */
    protected function filter_value(array $row, $key)
    {
        $value = $row[$key] ?? '';

        // The status column holds the normalized key, so compare the same here.
        if ($key === $this->status_key && is_bool($value)) {
            return $value ? 'enabled' : 'disabled';
        }

        return $this->stringify($value);
    }

    /**
     * A row value as text: arrays joined by ', ', booleans as MySQL stores them.
     *
     * @param mixed $value Row value.
     * @return string
     */
    protected function stringify($value)
    {
        if (is_array($value)) {
            return implode(', ', array_map(array($this, 'stringify'), array_filter($value, 'is_scalar')));
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A filter's options, resolved from a closure when it gave one.
     *
     * @param array $filter Filter config.
     * @return array Value => label.
     */
    protected function filter_options($filter)
    {
        $options = is_array($filter) ? ($filter['options'] ?? array()) : array();

        if ($options instanceof \Closure) {
            $options = $options();
        }

        return is_array($options) ? $options : array();
    }

    /**
     * "3 items", for the status line.
     *
     * @param int $total Matching rows.
     * @return string
     */
    protected function count_message($total)
    {
        /* translators: %s: number of rows */
        return sprintf(\_n('%s item', '%s items', $total, 'wp-settings'), \number_format_i18n($total));
    }

    /**
     * The current page's query arguments, less the ones the table's controls own.
     *
     * Carried by the search form and the page links, so a page registered under
     * a custom post type's menu keeps its post_type (#29).
     *
     * @return array
     */
    protected function page_args()
    {
        $drop = array_merge(self::QUERY_PARAMS, array('wps_table', 'saved', 'deleted', 'edit'));
        $args = array();

        foreach ($this->page_source as $key => $value) {
            if (!is_string($key) || in_array($key, $drop, true) || !is_scalar($value)) {
                continue;
            }

            $args[$key] = \sanitize_text_field((string) $value);
        }

        return $args;
    }

    /**
     * Link to a page of the current query.
     *
     * Relative, so it resolves against the admin page whether it was rendered
     * there or returned by the AJAX handler.
     *
     * @param array $query Query from read_query().
     * @param int   $page  Page number.
     * @return string
     */
    protected function page_url(array $query, $page)
    {
        $args = $this->page_args();

        if ($query['search'] !== '') {
            $args['wps_search'] = $query['search'];
        }

        if ($query['filters'] !== array()) {
            $args['wps_filter'] = $query['filters'];
        }

        $args['wps_paged'] = (int) $page;

        return '?' . http_build_query($args);
    }

    /**
     * Render the search box and filters as a GET form, so they work without JavaScript.
     *
     * @param array $query Query from read_query().
     */
    protected function render_query_form(array $query)
    {
        if ($this->search_keys === array() && $this->filters === array()) {
            return;
        }

        echo '<form method="get" class="wps-table-query" role="search">';

        foreach ($this->page_args() as $key => $value) {
            echo '<input type="hidden" name="' . \esc_attr($key) . '" value="' . \esc_attr($value) . '">';
        }

        if ($this->search_keys !== array()) {
            $search_id = $this->control_id('wps-search-' . $this->id);
            echo '<span class="wps-table-query-field">';
            echo '<label for="' . \esc_attr($search_id) . '">' . \esc_html__('Search', 'wp-settings') . '</label> ';
            echo '<input type="search" class="wps-table-search" id="' . \esc_attr($search_id) . '" name="wps_search" value="' . \esc_attr($query['search']) . '">';
            echo '</span>';
        }

        foreach ($this->filters as $key => $filter) {
            $filter_id = $this->control_id('wps-filter-' . $this->id . '-' . $key);
            $selected  = $query['filters'][(string) $key] ?? '';

            echo '<span class="wps-table-query-field">';
            echo '<label for="' . \esc_attr($filter_id) . '">' . \esc_html($filter['label'] ?? ucfirst((string) $key)) . '</label> ';
            echo '<select class="wps-table-filter" id="' . \esc_attr($filter_id) . '" name="wps_filter[' . \esc_attr($key) . ']">';
            echo '<option value="">' . \esc_html__('All', 'wp-settings') . '</option>';
            foreach ($this->filter_options($filter) as $value => $label) {
                echo '<option value="' . \esc_attr($value) . '" ' . \selected((string) $value, $selected, false) . '>' . \esc_html($label) . '</option>';
            }
            echo '</select>';
            echo '</span>';
        }

        echo '<button type="submit" class="button">' . \esc_html__('Filter', 'wp-settings') . '</button>';
        echo '</form>';
    }

    /**
     * Render the rows and page links: the region a refresh replaces.
     *
     * @param array  $result     Result from query().
     * @param array  $query      Query from read_query().
     * @param string $page_slug  Page slug.
     * @param string $active_tab Active tab.
     */
    protected function render_results(array $result, array $query, $page_slug, $active_tab)
    {
        $this->is_filtered = $query['search'] !== '' || $query['filters'] !== array();

        $this->render_table_form($result['rows'], $page_slug, $active_tab);
        $this->render_pagination($result, $query);
    }

    /**
     * Render previous, next, first and last page links.
     *
     * @param array $result Result from query().
     * @param array $query  Query from read_query().
     */
    protected function render_pagination(array $result, array $query)
    {
        if ($this->per_page <= 0) {
            return;
        }

        $page  = (int) $result['page'];
        $pages = max(1, (int) ceil($result['total'] / $this->per_page));

        /* translators: %s: table title */
        $label = sprintf(__('%s pages', 'wp-settings'), $this->title !== '' ? $this->title : $this->id);

        echo '<nav class="wps-table-pagination" aria-label="' . \esc_attr($label) . '">';

        if ($page > 1) {
            $this->render_page_link($query, 1, __('First page', 'wp-settings'), '&laquo;');
            $this->render_page_link($query, $page - 1, __('Previous page', 'wp-settings'), '&lsaquo;', 'prev');
        }

        /* translators: 1: current page, 2: number of pages */
        echo ' <span class="wps-table-page">' . \esc_html(sprintf(__('Page %1$s of %2$s', 'wp-settings'), \number_format_i18n($page), \number_format_i18n($pages))) . '</span> ';

        if ($page < $pages) {
            $this->render_page_link($query, $page + 1, __('Next page', 'wp-settings'), '&rsaquo;', 'next');
            $this->render_page_link($query, $pages, __('Last page', 'wp-settings'), '&raquo;');
        }

        echo '</nav>';
    }

    /**
     * Render one page link: a glyph for sight, its name for screen readers.
     *
     * @param array       $query Query from read_query().
     * @param int         $page  Target page.
     * @param string      $label Accessible name.
     * @param string      $glyph HTML entity shown.
     * @param string|null $rel   Link relation.
     */
    protected function render_page_link(array $query, $page, $label, $glyph, $rel = null)
    {
        echo '<a class="button wps-table-page-link" href="' . \esc_url($this->page_url($query, $page)) . '" data-page="' . \esc_attr($page) . '"'
            . ($rel !== null ? ' rel="' . \esc_attr($rel) . '"' : '') . '>'
            . '<span class="screen-reader-text">' . \esc_html($label) . '</span>'
            . '<span aria-hidden="true">' . $glyph . '</span>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed entity.
            . '</a> ';
    }

    /**
     * What the `query` AJAX subaction answers: the results region and the count.
     *
     * @param array $source Unslashed request data.
     * @return array
     */
    protected function query_response(array $source)
    {
        // Page links are built from the admin page's arguments, which the
        // script keeps current in the URL the request is sent from.
        $this->page_source = array();
        $referer = \wp_get_referer();
        if (is_string($referer) && $referer !== '') {
            parse_str((string) parse_url($referer, PHP_URL_QUERY), $this->page_source);
        }

        $query  = $this->read_query($source);
        $result = $this->query($query);

        $page_slug = isset($this->page_source['page']) && is_scalar($this->page_source['page'])
            ? \sanitize_text_field((string) $this->page_source['page'])
            : (string) $this->text_domain;

        ob_start();
        $this->render_results($result, $query, $page_slug, $this->tab);
        $html = (string) ob_get_clean();

        $response = array(
            'html'    => $html,
            'message' => $this->count_message($result['total']),
            'total'   => $result['total'],
            'page'    => $result['page'],
        );

        // The modal edits from these, so they have to follow the list.
        if (!$this->read_only) {
            $response['rows'] = $result['rows'];
        }

        return $response;
    }

    /**
     * Handle non-AJAX submissions.
     *
     * @param string $active_tab Active tab slug.
     */
    public function handle_post($active_tab)
    {
        if ($this->read_only || $this->tab !== $active_tab) {
            return;
        }

        if (!isset($_POST['wps_table_id']) || $_POST['wps_table_id'] !== $this->id) {
            return;
        }

        if (!isset($_POST['wps_table_nonce']) || !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['wps_table_nonce'])), $this->get_nonce_action())) {
            return;
        }

        if (!\current_user_can($this->capability)) {
            return;
        }

        $action = isset($_POST['wps_table_action']) ? \sanitize_key(\wp_unslash($_POST['wps_table_action'])) : '';

        switch ($action) {
            case 'save':
                $this->handle_save($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row saved', array('table' => $this->id, 'tab' => $this->tab));
                }
                $this->redirect_with_notice('saved');
                break;
            case 'delete':
                $this->handle_delete($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row deleted', array('table' => $this->id, 'tab' => $this->tab));
                }
                $this->redirect_with_notice('deleted');
                break;
            case 'toggle':
                $this->handle_toggle($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row toggled', array('table' => $this->id, 'tab' => $this->tab));
                }
                $this->redirect_with_notice('saved');
                break;
            case 'bulk':
                $this->handle_bulk($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table bulk action applied', array('table' => $this->id, 'tab' => $this->tab, 'action' => \sanitize_key(\wp_unslash($_POST['bulk_action'] ?? ''))));
                }
                $this->redirect_with_notice('saved');
                break;
        }
    }

    /**
     * AJAX handler for table actions.
     */
    public function ajax_handler()
    {
        if (!isset($_POST['nonce']) || !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['nonce'])), $this->get_nonce_action())) {
            if ($this->logger !== null) {
                $this->logger->warning('Settings table AJAX request rejected for invalid nonce', array('table' => $this->id));
            }
            \wp_send_json_error(array('message' => __('Invalid nonce', 'wp-settings')));
            return;
        }

        if (!\current_user_can($this->capability)) {
            if ($this->logger !== null) {
                $this->logger->warning('Settings table AJAX request rejected for insufficient permissions', array('table' => $this->id));
            }
            \wp_send_json_error(array('message' => __('Insufficient permissions', 'wp-settings')));
            return;
        }

        $subaction = isset($_POST['subaction']) ? \sanitize_key(\wp_unslash($_POST['subaction'])) : '';

        if ($subaction === 'query') {
            \wp_send_json_success($this->query_response(\wp_unslash($_POST)));
            return;
        }

        // Hiding the controls is not access control.
        if ($this->read_only) {
            if ($this->logger !== null) {
                $this->logger->warning('Settings table AJAX write rejected for a read-only table', array('table' => $this->id, 'subaction' => $subaction));
            }
            \wp_send_json_error(array('message' => __('This table is read-only', 'wp-settings')));
            return;
        }

        switch ($subaction) {
            case 'save':
                $row_id = $this->handle_save($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row saved via AJAX', array('table' => $this->id, 'row_id' => $row_id));
                }
                \wp_send_json_success(array('row_id' => $row_id));
                break;
            case 'delete':
                $this->handle_delete($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row deleted via AJAX', array('table' => $this->id));
                }
                \wp_send_json_success();
                break;
            case 'toggle':
                $this->handle_toggle($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row toggled via AJAX', array('table' => $this->id));
                }
                \wp_send_json_success();
                break;
            case 'toggle_status':
                $this->handle_toggle_status($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table row status changed via AJAX', array('table' => $this->id));
                }
                \wp_send_json_success();
                break;
            case 'bulk':
                $this->handle_bulk($_POST);
                if ($this->logger !== null) {
                    $this->logger->info('Settings table bulk action applied via AJAX', array('table' => $this->id, 'action' => \sanitize_key(\wp_unslash($_POST['bulk_action'] ?? ''))));
                }
                \wp_send_json_success();
                break;
        }

        if ($this->logger !== null) {
            $this->logger->warning('Settings table AJAX request rejected for unknown action', array('table' => $this->id, 'subaction' => $subaction));
        }
        \wp_send_json_error(array('message' => __('Unknown action', 'wp-settings')));
    }

    /**
     * Save or update a row.
     *
     * @param array $data Raw request data.
     * @return string Row id.
     */
    protected function handle_save(array $data)
    {
        $row_id = isset($data['row_id']) ? \sanitize_text_field(\wp_unslash($data['row_id'])) : '';

        $row = $this->sanitize_row($data);

        if (empty($row_id)) {
            $row_id = $this->generate_row_id($row);
        }

        $row[$this->row_id_key] = $row_id;

        $this->get_storage()->save_row($row_id, $row);

        return $row_id;
    }

    /**
     * Delete a row.
     *
     * @param array $data Raw request data.
     */
    protected function handle_delete(array $data)
    {
        $row_id = isset($data['row_id']) ? \sanitize_text_field(\wp_unslash($data['row_id'])) : '';

        if ($row_id) {
            $this->get_storage()->delete_row($row_id);
        }
    }

    /**
     * Toggle a row status.
     *
     * @param array $data Raw request data.
     */
    protected function handle_toggle(array $data)
    {
        $row_id = isset($data['row_id']) ? \sanitize_text_field(\wp_unslash($data['row_id'])) : '';

        if (!$row_id) {
            return;
        }

        $storage = $this->get_storage();
        $row = $storage->get_row($row_id);

        if ($row === null) {
            return;
        }

        $target = $this->normalize_status($row) === 'enabled' ? 'disabled' : 'enabled';

        $storage->set_row_status($row_id, $this->status_value_for($target, $row));
    }

    /**
     * Toggle a row status to a specific target status.
     *
     * @param array $data Raw request data.
     */
    protected function handle_toggle_status(array $data)
    {
        $row_id = isset($data['row_id']) ? \sanitize_text_field(\wp_unslash($data['row_id'])) : '';
        $target_status = isset($data['target_status']) ? \sanitize_key(\wp_unslash($data['target_status'])) : '';

        if (!$row_id || !$this->is_valid_status($target_status)) {
            return;
        }

        $storage = $this->get_storage();
        $row = $storage->get_row($row_id);

        if ($row === null) {
            return;
        }

        $storage->set_row_status($row_id, $this->status_value_for($target_status, $row));
    }

    /**
     * Handle bulk actions.
     *
     * @param array $data Raw request data.
     */
    protected function handle_bulk(array $data)
    {
        $action = isset($data['bulk_action']) ? \sanitize_key(\wp_unslash($data['bulk_action'])) : '';
        $selected = isset($data['selected']) ? (array) $data['selected'] : array();
        $selected = array_map('\sanitize_text_field', array_map('\wp_unslash', $selected));

        if (empty($selected) || empty($action)) {
            return;
        }

        $storage = $this->get_storage();

        if ($action === 'delete') {
            foreach ($selected as $row_id) {
                $storage->delete_row($row_id);
            }
            return;
        }

        if ($this->is_valid_status($action)) {
            foreach ($selected as $row_id) {
                $row = $storage->get_row($row_id);
                if ($row === null) {
                    continue;
                }
                $storage->set_row_status($row_id, $this->status_value_for($action, $row));
            }
        }
    }

    /**
     * Sanitize a row using field definitions.
     *
     * @param array $data Raw request data.
     * @return array
     */
    protected function sanitize_row(array $data)
    {
        $row = array();

        foreach ($this->fields as $field) {
            // Handle fieldset and advanced fields with children.
            if (($field->type === 'fieldset' || $field->type === 'advanced') && !empty($field->children)) {
                foreach ($field->children as $child) {
                    $field_name = $child->name;
                    $raw_value = isset($data[$field_name]) ? \wp_unslash($data[$field_name]) : null;

                    if ($child->type === 'checkbox') {
                        $row[$field_name] = !empty($raw_value) && $raw_value !== '0' && $raw_value !== 0;
                        continue;
                    }

                    $row[$field_name] = $child->sanitize_value($raw_value);
                }
            } else {
                // Regular field sanitization.
                $field_name = $field->name;
                $raw_value = isset($data[$field_name]) ? \wp_unslash($data[$field_name]) : null;

                if ($field->type === 'checkbox') {
                    $row[$field_name] = !empty($raw_value) && $raw_value !== '0' && $raw_value !== 0;
                    continue;
                }

                $row[$field_name] = $field->sanitize_value($raw_value);
            }
        }

        if (!isset($row[$this->status_key])) {
            $row[$this->status_key] = $this->status_value_for('enabled', $row);
        }

        return $row;
    }

    /**
     * Render the table and bulk actions form.
     *
     * @param array  $rows       Table rows.
     * @param string $page_slug  Page slug.
     * @param string $active_tab Active tab.
     */
    protected function render_table_form(array $rows, $page_slug, $active_tab)
    {
        if (!$this->read_only) {
            echo '<form method="post" class="wps-table-form">';
            \wp_nonce_field($this->get_nonce_action(), 'wps_table_nonce');
            echo '<input type="hidden" name="wps_table_id" value="' . \esc_attr($this->id) . '">';

            $this->render_bulk_actions();
        }

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        if (!$this->read_only) {
            $select_all_id = $this->control_id('wps-select-all-' . $this->id);
            echo '<td class="check-column"><label class="screen-reader-text" for="' . \esc_attr($select_all_id) . '">' . \esc_html__('Select all', 'wp-settings') . '</label><input type="checkbox" class="wps-select-all" id="' . \esc_attr($select_all_id) . '"></td>';
        }
        foreach ($this->columns as $column) {
            $label = $column['label'] ?? '';
            $key = $column['key'] ?? '';
            // Sorting in the browser would order only the page on screen.
            $sort = $this->per_page > 0 ? '' : ' data-sort-key="' . \esc_attr($key) . '"';
            echo '<th scope="col"' . $sort . '>' . \esc_html($label) . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $sort is escaped above.
        }
        if (!$this->read_only) {
            echo '<th scope="col">' . \esc_html__('Actions', 'wp-settings') . '</th>';
        }
        echo '</tr></thead>';

        echo '<tbody>';
        if (empty($rows)) {
            $colspan = count($this->columns) + ($this->read_only ? 0 : 2);
            echo '<tr><td colspan="' . \esc_attr($colspan) . '" style="text-align:center;padding:20px;">';
            if ($this->is_filtered) {
                echo \esc_html__('No items match your search.', 'wp-settings');
            } elseif ($this->read_only) {
                echo \esc_html__('No items found.', 'wp-settings');
            } else {
                echo \esc_html__('No items found. Click "Add New" to create one.', 'wp-settings');
            }
            echo '</td></tr>';
        } else {
            foreach ($rows as $row_id => $row) {
                echo '<tr data-row-id="' . \esc_attr($row_id) . '">';
                if (!$this->read_only) {
                    $select_id = $this->control_id('wps-select-' . $this->id . '-' . $row_id);
                    /* translators: %s: row name */
                    $select_label = sprintf(__('Select %s', 'wp-settings'), $this->get_row_label($row, $row_id));
                    echo '<th scope="row" class="check-column"><label class="screen-reader-text" for="' . \esc_attr($select_id) . '">' . \esc_html($select_label) . '</label><input type="checkbox" name="selected[]" id="' . \esc_attr($select_id) . '" value="' . \esc_attr($row_id) . '"></th>';
                }
                foreach ($this->columns as $column) {
                    $cell = $this->render_cell($column, $row, $row_id);
                    // render_cell() escapes stored values; a column's render callback returns HTML by contract.
                    echo '<td>' . $cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                }
                if ($this->read_only) {
                    echo '</tr>';
                    continue;
                }
                echo '<td class="wps-actions">';
                $edit_url = '?page=' . rawurlencode($page_slug) . '&tab=' . rawurlencode($active_tab) . '&edit=' . rawurlencode($row_id);
                echo '<a href="' . \esc_url($edit_url) . '" class="button wps-edit-row" data-row-id="' . \esc_attr($row_id) . '">' . \esc_html__('Edit', 'wp-settings') . '</a> ';

                // Show status toggle button if enabled.
                if ($this->show_status_toggle) {
                    $current_status = $this->normalize_status($row);
                    $is_enabled = ($current_status === 'enabled');
                    $toggle_text = $is_enabled ? __('Disable', 'wp-settings') : __('Enable', 'wp-settings');
                    $target_status = $is_enabled ? 'disabled' : 'enabled';
                    echo '<button type="button" class="button wps-toggle-status" data-row-id="' . \esc_attr($row_id) . '" data-target-status="' . \esc_attr($target_status) . '">' . \esc_html($toggle_text) . '</button> ';
                }

                echo '<button type="button" class="button wps-delete-row" data-row-id="' . \esc_attr($row_id) . '" data-row-action="delete">' . \esc_html__('Delete', 'wp-settings') . '</button>';
                echo '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody>';
        echo '</table>';

        if (!$this->read_only) {
            echo '</form>';
        }
    }

    /**
     * Render bulk actions controls.
     */
    protected function render_bulk_actions()
    {
        $actions = $this->get_bulk_actions();

        echo '<div class="wps-bulk-actions">';
        echo '<select name="bulk_action" class="wps-bulk-action-select">';
        echo '<option value="">' . \esc_html__('Bulk actions', 'wp-settings') . '</option>';
        foreach ($actions as $action_key => $action_label) {
            echo '<option value="' . \esc_attr($action_key) . '">' . \esc_html($action_label) . '</option>';
        }
        echo '</select>';
        echo '<button type="submit" class="button wps-bulk-apply" name="wps_table_action" value="bulk">' . \esc_html__('Apply', 'wp-settings') . '</button>';
        echo '</div>';
    }

    /**
     * Render a cell value based on column config.
     *
     * @param array $column Column config.
     * @param array $row    Row data.
     * @return string
     */
    protected function render_cell(array $column, array $row, $row_id)
    {
        if (isset($column['render']) && is_callable($column['render'])) {
            return (string) call_user_func($column['render'], $row);
        }

        if (isset($column['type']) && $column['type'] === 'status') {
            return $this->render_status_cell($row, $row_id);
        }

        $key = $column['field'] ?? ($column['key'] ?? '');
        $value = isset($row[$key]) ? $row[$key] : '';

        if (is_array($value)) {
            $value = implode(', ', $value);
        }

        return \esc_html($value);
    }

    /**
     * Name a row for its select checkbox: the first non-status column's value, else the row id.
     *
     * Status columns are skipped because every row shares their few values.
     *
     * @param array      $row    Row data.
     * @param string|int $row_id Row id.
     * @return string
     */
    protected function get_row_label(array $row, $row_id)
    {
        foreach ($this->columns as $column) {
            if (($column['type'] ?? '') === 'status') {
                continue;
            }

            $key = $column['field'] ?? ($column['key'] ?? '');
            $value = $row[$key] ?? '';
            $value = is_array($value) ? implode(', ', $value) : (string) $value;

            if (trim($value) !== '') {
                return $value;
            }
        }

        return (string) $row_id;
    }

    /**
     * Make an element id from parts a consumer chose, which may hold whitespace.
     *
     * @param string $id Raw id.
     * @return string
     */
    protected function control_id($id)
    {
        return preg_replace('/\s+/', '-', $id);
    }

    /**
     * Render the status cell.
     *
     * @param array $row Row data.
     * @return string
     */
    protected function render_status_cell(array $row, $row_id)
    {
        $status = $this->normalize_status($row);
        $label = $this->statuses[$status]['label'] ?? ucfirst($status);
        $class = $this->statuses[$status]['class'] ?? $status;

        if (!$this->read_only && $this->is_valid_status('enabled') && $this->is_valid_status('disabled')) {
            $toggle_button = '<button type="button" class="wps-status-toggle" data-row-id="' . \esc_attr($row_id) . '">' . \esc_html($label) . '</button>';
        } else {
            $toggle_button = \esc_html($label);
        }

        return '<span class="wps-status ' . \esc_attr($class) . '">' . $toggle_button . '</span>';
    }

    /**
     * Render the modal form.
     */
    protected function render_modal()
    {
        echo '<div class="wps-modal wps-modal-hidden">';
        echo '<div class="wps-modal-content">';
        echo '<div class="wps-modal-header">';
        echo '<h2 class="wps-modal-title">' . \esc_html__('Add Item', 'wp-settings') . '</h2>';
        echo '<button type="button" class="wps-modal-close" aria-label="' . \esc_attr__('Close', 'wp-settings') . '">&times;</button>';
        echo '</div>';
        echo '<form class="wps-modal-form">';
        echo '<input type="hidden" name="row_id" value="">';
        echo '<table class="form-table">';

        foreach ($this->fields as $field) {
            // Handle fieldset fields with children.
            if ($field->type === 'fieldset' && !empty($field->children)) {
                echo '<tr><td colspan="2">';
                echo '<fieldset style="border: 1px solid #ddd; padding: 15px; margin: 20px 0; border-radius: 4px;">';
                echo '<legend style="padding: 0 10px; font-weight: 600;">' . \esc_html($field->title) . '</legend>';

                if ($field->description) {
                    echo '<p class="description">' . \esc_html($field->description) . '</p>';
                }

                // Render children inside fieldset.
                foreach ($field->children as $child) {
                    echo '<div style="margin: 10px 0;" ';
                    $this->render_field_attrs($child);
                    echo '>';
                    echo '<label for="' . \esc_attr($child->name) . '" style="display: block; font-weight: 600; margin-bottom: 5px;">' . \esc_html($child->title) . '</label>';
                    $child->render_unbound(null, $child->name, $child->name);
                    echo '</div>';
                }

                echo '</fieldset>';
                echo '</td></tr>';
            } elseif ($field->type === 'advanced' && !empty($field->children)) {
                // Handle advanced fields with children.
                $collapsed = $field->args['collapsed'] ?? true;

                echo '<tr><td colspan="2">';
                echo '<details style="margin-top: 20px; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;"';
                echo $collapsed ? '>' : ' open>';
                echo '<summary style="cursor: pointer; font-weight: 600; font-size: 14px;">' . \esc_html($field->title) . '</summary>';
                echo '<div style="margin-top: 15px; padding-left: 10px;">';

                if ($field->description) {
                    echo '<p class="description">' . \esc_html($field->description) . '</p>';
                }

                // Render children inside advanced field.
                foreach ($field->children as $child) {
                    echo '<div style="margin: 10px 0;" ';
                    $this->render_field_attrs($child);
                    echo '>';
                    echo '<label for="' . \esc_attr($child->name) . '" style="display: block; font-weight: 600; margin-bottom: 5px;">' . \esc_html($child->title) . '</label>';
                    $child->render_unbound(null, $child->name, $child->name);
                    echo '</div>';
                }

                echo '</div></details>';
                echo '</td></tr>';
            } else {
                // Regular field rendering.
                echo '<tr ';
                $this->render_field_attrs($field);
                echo '>';
                echo '<th scope="row"><label for="' . \esc_attr($field->name) . '">' . \esc_html($field->title) . '</label></th>';
                echo '<td>';
                $field->render_unbound(null, $field->name, $field->name);
                echo '</td>';
                echo '</tr>';
            }
        }

        echo '</table>';
        echo '<p class="submit">';
        echo '<button type="submit" class="button button-primary">' . \esc_html__('Save', 'wp-settings') . '</button>';
        echo '<button type="button" class="button wps-modal-cancel">' . \esc_html__('Cancel', 'wp-settings') . '</button>';
        echo '</p>';
        echo '</form>';
        echo '</div>';
        echo '</div>';
    }

    /**
     * Print the data attributes the conditional-field script finds a field's row by.
     *
     * @param WP_Setting $field Field or child field.
     */
    private function render_field_attrs($field): void
    {
        echo 'data-field="' . \esc_attr($field->name) . '"';
        if ($field->has_conditions()) {
            echo ' data-conditions="' . \esc_attr($field->get_conditions_json()) . '"';
        }
    }

    /**
     * Render non-JS fallback form.
     *
     * @param array $edit_row Row data for editing.
     * @param array $rows     All rows.
     */
    protected function render_fallback_form(array $edit_row, array $rows)
    {
        echo '<div class="wps-fallback-form">';
        echo '<h3>' . \esc_html__('Add / Edit Item', 'wp-settings') . '</h3>';
        echo '<form method="post">';
        \wp_nonce_field($this->get_nonce_action(), 'wps_table_nonce');
        echo '<input type="hidden" name="wps_table_id" value="' . \esc_attr($this->id) . '">';
        echo '<input type="hidden" name="wps_table_action" value="save">';
        echo '<input type="hidden" name="row_id" value="' . \esc_attr($edit_row[$this->row_id_key] ?? '') . '">';
        echo '<table class="form-table">';

        foreach ($this->fields as $field) {
            // Handle fieldset fields with children.
            if ($field->type === 'fieldset' && !empty($field->children)) {
                echo '<tr><td colspan="2">';
                echo '<fieldset style="border: 1px solid #ddd; padding: 15px; margin: 20px 0; border-radius: 4px;">';
                echo '<legend style="padding: 0 10px; font-weight: 600;">' . \esc_html($field->title) . '</legend>';

                if ($field->description) {
                    echo '<p class="description">' . \esc_html($field->description) . '</p>';
                }

                // Render children inside fieldset.
                foreach ($field->children as $child) {
                    $value = $edit_row[$child->name] ?? null;
                    echo '<div style="margin: 10px 0;" ';
                    $this->render_field_attrs($child);
                    echo '>';
                    echo '<label for="' . \esc_attr($child->name) . '" style="display: block; font-weight: 600; margin-bottom: 5px;">' . \esc_html($child->title) . '</label>';
                    $child->render_unbound($value, $child->name, $child->name);
                    echo '</div>';
                }

                echo '</fieldset>';
                echo '</td></tr>';
            } elseif ($field->type === 'advanced' && !empty($field->children)) {
                // Handle advanced fields with children.
                $collapsed = $field->args['collapsed'] ?? true;

                echo '<tr><td colspan="2">';
                echo '<details style="margin-top: 20px; padding: 15px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px;"';
                echo $collapsed ? '>' : ' open>';
                echo '<summary style="cursor: pointer; font-weight: 600; font-size: 14px;">' . \esc_html($field->title) . '</summary>';
                echo '<div style="margin-top: 15px; padding-left: 10px;">';

                if ($field->description) {
                    echo '<p class="description">' . \esc_html($field->description) . '</p>';
                }

                // Render children inside advanced field.
                foreach ($field->children as $child) {
                    $value = $edit_row[$child->name] ?? null;
                    echo '<div style="margin: 10px 0;" ';
                    $this->render_field_attrs($child);
                    echo '>';
                    echo '<label for="' . \esc_attr($child->name) . '" style="display: block; font-weight: 600; margin-bottom: 5px;">' . \esc_html($child->title) . '</label>';
                    $child->render_unbound($value, $child->name, $child->name);
                    echo '</div>';
                }

                echo '</div></details>';
                echo '</td></tr>';
            } else {
                // Regular field rendering.
                $value = $edit_row[$field->name] ?? null;
                echo '<tr ';
                $this->render_field_attrs($field);
                echo '>';
                echo '<th scope="row"><label for="' . \esc_attr($field->name) . '">' . \esc_html($field->title) . '</label></th>';
                echo '<td>';
                $field->render_unbound($value, $field->name, $field->name);
                echo '</td>';
                echo '</tr>';
            }
        }

        echo '</table>';
        echo '<p class="submit"><button type="submit" class="button button-primary">' . \esc_html__('Save', 'wp-settings') . '</button></p>';
        echo '</form>';

        if (!empty($rows)) {
            echo '<h3>' . \esc_html__('Delete Item', 'wp-settings') . '</h3>';
            echo '<form method="post">';
            \wp_nonce_field($this->get_nonce_action(), 'wps_table_nonce');
            echo '<input type="hidden" name="wps_table_id" value="' . \esc_attr($this->id) . '">';
            echo '<input type="hidden" name="wps_table_action" value="delete">';
            echo '<select name="row_id">';
            foreach ($rows as $row_id => $row) {
                $label = $row['name'] ?? $row_id;
                echo '<option value="' . \esc_attr($row_id) . '">' . \esc_html($label) . '</option>';
            }
            echo '</select> ';
            echo '<button type="submit" class="button">' . \esc_html__('Delete', 'wp-settings') . '</button>';
            echo '</form>';
        }

        echo '</div>';
    }

    /**
     * Render data for JavaScript usage.
     *
     * @param array $rows Rows data.
     */
    protected function render_data_script(array $rows)
    {
        // Build field conditions map for JavaScript.
        $field_conditions = array();
        foreach ($this->fields as $field) {
            if ($field->has_conditions()) {
                $field_conditions[$field->name] = $field->conditions;
            }
        }

        $payload = array(
            'rows' => $rows,
            'status_key' => $this->status_key,
            'statuses' => $this->statuses,
            'field_conditions' => $field_conditions,
        );

        echo '<script type="text/javascript">';
        echo 'window.wpsSettingsTables = window.wpsSettingsTables || {};';
        echo 'window.wpsSettingsTables[' . \wp_json_encode($this->id) . '] = ' . \wp_json_encode($payload) . ';';
        echo '</script>';
    }

    /**
     * Get bulk actions list.
     *
     * @return array
     */
    protected function get_bulk_actions()
    {
        if (is_array($this->bulk_actions)) {
            return $this->bulk_actions;
        }

        $actions = array();
        foreach ($this->statuses as $key => $data) {
            $actions[$key] = $data['label'] ?? ucfirst($key);
        }
        $actions['delete'] = __('Delete', 'wp-settings');

        return $actions;
    }

    /**
     * Get option name with text domain prefix.
     *
     * @return string
     */
    protected function get_option_name()
    {
        if ($this->text_domain && \false === strpos($this->option, $this->text_domain)) {
            return $this->text_domain . '_' . $this->option;
        }
        return $this->option;
    }

    /**
     * Retrieve rows from storage.
     *
     * @return array
     */
    protected function get_rows()
    {
        return $this->get_storage()->get_rows();
    }

    /**
     * Replace every row.
     *
     * For imports and migrations. Editing goes through the handlers, which
     * write only the rows they touch.
     *
     * @param array $rows Rows data.
     */
    protected function update_rows(array $rows)
    {
        $this->get_storage()->replace_rows($rows);
    }

    /**
     * Generate a row id.
     *
     * The timestamp alone collides for two rows created in the same second
     * under the same name, and the second would overwrite the first.
     *
     * @param array $row Row data.
     * @return string
     */
    protected function generate_row_id(array $row)
    {
        $seed = $row['name'] ?? $row[$this->row_id_key] ?? 'item';
        $base = \sanitize_title($seed) . '-' . time();

        $storage = $this->get_storage();
        $row_id  = $base;
        $suffix  = 1;

        while ($storage->get_row($row_id) !== null) {
            $row_id = $base . '-' . $suffix++;
        }

        return $row_id;
    }

    /**
     * Normalize status value to a status key.
     *
     * @param array $row Row data.
     * @return string
     */
    protected function normalize_status(array $row)
    {
        if (!isset($row[$this->status_key])) {
            return 'disabled';
        }

        $value = $row[$this->status_key];
        if (is_bool($value)) {
            return $value ? 'enabled' : 'disabled';
        }

        return $this->is_valid_status($value) ? $value : 'disabled';
    }

    /**
     * Convert a status key into a stored value.
     *
     * @param string $status Status key.
     * @param array  $row    Row data.
     * @return mixed
     */
    protected function status_value_for($status, array $row)
    {
        $current = $row[$this->status_key] ?? null;

        if (is_bool($current) || $this->status_key === 'enabled') {
            return $status === 'enabled';
        }

        return $status;
    }

    /**
     * Check if a status key is valid.
     *
     * @param string $status Status key.
     * @return bool
     */
    protected function is_valid_status($status)
    {
        return isset($this->statuses[$status]);
    }

    /**
     * Get AJAX action name.
     *
     * @return string
     */
    protected function get_ajax_action()
    {
        return $this->text_domain . '_table_' . $this->id;
    }

    /**
     * Get nonce action.
     *
     * @return string
     */
    protected function get_nonce_action()
    {
        return $this->text_domain . '_table_' . $this->id . '_nonce';
    }

    /**
     * Get nonce value.
     *
     * @return string
     */
    protected function get_nonce()
    {
        return \wp_create_nonce($this->get_nonce_action());
    }

    /**
     * Redirect after non-AJAX action.
     *
     * @param string $status Status flag.
     */
    protected function redirect_with_notice($status)
    {
        $url = \add_query_arg(
            array(
                'wps_table' => $this->id,
                $status => '1',
            ),
            \wp_get_referer()
        );
        \wp_safe_redirect($url);
        exit;
    }

    /**
     * Get notice message from URL.
     *
     * @return string|null
     */
    protected function get_notice_message()
    {
        if (!isset($_GET['wps_table']) || $_GET['wps_table'] !== $this->id) {
            return null;
        }

        if (isset($_GET['saved'])) {
            return __('Saved successfully.', 'wp-settings');
        }
        if (isset($_GET['deleted'])) {
            return __('Deleted successfully.', 'wp-settings');
        }

        return null;
    }
}
