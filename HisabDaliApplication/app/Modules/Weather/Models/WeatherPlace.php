<?php

namespace App\Modules\Weather\Models;

use App\Models\District;
use App\Models\Upazila;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M28.01 A place the forecast is asked for once, however many farms are there. Written only by Places and Fetching. Added by hand (batch 25). */
class WeatherPlace extends Model
{
    use HasUuids;

    protected $table = 'weather_places';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'alerts' => 'array', 'needed_at' => 'datetime', 'wanted_at' => 'datetime', 'tried_at' => 'datetime', 'fetched_at' => 'datetime'];
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function upazila(): BelongsTo
    {
        return $this->belongsTo(Upazila::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(WeatherDay::class);
    }

    /** "সাভার, ঢাকা" or "ঢাকা জেলা". */
    public function label(): string
    {
        return $this->upazila !== null
            ? $this->upazila->label().', '.$this->district?->label()
            : (string) __('weather.district_place', ['name' => (string) $this->district?->label()]);
    }
}
