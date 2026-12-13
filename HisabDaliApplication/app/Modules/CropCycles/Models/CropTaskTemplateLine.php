<?php

namespace App\Modules\CropCycles\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M06.04 One task of a crop task list (SRS R1 Part 3b M06.04
 * "crop_task_template_lines"): title, the work expected, the anchor it is
 * counted from (start, sowing or transplanting), the day, an optional
 * repeat and the reminder days. Written by hand. A line becomes a
 * crop_task schedule by BR-M06.04-02 (CropCalendar::scheduleFor()).
 */
class CropTaskTemplateLine extends Model
{
    use HasUuids;

    public const ANCHORS = ['start', 'sowing', 'transplanting'];

    protected $table = 'crop_task_template_lines';

    protected $fillable = [
        'template_id', 'line_no', 'title', 'activity_type', 'anchor', 'offset_days',
        'repeat_every_days', 'repeat_count', 'remind_before_days', 'note',
    ];

    protected $attributes = [
        'anchor' => 'sowing',
        'remind_before_days' => 0,
    ];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'offset_days' => 'integer',
            'repeat_every_days' => 'integer',
            'repeat_count' => 'integer',
            'remind_before_days' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CropTaskTemplate::class, 'template_id');
    }

    public function repeats(): bool
    {
        return $this->repeat_every_days !== null && $this->repeat_count !== null && $this->repeat_count > 1;
    }
}
