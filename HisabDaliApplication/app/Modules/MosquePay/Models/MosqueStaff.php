<?php

namespace App\Modules\MosquePay\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M48.03 Somebody the mosque pays: khatib, imam, muazzin, khadem or another; a party of M10. Written only by Support\Staff. Added by hand (batch 30). */
class MosqueStaff extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** Posts of a mosque; those of a school stand in PayHouses (batch 43). */
    public const POSTS = ['khatib', 'imam', 'muazzin', 'khadem', 'other'];

    protected $table = 'mosque_staff';

    protected $guarded = ['*'];

    protected $attributes = ['earlier' => '[]'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d', 'earlier' => 'array', 'pay_day' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(MosqueStaffRate::class, 'staff_id')->withoutGlobalScope('business')->orderBy('from_on');
    }

    public function wages(): HasMany
    {
        return $this->hasMany(MosqueWage::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MosquePayment::class, 'staff_id')->withoutGlobalScope('business');
    }

    public function name(): string
    {
        return (string) $this->party?->name;
    }

    /** M76.04 (batch 45): the chamber somebody works at, of a doctor with several; null = none of them. */
    public function placeName(): ?string
    {
        return $this->place_id === null ? null : \App\Modules\ChamberPlaces\Support\Places::name((string) $this->business_id, $this->place_id);
    }

    /** The own words when there are some, else the name of the post. */
    public function postLabel(?string $locale = null): string
    {
        return filled($this->post_words) ? (string) $this->post_words : PayHouses::post((string) $this->post, $locale);
    }

    public function isThere(?string $day = null): bool
    {
        return $this->until_on === null || $this->until_on->toDateString() >= ($day ?? now('Asia/Dhaka')->toDateString());
    }

    /** All the times the person was there. @return list<array{0: string, 1: ?string}> */
    public function times(): array
    {
        return [...array_map(fn (array $t) => [$t['from'], $t['until']], array_values((array) $this->earlier)), [$this->from_on->toDateString(), $this->until_on?->toDateString()]];
    }

    public function auditType(): string
    {
        return 'mosque_staff';
    }

    public function auditLabel(): string
    {
        return $this->name();
    }
}
