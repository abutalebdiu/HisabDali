<?php

namespace App\Modules\ServiceProviders\Models;

use App\Models\User;
use App\Modules\ServiceCatalog\Models\ServiceCategory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.10 What an admin found out about the skill of a provider in one kind of service: by phone, face to face, or by looking at the work. No row = waits. Written only by ProviderChecks. Added by hand (batch 23). */
class ProviderSkill extends Model
{
    use HasUuids;

    /** Offered before the check was needed: open until service_providers.grace_until. */
    public const OLD = 'old';

    public const PASSED = 'passed';

    public const FAILED = 'failed';

    /** Not in the table: nobody looked yet. */
    public const WAITING = 'waiting';

    public const HOW = ['phone', 'met', 'work'];

    protected $table = 'service_provider_skills';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'service_provider_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
