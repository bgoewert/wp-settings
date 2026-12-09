## Context

See proposal.md — Why. The reference implementation is seiler-support-portal's `section-panel.js`, `Seiler_Support_Portal_Section_Panel` and `Seiler_Support_Portal_CPT::enforce_terms()`. That plugin demotes a refused publish to draft after the save, and learned to skip the classic-save pass on REST writes, because terms are set after the insert there and the first publish was refused on terms the same request was about to set.

WordPress 7.2 ships core's validated controls with hashed CSS-module class names (`_1433e92faa429aa6__is-invalid`), injected at runtime. The `components-validated-control__indicator is-invalid` names the issue proposed borrowing no longer exist. The stable part is the design token the hashed class reads: `--wpds-color-foreground-content-error-weak` (`#cc1818`), defined by the `wp-theme` stylesheet.

## Goals / Non-Goals

**Goals:**

- A plugin declares a field and gets REST registration, the control and the publish rule from one call.
- One required/invalid look across consumers, defined in one stylesheet.
- The publish rule holds whatever client writes the post.

**Non-Goals:**

- Multi-term taxonomies. Core's own panels already handle them.
- Rules other than "required to publish", such as patterns or ranges.
- Client-side publish locking. Core's convention is no red until a submit fails, and the server is the authority.

## Decisions

**Field types.** `single_term` (taxonomy only), and `text`, `number`, `toggle`, `select`, `media` (meta only), covering the four consuming panels. Meta is registered with `register_post_meta()`, `single`, `show_in_rest` in the edit context only (a public post's view would otherwise publish it), a type-matched sanitizer (`select` keeps only a declared option, `media` and `number` cast to integer), and an `auth_callback` of `edit_post` on the post, which a protected `_` key otherwise denies. `custom-fields` support is added to the post type, since REST omits meta without it. An unknown type, a type on the wrong storage, or both `meta` and `taxonomy`, throws `InvalidArgumentException`.

**The taxonomy is opened to REST, not registered.** The consumer owns the taxonomy. `register_taxonomy_args` sets `show_in_rest` when the field is declared first and the taxonomy is public, since REST would list a private taxonomy's terms to anyone; a taxonomy already registered without REST raises `_doing_it_wrong()` and the field renders nothing.

**What "publish" means.** A target status of `publish`, `future` or `private`, the statuses the editor's Publish button can produce. A post already published and updated without the value is refused too, so a required value cannot be removed after the fact.

**REST refuses before the insert.** `rest_pre_insert_{post_type}` reads the value from the request when present (`meta[key]`, or the taxonomy's `rest_base`), else from the stored post, and returns `WP_Error('wp_settings_editor_field_required', $message, ['status' => 400, 'fields' => [...]])`. Nothing is written, so the author's edits stay in the editor. Checking before the insert is what avoids the reference implementation's ordering bug.

**Every other write is demoted to draft.** The issue expected `rest_pre_insert` to cover the classic editor; it does not, since a classic save never touches REST. `wp_insert_post_data` reads `tax_input` and `meta_input` when present, else the stored post, and on a refusal sets `post_status` to `draft` and leaves the message for the next `admin_notices`. It skips REST requests, which the REST filter already judged.

**`single_term` refuses two terms at publish, required or not.** Picking one would file the post under whichever term sorted last, which is the bug the reference implementation records.

**Invalid state comes from the save error.** A control is invalid when `getLastEntitySaveError()` for the post has the code above and names its field, and its value is still empty. The error clears on the next successful save. Core shows the message as its "Publishing failed" notice; the field shows it again beside the control.

**The look is our own CSS on core's token.** `.wp-settings-editor-field__indicator.is-invalid { color: var(--wpds-color-foreground-content-error-weak, #cc1818) }`, with core's `error` icon inlined as SVG (the icon package is not a script global). The stylesheet depends on `wp-theme` when it is registered. A token rename leaves the fallback red, and the e2e suite asserts the token resolves, so the rename is caught at upgrade.

**The summary row sits in core's slot, below Template.** WordPress 7.2 renders Status, Date, Slug and Template as one DataForm, and `PluginPostStatusInfo` fills a separate stack after it, so the `order: -1` the reference implementation used to lift its row above Status no longer reaches. Getting above Status would mean inserting into core's DataForm DOM. The row instead takes the DataForm panel row's unhashed class names (`dataforms-layouts-panel__field-trigger` and its label, control and icon) so it reads as one of core's rows; the e2e suite compares its computed look with Status's, so a rename is caught.

**A refusal puts Status back.** Core keeps the refused `status: publish` as an unsaved edit, so Status read "Published" on a draft. On a refusal the script edits status back to the saved one.

**"(Required)" is appended to the control's label**, as core's `ControlWithError` does, not to the summary row's label, which stays as short as core's own rows.

**Packaging.** One script and one stylesheet per library copy, URL from `plugin_dir_url(__FILE__)`. The handle is `wp-settings-editor-fields-` plus the sanitized namespace, so a copy scoped to `Acme\Vendor\WP_Settings` gets its own handle. Config is printed before the script as `window.wpSettingsEditorFields[handle]`; the script finds its handle from `document.currentScript.id`, which WordPress sets to `{handle}-js`. UI strings come from PHP in the config, translated in the consumer's text domain, so the script needs no translation files.

**Enqueued per screen.** `enqueue_block_editor_assets` loads the script only when the screen's post type has a declared field, and the config carries only that post type's fields.

## Risks / Trade-offs

- [`getLastEntitySaveError` or the pre-publish slot change shape] → the red state stops showing; the server still refuses. The e2e suite covers the refused publish.
- [`document.currentScript` is null for a deferred or async script] → the handle is enqueued with no loading strategy.
- [A classic publish demoted to draft shows core's "Post draft updated"] → the admin notice says why.

## Migration Plan

Additive. Each consuming plugin replacing its panel is a separate change in that repo.
