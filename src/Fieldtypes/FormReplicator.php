<?php

namespace Concept7\StatamicFormsReplicator\Fieldtypes;

use Faker\Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Statamic\Fields\Field;
use Statamic\Fieldtypes\Grid;
use Statamic\Support\Arr;

/**
 * The fieldtype behind a form's replicator field. It validates the rows and
 * shows them in the Control Panel like a Grid, but leaves out blank rows and
 * keys it doesn't know before validating and saving, and hands the front-end
 * view the rows, inputs and Alpine expressions it renders.
 */
class FormReplicator extends Grid
{
    protected $selectable = false;

    protected $component = 'grid';

    /**
     * Each row gets an id from its position, so preload() can give the same
     * rows their meta.
     */
    public function preProcess($data)
    {
        $rows = is_array($data)
            ? array_values(array_filter($data, fn (mixed $row): bool => is_array($row)))
            : [];

        return collect(parent::preProcess($rows))
            ->map(fn (array $row, int $index): array => [
                ...$row,
                '_id' => "row-{$index}",
            ])
            ->all();
    }

    /**
     * The form builder asks for the meta of the field's raw value, while its
     * preview shows the rows preProcess() makes of it. Grid then has no meta
     * for those rows, and a row field that needs it, such as a dropdown,
     * fails to render. Those rows get theirs here.
     */
    public function preload()
    {
        $meta = parent::preload();

        if (filled($meta['existing'])) {
            return $meta;
        }

        return [
            ...$meta,
            'existing' => collect($this->preProcess($this->field->value()))
                ->mapWithKeys(fn (array $row, int $index): array => [
                    $row['_id'] => $this->fields($index)
                        ->addValues($row)
                        ->meta(),
                ])
                ->toArray(),
        ];
    }

    public function preProcessValidatable($value)
    {
        if (! is_array($value)) {
            return $value;
        }

        return parent::preProcessValidatable($this->filledRows($value));
    }

    public function process($data)
    {
        if (! is_array($data)) {
            return null;
        }

        $rows = collect($this->filledRows($data))
            ->values()
            ->map(fn (array $row, int $index): array => Arr::removeNullValues(
                $this->fields($index)
                    ->addValues($row)
                    ->process()
                    ->values()
                    ->all()
            ))
            ->filter()
            ->values()
            ->all();

        return $rows ?: null;
    }

    public function extraRules(): array
    {
        if (! is_array($this->field->value())) {
            return [];
        }

        return parent::extraRules();
    }

    public function extraValidationAttributes(): array
    {
        if (! is_array($this->field->value())) {
            return [];
        }

        return parent::extraValidationAttributes();
    }

    public function hasJsDriverDataBinding(): bool
    {
        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function preProcessTagRenderable($data, $recursiveCallback)
    {
        $minimumRows = max((int) $this->config('min_rows'), 1);
        $maximumRows = (int) $this->config('max_rows');
        $columns = $this->columns();
        $rows = collect($this->rows($data, $columns, $minimumRows));

        return [
            ...$data,
            'fields' => [],
            'columns' => $columns
                ->map(function (array $column) use ($data): array {
                    $alpineId = "'{$data['id']}-' + row._id + '-".strtr($column['key'], '_', '-')."'";
                    $alpineError = "row._errors.{$column['key']}";

                    return [
                        ...$column,
                        'alpine_name' => "'{$data['name']}[' + index + '][{$column['key']}]'",
                        'alpine_id' => $alpineId,
                        'alpine_model' => "row.{$column['key']}",
                        'alpine_error' => $alpineError,
                        'alpine_describedby' => "{$alpineError} ? {$alpineId} + '-error' : "
                            .(filled($column['instructions']) ? "{$alpineId} + '-instructions'" : 'null'),
                    ];
                })
                ->all(),
            'rows' => $rows->all(),
            'add_row' => $this->config('add_row') ?: __('Add row'),
            'alpine_data' => json_encode([
                'rows' => $rows
                    ->map(fn (array $row): array => [
                        '_id' => $row['id'],
                        '_errors' => (object) collect($row['cells'])
                            ->filter(fn (array $cell): bool => filled($cell['error']))
                            ->mapWithKeys(fn (array $cell): array => [$cell['key'] => $cell['error']])
                            ->all(),
                        ...collect($row['cells'])
                            ->mapWithKeys(fn (array $cell): array => [$cell['key'] => $cell['value']])
                            ->all(),
                    ])
                    ->all(),
                'blankRow' => (object) $columns
                    ->mapWithKeys(fn (array $column): array => [$column['key'] => $column['default_value']])
                    ->all(),
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'alpine_add' => 'rows.push(Object.assign({}, blankRow, { _id: Math.random().toString(36).slice(2), _errors: {} }))',
            'alpine_remove' => 'rows.splice(index, 1)',
            'alpine_can_add' => $maximumRows > 0 ? "rows.length < {$maximumRows}" : 'true',
            'alpine_can_remove' => "rows.length > {$minimumRows}",
            'alpine_row_label' => $this->numberedLabelExpression(__('Row :number', ['number' => '__number__'])),
            'alpine_remove_label' => $this->numberedLabelExpression(__('Remove row :number', ['number' => '__number__'])),
        ];
    }

    public function previewValue(): mixed
    {
        $row = $this->fields()
            ->all()
            ->map(fn (Field $field): mixed => $field->fieldtype()->previewValue())
            ->all();

        return [
            $row,
            $row,
        ];
    }

    public function fakeValue(Generator $faker): mixed
    {
        return collect(range(1, 2))
            ->map(fn (): array => $this->fields()
                ->all()
                ->map(fn (Field $field): mixed => $field->fieldtype()->fakeValue($faker))
                ->all())
            ->all();
    }

    /**
     * The submitted rows that have a value in at least one of the row's
     * fields, with only those fields' keys. Row keys are kept, so validation
     * errors point at the row the visitor filled in.
     *
     * Every field a row holds takes one value, so a list posted for one, as
     * in `expenses[0][description][]`, is dropped: a required field then
     * reports itself missing, and nothing downstream gets an array where it
     * expects text.
     *
     * @param  array<int|string, mixed>  $rows
     * @return array<int|string, array<string, mixed>>
     */
    private function filledRows(array $rows): array
    {
        $handles = $this->fields()
            ->all()
            ->keys()
            ->all();

        return collect($rows)
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(fn (array $row): array => array_filter(
                Arr::only($row, $handles),
                fn (mixed $value): bool => ! is_array($value) && ! is_object($value),
            ))
            ->filter(fn (array $row): bool => collect($row)->contains(fn (mixed $value): bool => filled($value)))
            ->all();
    }

    /**
     * What the front-end view needs to render an input for each of the row's
     * fields.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function columns(): Collection
    {
        return $this->fields()
            ->all()
            ->map(function (Field $field, string $handle): array {
                $type = $field->type();

                $hiddenOptions = collect($field->get('options') ?? [])
                    ->filter(fn (mixed $option): bool => is_array($option) && data_get($option, 'hidden', false) === true)
                    ->map(fn (array $option, int|string $key): string => (string) data_get($option, 'key', $key))
                    ->values()
                    ->all();

                $defaultValue = $field->defaultValue();

                $options = $type === 'select'
                    ? collect(data_get($field->fieldtype()->extraRenderableFieldData(), 'options', []))
                        ->map(fn (mixed $label, int|string $value): array => [
                            'value' => (string) $value,
                            'label' => $label ?? (string) $value,
                        ])
                        ->reject(fn (array $option): bool => in_array($option['value'], $hiddenOptions, true))
                        ->values()
                        ->all()
                    : [];

                return [
                    'key' => $handle,
                    'display' => $field->display(),
                    'instructions' => $field->instructions(),
                    'input' => match ($type) {
                        'textarea' => 'textarea',
                        'integer', 'float' => 'number',
                        'select' => 'select',
                        'date' => 'date',
                        default => 'text',
                    },
                    'input_type' => $field->get('input_type') ?? 'text',
                    'placeholder' => $field->get('placeholder'),
                    'character_limit' => $field->get('character_limit'),
                    'min' => $field->get('min'),
                    'max' => $field->get('max'),
                    'step' => $field->get('step') ?? ($type === 'float' ? 'any' : null),
                    'prepend' => $field->get('prepend'),
                    'append' => $field->get('append'),
                    'options' => $options,
                    'required' => $field->isRequired(),
                    'width' => $field->get('width') ?? 100,
                    'default_value' => is_scalar($defaultValue) ? (string) $defaultValue : '',
                ];
            })
            ->values();
    }

    /**
     * The rows to render: the submitted ones after a failed validation, or
     * new ones up to the minimum, which start with each field's default. Each
     * cell carries its input name, id, value and error message.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, array<string, mixed>>  $columns
     * @return list<array<string, mixed>>
     */
    private function rows(array $data, Collection $columns, int $minimumRows): array
    {
        $formHandle = $this->field()->form()?->handle();
        $errors = $formHandle ? session('errors')?->getBag("form.{$formHandle}") : null;
        $errors ??= new MessageBag;

        $submittedRows = collect(is_array(data_get($data, 'value')) ? $data['value'] : [])
            ->filter(fn (mixed $row): bool => is_array($row))
            ->map(fn (array $row, int|string $key): array => [
                'key' => $key,
                'values' => $row,
            ])
            ->values();

        return $submittedRows
            ->pad(max($minimumRows, $submittedRows->count()), [
                'key' => null,
                'values' => [],
            ])
            ->map(fn (array $row, int $position): array => [
                'id' => Str::lower(Str::random(10)),
                'number' => $position + 1,
                'label' => __('Row :number', ['number' => $position + 1]),
                'remove_label' => __('Remove row :number', ['number' => $position + 1]),
                'cells' => $columns
                    ->map(function (array $column) use ($data, $errors, $row, $position): array {
                        $value = $row['key'] === null
                            ? $column['default_value']
                            : data_get($row['values'], $column['key']);
                        $value = is_scalar($value) ? (string) $value : '';

                        return [
                            ...$column,
                            'name' => "{$data['name']}[{$position}][{$column['key']}]",
                            'id' => "{$data['id']}-{$position}-".strtr($column['key'], '_', '-'),
                            'value' => $value,
                            'error' => $row['key'] === null
                                ? ''
                                : $errors->first("{$data['handle']}.{$row['key']}.{$column['key']}"),
                            'options' => collect($column['options'])
                                ->map(fn (array $option): array => [
                                    ...$option,
                                    'selected' => $option['value'] === $value,
                                ])
                                ->all(),
                        ];
                    })
                    ->all(),
            ])
            ->all();
    }

    /**
     * Turns a translated label with a row number placeholder into a
     * JavaScript expression that fills in the row's number.
     */
    private function numberedLabelExpression(string $label): string
    {
        $expression = collect(explode('__number__', $label))
            ->map(fn (string $part): string => blank($part) ? '' : json_encode($part, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))
            ->implode(' + (index + 1) + ');

        return trim($expression, ' +');
    }
}
