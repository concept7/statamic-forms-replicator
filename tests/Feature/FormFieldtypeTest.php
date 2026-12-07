<?php

use Concept7\StatamicFormsReplicator\Fieldtypes\FormReplicator;
use Concept7\StatamicFormsReplicator\FormFieldtypes\Replicator;
use Facades\Statamic\Fields\FieldtypeRepository;
use Facades\Statamic\Forms\Fields\FormFieldtypeRepository;
use Illuminate\Support\Facades\Log;

it('registers the replicator in the form builder', function () {
    $formFieldtype = FormFieldtypeRepository::find('replicator');

    expect($formFieldtype)->toBeInstanceOf(Replicator::class)
        ->and($formFieldtype->isSelectable())->toBeTrue()
        ->and($formFieldtype->title())->toBe('Replicator')
        ->and($formFieldtype->categories())->toBe(['structure'])
        ->and($formFieldtype->configFields()->all()->keys()->all())->toContain('fields', 'min_rows', 'max_rows', 'add_row');
});

it('registers the row fieldtype without offering it in blueprints', function () {
    $fieldtype = FieldtypeRepository::find('form_replicator');

    expect($fieldtype)->toBeInstanceOf(FormReplicator::class)
        ->and($fieldtype->selectable())->toBeFalse()
        ->and($fieldtype->component())->toBe('grid');
});

it('converts the row fields to the fields a blueprint understands', function () {
    $field = expensesForm(['min_rows' => 1, 'max_rows' => 5, 'add_row' => 'Add expense'])
        ->blueprint()
        ->field('expenses');

    expect($field->type())->toBe('form_replicator')
        ->and($field->get('min_rows'))->toBe(1)
        ->and($field->get('max_rows'))->toBe(5)
        ->and($field->get('add_row'))->toBe('Add expense')
        ->and(collect($field->get('fields'))->mapWithKeys(fn (array $child): array => [$child['handle'] => $child['field']['type']])->all())
        ->toBe([
            'description' => 'text',
            'amount' => 'float',
            'category' => 'select',
            'spent_on' => 'date',
        ]);
});

it('leaves out row fields it cannot render and logs it once', function () {
    Log::spy();

    $form = expensesForm();
    $form->blueprint()->field('expenses');
    $form->formFields()->field('expenses')->toFieldArray();

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message): bool => str_contains($message, '[receipt]') && str_contains($message, '[upload]'));
});
