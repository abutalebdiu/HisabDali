<?php

namespace App\Modules\FamilySummary\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M53.05 The word of the head for a month; the text is encrypted. Written by Support\MonthWords only. Added by hand (batch 33). */
class FamilyMonthWord extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'family_month_words';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d'];
    }

    public function auditType(): string
    {
        return 'family_month_word';
    }

    public function auditLabel(): string
    {
        return $this->month->format('Y-m');
    }
}
