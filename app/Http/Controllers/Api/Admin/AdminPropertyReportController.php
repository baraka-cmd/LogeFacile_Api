<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPropertyReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminPropertyReportController extends Controller
{
    private const REPORTS = ['overview', 'users', 'listings', 'visits', 'reviews', 'support'];

    public function index(Request $request, AdminPropertyReportService $reports): JsonResponse
    {
        $filters = $this->filters($request);
        [$from, $to] = $this->period($filters);
        $name = $filters['report'] ?? 'overview';
        $data = $reports->report($name, $filters, $from, $to);

        return response()->json([
            'success' => true,
            'data' => $data,
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'meta' => [
                'report' => $name,
                'timezone' => $filters['timezone'],
                'generated_at' => now()->toIso8601String(),
                'page' => $filters['page'],
                'per_page' => $filters['per_page'],
            ],
        ]);
    }

    public function export(Request $request, AdminPropertyReportService $reports): StreamedResponse
    {
        $filters = $this->filters($request);
        abort_unless(($filters['format'] ?? 'csv') === 'csv', 422, 'Seul le format CSV est actuellement pris en charge.');
        [$from, $to] = $this->period($filters);
        $name = $filters['report'] ?? 'overview';
        $data = $reports->report($name, $filters, $from, $to);

        return response()->streamDownload(function () use ($data, $from, $to, $name) {
            $out = fopen('php://output', 'w');
            if ($out === false) return;
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Rapport LogeFacile', $name, $from->toDateString(), $to->toDateString()]);
            fputcsv($out, ['Indicateur', 'Valeur']);
            foreach (($data['summary'] ?? []) as $key => $value) fputcsv($out, [$this->csvCell($key), $this->csvCell($value)]);
            foreach (($data['breakdown'] ?? []) as $group => $rows) {
                fputcsv($out, []);
                fputcsv($out, [$this->csvCell($group), 'Valeur']);
                foreach ($rows as $row) fputcsv($out, [$this->csvCell($row['label'] ?? ''), $this->csvCell($row['value'] ?? '')]);
            }
            fclose($out);
        }, "logefacile-{$name}-{$from->toDateString()}-{$to->toDateString()}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function csvCell(mixed $value): string
    {
        $text = is_scalar($value) || $value === null ? (string) ($value ?? '') : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return preg_match('/^[\\s]*[=+@\\-]/u', $text) ? "'".$text : $text;
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'report' => ['nullable', 'string', 'in:overview,users,listings,visits,reviews,support'],
            'period' => ['nullable', 'string', 'in:today,7d,30d,90d,12m,month_to_date,previous_month,year_to_date,custom'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'timezone' => ['nullable', 'timezone'],
            'group_by' => ['nullable', 'in:day,week,month'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'format' => ['nullable', 'in:csv'],
            'role' => ['nullable', 'in:owner,seller,tenant,client'],
            'status' => ['nullable', 'string', 'max:40'],
            'property_type' => ['nullable', 'in:apartment,house,studio,villa'],
            'publication_status' => ['nullable', 'in:draft,published'],
            'availability_status' => ['nullable', 'in:available,rented,unavailable'],
            'moderation_status' => ['nullable', 'string', 'max:40'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'listing_id' => ['nullable', 'integer', 'min:1'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);
        $data['timezone'] = $data['timezone'] ?? config('app.timezone', 'UTC');
        $data['page'] = (int) ($data['page'] ?? 1);
        $data['per_page'] = (int) ($data['per_page'] ?? 25);
        return $data;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function period(array $filters): array
    {
        $tz = $filters['timezone'];
        $now = CarbonImmutable::now($tz);
        $period = $filters['period'] ?? (isset($filters['from'], $filters['to']) ? 'custom' : '30d');
        [$start, $end] = match ($period) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            '90d' => [$now->subDays(89)->startOfDay(), $now->endOfDay()],
            '12m' => [$now->subMonths(11)->startOfMonth(), $now->endOfDay()],
            'month_to_date' => [$now->startOfMonth(), $now->endOfDay()],
            'previous_month' => [$now->subMonth()->startOfMonth(), $now->subMonth()->endOfMonth()],
            'year_to_date' => [$now->startOfYear(), $now->endOfDay()],
            default => [CarbonImmutable::parse($filters['from'] ?? $now->subDays(29)->toDateString(), $tz)->startOfDay(), CarbonImmutable::parse($filters['to'] ?? $now->toDateString(), $tz)->endOfDay()],
        };
        abort_if($start->diffInDays($end) > 366, 422, 'La période ne peut pas dépasser 366 jours.');
        return [$start->utc(), $end->utc()];
    }
}
