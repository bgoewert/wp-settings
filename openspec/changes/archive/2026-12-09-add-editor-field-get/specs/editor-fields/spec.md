## ADDED Requirements

### Requirement: A declared field is read back in PHP

`WP_Editor_Field::get( $post, $key )` SHALL return the value of the field declared with `$key` for the post's type, after the field's sanitizer: a `WP_Term` or `null` for `single_term`, a `string` for `text` and `select`, an `int` for `number` and `media`, and a `bool` for `toggle`. A key not declared for the post's type SHALL raise `_doing_it_wrong()` and return `null`.

#### Scenario: Reading a single-term field

- **WHEN** a post filed under the Hardware term is read with its `single_term` field's taxonomy as the key
- **THEN** the Hardware `WP_Term` is returned

#### Scenario: Reading a value the field would no longer store

- **WHEN** a `media` field holds the id of a deleted attachment, or a `select` field holds a value no longer in its options
- **THEN** `get()` returns `0` or `''`

#### Scenario: Reading an undeclared key

- **WHEN** `get()` is called with a key no field declares for the post's type
- **THEN** it returns `null` and raises `_doing_it_wrong()`
