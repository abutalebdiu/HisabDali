<?php

namespace App\Modules\Commission\Models;

use App\Models\Business;
use App\Modules\Commission\Support\CommissionSettings;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\ServiceProviders\Models\Provider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M18.05 One seller's account with HisabDali: the balance and how it stands
 * against the limit. Written only by SellerLedger and SellerStanding, always
 * with the row locked. Added by hand (batch 14).
 */
class SellerAccount extends Model
{
    use HasUuids;

    protected $table = 'seller_accounts';

    protected $guarded = ['*'];

    protected $attributes = ['balance_paisa' => 0];

    protected function casts(): array
    {
        return [
            'balance_paisa' => 'integer', 'due_limit_paisa' => 'integer', 'extra_until' => 'date:Y-m-d',
            'warned_at' => 'datetime', 'over_since' => 'datetime', 'stopped_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(SellerProfile::class, 'business_id', 'business_id');
    }

    /** M81.09 (batch 23): a provider of services owes in the same ledger. */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'business_id', 'business_id');
    }

    /** By the business's name, or the number of the seller or of the provider. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like]))
            ->orWhereHas('profile', fn (Builder $p) => $p->whereRaw('lower(application_no) like ?', [$like]))
            ->orWhereHas('provider', fn (Builder $p) => $p->whereRaw('lower(number) like ?', [$like])));
    }

    /** The limit that counts for this seller, paisa; 0 = none. */
    public function limit(): int
    {
        return $this->due_limit_paisa ?? CommissionSettings::limitPaisa();
    }

    public function isStopped(): bool
    {
        return $this->stopped_at !== null;
    }

    public function auditType(): string
    {
        return 'seller_account';
    }

    public function auditLabel(): string
    {
        return (string) $this->business?->name;
    }
}
