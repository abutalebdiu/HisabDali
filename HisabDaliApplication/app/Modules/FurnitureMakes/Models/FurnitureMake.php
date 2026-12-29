<?php

namespace App\Modules\FurnitureMakes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M71.02, M71.04 One entry of the workshop: a sawing, furniture made for the
 * showroom, or goods used on a customer's order. What went in and what came
 * out are the lines of its voucher. Written only by Support\Makes. Added by
 * hand (batch 42).
 */
class FurnitureMake extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SAW = 'saw';

    public const SHOW = 'show';

    public const USE = 'use';

    public const KINDS = [self::SAW, self::SHOW, self::USE];

    public const DONE = 'done';

    public const UNDONE = 'undone';

    protected $table = 'furniture_makes';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }

    public function auditType(): string
    {
        return 'furniture_make';
    }

    public function auditLabel(): string
    {
        return (string) ($this->voucher?->number ?? $this->kind);
    }
}
