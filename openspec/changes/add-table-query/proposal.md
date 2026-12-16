## Why

`WP_Settings_Table` has no search, no filters and no paging, and always renders add, edit, delete and toggle controls, so a consumer whose table is a read-only list builds its own table beside it (#49). The Seiler Support Portal's Email log tab did exactly that: a hand-rolled `widefat` table, a GET filter form, an `admin-ajax.php` handler and its own debounced script, to let support find one member's mail by recipient or subject, narrowed by template, 50 rows a page, newest first.

## What Changes

- A `read_only` table argument drops the add button, selection checkboxes, bulk actions, row actions, the modal and the no-JS edit forms, and the table refuses every mutation it is sent.
- A `search` argument names the row keys a search box matches, case-insensitively and as a substring.
- A `filters` argument declares select filters as row key → label and options; a value not among the options is ignored.
- A `per_page` argument pages the rows on the server, and an `order` argument of `desc` lists newest first.
- The controls are a plain GET form, so they work without JavaScript. With JavaScript the results refresh as the search is typed, through the table's existing AJAX action, and a `role="status"` line announces the result count.
- A new optional `WP_Settings_Table_Queryable_Storage` interface lets an adapter answer a query itself. `WP_Settings_Table_Custom_Table_Storage` implements it with SQL `LIKE` and `=` on mapped columns (#26). Any other adapter is filtered in PHP from `get_rows()`.

## Capabilities

### New Capabilities

- `table-query`: searching, filtering, paging and read-only rendering of a settings table, and the storage contract that answers the query.

### Modified Capabilities

<!-- None. Tables without the new arguments render and store as before. -->

## Impact

- `src/WP_Settings_Table.php`: new arguments, the query, the search form, pagination and the `query` AJAX subaction.
- New `src/WP_Settings_Table_Queryable_Storage.php`; `WP_Settings_Table_Custom_Table_Storage` implements it.
- `src/assets/admin.js` and `admin.css`: the live refresh and the controls' layout.
- README's settings table section documents the arguments.
- `WP_Settings_Table_Storage` is unchanged, so an adapter a consumer wrote keeps working.
