<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Exports\Admin\AdminReportDataExport;
use App\Models\Admin\Setting;
use App\Models\Admin\AdminLog;
use App\Http\Requests\Api\Admin\AdminReportRequest;
use App\Services\Admin\AdminReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;

class AdminReportController extends Controller
{
    public function __construct(private readonly AdminReportService $reportService)
    {
    }

    public function overview(AdminReportRequest $request)
    {
        $actor = $request->user();
        $domains = [
            'users' => 'admin.users.view',
            'listings' => 'admin.listings.view',
            'visits' => 'admin.visits.view',
            'reviews' => 'admin.listing_reviews.view',
            'support' => 'admin.support.view',
        ];
        $reports = [];
        $period = null;
        foreach ($domains as $domain => $permission) {
            if ($actor->isAdmin() || $actor->hasPermission($permission)) {
                $report = $this->reportService->generate($domain, $request->validated(), false, false);
                $reports[$domain] = $report['summary'];
                $period ??= $report['period'];
            }
        }

        AdminLog::log($actor, 'view_report_overview', 'reports', 'Consultation de la vue générale des rapports immobiliers.', null, [
            'domains' => array_keys($reports),
            'period' => $request->validated()['period'],
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'reports' => $reports,
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function users(AdminReportRequest $request)
    {
        return $this->reportResponseForDomain('users', $request);
    }

    public function listings(AdminReportRequest $request)
    {
        return $this->reportResponseForDomain('listings', $request);
    }

    public function visits(AdminReportRequest $request)
    {
        return $this->reportResponseForDomain('visits', $request);
    }

    public function reviews(AdminReportRequest $request)
    {
        return $this->reportResponseForDomain('reviews', $request);
    }

    public function support(AdminReportRequest $request)
    {
        return $this->reportResponseForDomain('support', $request);
    }

    public function export(AdminReportRequest $request, string $domain)
    {
        $domainPermissions = [
            'users' => 'admin.users.view',
            'listings' => 'admin.listings.view',
            'visits' => 'admin.visits.view',
            'reviews' => 'admin.listing_reviews.view',
            'support' => 'admin.support.view',
        ];
        abort_unless(isset($domainPermissions[$domain]), 404);

        $actor = $request->user();
        abort_unless(
            $actor->isAdmin() || $actor->hasPermission($domainPermissions[$domain]),
            403,
        );

        $data = $this->reportService->generate($domain, $request->validated(), false);
        AdminLog::log($actor, 'export_report', 'reports', 'Export du rapport immobilier ' . $domain . '.', null, [
            'domain' => $domain,
            'format' => $request->validated()['format'] ?? 'csv',
            'period' => $data['period'],
            'filters' => array_intersect_key($request->validated(), array_flip(['role', 'status', 'neighborhood', 'property_type', 'availability_status', 'moderation_status', 'listing_id', 'rating', 'category', 'priority'])),
        ]);
        $rows = $this->exportRows($data);
        $format = $request->validated()['format'] ?? 'csv';
        $filename = 'logefacile-' . $domain . '-' . now()->format('Ymd-His');

        if ($format === 'xlsx') {
            return Excel::download(
                new AdminReportDataExport($rows),
                $filename . '.xlsx',
            );
        }

        if ($format === 'pdf') {
            return Pdf::loadView('admin.reports.export', [
                'domainLabel' => ucfirst($domain),
                'period' => $data['period'],
                'generatedAt' => $data['generated_at'],
                'rows' => $rows,
            ])->setPaper('a4', 'portrait')->download($filename . '.pdf');
        }

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }
            fputcsv($output, ['Type', 'Indicateur', 'Valeur'], ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($output, array_map(
                    fn ($value) => $this->safeSpreadsheetValue($value),
                    $row,
                ), ',', '"', '');
            }
            fclose($output);
        }, $filename . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function exportRows(array $data): array
    {
        $rows = [];
        foreach ($data['summary'] as $key => $value) {
            $rows[] = ['Synthèse', (string) $key, $value];
        }
        foreach (($data['comparison']['metrics'] ?? []) as $metric => $values) {
            $rows[] = ['Comparaison actuelle', (string) $metric, $values['current'] ?? 0];
            $rows[] = ['Comparaison précédente', (string) $metric, $values['previous'] ?? 0];
            $rows[] = ['Variation (%)', (string) $metric, $values['change_percent'] ?? 'Non calculable'];
        }
        foreach ($data['series'] as $point) {
            $rows[] = ['Évolution', (string) ($point['period'] ?? ''), $point['value'] ?? 0];
        }
        foreach ($data['breakdown'] as $section => $items) {
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                if (is_array($item)) {
                    $rows[] = [
                        (string) $section,
                        (string) ($item['label'] ?? 'Non renseigné'),
                        $item['value'] ?? 0,
                    ];
                }
            }
        }
        foreach ($data['definitions'] as $key => $definition) {
            $rows[] = ['Définition', (string) $key, (string) $definition];
        }
        foreach ($data['unavailable_metrics'] as $key => $reason) {
            $rows[] = ['Indisponible', (string) $key, (string) $reason];
        }

        return array_map(
            fn (array $row) => array_map(fn ($value) => $this->safeSpreadsheetValue($value), $row),
            $rows,
        );
    }

    private function safeSpreadsheetValue(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        return preg_match('/^\\s*[=+@\\-]/u', $value) === 1
            ? "'" . $value
            : $value;
    }

    private function reportResponseForDomain(string $domain, AdminReportRequest $request)
    {
        AdminLog::log($request->user(), 'view_report', 'reports', 'Consultation du rapport immobilier ' . $domain . '.', null, [
            'domain' => $domain,
            'period' => $request->validated()['period'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->reportService->generate($domain, $request->validated()),
        ]);
    }

    public function sellers(Request $request)
    {
        $filters = $this->filters($request);
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('users', 'users.id', '=', 'order_items.seller_id')
            ->leftJoin('seller_profiles', 'seller_profiles.user_id', '=', 'users.id')
            ->whereNotNull('order_items.seller_id')
            ->whereIn('orders.payment_status', ['paid', 'partially_refunded'])
            ->whereNull('orders.deleted_at')
            ->whereBetween('orders.created_at', [$filters['start'] . ' 00:00:00', $filters['end'] . ' 23:59:59'])
            ->when($filters['currency'], fn ($query) => $query->where('orders.currency', $filters['currency']))
            ->select([
                'users.id as seller_id',
                'users.name as seller_name',
                'seller_profiles.shop_name',
            ])
            ->selectRaw('COUNT(DISTINCT orders.id) as paid_orders')
            ->selectRaw('SUM(order_items.quantity) as items_sold')
            ->selectRaw('SUM(order_items.total_price) as gross_sales')
            ->selectRaw("SUM(CASE WHEN order_items.item_status = 'returned' THEN order_items.quantity ELSE 0 END) as returned_items")
            ->groupBy('users.id', 'users.name', 'seller_profiles.shop_name')
            ->orderByDesc('gross_sales')
            ->paginate($filters['per_page']);

        return $this->reportResponse($rows, $filters, [
            'amount_basis' => 'paid and partially refunded order item totals by order creation date; gross before refunds',
            'commission_and_payouts' => 'not included; seller ledger completeness is not established',
        ]);
    }

    public function products(Request $request)
    {
        $filters = $this->filters($request);
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
            ->leftJoin('seller_profiles', 'seller_profiles.user_id', '=', 'order_items.seller_id')
            ->whereIn('orders.payment_status', ['paid', 'partially_refunded'])
            ->whereNull('orders.deleted_at')
            ->whereBetween('orders.created_at', [$filters['start'] . ' 00:00:00', $filters['end'] . ' 23:59:59'])
            ->when($filters['currency'], fn ($query) => $query->where('orders.currency', $filters['currency']))
            ->select('order_items.product_id')
            ->selectRaw('COALESCE(products.name, order_items.product_name) as product_name')
            ->selectRaw('COALESCE(seller_profiles.shop_name, ?) as seller_name', ['ShopPro'])
            ->selectRaw('SUM(order_items.quantity) as items_sold')
            ->selectRaw('SUM(order_items.total_price) as gross_sales')
            ->selectRaw("SUM(CASE WHEN order_items.item_status = 'returned' THEN order_items.quantity ELSE 0 END) as returned_items")
            ->groupBy('order_items.product_id', 'products.name', 'order_items.product_name', 'seller_profiles.shop_name')
            ->orderByDesc('items_sold')
            ->paginate($filters['per_page']);

        return $this->reportResponse($rows, $filters, [
            'amount_basis' => 'paid and partially refunded order item totals by order creation date; gross before refunds',
            'product_views_and_ratings' => 'not included in this period report',
        ]);
    }

    public function customers(Request $request)
    {
        $filters = $this->filters($request);
        $period = [$filters['start'] . ' 00:00:00', $filters['end'] . ' 23:59:59'];
        $customerOrders = DB::table('orders')
            ->join('role_user', 'role_user.user_id', '=', 'orders.user_id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.name', 'client')
            ->whereIn('orders.payment_status', ['paid', 'partially_refunded'])
            ->whereNull('orders.deleted_at')
            ->whereBetween('orders.created_at', $period)
            ->when($filters['currency'], fn ($query) => $query->where('currency', $filters['currency']))
            ->select('orders.user_id as user_id')
            ->selectRaw('COUNT(*) as paid_orders')
            ->selectRaw('SUM(total) as paid_order_total')
            ->groupBy('orders.user_id');
        $aggregates = DB::query()->fromSub($customerOrders, 'customer_orders')
            ->selectRaw('COUNT(*) as active_customers')
            ->selectRaw('SUM(CASE WHEN paid_orders > 1 THEN 1 ELSE 0 END) as repeat_customers')
            ->selectRaw('SUM(paid_order_total) as customer_order_total')
            ->first();

        $newCustomers = DB::table('users')
            ->join('role_user', 'role_user.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.name', 'client')
            ->whereNull('users.deleted_at')
            ->whereBetween('users.created_at', $period)
            ->distinct()
            ->count('users.id');

        $totalCustomers = DB::table('users')
            ->join('role_user', 'role_user.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->where('roles.name', 'client')
            ->whereNull('users.deleted_at')
            ->distinct()
            ->count('users.id');

        $activeCustomers = (int) ($aggregates->active_customers ?? 0);
        $repeatCustomers = (int) ($aggregates->repeat_customers ?? 0);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => ['start_date' => $filters['start'], 'end_date' => $filters['end']],
                'currency' => $filters['currency'] ?? 'all',
                'total_customers' => $totalCustomers,
                'new_customers' => $newCustomers,
                'active_customers' => $activeCustomers,
                'repeat_customers' => $repeatCustomers,
                'repeat_customer_rate' => $activeCustomers > 0
                    ? round(($repeatCustomers / $activeCustomers) * 100, 2)
                    : 0,
                'paid_order_value' => (float) ($aggregates->customer_order_total ?? 0),
                'basis' => 'customer counts include users with the client role; active and repeat buyers have paid or partially refunded orders created during the period; order value is gross before refunds',
            ],
        ]);
    }

    public function operations(Request $request)
    {
        $filters = $this->filters($request);
        $orders = DB::table('orders')
            ->whereNull('deleted_at')
            ->whereBetween('created_at', [$filters['start'] . ' 00:00:00', $filters['end'] . ' 23:59:59']);
        $tickets = DB::table('support_tickets');

        return response()->json([
            'success' => true,
            'data' => [
                'period' => ['start_date' => $filters['start'], 'end_date' => $filters['end']],
                'pending_orders' => (clone $orders)->whereIn('status', ['pending', 'confirmed', 'processing'])->count(),
                'overdue_deliveries' => (clone $orders)
                    ->whereNotNull('estimated_delivery_date')
                    ->whereDate('estimated_delivery_date', '<', now()->toDateString())
                    ->whereNotIn('status', ['delivered', 'cancelled', 'refunded'])
                    ->count(),
                'open_support_tickets' => $tickets->whereIn('status', ['open', 'reopened'])->count(),
                'pending_kyc_submissions' => DB::table('seller_kyc_submissions')
                    ->where('status', 'pending')
                    ->count(),
                'basis' => 'pending and overdue orders are filtered by order creation date; support and KYC counts are current snapshots',
                'captured_at' => now()->toIso8601String(),
            ],
        ]);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3,10}$/'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $start = $data['start_date'] ?? now()->subDays(30)->toDateString();
        $end = $data['end_date'] ?? now()->toDateString();
        if (Carbon::parse($start)->diffInDays(Carbon::parse($end)) > 366) {
            abort(422, 'La période du rapport ne peut pas dépasser 366 jours.');
        }

        return [
            'start' => $start,
            'end' => $end,
            'currency' => $data['currency'] ?? Setting::get('default_currency', 'FCFA'),
            'per_page' => $data['per_page'] ?? 25,
        ];
    }

    private function reportResponse($rows, array $filters, array $meta = [])
    {
        return response()->json([
            'success' => true,
            'data' => [
                'period' => ['start_date' => $filters['start'], 'end_date' => $filters['end']],
                'currency' => $filters['currency'] ?? 'all',
                'meta' => $meta,
                'rows' => $rows,
            ],
        ]);
    }
}
