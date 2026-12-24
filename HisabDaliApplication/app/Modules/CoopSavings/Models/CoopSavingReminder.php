<?php

namespace App\Modules\CoopSavings\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M49.02 An SMS about savings that have not come yet; one a day for a member. Written only by Support\DuesSms. Added by hand (batch 30). */
class CoopSavingReminder extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'coop_saving_reminders';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';
}
