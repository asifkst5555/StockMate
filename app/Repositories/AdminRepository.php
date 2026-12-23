<?php

namespace App\Repositories;

use App\Models\BaseUnit;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\MailTemplate;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class AdminRepository
 */
class AdminRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'region',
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
        return User::class;
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function storeAdmin($input)
    {
        try {
            DB::beginTransaction();
            $input['password'] = Hash::make($input['password']);
            if (! empty($input['phone'])) {
                $input['phone'] = User::normalizePhoneForStorage((string) $input['phone']);
            }
            $input['status'] = $input['status'] ?? 1;
            $input['email_verified_at'] = $input['email_verified_at'] ?? now();

            $user = $this->create($input);

            $adminRole = Role::withoutGlobalScope('tenant')
                ->where('name', Role::ADMIN)
                ->where('guard_name', 'web')
                ->firstOrFail();
            $user->syncRoles([$adminRole]);
            $user->syncPermissions([]);

            $storeName = ! empty($input['store_name']) ? trim((string) $input['store_name']) : 'My Store';
            $store = Store::create([
                'name' => $storeName,
                'user_id' => $user->id,
                'status' => 1,
            ]);
            $tenant = MultiTenant::create(['store_id' => $store->id]);
            $store->update(['tenant_id' => $tenant->id]);
            $user->update(['tenant_id' => $tenant->id]);

            UserStore::firstOrCreate([
                'user_id' => $user->id,
                'store_id' => $store->id,
            ]);

            if (! empty($input['plan_id'])) {
                $plan = Plan::findOrFail((int) $input['plan_id']);
                SubscriptionRepository::createSubscription([
                    'plan_id' => $plan->id,
                    'user_id' => $user->id,
                    'payment_type' => Subscription::TYPE_MANUAL,
                    'status' => Subscription::ACTIVE,
                    'admin_assigned' => true,
                ]);
            } else {
                $plan = Plan::where('assign_while_register', true)->first()
                    ?? Plan::where('is_active', true)->orderBy('id')->first()
                    ?? Plan::orderBy('id')->first();

                if (! $plan) {
                    throw new UnprocessableEntityHttpException('No default subscription plan is configured.');
                }

                SubscriptionRepository::createSubscription([
                    'plan_id' => $plan->id,
                    'user_id' => $user->id,
                    'payment_type' => Subscription::TYPE_FREE,
                    'status' => Subscription::ACTIVE,
                    'admin_assigned' => true,
                ]);
            }

            // Default Settings (with optional store provisioning overrides)
            $this->defaultSettings($user->tenant_id, [
                'currency' => ! empty($input['currency']) ? (int) $input['currency'] : null,
                'country' => $input['country'] ?? null,
                'store_email' => $input['store_email'] ?? null,
                'store_phone' => $input['store_phone'] ?? null,
                'store_address' => $input['store_address'] ?? null,
                'store_code' => $input['store_code'] ?? null,
            ]);

            if (isset($input['image']) && ! empty($input['image'])) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $user,
                    $input['image'],
                    User::PATH,
                    config('app.media_disc')
                );
            }
            DB::commit();

            return $user;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function updateAdmin($input, $user)
    {
        try {
            DB::beginTransaction();
            $user->update($input);

            if (isset($input['image']) && $input['image']) {
                $user['image_url'] = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $user,
                    $input['image'],
                    User::PATH,
                    config('app.media_disc'),
                    null,
                    true
                );
            }

            $plan = null;
            if (isset($input['plan_id'])) {
                $plan = Plan::find($input['plan_id']);
            }
            if ($plan != null) {
                $storeIds = array_map('intval', array_filter(explode(',', $input['stores'] ?? '')));

                $currentPlan = Subscription::with('plan')
                    ->where('user_id', $user->id)
                    ->where('status', Subscription::ACTIVE)->latest()->first();
                if ($currentPlan) {
                    $end_date = Carbon::now()->addDays(7);
                    if ($plan->trial_days > 0) {
                        $end_date = Carbon::now()->addDays($plan->trial_days);
                    } else {
                        if ($plan->frequency == Plan::WEEKLY) {
                            $end_date = Carbon::now()->addDays(7)->endOfDay();
                        } elseif ($plan->frequency == Plan::MONTHLY) {
                            $end_date = Carbon::now()->addMonths(1)->endOfDay();
                        } elseif ($plan->frequency == Plan::YEARLY) {
                            $end_date = Carbon::now()->addYears(1)->endOfDay();
                        } elseif ($plan->frequency == Plan::UNLIMITED) {
                            $end_date = Carbon::now()->addYears(1)->endOfDay();
                        }
                    }

                    $currentPlan->update([
                        'plan_id' => $plan->id,
                        'plan_amount' => $plan->price,
                        'plan_frequency' => $plan->frequency,
                        'start_date' => Carbon::now(),
                        'end_date' => $end_date,
                        'trial_ends_at' => $plan->trial_days > 0 ? $end_date : null,
                        'payment_type' => Subscription::TYPE_MANUAL,
                        'status' => Subscription::ACTIVE,
                    ]);
                    Subscription::where('user_id', $currentPlan->user_id)
                        ->whereNot('id', $currentPlan->id)
                        ->where('status', Subscription::ACTIVE)
                        ->update(['status' => Subscription::INACTIVE]);

                    if (count($storeIds) > 0) {
                        $userAllStores = Store::where('user_id', $user->id)->get();
                        foreach ($userAllStores as $store) {
                            if (!in_array($store->id, $storeIds)) {
                                $store->update(['status' => 0]);
                            }
                        }
                        $disabledStores = Store::where('user_id', $user->id)->where('status', 0)->get();
                        foreach ($disabledStores as $store) {
                            UserStore::where('store_id', $store->id)->delete();
                            $disabledStoresUsers = User::where('tenant_id', $store->tenant_id)->get();
                            foreach ($disabledStoresUsers as $disabledStoreUser) {
                                $firstActiveStore = UserStore::where('user_id', $disabledStoreUser->id)->first();
                                if ($firstActiveStore && $firstActiveStore->store->tenant_id) {
                                    $disabledStoreUser->update(['tenant_id' => $firstActiveStore->store->tenant_id]);
                                }
                            }
                        }
                    }
                } else {
                    SubscriptionRepository::createSubscription([
                        'plan_id' => $plan->id,
                        'user_id' => $user->id,
                        'payment_type' => Subscription::TYPE_MANUAL,
                        'status' => Subscription::ACTIVE,
                        'admin_assigned' => true,
                    ]);
                }
            }

            DB::commit();

            return $user;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection|mixed
     */
    public function getUsers($perPage)
    {
        return $this->withoutGlobalScope('tenant')->where('tenant_id', '!=', null)
            ->whereHas('roles', function ($q) {
                $q->where('name', Role::ADMIN);
            })->paginate($perPage);
    }

    /**
     * List global Super Admin accounts (Super Admin only).
     */
    public function getSuperAdmins($perPage)
    {
        return $this->withoutGlobalScope('tenant')
            ->whereNull('tenant_id')
            ->whereHas('roles', function ($q) {
                $q->where('name', Role::SUPER_ADMIN);
            })->paginate($perPage);
    }

    /**
     * Create a new global Super Admin account (Super Admin only).
     */
    public function storeSuperAdmin(array $input): User
    {
        try {
            DB::beginTransaction();
            $userData = [
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'region' => $input['region'] ?? null,
                'password' => Hash::make($input['password']),
                'tenant_id' => null,
                'email_verified_at' => now(),
                'status' => 1,
            ];

            $user = User::withoutGlobalScope('tenant')->create($userData);
            $user->assignRole(Role::SUPER_ADMIN);

            if (! empty($input['image'])) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $user,
                    $input['image'],
                    User::PATH,
                    config('app.media_disc')
                );
            }

            DB::commit();

            return $user;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function defaultSettings($tenantId, array $overrides = [])
    {
        // Base Units
        $baseUnits = ['piece', 'meter', 'kilogram'];
        foreach ($baseUnits as $baseUnit) {
            BaseUnit::create([
                'tenant_id' => $tenantId,
                'name' => $baseUnit,
                'is_default' => 1,
            ]);
        }

        // Mail Templates
        $mailTemplates = [
            [
                'tenant_id' => $tenantId,
                'template_name' => 'GREETING TO CUSTOMER ON SALES !',
                'content' => '<p>Hi, {customer_name}</p><p>Your sales Id is {sales_id}</p><p>Sales Date: {sales_date}</p><p>Total Amount: {sales_amount}</p><p>You have paid: {paid_amount}</p><p>Due amount: {due_amount}</p><p>Regards,  {app_name}</p>',
                'type' => MailTemplate::MAIL_TYPE_SALE
            ],
            [
                'tenant_id' => $tenantId,
                'template_name' => 'GREETING TO CUSTOMER ON SALES RETURN !',
                'content' => '<p>Hi, {customer_name}</p><p>Your sales return Id is {sales_return_id}</p><p>Sales return Date: {sales_return_date}</p><p>Total Amount: {sales_return_amount}</p><p>Regards,  {app_name}</p>',
                'type' => MailTemplate::MAIL_TYPE_SALE_RETURN,
            ]
        ];
        foreach ($mailTemplates as $mailTemplate) {
            MailTemplate::create($mailTemplate);
        }

        // SMS Settings
        $smsSettings = [
            'url' => 'http://test.com/api/test.php',
            'mobile_key' => '',
            'message_key' => '',
            'payload' => '',
        ];
        foreach ($smsSettings as $key => $value) {
            SmsSetting::create([
                'tenant_id' => $tenantId,
                'key' => $key,
                'value' => $value
            ]);
        }

        // SMS Templates
        $smsTemplates = [
            [
                'tenant_id' => $tenantId,
                'template_name' => 'GREETING TO CUSTOMER ON SALES !',
                'content' => 'Hi {customer_name}, Your sales Id is {sales_id}, Sales Date {sales_date}, Total Amount {sales_amount}, You have paid {paid_amount}, and customer total due amount is {due_amount} Thank you visit again',
                'type' => SmsTemplate::SMS_TYPE_SALE,
            ],
            [
                'tenant_id' => $tenantId,
                'template_name' => 'GREETING TO CUSTOMER ON SALES RETURN !',
                'content' => 'Hi {customer_name}, Your sales return Id is {sales_return_id}, Sales return Date {sales_return_date}, and Total Amount is {sales_return_amount} Thank you visit again',
                'type' => SmsTemplate::SMS_TYPE_SALE_RETURN,
            ]
        ];
        foreach ($smsTemplates as $smsTemplate) {
            SmsTemplate::create($smsTemplate);
        }

        // Customer
        $customer = Customer::create([
            'tenant_id' => $tenantId,
            'name' => 'walk-in-customer',
            'email' => 'customer@infypos.com',
            'phone' => '123456789',
            'country' => 'india',
            'city' => 'mumbai',
            'address' => 'Dr Deshmukh Marg , mumbai',
        ]);
        // Warehouse
        $warehousePayload = [
            'name' => 'warehouse',
            'phone' => '123456789',
            'country' => 'india',
            'city' => 'mumbai',
            'email' => 'warehouse1@infypos.com',
            'zip_code' => '12345',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('warehouses', 'store_id')) {
            $storeId = \App\Models\Store::where('tenant_id', $tenantId)->value('id');
            $warehousePayload['store_id'] = $storeId ? (int) $storeId : null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('warehouses', 'warehouse_type')) {
            $warehousePayload['warehouse_type'] = 'branch';
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('warehouses', 'status')) {
            $warehousePayload['status'] = true;
        }
        $warehouse = new Warehouse($warehousePayload);
        $warehouse->tenant_id = $tenantId;
        $warehouse->save();

        $overrideCurrencyId = ! empty($overrides['currency']) && Currency::where('id', $overrides['currency'])->exists()
            ? (int) $overrides['currency']
            : null;
        $firstCurrencyId = $overrideCurrencyId
            ?: getSadminSettingValue('admin_default_currency')
            ?: Currency::where('code', 'USD')->value('id')
            ?: Currency::first()?->id;

        $settings = [
            'currency' => $firstCurrencyId,
            'is_currency_right' => 0,
            'default_customer' => $customer->id,
            'default_warehouse' => $warehouse->id,
            'date_format' => 'y-m-d',
            'country' => ! empty($overrides['country']) ? $overrides['country'] : 'Bangladesh',
            'state' => 'Khulna',
            'city' => 'Kushtia',
            'email' => $overrides['store_email'] ?? null,
            'phone' => $overrides['store_phone'] ?? null,
            'address' => $overrides['store_address'] ?? null,
            'store_code' => $overrides['store_code'] ?? null,
            // Prefixes
            'purchase_code' => 'PU',
            'purchase_return_code' => 'PR',
            'sale_code' => 'SA',
            'sale_return_code' => 'SR',
            'expense_code' => 'EX',
            // Receipt Settings
            'show_note' => '1',
            'show_phone' => '1',
            'show_customer' => '1',
            'show_address' => '1',
            'show_email' => '1',
            'show_tax_discount_shipping' => '1',
            'show_barcode_in_receipt' => '1',
            'show_logo_in_receipt' => '1',
            'show_product_code' => '1',
            'notes' => 'Thanks for order',
            // N-05: Never seed fake/dummy secret credentials for newly created tenants
            'show_warehouse' => '1',
            'stripe_key' => '',
            'stripe_secret' => '',
            'sms_gateway' => '1',
            'twillo_sid' => '',
            'twillo_token' => '',
            'twillo_from' => '',
            'smtp_host' => '',
            'smtp_port' => '',
            'smtp_username' => '',
            'smtp_password' => '',
            'smtp_Encryption' => 'tls',
        ];
        foreach ($settings as $key => $value) {
            Setting::create([
                'tenant_id' => $tenantId,
                'key' => $key,
                'value' => $value
            ]);
        }

        $paymentMethods = [
            [
                'tenant_id' => $tenantId,
                'name' => 'Cash',
                'status' => 1,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'Cheque',
                'status' => 1,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'Bank Transfer',
                'status' => 1,
            ],
            [
                'tenant_id' => $tenantId,
                'name' => 'Other',
                'status' => 1,
            ],
        ];

        foreach ($paymentMethods as $paymentMethod) {
            PaymentMethod::create($paymentMethod);
        }
    }
}
