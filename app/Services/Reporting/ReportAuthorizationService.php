<?php

namespace App\Services\Reporting;

use App\Models\ExportJob;
use App\Models\Product;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Auth\Access\AuthorizationException;

class ReportAuthorizationService
{
    /**
     * Assert that the user belongs to the target store and tenant.
     *
     * @throws AuthorizationException
     */
    public function assertUserBelongsToStore(User $user, int $storeId): Store
    {
        $store = Store::withoutGlobalScope('tenant')->find($storeId);
        if (! $store) {
            throw new AuthorizationException('Store not found.');
        }

        if (! $user->hasRole(Role::SUPER_ADMIN)) {
            if ((string) $store->tenant_id !== (string) $user->tenant_id) {
                throw new AuthorizationException('Cross-tenant store access denied.');
            }

            $hasMembership = UserStore::where('user_id', $user->id)
                ->where('store_id', $store->id)
                ->exists();

            if (! $hasMembership && (int) $store->user_id !== (int) $user->id) {
                throw new AuthorizationException('User does not belong to the requested store.');
            }
        }

        return $store;
    }

    /**
     * Check whether the user may view/execute a saved report template.
     */
    public function canViewTemplate(ReportTemplate $template, User $user): bool
    {
        if (! $user->hasRole(Role::SUPER_ADMIN) && (string) $template->tenant_id !== (string) $user->tenant_id) {
            return false;
        }

        if (! $this->userHasStoreAccess($user, (int) $template->store_id, (string) $template->tenant_id)) {
            return false;
        }

        if ($template->visibility === ReportTemplate::VISIBILITY_STORE_SHARED) {
            return true;
        }

        return (int) $template->user_id === (int) $user->id;
    }

    /**
     * Check whether the user may edit/rename/delete a saved report template.
     */
    public function canModifyTemplate(ReportTemplate $template, User $user): bool
    {
        if (! $this->canViewTemplate($template, $user)) {
            return false;
        }

        if ((int) $template->user_id === (int) $user->id) {
            return true;
        }

        return $user->hasRole([Role::SUPER_ADMIN, Role::ADMIN]);
    }

    /**
     * Revalidate tenant, store membership, ownership/permissions, expiry, and cost RBAC for export download.
     */
    public function canDownloadExport(ExportJob $exportJob, User $user): bool
    {
        if ($exportJob->status !== ExportJob::STATUS_COMPLETED) {
            return false;
        }

        if ($exportJob->expires_at && $exportJob->expires_at->isPast()) {
            return false;
        }

        if (! $user->hasRole(Role::SUPER_ADMIN) && (string) $exportJob->tenant_id !== (string) $user->tenant_id) {
            return false;
        }

        if (! $this->userHasStoreAccess($user, (int) $exportJob->store_id, (string) $exportJob->tenant_id)) {
            return false;
        }

        $isOwnerOrAdmin = (int) $exportJob->user_id === (int) $user->id
            || $user->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $user->can('manage_reports');

        if (! $isOwnerOrAdmin) {
            return false;
        }

        // Revalidate field-level cost/profit permissions
        $config = $exportJob->config_json ?? [];
        $requestedFields = array_merge(
            (array) ($config['columns'] ?? []),
            (array) ($config['metrics'] ?? [])
        );

        foreach ($requestedFields as $fieldOrMetric) {
            $allowedAsField = ReportModuleRegistry::isFieldAllowedForUser($exportJob->module, (string) $fieldOrMetric, $user);
            $allowedAsMetric = ReportModuleRegistry::isMetricAllowedForUser($exportJob->module, (string) $fieldOrMetric, $user);
            if (! $allowedAsField && ! $allowedAsMetric) {
                return false;
            }
        }

        if (! empty($config['includes_cost']) && ! Product::canViewProductCost($user)) {
            return false;
        }

        return true;
    }

    private function userHasStoreAccess(User $user, int $storeId, string $tenantId): bool
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        $store = Store::withoutGlobalScope('tenant')->find($storeId);
        if (! $store || (string) $store->tenant_id !== $tenantId) {
            return false;
        }

        if ((int) $store->user_id === (int) $user->id) {
            return true;
        }

        return UserStore::where('user_id', $user->id)
            ->where('store_id', $storeId)
            ->exists();
    }
}
