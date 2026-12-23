<?php

namespace App\Modules\ConMaterials\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\ConProjects\Models\ConProject;
use App\Modules\Stock\Models\StockLocation;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** M45.04 One paper of materials: sent to a site, brought back, moved to another site, used, counted. Written only by Support\Materials. Added by hand (batch 28). */
class ConMaterialPaper extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SEND = 'send';

    public const BACK = 'back';

    public const MOVE = 'move';

    public const USE = 'use';

    public const COUNT = 'count';

    /** Goods travel: these have a slip to print. */
    public const CARRIED = [self::SEND, self::BACK, self::MOVE];

    public const KINDS = [self::SEND, self::BACK, self::MOVE, self::USE, self::COUNT];

    public const DONE = 'done';

    public const UNDONE = 'undone';

    protected $table = 'con_material_papers';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'day' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ConMaterialLine::class, 'paper_id')->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'project_id')->withoutGlobalScope('business');
    }

    public function toProject(): BelongsTo
    {
        return $this->belongsTo(ConProject::class, 'to_project_id')->withoutGlobalScope('business');
    }

    public function fromStore(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'from_store_id')->withoutGlobalScope('business');
    }

    public function toStore(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'to_store_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** The paper that brought these goods, when they counted as used at once. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withoutGlobalScope('business');
    }

    /** The use written together with this paper. */
    public function usedAtOnce(): HasOne
    {
        return $this->hasOne(self::class, 'parent_id')->withoutGlobalScope('business');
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

    public function isCarried(): bool
    {
        return in_array($this->kind, self::CARRIED, true);
    }

    /** "মালের চালান ১২". */
    public function number(?string $locale = null): string
    {
        return (string) __('con_materials.number.'.($this->isCarried() ? 'slip' : $this->kind), ['n' => ($locale ?? app()->getLocale()) === 'bn' ? Display::number($this->no) : (string) $this->no], $locale);
    }

    public function auditType(): string
    {
        return 'con_material_paper';
    }

    public function auditLabel(): string
    {
        return $this->number('bn');
    }
}
