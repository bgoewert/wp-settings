## Why

Four plugins built on wp-settings add block-editor UI by hand ([#45](https://github.com/bgoewert/wp-settings/issues/45)): seiler-contextual-styles, seiler-events and wp-theme-seiler-2026 each register a `PluginDocumentSettingPanel` for post meta with the same boilerplate, and seiler-support-portal adds a one-term-per-post taxonomy row above Status with a server-side publish refusal. None can mark a field required the way core does, because core's validated controls sit behind `privateApis`.

## What Changes

- A `WP_Editor_Field` object, declared in PHP like a settings field: a post type, a `meta` key or a `taxonomy`, a `type`, a `label`, a `placement` and a `required` rule.
- wp-settings registers the meta for REST (or opens the taxonomy to REST), renders the control in the block editor, and enforces `required`.
- `placement: 'summary'` renders a row in the post summary laid out as Status, with an edit button and a popover, as Status has. `placement: 'panel'` renders a document settings panel; fields naming the same `panel` share one.
- `required: 'publish'` refuses a publish without a value, through REST and through a classic save. A required field also appears in the pre-publish panel, and turns red with an error icon once a publish is refused, until it is filled.
- `type: 'single_term'` removes core's checklist panel for the taxonomy and writes a one-element term array.
- The script handle and its config are keyed by the library's namespace, so two scoped copies in one site do not collide.

## Capabilities

### New Capabilities

- `editor-fields`: declaring post meta and taxonomy controls for the block editor in PHP, with a publish-time required rule.

### Modified Capabilities
<!-- None. -->

## Impact

- `src/WP_Editor_Field.php` — new.
- `src/assets/editor-fields.js`, `src/assets/editor-fields.css` — new.
- The four plugins above can replace their panels with declarations. Each is its own change, outside this repo.
