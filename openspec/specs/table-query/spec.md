# table-query Specification

## Purpose
How a settings table lists rows it does not edit, and how a reader narrows a long list: a read-only mode, a search over named row keys, select filters, server-side paging, and the storage contract that lets an adapter answer the query in SQL instead of the table filtering every row in PHP.

## Requirements

### Requirement: A read-only table renders no write controls and accepts no writes

A table constructed with `read_only` SHALL render no add button, no selection checkboxes, no bulk actions, no row actions, no modal and no no-JS edit or delete forms, and SHALL render a status column as text rather than a toggle. It SHALL ignore every non-AJAX submission and SHALL answer every AJAX subaction except `query` with an error, leaving storage unchanged.

#### Scenario: Rendering a read-only table

- **WHEN** a read-only table with rows renders
- **THEN** the rows appear with no checkbox, button, edit link or form that changes a row

#### Scenario: A delete sent to a read-only table

- **WHEN** a request with a valid nonce asks a read-only table to delete a row
- **THEN** the response is an error and the row is still stored

### Requirement: A search box matches the declared row keys

A table constructed with `search` naming row keys SHALL render a labeled search box. A search SHALL keep the rows where any named key's value contains the search text, case-insensitively, matching an array value as its items joined by a comma and a space. An empty search SHALL keep every row.

#### Scenario: Searching by recipient

- **WHEN** the search is `JANE@` and one row's recipient is `jane@example.com`
- **THEN** only that row is listed

#### Scenario: Searching a key that is not declared

- **WHEN** the search text appears only in a row key the table does not name in `search`
- **THEN** no row is listed

### Requirement: Select filters narrow the rows by declared options

A table constructed with `filters` as row key → `label` and `options` (value → label, or a closure returning them) SHALL render one labeled select per filter with an "All" choice. A chosen value SHALL keep the rows whose value for that key equals it as a string, and the table's status key SHALL compare its normalized status. A value not among the options SHALL be ignored.

#### Scenario: Filtering by template

- **WHEN** the Template filter is set to `welcome`
- **THEN** only rows whose template is `welcome` are listed

#### Scenario: A filter value not declared

- **WHEN** a request sets a filter to a value not among its options
- **THEN** the filter is not applied

### Requirement: Rows are paged on the server

A table constructed with `per_page` above zero SHALL list at most that many rows, starting at the requested page, and SHALL render previous, next, first and last page links that keep the search and filters. A requested page past the last SHALL list the last page. A table constructed with `order` set to `desc` SHALL list rows in the reverse of the adapter's order.

#### Scenario: The second page

- **WHEN** 120 rows are stored, `per_page` is 50 and page 2 is requested
- **THEN** rows 51 to 100 are listed and the table reports page 2 of 3

#### Scenario: A page past the end

- **WHEN** a search leaves 10 rows and page 3 is requested
- **THEN** the 10 rows are listed as page 1 of 1

### Requirement: The result count is announced

A table with a search, a filter or paging SHALL render the number of matching rows in an element with `role="status"` that stays in the page when the results refresh.

#### Scenario: Narrowing the list

- **WHEN** a search leaves 3 rows
- **THEN** the status element reads "3 items"

### Requirement: The controls work without JavaScript and refresh with it

The search box and filters SHALL be a GET form that carries the page's other query arguments, so submitting it reloads the page narrowed. With JavaScript, typing in the search box SHALL refresh the results after a pause, and changing a filter or following a page link SHALL refresh them at once, through the table's AJAX action with subaction `query`, without reloading the page, and the page URL SHALL be updated to the new query.

#### Scenario: Submitting without JavaScript

- **WHEN** the search form is submitted on a page under a custom post type's menu
- **THEN** the reloaded URL keeps its `page`, `tab` and `post_type` arguments and adds the search

#### Scenario: Typing a search

- **WHEN** a search is typed with JavaScript enabled
- **THEN** the rows narrow without a page load and the URL carries the search

### Requirement: An adapter can answer the query itself

An adapter implementing `WP_Settings_Table_Queryable_Storage` SHALL receive the search, search keys, filters, page, per-page and order and SHALL return the page of rows and the total, or `null` to have the table filter `get_rows()`. `WP_Settings_Table_Custom_Table_Storage` SHALL answer in SQL when every searched and filtered key is a mapped column or the status key with a status column, and SHALL return `null` otherwise. Both paths SHALL list the same rows for the same query.

#### Scenario: Searching mapped columns

- **WHEN** the database adapter maps `recipient` and `subject` to columns and the search names them
- **THEN** the rows come from one counted, limited SQL query and match what the PHP filter lists

#### Scenario: Searching an unmapped key

- **WHEN** the search names a key the database adapter keeps in its JSON column
- **THEN** the adapter returns `null` and the table filters the rows in PHP
