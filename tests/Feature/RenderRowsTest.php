<?php

use Dom\Element;
use Dom\HTMLDocument;
use Dom\ParentNode;
use Statamic\Facades\Form;

/**
 * @return array{rows: list<array<string, mixed>>, blankRow: array<string, string>}
 */
function alpineData(HTMLDocument $document): array
{
    return json_decode($document->querySelector('[data-form-replicator="expenses"]')->getAttribute('x-data'), true);
}

/**
 * @return list<string>
 */
function attributeValues(ParentNode $document, string $selector, string $attribute): array
{
    return collect($document->querySelectorAll($selector))
        ->map(fn (Element $element): ?string => $element->getAttribute($attribute))
        ->all();
}

it('renders rows that Alpine adds and removes', function () {
    expensesForm(['max_rows' => 5, 'add_row' => 'Add expense']);
    serveDeclarationForm('js="alpine"');

    $document = html($this->get('/declaration')->assertOk()->getContent());
    $row = $document->querySelector('[data-form-replicator="expenses"] [data-template]');

    expect($row->getAttribute('x-for'))->toBe('(row, index) in rows')
        ->and($row->getAttribute(':key'))->toBe('row._id')
        ->and(attributeValues($row, '[x-model]', ':name'))->toBe([
            "'expenses[' + index + '][description]'",
            "'expenses[' + index + '][amount]'",
            "'expenses[' + index + '][category]'",
            "'expenses[' + index + '][spent_on]'",
        ])
        ->and(attributeValues($row, '[x-model]', 'x-model'))->toBe(['row.description', 'row.amount', 'row.category', 'row.spent_on'])
        ->and(attributeValues($row, 'input[x-model]', 'type'))->toBe(['text', 'number', 'date'])
        ->and($row->querySelector('[x-model="row.amount"]')->getAttribute('step'))->toBe('0.01')
        ->and($row->querySelector('button')->getAttribute('x-show'))->toBe('rows.length > 1')
        ->and($row->querySelector('button')->getAttribute(':aria-label'))->toBe('"Remove row " + (index + 1)')
        ->and($row->querySelector('[name="receipt"], [x-model="row.receipt"]'))->toBeNull();

    $addButton = $document->querySelector('[data-form-replicator="expenses"] > button');

    expect($addButton->textContent)->toContain('Add expense')
        ->and($addButton->getAttribute('x-show'))->toBe('rows.length < 5')
        ->and($addButton->getAttribute('x-on:click'))->toContain('rows.push(');

    expect(alpineData($document)['rows'])->toHaveCount(1)
        ->and(alpineData($document)['blankRow'])->toBe(['description' => '', 'amount' => '', 'category' => '', 'spent_on' => '']);
});

it('starts with the minimum number of rows', function () {
    expensesForm(['min_rows' => 3]);
    serveDeclarationForm('js="alpine"');

    $document = html($this->get('/declaration')->getContent());

    expect(alpineData($document)['rows'])->toHaveCount(3)
        ->and($document->querySelector('[data-template]')->querySelector('button')->getAttribute('x-show'))->toBe('rows.length > 3');
});

it('offers only the visible dropdown options', function () {
    expensesForm();
    serveDeclarationForm('js="alpine"');

    $select = html($this->get('/declaration')->getContent())->querySelector('[data-template]')->querySelector('select');

    expect(attributeValues($select, 'option', 'value'))->toBe(['', 'travel', 'food']);
});

it('keeps the submitted rows and their errors after a failed submission', function () {
    expensesForm();
    serveDeclarationForm('js="alpine"');

    $response = $this->from('/declaration')->followingRedirects()->post(Form::find('declaration')->actionUrl(), [
        'expenses' => [
            ['description' => 'Train', 'amount' => '12.50'],
            ['description' => '', 'amount' => 'ten'],
        ],
    ]);

    $rows = alpineData(html($response->getContent()))['rows'];

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['description' => 'Train', 'amount' => '12.50', '_errors' => []])
        ->and($rows[1]['amount'])->toBe('ten')
        ->and(array_keys($rows[1]['_errors']))->toBe(['description', 'amount']);
});

it('renders plain inputs without a JS driver', function () {
    expensesForm(['min_rows' => 2]);
    serveDeclarationForm();

    $document = html($this->get('/declaration')->getContent());

    expect($document->querySelector('[data-form-replicator="expenses"] [data-template]'))->toBeNull()
        ->and($document->querySelector('[data-form-replicator="expenses"] button'))->toBeNull()
        ->and(attributeValues($document, '[data-form-replicator="expenses"] [name]', 'name'))->toBe([
            'expenses[0][description]',
            'expenses[0][amount]',
            'expenses[0][category]',
            'expenses[0][spent_on]',
            'expenses[1][description]',
            'expenses[1][amount]',
            'expenses[1][category]',
            'expenses[1][spent_on]',
        ])
        ->and(attributeValues($document, '[data-form-replicator="expenses"] legend', 'textContent'))->toHaveCount(2);
});

it('fills in the submitted rows and their errors without a JS driver', function () {
    expensesForm();
    serveDeclarationForm();

    $response = $this->from('/declaration')->followingRedirects()->post(Form::find('declaration')->actionUrl(), [
        'expenses' => [
            ['description' => '<b>Train</b>', 'amount' => '12.50', 'category' => 'food'],
            ['description' => '', 'amount' => 'ten'],
        ],
    ]);

    $document = html($response->getContent());

    expect($document->querySelector('[name="expenses[0][description]"]')->getAttribute('value'))->toBe('<b>Train</b>')
        ->and($document->querySelector('[name="expenses[0][category]"] option[selected]')->getAttribute('value'))->toBe('food')
        ->and($document->querySelector('[name="expenses[0][description]"]')->hasAttribute('aria-invalid'))->toBeFalse()
        ->and($document->querySelector('[name="expenses[1][amount]"]')->getAttribute('value'))->toBe('ten')
        ->and($document->querySelector('[name="expenses[1][amount]"]')->getAttribute('aria-invalid'))->toBe('true')
        ->and($document->querySelectorAll('[data-form-replicator="expenses"] p'))->toHaveCount(2);
});

it('renders the Blade view when the site templates in Blade', function () {
    config(['statamic.templates.language' => 'blade']);
    expensesForm();
    serveDeclarationForm('js="alpine"');

    $document = html($this->get('/declaration')->getContent());
    $row = $document->querySelector('[data-template]');

    expect(attributeValues($row, '[x-model]', ':name'))->toContain("'expenses[' + index + '][description]'")
        ->and(alpineData($document)['rows'])->toHaveCount(1);
});

it('renders inside the form:fields tag', function () {
    expensesForm();
    serveDeclarationForm('js="alpine"', '{{ form:fields }}<div class="field">{{ field }}</div>{{ /form:fields }}');

    expect(html($this->get('/declaration')->assertOk()->getContent())->querySelector('[data-form-replicator="expenses"] [data-template]'))->not->toBeNull();
});
