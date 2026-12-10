# Tasks

## 1. Reader

- [x] 1.1 `WP_Editor_Field::get( $post, $key )` typed by the field and sanitized on read, verified by integration tests for each type, a deleted attachment, an undeclared select value and a post with two terms
- [x] 1.2 An undeclared key or a missing post returns `null`, and an undeclared key raises `_doing_it_wrong()`, verified by integration tests

## 2. Docs

- [x] 2.1 README: reading a field back, and that `get()` does no capability check
