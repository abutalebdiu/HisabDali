<?php

namespace App\Modules\SalonPackages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M42.03 One use of a package on a bill. Written only by Packages. Added by hand (batch 26). */
class SalonPackageUse extends Model
{
    use HasUuids;

    protected $table = 'salon_package_uses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SalonPackage::class, 'package_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(SalonPackageLine::class, 'package_line_id');
    }

    public function billLine(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\SalonBills\Models\SalonBillLine::class, 'salon_bill_line_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
