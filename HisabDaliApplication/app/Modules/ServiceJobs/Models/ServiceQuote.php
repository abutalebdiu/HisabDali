<?php

namespace App\Modules\ServiceJobs\Models;

use App\Modules\ServiceBookings\Models\ServiceBooking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.07 What the provider asks for the work after looking at it, or for more work later. Approved ones make up the bill. Written only by App\Modules\ServiceJobs\Support\Quotes. Added by hand (batch 23). */
class ServiceQuote extends Model
{
    use HasUuids;

    protected $table = 'service_quotes';

    protected $guarded = ['*'];

    public const SENT = 'sent';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    public const TAKEN_BACK = 'taken_back';

    public const LAPSED = 'lapsed';

    protected function casts(): array
    {
        return ['no' => 'integer', 'labour_paisa' => 'integer', 'parts_paisa' => 'integer', 'total_paisa' => 'integer', 'sent_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(ServiceBooking::class, 'service_booking_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ServiceQuoteLine::class, 'service_quote_id')->orderBy('position');
    }
}
