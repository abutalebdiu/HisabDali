<?php

namespace App\Modules\SchoolOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Unit;
use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M66.03 One good of a book list, with how many for one pupil. Added by hand (batch 39). */
class BookListLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'book_list_lines';

    protected $guarded = ['*'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
