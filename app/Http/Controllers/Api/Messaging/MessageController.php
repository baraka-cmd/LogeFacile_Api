<?php

namespace App\Http\Controllers\Api\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Messaging\MessageIndexRequest;
use App\Http\Requests\Api\Messaging\SendMessageRequest;
use App\Http\Resources\Api\Messaging\MessageResource;
use App\Models\Conversation;
use App\Services\Messaging\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class MessageController extends Controller
{
    public function __construct(private readonly MessageService $messages) {}

    public function index(
        MessageIndexRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        Gate::authorize('view', $conversation);
        $result = $this->messages->messages($conversation, $request->validated());

        return response()->json([
            'success' => true,
            'data' => MessageResource::collection($result['messages']),
            'meta' => [
                'next_before_id' => $result['next_before_id'],
                'has_more' => $result['has_more'],
            ],
        ]);
    }

    public function search(
        MessageIndexRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        Gate::authorize('view', $conversation);
        $filters = $request->validated();
        if (blank($filters['search'] ?? null)) {
            return response()->json([
                'success' => false,
                'message' => 'Saisissez un terme à rechercher.',
                'errors' => ['search' => ['Le terme de recherche est obligatoire.']],
            ], 422);
        }

        $result = $this->messages->messages($conversation, $filters);

        return response()->json([
            'success' => true,
            'data' => MessageResource::collection($result['messages']),
            'meta' => [
                'next_before_id' => $result['next_before_id'],
                'has_more' => $result['has_more'],
            ],
        ]);
    }

    public function store(
        SendMessageRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        Gate::authorize('send', $conversation);
        $message = $this->messages->send(
            $conversation,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Message envoyé.',
            'data' => new MessageResource($message),
        ], 201);
    }
}
