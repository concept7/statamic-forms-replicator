![Statamic Forms Replicator: repeating rows for Statamic forms](https://raw.githubusercontent.com/concept7/statamic-forms-replicator/0.x/art/banner.png)

# Statamic Forms Replicator

[![Latest Version on Packagist](https://img.shields.io/packagist/v/concept7/statamic-forms-replicator.svg?style=flat-square)](https://packagist.org/packages/concept7/statamic-forms-replicator)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/concept7/statamic-forms-replicator/run-tests.yml?branch=0.x&label=tests&style=flat-square)](https://github.com/concept7/statamic-forms-replicator/actions?query=workflow%3Arun-tests+branch%3A0.x)
[![Total Downloads](https://img.shields.io/packagist/dt/concept7/statamic-forms-replicator.svg?style=flat-square)](https://packagist.org/packages/concept7/statamic-forms-replicator)

A Replicator field for Statamic Forms: visitors add and remove rows of fields,
such as expense lines, travel companions or order items.

Editors build the row in the form builder, with the same field picker a Group
uses. Each row field is validated on its own, blank rows are left out, and the
rows show up in the Control Panel, in the CSV export and in form emails.

![An editor builds the row in the form builder, visitors add the rows they need, and every submission stores clean rows](https://raw.githubusercontent.com/concept7/statamic-forms-replicator/0.x/art/how-it-works.png)

## Requirements

- PHP 8.4+
- Statamic 6.44+, with its form builder (Forms 2)

## Installation

```bash
composer require concept7/statamic-forms-replicator
```

## Building a form

In the form builder, add a **Replicator** field from the Structure group, then
add the fields of a row to it. Its settings:

| Setting | |
| --- | --- |
| Minimum rows | Rows a visitor has to fill in. The form starts with this many, and with at least one. |
| Maximum rows | Rows a visitor can add. Empty means no limit. |
| Add button label | The text on the add button. Defaults to "Add row". |

A row can hold Short answer, Long answer, Email, Phone, Website, Number,
Currency, Dropdown and Date picker fields, including ones linked or imported
from a fieldset. Other fields, such as uploads, groups, choice grids or a
dropdown that allows more than one choice, are left out of the row, and a
warning goes to the log.

A new row starts with each field's default value, and a field's instructions
show under its input as help text. Show and hide conditions on the fields
inside a row aren't supported: every field of a row always shows.

In the form builder the field previews as the rows a visitor starts with, the
minimum and at least one: each a white card with the row's fields, as a Group
shows its fields. A submission in the Control Panel shows its rows as a table.

The builder labels come in English and Dutch.

## On the front end

Render the form as you render any other. With Alpine as the JS driver, visitors
add and remove rows themselves:

```antlers
{{ form:create in="declaration" js="alpine" }}
    {{ fields }}
        <label>{{ display }}</label>
        {{ field }}
    {{ /fields }}
{{ /form:create }}
```

Without a JS driver the form shows the minimum number of rows, at least one, as
plain inputs, without add or remove buttons.

The inputs are named `expenses[0][description]`, `expenses[0][amount]` and so
on. After a failed submission the rows come back with what the visitor entered
and each error under its own input.

### Styling

The field renders plain, accessible markup. To style it, copy the view from
`resources/views/forms/antlers/fields/replicator.antlers.html` (or the Blade
one) in this package to
`resources/views/vendor/statamic/forms/fields/form_replicator.antlers.html` in
your site, and change it there.

A copy named `replicator.antlers.html` works too, as it did in 0.1.0, but
Statamic's own Replicator uses that name as well: forms whose fields still come
from an old blueprint would render with your copy.

The view gets:

| Variable | |
| --- | --- |
| `columns` | One per row field: `key`, `display`, `instructions`, `input` (`text`, `textarea`, `number`, `select` or `date`), `input_type`, `placeholder`, `min`, `max`, `step`, `prepend`, `append`, `options`, `required`, `width`, and the Alpine expressions `alpine_name`, `alpine_id`, `alpine_model`, `alpine_error` and `alpine_describedby`, and the field's `default_value`. |
| `rows` | The rows to render without a JS driver. Each has a `label` and `cells`: the column with its `name`, `id`, `value`, `error` and, for a dropdown, `options` with `selected`. |
| `id` | The field's id. A cell's help text has the id `{cell id}-instructions` and its error `{cell id}-error`; with Alpine, `alpine_describedby` gives the one to point `aria-describedby` at. |
| `alpine_data` | The Alpine data of the field: `rows` and a `blankRow`. Each row has an `_id` and its `_errors`. |
| `alpine_add`, `alpine_remove`, `alpine_can_add`, `alpine_can_remove`, `alpine_row_label`, `alpine_remove_label` | Alpine expressions for the buttons and labels. |
| `add_row` | The add button's text. |

### Totals

With Alpine, the rows live in the field's own Alpine data as `rows`, so markup
in your copy of the view can use them. For a total of the amounts:

```html
<p>
    Total:
    <span x-text="rows.reduce((total, row) => total + Number(row.amount || 0), 0).toFixed(2)"></span>
</p>
```

The fields outside the replicator are in the form's Alpine data, so the same
expression can use them too, for example `kilometers * 0.23`. Calculate totals
again on the server before you rely on them: a visitor can change anything the
browser sends.

## Submissions

A submission stores the filled rows as a list, with only the row's own fields:

```yaml
expenses:
  -
    description: Train
    amount: 12.5
  -
    description: Lunch
    amount: 8.0
```

- A row where every field is blank is left out. It isn't validated and doesn't
  count towards the minimum, so an untouched extra row never blocks a
  submission.
- Errors are named after the row the visitor filled in, such as
  `expenses.1.amount`.
- Keys the row doesn't have are dropped, whatever the browser sends.
- The Control Panel shows the rows as a Grid.

### CSV export

Statamic's CSV export can't handle rows. This addon replaces it with one that
puts a replicator in one cell, a line per row:

```text
Description: Train; Amount: 12.5
Description: Lunch; Amount: 8
```

Other nested values become JSON. Every exporter in
`statamic.forms.exporters` that uses Statamic's own CSV class gets this one,
with its own settings kept, such as a semicolon delimiter. An exporter with a
class of your own, including a subclass of Statamic's, stays as it is.

### Email

Statamic's default form email prints rows as JSON. For a table, render the
addon's partial in your own email template:

```antlers
{{ fields }}
    <b>{{ display }}:</b>
    {{ if fieldtype === 'form_replicator' }}
        {{ partial:statamic-forms-replicator::email/rows }}
    {{ else }}
        {{ value | sanitize }}
    {{ /if }}
{{ /fields }}
```

## Limitations

- Rows can't hold uploads: Statamic only accepts uploads at the top of a form.
- Live (precognitive) validation doesn't cover the fields inside rows; they are
  validated when the form is submitted.
- Show and hide conditions on the fields inside a row aren't supported.
- Multi-page Forms Pro forms aren't supported yet.

## Testing

```bash
composer test
composer analyse
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Credits

- [Jan Henk Hazelaar](https://github.com/jhhazelaar)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
