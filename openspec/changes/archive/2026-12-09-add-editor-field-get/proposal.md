## Why

A plugin that declares a `WP_Editor_Field` still has to know where the value lives to read it back: `get_post_meta()` with the right key and `single`, or `wp_get_object_terms()` and picking the first term. It also gets the raw stored value, so a deleted attachment or a select option dropped from the declaration reads as a value. `WP_Setting::get()` already spares settings fields this, and editor fields should read the same way.

## What Changes

- `WP_Editor_Field::get( $post, $key )` returns a field's value for a post, typed by the field: a `WP_Term` or `null` for `single_term`, a `string` for `text` and `select`, an `int` for `number` and `media`, and a `bool` for `toggle`.
- The value goes through the field's sanitizer on the way out, so it matches what the field would store today: a `select` value no longer declared reads as `''`, and a `media` id that is no longer an attachment reads as `0`.
- A key not declared for the post's type raises `_doing_it_wrong()` and returns `null`.

## Capabilities

### New Capabilities
<!-- None. -->

### Modified Capabilities

- `editor-fields`: adds reading a declared field's value back in PHP.

## Impact

- `src/WP_Editor_Field.php`: a new static `get()`.
- README's Block Editor Fields section gains a reading example.
- No change to storage, REST or the editor script.
