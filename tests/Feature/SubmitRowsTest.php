<?php

use Illuminate\Testing\TestResponse;
use Statamic\Facades\Form;

/**
 * @param  array<string, mixed>  $data
 */
function submitDeclaration(array $data): TestResponse
{
    return test()->post(Form::find('declaration')->actionUrl(), ['name' => 'Jan', ...$data]);
}

function storedExpenses(): mixed
{
    return Form::find('declaration')->submissions()->first()?->get('expenses');
}

it('stores the filled rows with only the row fields', function () {
    expensesForm();

    submitDeclaration(['expenses' => [
        ['description' => 'Train', 'amount' => '12.50', 'category' => 'travel', 'spent_on' => '2026-12-01', 'is_admin' => '1', '_id' => 'abc'],
        ['description' => '', 'amount' => '', 'category' => ''],
        ['description' => 'Lunch', 'amount' => '8'],
    ]])->assertSessionHasNoErrors();

    expect(storedExpenses())->toBe([
        ['description' => 'Train', 'amount' => 12.5, 'category' => 'travel', 'spent_on' => '2026-12-01'],
        ['description' => 'Lunch', 'amount' => 8.0],
    ]);
});

it('stores nothing when every row is blank', function () {
    expensesForm();

    submitDeclaration(['expenses' => [['description' => '', 'amount' => '']]])->assertSessionHasNoErrors();

    expect(storedExpenses())->toBeNull();
});

it('validates the row fields under the row the visitor filled in', function () {
    expensesForm();

    submitDeclaration(['expenses' => [
        ['description' => '', 'amount' => ''],
        ['description' => '', 'amount' => 'ten'],
    ]])->assertSessionHasErrors(['expenses.1.description', 'expenses.1.amount'], errorBag: 'form.declaration')
        ->assertSessionDoesntHaveErrors(['expenses.0.description'], errorBag: 'form.declaration');

    expect(Form::find('declaration')->submissions())->toBeEmpty();
});

it('names the row field in its error message', function () {
    expensesForm();

    submitDeclaration(['expenses' => [['amount' => '5']]]);

    expect(session('errors')->getBag('form.declaration')->first('expenses.0.description'))->toContain('Description');
});

it('requires a row when the replicator is required', function () {
    expensesForm(['validate' => ['required']]);

    submitDeclaration(['expenses' => [['description' => '', 'amount' => '']]])
        ->assertSessionHasErrors(['expenses'], errorBag: 'form.declaration');
});

it('counts only filled rows towards the minimum', function () {
    expensesForm(['min_rows' => 2]);

    submitDeclaration(['expenses' => [
        ['description' => 'Train'],
        ['description' => ''],
    ]])->assertSessionHasErrors(['expenses'], errorBag: 'form.declaration');
});

it('refuses more rows than the maximum', function () {
    expensesForm(['max_rows' => 1]);

    submitDeclaration(['expenses' => [
        ['description' => 'Train'],
        ['description' => 'Lunch'],
    ]])->assertSessionHasErrors(['expenses'], errorBag: 'form.declaration');
});

it('rejects a value that is not a list of rows', function () {
    expensesForm();

    submitDeclaration(['expenses' => 'Train'])
        ->assertSessionHasErrors(['expenses'], errorBag: 'form.declaration');

    submitDeclaration(['expenses' => ['Train', ['description' => 'Lunch']]])->assertSessionHasNoErrors();

    expect(storedExpenses())->toBe([['description' => 'Lunch']]);
});

it('drops a list posted for a row field', function () {
    expensesForm();

    submitDeclaration(['expenses' => [['description' => ['Train', 'Lunch'], 'amount' => '5']]])
        ->assertSessionHasErrors(['expenses.0.description'], errorBag: 'form.declaration');

    submitDeclaration(['expenses' => [['description' => 'Train', 'amount' => ['5'], 'category' => ['travel', 'food']]]])
        ->assertSessionHasNoErrors();

    expect(storedExpenses())->toBe([['description' => 'Train']]);
});
