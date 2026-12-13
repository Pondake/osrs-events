<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EventDraftController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('canCreateBoards'), 403);

        $drafts = EventDraft::where('user_id', $request->user()->id)
            ->latest('updated_at')
            ->get(['id', 'title', 'type', 'step', 'data', 'updated_at']);

        return response()->json(['drafts' => $drafts]);
    }

    /**
     * Creates a draft, or updates the one named by `id`. A sixth draft
     * replaces the one touched longest ago.
     */
    public function save(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('canCreateBoards'), 403);

        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'type' => ['nullable', Rule::in(array_keys(Event::EVENT_TYPES))],
            'step' => ['nullable', 'string', 'max:32'],
            'data' => ['required', 'array'],
        ]);

        abort_if(strlen(json_encode($data['data'])) > 32_000, 422, 'Draft too large.');

        $userId = $request->user()->id;
        $fields = collect($data)->only(['title', 'type', 'step', 'data'])->all();

        $draft = DB::transaction(function () use ($data, $fields, $userId) {
            $existing = isset($data['id'])
                ? EventDraft::where('user_id', $userId)->whereKey($data['id'])->first()
                : null;

            if ($existing) {
                $existing->fill($fields)->touch();

                return $existing;
            }

            $draft = EventDraft::create(['user_id' => $userId, ...$fields]);

            $keep = EventDraft::where('user_id', $userId)
                ->latest('updated_at')
                ->latest('created_at')
                ->limit(EventDraft::MAX_PER_USER)
                ->pluck('id');

            EventDraft::where('user_id', $userId)->whereNotIn('id', $keep)->delete();

            return $draft;
        });

        return response()->json(['id' => $draft->id]);
    }

    public function destroy(Request $request, EventDraft $draft): JsonResponse
    {
        abort_unless($draft->user_id === $request->user()->id, 404);

        $draft->delete();

        return response()->json(['deleted' => true]);
    }
}
