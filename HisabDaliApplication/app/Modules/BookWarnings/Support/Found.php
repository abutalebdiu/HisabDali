<?php

namespace App\Modules\BookWarnings\Support;

use App\Modules\BookWarnings\Models\BookWarning;

/** M36.06 What a finder saw, before it is a row: the kind, its own key, the day, the sum, what it points to and the figures. Added by hand (batch 24). */
final readonly class Found
{
    /**
     * @param  array<string, ?string>  $refs  columns of book_warnings: account_id, party_id, asset_id, item_id, stock_location_id, voucher_id, other_voucher_id, stock_entry_id, cash_count_id
     * @param  array<string, mixed>  $facts  figures only, never a name
     */
    public function __construct(public string $kind, public string $key, public string $day, public int $amount, public array $refs, public array $facts) {}

    public function subjectId(): ?string
    {
        $column = BookWarning::SUBJECTS[$this->kind];

        return $column === null ? null : ($this->refs[$column] ?? null);
    }
}
