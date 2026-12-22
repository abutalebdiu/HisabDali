<?php

namespace App\Modules\Documents\Requests;

use App\Models\Document;
use App\Modules\Documents\Support\DocumentTypes;
use App\Modules\Documents\Support\Renewals;
use Illuminate\Validation\Validator;

/**
 * M34.02 Renew a paper: the new file and dates. Added by hand (batch 11).
 * The record and the type come from the old paper, never from the form; the
 * file rules (type, size, same file twice, storage) are those of a new
 * document. A type with an end date needs the new one, and it must be later
 * than the old one.
 */
class DocumentRenewRequest extends DocumentRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $old = $this->oldDocument();
        $this->merge(['owner' => $old->documentable_type.':'.$old->documentable_id, 'kind' => (string) $old->kind]);
    }

    public function rules(): array
    {
        $rules = parent::rules();
        // An archived type may still be renewed, and nothing here is chosen by the user.
        $rules['kind'] = ['required', 'string', 'max:40'];

        if (DocumentTypes::find((string) $this->oldDocument()->kind)?->has_expiry) {
            $rules['expires_on'] = ['required', ...array_filter($rules['expires_on'], fn ($rule) => $rule !== 'nullable')];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                $old = $this->oldDocument();

                if (! Renewals::canRenew($old)) {
                    $validator->errors()->add('files', __('documents.expiry.errors.cannot_renew'));
                }

                if ($old->expires_on !== null && $this->filled('expires_on') && ! $validator->errors()->has('expires_on')
                    && (string) $this->input('expires_on') <= $old->expires_on->format('Y-m-d')) {
                    $validator->errors()->add('expires_on', __('documents.expiry.errors.not_later', ['date' => \App\Support\Display::date($old->expires_on)]));
                }
            },
        ];
    }

    private function oldDocument(): Document
    {
        /** @var Document $document found in the open business by the route (BelongsToBusiness) */
        $document = $this->route('document');

        abort_unless($document instanceof Document, 404);

        return $document;
    }
}
