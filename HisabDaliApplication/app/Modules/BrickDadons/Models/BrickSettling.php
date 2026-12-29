<?php

namespace App\Modules\BrickDadons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * M72.03 One settling with a sardar or one of the staff: the figures of the
 * paper both sign and which vouchers were written. Whether those stand is
 * read from them. Written by App\Modules\BrickDadons\Support\Settling only.
 * Added by hand (batch 42).
 */
class BrickSettling extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['contract' => 'boolean', 'day' => 'date:Y-m-d', 'figures' => 'array', 'papers' => 'array', 'words' => 'encrypted', 'undone_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** The season, by its operation. */
    public function season(): BelongsTo
    {
        return $this->belongsTo(BrickSeason::class, 'operation_id', 'operation_id')->withoutGlobalScope('business');
    }

    /** @return list<string> voucher ids, in the order they were written */
    public function voucherIds(): array
    {
        return array_values(array_map(fn (array $p) => (string) $p['voucher'], (array) $this->papers));
    }

    /** @return Collection<int, Voucher> */
    public function vouchers(): Collection
    {
        $all = Voucher::query()->withoutGlobalScope('business')->whereIn('id', $this->voucherIds())->get()->keyBy('id');

        return Collection::make($this->voucherIds())->map(fn (string $id) => $all->get($id))->filter()->values();
    }

    public function figure(string $key): int
    {
        return (int) ($this->figures[$key] ?? 0);
    }

    /** Nobody is named in the change log (BrickDadon). */
    public function auditLabel(): string
    {
        return $this->day->format('d-m-Y');
    }
}
