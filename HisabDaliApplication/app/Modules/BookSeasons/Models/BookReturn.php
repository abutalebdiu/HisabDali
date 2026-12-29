<?php

namespace App\Modules\BookSeasons\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * M66.04 Books sent back to a publisher in one go: a purchase return for each
 * purchase they came from. Whether it stands is read from those papers. Added
 * by hand (batch 40): written by App\Modules\BookSeasons\Support\PublisherReturns only.
 */
class BookReturn extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['returned_on' => 'date:Y-m-d'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function vouchers(): BelongsToMany
    {
        return $this->belongsToMany(Voucher::class, 'book_return_vouchers', 'return_id', 'voucher_id')->withoutGlobalScope('business')->orderBy('vouchers.created_at')->orderBy('vouchers.number');
    }

    /** stands, part (some of its papers were taken back elsewhere) or undone. */
    public function state(): string
    {
        $standing = $this->vouchers->filter(fn (Voucher $v) => $v->isPosted())->count();

        return match (true) {
            $standing === 0 => 'undone',
            $standing < $this->vouchers->count() => 'part',
            default => 'stands',
        };
    }

    /** What went back by the papers that stand, in paisa. */
    public function value(): int
    {
        return (int) $this->vouchers->filter(fn (Voucher $v) => $v->isPosted())->sum('total_paisa');
    }

    public function auditLabel(): string
    {
        return $this->party?->name.' '.Display::date($this->returned_on);
    }
}
