<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecureFileController extends AppBaseController
{
    private const DOWNLOAD_PERMISSIONS = [
        'manage_reports',
        'export_custom_reports',
        'view_operational_reports',
        'view_sales_reports',
        'view_profit_loss_reports',
        'view_cost_margin_reports',
        'view_stock_valuation_reports',
        'view_warehouse_valuation_reports',
        'view_customer_supplier_reports',
        'view_sale',
        'manage_sale',
        'view_pos_screen',
        'manage_pos_screen',
        'view_purchase',
        'manage_purchase',
        'view_quotations',
        'manage_quotations',
        'view_sale_return',
        'manage_sale_return',
        'view_purchase_return',
        'manage_purchase_return',
        'view_transfers',
        'manage_transfers',
        'view_expenses',
        'manage_expenses',
        'view_products',
        'manage_products',
        'view_customers',
        'manage_customers',
        'view_suppliers',
        'manage_suppliers',
        'manage_setting',
        'manage_store_backups',
    ];

    private const ALLOWED_EXTENSIONS = [
        'pdf',
        'xlsx',
        'xls',
        'csv',
        'png',
        'jpg',
        'jpeg',
        'webp',
        'txt',
    ];

    /**
     * Stream a tenant-isolated private document from storage/app/private (outside public_html).
     */
    public function download(Request $request, string $path): StreamedResponse|JsonResponse
    {
        // Reject raw null bytes or encoded traversal before and after iterative URL decoding
        $decoded = $path;
        for ($i = 0; $i < 3; $i++) {
            if (
                str_contains($decoded, "\0")
                || str_contains($decoded, '..')
                || str_contains($decoded, '\\')
            ) {
                return response()->json(['success' => false, 'message' => 'Invalid file path.'], 403);
            }
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }

        $normalizedPath = ltrim($decoded, '/');
        if (
            $normalizedPath === ''
            || str_contains($normalizedPath, "\0")
            || str_contains($normalizedPath, '..')
            || str_contains($normalizedPath, '\\')
            || ! preg_match('#^[A-Za-z0-9/_\.\-]+$#', $normalizedPath)
        ) {
            return response()->json(['success' => false, 'message' => 'Invalid file path.'], 403);
        }

        $user = Auth::user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);
        $tenantId = $user->tenant_id;

        if ($isSuperAdmin) {
            // Super Admins may access global/ exports or their active tenant prefix
            if (! str_starts_with($normalizedPath, 'global/') && (! $tenantId || ! str_starts_with($normalizedPath, $tenantId . '/'))) {
                return response()->json(['success' => false, 'message' => 'Unauthorized file access.'], 403);
            }
        } else {
            if (! $user->hasAnyPermission(self::DOWNLOAD_PERMISSIONS)) {
                return response()->json(['success' => false, 'message' => 'Unauthorized file access.'], 403);
            }

            if (! $tenantId || ! str_starts_with($normalizedPath, $tenantId . '/')) {
                return response()->json(['success' => false, 'message' => 'Unauthorized file access.'], 403);
            }
        }

        $extension = strtolower(pathinfo($normalizedPath, PATHINFO_EXTENSION));
        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            return response()->json(['success' => false, 'message' => 'File type is not permitted for download.'], 403);
        }

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        if (! $disk->exists($normalizedPath)) {
            return response()->json(['success' => false, 'message' => 'File not found.'], 404);
        }

        // Verify resolved realpath stays strictly inside the private storage root
        $rootReal = realpath($disk->path(''));
        $fileReal = realpath($disk->path($normalizedPath));
        if ($rootReal === false || $fileReal === false || ! str_starts_with($fileReal, $rootReal . DIRECTORY_SEPARATOR)) {
            return response()->json(['success' => false, 'message' => 'Invalid file location.'], 403);
        }

        return $disk->download($normalizedPath, basename($normalizedPath), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
