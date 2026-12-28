<?php

namespace App\Modules\MfsFloats\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M65.01 The cash drawer of the counter: which cash account it is, and below what he wants to be told. One for a business, made by Drawer::of(). Added by hand (batch 39). */
class MfsDrawer extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mfs_drawers';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['low_paisa' => 'integer', 'told_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'mfs_drawer';
    }

    public function auditLabel(): string
    {
        return (string) $this->account?->name_bn;
    }
}
