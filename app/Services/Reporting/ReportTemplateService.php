<?php

namespace App\Services\Reporting;

use App\Models\ReportTemplate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ReportTemplateService
{
    public function __construct(private ReportAuthorizationService $authService)
    {
    }

    public function listForUser(User $actor, int $storeId): Collection
    {
        $store = $this->authService->assertUserBelongsToStore($actor, $storeId);

        return ReportTemplate::withoutGlobalScope('tenant')
            ->where('tenant_id', $store->tenant_id)
            ->where('store_id', $store->id)
            ->where(function ($q) use ($actor) {
                $q->where('visibility', ReportTemplate::VISIBILITY_STORE_SHARED)
                    ->orWhere('user_id', $actor->id);
            })
            ->orderByDesc('id')
            ->get();
    }

    public function create(User $actor, int $storeId, string $name, string $module, array $config, string $visibility = ReportTemplate::VISIBILITY_PRIVATE): ReportTemplate
    {
        $store = $this->authService->assertUserBelongsToStore($actor, $storeId);
        if (! ReportModuleRegistry::isValidModule($module)) {
            throw new UnprocessableEntityHttpException("Invalid report module: {$module}");
        }
        if (! in_array($visibility, [ReportTemplate::VISIBILITY_PRIVATE, ReportTemplate::VISIBILITY_STORE_SHARED], true)) {
            throw new UnprocessableEntityHttpException("Invalid template visibility: {$visibility}");
        }

        return ReportTemplate::create([
            'tenant_id' => $store->tenant_id,
            'store_id' => $store->id,
            'user_id' => $actor->id,
            'name' => trim($name),
            'module' => $module,
            'config_json' => $config,
            'visibility' => $visibility,
        ]);
    }

    public function update(ReportTemplate $template, User $actor, array $data): ReportTemplate
    {
        if (! $this->authService->canModifyTemplate($template, $actor)) {
            throw new AuthorizationException('You are not authorized to modify this report template.');
        }

        $updates = [];
        if (isset($data['name'])) {
            $updates['name'] = trim((string) $data['name']);
        }
        if (isset($data['config_json']) && is_array($data['config_json'])) {
            $updates['config_json'] = $data['config_json'];
        }
        if (isset($data['visibility']) && in_array($data['visibility'], [ReportTemplate::VISIBILITY_PRIVATE, ReportTemplate::VISIBILITY_STORE_SHARED], true)) {
            $updates['visibility'] = $data['visibility'];
        }

        $template->update($updates);

        return $template->fresh();
    }

    public function duplicate(ReportTemplate $template, User $actor, ?string $newName = null): ReportTemplate
    {
        if (! $this->authService->canViewTemplate($template, $actor)) {
            throw new AuthorizationException('You are not authorized to duplicate this report template.');
        }

        return ReportTemplate::create([
            'tenant_id' => $template->tenant_id,
            'store_id' => $template->store_id,
            'user_id' => $actor->id,
            'name' => $newName ? trim($newName) : ($template->name . ' (Copy)'),
            'module' => $template->module,
            'config_json' => $template->config_json,
            'visibility' => ReportTemplate::VISIBILITY_PRIVATE,
        ]);
    }

    public function delete(ReportTemplate $template, User $actor): void
    {
        if (! $this->authService->canModifyTemplate($template, $actor)) {
            throw new AuthorizationException('You are not authorized to delete this report template.');
        }

        $template->delete();
    }
}
