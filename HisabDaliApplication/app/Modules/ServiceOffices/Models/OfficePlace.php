<?php

namespace App\Modules\ServiceOffices\Models;

use App\Models\User;
use App\Modules\ServiceBookings\Support\BookingWords;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.16 A place of an office, "গুলশান শাখা", kept as Addresses keeps those of a person. In the shape of "php artisan hisab:crud service_office_places", which knows only the panel and the admin area. Written only by Support\Offices. Added by hand (batch 48). */
class OfficePlace extends Model
{
    use HasUuids;

    protected $table = 'service_office_places';

    protected $guarded = ['*'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ServiceOffice::class, 'service_office_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_user_id');
    }

    /** "সাভার, ঢাকা" */
    public function areaLabel(): string
    {
        return BookingWords::place((string) $this->district, (string) $this->upazila);
    }

    public function auditLabel(): string
    {
        return (string) $this->label;
    }
}
