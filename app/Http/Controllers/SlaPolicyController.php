<?php

namespace App\Http\Controllers;

use App\Http\Requests\SlaPolicyRequest;
use App\Models\SlaPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SlaPolicyController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', SlaPolicy::class);

        return view('policies.index', ['policies' => SlaPolicy::query()->with('targets')->withCount('tickets')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        $this->authorize('create', SlaPolicy::class);

        return view('policies.form', ['policy' => new SlaPolicy([
            'timezone' => 'UTC', 'business_days' => [1, 2, 3, 4, 5], 'day_start' => '09:00', 'day_end' => '17:00', 'warning_percent' => 80,
        ]), 'targets' => []]);
    }

    public function store(SlaPolicyRequest $request): RedirectResponse
    {
        $policy = DB::transaction(fn () => $this->persist(new SlaPolicy, $request->validated()));

        return redirect()->route('policies.index')->with('status', 'Policy "'.$policy->name.'" created.');
    }

    public function edit(SlaPolicy $policy): View
    {
        $this->authorize('update', $policy);

        return view('policies.form', ['policy' => $policy, 'targets' => $policy->targets->keyBy('priority')]);
    }

    public function update(SlaPolicyRequest $request, SlaPolicy $policy): RedirectResponse
    {
        DB::transaction(fn () => $this->persist($policy, $request->validated()));

        return redirect()->route('policies.index')->with('status', 'Policy "'.$policy->name.'" saved. Open tickets use the new working hours; their target lengths are unchanged.');
    }

    /** @param  array<string, mixed>  $data */
    private function persist(SlaPolicy $policy, array $data): SlaPolicy
    {
        $makeDefault = (bool) ($data['is_default'] ?? false);
        if ($makeDefault) {
            SlaPolicy::query()->where('is_default', true)->whereKeyNot($policy->getKey() ?? 0)->update(['is_default' => false]);
        }
        $policy->fill([
            'name' => $data['name'],
            'timezone' => $data['timezone'],
            'business_days' => array_values(array_map('intval', $data['business_days'])),
            'day_start' => $data['day_start'],
            'day_end' => $data['day_end'],
            'warning_percent' => $data['warning_percent'],
            'is_default' => $makeDefault || $policy->is_default || ! SlaPolicy::query()->where('is_default', true)->exists(),
        ])->save();

        foreach ($data['targets'] as $priority => $target) {
            $policy->targets()->updateOrCreate(['priority' => $priority], [
                'response_minutes' => $target['response_minutes'],
                'resolution_minutes' => $target['resolution_minutes'],
            ]);
        }

        return $policy;
    }
}
