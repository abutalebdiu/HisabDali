<?php

namespace App\Modules\FlatCharges\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\Flats\Models\Flat;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * M50.02 Money taken from a flat in one go. Its sums are those of its
 * vouchers that still stand. Written by Support\Taking only. Added by hand
 * (batch 31).
 */
class FlatReceipt extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'flat_receipts';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'fined_until' => 'date:Y-m-d', 'fine_asked_paisa' => 'integer'];
    }

    public function flat(): BelongsTo
    {
        return $this->belongsTo(Flat::class, 'asset_id', 'asset_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function vouchers(): BelongsToMany
    {
        return $this->belongsToMany(Voucher::class, 'flat_receipt_vouchers', 'receipt_id', 'voucher_id')->withoutGlobalScope('business')->orderBy('vouchers.number');
    }

    /** Something of it still stands. */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->selectRaw('1')->from('flat_receipt_vouchers as rv')->join('vouchers as v', 'v.id', '=', 'rv.voucher_id')->whereColumn('rv.receipt_id', 'flat_receipts.id')->where('v.status', Voucher::POSTED));
    }

    /** Its fine is settled: it stands, and the voucher with the charge and the fine (the one on no fund) was not taken back by itself. */
    public function scopeFineSettled(Builder $query): Builder
    {
        return $query->standing()->whereNotExists(fn ($q) => $q->selectRaw('1')->from('flat_receipt_vouchers as rv')->join('vouchers as v', 'v.id', '=', 'rv.voucher_id')->whereColumn('rv.receipt_id', 'flat_receipts.id')->whereNull('v.fund_id')->where('v.status', '!=', Voucher::POSTED));
    }

    public function stands(): bool
    {
        return $this->vouchers->contains(fn (Voucher $v) => $v->isPosted());
    }

    /** What was paid for what: rows of the vouchers that stand (of all when none does). @return Collection<int, object{kind: string, words: ?string, paisa: int, fund_id: ?string}> */
    public function parts(): Collection
    {
        $vouchers = $this->stands() ? $this->vouchers->filter(fn (Voucher $v) => $v->isPosted()) : $this->vouchers;

        return $vouchers->flatMap(fn (Voucher $v) => $v->lines->where('side', 'credit')->map(fn ($l) => (object) [
            'kind' => array_search((string) $l->account?->code, Charges::ACCOUNTS, true) ?: 'charge', 'words' => $l->description, 'paisa' => (int) $l->amount_paisa, 'fund_id' => $v->fund_id === null ? null : (string) $v->fund_id,
        ]))->sortBy(fn (object $p) => array_search($p->kind, array_keys(Charges::ACCOUNTS), true))->values()->toBase();
    }

    public function paisa(): int
    {
        return (int) $this->parts()->sum('paisa');
    }

    /** The number people see: of its first voucher. */
    public function number(): string
    {
        return (string) $this->vouchers->first()?->number;
    }

    public function auditType(): string
    {
        return 'flat_receipt';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
