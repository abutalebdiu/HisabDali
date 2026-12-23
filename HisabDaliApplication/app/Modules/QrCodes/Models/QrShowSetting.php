<?php

namespace App\Modules\QrCodes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M35.02 What the public pages of one kind of code show, as the owner decided. Written by QrCodes::usual(). Added by hand (batch 18). */
class QrShowSetting extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'qr_show_settings';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['shows' => JsonObject::class, 'messages' => 'boolean'];
    }

    public function auditType(): string
    {
        return 'qr_show_setting';
    }

    public function auditLabel(): string
    {
        return (string) $this->kind;
    }
}
