<?php

namespace App\Http\Controllers\Api\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Messaging\ConversationIndexRequest;
use App\Http\Requests\Api\Messaging\StartConversationRequest;
use App\Http\Resources\Api\Messaging\ConversationResource;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Messaging\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConversationController extends Controller
{
    public function __construct(
        private readonly ConversationService $conversations,
    ) {}

    public function index(ConversationIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $filters['unread_only'] = filter_var(
            $filters['unread_only'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        );
        $filters['archived'] = filter_var(
            $filters['archived'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        );
        $page = $this->conversations->inbox($request->user(), $filters);

        return response()->json([
            'success' => true,
            'data' => ConversationResource::collection($page->getCollection()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function start(StartConversationRequest $request): JsonResponse
    {
        $conversation = $this->conversations->start(
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Conversation ouverte.',
            'data' => new ConversationResource($conversation),
        ]);
    }

    public function show(Conversation $conversation, Request $request): JsonResponse
    {
        Gate::authorize('view', $conversation);
        $conversation = $this->conversations->loadForDisplay(
            $conversation,
            $request->user()->id,
        );

        return response()->json([
            'success' => true,
            'data' => new ConversationResource($conversation),
        ]);
    }

    public function read(Conversation $conversation, Request $request): JsonResponse
    {
        Gate::authorize('view', $conversation);
        $this->conversations->markRead($conversation, $request->user());
        $conversation = $this->conversations->loadForDisplay(
            $conversation->fresh(),
            $request->user()->id,
        );

        return response()->json([
            'success' => true,
            'message' => 'Conversation marquée comme lue.',
            'data' => new ConversationResource($conversation),
        ]);
    }

    public function archive(Conversation $conversation, Request $request): JsonResponse
    {
        return $this->setPersonalState(
            $conversation,
            $request,
            ['is_archived' => true],
            'Conversation archivée.',
        );
    }

    public function unarchive(Conversation $conversation, Request $request): JsonResponse
    {
        return $this->setPersonalState(
            $conversation,
            $request,
            ['is_archived' => false],
            'Conversation désarchivée.',
        );
    }

    public function mute(Conversation $conversation, Request $request): JsonResponse
    {
        $data = $request->validate(['is_muted' => ['required', 'boolean']]);

        return $this->setPersonalState(
            $conversation,
            $request,
            ['is_muted' => filter_var($data['is_muted'], FILTER_VALIDATE_BOOLEAN)],
            'Préférence de notification mise à jour.',
        );
    }

    private function setPersonalState(
        Conversation $conversation,
        Request $request,
        array $data,
        string $message,
    ): JsonResponse {
        Gate::authorize('archive', $conversation);
        $this->conversations->updatePersonalState(
            $conversation,
            $request->user(),
            $data,
        );
        $conversation = $this->conversations->loadForDisplay(
            $conversation->fresh(),
            $request->user()->id,
        );

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => new ConversationResource($conversation),
        ]);
    }
}
