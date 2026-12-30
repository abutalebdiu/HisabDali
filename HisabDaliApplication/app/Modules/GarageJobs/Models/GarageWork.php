<?php

namespace App\Modules\GarageJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * M84.02 Usual work of a garage: labour to pick from on a job card. Written by
 * App\Modules\GarageJobs\Support\Works. Started from "php artisan hisab:crud
 * garage_works", then changed by hand (batch 47).
 */
class GarageWork extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'garage_works';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['price_paisa' => 'integer', 'kinds' => 'array', 'active' => 'boolean'];
    }

    /** For this kind of vehicle; without a list for all of them. */
    public function fits(?string $kind): bool
    {
        return $kind === null || ($this->kinds ?? []) === [] || in_array($kind, (array) $this->kinds, true);
    }

    /** "মোটরসাইকেল, সিএনজি", or "সব গাড়ি". */
    public function kindsText(): string
    {
        $kinds = array_intersect(GarageVehicle::KINDS, (array) $this->kinds);

        return $kinds === [] ? (string) __('garage_jobs.works.all_kinds') : implode(', ', array_map(fn ($k) => (string) __('garage_vehicles.options.kind.'.$k), $kinds));
    }

    /** Audit log subject type. */
    public function auditType(): string
    {
        return 'garage_work';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
