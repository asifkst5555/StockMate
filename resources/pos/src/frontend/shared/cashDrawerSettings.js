import { Permissions } from '../../constants';
import { parseBoolSetting } from './posDisplaySettings';

export const CASH_DRAWER_MODES = ['manual', 'physical', 'hybrid'];

export const CASH_DRAWER_DEFAULTS = {
    pos_cash_drawer_enabled: false,
    pos_cash_drawer_mode: 'hybrid',
    pos_cd_denomination_tracking: true,
    pos_cd_require_checkout_denominations: false,
    pos_cd_allow_over_tender_change: true,
    pos_cd_opening_cash_balance: true,
    pos_cd_cash_in_out: true,
    pos_cd_closing_cash_count: true,
    pos_cd_blind_closing: false,
    pos_cd_variance_tracking: true,
    pos_cd_auto_open_on_cash_sale: false,
};

export const CASH_DRAWER_HANDLING_FIELDS = [
    {
        key: 'pos_cd_denomination_tracking',
        label: 'Enable denomination tracking',
        description: 'Count bills and coins across checkout, opening float, and shift closing.',
    },
    {
        key: 'pos_cd_require_checkout_denominations',
        label: 'Require checkout denomination breakdown',
        description: 'Mandate bill/coin breakdown for every cash payment during checkout.',
        dependsOn: 'pos_cd_denomination_tracking',
    },
    {
        key: 'pos_cd_allow_over_tender_change',
        label: 'Allow cash over-tender and change',
        description: 'Permit cash tendered above sale due and compute change due.',
    },
    {
        key: 'pos_cd_opening_cash_balance',
        label: 'Enable opening cash balance',
        description: 'Capture opening cash float when starting a cashier register shift.',
    },
    {
        key: 'pos_cd_cash_in_out',
        label: 'Enable Cash In and Cash Out',
        description: 'Allow authorized cashiers to log float top-ups, bank drops, and payouts.',
    },
    {
        key: 'pos_cd_closing_cash_count',
        label: 'Enable closing cash count',
        description: 'Require counted physical cash entry when closing an active shift.',
    },
    {
        key: 'pos_cd_blind_closing',
        label: 'Enable blind closing',
        description: 'Hide expected closing cash and variance from cashiers during shift close.',
        dependsOn: 'pos_cd_closing_cash_count',
    },
    {
        key: 'pos_cd_variance_tracking',
        label: 'Enable cash variance tracking',
        description: 'Track overages/shortages and route out-of-tolerance closes for supervisor review.',
        dependsOn: 'pos_cd_closing_cash_count',
    },
    {
        key: 'pos_cd_auto_open_on_cash_sale',
        label: 'Auto-open physical drawer on cash sale',
        description: 'Default OFF. Triggers physical drawer kick after cash sale confirmation in Phase C.',
        requiresHardwareMode: true,
    },
];

export const HARDWARE_CONNECTION_TYPES = [
    {
        value: 'receipt_printer',
        label: 'Receipt Printer',
        transport: 'local_bridge',
        description: 'RJ11/RJ12 kick via connected ESC/POS thermal receipt printer.',
    },
    {
        value: 'usb',
        label: 'USB',
        transport: 'web_usb',
        description: 'Direct USB cash drawer controller (requires Phase C driver/bridge).',
    },
    {
        value: 'lan',
        label: 'LAN',
        transport: 'network_tcp',
        description: 'Network TCP/IP printer or drawer IP/port via Phase C local relay.',
    },
];

export const normalizeDrawerMode = (rawMode) => {
    const mode = String(rawMode || '').toLowerCase().trim();
    return CASH_DRAWER_MODES.includes(mode) ? mode : CASH_DRAWER_DEFAULTS.pos_cash_drawer_mode;
};

export const parseCashDrawerSettings = (attrs = {}) => {
    const parsed = {
        pos_cash_drawer_enabled: parseBoolSetting(
            attrs?.pos_cash_drawer_enabled,
            CASH_DRAWER_DEFAULTS.pos_cash_drawer_enabled
        ),
        pos_cash_drawer_mode: normalizeDrawerMode(attrs?.pos_cash_drawer_mode),
        pos_cd_denomination_tracking: parseBoolSetting(
            attrs?.pos_cd_denomination_tracking,
            CASH_DRAWER_DEFAULTS.pos_cd_denomination_tracking
        ),
        pos_cd_require_checkout_denominations: parseBoolSetting(
            attrs?.pos_cd_require_checkout_denominations,
            CASH_DRAWER_DEFAULTS.pos_cd_require_checkout_denominations
        ),
        pos_cd_allow_over_tender_change: parseBoolSetting(
            attrs?.pos_cd_allow_over_tender_change,
            CASH_DRAWER_DEFAULTS.pos_cd_allow_over_tender_change
        ),
        pos_cd_opening_cash_balance: parseBoolSetting(
            attrs?.pos_cd_opening_cash_balance,
            CASH_DRAWER_DEFAULTS.pos_cd_opening_cash_balance
        ),
        pos_cd_cash_in_out: parseBoolSetting(
            attrs?.pos_cd_cash_in_out,
            CASH_DRAWER_DEFAULTS.pos_cd_cash_in_out
        ),
        pos_cd_closing_cash_count: parseBoolSetting(
            attrs?.pos_cd_closing_cash_count,
            CASH_DRAWER_DEFAULTS.pos_cd_closing_cash_count
        ),
        pos_cd_blind_closing: parseBoolSetting(
            attrs?.pos_cd_blind_closing,
            CASH_DRAWER_DEFAULTS.pos_cd_blind_closing
        ),
        pos_cd_variance_tracking: parseBoolSetting(
            attrs?.pos_cd_variance_tracking,
            CASH_DRAWER_DEFAULTS.pos_cd_variance_tracking
        ),
        pos_cd_auto_open_on_cash_sale: parseBoolSetting(
            attrs?.pos_cd_auto_open_on_cash_sale,
            CASH_DRAWER_DEFAULTS.pos_cd_auto_open_on_cash_sale
        ),
    };

    return applyCashDrawerDependencyRules(parsed);
};

export const applyCashDrawerDependencyRules = (settings) => {
    const next = { ...settings };
    if (!next.pos_cd_denomination_tracking) {
        next.pos_cd_require_checkout_denominations = false;
    }
    if (!next.pos_cd_closing_cash_count) {
        next.pos_cd_blind_closing = false;
        next.pos_cd_variance_tracking = false;
    }
    return next;
};

export const getCashDrawerStatusLabel = (enabled, mode) => {
    if (!enabled) {
        return 'Disabled';
    }
    switch (normalizeDrawerMode(mode)) {
        case 'manual':
            return 'Manual Mode';
        case 'physical':
            return 'Physical Mode';
        case 'hybrid':
        default:
            return 'Hybrid Mode';
    }
};

export const toMinorUnits = (amount) => {
    const numeric = Number(amount);
    if (!Number.isFinite(numeric)) {
        return 0;
    }
    return Math.round(numeric * 100);
};

export const fromMinorUnits = (minor) => {
    const numeric = Number(minor);
    if (!Number.isFinite(numeric)) {
        return 0;
    }
    return Number((Math.round(numeric) / 100).toFixed(2));
};

export const formatMoneyAmount = (amount, currencySymbol = '') => {
    const numeric = fromMinorUnits(toMinorUnits(amount));
    const formatted = numeric.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
    return currencySymbol ? `${currencySymbol} ${formatted}` : formatted;
};

/**
 * Computes exact minor-unit subtotals, grand total, and backend-ready denominations payload.
 */
export const computeDenominationSummary = (denominations = [], quantitiesMap = {}) => {
    const list = Array.isArray(denominations) ? denominations : [];
    const lines = [];
    const payload = [];
    let totalMinor = 0;

    list.forEach((denom) => {
        if (!denom || denom.id === undefined || denom.id === null) {
            return;
        }
        const valueMinor =
            Number.isFinite(Number(denom.value_minor)) && Number(denom.value_minor) > 0
                ? Math.round(Number(denom.value_minor))
                : toMinorUnits(denom.value);
        const rawQty = quantitiesMap[denom.id] ?? 0;
        const quantity = Math.max(0, Math.floor(Number(rawQty) || 0));
        const subtotalMinor = valueMinor * quantity;
        totalMinor += subtotalMinor;

        lines.push({
            denomination_id: denom.id,
            label: denom.label ?? String(fromMinorUnits(valueMinor)),
            type: denom.type || 'note',
            value_minor: valueMinor,
            value: fromMinorUnits(valueMinor),
            quantity,
            subtotal_minor: subtotalMinor,
            subtotal: fromMinorUnits(subtotalMinor),
        });

        if (quantity > 0) {
            payload.push({
                denomination_id: denom.id,
                value: fromMinorUnits(valueMinor),
                quantity,
            });
        }
    });

    return {
        lines,
        payload,
        totalMinor,
        totalAmount: fromMinorUnits(totalMinor),
    };
};

export const resolveCashDrawerPermissions = (allConfigData = {}, rawPermissions = null) => {
    const permList = Array.isArray(rawPermissions)
        ? rawPermissions
        : Array.isArray(allConfigData?.permissions)
        ? allConfigData.permissions
        : [];
    const normalized = new Set(permList.map((p) => String(p || '').trim().toLowerCase()));
    const roles = Array.isArray(allConfigData?.roles)
        ? allConfigData.roles.map((r) => String(r || '').toLowerCase())
        : [];
    const isAdminOrOwner =
        roles.includes('admin') ||
        roles.includes('superadmin') ||
        Boolean(allConfigData?.is_account_owner);

    const has = (perm) => isAdminOrOwner || normalized.has(String(perm).toLowerCase());

    return {
        isAdminOrOwner,
        canManageSettings: has(Permissions.MANAGE_SETTING),
        canViewPos: has(Permissions.VIEW_POS_SCREEN) || has(Permissions.MANAGE_POS_SCREEN),
        canManagePos: has(Permissions.MANAGE_POS_SCREEN),
        canManualOpen:
            has(Permissions.OPEN_CASH_DRAWER_MANUAL) || has(Permissions.MANAGE_POS_SCREEN),
        canCashInOut:
            has(Permissions.RECORD_CASH_DRAWER_IN_OUT) || has(Permissions.MANAGE_POS_SCREEN),
        canViewAllShifts:
            has(Permissions.VIEW_ALL_POS_SHIFTS) ||
            has(Permissions.VIEW_SALES_REPORTS) ||
            has(Permissions.MANAGE_REPORTS) ||
            has(Permissions.APPROVE_SHIFT_RECONCILIATION),
        canApproveReconciliation: has(Permissions.APPROVE_SHIFT_RECONCILIATION),
    };
};
