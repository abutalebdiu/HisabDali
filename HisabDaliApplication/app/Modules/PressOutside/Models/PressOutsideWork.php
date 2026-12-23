<?php

namespace App\Modules\PressOutside\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M46.05 A paper of work given to one supplier; a row for each job. Written only by Support\Outside. Added by hand (batch 29). */
class PressOutsideWork extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Something is still there, all came back, the rest does not come, given by mistake. */
    public const OUT = 'out';

    public const BACK = 'back';

    public const CLOSED = 'closed';

    public const CANCELLED = 'cancelled';

    protected $table = 'press_outside_works';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'day' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'ended_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(PressOutsideRow::class, 'work_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function backs(): HasMany
    {
        return $this->hasMany(PressOutsideBack::class, 'work_id')->withoutGlobalScope('business')->orderBy('day')->orderBy('created_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOut(): bool
    {
        return $this->state === self::OUT;
    }

    public function stands(): bool
    {
        return $this->state !== self::CANCELLED;
    }

    public function isLate(): bool
    {
        return $this->isOut() && $this->due_on !== null && $this->due_on->toDateString() < PressSettings::today();
    }

    public function stateLabel(): string
    {
        return (string) __('press_outside.states.'.$this->state);
    }

    /** "বাইরের কাজ ১২" */
    public function number(?string $locale = null): string
    {
        return (string) __('press_outside.number', ['n' => ($locale ?? app()->getLocale()) === 'bn' ? Display::number($this->no) : (string) $this->no], $locale);
    }

    public function auditType(): string
    {
        return 'press_outside_work';
    }

    public function auditLabel(): string
    {
        return $this->number('bn');
    }
}
