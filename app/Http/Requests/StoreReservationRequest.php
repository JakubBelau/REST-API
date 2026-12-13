<?php

namespace App\Http\Requests;

use App\Models\Room;
use App\Support\WorkingHours;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest
{
    private const TIMESTAMP_PATTERN = '/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9](?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])?\z/';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $roomId = $this->input('room_id');
        if (is_string($roomId) && preg_match('/\A[1-9][0-9]*\z/', $roomId)) {
            $id = filter_var($roomId, FILTER_VALIDATE_INT);
            if ($id !== false) {
                $this->merge(['room_id' => $id]);
            }
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['bail', 'required', 'integer:strict', 'min:1', 'exists:rooms,id'],
            'starts_at' => ['bail', 'required', 'string', 'regex:'.self::TIMESTAMP_PATTERN, 'date'],
            'ends_at' => ['bail', 'required', 'string', 'regex:'.self::TIMESTAMP_PATTERN, 'date', 'after:starts_at'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'title' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Business rules that depend on the room's office timezone: the reservation
     * must start in the future and both boundaries must fall within office hours.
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

                foreach (['starts_at' => $start, 'ends_at' => $end] as $field => $time) {
                    $utcYear = $time->utc()->year;
                    if ($utcYear < 1000 || $utcYear > 9999) {
                        $validator->errors()->add($field, 'The timestamp must be within years 1000–9999 in UTC.');
                    }
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($start->lessThanOrEqualTo(CarbonImmutable::now())) {
                    $validator->errors()->add('starts_at', 'The reservation must start in the future.');
                }

                if (! WorkingHours::contains($start, $timezone)) {
                    $validator->errors()->add(
                        'starts_at',
                        sprintf('The reservation must start within office hours (%s-%s, %s).', WorkingHours::openLabel(), WorkingHours::closeLabel(), $timezone)
                    );
                }

                if (! WorkingHours::contains($end, $timezone)) {
                    $validator->errors()->add(
                        'ends_at',
                        sprintf('The reservation must end within office hours (%s-%s, %s).', WorkingHours::openLabel(), WorkingHours::closeLabel(), $timezone)
                    );
                }

                if (WorkingHours::isClosedOvernight($start, $end, $timezone)) {
                    $validator->errors()->add('ends_at', 'The reservation must include some time within office hours.');
                }
            },
        ];
    }
}
