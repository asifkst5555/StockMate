<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\UserDashboardPreference;
use App\Services\DashboardPreferenceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardPreferenceController extends AppBaseController
{
    public function __construct(private DashboardPreferenceService $preferenceService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $payload = $this->preferenceService->buildPayloadForUser($user);

        return $this->sendResponse($payload, 'Dashboard preferences retrieved successfully.');
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'default_date_range' => ['sometimes', 'string', Rule::in(UserDashboardPreference::ALLOWED_DATE_RANGES)],
            'remember_last_date_range' => ['sometimes', 'boolean'],
            'default_warehouse_id' => ['sometimes', 'nullable'],
            'remember_last_warehouse' => ['sometimes', 'boolean'],
            'auto_refresh_interval' => ['sometimes', 'integer', Rule::in(UserDashboardPreference::ALLOWED_REFRESH_INTERVALS)],
            'compare_previous_period' => ['sometimes', 'boolean'],
            'layout_density' => ['sometimes', 'string', Rule::in(UserDashboardPreference::ALLOWED_LAYOUT_DENSITIES)],
            'visible_widgets' => ['sometimes', 'array'],
            'visible_widgets.*' => ['boolean'],
        ]);

        try {
            $payload = $this->preferenceService->updateForUser($request->user(), $validated);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            return $this->sendError($e->validator->errors()->first(), 422);
        }

        return $this->sendResponse($payload, 'Dashboard preferences updated successfully.');
    }

    public function updateRememberedState(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'preset' => ['sometimes', 'nullable', 'string', 'max:32'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'warehouse_id' => ['sometimes', 'nullable'],
        ]);

        try {
            $payload = $this->preferenceService->updateRememberedState($request->user(), $validated);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            return $this->sendError($e->validator->errors()->first(), 422);
        }

        return $this->sendResponse($payload, 'Dashboard session state updated successfully.');
    }

    public function reset(Request $request): JsonResponse
    {
        $payload = $this->preferenceService->resetForUser($request->user());

        return $this->sendResponse($payload, 'Dashboard preferences reset to defaults successfully.');
    }
}
