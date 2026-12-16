# Changelog

All notable changes to this plugin will be documented in this file.

The format is based on [Common Changelog](https://common-changelog.org/), and this project adheres to [Semantic Versioning](https://semver.org/).

## [4.22.0] - 2026-12-16

### Added

- `WP_Settings_Table` lists rows read-only, with a search box, select filters and server-side paging. `read_only` drops every write control and refuses writes; `search`, `filters`, `per_page` and `order` work without JavaScript and refresh in place with it, announcing the result count. `WP_Settings_Table_Custom_Table_Storage` answers the query in SQL on mapped columns, and a custom adapter can do the same through `WP_Settings_Table_Queryable_Storage` ([#49](https://github.com/bgoewert/wp-settings/issues/49)).

## [4.21.0] - 2026-12-10

### Changed

- `WP_Setting_Encryption::get_instance()` is deprecated and logs a notice. It ignores the key constants settings are encrypted with, so it cannot decrypt a value stored under a plugin's dedicated key; construct `WP_Setting_Encryption` with the key and nonce constants instead.

### Fixed

- The settings page, email preview and `WP_Editor_Field` assets load when the library is vendored into a theme. Their URLs pointed under `wp-content/plugins` and 404ed, so `WP_Editor_Field` controls never rendered ([#48](https://github.com/bgoewert/wp-settings/issues/48)).

## [4.20.2] - 2026-12-10

### Fixed

- The Composer package no longer ships `.emdash.json`, which failed consumers' build coverage checks as a source file missing from their build.

## [4.20.1] - 2026-12-09

### Fixed

- A block-editor publish that another plugin's `rest_pre_insert` filter refused no longer lets the next classic save of a different post skip `WP_Editor_Field`'s required check.

## [4.20.0] - 2026-12-09

### Added

- `WP_Editor_Field` declares a block-editor control for one post meta key or one taxonomy, as a row in the post summary or in a document settings panel. It registers the meta or taxonomy for REST and needs no JavaScript. With `'required' => 'publish'` it lists the field in the pre-publish panel and refuses a publish without a value. A REST save gets a 400, any other save is stored as a draft with a notice, and the field turns red in the editor. A `single_term` field replaces core's checklist and writes one term ([#45](https://github.com/bgoewert/wp-settings/issues/45)).
- `WP_Editor_Field::get( $post, $key )` reads a declared field back, typed by the field and sanitized as it would be stored, so a deleted attachment reads as `0` and a dropped select option as `''`.

## [4.19.1] - 2026-11-13

### Fixed

- Composer dist archives no longer ship `.jira.toml`, `bunfig.toml` or `wp-cli.yml`, the local Jira, Bun and WP-CLI config that 4.19.0 included.

## [4.19.0] - 2026-11-12

### Added

- `WP_Settings_Email` defines one email your plugin sends: a subject and plain-text body with `{placeholder}` tokens, sent with `send()` or rendered with `render()`. Both pass through a `wp_settings_email` filter shaped like core's `wp_new_user_notification_email`, so a site that wraps core's system mail can wrap these the same way ([#44](https://github.com/bgoewert/wp-settings/issues/44)).
- An `email_preview` field type shows an email as it will be sent, in a sandboxed frame or as plain text, and repaints it in the site's template as its `watch`ed subject and body fields are typed. `preview_markup()` renders the same preview in a metabox ([#44](https://github.com/bgoewert/wp-settings/issues/44)).

## [4.18.0] - 2026-10-21

### Added

- Settings tables take a `'position' => 'after'` arg that renders the table below its tab's settings form instead of above it ([#42](https://github.com/bgoewert/wp-settings/issues/42)).

### Fixed

- A settings table's select-all and row checkboxes have accessible names: "Select all", and "Select" plus the row's first non-status column, falling back to the row id ([#41](https://github.com/bgoewert/wp-settings/issues/41)).

## [4.17.0] - 2026-10-20

### Added

- Color fields take a `palette` arg that suggests colors in the picker: `'theme'` offers the theme.json palette plus colors added in the Site Editor, or pass your own hex colors. Chrome, Edge and Safari show them as swatches, and Firefox on Windows fills the dialog's Custom colors. A custom render callback can offer the same palette with `WP_Setting::color_palette_datalist()`.

## [4.16.0] - 2026-10-20

### Changed

- Encryption keys are resolved from an environment variable before a constant of the same name ([#40](https://github.com/bgoewert/wp-settings/issues/40)). A stale `define()` in `wp-config.php` used to shadow a deploy-managed value in `.env`, so new values were encrypted under the wrong key. When the two differ, the conflict is logged once and administrators see a notice naming it.

  **Consumer note:** a site whose constant holds the real key and whose environment variable is stale will report "the encryption key changed" until the stale variable is removed.

## [4.15.0] - 2026-10-19

### Added

- Settings pages still using the `{TEXT_DOMAIN}_KEY` and `{TEXT_DOMAIN}_NONCE` constants that versions before 4.0.0 wrote into `wp-config.php` show administrators a **Migrate to WordPress salts** notice, which re-encrypts every password and encrypted field under the salts and deletes the two `define()` lines, or shows them to delete when the file cannot be edited ([#39](https://github.com/bgoewert/wp-settings/issues/39)).

## [4.14.0] - 2026-10-19

### Added

- The Log Viewer has a Copy button that puts the displayed log on the clipboard, and Ctrl+A (Cmd+A on macOS) inside the log selects only the log instead of the whole settings page.

### Fixed

- The Log Viewer's Open button loads the selected file in place instead of reloading the page, which showed "Sorry, you are not allowed to access this page" when the settings page's menu slug differs from its text domain.
- The Log Viewer's file select has an accessible name ([#38](https://github.com/bgoewert/wp-settings/issues/38)).

## [4.13.2] - 2026-10-02

### Fixed

- A field map's destination input now renders the field's [input attributes](README.md#input-attributes), so `'list'` attaches a `<datalist>` to every row, including rows added in the browser, and `'autocomplete'` also reaches the custom-value textarea ([#37](https://github.com/bgoewert/wp-settings/issues/37)).

## [4.13.1] - 2026-10-02

### Fixed

- A repeater child now renders its [input attributes](README.md#input-attributes) onto its `<input>`, so `'list'` attaches a `<datalist>` to every row, including rows added in the browser ([#36](https://github.com/bgoewert/wp-settings/issues/36)).

## [4.13.0] - 2026-10-01

### Added

- A `disabled` arg shows a field as disabled without blanking its stored value ([#34](https://github.com/bgoewert/wp-settings/issues/34)). The controls render inside a `<fieldset disabled>`, which covers every option-backed type, checkboxes included, and the stored value survives every save: the registered sanitizer answers with it, so neither the `null` options.php writes for the missing control nor a forged POST changes it. `advanced` and `fieldset` containers ignore the arg.
- An `actions` entry declaring `render` prints a control that answers in place, such as an Ajax preview, among a field's other action buttons ([#35](https://github.com/bgoewert/wp-settings/issues/35)). The callable is given the field and returns the markup; the library adds no form, nonce or hook, and `capability` still hides it. A `<button>` now keeps `data-*` attributes through the field's kses list.

## [4.12.0] - 2026-09-29

### Added

- A `status` field type shows a derived reading, such as a connection state or a last-sync time, as text in the settings table ([#33](https://github.com/bgoewert/wp-settings/issues/33)). `value` is a string or a callable called when the row renders, and `actions` sit beside it as on any field. The field stores nothing: no option is seeded or registered, and a save skips it.

## [4.11.0] - 2026-09-29

### Added

- An `actions` arg attaches buttons such as Generate or Rotate to a field ([#32](https://github.com/bgoewert/wp-settings/issues/32)). Each entry names a `label`, an `action` and an optional `capability` (default `manage_options`), and posts to `admin_post_{action}`. The library renders the button and its form, checks the nonce and the capability before your handler runs, and redirects back to the page after it. On a text-like input the buttons sit beside it, after a password field's Show button; `'actions_position' => 'below'` puts them under the description. A user without the capability sees no button.

## [4.10.0] - 2026-09-22

### Added

- A `media` field type picks an attachment from the media library ([#31](https://github.com/bgoewert/wp-settings/issues/31)). It renders Choose and Remove buttons over the `wp.media` modal with a preview, and stores the attachment id, so the setting survives a domain change or a CDN move. `mime_types` (default `image`) filters the modal and is checked again on save, and `size` (default `medium`) names the preview's image size. An id that is not an attachment, is the wrong type, or whose attachment was deleted saves and renders as no image rather than a broken one. The preview's alt text is the attachment's own. `wp_enqueue_media()` loads only on a page with a media field.
- `WP_Setting::get_attachment_url( $name, $size = 'full' )` reads a media setting back as a URL, returning `''` when nothing is chosen or the attachment is gone.

## [4.9.0] - 2026-09-18

### Added

- The settings page can be registered under any admin menu and gated on any capability ([#30](https://github.com/bgoewert/wp-settings/issues/30)). `admin_menu()` built both from locals, so a page belonging under a post type's menu meant overriding the whole method — and the line the override replaces is what assigns the submenu page hook. Without it the page still renders and still saves, with no stylesheet, no scripts and no screen checks: the password field's *Show* button renders, because its markup is unconditional, and does nothing, because its handler was never enqueued. Pass `Parent` and `Capability` alongside `Name` and `TextDomain` instead, and registration stays the library's. The capability now also gates the page render, which was hardcoded and would have turned away the users a narrower capability was chosen for. Log viewing and clearing still require `manage_options`.

  **Consumer note:** the defaults are unchanged — a consumer passing neither key keeps Settings and `manage_options`.
- A settings page whose submenu hook is empty when the admin enqueue runs is reported with `_doing_it_wrong()`, naming the assets and screen checks it silently lost. A consumer that registers the page itself gets the notice on the first admin page load instead of finding out when somebody presses *Show*. The intended duplicate-slug skip stays silent.

## [4.8.1] - 2026-09-16

### Fixed

- Tab links on a settings page registered under a post type's menu keep the parent's query vars ([#29](https://github.com/bgoewert/wp-settings/issues/29)). Each tab was a bare `?page=<text domain>&tab=<tab>`, which the browser resolved against `edit.php`, dropping `post_type` — every tab but the first landed on a page WordPress does not recognize and was refused. The href is now built from the current request, so a top-level page is unaffected and the page slug no longer has to equal the text domain.

## [4.8.0] - 2026-09-15

### Changed

- Encryption keys are resolved from a constant, an environment variable of the same name, or the WordPress salts, and the library no longer reads or writes `wp-config.php` ([#27](https://github.com/bgoewert/wp-settings/issues/27)). It used to grep the file for a `define()` and, failing that, write one — neither works on Bedrock, Trellis, or any deploy where the file is read-only or generated, so the write silently no-opped and the site fell back to `LOGGED_IN_KEY` / `NONCE_KEY` without saying so. Rotating salts then made every stored credential unreadable and the plugin reported it as a rejected credential. Sites that already define their own constant are unaffected, because a `define()` in an executed `wp-config.php` was always what satisfied the lookup.

### Added

- A settings table backed by its own database table can map fields to real columns ([#26](https://github.com/bgoewert/wp-settings/issues/26)). `WP_Settings_Table_Custom_Table_Storage` hardcoded its schema, so a consumer with a typed table could not use it, and a consumer adopting it gave up SQL on its own fields — retention by date and search by recipient both became "decode every row in PHP". Pass `columns` as a list of row keys, or a `row key => column name` map where the two differ, and those fields are written to and read from their own columns. `id_column`, `status_column`, `data_column`, `created_column` and `updated_column` rename a column or take `null` to drop it. For a table the consumer already owns, pass a `CREATE TABLE` body to install verbatim, or turn installation off entirely. Unmapped keys still go into the JSON column, and a non-scalar value stays there too, so the defaults are the schema it shipped with.
- A field can declare `'encrypted' => true` and the library ciphers it on save and deciphers it on render. Encryption used to be a per-call flag on `WP_Setting::get()` and `set()`, so every caller had to remember it in both directions — a `set()` missing the flag wrote the secret in plaintext, a `get()` missing it rendered base64 into the input, and neither failed. Declaring it on the field settles it once. The per-call flags still work for values that aren't fields.
- A value that cannot be decrypted says whether the encryption key changed. openssl payloads now carry a fingerprint of the key that wrote them, so `WP_Setting::try_decrypt()` sets the exception code to `WP_Setting::CRYPT_KEY_CHANGED`, and `WP_Setting::decrypt_failure_message()` returns "the encryption key changed, re-enter this value" instead of a message that sends the admin to check the far end.
- `WP_Setting::rewrap_encrypted()` re-encrypts named settings that were written under a different key. Call it from an upgrade hook with the legacy key to move stored values onto the current one — for a plugin sunsetting its own key constant in favor of the salts, or moving between constants. Repeating the pass is a no-op, and a value that will not decrypt under the legacy key is left untouched.
- A second unscoped copy of this library on the same site is reported ([#28](https://github.com/bgoewert/wp-settings/issues/28)). Two plugins that each vendor it share one class and one `WP_Setting::$text_domain`, so whichever constructs last owns every `get()`, `set()` and `register_setting()` — the other plugin's fields register under the wrong prefix and its reads resolve the wrong options, silently. The library now asks the registered autoloaders which directories claim its namespace and, when there is more than one, names the path and version of each with `_doing_it_wrong()` on `admin_init`. The `class_exists()` guards could not report this themselves: under PSR-4 the losing copy's file is never included, because PHP only calls an autoloader for a class that is not already declared.

  **Consumer note:** a plugin vendoring this library must scope it with php-scoper or Mozart. Two unscoped consumers on one site remain unsupported — the notice makes the collision visible, it cannot fix it.

### Fixed

- The sodium backend works on a site whose key or nonce is not exactly the length secretbox demands. Key material shorter than 32 bytes made every sodium encrypt throw; it is now derived to the required length, leaving correctly-sized keys — and every payload written under them — untouched.

## [4.7.0] - 2026-09-03

### Added

- A settings table can keep each row in its own database row ([#25](https://github.com/bgoewert/wp-settings/issues/25)). `WP_Settings_Table` stored every row in one option, and every mutation read the whole array, changed one key and wrote the whole array back — the right shape for a table an admin edits one row at a time through the modal, and the wrong shape for a table something else writes. A webhook mirroring records into WordPress fires once per record, so two requests arriving together each read the same array, each add their own row, and the second write drops the first; nothing errors, and nothing short of counting rows against the source notices. Rows now sit behind a `WP_Settings_Table_Storage` adapter. `'storage' => 'table'` gives each row its own database row, where a save is one `INSERT ... ON DUPLICATE KEY UPDATE` and a delete is one `DELETE`, so concurrent writes to different rows cannot lose each other — and a lookup by id becomes one `SELECT` instead of loading every row into PHP. The schema is created on first use and can be installed up front from an activation hook with `install_storage()`. `storage` also takes any object implementing the interface, for rows that belong somewhere else entirely.

  **Consumer note:** the default is unchanged. A table with no `storage` argument keeps the same option array under the same name. Switching an existing table to `'storage' => 'table'` does not migrate the option — read the old option and feed the rows in yourself.

### Fixed

- Two settings table rows created in the same second under the same name are both kept. The generated row id was `sanitize_title($name) . '-' . time()`, so the second row took the id the first already held and silently overwrote it. Generated ids are checked against storage and take a numeric suffix when the id is already stored.
- A settings table bulk action no longer rewrites rows outside the selection. Bulk delete and bulk status changes wrote the whole row set back, so a row another request had just added between the read and the write was lost even though the admin had not selected it.

## [4.6.0] - 2026-09-01

### Added

- A section is shown only when its `conditions` are met ([#24](https://github.com/bgoewert/wp-settings/issues/24)). Fields have had conditions since 2.6.0, but a page with a provider select owns a group of fields per provider, and repeating the same condition on every field in the group hid the rows while leaving the heading above an empty `form-table` — the group read as present and broken rather than absent. A section definition takes the same `conditions` key a field does, with the same shape, the same operators and the same AND logic across entries. The heading and the table are wrapped in one `div.wps-section-wrapper[data-section="{slug}"]` so they hide together, using `add_settings_section()`'s own `before_section`/`after_section` args rather than taking over the rendering — which is what makes WordPress 5.3 the floor for the wrapper. Visibility stays presentational, for a section as for a field: a hidden field is still on the page and still submits its value.

### Fixed

- A condition finds the field it names on a settings page. A condition names its controlling field the way that field was declared — the shorthand name, which is what the README has always shown — but a settings page renders every input under the prefixed option slug, so the reference matched nothing in the form and the field it guards stayed hidden whatever the admin chose. Spelling the slug instead corrected the initial state and nothing more, because the change listener was then bound to a name carrying the prefix twice. References resolve to the name the browser sees now, from either spelling.
- Conditional fields and sections toggle as the admin works. The controlling fields were printed in an inline script after `admin.js`, and the script reads them as it parses rather than on ready, so it read an empty list and bound no listener — the page kept whatever state it loaded with. The data is printed before the script now. Fields inside a `WP_Settings_Table` modal were never affected: their payload is echoed into the page ahead of the script.

## [4.5.0] - 2026-08-27

### Changed

- `dual_list` items are dragged to move and reorder them ([#23](https://github.com/bgoewert/wp-settings/issues/23)). Order is the data on this field, and an admin arranging ten columns drags them — pressing the up arrow nine times is the fallback, not the interaction. A `select[multiple]` cannot offer it: an `<option>` fires no drag events in Firefox or Safari, so each side is now a `ul[role=listbox]` of `li[role=option][draggable=true]`, which is what Salesforce, Ant and MUI all do for this control. Dragging within the chosen list orders it and dragging across moves items, while every move stays a button. The selection model that a native select provided is now the library's own, following the WAI-ARIA listbox pattern: click, ctrl/cmd-click and shift-click tracked in `aria-selected`, roving focus through `aria-activedescendant` with arrows moving the active item and shift extending the selection, space toggling, Enter moving the selection across, the active item scrolled into view, and a focus ring on the list because a `<ul>` has none. `size` still means rows, applied as the list's height. The field's script no longer loads jQuery.

  **Consumer note:** the rendered markup changed, so CSS on `.wps-dual-list-select` moves to `.wps-dual-list-list`, and browser tests driving the field with `selectOption` move to clicking `.wps-dual-list-item[data-key="…"]`. The PHP API, the `$args` and the stored value are unchanged.

## [4.4.1] - 2026-08-26

### Fixed

- A `dual_list` option key containing a double quote stays inside the input it belongs to ([#22](https://github.com/bgoewert/wp-settings/issues/22)). The script that mirrors the chosen side into hidden inputs built them as an HTML string and escaped each key as text, which handles `&`, `<` and `>` but leaves `"` alone — so a key holding one closed the `value` attribute early and the rest was parsed as markup. The inputs are built as elements now, with the key assigned as a property, so nothing is parsed as markup and nothing has to be escaped. Keys are sanitized server-side and filtered against the declared option list, so this was never reachable from the browser; it mattered because the option keys are the consumer's, and one can arrive from a data source the consumer does not control.

## [4.4.0] - 2026-08-26

### Added

- A `dual_list` field type for choosing which items appear and in what order ([#21](https://github.com/bgoewert/wp-settings/issues/21)). That is one decision, but expressing it took two fields — a `sortable` for order plus a checkbox per item for visibility — which read as two settings that could disagree, when an item left out of the list is simply off. `dual_list` renders Available on the left and the chosen side on the right, with buttons to move options across and to order the chosen side, and stores the chosen side as an ordered array of option keys. Pass the options as `'options'` in `$args`, the default as the chosen keys, and `'available_label'`/`'chosen_label'`/`'size'` to shape the control. Saving sanitizes against the declared option keys and preserves the submitted order — the opposite of `sortable`, which merges every option back in because its membership is fixed; an option list that cannot be resolved at save time is not treated as an empty one, so a callable waiting on a later hook cannot wipe a valid selection. The selects are the interface, not the storage: a `<select multiple>` submits only what the admin highlighted, so the chosen side is mirrored into hidden inputs on every change, one of which is an empty sentinel that keeps the field in `$_POST` when nothing is chosen — without it, "display nothing" would silently keep the previous selection. Every move is a button rather than a drag, so ordering and moving across work from the keyboard, and double-clicking an option moves it to the other side.

### Fixed

- Decorative icons are hidden from assistive technology again. `aria-hidden` was missing from the `span` entry in `WP_Setting::$allowed_html`, so `wp_kses()` stripped it from the sortable field's drag handle and the handle's dashicon was announced as content.

## [4.3.1] - 2026-08-25

### Fixed

- "Reset to Default" restores the right value on a `text` or `textarea` field that declares a `delimiter`. The button's script assigns the default to `input.value`, and a list default reached it as a JavaScript array, which the assignment coerced through `Array.toString()` — always comma-joined, whatever the delimiter is. A field split on `'|'` or `"\n"` reset to a single comma-joined string that then re-split into one wrong item. The default is now joined the same way the field renders it.

## [4.3.0] - 2026-08-25

### Added

- A `text` or `textarea` field can declare a `delimiter` and store its value as a list ([#20](https://github.com/bgoewert/wp-settings/issues/20)). A single input often stands in for a list — tags, SKU prefixes, allowed domains, roles — and the library had no expression for that, so every consumer that wanted one re-derived the same split/trim/filter `sanitize_callback`. Pass `'delimiter' => ','` and the value is split, trimmed, emptied entries dropped, each part run through `sanitize_text_field()`, and stored and returned as a `list<string>`. The stored list renders back into the one input joined on the delimiter plus a space (`rental, demo`), because that is what an admin types and the split trims it back off; a delimiter that is already whitespace (`"\n"`, one item per line) joins verbatim. A string `default_value` is normalized to a list at construction, so the option row `add_option()` seeds matches what the field reads back. The sanitizer accepts the array as well as the string, because `save()` sanitizes before `set()` and `register_setting()` sanitizes again inside it. Only `text` and `textarea` honour the arg, an explicit `sanitize_callback` still wins, and a field without the key is a plain string end to end.

### Fixed

- Storing an array in a string-typed setting now says so instead of saving `''` silently. `sanitize_text()` and `sanitize_textarea()` are registered with `register_setting()`, so they run on every writer including `WP_Setting::set()`, and `sanitize_text_field()` turns an array into an empty string — the write reported success, the value was gone, and the field re-rendered empty, which reads as "the setting won't save" rather than as a type error three layers down in `update_option()`. Both now raise `_doing_it_wrong()` pointing at `delimiter` or a custom `sanitize_callback`. The stored value is unchanged.

## [4.2.0] - 2026-08-25

### Added

- `repeater` rows can be reordered ([#19](https://github.com/bgoewert/wp-settings/issues/19)). Rows could be added and removed but never moved, so changing the order of three fields meant retyping three rows — and in a repeater the order is the data: the order questions are asked, and the order those columns land in an export. Pass `'reorder' => true` in `$args` to give every row an up/down button pair. The affordance is buttons rather than a drag handle because order here is data a keyboard has to be able to change, and a handle alone leaves that to a pointer. Rows already serialize from DOM order, so a move re-triggers that serialize and reruns the relabel an add or remove runs — row position is part of every cell's accessible name and of each move button's own name. The move that would take a row nowhere is disabled server-side as well as in the browser, and a row moved to an end hands focus to its sibling button instead of dropping it to the document. Repeaters that do not ask for `reorder` render exactly as before.

### Fixed

- Repeater rows saved under non-sequential keys are numbered from one rather than from their key. Row position feeds the visible counter and the `{column}, row {n}` name on every cell, so a value stored as `[3 => …, 7 => …]` announced rows 4 and 8 until the row script corrected it on load.

## [4.1.0] - 2026-08-21

### Added

- Text-like fields accept a `list` arg, so a field can point at a `<datalist>` without JavaScript ([#18](https://github.com/bgoewert/wp-settings/issues/18)). Suggestions fetched from a remote system were only reachable by appending the element and setting `list=` on the input after render, which meant every consumer that wanted them shipped JS to bolt an attribute onto markup this library had already produced, and the field's own definition said nothing about it. The library emits the attribute only — the consumer still renders the `<datalist>` and owns the fetching, caching and failure handling behind it. Unlike a `select`, a value that is not in the list is still accepted, so a stale or failed lookup degrades to a plain text field. `list` does nothing on a `<textarea>` and is ignored there.

## [4.0.2] - 2026-08-21

### Fixed

- A setting that ships a `default_value` can be saved empty ([#17](https://github.com/bgoewert/wp-settings/issues/17)). Seven render paths substituted the default whenever the stored value was falsy, so an admin who cleared a field got the default back on reload and concluded the save had failed — `get_option()` had been returning `''` the whole time, only the field lied. The default now reaches a field the way WordPress already provides for: the option row `add_setting()` creates carries it and `register_setting()` declares it, so a never-configured field still shows it while a saved value renders verbatim. `render_unbound()` still applies the default to a `null` value, which is what a blank "add row" form and a settings-table row saved before the field existed pass, and an array reaching a text or hidden field is still treated as a type error rather than a value. A consumer that leaned on the field redisplaying its default when empty should pass `'reset_button' => true` (`text`, `textarea`, `richtext`) and let the admin restore it deliberately.

## [4.0.1] - 2026-08-21

### Fixed

- A settings page with one tab no longer renders a `nav-tab-wrapper` around a single tab ([#16](https://github.com/bgoewert/wp-settings/issues/16)). The lone tab looked like a control and did nothing when clicked, because it linked to the page already on screen, and there was no way to suppress it short of hiding it with CSS in every single-section consumer. The tab machinery is unchanged — `$tab` still selects the section group and names the save notice — so nothing about section definitions or saving moves. A consumer that shipped a CSS rule to hide the strip can drop it; the rule is now redundant rather than broken.

## [4.0.0] - 2026-08-14

### Changed

- **Breaking:** Plugin log files now live in `wp-content/uploads/<text-domain>-logs-<16-char wp_hash()>/` instead of `<plugin-dir>/logs`, and the directory is created with `wp_mkdir_p()` (0755 via `FS_CHMOD_DIR`) rather than `mkdir(0777)` ([#15](https://github.com/bgoewert/wp-settings/issues/15)). The old path was predictable from the plugin slug and a date, so an unauthenticated visitor could fetch any log file the consumer had written — the only externally reachable finding in the audit that opened the issue. Uploads is not outside the web root either, so it is the per-site hash suffix, plus an `index.php` and a deny-all `.htaccess`, that closes it; the `.htaccess` covers Apache only, and on nginx the unguessable name is the whole of the protection. Existing `<plugin-dir>/logs` files are moved on the first write or log-viewer load, and a legacy directory holding anything the move could not claim is guarded in place instead of removed. Code that assumed the old location must read `WP_Settings_Logger::get_log_dir()`; rotating the site's salts changes the suffix and orphans existing files until retention prunes them.

### Added

- A `log_dir` key for `WP_Settings::logging()`, which overrides the derived location — the way to put logs above the web root, which is the only placement nginx also protects.

### Fixed

- A log directory that cannot be created no longer sends every subsequent entry to `file_put_contents()` against a missing path with the warning swallowed. `ensure_log_dir()` returns a bool, `log()` honours it, and the first failure — creating the directory or writing the file — turns file logging off for the rest of the request after one `error_log()` line.

## [3.2.1] - 2026-08-14

### Fixed

- Fieldset children under `hide_child_labels` keep their accessible name. Dropping the per-child `<th>` is a layout choice, but it also removed the only naming source a `select` has, so a child whose title differs from the legend rendered unnamed (WCAG 1.3.1, 4.1.2; axe `select-name`). A labelable child now gets its title as a `<label class="screen-reader-text">`; children that already label themselves — a `checkbox` with a description — are skipped so the control keeps exactly one label ([#14](https://github.com/bgoewert/wp-settings/issues/14)).
- `repeater` cells are named. Every cell control rendered with only a `data-field` hook, and a column `<th>` is not an accessible name for a control, so `textarea` and `select` cells had no name at all and text cells had one only when the child declared a `placeholder` (axe `label`). Each cell now carries `aria-label="{column label}, row {n}"`, falling back to the child's `name`, and rows added or removed in the browser are renumbered to match the visible row position ([#14](https://github.com/bgoewert/wp-settings/issues/14)).

## [3.2.0] - 2026-08-10

### Added

- `WP_Setting::try_decrypt()` and `WP_Setting::try_encrypt()` throw `\RuntimeException` on failure instead of returning the value they were handed, so a caller can tell "this could not be decrypted" from "this decrypted and is wrong" without reimplementing the key/nonce constant naming ([#13](https://github.com/bgoewert/wp-settings/issues/13)). The underlying failure, which may be an `\Error`, is kept as the previous exception. `encrypt()`/`decrypt()` keep their existing degrade-and-log contract.

## [3.1.0] - 2026-08-10

### Changed

- Encryption now writes with openssl (AES-256-GCM) by default, falling back to sodium where openssl is unavailable — the reverse of 3.0.0. openssl is the wider bet: WordPress leans on it for HTTPS, whereas sodium is only *bundled* with PHP and still has to be enabled at build time (`--with-sodium`), so it is routinely absent from minimal and cross-compiled builds. Writing openssl by default keeps a value readable if the site later moves to such a host, and the openssl path is the stronger of the two here because it derives a fresh IV per value instead of reusing the configured nonce.
- Reading is unaffected and needs no migration: `decrypt()` dispatches on the payload's own format, so values written by 3.0.x and earlier keep decrypting as long as sodium is present. Values written from now on carry the `wps.aesgcm.v1:` marker.

## [3.0.1] - 2026-08-10

### Changed

- `WP_Setting_Encryption` no longer needs `ext-mbstring`. Every `mb_strlen()`/`mb_substr()` call in the class already passed the `'8bit'` encoding, which is byte-for-byte what `strlen()`/`substr()` do, so the extension was a silent hard requirement of the encryption path buying nothing. It was undeclared, and a build without it would have failed the same way the missing sodium constants did in [#12](https://github.com/bgoewert/wp-settings/issues/12). Behaviour is unchanged.

## [3.0.0] - 2026-08-10

### Changed

- **Breaking:** `WP_Setting_Encryption::encrypt()` and `decrypt()` now throw `\RuntimeException` on failure instead of returning an `\Error` object. The old behaviour handed back a value the caller could not use as a string, and contradicted the docblocks. `WP_Setting::encrypt()` and `WP_Setting::decrypt()` are unaffected from the outside: they catch the failure and return the original value, as documented. Code calling `WP_Setting_Encryption` directly and testing the result with `instanceof \Error` must catch `\RuntimeException` instead.

### Added

- An openssl fallback for encryption ([#12](https://github.com/bgoewert/wp-settings/issues/12)). Where sodium is unavailable, values are encrypted with AES-256-GCM — an AEAD construction equivalent to `sodium_crypto_secretbox()` — rather than encryption silently becoming impossible. openssl payloads carry a `wps.aesgcm.v1:` marker, so the two formats are told apart on read and existing sodium ciphertexts keep working untouched. Sodium remains the default wherever it is loaded. Unlike the sodium path, the openssl path generates a fresh IV per value instead of reusing the configured nonce, because IV reuse under GCM is catastrophic. A sodium payload still cannot be read on a build without sodium; move the value before migrating, or re-save it.
- `WP_Setting_Encryption::is_available()`, which reports whether either backend is present.
- `ext-sodium` and `ext-openssl` in `composer.json`'s `suggest` block, so the platform requirement is visible at install time. Neither is a hard requirement: encryption is opt-in per field and the rest of the library works without both.

### Fixed

- `WP_Setting_Encryption` no longer fatals on PHP built without sodium ([#12](https://github.com/bgoewert/wp-settings/issues/12)). The key, nonce and MAC lengths were property initialisers reading `SODIUM_CRYPTO_SECRETBOX_*`. Property initialisers are evaluated at instantiation, before any method body runs, so constructing the class raised an undefined-constant `\Error` and the class's own `extension_loaded('sodium')` guards were unreachable. The lengths are now resolved in the constructor, preferring the `SODIUM_*` constants where defined. This made the library unloadable — not merely unable to encrypt — on sodium-less runtimes such as WordPress Playground's WASM build.
- `WP_Setting::encrypt()` and `WP_Setting::decrypt()` catch `\Throwable` rather than `\Exception`, and construct `WP_Setting_Encryption` inside the `try`. An `\Error` is a `\Throwable` but not an `\Exception`, so the intended "warn and return the value unchanged" fallback was skipped and the error took down the request.

## [2.31.2] - 2026-08-07

### Fixed

- `checkbox` fields can be turned off again ([#11](https://github.com/bgoewert/wp-settings/issues/11)). `WP_Setting::save()` stored a PHP boolean, and `update_option($option, false)` does not reliably leave a usable row; `WP_Setting::add_setting()` runs `add_option()` on every admin page load, so the missing row was re-seeded with the field's default and an unchecked box came back checked on the next view. The value is now stored as the string `'1'` or `'0'`, so the row always exists. Reading is unchanged: the on state already read back as `'1'` from the database, and `'0'` is falsy in PHP and already rendered unchecked.

## [2.31.1] - 2026-08-07

### Added

- `WP_Setting::sanitize_color()` and `WP_Setting::is_valid_hex_color()`, public so a consumer can reuse or wrap the library's color validation.

### Fixed

- `color` fields now get a default `sanitize_callback` and no longer store whatever was posted ([#10](https://github.com/bgoewert/wp-settings/issues/10)). The per-type defaults in `WP_Setting::__construct()` covered `email`, `url`, `number`, `sortable`, `text`, `textarea`, `richtext` and `repeater` but not `color`, so a color field fell through `save()` with no callback and the raw `$_POST` value reached the option. A browser's `<input type="color">` only submits `#rrggbb`, but `wp-admin/options.php` writes every registered option from `$_POST`, so a crafted request could store arbitrary text in a value consumers routinely interpolate into a `<style>` block or an inline `style` attribute. Only `#rgb` and `#rrggbb` are accepted — `rgb()`, `hsl()` and named colors are rejected, matching what the control can submit — and an invalid value stores `false` rather than falling back to the field's default, consistent with how `url` and `email` already reject invalid input. Pass your own `sanitize_callback` to accept other CSS color syntaxes.
- `repeater` children declared as `type => color` are validated the same way instead of falling through to `sanitize_text_field()`, which stripped tags but left a non-color remnant of the submitted value. An invalid child value is stored as an empty string, since a row field holds a string.

## [2.31.0] - 2026-08-06

### Added

- `WP_Setting::UNLABELABLE_TYPES` and `WP_Setting::renders_labelable_control()`, which name the field types whose markup has no single control carrying the field slug. Use the method when rendering your own row headings.

### Fixed

- Settings rows now associate their visible title with the field's control ([#9](https://github.com/bgoewert/wp-settings/issues/9)). WordPress's `do_settings_fields()` wraps a row's `<th>` text in `<label for="…">` only when the field declares `label_for` in its args, and the library never set it, so every control on every screen built with it rendered a heading assistive technology could not associate with its input — a WCAG 1.3.1/4.1.2 failure on the whole screen at once (axe `label` at critical impact, plus `select-name` for `select` fields, which have no other naming source). `label_for` now defaults to the field slug, which is the id every single-control renderer emits. A consumer passing its own `label_for` keeps it, and an explicit empty string opts out, since WordPress tests the arg with `! empty()`.
- The label is deliberately skipped for the types in `WP_Setting::UNLABELABLE_TYPES`, where nothing carries the slug and a `for` would point at a nonexistent element: `radio` (one wrapped label per option, inputs have no id), `sortable`, `table`, `field_map` and `repeater` (a control per row), `advanced` and `fieldset` (children label themselves), `hidden` (registers no row), and `richtext` (TinyMCE hides the textarea holding the id). Any other type — including a custom input type falling through to the text renderer — gets the label.
- `fieldset` children no longer emit an orphan `<label for="{child slug}">` when the child is one of those types; the heading renders as plain `<th>` text instead. `advanced` children, whose `<p><strong>` heading was never associated with anything, are now wrapped in a `<label for>` when the child is labelable, with identical visual markup.

## [2.30.1] - 2026-08-04

### Removed

- `WP_Settings::__construct()` no longer creates a `{text_domain}_key` option ([#8](https://github.com/bgoewert/wp-settings/issues/8)). Nothing ever read it — `WP_Setting_Encryption` takes its key from a `wp-config.php` constant, falling back to `LOGGED_IN_KEY` — but because the option was written non-autoloaded and the constructor runs on every request, `add_option()`'s existence check cost one `SELECT` on every uncached frontend page view for the life of the site. Existing rows are left in place rather than deleted, in case a consumer has come to rely on the value; delete `{text_domain}_key` manually if you want the row gone.

## [2.30.0] - 2026-07-30

### Added

- Text-like fields (`text`, `email`, `url`, `number`, `password`) and `textarea` fields now accept a `readonly` key in `$args`, so a field can be rendered non-editable without a consumer shipping its own `<script>` to set `readOnly` after load ([#7](https://github.com/bgoewert/wp-settings/issues/7)). Boolean attributes are rendered by presence, not value: a truthy arg emits the bare `readonly` attribute and any falsy arg (`false`, `0`, `'0'`, `''`, `null`) omits it entirely, because a browser honours `readonly="0"` exactly as it honours `readonly`. The new `WP_Setting::PASSTHROUGH_BOOLEAN_INPUT_ATTRIBUTES` constant lists which attributes take this path. `disabled` is deliberately excluded: browsers drop disabled inputs from the POST body and `wp-admin/options.php` writes every registered option from `$_POST`, so a disabled field would blank its own stored option on save. `readonly` fields are uneditable in the browser only — a crafted POST can still change the value, so keep enforcing invariants in `sanitize_callback`.

## [2.29.2] - 2026-07-27

### Fixed

- Text-like fields (`text`, `email`, `url`, `number`, `password`) now render the `min`, `max`, `step`, `pattern`, `minlength`, `maxlength`, `size` and `autocomplete` keys from `$args` onto the `<input>`. These were accepted by the constructor and already whitelisted for the `wp_kses()` pass, but `render_text_value()` never emitted them, so number fields silently lost their client-side bounds and stepper granularity ([#5](https://github.com/bgoewert/wp-settings/issues/5)). Empty strings and non-scalar values are skipped, `0` is rendered, and values are escaped with `esc_attr()`. Server-side sanitization is unchanged — `min`/`max` remain browser-side hints, so keep enforcing hard bounds in a `sanitize_callback`.

## [2.29.1] - 2026-07-24

### Fixed

- `WP_Setting_Encryption` no longer emits the PHP 8.1+ `mb_strlen(): Passing null to parameter #1` deprecation. `check_key_len()`, `check_nonce_len()` and `safe_base64_decode()` now coerce their argument to a string at the point of use, so a null from an unset key/nonce constant or an empty stored option can no longer reach `mb_strlen()`/`base64_decode()`. Guarding the leaf helpers closes the paths that the v2.28.4 constant-cast fix did not cover.

## [2.29.0] - 2026-07-17

### Added

- `WP_Setting::set_text_domain( string $domain )`, a documented way to set the static `WP_Setting::$text_domain` (with the same hyphen-to-underscore normalization `WP_Settings::__construct()` applies) without constructing a full `WP_Settings` subclass.
- `WP_Setting::get()` and `WP_Setting::set()` now trigger `_doing_it_wrong()` when called while `$text_domain` is still unset, naming the likely cause (a `WP_Settings` subclass constructed only inside `if ( is_admin() )`) and the fix. Visible under `WP_DEBUG`, silent in production; the existing fallback return value is unchanged either way. This surfaces a previously-silent bug: without a set text domain, both methods read/write an unprefixed, nonexistent option key on every request outside wp-admin (frontend, REST, WP-CLI), always returning the caller's hardcoded default instead of the admin-configured value.

## [2.28.4] - 2026-07-15

### Fixed

- `WP_Setting_Encryption::get_default_key()` and `get_default_nonce()` no longer emit an `mb_strlen(): Passing null to parameter #1 ($string) of type string is deprecated` warning on PHP 8.1+ when the key/nonce constant is defined with a `null` value (e.g. `define('X_KEY', getenv('X_KEY') ?: null)`, a common "not configured yet" pattern). The constant's value is now cast to a string before being base64-decoded and length-checked.
- `WP_Settings::init()` no longer emits an `Undefined array key "name"` warning when a registered settings section omits the `name` key. It now falls back to an empty string, matching the existing `?? $key` fallback already used for `slug` on the same line.
- Added regression coverage confirming `WP_Setting::set()`/`delete()`'s existing `(string)` cast keeps the text-domain-normalization `str_replace()` call from ever receiving a `null` subject, closing out the last of the three overlapping null/undefined-index bugs reported across the 2.27.3 and 2.28.2 vendored versions in downstream consumers.

## [2.28.3] - 2026-07-14

### Fixed

- `WP_Setting::get()`, `set()`, and `delete()` no longer emit a `str_replace()`/`strpos(): Passing null to parameter #1/#3` deprecation warning on PHP 8.1+ when called with a `null` setting name (e.g. from an unset field slug). The setting name is now cast to a string on entry, matching the fix already applied to `normalize_text_domain()` in 2.28.2.

## [2.28.2] - 2026-07-09

### Fixed

- `normalize_text_domain()` no longer emits a `str_replace(): Passing null to parameter #3 ($subject) is deprecated` warning on PHP 8.1+. The text domain is now cast to a string before replacement, so calls made before a consumer sets the static `$text_domain` degrade to an empty prefix instead of tripping the deprecation.

## [2.28.1] - 2026-07-09

### Fixed

- Composer dist archives no longer ship development-only files. `tests/`, `openspec/`, `.github/`, `phpunit.xml.dist`, `composer.lock`, and internal docs (`AGENTS.md`, `CLAUDE.md`, `CONTRIBUTING.md`) are excluded via `.gitattributes` `export-ignore`, so production consumers pulling the release get a lean `vendor/` dir. `src/`, `CHANGELOG.md`, `README.md`, `LICENSE`, and `composer.json` still ship.

## [2.28.0] - 2026-07-09

### Changed

- Container fields (`advanced` and `fieldset`) now render each child through the child's own field renderer — the same path a top-level field uses — instead of a fixed set of hardcoded types. Any field type can now be nested as a child, including `repeater`, `field_map`, `radio`, `richtext`, `sortable`, and a nested `advanced`/`fieldset`; previously only `checkbox`, `text`/`email`/`url`/`number`, `textarea`, and `select` rendered and other types produced no output. A child's custom `callback` is now invoked with its `args`, matching top-level fields — this activates callbacks that were previously ignored on container children and may surface latent consumer bugs.
- Enter-to-submit now applies to all single-line text fields (`text`, `email`, `url`, `number`, `password`) at both the top level and as container children, rather than only text children of `advanced` containers.
- Top-level `advanced`/`fieldset` containers now span the full width of the settings table by reclaiming the empty label column.

### Added

- Add `hide_child_labels` arg for `fieldset` fields. When `true`, each child's label column is dropped and the control spans the full width, letting the `<legend>` serve as the group label — useful when a child's title merely repeats the legend (e.g. a lone repeater). Defaults off; existing fieldsets are unchanged.

## [2.27.3] - 2026-05-26

### Fixed

- Use plugin version for admin asset cache busting instead of hardcoded `1.0.0`.

## [2.27.2] - 2026-05-08

### Fixed

- Fix `numbered_rows` repeater row number circles overlapping the first cell. Replaced unreliable `position: absolute` on `<tr>::before` (CSS spec does not guarantee `<tr>` establishes a containing block) with an explicit `<td class="wps-repeater-row-number">` cell and a matching empty `<th>` in the header row. CSS counters now render via `td::before`, which is a proper table layout participant and behaves consistently across all browsers.

## [2.27.1] - 2026-05-04

### Fixed

- Extend `reset_button` arg support to `text` fields (e.g. subject line inputs). The underlying JS sets `.value` on the element by ID, which works identically for `<input>` and `<textarea>`.

## [2.27.0] - 2026-05-04

### Added

- Add `merge_tags` arg (associative array of `'{placeholder}' => 'Label'`) to `text`, `textarea`, and `richtext` fields. Renders a scoped "Insert Merge Tag ▼" dropdown button after the field that inserts the selected tag at the cursor. For `richtext`, uses `tinymce.get(id).insertContent()` when the visual editor is active, with a textarea cursor-insertion fallback. Each dropdown is self-contained with no shared state between fields.
- Add `reset_button` arg (boolean) to `textarea` and `richtext` fields. When `true` and `default_value` is set, renders a "Reset to Default" button that restores the field to its default value. For `richtext`, uses `tinymce.get(id).setContent()` when the visual editor is active, with a direct `textarea.value` fallback.
- Add error alert email notifications to the built-in logging tab. Two new settings — **Notify on Errors** (checkbox) and **Alert Email Addresses** (comma-separated text, shown when the checkbox is enabled) — appear automatically when the logging feature is enabled. When an error-level entry is logged, `wp_mail()` fires for each configured address.

## [2.26.1] - 2026-05-01

### Fixed

- Fix `richtext` editor height not auto-expanding to fit content. Removed `teeny` mode (which excluded the `wpautoresize` plugin) and enabled `wp_autoresize_on` with `add_unload_trigger: false` so the editor grows to fit its content without clipping.

## [2.26.0] - 2026-05-01

### Added

- Add `richtext` field type backed by `wp_editor()`. Sanitizes with `wp_kses_post()` so HTML tags are preserved. Useful for formatted text fields such as email body templates.

## [2.25.0] - 2026-05-01

### Added

- Add `preserve_percent_encoded` (boolean, default `false`) flag to repeater child config. When `true`, the repeater bypasses WP's `sanitize_text_field` / `sanitize_textarea_field` for that child and uses an in-package sanitizer that strips HTML but preserves percent-encoded sequences (`%XX`). Required for fields that legitimately hold SOQL `LIKE` patterns, URL-encoded values, MySQL collation names, etc. — the WP defaults silently strip any `%[a-f0-9]{2}` pattern, which destroyed values like `%DA2%`. Flag is opt-in to avoid changing default sanitization behavior for existing consumers.

## [2.24.0] - 2026-04-28

### Added

- Add `WP_Setting::make()` named static constructor as a readable alternative to the positional `new WP_Setting(...)` call; promotes `$args` before display params and surfaces `$sanitize_callback` as a first-class parameter instead of requiring it inside `$args`

## [2.23.0] - 2026-04-28

### Added

- Add `args['numbered_rows']` boolean (default `false`) to repeater fields — when `true`, each row gets a CSS counter badge (1, 2, 3…) via `wps-repeater-numbered` wrapper class; counters re-number automatically as rows are added or removed without any JS changes

## [2.22.3] - 2026-04-28

### Fixed

- Fix Logging tab silently dropped when child class calls `parent::__construct()` before defining its own sections/settings — `append_logging_definitions()` now defers to `admin_init` at priority 0 (before `init()` at priority 10) via `_append_logging_definitions_once()`, so the child constructor always fully runs first; a guard prevents double-append if called explicitly

## [2.22.2] - 2026-04-28

### Fixed

- Fix `menu_page_callback()` saving all tabs on every submit — settings from other tabs were not in POST data, causing text fields to be overwritten with null and checkboxes forced to false; now only saves settings belonging to the active tab via new `save_tab_settings(string $tab): void` protected method (overridable by child classes)

## [2.22.1] - 2026-04-28

### Fixed

- Fix fieldset children rendering twice — `init()` was passing `true` to `$child->init()`, causing each child to register as a standalone `add_settings_field()` row in addition to rendering inside the fieldset box; changed to `false` to match `advanced` behavior

## [2.22.0] - 2026-04-28

### Added

- Add `rows`, `class`, and `placeholder` args passthrough to `render_textarea_value()` for standalone textarea fields, matching behavior already present in advanced/fieldset child renderers
- Make `<details>` inline style in `init_advanced()` overridable via `args['style']`; defaults to previous style (removing the forced `margin-top: 20px` when inside a WordPress settings table `<td>`)

### Fixed

- Fix `WP_Setting::save()` missing `case 'fieldset'` branch — fieldset children were silently discarded; now mirrors the `case 'advanced'` behavior and iterates children recursively

## [2.21.1] - 2026-04-27

### Fixed

- Fix prefix mismatch: normalize `text_domain` in `WP_Setting` constructor so `$this->slug` matches the key used by `WP_Setting::get()`/`set()`. Settings with hyphenated text domains (e.g. `my-plugin`) were silently writing to a different option key than programmatic reads, making form-saved values invisible to `::get('short_name')` callers.
- Add `WP_Setting::migrate_option_prefix()` to rename existing option rows from the old hyphenated prefix to the normalized underscore prefix on plugin upgrade.

## [2.21.0] - 2026-04-16

### Added

- Add `WP_Setting::delete()` static method to complete the get/set/delete CRUD API, with the same slug prefix normalization as `get()` and `set()`

## [2.20.1] - 2026-04-16

### Fixed

- Fix `WP_Setting::set()` missing `$autoload` parameter — pass it through to `update_option()` (WP 6.4+)

## [2.20.0] - 2026-04-16

### Added

- Add `autoload` parameter to `WP_Setting` to control whether options are loaded on every WordPress page load, with guidance on when to enable or disable autoloading

### Changed

- Disable autoloading for the encryption key option, as it is only needed on settings pages

## [2.19.0] - 2026-04-14

### Added

- Add repeater field type for dynamic lists of structured rows with configurable child fields (text, email, url, number, textarea, select)

### Fixed

- Fix password field "Show" button not working on custom admin pages by enqueuing the `wp-auth` script when password fields are present

## [2.18.1] - 2026-03-20

### Fixed

- Preserve the normal Enter-to-save behavior for text-like child fields inside advanced settings groups

## [2.18.0] - 2026-03-20

### Added

- Add optional built-in logging support with a `Logging` settings tab, plugin log files, retention controls, and an admin log viewer

## [2.17.3] - 2026-03-20

### Fixed

- Prevent advanced child settings from being registered and rendered as standalone rows beneath the collapsible advanced field

## [2.17.2] - 2026-03-16

### Fixed

- Fixed greedy regex in wp-config.php constant parsing that captured closing punctuation, causing base64 decoding to fail and wrong encryption key bytes to be used
- Fixed auto-generated encryption constants being appended after `require_once wp-settings.php` in wp-config.php, making them unavailable during WordPress execution

## [2.17.0] - 2026-03-04

### Added

- Support newlines in textarea fields by preserving line breaks on save and render

## [2.16.7] - 2026-03-02

### Fixed

- Add class existence guards to prevent fatal redeclaration errors when multiple plugins load the library

## [2.16.6] - 2026-03-02

### Changed

- Improve constructor flexibility with null parameter support and input validation
- Normalize text domain to use underscores consistently for option names

### Fixed

- Handle associative array keys when getting default tab
- Display settings saved notification

## [2.16.3] - 2026-02-13

### Fixed

- Filter out field map rows where either destination or source field is empty during save

## [2.16.2] - 2026-02-13

### Fixed

- Fix has_settings_for_tab to check both prefixed and non-prefixed page values

## [2.16.1] - 2026-02-13

### Fixed

- Only render form wrapper and submit button when tab has actual settings fields, not just section callbacks

## [2.16.0] - 2026-02-12

### Added

- Support rendering both table and settings sections on the same tab

## [2.15.1] - 2026-02-12

### Fixed

- Change default footer_text behavior to show empty string instead of WordPress default on plugin settings pages

## [2.15.0] - 2026-02-12

### Added

- Add optional `version` property to display plugin version in admin footer on settings pages (right side)
- Add optional `footer_text` property to customize left side of admin footer on settings pages

## [2.14.0] - 2026-02-03

### Added

- Add `show_status_toggle` option for WP_Settings_Table to display Enable/Disable buttons on individual rows

## [2.13.0] - 2026-02-03

### Added

- Add `field_map` field type for dynamic field mapping with add/remove rows and merge tag selector

### Fixed

- Fix checkbox fields not being checked when editing table rows in modals

## [2.11.0] - 2026-02-02

### Added

- Add `fieldset` field type for visual grouping of child settings
- Add support for `fieldset` and `advanced` fields in table modals

## [2.10.0] - 2026-01-30

### Added

- `collapsed` parameter for advanced fields (defaults to `true`, set to `false` to expand by default)

## [2.9.0] - 2026-01-30

### Added

- Base badge style for sortable fields (`.wps-sortable-badge`)

## [2.8.0] - 2026-01-30

### Added

- `table` field type for embedding WP_Settings_Table instances within sections alongside other settings
- `item_meta` option for sortable fields to add custom classes and badges to individual items

## [2.7.0] - 2026-01-29

### Added

- Support for using array keys as section slugs (backward compatible with explicit `slug` property)

## [2.6.0] - 2026-01-29

### Added

- Conditional field visibility via `conditions` key in args array with operators: `equals`, `not_equals`, `in`, `not_in`, `empty`, `not_empty`

## [2.5.0] - 2026-01-21

### Added

- `sortable` field type with drag-and-drop ordering and numeric position inputs
- Sortable field admin JS/CSS assets loaded only when sortable fields are present

## [2.4.0] - 2026-01-21

### Added

- `WP_Settings_Table` for reusable settings tables with modal CRUD, bulk actions, and inline status toggles
- Shared admin JS/CSS assets for table UI interactions
- Unbound field rendering and sanitization helpers on `WP_Setting` to reuse field definitions in tables
- Tests covering settings table CRUD and bulk actions

## [2.3.0] - 2026-01-21

### Added

- Validation helper methods: `WP_Setting::is_valid_url()`, `WP_Setting::is_valid_email()`, `WP_Setting::is_not_empty()` for validating user input
- Sanitization helper methods: `WP_Setting::sanitize_url()`, `WP_Setting::sanitize_email()`, `WP_Setting::sanitize_text()` for sanitizing and validating values
- Default automatic sanitization for field types:
  - `email` fields now automatically sanitize and validate email addresses
  - `url` fields now automatically sanitize and validate URLs
  - `number` fields now automatically validate numeric values
  - `text` and `textarea` fields now automatically sanitize text input (strip tags, trim whitespace)
- Custom `sanitize_callback` in args array can override default sanitization for any field type

## [2.2.0] - 2026-01-12

### Added

- Flexible constructor: `WP_Settings::__construct()` now accepts either a plugin data array OR a simple text domain string for easier initialization
- Automatic duplicate menu prevention: `WP_Settings::admin_menu()` now checks global `$submenu` before registering to prevent duplicate menu entries when multiple classes extend `WP_Settings`

### Fixed

- Encryption keys and nonces are now properly base64-decoded when retrieved from wp-config constants using a safe decoder that maintains backward compatibility with non-encoded values

## [2.1.0] - 2026-01-08

### Added

- Support sanitize callbacks in WP_Setting via `sanitize_callback` key in args array

## [2.0.0] - 2026-01-08

### Removed

- **Breaking:** Remove `$text_domain` parameter from `WP_Setting` constructor. Text domain is now set automatically via static property by `WP_Settings` parent class.

## [1.1.2] - 2025-12-15

### Fixed

- Standalone checkbox fields not sending unchecked values (added hidden field that advanced field checkboxes already had)
- Password fields being overwritten with empty values on save (only saves when new value provided)
- Password fields displaying saved values in plain text (now shows placeholder for security)
- Advanced field parent's save() method to automatically save all child settings
- Array values causing errors in text inputs (added safety check)
- Required attribute showing on password fields with existing values

## [1.1.1] - 2025-12-07

### Fixed

- Advanced field child settings not saving (children were not registered with WordPress)

## [1.1.0] - 2025-12-01

### Added

- Add `hidden` field type for storing values without rendering table rows
- Add `advanced` field type with collapsible `<details>` section containing child settings

## [1.0.0] - 2025-11-15

### Added

- Add basic settings for text, textarea, checkbox, radio, and select
- Add basic encryption/decryption based on existing default wp-config salts
