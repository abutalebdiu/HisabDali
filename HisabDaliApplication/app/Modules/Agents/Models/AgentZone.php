<?php

namespace App\Modules\Agents\Models;

use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use App\Support\Site\Upazilas;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M19.05 One upazila an agent works in, all of it or only some unions. Added by hand (batch 17). */
class AgentZone extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'agent_zones';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['unions' => 'array'];
    }

    public function label(): string
    {
        return Upazilas::label($this->district, $this->upazila).((array) $this->unions === [] ? '' : ' ('.implode(', ', (array) $this->unions).')');
    }

    public static function districtName(string $key): string
    {
        $district = Locations::district($key);

        return $district === null ? $key : (string) SampleCatalog::t($district);
    }
}
