<?php

namespace App\Modules\Instalments\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M13.10 One agreed instalment, principal and interest apart. Whether it is paid follows the money (Support\InstalmentMoney). Added by hand (batch 21). */
class InstalmentRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'instalment_rows';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'due_on' => 'date:Y-m-d', 'principal_paisa' => 'integer', 'interest_paisa' => 'integer'];
    }

    public function amount(): int
    {
        return $this->principal_paisa + $this->interest_paisa;
    }
}
