<?php

namespace App\Modules\Weather\Models;

use Illuminate\Database\Eloquent\Model;

/** M28.01 One weather service: its key (encrypted, never shown again) and how it is doing. Written only by Services. Added by hand (batch 25). */
class WeatherService extends Model
{
    protected $table = 'weather_services';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = ['*'];

    protected $hidden = ['api_key'];

    protected $attributes = ['fails' => 0];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'fails' => 'integer', 'paused_until' => 'datetime', 'last_ok_at' => 'datetime', 'last_error_at' => 'datetime'];
    }

    public function isPaused(): bool
    {
        return $this->paused_until !== null && $this->paused_until->isFuture();
    }

    public function label(): string
    {
        return (string) __('weather_admin.services.'.$this->key.'.name');
    }

    public function auditType(): string
    {
        return 'weather_service';
    }

    public function auditLabel(): string
    {
        return (string) $this->key;
    }
}
