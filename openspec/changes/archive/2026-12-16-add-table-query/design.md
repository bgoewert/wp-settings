## Context

See proposal.md — Why. One table renders per tab, its controls render outside the tab's settings form, and its AJAX action already checks a nonce and the table's capability.

## Goals / Non-Goals

**Goals:**

- A read-only list with search, select filters and server-side paging from table arguments alone.
- The same query answered in SQL when the adapter can, and in PHP when it cannot, with the same results.
- Working without JavaScript.

**Non-Goals:**

- Server-side column sorting. The order is the adapter's natural order, optionally reversed.
- Date-range or free-text filters other than the one search box.
- Changing `WP_Settings_Table_Storage`, which consumers implement.

## Decisions

**A second interface rather than a new method.** Adding `query_rows()` to `WP_Settings_Table_Storage` would break every adapter a consumer wrote. `WP_Settings_Table_Queryable_Storage extends WP_Settings_Table_Storage` adds `query_rows(array $query)`, returning `array('rows' => ..., 'total' => int)`, or `null` to hand the query back to the table. The table filters `get_rows()` in PHP for any adapter that does not implement it or returns `null`.

**The query.** `search` (string), `search_keys` (row keys), `filters` (row key → value), `page` (1-based), `per_page` (0 for every row) and `order` (`asc` or `desc`). Search matches when any search key's value contains the string, case-insensitively; an array value is matched as its items joined by a comma and a space. A filter matches when the value equals the filter's, compared as strings; the status key compares its normalized status (`enabled`/`disabled` for a boolean) so a status filter means the same thing in both paths.

**SQL only when every key has a column.** The database adapter answers in SQL when each search and filter key is a mapped column, or the status key with a status column. `LIKE` against the JSON remainder would also match keys and escaped text, so a query on an unmapped key returns `null` and the table falls back to PHP. The adapter runs a `COUNT(*)` and a `SELECT ... LIMIT ... OFFSET` with the same prepared `WHERE`.

**A page past the end shows the last page.** When the requested page has no rows but the total is not zero, the table queries again for the last page, so a search narrowing the set from page 4 does not show an empty table.

**Request parameters.** `wps_search`, `wps_filter[key]` and `wps_paged`, read from GET on render and from POST in the `query` subaction, sanitized and validated against the declared search keys and filter options. The GET form carries every other query argument of the current URL as a hidden input, so a page under a custom post type's menu keeps its `post_type` (#29).

**Pagination links are built from the page URL.** On render that is the current request; in the AJAX response it is the referer, which the script keeps current with `history.replaceState()`.

**Live refresh.** The script debounces typing by 300 ms, aborts a request still in flight, and replaces the results region with the HTML the `query` subaction renders through the same method the page uses. The `role="status"` line sits outside that region, so screen readers hear its text change rather than a region being replaced.

**Read-only refuses writes on the server too.** Hiding the controls is not access control: `handle_post()` ignores a read-only table's submissions and the AJAX handler answers every subaction but `query` with an error.

**Client-side column sorting is off for a paged table**, since it would sort only the page on screen.

## Risks / Trade-offs

- A consumer adapter that does not implement the new interface loads every row per query. That is today's cost of rendering the table, and the database adapter avoids it.
- MySQL `LIKE` follows the column's collation, which is case-insensitive under WordPress's default `utf8mb4_unicode_ci`; the PHP path uses `mb_stripos()`. A binary collation would make the SQL path case-sensitive.
- A mapped column holds one scalar, so an array value lives in the JSON column and the SQL path cannot match it. A search on a key that can hold an array should leave that key unmapped, which sends the query to PHP.
