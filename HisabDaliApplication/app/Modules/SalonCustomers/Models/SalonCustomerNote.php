<?php

namespace App\Modules\SalonCustomers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.06 A short note about a customer (hair colour number, a cut they like), with the day and who wrote it. Written only by Customers. Added by hand (batch 26). */
class SalonCustomerNote extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['colour', 'style', 'product', 'other'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d'];
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
