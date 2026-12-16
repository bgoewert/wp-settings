# Tasks

## 1. Query

- [x] 1.1 `WP_Settings_Table_Queryable_Storage` and the PHP fallback over `get_rows()`: search, filters, status filter, paging, order, last-page clamp, verified by unit tests
- [x] 1.2 `WP_Settings_Table_Custom_Table_Storage::query_rows()` in SQL on mapped columns and `null` on an unmapped key, verified by integration tests against MariaDB

## 2. Rendering

- [x] 2.1 `read_only` drops every write control and the server refuses writes, verified by unit tests
- [x] 2.2 Search form, filters, pagination and the status line render from GET and keep the page's other query arguments, verified by unit tests
- [x] 2.3 The `query` AJAX subaction returns the results region and count, verified by unit tests

## 3. Script

- [x] 3.1 Debounced live refresh, pagination clicks and URL update, verified by an e2e test with an axe check

## 4. Docs

- [x] 4.1 README: the new table arguments and the queryable storage interface
