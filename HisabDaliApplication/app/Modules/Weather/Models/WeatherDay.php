<?php

namespace App\Modules\Weather\Models;

use App\Modules\Weather\Support\DayForecast;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M28.01 What was told on one day (told_on) about one day (day) at one place. Written only by Fetching. Added by hand (batch 25). */
class WeatherDay extends Model
{
    use HasUuids;

    protected $table = 'weather_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'told_on' => 'date:Y-m-d', 'temp_min' => 'float', 'temp_max' => 'float', 'rain_mm' => 'float', 'rain_chance' => 'integer', 'wind_kmh' => 'float', 'humidity' => 'integer'];
    }

    public function told(): DayForecast
    {
        return new DayForecast($this->day->toDateString(), $this->temp_min, $this->temp_max, $this->rain_mm, $this->rain_chance, $this->wind_kmh, $this->humidity, (string) $this->code);
    }
}
