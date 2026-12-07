<?php

namespace Concept7\StatamicFormsReplicator\FormFieldtypes;

use Illuminate\Support\Facades\Log;
use Statamic\Facades\Blink;
use Statamic\Forms\Fields\FormField;
use Statamic\Forms\Fields\FormFieldtype;
use Statamic\Support\Arr;

use function Statamic\trans as __;

/**
 * The form builder's side of the field: lets editors pick the fields of a row
 * and stores them in Forms 2 format. The rows themselves are handled by the
 * FormReplicator fieldtype this maps to.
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
                'display' => __('Add Row Label'),
                'instructions' => __('The text on the button that adds a row.'),
                'type' => 'text',
                'placeholder' => __('Add row'),
                'width' => 33,
            ],
        ];
    }

    public function toFieldArray(): array
    {
        return [
            'type' => 'form_replicator',
            'fields' => $this->children(),
            ...Arr::except($this->config(), ['type', 'fields']),
        ];
    }

    public function view(): string
    {
        $language = config('statamic.templates.language', 'antlers');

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
     * The row fields in the legacy format the FormReplicator fieldtype reads.
     * Inline children are converted the same way a group converts its own;
     * anything a row can't render is left out with a warning.
     *
     * @return list<array<string, mixed>>
     */
    private function children(): array
    {
        return collect($this->config('fields', []))
            ->filter(fn (mixed $child): bool => $this->isSupportedChild($child))
            ->map(fn (array $child): array => [
                ...$child,
                'field' => Arr::removeNullValues((new FormField($child['handle'], $child['field']))->toFieldArray()),
            ])
            ->values()
            ->all();
    }

    private function isSupportedChild(mixed $child): bool
    {
        $isInline = is_array($child) && isset($child['handle']) && is_array($child['field'] ?? null);
        $type = $isInline ? ($child['field']['type'] ?? null) : null;

        if ($isInline && in_array($type, self::SUPPORTED_CHILD_TYPES, true)) {
            return true;
        }

        $replicator = $this->field()?->handle();
        $handle = is_array($child) ? ($child['handle'] ?? $child['import'] ?? '?') : '?';

        Blink::once("form-replicator-unsupported-child-{$replicator}.{$handle}", function () use ($replicator, $handle, $type): bool {
            Log::warning("Form replicator field [{$replicator}] contains a field [{$handle}] of type [".($type ?? 'reference')."] that rows can't render, so it won't be rendered or submitted.");

            return true;
        });

        return false;
    }
}
