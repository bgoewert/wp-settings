## Context

`WP_Editor_Field` keeps every declaration in a static list by post type, so the post's type and a key are enough to find the field. `WP_Setting::get( $setting, $default )` is the reader for settings fields.

## Goals / Non-Goals

**Goals:**

- One call reads any declared field, typed by its declaration.

**Non-Goals:**

- A setter. Writes go through the editor, REST or `update_post_meta()`, which already run the field's sanitizer.
- A capability check. `get()` reads like `get_post_meta()`; the caller decides who sees the value.

## Decisions

- **Static, keyed by post and key.** `WP_Editor_Field::get( $post, $key )` takes a post id or `WP_Post`, looks up the field by the post's type, and needs no instance. Passing the instance around was the alternative, and a theme template has no handle on it.
- **Sanitized on read.** The stored value goes through `sanitize()`. A field whose declaration changed, or whose attachment was deleted, reads as what it would store now, not as a stale value.
- **`single_term` returns a `WP_Term` or `null`.** It holds one term, so an array would make every caller pick the first one. If a post holds more than one term from before the field was declared, the lowest term id wins, so the answer is stable.
- **No default argument.** A missing value reads as the type's empty value (`''`, `0`, `false`, `null`), which is what the required rule treats as missing. `?:` at the call site covers a fallback, as with `WP_Setting::get()`.
- **An undeclared key is a developer error.** It raises `_doing_it_wrong()` and returns `null`, so a typo shows under `WP_DEBUG` instead of reading as an empty value.

## Risks / Trade-offs

- [`get()` returns a private field's value to any PHP caller] → Documented: a template that prints it must check the reader can see it, as with `get_post_meta()`.
