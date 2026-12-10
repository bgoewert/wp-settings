# editor-fields Specification

## Purpose
Lets a plugin declare a block-editor control for one post meta key or one taxonomy in PHP, and refuse a publish that leaves a required one empty, without writing its own editor script.

## Requirements

### Requirement: An editor field is declared in PHP

A `WP_Editor_Field` SHALL take a post type, exactly one of a `meta` key or a `taxonomy`, a `type` and a `label`. A meta field SHALL be readable through the post's REST endpoint only in the edit context, writable by a user who can edit the post, and SHALL store only values its type allows. A public taxonomy declared before it is registered SHALL be shown in REST; a taxonomy that is not public SHALL NOT be.

#### Scenario: A select field is written through REST

- **WHEN** an editor saves a post through REST with a select field's meta set to a declared option, and then to an undeclared value
- **THEN** the declared option is stored, and the undeclared value is not

#### Scenario: An invalid declaration

- **WHEN** a field names both `meta` and `taxonomy`, or a type its storage cannot hold
- **THEN** construction throws `InvalidArgumentException`

### Requirement: A field renders where it is placed

A `summary` field SHALL render as a row in the post summary, laid out as core's Status row, showing its current value and an edit button that opens the control in a popover. A `panel` field SHALL render in a document settings panel titled by its `panel` argument, or its label; fields naming the same panel SHALL share it.

#### Scenario: A summary row

- **WHEN** an author opens a post whose type has a summary field
- **THEN** the field's row reads as Status does, and pressing its edit button opens a popover holding the control

### Requirement: A single-term field holds one term

A `single_term` field SHALL replace core's panel for its taxonomy, and SHALL write the post's terms as an array of at most one term.

#### Scenario: Choosing a term

- **WHEN** an author picks a term in the row's popover
- **THEN** core's checklist panel for the taxonomy is absent, and the post's terms are that one term

### Requirement: A required field refuses a publish without a value

A field with `required` set to `publish` SHALL make the server refuse a save whose resulting status is `publish`, `future` or `private` while the field has no value, with a message naming the field. A `single_term` field SHALL refuse such a save carrying more than one term. Through REST the refusal SHALL write nothing and return a 400 error; any other save SHALL be stored as a draft and the message shown as an admin notice.

#### Scenario: A REST publish without the value

- **WHEN** a post is published through REST without a required field's value
- **THEN** the response is a 400 error with the field's message, and the post is unchanged

#### Scenario: A REST publish with the value

- **WHEN** a post is published through REST with the required value in the same request
- **THEN** the post is published

#### Scenario: A classic publish without the value

- **WHEN** a post is published outside REST without a required field's value
- **THEN** it is stored as a draft and the next admin screen says why

#### Scenario: A value the field would not store

- **WHEN** a post is published with a required value its type discards, such as a select value not in its options, text that is only markup, or a media id that is no attachment
- **THEN** the publish is refused as if the value were missing

### Requirement: A refused field shows it is invalid

A required field's control SHALL be labeled with "(Required)". It SHALL NOT show as invalid until a publish is refused for it; it SHALL then show the refusal message in core's error color with an error icon, and SHALL stop when it has a value. A required field SHALL also render in the pre-publish panel.

#### Scenario: A refused publish

- **WHEN** an author publishes a post without a required field's value
- **THEN** the pre-publish panel carries the field's control, and the field shows the message in red with an error icon until a value is chosen, and the post's status reads as the server kept it

#### Scenario: Core renames its error color

- **WHEN** core stops defining the design token the invalid state reads
- **THEN** the e2e suite fails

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
