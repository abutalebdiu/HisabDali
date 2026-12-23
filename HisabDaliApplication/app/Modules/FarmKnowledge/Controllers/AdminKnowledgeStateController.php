<?php

namespace App\Modules\FarmKnowledge\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Requests\KnowledgeStepRequest;
use App\Modules\FarmKnowledge\Support\Entries;
use App\Modules\FarmKnowledge\Support\KnowledgeException;
use App\Support\Access\Access;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M27.03 The steps of an entry: sent to be checked, given back, published, checked again, hidden, a new version. Added by hand (batch 25). */
class AdminKnowledgeStateController extends Controller
{
    public function send(Request $request, KnowledgeEntry $entry): RedirectResponse
    {
        return $this->act($entry, 'sent', fn () => Entries::send($entry, $request->user('admin')));
    }

    public function back(KnowledgeStepRequest $request, KnowledgeEntry $entry): RedirectResponse
    {
        abort_unless($entry->wroteIt((string) $request->user('admin')->getKey()) || Access::allows('admin.farm_knowledge.approve'), 403);

        return $this->act($entry, 'given_back', fn () => Entries::giveBack($entry, (string) $request->validated('back_note'), $request->user('admin')));
    }

    public function publish(KnowledgeStepRequest $request, KnowledgeEntry $entry): RedirectResponse
    {
        return $this->act($entry, 'published', fn () => Entries::publish($entry, (string) $request->validated('checker_name'), (string) $request->validated('checker_post'), $request->user('admin')));
    }

    public function recheck(KnowledgeStepRequest $request, KnowledgeEntry $entry): RedirectResponse
    {
        return $this->act($entry, 'rechecked', fn () => Entries::recheck($entry, (string) $request->validated('checker_name'), (string) $request->validated('checker_post'), $request->user('admin')));
    }

    public function withdraw(KnowledgeStepRequest $request, KnowledgeEntry $entry): RedirectResponse
    {
        return $this->act($entry, 'withdrawn', fn () => Entries::withdraw($entry, (string) $request->validated('reason'), $request->user('admin')));
    }

    public function version(Request $request, KnowledgeEntry $entry): RedirectResponse
    {
        try {
            $new = Entries::newVersion($entry, $request->user('admin'));
        } catch (KnowledgeException $e) {
            return redirect()->route('admin.farm_knowledge.show', $entry)->withErrors([$e->field => $e->userMessage()]);
        }

        return redirect()->route($new->isWriting() ? 'admin.farm_knowledge.edit' : 'admin.farm_knowledge.show', $new);
    }

    private function act(KnowledgeEntry $entry, string $done, Closure $step): RedirectResponse
    {
        $to = redirect()->route('admin.farm_knowledge.show', $entry);

        try {
            $step();
        } catch (KnowledgeException $e) {
            return $to->withInput()->withErrors([$e->field => $e->userMessage()]);
        }

        return $to->with('success', __('farm_knowledge.done.'.$done));
    }
}
