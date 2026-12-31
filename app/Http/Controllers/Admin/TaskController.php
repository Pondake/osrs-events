<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Task;
use App\Services\TaskMerger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** OSRS task templates used for tile autocomplete — ported from TasksService. */
class TaskController extends Controller
{
    /**
     * The gaps worth hunting for. A task without a wiki link has nothing to
     * link to from the tile card or the claim dialog, and after the seeder
     * the list runs into the hundreds — so the filter exists to find the
     * rows still needing a hand, not to browse.
     */
    public const FILTERS = ['with_wiki', 'without_wiki', 'without_icon', 'duplicates'];

    public function index(Request $request, TaskMerger $merger): Response
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        $search = $request->string('search')->toString();
        $filter = $request->string('filter')->toString();

        if (! in_array($filter, self::FILTERS, true)) {
            $filter = '';
        }

        $tasks = Task::query()
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
            // Both halves test null AND '': the column is a plain nullable
            // string with nothing stopping an empty one, and a row written
            // outside a request (seeder, wiki import) never passes through
            // ConvertEmptyStringsToNull. Checking only for null would file
            // those under "has a link" and hide exactly the rows the filter
            // is for.
            ->when($filter === 'with_wiki', fn ($q) => $q->whereNotNull('wiki_url')->where('wiki_url', '!=', ''))
            ->when($filter === 'without_wiki', fn ($q) => $q->where(
                fn ($w) => $w->whereNull('wiki_url')->orWhere('wiki_url', ''),
            ))
            ->when($filter === 'without_icon', fn ($q) => $q->where(
                fn ($w) => $w->whereNull('icon_url')->orWhere('icon_url', ''),
            ))
            ->orderBy('title')
            ->get();

        $duplicates = [];

        if ($filter === 'duplicates') {
            $shown = $tasks->pluck('id')->flip();
            $tasks = collect();
            $duplicates = $merger->suggestions()
                ->filter(fn (array $group) => collect([...$group['suggestions'], $group['separate']])
                    ->flatten(1)
                    ->contains(fn (Task $task) => $shown->has($task->id)))
                ->values();
        }

        return Inertia::render('Admin/Tasks', [
            'tasks' => $tasks,
            'duplicates' => $duplicates,
            'search' => $search,
            'filter' => $filter,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'icon_url' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'default_count' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        Task::create(['id' => (string) str()->uuid(), ...$data]);

        return back()->with('board-save', trans('admin.task_created'));
    }

    public function update(Request $request, Task $task): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'icon_url' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'default_count' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $task->update($data);

        return back()->with('board-save', trans('admin.task_updated'));
    }

    public function destroy(Request $request, Task $task): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        // Optional, not required: a note explaining why is worth capturing
        // when someone bothers to write one, but forcing it on every delete
        // is exactly the friction the popover confirm already adds.
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        AuditLog::record('task.deleted', $task, array_filter([
            'note' => $data['note'] ?? null,
        ]));

        // Soft delete (see the task's own SoftDeletes note) — every tile or
        // bingo square already using this task keeps its task_id pointing
        // here the whole time, which is what makes restore() below a
        // complete undo rather than a same-title task with none of its old
        // links back.
        $task->delete();

        // No board-save flash here on purpose — the frontend shows its own
        // toast with an Undo action once the delete actually lands, and a
        // second toast saying the same thing plainer would just be noise
        // stacked on top of it.
        return back();
    }

    /** The task in the address stays, the ones in `from` go up in it. */
    public function merge(Request $request, Task $task, TaskMerger $merger): RedirectResponse
    {
        $from = $this->otherTasks($request, $task, 'from');

        $all = $from->concat([$task]);
        abort_unless($all->every(fn (Task $a) => $all->every(fn (Task $b) => $merger->sameGoal($a, $b))), 422);

        DB::transaction(function () use ($from, $task, $merger) {
            foreach ($from as $other) {
                $merger->merge($other, $task);

                AuditLog::record('task.merged', $other, ['into' => $task->title]);
            }
        });

        return back()->with('board-save', trans('admin.task_merged', ['title' => $task->title]));
    }

    public function exclude(Request $request, Task $task, TaskMerger $merger): RedirectResponse
    {
        $merger->exclude($task, $this->otherTasks($request, $task, 'others')->pluck('id')->all());

        return back();
    }

    public function forgetExclusions(Task $task, TaskMerger $merger): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        $merger->forgetExclusions($task);

        return back();
    }

    /** @return Collection<int, Task> */
    private function otherTasks(Request $request, Task $task, string $field): Collection
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        $data = $request->validate([
            $field => ['required', 'array', 'max:100'],
            "$field.*" => ['uuid', 'distinct', Rule::exists('tasks', 'id')->withoutTrashed(), Rule::notIn([$task->id])],
        ]);

        return Task::findMany($data[$field]);
    }

    /** Undo for the delete above — see TaskController::destroy(). */
    public function restore(string $task): RedirectResponse
    {
        abort_unless(Auth::user()->hasPermission('canCreateTiles'), 403);

        $model = Task::withTrashed()->findOrFail($task);
        $model->restore();

        AuditLog::record('task.restored', $model);

        return back()->with('board-save', trans('admin.task_restored'));
    }
}
