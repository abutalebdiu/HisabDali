<?php

namespace App\Modules\CoopMembers\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M49.01 A group or a day of collection of an association, the own list. Written by Support\Groups only. Added by hand (batch 30). */
class CoopGroup extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_groups';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['collect_day' => 'integer', 'archived_at' => 'datetime'];
    }

    public function dayName(): ?string
    {
        return $this->collect_day === null ? null : (string) __('coop_members.days.'.$this->collect_day);
    }

    /** "উত্তর পাড়া (শুক্রবার)" */
    public function label(): string
    {
        return $this->name.($this->collect_day === null ? '' : ' ('.$this->dayName().')');
    }
}
