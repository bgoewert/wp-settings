# Tasks

## 1. Declaration and storage

- [ ] 1.1 `WP_Settings_Editor_Field`: argument validation throwing on a bad combination, verified by unit tests
- [ ] 1.2 Meta registration with type sanitizers and `edit_post` auth, and `show_in_rest` on a taxonomy declared first, verified by integration tests writing through REST

## 2. Enforcement

- [ ] 2.1 `rest_pre_insert_{post_type}` refusal for an empty required field and for two `single_term` terms, verified by integration tests: refused without, accepted with the value in the same request, an unpublished save accepted
- [ ] 2.2 `wp_insert_post_data` demotion outside REST with an admin notice, verified by an integration test

## 3. Editor UI

- [ ] 3.1 `editor-fields.js` and `.css`: summary row, document panel, pre-publish control, `single_term` panel removal, invalid state from the save error
- [ ] 3.2 Enqueue per post type, handle and config keyed by namespace, verified by unit tests
- [ ] 3.3 Harness: a post type with a required summary `single_term` field and panel meta fields
- [ ] 3.4 E2e: row above Status opens a popover; refused publish shows the red state and pre-publish control; the error token resolves; axe on row, popover and pre-publish panel

## 4. Docs

- [ ] 4.1 README: `WP_Settings_Editor_Field`, its arguments and types, checked by markdownlint
