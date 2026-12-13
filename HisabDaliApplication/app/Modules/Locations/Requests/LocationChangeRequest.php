<?php

namespace App\Modules\Locations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Locations\Support\Levels;
use App\Support\FieldRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * M03.09 administrative changes on one place (PG-D06 "পরিবর্তন"): merge,
 * retire and restore. SRS Part 2a M03.09 §2 fields and §3.3.0 status flow.
 * Rename and move are the edit form; split is not in MS1 (see the module
 * report). Added by hand.
 *
 * Which action is read from the route name (admin.locations.merge, .retire,
 * .restore).
 */
class LocationChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function action(): string
    {
        return (string) str($this->route()?->getName())->afterLast('.');
    }

    public function place(): Model
    {
        return Levels::find((string) $this->route('level'), (string) $this->route('id'));
    }

    /** The active place of the same level named by $field, or null. */
    public function otherPlace(string $field): ?Model
    {
        $id = $this->input($field);

        if (! is_string($id) || ! preg_match('/^[0-9a-f-]{36}$/i', $id)) {
            return null;
        }

        return Levels::model((string) $this->route('level'))::query()->active()->find($id);
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if ($this->action() === 'merge') {
            $this->merge(['move_children' => $this->boolean('move_children')]);
        }
    }

    public function rules(): array
    {
        $reason = ['required', 'string', 'min:'.config('hisabdali.locations.reason_min'), 'max:'.config('hisabdali.locations.reason_max')];

        return match ($this->action()) {
            'merge' => [
                'target_id' => ['required', 'uuid'],
                'move_children' => ['required', 'boolean'],
                'effective_date' => ['required', ...FieldRules::businessDate()],
                'reason' => $reason,
            ],
            'retire' => [
                'successor_id' => ['nullable', 'uuid'],
                'effective_date' => ['required', ...FieldRules::businessDate()],
                'reason' => $reason,
            ],
            default => [
                'reason' => $reason,
            ],
        };
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $place = $this->place();
                $action = $this->action();

                // §3.3.0 status flow: anything else is INVALID_TRANSITION.
                $allowed = match ($action) {
                    'merge', 'retire' => $place->isActive(),
                    'restore' => $place->status === 'retired' && $place->replaced_by_id === null,
                    default => false,
                };

                if (! $allowed) {
                    $validator->errors()->add('reason', __('locations.msg.invalid_transition'));

                    return;
                }

                if ($action === 'merge' && ! $validator->errors()->has('target_id')) {
                    $target = $this->otherPlace('target_id');

                    if ($target === null || $target->is($place) || ($place::hasTypes() && $target->type !== $place->type)) {
                        $validator->errors()->add('target_id', __('locations.msg.target_invalid'));
                    } elseif ($place->wouldLoopWith($target)) {
                        $validator->errors()->add('target_id', __('locations.msg.cycle'));
                    }
                }

                if ($action === 'retire') {
                    if (filled($this->input('successor_id'))) {
                        $successor = $this->otherPlace('successor_id');

                        if ($successor === null || $successor->is($place)) {
                            $validator->errors()->add('successor_id', __('locations.msg.target_invalid'));
                        }
                    }

                    // MS1: places under it are moved or merged first, so no active place is left under a retired one.
                    if ($place->childLocations()?->active()->exists()) {
                        $validator->errors()->add('reason', __('locations.msg.retire_has_children'));
                    }
                }

                // Restoring must not make two active places with one name (BR-M03-02).
                if ($action === 'restore') {
                    $parentKey = $place::PARENT_KEY;

                    if ($place::sameNameExists($place->name_bn, $parentKey ? $place->{$parentKey} : null, $place::hasTypes() ? $place->type : null, $place->getKey())) {
                        $validator->errors()->add('reason', __('locations.msg.name_exists', ['type' => Levels::kindLabel($place)]));
                    }

                    $parent = $place->parentLocation();
                    if ($parent !== null && ! $parent->isActive()) {
                        $validator->errors()->add('reason', __('locations.msg.parent_not_active'));
                    }
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'target_id' => __('locations.change.target_id'),
            'successor_id' => __('locations.change.successor_id'),
            'move_children' => __('locations.change.move_children'),
            'effective_date' => __('locations.change.effective_date'),
            'reason' => __('locations.change.reason'),
        ];
    }
}
