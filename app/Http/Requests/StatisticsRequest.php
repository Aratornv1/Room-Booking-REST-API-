<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Time\TimeRange;
use App\Rules\DateTimeWithZone;
use App\Support\DateTimeParser;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\Validator;

final class StatisticsRequest extends QueryApiRequest
{
    private const int MAX_PERIOD_SECONDS = 366 * 86400;

    public function rules(): array
    {
        return [
            'from' => [new DateTimeWithZone()],
            'to' => [new DateTimeWithZone()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $from = $this->time('from');
            $to = $this->time('to');

            if ($from === null || $to === null) {
                return;
            }

            if ($to <= $from) {
                $validator->errors()->add('to', 'Must be after from.');
            } elseif ($to->getTimestamp() - $from->getTimestamp() > self::MAX_PERIOD_SECONDS) {
                $validator->errors()->add('to', 'The period can be at most 366 days.');
            }
        }];
    }

    public function period(): TimeRange
    {
        return new TimeRange(
            $this->time('from') ?? throw self::unvalidated('from'),
            $this->time('to') ?? throw self::unvalidated('to'),
        );
    }

    private function time(string $field): ?DateTimeImmutable
    {
        $value = $this->fieldValues()[$field] ?? null;

        return is_string($value) ? DateTimeParser::parse($value) : null;
    }
}
