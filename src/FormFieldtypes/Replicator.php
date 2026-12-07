<?php

namespace Concept7\StatamicFormsReplicator\FormFieldtypes;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Statamic\Facades\Blink;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Forms\Fields\FormField;
use Statamic\Forms\Fields\FormFieldtype;
use Statamic\Support\Arr;

use function Statamic\trans as __;

/**
 * The form builder's side of the field: lets editors pick the fields of a row
 * and stores them in Forms 2 format. The rows themselves are handled by the
 * FormReplicator fieldtype this maps to.
 *
 * Its handle is `replicator`, which is also the type of Statamic's own
 * Replicator. A form whose fields still come from an old blueprint can hold
 * one of those, with `sets` instead of `fields`; it is handed on untouched,
 * as core hands on every legacy field it has no form fieldtype for.
 */
class Replicator extends FormFieldtype
{
    /**
     * Child fieldtypes a row can render: the Forms 2 handles and the legacy
     * fieldtypes they map to, for forms written by hand.
     */
    public const SUPPORTED_CHILD_TYPES = [
        'short_answer',
        'long_answer',
        'email',
        'phone',
        'website',
        'number',
        'currency',
        'dropdown',
        'date_picker',
        'text',
        'textarea',
        'integer',
        'float',
        'select',
        'date',
    ];

    protected static $fieldtype = 'form_replicator';

    protected $description = 'Let visitors add and remove rows of fields.';

    protected $icon = 'fieldtype-replicator';

    protected $categories = ['structure'];

    protected $keywords = ['repeater', 'grid', 'rows'];

    protected function configFieldItems(): array
    {
        return [
            'fields' => [
                'display' => __('Fields'),
                'instructions' => __('The fields in each row.'),
                'type' => 'form_group_fields',
                'full_width_setting' => true,
            ],
            'min_rows' => [
                'display' => __('Minimum Rows'),
                'instructions' => __('The number of rows a visitor has to fill in.'),
                'type' => 'integer',
                'width' => 33,
            ],
            'max_rows' => [
                'display' => __('Maximum Rows'),
                'instructions' => __('The number of rows a visitor can add.'),
                'type' => 'integer',
                'width' => 33,
            ],
            'add_row' => [
                'display' => __('Add button label'),
                'instructions' => __('The text on the button that adds a row.'),
                'type' => 'text',
                'placeholder' => __('Add row'),
                'width' => 33,
            ],
        ];
    }

    /**
     * In the form builder, the field previews as the rows a visitor starts
     * with, the minimum and at least one, each a white card holding the row's
     * fields, as a Group does. Elsewhere, such as a submission in the Control
     * Panel, it keeps Grid's table and only the rows it has.
     */
    public function toFieldArray(): array
    {
        if ($this->isCoreReplicator()) {
            return $this->field?->config() ?? [];
        }

        $field = [
            'type' => 'form_replicator',
            'fields' => $this->children(),
            ...Arr::except($this->config(), ['type', 'fields']),
        ];

        if (! request()->routeIs('statamic.cp.forms.builder.*')) {
            return $field;
        }

        return [
            ...$field,
            'mode' => 'stacked',
            'min_rows' => max((int) $this->config('min_rows'), 1),
        ];
    }

    /**
     * A site's copy of the view goes first: `form_replicator`, or
     * `replicator`, the name 0.1.0 documented. Statamic's own Replicator gets
     * the views core would give it.
     */
    public function view(): string
    {
        $language = config('statamic.templates.language', 'antlers');

        if ($this->isCoreReplicator()) {
            return collect([
                'statamic::forms.fields.replicator',
                "statamic::forms.{$language}.fields.replicator",
            ])->first(fn (string $view): bool => view()->exists($view))
                ?? $this->toField()->fieldtype()->view();
        }

        $views = [
            'statamic::forms.fields.form_replicator',
            "statamic::forms.{$language}.fields.form_replicator",
            'statamic::forms.fields.replicator',
            "statamic::forms.{$language}.fields.replicator",
        ];

        return collect($views)->first(fn (string $view): bool => view()->exists($view))
            ?? "statamic-forms-replicator::forms.{$language}.fields.replicator";
    }

    public function example(): ?array
    {
        return [
            'config' => [
                'display' => __('Expenses'),
                'fields' => [
                    ['handle' => 'description', 'field' => ['type' => 'short_answer', 'display' => __('Description')]],
                    ['handle' => 'amount', 'field' => ['type' => 'currency', 'display' => __('Amount')]],
                ],
            ],
        ];
    }

    /**
     * Statamic's own Replicator, from a form whose fields still come from an
     * old blueprint: it has sets, where this field has row fields.
     */
    private function isCoreReplicator(): bool
    {
        return filled($this->config('sets')) && blank($this->config('fields'));
    }

    /**
     * The row fields in the legacy format the FormReplicator fieldtype reads.
     *
     * @return list<array{handle: string, field: array<string, mixed>}>
     */
    private function children(): array
    {
        return collect($this->config('fields', []))
            ->flatMap(fn (mixed $child): array => $this->legacyChildren($child))
            ->values()
            ->all();
    }

    /**
     * One row field in the legacy format, or several for an imported
     * fieldset. An inline field is converted the way a group converts its
     * own, and one without a type is a short answer, as anywhere in a form. A
     * field linked from a fieldset, or an imported fieldset, is resolved to
     * its fields. A field a row can't render is left out with a warning.
     *
     * @return list<array{handle: string, field: array<string, mixed>}>
     */
    private function legacyChildren(mixed $child): array
    {
        if (! is_array($child)) {
            return [];
        }

        $handle = (string) data_get($child, 'handle');

        if (is_array(data_get($child, 'field'))) {
            $type = (string) data_get($child, 'field.type', 'short_answer');

            if (blank($handle) || ! $this->isSupportedChild($handle, $type, (bool) data_get($child, 'field.multiple'))) {
                return [];
            }

            return [[
                'handle' => $handle,
                'field' => Arr::removeNullValues((new FormField($handle, $child['field']))->toFieldArray()),
            ]];
        }

        /** @var Collection<string, Field> $fields */
        $fields = rescue(fn (): Collection => (new Fields([$child]))->all(), collect(), report: false);

        if ($fields->isEmpty()) {
            $this->warnAboutChild(filled($handle) ? $handle : (string) data_get($child, 'import'), "it can't be found");
        }

        return $fields
            ->filter(fn (Field $field, string $fieldHandle): bool => $this->isSupportedChild($fieldHandle, $field->type(), (bool) $field->get('multiple')))
            ->map(fn (Field $field, string $fieldHandle): array => [
                'handle' => $fieldHandle,
                'field' => $field->config(),
            ])
            ->values()
            ->all();
    }

    /**
     * A dropdown or select with multiple choices is left out too: a row's
     * cell holds one value.
     */
    private function isSupportedChild(string $handle, string $type, bool $isMultiple): bool
    {
        $isMultipleChoice = $isMultiple && in_array($type, ['dropdown', 'select'], true);

        if (in_array($type, self::SUPPORTED_CHILD_TYPES, true) && ! $isMultipleChoice) {
            return true;
        }

        $this->warnAboutChild($handle, "its type [{$type}".($isMultipleChoice ? ', multiple' : '')."] can't be rendered in a row");

        return false;
    }

    private function warnAboutChild(string $handle, string $reason): void
    {
        $replicator = $this->field()?->handle();

        Blink::once("form-replicator-unsupported-child-{$replicator}.{$handle}", function () use ($replicator, $handle, $reason): bool {
            Log::warning("Form replicator field [{$replicator}] leaves out its field [{$handle}]: {$reason}, so it won't be rendered or submitted.");

            return true;
        });
    }
}
