<?php

namespace App\Http\Controllers\Api\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Messaging\SendContactEmailRequest;
use App\Models\Conversation;
use App\Services\Messaging\ContactEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ContactEmailController extends Controller
{
    public function __construct(
        private readonly ContactEmailService $contactEmails,
    ) {}

    public function store(
        SendContactEmailRequest $request,
        Conversation $conversation,
    ): JsonResponse {
        Gate::authorize('email', $conversation);
        $this->contactEmails->queue(
            $conversation,
            $request->user(),
            $request->validated(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Votre demande d’e-mail a été placée dans la file d’envoi.',
            'data' => ['status' => 'queued'],
        ], 202);
    }
}
