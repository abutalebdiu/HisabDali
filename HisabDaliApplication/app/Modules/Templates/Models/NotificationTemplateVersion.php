<?php

namespace App\Modules\Templates\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M22.03 One saved text of a template (Added by hand). Written once when
 * the template is saved and never changed, so an old text can be read and
 * brought back (FR-M22.03-06).
 */
class NotificationTemplateVersion extends Model
{
    use HasUuids;

    protected $table = 'notification_template_versions';

    protected $fillable = ['version', 'max_segments', 'title_bn', 'title_en', 'body_bn', 'body_en', 'change_note', 'created_by'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'max_segments' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(NotificationTemplate::class, 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The texts this version keeps, as the template stores them. */
    public function texts(): array
    {
        return $this->only(['max_segments', 'title_bn', 'title_en', 'body_bn', 'body_en']);
    }
}
