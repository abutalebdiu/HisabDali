<?php

namespace App\Modules\Imports\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M26.10 One data row of an import (table import_rows): the cells as read,
 * and after a preview its result (ok, create, error), errors
 * [{field, message}], cleaned values and a note. Added by hand.
 */
class ImportRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const OK = 'ok';

    public const CREATE = 'create';

    public const ERROR = 'error';

    public const UPDATED_AT = null;

    protected $table = 'import_rows';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'row_no' => 'integer',
            'cells' => 'array',
            'errors' => 'array',
            'values' => 'array',
        ];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
