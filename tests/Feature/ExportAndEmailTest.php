<?php

use Concept7\StatamicFormsReplicator\Exporters\CsvExporter;
use Concept7\StatamicFormsReplicator\ServiceProvider;
use Dom\Element;
use Illuminate\Support\Facades\View;
use Statamic\Contracts\Forms\Submission;
use Statamic\Facades\Form;
use Statamic\Facades\Site;
use Statamic\Forms\Email;

function declarationSubmission(): Submission
{
    $submission = Form::find('declaration')->makeSubmission()->data([
        'name' => 'Jan',
        'expenses' => [
            ['description' => 'Train', 'amount' => 12.5, 'category' => 'travel', 'spent_on' => '2026-12-01'],
            ['description' => 'Lunch, with "team"', 'amount' => 8.0],
        ],
    ]);

    $submission->save();

    return $submission;
}

it('exports the rows as one cell with a line per row', function () {
    expensesForm();
    declarationSubmission();

    $csv = Form::find('declaration')->exporter('csv')->export();
    $rows = array_map(str_getcsv(...), preg_split('/\r?\n(?=(?:[^"]*"[^"]*")*[^"]*$)/', trim($csv)));

    expect(Form::find('declaration')->exporter('csv'))->toBeInstanceOf(CsvExporter::class)
        ->and($rows[0])->toBe(['name', 'expenses', 'date'])
        ->and($rows[1][0])->toBe('Jan')
        ->and($rows[1][1])->toBe("Description: Train; Amount: 12.5; Category: travel; Spent on: 2026-12-01\nDescription: Lunch, with \"team\"; Amount: 8");
});

it('uses the field labels as headers when configured', function () {
    config(['statamic.forms.csv_headers' => 'display']);
    expensesForm();
    declarationSubmission();

    $header = str_getcsv(strtok(Form::find('declaration')->exporter('csv')->export(), "\n"));

    expect($header)->toBe(['Name', 'Expenses', 'Date']);
});

it('leaves an exporter the site configured itself alone', function () {
    config(['statamic.forms.exporters.csv.class' => 'App\\Exporters\\Csv']);

    (new ServiceProvider(app()))->bootAddon();

    expect(config('statamic.forms.exporters.csv.class'))->toBe('App\\Exporters\\Csv');
});

it('renders the rows as a table in a form email', function () {
    View::addLocation(__DIR__.'/../__fixtures__/views');
    expensesForm();

    $html = (new Email(declarationSubmission(), ['html' => 'emails.declaration', 'to' => 'office@example.com'], Site::default()))->render();
    $table = html($html)->querySelector('table');

    expect(collect($table->querySelectorAll('th'))->map(fn (Element $cell): string => trim($cell->textContent))->all())
        ->toBe(['Description', 'Amount', 'Category', 'Spent on'])
        ->and(collect($table->querySelectorAll('tbody tr'))->map(fn (Element $row): array => collect($row->querySelectorAll('td'))->map(fn (Element $cell): string => trim($cell->textContent))->all())->all())
        ->toBe([
            ['Train', '12.5', 'Travel', '2026-12-01'],
            ['Lunch, with "team"', '8', '', ''],
        ]);
});

it('gives the form builder preview and fake submissions two rows', function () {
    $fieldtype = expensesForm()->blueprint()->field('expenses')->fieldtype();

    expect($fieldtype->previewValue())->toHaveCount(2)
        ->and(array_keys($fieldtype->previewValue()[0]))->toBe(['description', 'amount', 'category', 'spent_on'])
        ->and($fieldtype->fakeValue(fake()))->toHaveCount(2);
});

it('swaps every exporter that uses core\'s CSV class and keeps its settings', function () {
    config(['statamic.forms.exporters.csv_semicolon' => [
        'class' => Statamic\Forms\Exporters\CsvExporter::class,
        'delimiter' => ';',
    ]]);

    (new ServiceProvider(app()))->bootAddon();

    expect(config('statamic.forms.exporters.csv.class'))->toBe(CsvExporter::class)
        ->and(config('statamic.forms.exporters.csv_semicolon.class'))->toBe(CsvExporter::class);

    expensesForm();
    declarationSubmission();

    expect(strtok(Form::find('declaration')->exporter('csv_semicolon')->export(), "\n"))->toBe('name;expenses;date');
});

it('prints a list a row holds as JSON in the email', function () {
    View::addLocation(__DIR__.'/../__fixtures__/views');
    expensesForm();

    $submission = Form::find('declaration')->makeSubmission()->data([
        'expenses' => [['description' => ['Train', 'Lunch'], 'amount' => 5.0]],
    ]);

    $html = (new Email($submission, ['html' => 'emails.declaration', 'to' => 'office@example.com'], Site::default()))->render();

    expect(trim(html($html)->querySelector('tbody td')->textContent))->toBe('["Train","Lunch"]');
});
