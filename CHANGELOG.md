# Changelog

All notable changes to `statamic-forms-replicator` will be documented in this file.

## 0.1.3 - 2026-12-07

- In the form builder, a row card now renders when the row holds a dropdown or another field that needs its own data. In 0.1.2 the card stayed empty.
- Artwork for the README and the Statamic Marketplace.

## 0.1.2 - 2026-12-07

- In the form builder the replicator now previews as the rows a visitor starts with (the minimum, at least one), each a white card with the row's fields, as a Group shows its fields. It showed only its add button before. Submissions in the Control Panel keep the table.

## 0.1.1 - 2026-12-07

Fixes from a code review of 0.1.0.

- Forms whose fields still come from an old blueprint keep Statamic's own Replicator: it shares the handle `replicator` with this field, and 0.1.0 rendered and processed it as this one.
- Row fields linked or imported from a fieldset are now part of the row; 0.1.0 dropped them.
- A dropdown that allows more than one choice is left out of the row, with a warning in the log, instead of rendering as a single choice.
- New rows start with each field's default value.
- A field's instructions show under its input as help text, tied to it with `aria-describedby`. The view gets `alpine_describedby` and `default_value` per column.
- A failed submission with invalid UTF-8 renders the form again instead of failing.
- A list posted for a row field is dropped, so the mail and the CSV export never get an array where they expect text. The email partial prints any list a row still holds as JSON.
- Every exporter that uses Statamic's own CSV class gets the row-aware one and keeps its settings, such as a semicolon delimiter.
- A site override is now looked up as `forms/fields/form_replicator` first, so it doesn't also restyle Statamic's own Replicator. The `replicator` name still works.
- The builder setting is labelled "Add button label", and the Dutch strings Statamic already translates are removed.
- Show and hide conditions on fields inside a row are documented as not supported.

## 0.1.0 - 2026-12-07

First release: a Replicator field for Statamic Forms, where visitors add and remove rows of fields.

- Editors add a **Replicator** from the form builder's Structure group and pick the row's fields with the same picker a Group uses. Settings: minimum rows, maximum rows and the add button's label.
- Rows hold Short answer, Long answer, Email, Phone, Website, Number, Currency, Dropdown and Date picker fields. Other fields are left out of the row, with a warning in the log.
- With `js="alpine"` visitors add and remove rows, and the rows are in the field's Alpine data as `rows`, for example for a live total. Without a JS driver the form shows plain inputs.
- Each row field is validated on its own, with errors such as `expenses.1.amount`. Blank rows are left out and don't count towards the minimum. Keys a row doesn't have are dropped.
- The Control Panel shows the rows as a Grid.
- Statamic's CSV exporter is replaced by one that puts a replicator in one cell, a line per row. A site that configured its own exporter keeps it.
- A partial renders the rows as a table in a form email.
- Plain, overridable Antlers and Blade views, with Dutch translations.
