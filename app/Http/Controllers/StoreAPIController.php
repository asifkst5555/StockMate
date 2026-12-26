<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateStoreRequest;
use App\Http\Requests\UpdateStoreRequest;
use App\Http\Resources\StoreCollection;
use App\Http\Resources\StoreResource;
use App\Models\MultiTenant;
use App\Models\Role;
use Illuminate\Http\Request;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Repositories\StoreRepository;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class StoreAPIController extends AppBaseController
{
    /** @var StoreRepository */
    private $storeRepository;

    public function __construct(StoreRepository $storeRepository)
    {
        $this->storeRepository = $storeRepository;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): StoreCollection
    {
        $perPage = getPageSize($request);
        $userStores = UserStore::where('user_id', auth()->id())->pluck('store_id')->toArray();
        if (!empty($userStores)) {
            $stores = $this->storeRepository->whereIn('id', $userStores)->paginate($perPage);
        } else {
            $stores = $this->storeRepository->where('user_id', auth()->id())->paginate($perPage);
        }        
         
        StoreResource::usingWithCollection();

        return new StoreCollection($stores);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CreateStoreRequest $request)
    {
        /** @var User $user */
        $user = Auth::user();

        // Only Store Admin owners may create branch stores under their own tenant account
        if (! $user || ! $user->hasRole(Role::ADMIN)) {
            return $this->sendError('You are not authorized to create stores.', 403);
        }

        $limitSummary = app(\App\Services\StoreLimitService::class)->getStoreLimitSummary($user);
        if (! $limitSummary['can_create_store']) {
            return $this->sendError('Store limit reached for your current subscription plan.', 403);
        }

        app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
            $user,
            \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_STORES
        );

        $input = $request->only(array_merge(['name', 'remove_logo'], Store::PROFILE_FIELDS));
        if ($request->hasFile('logo')) {
            $input['logo'] = $request->file('logo');
        } elseif ($request->hasFile('store_logo')) {
            $input['store_logo'] = $request->file('store_logo');
        }

        $store = $this->storeRepository->store($input);

        return new StoreResource($store);
    }

    /**
     * Verify the authenticated user owns or is assigned to the given store.
     */
    private function authorizeStoreAccess(Store $store, bool $requireOwner = false): ?\Illuminate\Http\JsonResponse
    {
        /** @var User|null $user */
        $user = auth()->user();
        $userId = $user?->id;

        if ($user && $user->hasRole(Role::SUPER_ADMIN)) {
            return null;
        }

        if ((int) $store->user_id === (int) $userId) {
            return null;
        }

        if (! $requireOwner) {
            $isAssigned = UserStore::where('user_id', $userId)
                ->where('store_id', $store->id)
                ->exists();
            if ($isAssigned) {
                return null;
            }
        }

        return $this->sendError('Unauthorized access to this store.', 403);
    }

    /**
     * Display the specified resource.
     */
    public function show(Store $store)
    {
        if ($error = $this->authorizeStoreAccess($store)) {
            return $error;
        }

        if (! $store->status) {
            return $this->sendError('This store is currently disabled.', 403);
        }

        Session::put('active_store', $store->id);

        return new StoreResource($store);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateStoreRequest $request, Store $store)
    {
        if ($error = $this->authorizeStoreAccess($store, true)) {
            return $error;
        }

        $input = $request->only(array_merge(['name', 'remove_logo'], Store::PROFILE_FIELDS));
        if ($request->hasFile('logo')) {
            $input['logo'] = $request->file('logo');
        } elseif ($request->hasFile('store_logo')) {
            $input['store_logo'] = $request->file('store_logo');
        }

        $store = $this->storeRepository->updateStore($input, $store->id);

        return new StoreResource($store);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Store $store)
    {
        if ($error = $this->authorizeStoreAccess($store, true)) {
            return $error;
        }

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'store',
                $store->id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function changeStore(Store $store)
    {
        if ($error = $this->authorizeStoreAccess($store)) {
            return $error;
        }

        // P0-D (SEC-06): Prevent switching into disabled stores or stores owned by a suspended Store Admin
        if (! $store->status) {
            return $this->sendError('Cannot switch to a disabled store.', 403);
        }

        $owner = User::withoutGlobalScopes()->find($store->user_id);
        if ($owner && ! $owner->status) {
            return $this->sendError('Cannot switch to a store belonging to a suspended account.', 403);
        }

        /** @var User|null $actor */
        $actor = auth()->user();
        if ($actor && ! $actor->hasRole(Role::SUPER_ADMIN)) {
            $resolvedTargetRole = app(\App\Services\Rbac\RoleResolutionService::class)->resolveEffectiveRole($actor, $store);
            if (! $resolvedTargetRole['has_role']) {
                return $this->sendError('You do not have an active role assigned for the selected store.', 403);
            }
        }

        try {
            User::withoutGlobalScopes()->whereKey(auth()->id())->update(['tenant_id' => $store->tenant_id]);

            return $this->sendSuccess(__('messages.success.active_store_changed'));
        } catch (Exception $exception) {
            return $this->sendError($exception->getMessage());
        }
    }

    public function changeStatus(Store $store)
    {
        if ($error = $this->authorizeStoreAccess($store, true)) {
            return $error;
        }

        try {
            if ($store->user == null) {
                return $this->sendError(__('messages.error.cannot_change_store_status'));
            }

            if ($store->tenant_id == $store->user->tenant_id) {
                return $this->sendError(__('messages.error.cannot_deactivate_active_store'));
            }

            if ($store->status) {
                $userStore = UserStore::where('store_id', $store->id)->exists();
                if ($userStore) {
                    return $this->sendError(__('messages.error.cannot_disable_already_assigned_store'));
                }
            } else {
                $storeLimitService = app(\App\Services\StoreLimitService::class);
                if (! $storeLimitService->canActivateAdditionalStore($store->user)) {
                    return $this->sendError(__('messages.error.cannot_activate_store_plan_limit'));
                }
            }

            $store->status = !$store->status;
            $store->save();

            return $this->sendSuccess(__('messages.success.store_status_changed'));
        } catch (Exception $exception) {
            return $this->sendError($exception->getMessage());
        }
    }
}
