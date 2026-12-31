<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Role;
use App\Services\Documents\DocumentDataService;
use App\Services\PlanFeatureService;
use App\Services\ProtectedExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class UniversalDocumentController extends AppBaseController
{
    private const PERMISSION_MAP = [
        'sale' => ['view_sale', 'manage_sale', 'view_pos_screen', 'manage_pos_screen', 'view_sales_reports', 'manage_reports'],
        'purchase' => ['manage_purchase', 'manage_reports'],
        'quotation' => ['manage_quotations', 'manage_reports'],
        'sale_return' => ['manage_sale_return', 'manage_reports'],
        'purchase_return' => ['manage_purchase_return', 'manage_reports'],
        'transfer' => ['manage_transfers', 'manage_reports'],
        'expense' => ['manage_expenses', 'manage_reports'],
        'report' => [
            'manage_reports',
            'export_custom_reports',
            'view_operational_reports',
            'view_sales_reports',
            'view_profit_loss_reports',
            'view_cost_margin_reports',
            'view_stock_valuation_reports',
            'view_warehouse_valuation_reports',
            'view_customer_supplier_reports',
        ],
    ];

    public function generatePdf(Request $request, DocumentDataService $documentService): JsonResponse
    {
        $validated = $request->validate([
            'document_type' => 'required|string|in:sale,purchase,quotation,sale_return,purchase_return,transfer,expense,report',
            'document_id' => 'nullable|integer|min:1',
            'store_id' => 'nullable|integer|min:1',
            'format' => 'nullable|string|in:a4,80mm,58mm',
            'document_data' => 'nullable|array',
            'include_denominations' => 'nullable|boolean',
        ]);

        $user = Auth::user();
        $type = $validated['document_type'];
        $allowedPermissions = self::PERMISSION_MAP[$type] ?? [];

        if (! $user->hasRole(Role::SUPER_ADMIN) && ! $user->hasAnyPermission($allowedPermissions)) {
            return $this->sendError('Unauthorized to export this document type.', 403);
        }

        if (
            $type === 'report'
            && ! $user->hasRole(Role::SUPER_ADMIN)
            && Schema::hasTable('subscriptions')
            && Schema::hasTable('plans')
            && Schema::hasTable('plan_features')
            && ! app(PlanFeatureService::class)->hasFeature($user, 'reports')
        ) {
            return $this->sendError('Your current subscription plan does not include access to reports.', 403);
        }

        $doc = $documentService->resolve(
            $type,
            $validated['document_id'] ?? null,
            $validated['document_data'] ?? null,
            $user,
            $validated['store_id'] ?? null
        );

        $format = $validated['format'] ?? 'a4';
        $config = match ($format) {
            '58mm' => ['paper' => [0, 0, 164.4, 620], 'mpdf' => ['format' => [58, 220], 'margin_left' => 3, 'margin_right' => 3, 'margin_top' => 4, 'margin_bottom' => 4]],
            '80mm' => ['paper' => [0, 0, 226.77, 720], 'mpdf' => ['format' => [80, 250], 'margin_left' => 4, 'margin_right' => 4, 'margin_top' => 4, 'margin_bottom' => 4]],
            default => ['paper' => 'a4', 'orientation' => 'portrait', 'mpdf' => ['format' => 'A4']],
        };

        $pdfContent = generatePDF('pdf.universal-document-pdf', [
            'doc' => $doc,
            'format' => $format,
        ], $config);

        $slug = preg_replace('/[^A-Za-z0-9\-_]/', '-', (string) ($doc['reference'] ?: ($validated['document_id'] ?? 'report')));
        $pdfUrl = ProtectedExportService::storePdf("Doc-{$type}-{$slug}-{$format}", $pdfContent);

        return $this->sendResponse(['pdf_url' => $pdfUrl], 'PDF generated successfully.');
    }
}
