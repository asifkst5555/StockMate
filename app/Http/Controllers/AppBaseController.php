<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Utils\ResponseUtil;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;

/**
 * @SWG\Swagger(
 *   basePath="/api/v1",
 *
 *   @SWG\Info(
 *     title="Laravel Generator APIs",
 *     version="1.0.0",
 *   )
 * )
 * This class should be parent class for other API controllers
 * Class AppBaseController
 */
class AppBaseController extends Controller
{
    public function sendResponse($result, $message): JsonResponse
    {
        return Response::json(ResponseUtil::makeResponse($message, $result));
    }

    public function sendError($error, $code = 422): JsonResponse
    {
        return Response::json(ResponseUtil::makeError($error), $code);
    }

    public function sendSuccess($message): JsonResponse
    {
        return Response::json([
            'success' => true,
            'message' => $message,
        ], 200);
    }

    /**
     * Enforce granular module permissions (`view_*`, `create_*`, `edit_*`, `delete_*`)
     * for non-admin sub-users while preserving Store Admin / Super Admin and legacy
     * read-only `manage_*` compatibility when no granular permissions exist.
     *
     * @throws AuthorizationException
     */
    protected function authorizeModuleAction(string $module, string $action): void
    {
        $user = auth()->user();
        if (! $user) {
            throw new AuthorizationException('Unauthenticated.');
        }

        if ($user->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
            return;
        }

        if ($user->can("{$action}_{$module}")) {
            return;
        }

        if ($action === 'view' && $user->can("manage_{$module}")) {
            $hasAnyGranular = $user->hasAnyPermission([
                "view_{$module}",
                "create_{$module}",
                "edit_{$module}",
                "delete_{$module}",
            ]);
            if (! $hasAnyGranular) {
                return;
            }
        }

        throw new AuthorizationException('User does not have the right permission.');
    }

    /**
     * Apply explicit Active / Archived / All filtering on master list queries
     * without adding global scopes that would break historical reports.
     */
    protected function applyMasterLifecycleFilter($query, Request $request, string $table, string $flagColumn = 'is_active'): void
    {
        if (! Schema::hasColumn($table, $flagColumn)) {
            return;
        }

        $filter = strtolower(trim((string) $request->get('lifecycle_filter', '')));
        if ($filter === '' && filter_var($request->get('include_archived'), FILTER_VALIDATE_BOOLEAN)) {
            $filter = 'all';
        }
        if ($filter === '') {
            $filter = 'active';
        }

        if ($filter === 'archived') {
            $query->where($table . '.' . $flagColumn, false);
        } elseif ($filter === 'active') {
            $query->where(function ($q) use ($table, $flagColumn) {
                $q->where($table . '.' . $flagColumn, true)
                    ->orWhereNull($table . '.' . $flagColumn);
            });
        }
    }

    /**
     * Apply explicit Posted / Voided / Reversed / All filtering on transaction list queries.
     */
    protected function applyTransactionLifecycleFilter($query, Request $request, string $table): void
    {
        if (! Schema::hasColumn($table, 'lifecycle_state')) {
            return;
        }

        $filter = strtolower(trim((string) $request->get('lifecycle_filter', 'all')));
        if (in_array($filter, ['posted', 'voided', 'reversed', 'draft', 'pending_approval'], true)) {
            if ($filter === 'posted') {
                $query->where(function ($q) use ($table) {
                    $q->where($table . '.lifecycle_state', 'posted')
                        ->orWhereNull($table . '.lifecycle_state');
                });
            } else {
                $query->where($table . '.lifecycle_state', $filter);
            }
        } elseif ($filter === 'active') {
            $query->where(function ($q) use ($table) {
                $q->whereNotIn($table . '.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull($table . '.lifecycle_state');
            });
        }
    }
}
