<?php

namespace App\Http\Controllers\Api\Support;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Support\StoreTicketRequest;
use App\Http\Resources\Api\Support\SupportTicketResource;
use App\Models\Support\SupportTicket;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupportTicketController extends Controller
{
    public function attachment(Request $request, int $id): BinaryFileResponse|JsonResponse
    {
        $ticket = SupportTicket::forUser($request->user()->id)->findOrFail($id);

        if (!$ticket->attachment || !Storage::disk('local')->exists($ticket->attachment)) {
            return response()->json([
                'success' => false,
                'message' => 'Pièce jointe introuvable.',
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->file(
            Storage::disk('local')->path($ticket->attachment),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }
    /**
     * Afficher les tickets de l'utilisateur connecté.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
                'status' => ['nullable', 'string', 'in:open,pending,in_progress,waiting_user,resolved,closed,reopened'],
                'category' => ['nullable', 'string', 'in:listing_problem,fraud_suspicion,owner_problem,account_problem,favorite_problem,visit_problem,technical_problem,other'],
                'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            ]);

        try {
            $query = SupportTicket::query()
                ->with(['latestMessage', 'listing.image', 'visit.listing'])
                ->withCount('messages')
                ->withCount(['messages as unread_admin_messages_count' => fn ($messages) => $messages
                    ->where('sender_type', 'admin')
                    ->where('is_read', false)])
                ->forUser($request->user()->id)
                ->latest();

            if (! empty($filters['status'])) {
                $query->where('status', $filters['status']);
            }

            if (! empty($filters['category'])) {
                $query->byCategory($filters['category']);
            }

            $tickets = $query->paginate($filters['per_page'] ?? 15);

            return response()->json([
                'success' => true,
                'message' => 'Tickets récupérés avec succès',
                'data' => SupportTicketResource::collection($tickets),
                'pagination' => [
                    'total' => $tickets->total(),
                    'per_page' => $tickets->perPage(),
                    'current_page' => $tickets->currentPage(),
                    'last_page' => $tickets->lastPage(),
                ],
            ], 200);

        } catch (\Exception $e) {
            Log::error('SupportTicketController::index', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des tickets',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Créer un nouveau ticket.
     *
     * @param StoreTicketRequest $request
     * @return JsonResponse
     */
    public function store(StoreTicketRequest $request): JsonResponse
    {
        try {
            $attachmentPath = null;
            if ($request->hasFile('attachment')) {
                $attachment = $request->file('attachment');
                $attachmentPath = $attachment->storeAs(
                    'support/tickets',
                    Str::uuid().'.'.$attachment->extension(),
                    'local',
                );
            }

            $visit = $request->filled('visit_id')
                ? Visit::query()->whereKey($request->validated('visit_id'))
                    ->where(fn ($query) => $query->where('tenant_id', Auth::id())->orWhere('owner_id', Auth::id()))
                    ->firstOrFail()
                : null;

            $ticket = SupportTicket::create([
                'ticket_number' => SupportTicket::generateTicketNumber(),
                'user_id' => Auth::id(),
                'annonce_id' => $visit?->listing_id ?? $request->annonce_id,
                'visit_id' => $visit?->id,
                'subject' => $request->subject,
                'description' => $request->description,
                'attachment' => $attachmentPath,
                'category' => $request->category,
                'status' => 'open',
                'priority' => $request->category === 'fraud_suspicion' ? 'urgent' : ($request->priority ?? 'medium'),
            ]);

            // Charger les relations disponibles
            $ticket->load(['latestMessage', 'listing.image']);

            try {
                app(NotificationService::class)->notifyUrgentSupportTicketCreated($ticket);
            } catch (\\Throwable $notificationException) {
                report($notificationException);
            }

            return response()->json([
                'success' => true,
                'message' => 'Ticket créé avec succès',
                'data' => new SupportTicketResource($ticket),
            ], 201);

        } catch (\Exception $e) {
            Log::error('SupportTicketController::store', ['error' => $e]);
            if (isset($attachmentPath) && $attachmentPath) {
                Storage::disk('local')->delete($attachmentPath);
            }
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la création du ticket',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Afficher un ticket spécifique.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        try {
            $ticket = SupportTicket::with(['messages', 'order', 'user.profile', 'listing.image', 'visit.listing'])
                ->forUser(Auth::id())
                ->findOrFail($id);

            // Marquer les messages admin comme lus
            $ticket->messages()
                ->where('sender_type', 'admin')
                ->where('is_read', false)
                ->update([
                    'is_read' => true,
                    'read_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Ticket récupéré avec succès',
                'data' => new SupportTicketResource($ticket),
            ], 200);

        } catch (\Exception $e) {
            Log::error('SupportTicketController::show', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Ticket introuvable',
            ], 404);
        }
    }

    /**
     * Fermer un ticket.
     *
     * @param int $id
     * @return JsonResponse
     */
    public function close(int $id): JsonResponse
    {
        try {
            $ticket = SupportTicket::forUser(Auth::id())
                ->findOrFail($id);

            if ($ticket->isClosed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ce ticket est déjà fermé',
                ], 422);
            }

            $ticket->markAsClosed();

            return response()->json([
                'success' => true,
                'message' => 'Ticket fermé avec succès',
                'data' => new SupportTicketResource($ticket),
            ], 200);

        } catch (\Exception $e) {
            Log::error('SupportTicketController::close', ['error' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la fermeture du ticket',
            ], 500);
        }
    }
}