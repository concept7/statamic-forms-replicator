<?php

namespace Concept7\StatamicFormsReplicator\Exporters;

use Concept7\StatamicFormsReplicator\Fieldtypes\FormReplicator;
use Illuminate\Support\Collection;
use League\Csv\EscapeFormula;
use League\Csv\Writer;
use SplTempFileObject;
use Statamic\Fields\Field;
use Statamic\Forms\Exporters\Exporter;
use Statamic\Support\Arr;

use function Statamic\trans as __;

/**
 * Core's CSV export, except that a replicator field becomes one cell with a
 * line per row ("Description: Train; Amount: 12.5") and other nested values
 * become JSON instead of failing.
 */
class CsvExporter extends Exporter
{
    protected static string $title = 'CSV';

    public function export(): string
    {
        $writer = Writer::from(new SplTempFileObject);
        $writer->setDelimiter(Arr::get($this->config, 'delimiter', config('statamic.forms.csv_delimiter', ',')));
        $writer->addFormatter(new EscapeFormula("'"));

        $headerKey = Arr::get($this->config, 'headers', config('statamic.forms.csv_headers', 'handle'));
        $columns = $this->columns();
        $fields = $this->form->blueprint()->fields()->all();

        $writer->insertOne($columns
            ->map(fn (string $handle): string => match (true) {
                $headerKey !== 'display' => $handle,
                $handle === 'date' => __('Date'),
                default => $fields->get($handle)?->display() ?? $handle,
            })
            ->all());

        $writer->insertAll($this->submissions()
            ->map(function (mixed $submission) use ($columns, $fields): array {
                $values = $submission->toArray();
                $values['date'] = (string) $values['date'];

                return $columns
                    ->map(fn (string $handle): mixed => $this->cell(data_get($values, $handle), $fields->get($handle)))
                    ->all();
            })
            ->all());

        return $writer->toString();
    }

    public function supportsColumnSelection(): bool
    {
        return true;
    }

    public function extension(): string
    {
        return 'csv';
    }

    private function cell(mixed $value, ?Field $field): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $fieldtype = $field?->fieldtype();

        if ($fieldtype instanceof FormReplicator) {
            /** @var Collection<string, Field> $children */
            $children = $fieldtype->fields()->all();

            return collect($value)
                ->filter(fn (mixed $row): bool => is_array($row))
                ->map(fn (array $row): string => $children
                    ->filter(fn (Field $child, string $handle): bool => filled(data_get($row, $handle)))
                    ->map(fn (Field $child, string $handle): string => $child->display().': '.$this->cell($row[$handle], $child))
                    ->implode('; '))
                ->implode("\n");
        }

        if (array_is_list($value) && collect($value)->every(fn (mixed $item): bool => is_scalar($item) || $item === null)) {
            return implode(', ', $value);
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
