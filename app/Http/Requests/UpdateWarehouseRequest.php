<?php

namespace App\Http\Requests;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/**
 * Class UpdateWarehouseRequest
 */
class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return string[]
     */
    public function rules(): array
    {
        $rules = Warehouse::rules();
        $tenantId = Auth::user()?->tenant_id;
        $warehouseId = $this->route('warehouse');
        $rules['name'] = 'required|unique:warehouses,name,' . $warehouseId . ',id,tenant_id,' . $tenantId;
        $rules['code'] = 'nullable|string|max:50|unique:warehouses,code,' . $warehouseId . ',id,tenant_id,' . $tenantId;
        $rules['email'] = 'nullable|email|unique:warehouses,email,' . $warehouseId . ',id,tenant_id,' . $tenantId;
        $rules['pos_enabled'] = ['sometimes', 'boolean'];
        $rules['status'] = ['sometimes', 'boolean'];

        return $rules;
    }
}
