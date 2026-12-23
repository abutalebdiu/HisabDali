<?php

namespace App\Modules\CityBus\Models;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Parties\Models\Party;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M40.03 The sheet of one bus on one day in one shift. Its sums are SheetMath's; written only by App\Modules\CityBus\Support\Sheets. Added by hand (batch 26). */
class BusSheet extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const CLOSED = 'closed';

    public const STOOD = 'stood';

    /** Short or over: on the account of the conductor, let off, or income. */
    public const CONDUCTOR = 'conductor';

    public const LET_OFF = 'let_off';

    public const INCOME = 'income';

    protected $table = 'bus_sheets';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected $attributes = ['shift' => 'full', 'state' => self::DRAFT, 'short_to' => self::CONDUCTOR, 'over_to' => self::INCOME];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'rounds_typed' => 'integer', 'handed_paisa' => 'integer', 'diff_paisa' => 'integer', 'closed_at' => 'datetime'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScope('business');
    }

    public function conductor(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'conductor_id')->withoutGlobalScope('business');
    }

    public function helper(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'helper_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(BusRound::class)->withoutGlobalScope('business')->orderBy('position');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(BusTicket::class)->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(BusCost::class)->withoutGlobalScope('business');
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    /** Who answers for the cash: the conductor, or the driver when there is none. */
    public function cashParty(): ?string
    {
        $id = $this->conductor_id ?? $this->driver?->party_id;

        return $id === null ? null : (string) $id;
    }

    public function auditType(): string
    {
        return 'bus_sheet';
    }

    public function auditLabel(): string
    {
        return ($this->asset === null ? '' : Vehicles::label($this->asset).' · ').Display::date($this->day);
    }
}
