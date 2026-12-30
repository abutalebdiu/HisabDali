<?php

namespace App\Modules\ModuleRegistry\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\ModuleRegistry\Models\PlatformModule;
use App\Modules\ModuleRegistry\Requests\PilotBusinessRequest;
use App\Modules\ModuleRegistry\Support\RolloutException;
use App\Modules\ModuleRegistry\Support\Rollouts;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M24.10 "পাইলটের ব্যবসা" of one module: who is chosen, since when and by whom,
 * whether it is on there; find a business and add it, take one off with a
 * reason. Shows the name, kind and place of a business and no number of its
 * owner. A list with a search and two buttons, so written by hand (batch 49).
 */
class ModulePilotController extends Controller
{
    public function index(Request $request, PlatformModule $module): View
    {
        $q = $request->query('q');
        $search = is_string($q) ? mb_substr(trim($q), 0, 100) : '';
        $chosen = Rollouts::chosen($module)->with(['business', 'adder'])->latest()->paginate(config('hisabdali.lists.per_page'))->withQueryString();
        $found = $search === '' ? collect() : $this->find($search);

        return view('module_registry::modules.pilots', [
            'module' => $module,
            'chosen' => $chosen,
            'on' => BusinessModule::query()->where('module', $module->key)->where('enabled', true)->whereIn('business_id', $chosen->pluck('business_id'))->pluck('business_id')->all(),
            'search' => $search,
            'found' => $found,
            'there' => Rollouts::chosen($module)->whereIn('business_id', $found->pluck('id'))->pluck('business_id')->all(),
        ]);
    }

    public function store(PilotBusinessRequest $request, PlatformModule $module): RedirectResponse
    {
        $business = Business::query()->findOrFail($request->validated('business'));

        try {
            $new = Rollouts::add($module, $business, $request->validated('note'), $request->user());
        } catch (RolloutException $e) {
            return back()->with('error', $business->name.': '.$e->userMessage());
        }

        return redirect()->route('admin.modules.pilots.index', $module)
            ->with('success', __('modules.pilots.'.($new ? 'added' : 'there_already'), ['business' => $business->name]));
    }

    public function destroy(PilotBusinessRequest $request, PlatformModule $module, string $business): RedirectResponse
    {
        abort_unless(Str::isUuid($business), 404);
        $row = Business::query()->findOrFail($business);

        try {
            $off = Rollouts::remove($module, $row, $request->validated('reason'), $request->user());
        } catch (RolloutException $e) {
            return back()->with('error', $e->userMessage());
        }

        return redirect()->route('admin.modules.pilots.index', $module)
            ->with('success', __('modules.pilots.'.($off ? 'removed_off' : 'removed'), ['business' => $row->name]));
    }

    /** By name or upazila, the owner's whole mobile number, or the ID of the business, as in the list of businesses (M24.02). */
    private function find(string $search)
    {
        $mobile = BanglaInput::mobile($search);
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';

        return Business::query()->when(true, fn ($query) => match (true) {
            Str::isUuid($search) => $query->whereKey($search),
            is_string($mobile) && preg_match('/^\+8801[3-9]\d{8}$/', $mobile) === 1 => $query->whereHas('owner', fn ($q) => $q->where('mobile', $mobile)),
            default => $query->where(fn ($q) => $q->whereRaw('lower("name") like ?', [$like])->orWhereRaw('lower("upazila") like ?', [$like])),
        })->orderBy('name')->limit((int) config('hisabdali.modules.pilot_found', 20))->get();
    }
}
