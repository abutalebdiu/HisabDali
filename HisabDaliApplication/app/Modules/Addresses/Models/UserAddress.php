<?php

namespace App\Modules\Addresses\Models;

use App\Models\User;
use App\Modules\Addresses\Support\AddressSettings;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M03.10 One saved address of a person. In the shape of "php artisan hisab:crud
 * addresses", written by hand (batch 13): written only by
 * App\Modules\Addresses\Support\Addresses, which keeps one default.
 */
class UserAddress extends Model
{
    use HasUuids;

    protected $table = 'user_addresses';

    protected $fillable = ['label', 'district', 'upazila', 'address_line'];

    protected $attributes = ['is_default' => false];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Its name in both languages: "বাসা" is "Home", an own name is the same in both. @return array{bn: string, en: string} */
    public function names(): array
    {
        foreach ((array) AddressSettings::get('labels') as $label) {
            if (in_array(mb_strtolower((string) $this->label), [mb_strtolower($label['bn']), mb_strtolower($label['en'])], true)) {
                return ['bn' => $label['bn'], 'en' => $label['en']];
            }
        }

        return ['bn' => (string) $this->label, 'en' => (string) $this->label];
    }

    /** "সাভার, ঢাকা". */
    public function areaLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([Upazilas::label($this->district, $this->upazila), $district ? SampleCatalog::t($district) : null])->filter()->join(', ');
    }

    /** Never the address line itself: the audit log keeps only the name (BR-M03.10-03). */
    public function auditLabel(): string
    {
        return (string) $this->label;
    }
}
