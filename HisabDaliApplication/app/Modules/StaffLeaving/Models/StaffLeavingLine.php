<?php

namespace App\Modules\StaffLeaving\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.11 One sum of a final settlement: worked out (proposed_paisa) and decided (amount_paisa, included). Written only by Settlements. Added by hand (batch 26). */
class StaffLeavingLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** What it is => which way it goes; the order is that of the page. */
    public const KEYS = [
        'wages' => 'earn', 'leave' => 'earn', 'overtime' => 'earn', 'commission' => 'earn', 'bonus' => 'earn', 'notice_pay' => 'earn', 'compensation' => 'earn', 'gratuity' => 'earn', 'fund' => 'earn', 'more' => 'earn',
        'notice_owed' => 'cut', 'thing' => 'cut', 'less' => 'cut', 'advance' => 'advance',
    ];

    /** What a person can add; the others are worked out. */
    public const BY_HAND = ['overtime', 'commission', 'bonus', 'more', 'thing', 'less'];

    protected $table = 'staff_leaving_lines';

    protected $guarded = ['*'];

    protected $attributes = ['how' => '{}', 'amount_paisa' => 0, 'included' => true, 'proposed_in' => true, 'by_hand' => false, 'sort' => 0];

    protected function casts(): array
    {
        return ['proposed_paisa' => 'integer', 'proposed_in' => 'boolean', 'amount_paisa' => 'integer', 'included' => 'boolean', 'by_hand' => 'boolean', 'how' => JsonObject::class, 'sort' => 'integer'];
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    /** Written by a person, not worked out. */
    public function isOwn(): bool
    {
        return str_starts_with((string) $this->slot, 'hand:');
    }

    public function auditType(): string
    {
        return 'staff_leaving_line';
    }
}
