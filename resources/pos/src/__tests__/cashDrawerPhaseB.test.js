import React from 'react';
import '@testing-library/jest-dom';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { MemoryRouter } from 'react-router-dom';
import { applyMiddleware, createStore } from 'redux';
import thunk from 'redux-thunk';
import enMessages from '../locales/en.json';
import apiConfig from '../config/apiConfig';
import CashDrawerSettingsSection from '../components/settings/CashDrawerSettingsSection';
import PosSetting from '../components/settings/PosSetting';
import DenominationCounter from '../components/cashDrawer/DenominationCounter';
import ShiftOpeningModal from '../components/cashDrawer/ShiftOpeningModal';
import CashInOutModal from '../components/cashDrawer/CashInOutModal';
import ShiftClosingModal from '../components/cashDrawer/ShiftClosingModal';
import ShiftReconciliationView from '../components/cashDrawer/ShiftReconciliationView';
import CashPaymentModel from '../frontend/components/cart-product/paymentModel/CashPaymentModel';
import RegisterDetailsModel from '../frontend/components/register-detailsModal/RegisterDetailsModel';
import PosCloseRegisterDetailsModel from '../components/posRegister/PosCloseRegisterDetailsModel';
import {
    CASH_DRAWER_DEFAULTS,
    applyCashDrawerDependencyRules,
    computeDenominationSummary,
    parseCashDrawerSettings,
    resolveCashDrawerPermissions,
} from '../frontend/shared/cashDrawerSettings';

jest.mock('../config/apiConfig', () => ({
    __esModule: true,
    default: {
        get: jest.fn(),
        post: jest.fn(),
        put: jest.fn(),
    },
}));

jest.mock('../components/MasterLayout', () => ({
    __esModule: true,
    default: ({ children }) => <div data-testid="mock-master-layout">{children}</div>,
}));

jest.mock('../shared/tab-title/TabTitle', () => ({
    __esModule: true,
    default: () => null,
}));

const BDT_DENOMS = [
    { id: 1, value: 1000, value_minor: 100000, label: '1000', type: 'note', is_active: true },
    { id: 2, value: 500, value_minor: 50000, label: '500', type: 'note', is_active: true },
    { id: 3, value: 200, value_minor: 20000, label: '200', type: 'note', is_active: true },
    { id: 4, value: 100, value_minor: 10000, label: '100', type: 'note', is_active: true },
    { id: 5, value: 50, value_minor: 5000, label: '50', type: 'note', is_active: true },
    { id: 6, value: 10, value_minor: 1000, label: '10', type: 'note', is_active: true },
    { id: 7, value: 5, value_minor: 500, label: '5', type: 'coin', is_active: true },
];

const USD_DENOMS = [
    { id: 11, value: 20, value_minor: 2000, label: '20', type: 'note', is_active: true },
    { id: 12, value: 0.25, value_minor: 25, label: '0.25', type: 'coin', is_active: true },
    { id: 13, value: 0.1, value_minor: 10, label: '0.10', type: 'coin', is_active: true },
];

const buildStore = (initialState = {}) => {
    const defaultState = {
        posSettings: {
            attributes: {
                pos_grid_columns: '6',
                pos_cash_drawer_enabled: 'false',
                pos_cash_drawer_mode: 'hybrid',
                pos_cd_denomination_tracking: 'true',
                pos_cd_require_checkout_denominations: 'false',
                pos_cd_allow_over_tender_change: 'true',
                pos_cd_opening_cash_balance: 'true',
                pos_cd_cash_in_out: 'true',
                pos_cd_closing_cash_count: 'true',
                pos_cd_blind_closing: 'false',
                pos_cd_variance_tracking: 'true',
                pos_cd_auto_open_on_cash_sale: 'false',
                pos_cd_bridge_secret_configured: false,
                warehouses: [{ id: 1, name: 'Main WH', pos_enabled: true, is_default: true }],
            },
        },
        allConfigData: {
            roles: ['admin'],
            permissions: ['manage_setting', 'view_pos_screen', 'approve_shift_reconciliation'],
        },
        frontSetting: { value: { currency_symbol: '৳' } },
        loginUser: { id: 10 },
        ...initialState,
    };
    const dispatchedActions = [];
    const actionRecorder = () => (next) => (action) => {
        dispatchedActions.push(action);
        return next(action);
    };
    const store = createStore((state = defaultState) => state, applyMiddleware(thunk, actionRecorder));
    store.dispatchedActions = dispatchedActions;
    return store;
};

const renderWithProviders = (ui, storeState = {}) => {
    const store = buildStore(storeState);
    return {
        store,
        ...render(
            <Provider store={store}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={enMessages}>
                        {ui}
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        ),
    };
};

describe('Phase B Cash Drawer UI & Workflows', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue({ data: { data: [] } });
        apiConfig.post.mockResolvedValue({ data: { message: 'OK', data: {} } });
        apiConfig.put.mockResolvedValue({ data: { message: 'OK', data: {} } });
    });

    it('computes exact minor-unit denomination totals across BDT and USD without float drift', () => {
        // ৳1,000 x 1 + ৳200 x 1 + ৳100 x 1 + ৳50 x 1 = ৳1,350
        const bdtSummary = computeDenominationSummary(BDT_DENOMS, {
            1: 1,
            3: 1,
            4: 1,
            5: 1,
        });
        expect(bdtSummary.totalMinor).toBe(135000);
        expect(bdtSummary.totalAmount).toBe(1350);

        // Non-BDT currency ($20 x 1 + $0.25 x 3 + $0.10 x 2 = $20.95)
        const usdSummary = computeDenominationSummary(USD_DENOMS, {
            11: 1,
            12: 3,
            13: 2,
        });
        expect(usdSummary.totalMinor).toBe(2095);
        expect(usdSummary.totalAmount).toBe(20.95);
    });

    it('enforces Cash Drawer dependency rules and defaults', () => {
        expect(CASH_DRAWER_DEFAULTS.pos_cash_drawer_enabled).toBe(false);
        expect(CASH_DRAWER_DEFAULTS.pos_cd_require_checkout_denominations).toBe(false);
        expect(CASH_DRAWER_DEFAULTS.pos_cd_auto_open_on_cash_sale).toBe(false);

        const deps = applyCashDrawerDependencyRules({
            ...CASH_DRAWER_DEFAULTS,
            pos_cash_drawer_enabled: true,
            pos_cd_denomination_tracking: false,
            pos_cd_require_checkout_denominations: true,
            pos_cd_closing_cash_count: false,
            pos_cd_blind_closing: true,
            pos_cd_variance_tracking: true,
        });

        expect(deps.pos_cd_require_checkout_denominations).toBe(false);
        expect(deps.pos_cd_blind_closing).toBe(false);
        expect(deps.pos_cd_variance_tracking).toBe(false);
    });

    it('renders Cash Drawer Settings OFF by default inside PosSetting and persists ON + mode changes', async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url === 'pos-settings') {
                return Promise.resolve({
                    data: { data: buildStore().getState().posSettings },
                });
            }
            if (url === 'denominations') {
                return Promise.resolve({
                    data: {
                        data: {
                            currency: { id: 1, code: 'USD', symbol: '$', name: 'US Dollar' },
                            denominations: USD_DENOMS,
                        },
                    },
                });
            }
            if (url === 'pos-terminals') {
                return Promise.resolve({ data: { data: [{ id: 1, name: 'Reg 1', code: 'REG-01' }] } });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        renderWithProviders(<PosSetting />);

        expect(screen.getByTestId('cash-drawer-settings-section')).toBeInTheDocument();
        expect(screen.getByTestId('cash-drawer-status-badge')).toHaveTextContent('Disabled');
        expect(screen.getByTestId('cash-drawer-disabled-banner')).toBeInTheDocument();

        // Master toggle ON exposes operation mode + handling + USD denominations (not hardcoded BDT)
        const masterSwitch = screen.getByLabelText('Enable Cash Drawer');
        fireEvent.click(masterSwitch);

        expect(screen.getByTestId('cash-drawer-status-badge')).toHaveTextContent('Hybrid Mode');
        expect(screen.getByTestId('cash-drawer-enabled-body')).toBeInTheDocument();
        await waitFor(() => {
            expect(screen.getByText(/USD \(\$\)/)).toBeInTheDocument();
        });

        // Switch to Physical Mode then Save Settings -> sends FormData to pos-settings/update
        fireEvent.click(screen.getByTestId('cd-mode-physical'));
        expect(screen.getByTestId('cash-drawer-status-badge')).toHaveTextContent('Physical Mode');

        const saveBtn = screen.getByRole('button', { name: /save/i });
        fireEvent.click(saveBtn);

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                'pos-settings/update',
                expect.any(FormData)
            );
        });

        const sentFormData = apiConfig.post.mock.calls.find(
            (call) => call[0] === 'pos-settings/update'
        )[1];
        expect(sentFormData.get('pos_cash_drawer_enabled')).toBe('true');
        expect(sentFormData.get('pos_cash_drawer_mode')).toBe('physical');
        expect(sentFormData.get('pos_cd_auto_open_on_cash_sale')).toBe('false');
    });

    it('supports custom denomination creation and currency default restoration', async () => {
        const onAddCustomDenomination = jest.fn().mockResolvedValue(true);
        const onRestoreDenominationDefaults = jest.fn().mockResolvedValue(true);

        renderWithProviders(
            <CashDrawerSettingsSection
                cashDrawerSettings={{ ...CASH_DRAWER_DEFAULTS, pos_cash_drawer_enabled: true }}
                onToggleMaster={jest.fn()}
                onModeChange={jest.fn()}
                onHandlingToggle={jest.fn()}
                bridgeSecretInput=""
                bridgeSecretConfigured={false}
                onBridgeSecretChange={jest.fn()}
                deviceConfig={{ connection_type: 'receipt_printer' }}
                onDeviceFieldChange={jest.fn()}
                currency={{ id: 2, code: 'USD', symbol: '$' }}
                denominations={USD_DENOMS}
                onToggleDenomination={jest.fn()}
                onAddCustomDenomination={onAddCustomDenomination}
                onRestoreDenominationDefaults={onRestoreDenominationDefaults}
                onTestDeviceCommand={jest.fn()}
            />
        );

        fireEvent.click(screen.getByRole('button', { name: /\+ Add Custom Denomination/i }));
        fireEvent.change(screen.getByLabelText(/Value/i), { target: { value: '2' } });
        fireEvent.change(screen.getByLabelText(/^Type$/i), { target: { value: 'note' } });
        fireEvent.click(screen.getByRole('button', { name: /Save Denomination/i }));

        await waitFor(() => {
            expect(onAddCustomDenomination).toHaveBeenCalledWith({
                value: 2,
                label: undefined,
                type: 'note',
                is_active: true,
            });
        });

        fireEvent.click(screen.getByRole('button', { name: /Restore Currency Defaults/i }));
        fireEvent.click(screen.getByRole('button', { name: /Restore Defaults/i }));

        await waitFor(() => {
            expect(onRestoreDenominationDefaults).toHaveBeenCalled();
        });
    });

    it('updates subtotal & total interactively in DenominationCounter', () => {
        const onChange = jest.fn();
        renderWithProviders(
            <DenominationCounter
                denominations={BDT_DENOMS}
                quantities={{ 1: 1, 5: 1 }}
                currencySymbol="৳"
                onChange={onChange}
            />
        );

        expect(screen.getByTestId('denomination-total')).toHaveTextContent('৳ 1,050.00');
        fireEvent.click(screen.getByLabelText('Increase 200'));

        expect(onChange).toHaveBeenCalled();
        const [, summary] = onChange.mock.calls[0];
        expect(summary.totalAmount).toBe(1250);
    });

    it('preserves Cash Drawer OFF compatibility in CashPaymentModel and enforces checkout denominations only when required', () => {
        // 1. Cash Drawer OFF -> hides drawer controls and submits cleanly (backward compatible regression)
        const onCashPaymentOff = jest.fn();
        const { unmount } = renderWithProviders(
            <CashPaymentModel
                cashPayment={true}
                handleCashPayment={jest.fn()}
                cashPaymentValue={{
                    notes: '',
                    payment_status: { value: 1, label: 'Paid' },
                    payment_details: [
                        { amount: '1350', payment_type: { value: 1, label: 'Cash', drawer_impact_type: 'cash' } },
                    ],
                }}
                onPaymentStatusChange={jest.fn()}
                onChangeInput={jest.fn()}
                onCashPayment={onCashPaymentOff}
                grandTotal="1350.00"
                totalQty="1"
                cartItemValue={{ discount: 0, shipping: 0, tax: 0 }}
                taxTotal="0.00"
                settings={{ attributes: { currency_symbol: '৳', pos_cash_drawer_enabled: 'false' } }}
                subTotal="1350.00"
                errors={{}}
                paymentTypeDefaultValue={[{ value: 1, label: 'Cash', drawer_impact_type: 'cash' }]}
                paymentTypeFilterOptions={[]}
                onChangeReturnChange={jest.fn()}
                handlePaymentDetailChange={jest.fn()}
                handleAddPayment={jest.fn()}
                handleRemovePayment={jest.fn()}
            />
        );

        expect(screen.queryByTestId('checkout-drawer-mode-badge')).not.toBeInTheDocument();
        expect(screen.queryByTestId('checkout-quick-tender')).not.toBeInTheDocument();
        fireEvent.click(screen.getByText(enMessages['globally.submit-btn']));
        expect(onCashPaymentOff).toHaveBeenCalledTimes(1);
        unmount();

        // 2. Cash Drawer ON + require_checkout_denominations=true blocks submit if denom quantities are empty
        const onCashPaymentReq = jest.fn();
        renderWithProviders(
            <CashPaymentModel
                cashPayment={true}
                handleCashPayment={jest.fn()}
                cashPaymentValue={{
                    notes: '',
                    payment_status: { value: 1, label: 'Paid' },
                    payment_details: [
                        { amount: '1350', payment_type: { value: 1, label: 'Cash', drawer_impact_type: 'cash' } },
                    ],
                }}
                onPaymentStatusChange={jest.fn()}
                onChangeInput={jest.fn()}
                onCashPayment={onCashPaymentReq}
                grandTotal="1350.00"
                totalQty="1"
                cartItemValue={{ discount: 0, shipping: 0, tax: 0 }}
                taxTotal="0.00"
                settings={{
                    attributes: {
                        currency_symbol: '৳',
                        pos_cash_drawer_enabled: 'true',
                        pos_cash_drawer_mode: 'hybrid',
                        pos_cd_denomination_tracking: 'true',
                        pos_cd_require_checkout_denominations: 'true',
                    },
                }}
                denominations={BDT_DENOMS}
                tenderedDenominations={{}}
                errors={{}}
                paymentTypeDefaultValue={[{ value: 1, label: 'Cash', drawer_impact_type: 'cash' }]}
                paymentTypeFilterOptions={[]}
                onPaymentTypeChange={jest.fn()}
                onChangeReturnChange={jest.fn()}
                handlePaymentDetailChange={jest.fn()}
                handleAddPayment={jest.fn()}
                handleRemovePayment={jest.fn()}
            />
        );

        expect(screen.getByTestId('checkout-drawer-mode-badge')).toHaveTextContent('Hybrid Mode');
        expect(screen.getByTestId('denomination-counter')).toBeInTheDocument();

        fireEvent.click(screen.getByText(enMessages['globally.submit-btn']));
        expect(onCashPaymentReq).not.toHaveBeenCalled();
        expect(
            screen.getByText(/Denomination breakdown is required for cash checkout/i)
        ).toBeInTheDocument();
    });

    it('opens shift with denomination breakdown and records Cash In/Out ledger entry with confirmation', async () => {
        apiConfig.get.mockResolvedValue({ data: { data: [{ id: 2, name: 'Counter 1', code: 'REG-01', is_active: true, is_default: true }] } });
        apiConfig.post.mockResolvedValue({ data: { data: { id: 44, opening_float: 1000 }, message: 'Opened' } });

        const onOpened = jest.fn();
        renderWithProviders(
            <ShiftOpeningModal
                show={true}
                onHide={jest.fn()}
                onOpened={onOpened}
                drawerSettings={{ ...CASH_DRAWER_DEFAULTS, pos_cash_drawer_enabled: true }}
                currency={{ id: 1, code: 'BDT', symbol: '৳' }}
                denominations={BDT_DENOMS}
                canOpenShift={true}
            />
        );

        fireEvent.click(screen.getByRole('button', { name: /Count by Denominations/i }));
        fireEvent.click(screen.getByLabelText('Increase 1000'));
        fireEvent.click(screen.getByRole('button', { name: /Open Register Shift/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                'pos-shifts/open',
                expect.objectContaining({
                    opening_float: 1000,
                    denominations: [{ denomination_id: 1, value: 1000, quantity: 1 }],
                })
            );
        });
        expect(onOpened).toHaveBeenCalled();

        // Cash In/Out confirmation flow
        apiConfig.post.mockClear();
        apiConfig.post.mockResolvedValue({ data: { data: { id: 99 }, message: 'Recorded' } });
        const onCompleted = jest.fn();

        renderWithProviders(
            <CashInOutModal
                show={true}
                onHide={jest.fn()}
                shift={{ id: 44 }}
                drawerSettings={{ ...CASH_DRAWER_DEFAULTS, pos_cash_drawer_enabled: true }}
                currency={{ id: 1, code: 'BDT', symbol: '৳' }}
                denominations={BDT_DENOMS}
                canRecordCashInOut={true}
                onCompleted={onCompleted}
            />
        );

        fireEvent.change(screen.getByLabelText(/Amount/i), { target: { value: '250' } });
        fireEvent.change(screen.getByLabelText(/Reason/i), {
            target: { value: 'Petty cash courier payout' },
        });
        fireEvent.click(screen.getByRole('button', { name: /Review Entry/i }));
        expect(screen.getByText(/Confirm Append-Only Ledger Entry/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Confirm & Post/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                'pos-shifts/cash-movement',
                expect.objectContaining({
                    shift_id: 44,
                    movement_type: 'cash_in',
                    amount: 250,
                    reason: 'Petty cash courier payout',
                }),
                expect.objectContaining({ headers: expect.objectContaining({ 'Idempotency-Key': expect.any(String) }) })
            );
        });
        expect(onCompleted).toHaveBeenCalled();
    });

    it('hides expected cash & variance for ordinary cashier in blind close, while showing variance when not blind', async () => {
        apiConfig.get.mockResolvedValue({
            data: {
                data: {
                    shift: { id: 50, assigned_cashier_id: 22 },
                    has_open_shift: true,
                    ledger_summary: {
                        opening_float: 500,
                        cash_sales: 1000,
                        cash_in: 0,
                        cash_out: 0,
                        cash_refunds: 0,
                        expected_closing_cash: 1500,
                    },
                },
            },
        });

        // Ordinary cashier (no view_all_pos_shifts / approve_shift_reconciliation) with blind close ON
        const { unmount } = renderWithProviders(
            <ShiftClosingModal
                show={true}
                onHide={jest.fn()}
                drawerSettings={{
                    ...CASH_DRAWER_DEFAULTS,
                    pos_cash_drawer_enabled: true,
                    pos_cd_blind_closing: true,
                }}
                currency={{ id: 1, code: 'BDT', symbol: '৳' }}
                denominations={BDT_DENOMS}
                allConfigData={{
                    roles: ['pos_operator'],
                    permissions: ['view_pos_screen'],
                }}
            />,
            {
                allConfigData: {
                    roles: ['pos_operator'],
                    permissions: ['view_pos_screen'],
                },
            }
        );

        await waitFor(() => {
            expect(screen.getByTestId('blind-close-hidden-expected')).toBeInTheDocument();
        });
        expect(screen.queryByTestId('expected-closing-cash')).not.toBeInTheDocument();
        expect(screen.queryByTestId('closing-variance-indicator')).not.toBeInTheDocument();
        unmount();

        // Standard close (blind close OFF) shows Expected Closing Cash & Shortage variance
        renderWithProviders(
            <ShiftClosingModal
                show={true}
                onHide={jest.fn()}
                drawerSettings={{
                    ...CASH_DRAWER_DEFAULTS,
                    pos_cash_drawer_enabled: true,
                    pos_cd_blind_closing: false,
                }}
                currency={{ id: 1, code: 'BDT', symbol: '৳' }}
                denominations={BDT_DENOMS}
                allConfigData={{
                    roles: ['pos_operator'],
                    permissions: ['view_pos_screen'],
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByTestId('expected-closing-cash')).toHaveTextContent('৳ 1,500.00');
        });
        fireEvent.change(screen.getByLabelText(/Counted Closing Cash/i), {
            target: { value: '1400' },
        });
        expect(screen.getByTestId('closing-variance-indicator')).toHaveTextContent('Shortage');
    });

    it('blocks non-admin supervisor self-approval in ShiftReconciliationView and checks permission helpers', async () => {
        const cashierPerms = resolveCashDrawerPermissions({
            roles: ['pos_operator'],
            permissions: ['view_pos_screen'],
        });
        expect(cashierPerms.canManageSettings).toBe(false);
        expect(cashierPerms.canCashInOut).toBe(false);
        expect(cashierPerms.canApproveReconciliation).toBe(false);

        const shiftDetail = {
            id: 88,
            assigned_cashier_id: 10,
            status: 'closed_pending_review',
            opening_float: 500,
            expected_closing_cash: 1500,
            counted_closing_cash: 1450,
            cash_variance: -50,
            currency: { code: 'BDT', symbol: '৳' },
            movements: [],
            drawer_events: [],
        };

        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith('pos-shifts?')) {
                return Promise.resolve({ data: { data: { data: [shiftDetail] } } });
            }
            if (url === 'pos-shifts/88') {
                return Promise.resolve({ data: { data: shiftDetail } });
            }
            if (url.startsWith('denominations')) {
                return Promise.resolve({ data: { data: { currency: null, denominations: BDT_DENOMS } } });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        renderWithProviders(<ShiftReconciliationView />, {
            loginUser: { id: 10 },
            allConfigData: {
                roles: ['system_preset_manager'],
                permissions: ['view_all_pos_shifts', 'approve_shift_reconciliation'],
            },
        });

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Inspect/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Inspect/i }));

        await waitFor(() => {
            expect(screen.getByTestId('self-approval-blocked')).toBeInTheDocument();
        });
        expect(screen.queryByRole('button', { name: /Submit Reconciliation/i })).not.toBeInTheDocument();
    });

    it('remediation CD-B-03/05/11: rejects zero-applied cash split, PAID underpayment, and emits no validateDOMNesting warnings', () => {
        const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
        const onCashPayment = jest.fn();

        // Redundant split: Card covers 1350 + Cash 500 on 1350 invoice
        const view1 = renderWithProviders(
            <CashPaymentModel
                cashPayment={true}
                handleCashPayment={jest.fn()}
                cashPaymentValue={{
                    notes: '',
                    payment_status: { value: 1, label: 'Paid' },
                    payment_details: [
                        { amount: '1350', payment_type: { value: 2, label: 'Card', drawer_impact_type: 'non_cash' } },
                        { amount: '500', payment_type: { value: 1, label: 'Cash', drawer_impact_type: 'cash' } },
                    ],
                }}
                onPaymentStatusChange={jest.fn()}
                onChangeInput={jest.fn()}
                onCashPayment={onCashPayment}
                grandTotal="1350.00"
                totalQty="1"
                cartItemValue={{ discount: 0, shipping: 0, tax: 0 }}
                taxTotal="0.00"
                settings={{
                    attributes: {
                        currency_symbol: '৳',
                        pos_cash_drawer_enabled: 'true',
                        pos_cash_drawer_mode: 'hybrid',
                        pos_cd_denomination_tracking: 'true',
                    },
                }}
                denominations={BDT_DENOMS}
                tenderedDenominations={{}}
                errors={{}}
                paymentTypeDefaultValue={[{ value: 1, label: 'Cash', drawer_impact_type: 'cash' }]}
                paymentTypeFilterOptions={[]}
                onPaymentTypeChange={jest.fn()}
                onChangeReturnChange={jest.fn()}
                handlePaymentDetailChange={jest.fn()}
                handleAddPayment={jest.fn()}
                handleRemovePayment={jest.fn()}
            />
        );
        fireEvent.click(screen.getByText(enMessages['globally.submit-btn']));
        expect(onCashPayment).not.toHaveBeenCalled();
        expect(
            view1.store.dispatchedActions.some((a) =>
                /Cash payment row is unnecessary because the invoice total is already covered/i.test(
                    String(a?.payload?.text || '')
                )
            )
        ).toBe(true);

        const domNestingCalls = consoleErrorSpy.mock.calls.filter((call) =>
            String(call[0] || '').includes('validateDOMNesting')
        );
        expect(domNestingCalls).toHaveLength(0);
        view1.unmount();

        // PAID underpayment: Cash 500 on 1350 invoice with Paid status
        const view2 = renderWithProviders(
            <CashPaymentModel
                cashPayment={true}
                handleCashPayment={jest.fn()}
                cashPaymentValue={{
                    notes: '',
                    payment_status: { value: 1, label: 'Paid' },
                    payment_details: [
                        { amount: '500', payment_type: { value: 1, label: 'Cash', drawer_impact_type: 'cash' } },
                    ],
                }}
                onPaymentStatusChange={jest.fn()}
                onChangeInput={jest.fn()}
                onCashPayment={onCashPayment}
                grandTotal="1350.00"
                totalQty="1"
                cartItemValue={{ discount: 0, shipping: 0, tax: 0 }}
                taxTotal="0.00"
                settings={{
                    attributes: {
                        currency_symbol: '৳',
                        pos_cash_drawer_enabled: 'true',
                        pos_cash_drawer_mode: 'hybrid',
                    },
                }}
                denominations={BDT_DENOMS}
                tenderedDenominations={{}}
                errors={{}}
                paymentTypeDefaultValue={[{ value: 1, label: 'Cash', drawer_impact_type: 'cash' }]}
                paymentTypeFilterOptions={[]}
                onPaymentTypeChange={jest.fn()}
                onChangeReturnChange={jest.fn()}
                handlePaymentDetailChange={jest.fn()}
                handleAddPayment={jest.fn()}
                handleRemovePayment={jest.fn()}
            />
        );

        fireEvent.click(screen.getByText(enMessages['globally.submit-btn']));
        expect(onCashPayment).not.toHaveBeenCalled();
        expect(
            view2.store.dispatchedActions.some((a) =>
                /Total applied payment amount is less than the grand total for a PAID sale/i.test(
                    String(a?.payload?.text || '')
                )
            )
        ).toBe(true);
        view2.unmount();
        consoleErrorSpy.mockRestore();
    });

    it('remediation CD-B-02/06/09/11: enforces blind RegisterDetails, disputed shift lock, host reload persistence, toggle preservation, and account owner RBAC', async () => {
        // CD-B-11: is_account_owner vs Store Admin
        const ownerPerms = resolveCashDrawerPermissions({
            roles: ['system_preset_admin'],
            permissions: [],
            is_account_owner: true,
        });
        const storeAdminPerms = resolveCashDrawerPermissions({
            roles: ['system_preset_admin'],
            permissions: ['manage_setting', 'view_pos_screen'],
            is_account_owner: false,
        });
        expect(ownerPerms.isAdminOrOwner).toBe(true);
        expect(storeAdminPerms.isAdminOrOwner).toBe(false);
        expect(storeAdminPerms.canManageSettings).toBe(true);
        expect(storeAdminPerms.canApproveReconciliation).toBe(false);

        // CD-B-02: RegisterDetailsModel & PosCloseRegisterDetailsModel hide blind closing amounts
        apiConfig.get.mockResolvedValue({ data: { data: { blind_closing: true, shift_id: 77 } } });
        const regView = renderWithProviders(
            <RegisterDetailsModel
                lgShow={true}
                setLgShow={jest.fn()}
                printRegisterDetails={jest.fn()}
                frontSetting={{ value: { currency_symbol: '৳' } }}
                allConfigData={{}}
                report={{ id: 77 }}
            />,
            {
                closeRegisterDetails: { blind_closing: true, shift_id: 77 },
            }
        );
        expect(screen.getByTestId('register-details-blind-notice')).toBeInTheDocument();
        regView.unmount();

        const closeView = renderWithProviders(
            <PosCloseRegisterDetailsModel
                showCloseDetailsModal={true}
                handleCloseRegisterDetails={jest.fn()}
                setShowCloseDetailsModal={jest.fn()}
            />,
            {
                closeRegisterDetails: { blind_closing: true, shift_id: 77 },
            }
        );
        expect(screen.getByTestId('close-register-blind-notice')).toBeInTheDocument();
        expect(document.querySelector('input[name="cash_in_hand_while_closing"]')).toHaveValue('');
        closeView.unmount();

        // CD-B-06: Disputed shift workflow (reviewer resolves without recount; same disputer blocked)
        const disputedShift = {
            id: 95,
            status: 'disputed',
            assigned_cashier_id: 22,
            disputed_by_user_id: 11,
            opening_float: 500,
            expected_closing_cash: 1500,
            counted_closing_cash: 1200,
            cash_variance: -300,
            assigned_cashier: { first_name: 'Cashier', last_name: 'A' },
        };
        apiConfig.get.mockImplementation((url) => {
            if (url === 'pos-shifts/95') {
                return Promise.resolve({ data: { data: disputedShift } });
            }
            if (String(url).startsWith('pos-shifts')) {
                return Promise.resolve({ data: { data: { data: [disputedShift] } } });
            }
            return Promise.resolve({ data: { data: [] } });
        });
        apiConfig.post.mockResolvedValue({ data: { data: { id: 95, status: 'reconciled' } } });

        const shiftView = renderWithProviders(<ShiftReconciliationView />, {
            loginUser: { id: 10 },
            allConfigData: {
                roles: ['system_preset_manager'],
                permissions: ['view_all_pos_shifts', 'approve_shift_reconciliation'],
            },
        });

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Inspect/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Inspect/i }));
        await waitFor(() => {
            expect(
                screen.getByText(/Resolve Disputed Shift \(Original Count Preserved\)/i)
            ).toBeInTheDocument();
        });
        expect(
            screen.queryByRole('button', { name: /Perform Supervisor Denomination Recount/i })
        ).not.toBeInTheDocument();
        fireEvent.change(screen.getByLabelText(/Approval \/ Audit Notes/i), {
            target: { value: 'Verified shortage receipt with store manager.' },
        });
        fireEvent.click(screen.getByRole('button', { name: /Submit Reconciliation/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                'pos-shifts/95/reconcile',
                expect.objectContaining({
                    status: 'reconciled',
                    resolve_dispute: true,
                    approval_notes: 'Verified shortage receipt with store manager.',
                })
            );
        });
        shiftView.unmount();

        // CD-B-09 & CD-B-11: Host persistence + toggle dependency preservation in PosSetting
        apiConfig.get.mockImplementation((url) => {
            if (url === 'pos-settings') {
                return Promise.resolve({
                    data: {
                        data: {
                            attributes: {
                                ...buildStore().getState().posSettings.attributes,
                                pos_cash_drawer_enabled: 'true',
                                pos_cash_drawer_mode: 'physical',
                                pos_cd_closing_cash_count: 'true',
                                pos_cd_blind_closing: 'true',
                                pos_cd_variance_tracking: 'true',
                            },
                        },
                    },
                });
            }
            if (url === 'denominations') {
                return Promise.resolve({
                    data: { data: { currency: { id: 1, code: 'BDT', symbol: '৳' }, denominations: BDT_DENOMS } },
                });
            }
            if (url === 'pos-terminals') {
                return Promise.resolve({ data: { data: [{ id: 1, name: 'Reg 1', code: 'REG-01' }] } });
            }
            if (url === 'cash-drawer/device-settings') {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 5,
                                terminal_id: 1,
                                name: 'LAN Drawer',
                                drawer_mode: 'physical',
                                connection_type: 'lan',
                                transport: 'network_tcp',
                                port: 9100,
                                connection_details: { host: '192.168.1.50' },
                            },
                        ],
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        renderWithProviders(<PosSetting />, {
            posSettings: {
                attributes: {
                    ...buildStore().getState().posSettings.attributes,
                    pos_cash_drawer_enabled: 'true',
                    pos_cash_drawer_mode: 'physical',
                    pos_cd_closing_cash_count: 'true',
                    pos_cd_blind_closing: 'true',
                    pos_cd_variance_tracking: 'true',
                },
            },
        });
        await waitFor(() => {
            expect(screen.getByDisplayValue('192.168.1.50')).toBeInTheDocument();
        });

        const closingSwitch = screen.getByLabelText(/Closing Cash Count/i);
        const blindSwitch = screen.getByLabelText(/Blind Closing/i);
        expect(blindSwitch).toBeChecked();
        fireEvent.click(closingSwitch);
        expect(blindSwitch).not.toBeChecked();
        fireEvent.click(closingSwitch);
        expect(blindSwitch).toBeChecked();
    });
});
