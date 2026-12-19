<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingReview;
use App\Models\ListingReviewReport;
use App\Models\Support\SupportTicket;
use App\Models\User;
use App\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPropertyReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        [$from, $to] = $this->period($request);

        $listingPeriod = Listing::withTrashed()->whereBetween('created_at', [$from, $to]);
        $visitPeriod = Visit::query()->whereBetween('created_at', [$from, $to]);
        $reviewPeriod = ListingReview::query()->whereBetween('created_at', [$from, $to]);
        $ticketPeriod = SupportTicket::query()->whereBetween('created_at', [$from, $to]);

        $listingStatuses = Listing::withTrashed()
            ->selectRaw('moderation_status, COUNT(*) as total')
            ->groupBy('moderation_status')
            ->pluck('total', 'moderation_status')
            ->map(fn ($count) => (int) $count);

        $visitStatuses = Visit::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);

        $ticketStatuses = SupportTicket::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($count) => (int) $count);

        $ratingDistribution = ListingReview::query()
            ->where('status', 'published')
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating')
            ->map(fn ($count) => (int) $count);

        return response()->json([
            'success' => true,
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'data' => [
                'summary' => [
                    'new_owners' => User::query()
                        ->whereHas('roles', fn ($roles) => $roles->where('roles.name', 'owner'))
                        ->whereBetween('created_at', [$from, $to])
                        ->count(),
                    'new_tenants' => User::query()
                        ->whereHas('roles', fn ($roles) => $roles->where('roles.name', 'tenant'))
                        ->whereBetween('created_at', [$from, $to])
                        ->count(),
                    'listings_created' => (clone $listingPeriod)->count(),
                    'listings_published' => (clone $listingPeriod)->where('status', 'published')->where('moderation_status', 'normal')->count(),
                    'available_listings' => Listing::query()->where('status', 'published')->where('moderation_status', 'normal')->where('availability_status', 'available')->count(),
                    'rented_listings' => Listing::query()->where('availability_status', 'rented')->count(),
                    'removed_listings' => Listing::query()->where('moderation_status', 'removed')->count(),
                    'visits_created' => (clone $visitPeriod)->count(),
                    'visits_completed' => (clone $visitPeriod)->where('status', 'completed')->count(),
                    'visits_no_show' => (clone $visitPeriod)->where('status', 'no_show')->count(),
                    'reviews_created' => (clone $reviewPeriod)->count(),
                    'published_reviews' => (clone $reviewPeriod)->where('status', 'published')->count(),
                    'average_published_rating' => round((float) (
                        (clone $reviewPeriod)->where('status', 'published')->avg('rating') ?? 0
                    ), 2),
                    'review_reports_open' => ListingReviewReport::query()->where('status', 'open')->count(),
                    'support_open' => SupportTicket::query()->whereIn('status', ['open', 'reopened'])->count(),
                    'support_urgent' => SupportTicket::query()
                        ->where('priority', 'urgent')
                        ->whereNotIn('status', ['resolved', 'closed'])
                        ->count(),
                    'support_created' => (clone $ticketPeriod)->count(),
                ],
                'listings_by_moderation_status' => $listingStatuses,
                'visits_by_status' => $visitStatuses,
                'support_by_status' => $ticketStatuses,
                'published_reviews_by_rating' => $ratingDistribution,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $report = $this->index($request)->getData(true);
        $summary = $report['data']['summary'] ?? [];

        return response()->streamDownload(function () use ($summary, $from, $to) {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }

            fputcsv($output, ['Rapport LogeFacile', $from->toDateString(), $to->toDateString()]);
            fputcsv($output, ['Indicateur', 'Valeur']);
            foreach ($summary as $key => $value) {
                fputcsv($output, [$key, $value]);
            }
            fclose($output);
        }, 'logefacile-rapport-'.$from->toDateString().'-'.$to->toDateString().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to'])
            ? CarbonImmutable::parse($data['to'])->endOfDay()
            : CarbonImmutable::now()->endOfDay();
        $from = isset($data['from'])
            ? CarbonImmutable::parse($data['from'])->startOfDay()
            : $to->subDays(29)->startOfDay();

        abort_if($from->diffInDays($to) > 366, 422, 'La période ne peut pas dépasser 366 jours.');

        return [$from, $to];
    }
}
