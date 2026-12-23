<?php

namespace App\Modules\PressProofs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M46.03 A proof shown to the customer and what he said. Written by Support\Proofs. No picture is kept. Added by hand (batch 29). */
class PressProof extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const WAITING = 'waiting';

    public const AGREED = 'agreed';

    public const CHANGE = 'change';

    public const WITHDRAWN = 'withdrawn';

    public const WAYS = ['paper', 'whatsapp', 'email', 'meeting', 'other'];

    protected $table = 'press_proofs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'shown_on' => 'date:Y-m-d', 'answered_on' => 'date:Y-m-d'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(PressJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "প্রুফ ২" */
    public function label(): string
    {
        return (string) __('press_proofs.number', ['n' => Display::number($this->no)]);
    }

    public function stateLabel(): string
    {
        return (string) __('press_proofs.states.'.$this->state);
    }

    /** Whole days without an answer, today is 0. */
    public function waitedDays(): int
    {
        return $this->state === self::WAITING ? max(0, (int) CarbonImmutable::parse($this->shown_on->toDateString())->diffInDays(CarbonImmutable::parse(PressSettings::today()))) : 0;
    }
}
