<?php

namespace App\Modules\ServiceOffices\Models;

use App\Models\Business;
use App\Models\User;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.16 An office or institution that books services. Written only by ServiceOffices\Support\Offices and OfficePapers. Added by hand (batch 48). */
class ServiceOffice extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    public const KINDS = ['office', 'school', 'hospital', 'mosque', 'factory', 'apartment', 'other'];

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const CLOSED = 'closed';

    public const PAPER = ['none', 'waiting', 'passed', 'refused'];

    protected $table = 'service_offices';

    protected $guarded = ['*'];

    protected $hidden = ['paper_path'];

    protected $attributes = ['state' => self::ACTIVE, 'paper_state' => 'none'];

    protected function casts(): array
    {
        return ['approval_above_paisa' => 'integer', 'closed_at' => 'datetime', 'paper_sent_at' => 'datetime', 'paper_decided_at' => 'datetime'];
    }

    public function people(): HasMany
    {
        return $this->hasMany(OfficePerson::class, 'service_office_id');
    }

    public function places(): HasMany
    {
        return $this->hasMany(OfficePlace::class, 'service_office_id')->orderBy('label')->orderBy('id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(User::class, 'contact_user_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isActive(): bool
    {
        return $this->state === self::ACTIVE;
    }

    /** An admin looked at its paper. */
    public function isChecked(): bool
    {
        return $this->paper_state === 'passed';
    }

    public function auditType(): string
    {
        return 'service_office';
    }

    public function auditLabel(): string
    {
        return (string) $this->name;
    }
}
