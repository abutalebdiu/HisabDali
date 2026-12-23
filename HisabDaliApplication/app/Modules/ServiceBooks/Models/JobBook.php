<?php

namespace App\Modules\ServiceBooks\Models;

use App\Models\Operation;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.11 One booking in the books of one provider: its job card and what was written. It has no business scope: ask for the business. Written only by App\Modules\ServiceBooks\Support. Added by hand (batch 23). */
class JobBook extends Model
{
    use HasUuids;

    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::ACTIVE, self::COMPLETED, self::CANCELLED];

    protected $table = 'service_job_books';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['without_stock' => 'boolean', 'today' => 'boolean'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business')->withTrashed();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(BookEntry::class, 'service_job_book_id')->orderBy('created_at')->orderBy('id');
    }
}
