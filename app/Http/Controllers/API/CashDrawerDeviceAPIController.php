<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\CashDrawerDevice;
use App\Models\CashDrawerEvent;
use App\Rules\TenantExists;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CashDrawerDeviceAPIController extends AppBaseController
{
    public function __construct(
        private CashDrawerShiftService $shiftService,
        private CashDrawerSettingsService $settingsService
    ) {
    }

    public function index(): JsonResponse
    {
        $actor = Auth::user();
        $canManage = $actor->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN])
            || $actor->hasPermissionTo('manage_setting');

        $devices = CashDrawerDevice::with('terminal:id,name,code')->get()->map(function (CashDrawerDevice $device) use ($canManage) {
            $data = $device->toSafePublicArray();
            if ($canManage) {
                $data['connection_details'] = [
                    'host' => $device->host,
                    'host_configured' => ! empty($device->host),
                    'port' => $device->port,
                    'printer_identifier' => $device->printer_identifier,
                    'pulse_on_ms' => $device->pulse_on_ms,
                    'pulse_off_ms' => $device->pulse_off_ms,
                    'last_error' => $device->last_error,
                ];
            }

            return $data;
        })->values()->all();

        return $this->sendResponse($devices, 'Cash drawer devices retrieved successfully.');
    }

    public function upsert(Request $request): JsonResponse
    {
        $tenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $validated = $request->validate([
            'terminal_id' => ['required', 'integer', new TenantExists('pos_register_terminals')],
            'name' => ['required', 'string', 'max:100'],
            'drawer_mode' => ['required', 'string', 'in:manual,physical,hybrid'],
            'connection_type' => ['required', 'string', 'in:none,receipt_printer,usb,lan'],
            'transport' => ['required', 'string', 'in:none,local_bridge,network_tcp,web_serial,web_usb'],
            'host' => [
                'nullable',
                'string',
                'max:191',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $this->validateDeviceHost($value, $fail);
                },
            ],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'printer_identifier' => ['nullable', 'string', 'max:191'],
            'paper_width' => ['nullable', 'string', 'in:80mm,58mm'],
            'drawer_kick_pin' => ['nullable', 'integer', 'in:2,5'],
            'pulse_on_ms' => ['nullable', 'integer', 'min:10', 'max:500'],
            'pulse_off_ms' => ['nullable', 'integer', 'min:50', 'max:1000'],
            'auto_open_on_cash_sale' => ['nullable', 'boolean'],
            'auto_open_on_refund' => ['nullable', 'boolean'],
            'auto_open_on_cash_in_out' => ['nullable', 'boolean'],
            'clear_host' => ['nullable', 'boolean'],
        ]);

        $storeMode = $this->settingsService->getResolvedConfig($tenantId)['mode'] ?? CashDrawerDevice::MODE_HYBRID;
        $effectiveManualMode = $validated['drawer_mode'] === CashDrawerDevice::MODE_MANUAL
            || $storeMode === CashDrawerDevice::MODE_MANUAL;

        if (
            $effectiveManualMode
            && (
                ! empty($validated['auto_open_on_cash_sale'])
                || ! empty($validated['auto_open_on_refund'])
                || ! empty($validated['auto_open_on_cash_in_out'])
            )
        ) {
            return $this->sendError('Auto-open hardware triggers cannot be enabled while Cash Drawer is in Manual mode.', 422);
        }

        $existingDevice = CashDrawerDevice::where('tenant_id', $tenantId)
            ->where('terminal_id', (int) $validated['terminal_id'])
            ->first();

        $resolvedHost = null;
        if ($validated['connection_type'] === CashDrawerDevice::CONNECTION_LAN) {
            if (! empty($validated['clear_host'])) {
                $resolvedHost = null;
            } elseif (array_key_exists('host', $validated) && $validated['host'] !== null && trim((string) $validated['host']) !== '') {
                $resolvedHost = trim((string) $validated['host']);
            } elseif ($existingDevice && ! empty($existingDevice->host)) {
                $resolvedHost = $existingDevice->host;
            }
        }

        // Physical mode is permitted even before hardware host/printer is paired; store safe status
        $device = CashDrawerDevice::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'terminal_id' => (int) $validated['terminal_id'],
            ],
            [
                'name' => trim($validated['name']),
                'drawer_mode' => $validated['drawer_mode'],
                'connection_type' => $validated['connection_type'],
                'transport' => $validated['transport'],
                'host' => $resolvedHost,
                'port' => $validated['port'] ?? ($validated['connection_type'] === 'lan' ? 9100 : null),
                'printer_identifier' => $validated['printer_identifier'] ?? null,
                'paper_width' => $validated['paper_width'] ?? '80mm',
                'drawer_kick_pin' => $validated['drawer_kick_pin'] ?? 2,
                'pulse_on_ms' => $validated['pulse_on_ms'] ?? 100,
                'pulse_off_ms' => $validated['pulse_off_ms'] ?? 500,
                'auto_open_on_cash_sale' => $effectiveManualMode ? false : (bool) ($validated['auto_open_on_cash_sale'] ?? false),
                'auto_open_on_refund' => $effectiveManualMode ? false : (bool) ($validated['auto_open_on_refund'] ?? false),
                'auto_open_on_cash_in_out' => $effectiveManualMode ? false : (bool) ($validated['auto_open_on_cash_in_out'] ?? false),
            ]
        );

        return $this->sendResponse($device->toSafePublicArray(), 'Cash drawer device saved successfully.');
    }

    public function recordHealth(Request $request): JsonResponse
    {
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $validated = $request->validate([
            'device_id' => ['required', 'integer', new TenantExists('cash_drawer_devices')],
            'status' => ['required', 'string', 'in:connected,offline,not_configured,unsupported,error'],
            'error_message' => ['nullable', 'string', 'max:500'],
            'log_test_event' => ['nullable', 'boolean'],
        ]);

        /** @var CashDrawerDevice $device */
        $device = CashDrawerDevice::whereKey((int) $validated['device_id'])->firstOrFail();

        $storeMode = $this->settingsService->getResolvedConfig($tenantId)['mode'] ?? CashDrawerDevice::MODE_HYBRID;
        if (
            ! empty($validated['log_test_event'])
            && ($device->drawer_mode === CashDrawerDevice::MODE_MANUAL || $storeMode === CashDrawerDevice::MODE_MANUAL)
        ) {
            return $this->sendError('Hardware drawer test events are disabled while Cash Drawer is in Manual mode.', 422);
        }

        $sanitizedError = ! empty($validated['error_message'])
            ? mb_substr(strip_tags((string) $validated['error_message']), 0, 500)
            : null;

        $device->update([
            'last_health_status' => $validated['status'],
            'last_health_checked_at' => now(),
            'last_error' => $sanitizedError,
        ]);

        if (! empty($validated['log_test_event'])) {
            $this->shiftService->recordDrawerEvent($actor, $tenantId, [
                'terminal_id' => $device->terminal_id,
                'device_id' => $device->id,
                'trigger_type' => CashDrawerEvent::TRIGGER_DEVICE_TEST,
                'execution_mode' => CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS,
                'status' => $validated['status'] === 'connected'
                    ? CashDrawerEvent::STATUS_HARDWARE_CONFIRMED
                    : CashDrawerEvent::STATUS_HARDWARE_FAILED,
                'reason' => 'POS settings device health / kick test',
                'error_message' => $sanitizedError,
            ]);
        }

        return $this->sendResponse($device->toSafePublicArray(), 'Device health status updated.');
    }

    private function validateDeviceHost(mixed $value, \Closure $fail): void
    {
        if ($value === null || trim((string) $value) === '') {
            return;
        }

        $host = trim((string) $value);
        if (
            preg_match('/\s/', $host)
            || str_contains($host, '://')
            || preg_match('/[\/\\\\;|&`$<>()\'"?#]/', $host)
        ) {
            $fail('Device host must be a valid IPv4, IPv6, or hostname without URL schemes, spaces, or special characters.');

            return;
        }

        $lower = strtolower($host);
        if (in_array($lower, ['localhost', 'localhost.localdomain', 'metadata.google.internal', 'metadata'], true)) {
            $fail('Loopback and cloud metadata hostnames are not permitted.');

            return;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if ($this->isBlockedIpv4Address($host)) {
                $fail('Loopback, unspecified, and link-local/metadata IP addresses are not permitted.');
            }

            return;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($host);
            if ($packed !== false) {
                // Unwrap IPv4-mapped IPv6 (::ffff:0:0/96) and deprecated IPv4-compatible IPv6 prefixes
                $isIpv4Mapped = substr($packed, 0, 12) === (str_repeat("\x00", 10) . "\xff\xff");
                $isIpv4Compatible = substr($packed, 0, 12) === str_repeat("\x00", 12);
                if ($isIpv4Mapped || $isIpv4Compatible) {
                    $embeddedIpv4 = inet_ntop(substr($packed, 12, 4));
                    if ($embeddedIpv4 === false || $this->isBlockedIpv4Address($embeddedIpv4)) {
                        $fail('Loopback, unspecified, and link-local/metadata IP addresses are not permitted.');
                    }

                    return;
                }

                // ::1 (loopback), :: (unspecified), fe80::/10 (link-local)
                $unpacked = unpack('n*', $packed);
                $isAllZero = ($packed === str_repeat("\x00", 16));
                $isLoopback = ($packed === str_repeat("\x00", 15) . "\x01");
                $isLinkLocal = isset($unpacked[1]) && (($unpacked[1] & 0xFFC0) === 0xFE80);
                if ($isAllZero || $isLoopback || $isLinkLocal) {
                    $fail('Loopback, unspecified, and link-local IPv6 addresses are not permitted.');
                }
            }

            return;
        }

        // Reject all-numeric dotted/integer strings (e.g. 999.999.1.1) that failed IPv4 parsing
        if (preg_match('/^\d+(?:\.\d+)*\.?$/', $host)) {
            $fail('Device host must be a valid IPv4, IPv6, or RFC-compliant hostname.');

            return;
        }

        if (
            ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/', $host)
        ) {
            $fail('Device host must be a valid IPv4, IPv6, or RFC-compliant hostname.');
        }
    }

    /**
     * Check whether a dotted-quad IPv4 address belongs to blocked loopback,
     * unspecified, or link-local/cloud metadata ranges.
     */
    private function isBlockedIpv4Address(string $ipv4): bool
    {
        $long = ip2long($ipv4);
        if ($long === false) {
            return true;
        }

        // Block 0.0.0.0/8, 127.0.0.0/8 (loopback), 169.254.0.0/16 (link-local / cloud metadata)
        return (($long & 0xFF000000) === 0x00000000)
            || (($long & 0xFF000000) === 0x7F000000)
            || (($long & 0xFFFF0000) === 0xA9FE0000);
    }
}
