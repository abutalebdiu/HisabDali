<?php

namespace App\Modules\FarmKnowledge\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M27.03 A picture of an entry, with who took it and the right to use it. Added by hand (batch 25). */
class KnowledgePhoto extends Model
{
    use HasUuids;

    /** own: made for HisabDali; permission: the maker allowed it in writing; open: an open licence, named in the note. */
    public const RIGHTS = ['own', 'permission', 'open'];

    public const UPDATED_AT = null;

    protected $table = 'farm_knowledge_photos';

    protected $guarded = ['*'];

    protected $casts = ['sort' => 'integer', 'width' => 'integer', 'height' => 'integer'];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(KnowledgeEntry::class, 'entry_id');
    }

    /** The admin's address on admin pages, else the panel's. */
    public function url(bool $small = false): string
    {
        return route(request()->routeIs('admin.*') ? 'admin.farm_knowledge.photo' : 'panel.farm_knowledge.photo', [$this->entry_id, $this->getKey()] + ($small ? ['s' => 1] : []), absolute: false);
    }
}
