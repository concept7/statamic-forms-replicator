<?php

use Concept7\StatamicFormsReplicator\Fieldtypes\FormReplicator;
use Concept7\StatamicFormsReplicator\FormFieldtypes\Replicator;
use Facades\Statamic\Fields\FieldtypeRepository;
use Facades\Statamic\Forms\Fields\FormFieldtypeRepository;
use Illuminate\Support\Facades\Log;
use Statamic\Facades\Fieldset;
use Statamic\Facades\Form;
use Statamic\Facades\User;
use Statamic\Statamic;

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

it('hands Statamic\'s own Replicator from an old blueprint on untouched', function () {
    $form = Form::make('legacy')
        ->title('Legacy')
        ->formFields([
            'fields' => [
                ['handle' => 'items', 'field' => [
                    'type' => 'replicator',
                    'display' => 'Items',
                    'sets' => ['main' => ['sets' => ['line' => ['fields' => [
                        ['handle' => 'text', 'field' => ['type' => 'text']],
                    ]]]]],
                ]],
            ],
        ]);
    $form->save();

    $field = $form->blueprint()->field('items');

    expect($field->type())->toBe('replicator')
        ->and($field->get('sets'))->toHaveKey('main')
        ->and($field->setValue([['type' => 'line', 'text' => 'hello']])->process()->value())->toHaveCount(1);
});

it('resolves row fields linked from a fieldset or imported', function () {
    Fieldset::setDirectory(__DIR__.'/../__fixtures__/fieldsets');
    Log::spy();

    $field = expensesForm(['fields' => [
        ['handle' => 'description', 'field' => 'common.note'],
        ['import' => 'common', 'prefix' => 'extra_'],
    ]])->blueprint()->field('expenses');

    expect(collect($field->get('fields'))->mapWithKeys(fn (array $child): array => [$child['handle'] => $child['field']['type']])->all())
        ->toBe([
            'description' => 'text',
            'extra_note' => 'text',
        ]);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message): bool => str_contains($message, '[extra_photo]') && str_contains($message, '[assets]'));
});

it('leaves out a dropdown that takes more than one choice', function () {
    Log::spy();

    $field = expensesForm(['fields' => [
        ['handle' => 'description', 'field' => ['type' => 'short_answer']],
        ['handle' => 'categories', 'field' => ['type' => 'dropdown', 'multiple' => true, 'options' => [['key' => 'travel', 'value' => 'Travel']]]],
    ]])->blueprint()->field('expenses');

    expect(collect($field->get('fields'))->pluck('handle')->all())->toBe(['description']);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message): bool => str_contains($message, '[categories]') && str_contains($message, 'multiple'));
});

it('treats a row field without a type as a short answer', function () {
    $field = expensesForm(['fields' => [
        ['handle' => 'description', 'field' => ['display' => 'Description']],
    ]])->blueprint()->field('expenses');

    expect(collect($field->get('fields'))->mapWithKeys(fn (array $child): array => [$child['handle'] => $child['field']['type']])->all())
        ->toBe(['description' => 'text']);
});

it('leaves the strings Statamic translates itself to Statamic', function () {
    $coreTranslations = json_decode(file_get_contents(dirname((new ReflectionClass(Statamic::class))->getFileName(), 2).'/lang/nl.json'), true);
    $translations = json_decode(file_get_contents(__DIR__.'/../../lang/nl.json'), true);

    expect(array_intersect_key($translations, $coreTranslations))->toBe([]);
});

/**
 * The form builder previews each field with its own Control Panel component.
 * Without rows, the replicator showed only its add button; it now shows the
 * rows a visitor starts with, each a card holding the row's fields.
 *
 * @return array{config: array<string, mixed>, value: list<array<string, mixed>>}
 */
function builderPreview(string $handle): array
{
    test()->actingAs(User::make()->id('editor')->email('editor@example.com')->makeSuper());

    $formFields = test()->get(cp_route('forms.builder.edit', 'declaration'))
        ->assertOk()
        ->inertiaProps('initialFormFields');

    return collect(data_get($formFields, 'pages.*.sections.*.fields'))
        ->flatten(1)
        ->firstWhere('handle', $handle)['preview'];
}

it('shows the form builder the row as a card of fields', function () {
    expensesForm();

    $preview = builderPreview('expenses');

    expect($preview['config']['component'])->toBe('grid')
        ->and($preview['config']['mode'])->toBe('stacked')
        ->and($preview['value'])->toHaveCount(1)
        ->and($preview['value'][0])->toHaveKeys(['_id', 'description', 'amount', 'category', 'spent_on']);
});

it('shows the form builder as many cards as the minimum rows', function () {
    expensesForm(['min_rows' => 3]);

    expect(builderPreview('expenses')['value'])->toHaveCount(3);
});

it('gives each card in the form builder the meta of its fields', function () {
    expensesForm(['min_rows' => 2]);

    $preview = builderPreview('expenses');

    expect(array_keys($preview['meta']['existing']))->toBe(collect($preview['value'])->pluck('_id')->all())
        ->and($preview['meta']['existing'][$preview['value'][0]['_id']])->toHaveKeys(['description', 'amount', 'category', 'spent_on']);
});

it('keeps the table and adds no rows outside the form builder', function () {
    $field = expensesForm()->blueprint()->field('expenses');

    expect($field->get('mode'))->toBeNull()
        ->and($field->get('min_rows'))->toBeNull()
        ->and($field->fieldtype()->preProcess(null))->toBe([]);
});
