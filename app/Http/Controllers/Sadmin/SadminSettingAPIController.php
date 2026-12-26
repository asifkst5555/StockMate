<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\SettingResource;
use App\Models\SadminSetting;
use App\Models\State;
use App\Repositories\SadminSettingRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;

/**
 * Class SadminSettingAPIController
 */
class SadminSettingAPIController extends AppBaseController
{
    /** @var SadminSettingRepository */
    private $sadminSettingRepository;

    public function __construct(SadminSettingRepository $sadminSettingRepository)
    {
        $this->sadminSettingRepository = $sadminSettingRepository;
    }

    public function index(): JsonResponse
    {
        $keyName = [
            'app_name',
            'app_email',
            'company_name',
            'phone',
            'footer',
            'country',
            'state',
            'city',
            'postcode',
            'address',
            'show_version_on_footer',
            'show_app_name_in_sidebar',
            'admin_default_currency_symbol',
            'admin_default_currency',
            'send_registration_mail',
            'show_landing_page',
            'default_country_code',
            'email_verification',
        ];
        $settings = SadminSetting::whereIn('key', $keyName)->pluck('value', 'key')->toArray();
        $settings['app_logo'] = getAppLogoUrl();
        $settings['app_favicon'] = getAppFaviconUrl();
        $settings['send_registration_mail'] = isset($settings['send_registration_mail']) ? $settings['send_registration_mail'] : "true";
        $settings['show_landing_page'] = isset($settings['show_landing_page']) ? $settings['show_landing_page'] : 1;
        $settings['email_verification'] = isset($settings['email_verification']) ? (filter_var($settings['email_verification'], FILTER_VALIDATE_BOOLEAN) ? "1" : "0") : "1";

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            'Setting value retrieved successfully.'
        );
    }

    public function update(Request $request): JsonResponse
    {
        $input = $request->only([
            'app_logo',
            'app_favicon',
            'app_name',
            'app_email',
            'company_name',
            'phone',
            'footer',
            'country',
            'state',
            'city',
            'postcode',
            'address',
            'show_version_on_footer',
            'show_app_name_in_sidebar',
            'admin_default_currency_symbol',
            'admin_default_currency',
            'send_registration_mail',
            'show_landing_page',
            'default_country_code',
            'email_verification',
        ]);
        $settings = $this->sadminSettingRepository->updateSettings($input);

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            __('messages.success.setting_updated')
        );
    }

    public function clearCache(): JsonResponse
    {
        Artisan::call('cache:clear');

        return $this->sendSuccess(__('messages.success.cache_clear_successfully'));
    }

    public function getStates($countryId): JsonResponse
    {
        $states = State::whereCountryId($countryId)->pluck('name');

        return $this->sendResponse(
            new SettingResource(['type' => 'states', 'attributes' => $states]),
            'States retrieved successfully.'
        );
    }

    public function getPaymentSettings(): JsonResponse
    {
        $keyName = [
            'manual_payment_enabled',
            'manual_payment_guide',
            'stripe_enabled',
            'stripe_key',
            'stripe_secret',
            'stripe_webhook_secret',
            'stripe_mode',
            'paypal_enabled',
            'paypal_client_id',
            'paypal_secret',
            'paypal_webhook_id',
            'paypal_mode',
            'razorpay_enabled',
            'razorpay_key',
            'razorpay_secret',
            'razorpay_webhook_secret',
            'razorpay_mode',
            'paystack_enabled',
            'paystack_key',
            'paystack_secret',
            'paystack_mode',
        ];

        $settings = SadminSetting::whereIn('key', $keyName)->pluck('value', 'key')->toArray();

        // SEC-A3/F-02: Never expose plaintext gateway or webhook secrets in JSON API responses
        $secretKeys = [
            'stripe_secret',
            'stripe_webhook_secret',
            'paypal_secret',
            'paypal_webhook_id',
            'razorpay_secret',
            'razorpay_webhook_secret',
            'paystack_secret',
        ];
        foreach ($secretKeys as $secretKey) {
            $settings[$secretKey . '_configured'] = ! empty($settings[$secretKey]);
            $settings[$secretKey] = '';
        }

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            'Payment Setting retrieved successfully.'
        );
    }

    public function updatePaymentSettings(Request $request): JsonResponse
    {
        // F-02: Allow blank/masked secret submissions when an existing secret is already configured
        $existingSecrets = SadminSetting::whereIn('key', [
            'stripe_secret',
            'paypal_secret',
            'razorpay_secret',
            'paystack_secret',
        ])->pluck('value', 'key')->toArray();

        $secretRule = fn (string $enabledField, string $key): string => ! empty($existingSecrets[$key])
            ? 'nullable|string'
            : "required_if:{$enabledField},1|nullable|string";

        $validated = $request->validate(
            [
                'manual_payment_enabled' => 'boolean',
                'manual_payment_guide' => 'required_if:manual_payment_enabled,1',
                'stripe_enabled' => 'boolean',
                'stripe_key' => 'required_if:stripe_enabled,1',
                'stripe_secret' => $secretRule('stripe_enabled', 'stripe_secret'),
                'stripe_webhook_secret' => 'nullable|string',
                'stripe_mode' => 'required_if:stripe_enabled,1',
                'paypal_enabled' => 'boolean',
                'paypal_client_id' => 'required_if:paypal_enabled,1',
                'paypal_secret' => $secretRule('paypal_enabled', 'paypal_secret'),
                'paypal_webhook_id' => 'nullable|string',
                'paypal_mode' => 'required_if:paypal_enabled,1',
                'razorpay_enabled' => 'boolean',
                'razorpay_key' => 'required_if:razorpay_enabled,1',
                'razorpay_secret' => $secretRule('razorpay_enabled', 'razorpay_secret'),
                'razorpay_webhook_secret' => 'nullable|string',
                'razorpay_mode' => 'required_if:razorpay_enabled,1',
                'paystack_enabled' => 'boolean',
                'paystack_key' => 'required_if:paystack_enabled,1',
                'paystack_secret' => $secretRule('paystack_enabled', 'paystack_secret'),
                'paystack_mode' => 'required_if:paystack_enabled,1',
            ]
        );

        $settings = $this->sadminSettingRepository->updatePaymentSettings($validated);

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            __('messages.success.payment_settings_updated')
        );
    }

    public function getMailSettings()
    {
        $envData = $this->sadminSettingRepository->getEnvData();

        return $this->sendResponse($envData, 'Mail Credential Retrieved Successfully');
    }

    public function updateMailSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mail_mailer' => 'required|string',
            'mail_host' => 'required|string',
            'mail_port' => 'required',
            'mail_username' => 'required|string',
            'mail_password' => 'required|string',
            'mail_from_address' => 'required|string',
            'mail_encryption' => 'required|string',
        ]);
        $this->sadminSettingRepository->updateMailEnvSetting(Arr::only($validated, [
            'mail_mailer',
            'mail_host',
            'mail_port',
            'mail_username',
            'mail_password',
            'mail_from_address',
            'mail_encryption',
        ]));

        Artisan::call('optimize:clear');
        Artisan::call('config:cache');

        return $this->sendSuccess('Mail Settings Save Successfully');
    }

    public function sendTestEmail()
    {
        // Get the logged-in user's email
        $userEmail = auth()->user()->email;

        // Send test email to the logged-in user
        $this->sadminSettingRepository->sendTestEmail(['email' => $userEmail]);

        return $this->sendSuccess("Test email sent successfully to {$userEmail}");
    }

    public function getTrialSettings(): JsonResponse
    {
        $keys = [
            'trial_self_service_enabled',
            'trial_admin_assign_enabled',
            'trial_duration_3_enabled',
            'trial_duration_5_enabled',
            'trial_duration_7_enabled',
            'trial_custom_enabled',
            'trial_max_custom_days',
            'trial_requires_plan',
            'trial_allow_repeat',
        ];

        $settings = SadminSetting::whereIn('key', $keys)->pluck('value', 'key')->toArray();

        $data = [
            'trial_self_service_enabled' => isset($settings['trial_self_service_enabled']) ? (bool) $settings['trial_self_service_enabled'] : config('subscription.trial_self_service_enabled', true),
            'trial_admin_assign_enabled' => isset($settings['trial_admin_assign_enabled']) ? (bool) $settings['trial_admin_assign_enabled'] : config('subscription.trial_admin_assign_enabled', true),
            'trial_duration_3_enabled'   => isset($settings['trial_duration_3_enabled']) ? (bool) $settings['trial_duration_3_enabled'] : true,
            'trial_duration_5_enabled'   => isset($settings['trial_duration_5_enabled']) ? (bool) $settings['trial_duration_5_enabled'] : true,
            'trial_duration_7_enabled'   => isset($settings['trial_duration_7_enabled']) ? (bool) $settings['trial_duration_7_enabled'] : true,
            'trial_custom_enabled'       => isset($settings['trial_custom_enabled']) ? (bool) $settings['trial_custom_enabled'] : true,
            'trial_max_custom_days'      => isset($settings['trial_max_custom_days']) ? (int) $settings['trial_max_custom_days'] : config('subscription.max_trial_extension_days', 60),
            'trial_requires_plan'        => isset($settings['trial_requires_plan']) ? (bool) $settings['trial_requires_plan'] : config('subscription.trial_requires_plan', true),
            'trial_allow_repeat'         => isset($settings['trial_allow_repeat']) ? (bool) $settings['trial_allow_repeat'] : config('subscription.trial_allow_repeat', false),
        ];

        return $this->sendResponse($data, 'Trial settings retrieved successfully.');
    }

    public function updateTrialSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trial_self_service_enabled' => 'nullable|boolean',
            'trial_admin_assign_enabled' => 'nullable|boolean',
            'trial_duration_3_enabled'   => 'nullable|boolean',
            'trial_duration_5_enabled'   => 'nullable|boolean',
            'trial_duration_7_enabled'   => 'nullable|boolean',
            'trial_custom_enabled'       => 'nullable|boolean',
            'trial_max_custom_days'      => 'nullable|integer|min:1|max:365',
            'trial_requires_plan'        => 'nullable|boolean',
            'trial_allow_repeat'         => 'nullable|boolean',
        ]);

        $selfService = isset($validated['trial_self_service_enabled'])
            ? (bool) $validated['trial_self_service_enabled']
            : (bool) (getSadminSettingValue('trial_self_service_enabled', true) ?? config('subscription.trial_self_service_enabled', true));

        if ($selfService) {
            $d3 = isset($validated['trial_duration_3_enabled']) ? (bool) $validated['trial_duration_3_enabled'] : (bool) (getSadminSettingValue('trial_duration_3_enabled', true) ?? true);
            $d5 = isset($validated['trial_duration_5_enabled']) ? (bool) $validated['trial_duration_5_enabled'] : (bool) (getSadminSettingValue('trial_duration_5_enabled', true) ?? true);
            $d7 = isset($validated['trial_duration_7_enabled']) ? (bool) $validated['trial_duration_7_enabled'] : (bool) (getSadminSettingValue('trial_duration_7_enabled', true) ?? true);

            if (! $d3 && ! $d5 && ! $d7) {
                return $this->sendError('At least one trial duration (3, 5, or 7 days) must remain enabled when customer self-service trials are active.', 422);
            }
        }

        foreach ($validated as $key => $value) {
            if ($value !== null) {
                SadminSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]
                );
            }
        }

        return $this->getTrialSettings();
    }
}
