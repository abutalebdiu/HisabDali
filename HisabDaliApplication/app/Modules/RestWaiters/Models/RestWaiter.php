<?php

namespace App\Modules\RestWaiters\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M82.02 A waiter: a name on the orders, and the user it belongs to where
 * there is one. No mobile, no wage (people with wages are in M79). Generated
 * by "php artisan hisab:crud rest_waiters", then changed by hand (batch 46):
 * written by App\Modules\RestWaiters\Support\Waiters only.
 */
class RestWaiter extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'rest_waiters';

    protected $guarded = ['*'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('rest_waiters.is_active', true);
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
