<?php

namespace BGoewert\WP_Settings;

// If this file is called directly, abort.
if (!defined('ABSPATH')) {
    die;
}

// Protect against redeclaration errors.
if (interface_exists('BGoewert\\WP_Settings\\WP_Settings_Table_Queryable_Storage')) {
    return;
}

/**
 * A row store that can search, filter and page its own rows.
 *
 * Separate from WP_Settings_Table_Storage so adapters written against that
 * interface keep working. A table filters get_rows() in PHP for any adapter
 * without this one.
 */
interface WP_Settings_Table_Queryable_Storage extends WP_Settings_Table_Storage
{
    /**
     * One page of the rows matching a query, and how many match in all.
     *
     * `search` must appear, case-insensitively, in the value of at least one of
     * `search_keys`; each `filters` value must equal the row's, compared as
     * strings, with the status key compared as its normalized status.
     *
     * @param array $query `search` (string), `search_keys` (row keys),
     *                     `filters` (row key => value), `page` (1-based),
     *                     `per_page` (0 for every row) and `order` ('asc' or
     *                     'desc', against the order get_rows() returns).
     * @return array|null `array('rows' => rows keyed by id, 'total' => int)`,
     *                    or null to have the table filter get_rows() instead.
     */
    public function query_rows(array $query);
}
