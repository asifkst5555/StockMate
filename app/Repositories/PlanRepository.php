<?php

namespace App\Repositories;

use App\Models\Plan;
use Exception;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class PlanRepository
 */
class PlanRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
        'price',
        'created_at',
    ];

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model()
    {
        return Plan::class;
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function storePlan($input)
    {
        try {
            DB::beginTransaction();

            if (isset($input['max_stores']) && !isset($input['no_of_stores'])) {
                $input['no_of_stores'] = (int) $input['max_stores'];
            }

            // Old Assign While Register
            if (isset($input['assign_while_register']) && $input['assign_while_register']) {
                Plan::where('assign_while_register', true)->update(['assign_while_register' => false]);
            }

            $plan = $this->create($input);

            $features = is_array($input['features'] ?? null) ? $input['features'] : [];
            $plan->planFeature()->create([
                'pos_management' => in_array('pos_management', $features),
                'reports' => in_array('reports', $features),
                'emails_support' => in_array('emails_support', $features),
                'sms_support' => in_array('sms_support', $features),
                'inventory_management' => in_array('inventory_management', $features),
                'adjustments' => in_array('adjustments', $features),
                'roles_permission' => in_array('roles_permission', $features),
            ]);

            $limitData = [
                'max_stores' => isset($input['max_stores']) ? (int) $input['max_stores'] : (isset($input['no_of_stores']) ? (int) $input['no_of_stores'] : -1),
                'max_products' => isset($input['max_products']) ? (int) $input['max_products'] : -1,
                'max_customers' => isset($input['max_customers']) ? (int) $input['max_customers'] : -1,
                'max_suppliers' => isset($input['max_suppliers']) ? (int) $input['max_suppliers'] : -1,
                'max_monthly_sales' => isset($input['max_monthly_sales']) ? (int) $input['max_monthly_sales'] : -1,
                'max_users' => isset($input['max_users']) ? (int) $input['max_users'] : -1,
                'max_warehouses' => isset($input['max_warehouses']) ? (int) $input['max_warehouses'] : -1,
            ];
            $plan->limits()->updateOrCreate(['plan_id' => $plan->id], $limitData);

            DB::commit();

            return $plan;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function updatePlan($input, $id)
    {
        try {
            DB::beginTransaction();

            if (isset($input['max_stores']) && !isset($input['no_of_stores'])) {
                $input['no_of_stores'] = (int) $input['max_stores'];
            }

            // Old Assign While Register
            if (isset($input['assign_while_register']) && $input['assign_while_register']) {
                Plan::where('assign_while_register', true)->update(['assign_while_register' => false]);
            }

            $plan = $this->update($input, $id);

            $features = is_array($input['features'] ?? null) ? $input['features'] : [];
            $plan->planFeature()->updateOrCreate(
                ['plan_id' => $plan->id],
                [
                    'pos_management' => in_array('pos_management', $features),
                    'reports' => in_array('reports', $features),
                    'emails_support' => in_array('emails_support', $features),
                    'sms_support' => in_array('sms_support', $features),
                    'inventory_management' => in_array('inventory_management', $features),
                    'adjustments' => in_array('adjustments', $features),
                    'roles_permission' => in_array('roles_permission', $features),
                ]
            );

            $limitData = [
                'max_stores' => isset($input['max_stores']) ? (int) $input['max_stores'] : (isset($input['no_of_stores']) ? (int) $input['no_of_stores'] : ($plan->limits?->max_stores ?? -1)),
                'max_products' => isset($input['max_products']) ? (int) $input['max_products'] : ($plan->limits?->max_products ?? -1),
                'max_customers' => isset($input['max_customers']) ? (int) $input['max_customers'] : ($plan->limits?->max_customers ?? -1),
                'max_suppliers' => isset($input['max_suppliers']) ? (int) $input['max_suppliers'] : ($plan->limits?->max_suppliers ?? -1),
                'max_monthly_sales' => isset($input['max_monthly_sales']) ? (int) $input['max_monthly_sales'] : ($plan->limits?->max_monthly_sales ?? -1),
                'max_users' => isset($input['max_users']) ? (int) $input['max_users'] : ($plan->limits?->max_users ?? -1),
                'max_warehouses' => isset($input['max_warehouses']) ? (int) $input['max_warehouses'] : ($plan->limits?->max_warehouses ?? -1),
            ];
            $plan->limits()->updateOrCreate(['plan_id' => $plan->id], $limitData);

            DB::commit();

            return $plan;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function getPlans($perPage)
    {
        return Plan::with(['currency', 'planFeature', 'limits'])->paginate($perPage);
    }
}
