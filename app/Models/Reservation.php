<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    protected $fillable = ['room_id', 'starts_at', 'ends_at', 'email', 'title'];

    /**
     * Always read/write the reservation boundaries as UTC, regardless of the
     * timezone offset the caller provided. This keeps overlap and 24h logic
     * correct even if a reservation is created outside of the service layer.
     *
     * @return Attribute<CarbonImmutable, string>
     */
    protected function startsAt(): Attribute
    {
        return $this->utcMoment();
    }

    /**
     * @return Attribute<CarbonImmutable, string>
     */
    protected function endsAt(): Attribute
    {
        return $this->utcMoment();
    }

    /**
     * @return Attribute<CarbonImmutable, string>
     */
    private function utcMoment(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): CarbonImmutable => CarbonImmutable::parse($value, 'UTC'),
            set: fn (CarbonImmutable|\DateTimeInterface|string $value): string => CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s'),
        );
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
