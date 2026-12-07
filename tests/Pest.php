<?php

use Concept7\StatamicFormsReplicator\Tests\TestCase;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Route;
use Statamic\Contracts\Forms\Form;
use Statamic\Facades\Antlers;
use Statamic\Facades\Form as FormFacade;

uses(TestCase::class)->in(__DIR__);

/**
 * A form with an `expenses` replicator. Its rows hold a required description,
 * an amount, a category and a date, plus an upload that rows can't render.
 *
 * @param  array<string, mixed>  $replicator
 */
function expensesForm(array $replicator = []): Form
{
    $form = FormFacade::make('declaration')
        ->title('Declaration')
        ->formFields([
            'fields' => [
                ['handle' => 'name', 'field' => ['type' => 'short_answer', 'display' => 'Name']],
                ['handle' => 'expenses', 'field' => [
                    'type' => 'replicator',
                    'display' => 'Expenses',
                    'fields' => [
                        ['handle' => 'description', 'field' => ['type' => 'short_answer', 'display' => 'Description', 'validate' => ['required']]],
                        ['handle' => 'amount', 'field' => ['type' => 'currency', 'display' => 'Amount', 'currency' => 'EUR']],
                        ['handle' => 'category', 'field' => ['type' => 'dropdown', 'display' => 'Category', 'options' => [
                            ['key' => 'travel', 'value' => 'Travel'],
                            ['key' => 'food', 'value' => 'Food'],
                            ['key' => 'old', 'value' => 'Old', 'hidden' => true],
                        ]]],
                        ['handle' => 'spent_on', 'field' => ['type' => 'date_picker', 'display' => 'Spent on']],
                        ['handle' => 'receipt', 'field' => ['type' => 'upload', 'display' => 'Receipt']],
                    ],
                    ...$replicator,
                ]],
            ],
        ]);

    $form->save();

    return $form;
}

/**
 * Serves the declaration form at /declaration, rendered with the given form
 * tag parameters, so a failed submission redirects back to it.
 */
function serveDeclarationForm(string $parameters = '', string $fieldsLoop = '{{ fields }}<div class="field">{{ field }}</div>{{ /fields }}'): void
{
    Route::middleware('web')->get('/declaration', fn (): string => (string) Antlers::parse(
        '{{ form:create in="declaration" '.$parameters.' }}'.$fieldsLoop.'{{ /form:create }}',
        [],
        true,
    ));
}

/**
 * Parses rendered HTML. Template elements become divs with a data-template
 * attribute, because the parser keeps a template's content out of reach.
 */
function html(string $html): HTMLDocument
{
    $html = str_replace(['<template', '</template>'], ['<div data-template', '</div>'], $html);

    return HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
}
