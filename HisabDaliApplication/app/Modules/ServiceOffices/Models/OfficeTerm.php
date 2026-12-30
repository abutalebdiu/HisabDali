<?php

namespace App\Modules\ServiceOffices\Models;

use App\Models\Business;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.16 One provider lets one office pay once a month: offered by the provider with a limit and a day, on when the office says yes. Written only by Support\OfficeMonthly. Added by hand (batch 48). */
class OfficeTerm extends Model
{
    use HasUuids;

    public const OFFERED = 'offered';

    public const ON = 'on';

    public const OFF = 'off';

    protected $table = 'service_office_terms';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['limit_paisa' => 'integer', 'pay_day' => 'integer', 'agreed_at' => 'datetime'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ServiceOffice::class, 'service_office_id');
    }

    /** The name buyers know: that of the provider's page, not of the business behind it. */
    public function providerName(): string
    {
        return (string) (Provider::query()->where('business_id', $this->business_id)->value('name') ?? $this->business?->name);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
