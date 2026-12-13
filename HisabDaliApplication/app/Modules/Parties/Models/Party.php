<?php

namespace App\Modules\Parties\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M10.01 Party: a customer, supplier, worker, landlord, lender or borrower
 * of one business (SRS R1 Part 4a). One person can have several roles (M10.04).
 *
 * BN-09: until the ledger exists the balance is the earlier balance kept
 * on this row. Positive = পাবো (the party owes the business), negative =
 * দেবো (the business owes the party), as BR-M07.01-05 signs a balance.
 */
class Party extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    /** The six R1 roles (M10.04), in list order. */
    public const ROLES = ['customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower'];

    /** Roles that follow a module: worker with labour (M07) or HR (M79), landlord with farm and land (M05). */
    public const ROLE_MODULES = ['worker' => ['M07', 'M79'], 'landlord' => ['M05']];

    protected $fillable = ['name', 'mobile', 'village', 'address', 'notes', 'trade_name'];

    protected $attributes = [
        'status' => self::ACTIVE,
        'opening_amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'opening_amount' => 'decimal:2',
            'opening_date' => 'date',
            'archived_at' => 'datetime',
        ];
    }

    public function roles(): HasMany
    {
        return $this->hasMany(PartyRole::class);
    }

    /** @return list<string> */
    public function roleKeys(): array
    {
        return $this->roles->pluck('role_key')->sortBy(fn ($k) => array_search($k, self::ROLES, true))->values()->all();
    }

    /** Roles this business can give: always customer, supplier, lender, borrower; the others with their module (M10.04). */
    public static function offeredRoles(Business $business): array
    {
        $on = $business->enabledModules();

        return array_values(array_filter(self::ROLES, function ($role) use ($on) {
            return ! isset(self::ROLE_MODULES[$role]) || array_intersect(self::ROLE_MODULES[$role], $on) !== [];
        }));
    }

    /** Net balance in taka: positive পাবো, negative দেবো (BN-09: the earlier balance only, for now). */
    public function balance(): float
    {
        $amount = (float) $this->opening_amount;

        return $this->opening_side === 'pay' ? -$amount : $amount;
    }

    public function isArchived(): bool
    {
        return $this->status === self::ARCHIVED;
    }

    /** Last four digits of the mobile, for search and a short display. */
    public function mobileLast4(): ?string
    {
        return $this->mobile ? substr($this->mobile, -4) : null;
    }

    /** Search by name, or by the last digits of the mobile (FR-M10.01 list). */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $digits = strtr($term, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        return $query->where(function (Builder $q) use ($term, $digits) {
            $q->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower($term).'%']);
            if (preg_match('/^\d{3,11}$/', $digits)) {
                $q->orWhere('mobile', 'like', '%'.$digits);
            }
        });
    }
}
