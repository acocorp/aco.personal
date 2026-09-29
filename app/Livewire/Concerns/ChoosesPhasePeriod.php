<?php

namespace App\Livewire\Concerns;

use App\Enums\DurationUnit;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;

/**
 * State of a phase's start and length (pages/programs/period-fields): a start
 * date, then a number of days, weeks or months, or an end date instead. Shared by
 * applying a schedule and renewing a phase.
 */
trait ChoosesPhasePeriod
{
    public string $startsOn = '';

    public int $durationAmount = 8;

    /**
     * days, weeks or months (a DurationUnit), or date: an end date instead.
     */
    public string $durationUnit = 'weeks';

    public string $endsOn = '';

    protected function fillPeriod(CarbonInterface $startsOn, DurationUnit $unit, int $amount): void
    {
        $this->startsOn = $startsOn->toDateString();
        $this->durationUnit = $unit->value;
        $this->durationAmount = $amount;
        $this->endsOn = '';
        unset($this->periodEnd);
    }

    /**
     * Switching how the length is given keeps the period: 4 weeks become 28 days or
     * 1 month, and picking a date starts from the end the duration gave.
     */
    public function updatingDurationUnit(string $value): void
    {
        $start = self::periodDay($this->startsOn);
        $end = $this->endOfPeriod();
        $unit = DurationUnit::tryFrom($value);

        if ($start === null || $end === null) {
            return;
        }

        if ($value === 'date') {
            $this->endsOn = $end->toDateString();
        } elseif ($unit !== null) {
            $this->durationAmount = $unit->amountBetween($start, $end);
        }
    }

    /**
     * Last day of the period, by the duration or the date picked. Null while the
     * dates are incomplete.
     */
    #[Computed]
    public function periodEnd(): ?CarbonInterface
    {
        return $this->endOfPeriod();
    }

    /**
     * @return array{startsOn: string, endsOn: string}
     */
    protected function validatedPeriod(): array
    {
        $start = self::periodDay($this->startsOn);

        $this->validate([
            'startsOn' => ['required', 'date'],
            'durationUnit' => ['required', Rule::in(collect(DurationUnit::cases())->pluck('value')->push('date')->all())],
            'durationAmount' => ['exclude_if:durationUnit,date', 'required', 'integer', 'min:1', 'max:'.(DurationUnit::tryFrom($this->durationUnit)?->max() ?? 1)],
            'endsOn' => array_filter([
                'exclude_unless:durationUnit,date',
                'required',
                'date',
                'after_or_equal:startsOn',
                $start ? 'before_or_equal:'.DurationUnit::Months->endsOn($start, DurationUnit::Months->max())->toDateString() : null,
            ]),
        ], [
            'durationAmount.max' => __('A phase lasts up to a year.'),
            'endsOn.required' => __('Pick the end date.'),
            'endsOn.after_or_equal' => __('The end must be on or after the start.'),
            'endsOn.before_or_equal' => __('A phase lasts up to a year.'),
        ]);

        $end = $this->endOfPeriod();
        abort_if($start === null || $end === null, 422);

        return ['startsOn' => $start->toDateString(), 'endsOn' => $end->toDateString()];
    }

    private function endOfPeriod(): ?CarbonInterface
    {
        if ($this->durationUnit === 'date') {
            return self::periodDay($this->endsOn);
        }

        $start = self::periodDay($this->startsOn);
        $unit = DurationUnit::tryFrom($this->durationUnit);

        return $start && $unit && $this->durationAmount >= 1
            ? $unit->endsOn($start, min($this->durationAmount, $unit->max()))
            : null;
    }

    private static function periodDay(string $value): ?Carbon
    {
        try {
            return $value === '' ? null : Carbon::parse($value)->startOfDay();
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
