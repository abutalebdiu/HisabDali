<?php

namespace App\Modules\Committees\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Committees\Support\Posts;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M48.01 Who holds or held which post in a committee; written by Support\Seats only. Added by hand (batch 29). */
class CommitteePerson extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'committee_people';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['sort' => 'integer', 'from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d'];
    }

    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function name(?string $locale = null): string
    {
        return $this->party?->name ?? (string) __('committees.gone', [], $locale);
    }

    public function postLabel(?string $locale = null): string
    {
        return Posts::label((string) $this->post, $locale);
    }

    public function auditType(): string
    {
        return 'committee_person';
    }

    public function auditLabel(): string
    {
        return $this->name('bn');
    }
}
