<?php

namespace App\Modules\Couriers\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.04 A seller's own account with a courier; the keys are encrypted and never shown again. Written only by SellerAccounts. Added by hand (batch 17). */
class SellerCourier extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'seller_couriers';

    protected $guarded = ['*'];

    protected $hidden = ['credentials', 'notice_key'];

    protected $attributes = ['enabled' => false, 'sandbox' => false, 'auto_finish' => false];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'enabled' => 'boolean', 'sandbox' => 'boolean', 'auto_finish' => 'boolean', 'checked_at' => 'datetime', 'check_ok' => 'boolean'];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function secret(string $field): string
    {
        return (string) (((array) $this->credentials)[$field] ?? '');
    }

    public function auditType(): string
    {
        return 'seller_courier';
    }

    public function auditLabel(): string
    {
        return (string) $this->courier?->name_bn;
    }
}
