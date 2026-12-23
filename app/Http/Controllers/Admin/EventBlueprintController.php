<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventBlueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reusable event formats, managed the same way Admin\TaskController manages
 * tile tasks — same list/modal shape, same permission style.
 *
 * Admins only. What is made here is offered to the whole site under the site's
 * own name; a host shares a format by saving one of their events.
 */
class EventBlueprintController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorizeManage();

        $blueprints = EventBlueprint::when(
            $request->string('search')->isNotEmpty(),
            fn ($q) => $q->where('title', 'like', '%'.$request->string('search').'%'),
        )->with('creator:id,discord_username,nickname,avatar_url')->orderBy('title')->get();

        $guildNames = EventBlueprint::guildNamesFor($blueprints);

        return Inertia::render('Admin/Blueprints', [
            'blueprints' => $blueprints->map(fn (EventBlueprint $blueprint) => [
                ...$blueprint->only(['id', 'title', 'type', 'metric', 'description', 'is_active']),
                ...$blueprint->provenance($guildNames),
            ]),
            'search' => $request->string('search')->toString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage();

        $blueprint = EventBlueprint::create($this->validated($request));

        AuditLog::record('blueprint.created', $blueprint);

        return back()->with('board-save', trans('admin.blueprint_created'));
    }

    public function update(Request $request, EventBlueprint $blueprint): RedirectResponse
    {
        $this->authorizeManage();

        $blueprint->update($this->validated($request));

        AuditLog::record('blueprint.updated', $blueprint);

        return back()->with('board-save', trans('admin.blueprint_updated'));
    }

    public function destroy(EventBlueprint $blueprint): RedirectResponse
    {
        $this->authorizeManage();

        AuditLog::record('blueprint.deleted', $blueprint);

        $blueprint->delete();

        return back()->with('board-save', trans('admin.blueprint_deleted'));
    }

    /**
     * Type and metric are checked against the same lists the create-event
     * form validates against, so a blueprint can never prefill a value that
     * form would then reject — which would look like the blueprint broke it.
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(Event::availableTypes())],
            'metric' => ['nullable', Rule::in(Event::allMetrics())],
            'description' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function authorizeManage(): void
    {
        abort_unless(Auth::user()->isAdmin(), 403);
    }
}
