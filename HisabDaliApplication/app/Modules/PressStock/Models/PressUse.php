<?php

namespace App\Modules\PressStock\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M46.04 Paper and ink that were used on a job. Written only by Support\PaperUse. Added by hand (batch 29). */
class PressUse extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DONE = 'done';

    public const UNDONE = 'undone';

    protected $table = 'press_uses';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PressUseLine::class, 'use_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(PressJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'store_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function isDone(): bool
    {
        return $this->state === self::DONE;
    }

    /** "কাগজ-কালির এন্ট্রি ১২" */
    public function number(?string $locale = null): string
    {
        return (string) __('press_stock.number', ['n' => ($locale ?? app()->getLocale()) === 'bn' ? Display::number($this->no) : (string) $this->no], $locale);
    }

    public function auditType(): string
    {
        return 'press_use';
    }

    public function auditLabel(): string
    {
        return $this->number('bn');
    }
}
