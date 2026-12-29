<?php

namespace App\Modules\ChamberPatients\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\ChamberPatients\Support\ChamberSettings;
use App\Modules\ChamberSerials\Models\ChamberSerial;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M76.01 A patient of a chamber, or of a diagnostic centre (house, batch 45): a number, and name and mobile encrypted in
 * one column. That he comes at all is health data, so name() and mobile()
 * are only for pages behind patient.view while the gate is open
 * (Support\PatientGate::names()); everywhere else he is plain(). Never a party
 * of M10. Written by Support\Patients only. Added by hand (batch 44).
 */
class ChamberPatient extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'chamber_patients';

    protected $guarded = ['*'];

    protected $hidden = ['data', 'data_enc', 'mobile_hash'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'last_on' => 'date:Y-m-d', 'wiped_at' => 'datetime'];
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ChamberSerial::class, 'patient_id')->withoutGlobalScope('business')->orderByDesc('day')->orderByDesc('number');
    }

    public function name(): ?string
    {
        return $this->words()['name'];
    }

    /** "+8801711000001", or null. */
    public function mobile(): ?string
    {
        return $this->words()['mobile'];
    }

    public function isWiped(): bool
    {
        return $this->wiped_at !== null;
    }

    /** "রোগী নং ১২": never a name. */
    public function plain(?string $locale = null): string
    {
        return (string) __('chamber_patients.patient_no', ['n' => ChamberSettings::num($this->number, $locale)], $locale);
    }

    public function auditType(): string
    {
        return 'chamber_patient';
    }

    public function auditLabel(): string
    {
        return $this->plain('bn');
    }

    /** @return array{name: ?string, mobile: ?string} */
    private function words(): array
    {
        $all = (array) json_decode((string) $this->getAttribute('data'), true);

        return ['name' => $all['name'] ?? null, 'mobile' => $all['mobile'] ?? null];
    }
}
