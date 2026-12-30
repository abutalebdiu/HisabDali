<?php

namespace App\Modules\Sellers\Models;

use App\Models\Business;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M15.03 The public store page of a seller. One per business; saved by
 * App\Modules\Sellers\Support\SellerStores. Not limited by the business
 * scope, because visitors open it by its address. Added by hand (batch 10).
 */
class SellerStore extends Model
{
    use HasUuids;

    public const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];

    protected $table = 'seller_stores';

    protected $fillable = ['name', 'slug', 'about', 'show_phone', 'phone', 'district', 'upazila', 'union_name', 'address_line', 'open_days', 'opens_at', 'closes_at', 'has_pickup'];

    protected $attributes = ['show_phone' => false, 'has_pickup' => true, 'is_published' => false];

    protected function casts(): array
    {
        return [
            'show_phone' => 'boolean',
            'open_days' => 'array',
            'has_pickup' => 'boolean',
            'is_published' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    /** "সাভার, ঢাকা", with the union before it when the seller picked one. */
    public function areaLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([
            $this->union_name ? Unions::label($this->district, $this->upazila, $this->union_name) : null,
            $this->upazila ? Upazilas::label($this->district, $this->upazila) : null,
            $district ? SampleCatalog::t($district) : null,
        ])->filter()->join(', ');
    }

    public function auditType(): string
    {
        return 'seller_store';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
