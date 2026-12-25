<?php

namespace App\Concerns;

use App\Models\RestaurantSettings;
use App\Services\OpeningSchedule;
use App\Services\TableAvailability;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;

/**
 * The date, party size and free times of a reservation form, for guests and for staff.
 */
trait ChoosesTableTime
{
    use NormalizesInput;

    public string $date = '';

    public string $party_size = '2';

    public string $time = '';

    public string $name = '';

    public string $phone = '';

    public string $note = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['date', 'party_size'], true)) {
            $this->time = '';
            $this->resetErrorBag();
        }
    }

    /**
     * Get the chosen day at midnight in the restaurant's timezone.
     */
    private function day(): ?CarbonImmutable
    {
        $now = app(OpeningSchedule::class)->now();

        return CarbonImmutable::hasFormat($this->date, 'Y-m-d')
            ? CarbonImmutable::createFromFormat('!Y-m-d', $this->date, $now->timezone)
            : null;
    }

    /**
     * @return array<int, CarbonImmutable>
     */
    #[Computed]
    public function times(): array
    {
        $day = $this->day();
        $party = (int) $this->party_size;

        return $day === null || $party < 1 || $party > 1000 ? [] : app(TableAvailability::class)->times($day, $party);
    }

    /**
     * @return array<string, mixed>
     */
    private function reservationRules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'party_size' => ['required', 'integer', 'between:1,1000'],
            'time' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:'.RestaurantSettings::PHONE_PATTERN],
            'note' => ['nullable', 'string', 'max:250'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function reservationMessages(): array
    {
        return [
            'date.required' => 'Choose a date.',
            'party_size.*' => 'Enter how many people are coming.',
            'time.required' => 'Choose a time.',
            'name.required' => 'Enter a name.',
            'phone.required' => 'Enter a phone number.',
            'phone.regex' => 'Enter a phone number such as 0300 0000000.',
        ];
    }
}
