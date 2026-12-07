# Changelog

All notable changes to `statamic-forms-replicator` will be documented in this file.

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
