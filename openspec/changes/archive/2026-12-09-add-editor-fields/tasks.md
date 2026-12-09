# Tasks

## 1. Declaration and storage

- [x] 1.1 `WP_Editor_Field`: argument validation throwing on a bad combination, verified by unit tests
- [x] 1.2 Meta registration with type sanitizers and `edit_post` auth, and `show_in_rest` on a taxonomy declared first, verified by integration tests writing through REST

## 2. Enforcement

- [x] 2.1 `rest_pre_insert_{post_type}` refusal for an empty required field and for two `single_term` terms, verified by integration tests: refused without, accepted with the value in the same request, an unpublished save accepted
- [x] 2.2 `wp_insert_post_data` demotion outside REST with an admin notice, verified by an integration test

## 3. Editor UI

- [x] 3.1 `editor-fields.js` and `.css`: summary row, document panel, pre-publish control, `single_term` panel removal, invalid state from the save error
- [x] 3.2 Enqueue per post type, handle and config keyed by namespace, verified by unit tests
- [x] 3.3 Harness: a post type with a required summary `single_term` field and panel meta fields
- [x] 3.4 E2e: row reads as Status and opens a popover; refused publish shows the red state and pre-publish control; the error token resolves; axe on row, popover and pre-publish panel

## 4. Docs

- [x] 4.1 README: `WP_Editor_Field`, its arguments and types, checked by markdownlint
