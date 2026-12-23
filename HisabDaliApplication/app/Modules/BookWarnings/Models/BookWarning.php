<?php

namespace App\Modules\BookWarnings\Models;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M36.06 One thing in the books somebody should look at. Written only by BookWarnings\Support\Warnings. Added by hand (batch 24). */
class BookWarning extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FRESH = 'new';

    public const SEEN = 'seen';

    /** Somebody looked: it is right as it stands. */
    public const OK = 'ok';

    /** Somebody looked: it was wrong and is being put right. */
    public const WRONG = 'wrong';

    /** The kinds of each topic, in the order of the settings page. */
    public const KINDS = [
        'expense' => ['expense_high', 'expense_twice', 'expense_late'],
        'deposit' => ['deposit_short', 'vehicle_low'],
        'stock' => ['stock_below', 'stock_count', 'stock_loss', 'under_cost', 'stock_value'],
        'cash' => ['cash_count', 'cash_below'],
    ];

    /** True as long as it is so; the others are about one entry and stay until it is reversed. */
    public const LASTING = ['deposit_short', 'vehicle_low', 'stock_below', 'stock_loss', 'under_cost', 'stock_value', 'cash_below'];

    /** What "tell me no more" is about: a column of the row, or all of the kind. */
    public const SUBJECTS = [
        'expense_high' => 'account_id', 'expense_twice' => 'account_id', 'expense_late' => 'account_id',
        'deposit_short' => 'party_id', 'vehicle_low' => 'asset_id',
        'stock_below' => 'item_id', 'stock_count' => 'item_id', 'stock_loss' => 'item_id', 'under_cost' => 'item_id', 'stock_value' => null,
        'cash_count' => 'account_id', 'cash_below' => 'account_id',
    ];

    protected $table = 'book_warnings';

    protected $guarded = ['*'];

    /** The driver of party_id, for the way to the driver's page; set by WarningText::load, not a column. */
    public ?string $driverId = null;

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'amount_paisa' => 'integer', 'facts' => JsonObject::class, 'settled_at' => 'datetime', 'found_at' => 'datetime', 'gone_at' => 'datetime'];
    }

    public static function topicOf(string $kind): string
    {
        foreach (self::KINDS as $topic => $kinds) {
            if (in_array($kind, $kinds, true)) {
                return $topic;
            }
        }

        throw new \InvalidArgumentException('Unknown kind of warning: '.$kind);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function otherVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'other_voucher_id')->withoutGlobalScope('business');
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    /** Still so, and nobody said it is right; "being put right" stays here until it is. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('book_warnings.gone_at')->where('book_warnings.state', '!=', self::OK)->whereNot(fn (Builder $q) => self::undone($q));
    }

    /** Said to be right, or no longer so. */
    public function scopeDone(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('book_warnings.gone_at')->orWhere('book_warnings.state', self::OK)->orWhere(fn (Builder $u) => self::undone($u)));
    }

    /** The entry it is about was reversed; nobody waits for the night to see it gone. */
    public static function undone(Builder $query): Builder
    {
        $v = fn (string $column) => fn ($q) => $q->selectRaw('1')->from('vouchers')->whereColumn('vouchers.id', 'book_warnings.'.$column)->where('vouchers.status', Voucher::REVERSED);

        return $query->whereNotIn('book_warnings.kind', self::LASTING)->where(fn (Builder $q) => $q
            ->whereExists($v('voucher_id'))->orWhereExists($v('other_voucher_id'))
            ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('stock_entries')->whereColumn('stock_entries.id', 'book_warnings.stock_entry_id')->where('stock_entries.status', 'reversed'))
            ->orWhereExists(fn ($c) => $c->selectRaw('1')->from('cash_counts')->whereColumn('cash_counts.id', 'book_warnings.cash_count_id')->where('cash_counts.status', 'reversed')));
    }

    public function lasts(): bool
    {
        return in_array($this->kind, self::LASTING, true);
    }

    /** One of the figures it was found with. */
    public function fact(string $key, mixed $else = null): mixed
    {
        return ((array) $this->facts)[$key] ?? $else;
    }

    /** What "tell me no more" would be about; null for all of the kind. */
    public function subjectId(): ?string
    {
        $column = self::SUBJECTS[$this->kind] ?? null;

        return $column === null || $this->{$column} === null ? null : (string) $this->{$column};
    }
}
