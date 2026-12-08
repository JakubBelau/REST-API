<?php

namespace App\Http\Requests;

use App\Models\Room;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', 'exists:rooms,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'title' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Business rules that depend on the room's office timezone: the reservation
     * must start in the future and both ends must fall inside the 08:00-18:00
     * working window of the office the room belongs to.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $room = Room::with('office')->find($this->integer('room_id'));

                if ($room === null) {
                    return;
                }

                $timezone = $room->office->timezone;
                $start = CarbonImmutable::parse($this->string('starts_at')->toString());
                $end = CarbonImmutable::parse($this->string('ends_at')->toString());

                if ($start->lessThanOrEqualTo(CarbonImmutable::now())) {
                    $validator->errors()->add('starts_at', 'The reservation must start in the future.');
                }

                if (! $this->withinWorkingHours($start, $timezone)) {
                    $validator->errors()->add(
                        'starts_at',
                        sprintf('The reservation must start within office hours (%s-%s, %s).', WorkingHours::openLabel(), WorkingHours::closeLabel(), $timezone)
                    );
                }

                if (! $this->withinWorkingHours($end, $timezone)) {
                    $validator->errors()->add(
                        'ends_at',
                        sprintf('The reservation must end within office hours (%s-%s, %s).', WorkingHours::openLabel(), WorkingHours::closeLabel(), $timezone)
                    );
                }
            },
        ];
    }

    private function withinWorkingHours(CarbonImmutable $moment, string $timezone): bool
    {
        $local = $moment->setTimezone($timezone);
        $minutes = ($local->hour * 60) + $local->minute;

        return $minutes >= WorkingHours::openMinutes() && $minutes <= WorkingHours::closeMinutes();
    }
}
