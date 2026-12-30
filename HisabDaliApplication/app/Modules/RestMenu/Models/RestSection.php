<?php

namespace App\Modules\RestMenu\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M82.01 One part of the menu in the house's own words (ভাত, তরকারি, পানীয়). Written only by Support\MenuBook. Added by hand (batch 46). */
class RestSection extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'rest_sections';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['kitchen' => 'boolean', 'sort' => 'integer'];
    }

    public function dishes(): HasMany
    {
        return $this->hasMany(RestDish::class, 'section_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'rest_section';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
