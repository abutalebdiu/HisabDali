<?php

namespace App\Modules\Parties\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M10.01 Party: a customer, supplier, worker, landlord, lender, borrower,
 * driver or guarantor of one business (SRS R1 Part 4a). One person can have
 * several roles (M10.04); a role can be closed and opened again
 * (party_roles.archived_at): roles() are the open ones, allRoles() all.
 * M10.06 adds the credit limit (credit_limit_paisa, credit_days), M10.05 the
 * SMS choices (sms_statement, sms_opt_out).
 *
 * BN-09: until the ledger exists the balance is the earlier balance kept
 * on this row. Positive = পাবো (the party owes the business), negative =
 * দেবো (the business owes the party), as BR-M07.01-05 signs a balance.
 */
class Party extends Model
{
    use \App\Modules\Sync\Support\HasSyncVersion;

    use BelongsToBusiness;
    use HasUuids;

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    /**
     * The role catalogue (M10.04, BR-M10.04-01 and module plan v4.3), in list
     * order. config('hisabdali.parties.roles') may narrow it (PartiesSettings).
     */
    public const ROLES = ['customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower', 'driver', 'guarantor', 'member', 'donor', 'tenant', 'guardian'];

    /** Roles that follow a module: worker with labour (M07), HR (M79) or a salon (M42), landlord with farm and land (M05). */
    public const ROLE_MODULES = ['worker' => ['M07', 'M79', 'M42', 'M43', 'M45', 'M47', 'M62'], 'member' => ['M48', 'M49', 'M50', 'M51', 'M54'], 'donor' => ['M48', 'M51', 'M73'], 'tenant' => ['M55'], 'guardian' => ['M73', 'M74', 'M75'], 'landlord' => ['M05']];

    protected $fillable = ['name', 'mobile', 'village', 'address', 'notes', 'trade_name'];

    protected $attributes = [
        'status' => self::ACTIVE,
        'opening_amount' => 0,
        'sms_statement' => true,
        'sms_opt_out' => false,
    ];

    /** Batch 50 (M10.05): an account sent to a number that is no longer his, or of somebody archived, is not shown any more; nor when he comes back. */
    protected static function booted(): void
    {
        static::updated(function (self $party) {
            if ($party->wasChanged('mobile') || $party->wasChanged('status') || ($party->wasChanged('sms_opt_out') && $party->sms_opt_out)) {
                \App\Modules\Parties\Support\StatementLinks::stop($party);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'opening_amount' => 'decimal:2',
            'opening_date' => 'date',
            'archived_at' => 'datetime',
            'credit_limit_paisa' => 'integer',
            'credit_days' => 'integer',
            'sms_statement' => 'boolean',
            'sms_opt_out' => 'boolean',
            'flags' => 'array',
            'version' => 'integer',
        ];
    }

    /**
     * The open roles (party_roles.archived_at NULL). Pickers and the role
     * filter use these, so a closed role hides the party there
     * (FR-M10.04-05). Adding a role that was closed opens it again
     * (PartyRole::creating).
     */
    public function roles(): HasMany
    {
        return $this->hasMany(PartyRole::class)->whereNull('archived_at');
    }

    /** Every role row, closed ones too (shown grey on the party page). */
    public function allRoles(): HasMany
    {
        return $this->hasMany(PartyRole::class);
    }

    /** Open role keys in catalogue order. @return list<string> */
    public function roleKeys(): array
    {
        return $this->roles->pluck('role_key')->sortBy(fn ($k) => array_search($k, self::ROLES, true))->values()->all();
    }

    /** Closed role keys in catalogue order. @return list<string> */
    public function closedRoleKeys(): array
    {
        return $this->allRoles->whereNotNull('archived_at')->pluck('role_key')
            ->sortBy(fn ($k) => array_search($k, self::ROLES, true))->values()->all();
    }

    /** The catalogue as configured (PartiesSettings roles), in list order. @return list<string> */
    public static function catalogue(): array
    {
        $configured = \App\Modules\Parties\Support\PartiesSettings::roles();

        return array_values(array_filter(self::ROLES, fn ($r) => in_array($r, $configured, true)));
    }

    /**
     * Roles this business can give now (FR-M10.04-02): customer, supplier,
     * lender, borrower, driver and guarantor always; worker and landlord
     * with their module; none of the hidden ones.
     */
    public static function offeredRoles(Business $business): array
    {
        $on = $business->enabledModules();
        $modules = (array) \App\Modules\Parties\Support\PartiesSettings::get('role_modules');
        $hidden = (array) \App\Modules\Parties\Support\PartiesSettings::get('hidden_roles');

        return array_values(array_filter(self::catalogue(), function ($role) use ($on, $modules, $hidden) {
            return ! in_array($role, $hidden, true)
                && (! isset($modules[$role]) || array_intersect((array) $modules[$role], $on) !== []);
        }));
    }

    /** Roles that tell something private of a person (belongs to a mosque or an association, gives to it): only for whoever may see that list (M48.01, M49.01). role => [module => permission] */
    public const PRIVATE_ROLES = ['member' => ['M48' => 'community.mosque.member.view', 'M49' => 'community.association.member.view', 'M50' => 'community.building.flat.view', 'M51' => 'community.club.member.view', 'M54' => 'home.mess.member.view'], 'donor' => ['M48' => 'community.mosque.donor.view', 'M51' => 'community.club.donor.view', 'M73' => 'education.school.gift.view'], 'tenant' => ['M55' => 'home.rent.tenant.view'], 'guardian' => ['M73' => 'education.school.student.view', 'M74' => 'education.coaching.student.view', 'M75' => 'education.tutor.student.view']];

    /**
     * Private roles the person who is signed in, or who holds these keys, may
     * not see. Only the permission of a module that is on in the business
     * counts: the one of an association opens nothing in a mosque.
     *
     * @param  list<string>|null  $keys
     * @return list<string>
     */
    public static function hiddenRoles(?array $keys = null, ?Business $business = null): array
    {
        $business ??= \App\Support\Access\CurrentBusiness::get();
        $on = $business === null ? [] : array_flip(\App\Support\Fields\CustomFields::modulesOn($business));

        return array_keys(array_filter(self::PRIVATE_ROLES, function (array $any) use ($keys, $on) {
            $any = array_intersect_key($any, $on) ?: $any;

            return $keys === null ? array_filter($any, fn (string $key) => \App\Support\Access\Access::allows($key)) === [] : array_intersect($any, $keys) === [];
        }));
    }

    /** Leaves out the giver without a name (M48.01), and whoever is here only for a role the reader may not see. */
    public function scopeShown(Builder $query, ?array $keys = null, ?Business $business = null): Builder
    {
        $hidden = self::hiddenRoles($keys, $business);

        return $query->whereNotIn('parties.id', fn ($q) => $q->select('party_id')->from('community_people')->where('nameless', true))
            ->when($hidden !== [], fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereDoesntHave('allRoles')->orWhereHas('allRoles', fn ($r) => $r->whereNotIn('role_key', $hidden))));
    }

    /** For the lists to pick from of every form (batch 30): active and to be shown to the reader, and the one a record has already ($keep: from the record, never from the address). @param string|array<int, string|null>|null $keep */
    public function scopePickable(Builder $query, string|array|null $keep = null): Builder
    {
        $keep = array_values(array_filter((array) $keep));

        return $query->where(fn (Builder $w) => $w->where(fn (Builder $q) => $q->shown()->where('parties.status', self::ACTIVE))->when($keep !== [], fn (Builder $q) => $q->orWhereIn('parties.id', $keep)));
    }

    /** The credit limit in paisa, or null for no limit (M10.06). */
    public function creditLimit(): ?int
    {
        return $this->credit_limit_paisa === null ? null : (int) $this->credit_limit_paisa;
    }

    /** May an SMS of any kind go to this party (§7.1)? */
    public function canGetSms(): bool
    {
        return $this->mobile !== null && $this->mobile !== '' && ! $this->sms_opt_out && $this->status === self::ACTIVE;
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

    /**
     * " · …৫৬৭৮", what a list to choose from shows of the number (batch 51):
     * a page never holds the whole numbers of everybody. Empty without a mobile.
     */
    public function mobileHint(): string
    {
        return $this->mobile ? ' · …'.\App\Support\Display::digits((string) $this->mobileLast4()) : '';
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
