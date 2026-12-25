import React from 'react';
import '@testing-library/jest-dom';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { MemoryRouter } from 'react-router-dom';
import { applyMiddleware, createStore } from 'redux';
import thunk from 'redux-thunk';
import apiConfig from '../config/apiConfig';
import SaleDetails from '../components/sales/SaleDetails';
import Sales from '../components/sales/Sales';
import PaymentReport from '../components/report/paymentReport/PaymentReport';
import SaleReport from '../components/report/saleReport/SaleReport';
import ShiftReconciliationView from '../components/cashDrawer/ShiftReconciliationView';
import RegisterReport from '../components/report/registerReport/RegisterReport';
import A4PrintLayout from '../shared/documents/A4PrintLayout';
import ThermalPrintLayout from '../shared/documents/ThermalPrintLayout';
import PrintData from '../frontend/components/printModal/PrintData';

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

jest.mock('../components/header/HeaderTitle', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/documents/DocumentActionMenu', () => ({ documentData }) => (
    <div data-testid="mock-doc-action-menu" data-row-count={(documentData?.rows || []).length} />
));
jest.mock('../shared/reports/ReportCustomizationPanel', () => ({ columns = [], rows = [] }) => (
    <div data-testid="mock-report-panel" data-col-count={columns.length} data-row-count={rows.length} />
));

const MESSAGES = {
    'sale.details.title': 'Sale Details',
    'globally.detail.reference': 'Reference',
    'globally.detail.status': 'Status',
    'warehouse.title': 'Warehouse',
    'globally.detail.payment.status': 'Payment Status',
    'globally.detail.paid': 'Paid',
    'globally.detail.due': 'Due',
    'globally.detail.grand.total': 'Grand Total',
    'globally.detail.order.tax': 'Order Tax',
    'globally.detail.discount': 'Discount',
    'globally.detail.shipping': 'Shipping',
    'globally.detail.payment.details': 'Payment Details',
    'globally.detail.product': 'Product',
    'globally.detail.net.unit.price': 'Net Unit Price',
    'globally.detail.quantity': 'Quantity',
    'globally.detail.unit.price': 'Unit Price',
    'globally.detail.subtotal': 'Subtotal',
    'globally.detail.customer.info': 'Customer Info',
    'globally.detail.company.info': 'Company Info',
    'globally.detail.invoice.info': 'Invoice Info',
    'globally.detail.order.summary': 'Order Summary',
    'globally.react-table.column.created-date.label': 'Created On',
    'select.payment-type.label': 'Payment Method',
    'amount.title': 'Amount',
    'users.table.user.column.title': 'User',
    'customer.title': 'Customer',
    'sale.reports.title': 'Sale Reports',
    'sales.title': 'Sales',
    'register.report.title': 'Register Report',
    'status.filter.complated.label': 'Completed',
    'status.filter.received.label': 'Received',
    'payment-status.filter.unpaid.label': 'Unpaid',
    'payment-status.filter.partial.label': 'Partial',
    'react-data-table.date.column.label': 'Date',
    'react-data-table.action.column.label': 'Action',
};

const makeStore = (overrides = {}) => {
    const defaults = {
        sales: [
            {
                id: 1,
                attributes: {
                    date: '2026-12-25',
                    created_at: '2026-12-25T10:00:00Z',
                    reference_code: 'SA-101',
                    customer_name: 'Alice',
                    user_name: 'Cashier One',
                    cashier_name: 'Cashier One',
                    register_name: 'Front Till',
                    shift_reference: 'SH-10',
                    warehouse_name: 'Main WH',
                    status: 1,
                    payment_status: 1,
                    payment_type: 1,
                    payment_method_name: 'Card, Cash',
                    grand_total: 1350,
                    paid_amount: 1350,
                    applied_amount: 1350,
                    cash_applied: 550,
                    cash_tendered: 600,
                    change_returned: 50,
                    non_cash_amount: 800,
                    refund_amount: 0,
                    due_amount: 0,
                    discount: 0,
                    tax_amount: 0,
                    lifecycle_state: 'posted',
                },
            },
        ],
        saleDetails: {
            id: 1,
            reference_code: 'SA-101',
            date: '2026-12-25',
            status: 1,
            payment_status: 1,
            grand_total: 1350,
            paid_amount: 1350,
            discount: 0,
            tax_amount: 0,
            tax_rate: 0,
            shipping: 0,
            warehouse: { name: 'Main WH' },
            customer: { name: 'Alice', phone: '01700', email: 'a@b.com', address: 'Dhaka' },
            cashier: { id: 5, name: 'Cashier One' },
            register: { terminal_name: 'Front Till', shift_reference: 'SH-10' },
            sale_items: [],
            payment_allocations: [
                {
                    id: 11,
                    reference: 'PAY-1',
                    payment_date: '2026-12-25',
                    payment_method_name: 'Card',
                    is_cash: false,
                    amount_applied: 800,
                    cash_tendered: null,
                    change_returned: null,
                    cashier_name: 'Cashier One',
                    terminal_name: 'Front Till',
                    shift_reference: 'SH-10',
                    denominations: null,
                },
                {
                    id: 12,
                    reference: 'PAY-2',
                    payment_date: '2026-12-25',
                    payment_method_name: 'Cash',
                    is_cash: true,
                    amount_applied: 550,
                    cash_tendered: 600,
                    change_returned: 50,
                    cashier_name: 'Cashier One',
                    terminal_name: 'Front Till',
                    shift_reference: 'SH-10',
                    denominations: null,
                },
            ],
            payment_summary: {
                grand_total: 1350,
                applied_total: 1350,
                cash_tendered_total: 600,
                change_returned_total: 50,
                due_amount: 0,
            },
            cash_counts: [
                {
                    id: 21,
                    context: 'checkout_tendered',
                    total_amount: 600,
                    currency_symbol: '৳',
                    items: [
                        { id: 1, label: '500', display_label: '৳500', quantity: 1, subtotal: 500 },
                        { id: 2, label: '100', display_label: '৳100', quantity: 1, subtotal: 100 },
                    ],
                },
            ],
            refund_history: [
                {
                    id: 31,
                    reference_code: 'SR-31',
                    date: '2026-12-25',
                    refund_payment_method_name: 'Cash',
                    paid_amount: 100,
                    payment_status: 1,
                    lifecycle_state: 'posted',
                    terminal_name: 'Front Till',
                    shift_reference: 'SH-10',
                },
            ],
        },
        frontSetting: { value: { currency_symbol: '৳', store_name: 'Demo Store' } },
        allConfigData: {
            roles: ['admin'],
            permissions: ['manage_reports', 'view_sale', 'view_all_pos_shifts', 'approve_shift_reconciliation'],
            is_currency_right: '0',
            date_format: 'y-m-d',
        },
        loginUser: { id: 1 },
        warehouses: [],
        customers: [],
        paymentMethods: [],
        users: [],
        totalRecord: 1,
        isLoading: false,
        dates: {},
        taxes: [],
        settings: {},
        isCallSaleApi: false,
        isCallFetchDataApi: false,
        base: [],
        brands: [],
        productCategories: [],
        units: [],
        selectedLanguage: 'en',
        resetOption: false,
        dropDownToggle: false,
        registerReportDetails: [
            {
                id: 9,
                attributes: {
                    created_at: '2026-12-25T08:00:00Z',
                    closed_at: '2026-12-25T16:00:00Z',
                    cash_in_hand: 500,
                    cash_in_hand_while_closing: 1100,
                    user: { first_name: 'John', last_name: 'Doe', email: 'john@test.local' },
                },
            },
        ],
        ...overrides,
    };
    return createStore((state = defaults) => state, applyMiddleware(thunk));
};

const renderApp = (ui, storeOverrides = {}) => {
    const store = makeStore(storeOverrides);
    return render(
        <Provider store={store}>
            <IntlProvider locale="en" onError={() => {}} messages={MESSAGES}>
                <MemoryRouter>{ui}</MemoryRouter>
            </IntlProvider>
        </Provider>
    );
};

describe('Cash Drawer Reporting & Sales Integration UI', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        localStorage.clear();
        apiConfig.get.mockResolvedValue({ data: { data: [], meta: { total: 0 } } });
    });

    test('SaleDetails renders split cash/card breakdown, expandable historical denominations, and refund history', () => {
        renderApp(<SaleDetails />);

        expect(screen.getByTestId('sale-payment-breakdown')).toBeInTheDocument();
        expect(screen.getByText('Card')).toBeInTheDocument();
        expect(screen.getAllByText('Cash').length).toBeGreaterThanOrEqual(1);
        expect(screen.getByTestId('sale-refund-history')).toBeInTheDocument();
        expect(screen.getByText('SR-31')).toBeInTheDocument();

        const toggleBtn = screen.getByTestId('toggle-denomination-breakdown');
        fireEvent.click(toggleBtn);
        expect(screen.getByTestId('denomination-breakdown-panel')).toBeInTheDocument();
        expect(screen.getByText('৳500')).toBeInTheDocument();
        expect(screen.getByText('৳100')).toBeInTheDocument();
    });

    test('SaleDetails displays "Not recorded" when legacy cash payment has no denomination snapshot', () => {
        renderApp(<SaleDetails />, {
            saleDetails: {
                ...makeStore().getState().saleDetails,
                cash_counts: [],
                refund_history: [],
            },
        });

        fireEvent.click(screen.getByTestId('toggle-denomination-breakdown'));
        expect(screen.getByTestId('denomination-not-recorded')).toHaveTextContent('Not recorded');
    });

    test('Sales list supports optional configurable cash & register columns', () => {
        renderApp(<Sales />);
        expect(screen.queryByText('Cash Tendered')).not.toBeInTheDocument();

        fireEvent.click(screen.getByTestId('sales-columns-toggle'));
        expect(screen.getByTestId('sales-columns-menu')).toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Cash Tendered'));
        expect(screen.getByText('Cash Tendered')).toBeInTheDocument();
    });

    test('PaymentReport fetches store-wide payment report and displays distinct cash summary totals', async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith('payment-report')) {
                return Promise.resolve({
                    data: {
                        data: {
                            payments: {
                                total: 1,
                                data: [
                                    {
                                        id: 1,
                                        payment_reference: 'PAY-1',
                                        sale_id: 10,
                                        sale_reference: 'SA-10',
                                        payment_method_name: 'Cash',
                                        is_cash: true,
                                        amount_applied: 550,
                                        cash_tendered: 600,
                                        change_returned: 50,
                                        outstanding_due: 0,
                                        payment_status: 1,
                                        payment_status_label: 'Paid',
                                        cashier_name: 'Cashier One',
                                        register_name: 'Front Till',
                                        shift_reference: 'SH-10',
                                        payment_date: '2026-12-25',
                                    },
                                ],
                            },
                            summary: {
                                payment_count: 1,
                                distinct_sales_count: 1,
                                total_applied: 550,
                                cash_applied: 550,
                                cash_tendered: 600,
                                change_returned: 50,
                                non_cash_applied: 0,
                                outstanding_due: 0,
                            },
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [], meta: { total: 0 } } });
        });

        renderApp(<PaymentReport />);

        await waitFor(() => {
            expect(screen.getByText('PAY-1')).toBeInTheDocument();
        });
        expect(screen.getByTestId('payment-report-summary')).toHaveTextContent('Cash Applied');
        expect(screen.getByTestId('payment-report-summary')).toHaveTextContent('Cash Tendered');
        expect(screen.getByTestId('payment-report-summary')).toHaveTextContent('Change Returned');
    });

    test('SaleReport displays cash applied, tendered, change, non-cash, and refund summary', () => {
        renderApp(<SaleReport />);
        expect(screen.getByTestId('sale-report-summary')).toHaveTextContent('Cash Retained');
        expect(screen.getByTestId('sale-report-summary')).toHaveTextContent('Cash Tendered / Change');
        expect(screen.getByTestId('sale-report-summary')).toHaveTextContent('Refunds');
    });

    test('ShiftReconciliationView renders Overview KPIs, Movement Ledger, Denomination Report, and blind redaction', async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith('pos-shifts')) {
                return Promise.resolve({ data: { data: { data: [] } } });
            }
            if (url.startsWith('cash-drawer/reports')) {
                return Promise.resolve({
                    data: {
                        data: {
                            blind_closing_restricted: false,
                            overview: {
                                blind_closing: false,
                                opening_cash: 500,
                                cash_sales: 400,
                                cash_refunds: 100,
                                cash_in: 50,
                                cash_out: 25,
                                expected_cash: 825,
                                actual_cash: 825,
                                variance: 0,
                            },
                            movements: {
                                data: [
                                    {
                                        id: 1,
                                        movement_reference: 'CDM-1',
                                        movement_type: 'cash_in',
                                        direction: 'in',
                                        amount: 50,
                                        reason: 'Float topup',
                                        user_name: 'Cashier One',
                                        register_name: 'Front Till',
                                        shift_reference: 'SH-1',
                                        occurred_at: '2026-12-25T10:00:00Z',
                                    },
                                ],
                                last_page: 1,
                            },
                            denominations: {
                                blind_closing: false,
                                summary: { notes_total: 500, coins_total: 50, total_value: 550 },
                                items: [
                                    { label: '500', display_label: '৳500', denomination_type: 'note', quantity: 1, total_value: 500 },
                                    { label: '5', display_label: '৳5', denomination_type: 'coin', quantity: 10, total_value: 50 },
                                ],
                                by_shift: [],
                            },
                            reconciliation: [],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: { denominations: [] } } });
        });

        renderApp(<ShiftReconciliationView />);

        await waitFor(() => {
            expect(screen.getByTestId('cash-drawer-overview')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByText('Cash Movement Ledger'));
        expect(screen.getByTestId('cash-drawer-movements-section')).toHaveTextContent('CDM-1');

        fireEvent.click(screen.getByText('Denomination Reports'));
        expect(screen.getByTestId('cash-drawer-denominations-section')).toHaveTextContent('Notes Total');
        expect(screen.getByTestId('cash-drawer-denominations-section')).toHaveTextContent('Coins Total');
    });

    test('RegisterReport passes corrected user last_name and rows into DocumentActionMenu', () => {
        renderApp(<RegisterReport />);
        fireEvent.click(screen.getByText('Register History Report'));
        expect(screen.getByText('John Doe')).toBeInTheDocument();
        expect(screen.getByTestId('mock-doc-action-menu')).toHaveAttribute('data-row-count', '1');
    });

    test('A4PrintLayout & ThermalPrintLayout show Cash Received, Change Returned, Cashier, and exclude internal drawer variance', () => {
        const doc = {
            title: 'SALES INVOICE',
            reference: 'SA-101',
            date: '2026-12-25',
            cashier: 'Cashier One',
            register: 'Front Till',
            store: { name: 'Demo Store' },
            items: [{ name: 'Coffee', quantity: 1, unit_price: 1350, subtotal: 1350 }],
            summary: { grandTotal: 1350 },
            payment: {
                method_summary: 'Card, Cash',
                paid: 1350,
                tendered: 600,
                change: 50,
                due: 0,
                allocations: [
                    { method: 'Card', applied: 800 },
                    { method: 'Cash', applied: 550 },
                ],
            },
        };

        const { container } = render(
            <div>
                <A4PrintLayout documentData={doc} currencySymbol="৳" />
                <ThermalPrintLayout documentData={doc} currencySymbol="৳" />
            </div>
        );

        expect(container).toHaveTextContent('Cash Received');
        expect(container).toHaveTextContent('Change Returned');
        expect(container).toHaveTextContent('Cashier One');
        expect(container).not.toHaveTextContent('Expected Closing');
    });

    test('PrintData renders exact paid_amount (not grandTotal + change), split rows, and optional denominations', () => {
        const paymentPrint = {
            reference_code: 'SA-202',
            grandTotal: 1350,
            paid_amount: 1350,
            tendered_amount: 600,
            changeReturn: 50,
            tax: 0,
            taxTotal: 0,
            discount: 0,
            shipping: 0,
            subTotal: 1350,
            payment_status: { value: 1 },
            payment_method_summary: 'Card, Cash',
            payment_allocations: [
                { payment_method_name: 'Card', amount_applied: 800, cash_tendered: 800, change_returned: 0 },
                { payment_method_name: 'Cash', amount_applied: 550, cash_tendered: 600, change_returned: 50 },
            ],
            tendered_denominations: [{ value: 500, label: '500', quantity: 1 }, { value: 100, label: '100', quantity: 1 }],
            products: [{ name: 'Item A', code: 'A1', quantity: 1, product_price: 1350, tax_amount: 0, tax_value: 0, discount_amount: 0, sale_unit_name: 'pc' }],
            frontSetting: { value: { store_name: 'Demo Store', currency_symbol: '৳' } },
            settings: { attributes: { currency_symbol: '৳', show_logo_in_receipt: '0', show_tax_discount_shipping: '0', show_tax: '0' } },
        };

        const { container } = renderApp(
            <PrintData
                updateProducts={paymentPrint}
                allConfigData={{ is_currency_right: '0', date_format: 'y-m-d' }}
                settings={paymentPrint.settings}
                paymentType="Cash"
                taxes={[]}
            />
        );

        expect(container).toHaveTextContent('Card');
        expect(container).toHaveTextContent('Cash');
        expect(container).toHaveTextContent('Cash Received');
        expect(container).toHaveTextContent('Cash Denomination Breakdown');
        expect(container).not.toHaveTextContent('1,400');
        expect(container).not.toHaveTextContent('1400');
    });

    test('ShiftReconciliationView displays Shift Reference, Closing Time, Store/Cashier/Register filters, by_cashier denominations, and Dispute History', async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith('pos-terminals')) {
                return Promise.resolve({ data: { data: [{ id: 3, name: 'Front Till' }] } });
            }
            if (url.startsWith('pos-shifts')) {
                return Promise.resolve({
                    data: {
                        data: {
                            data: [
                                {
                                    id: 7,
                                    reference_code: 'SH-7',
                                    assigned_cashier_id: 5,
                                    assigned_cashier: { first_name: 'Cashier', last_name: 'One' },
                                    terminal: { name: 'Front Till' },
                                    opened_at: '2026-12-25T08:00:00Z',
                                    closed_at: '2026-12-25T16:00:00Z',
                                    status: 'disputed',
                                    opening_float: 500,
                                    expected_closing_cash: 900,
                                    counted_closing_cash: 850,
                                    cash_variance: -50,
                                    currency: { symbol: '৳' },
                                },
                            ],
                            last_page: 2,
                            total: 20,
                        },
                    },
                });
            }
            if (url.startsWith('cash-drawer/reports')) {
                return Promise.resolve({
                    data: {
                        data: {
                            blind_closing_restricted: false,
                            overview: { blind_closing: false, opening_cash: 500, cash_sales: 400, cash_refunds: 0, cash_in: 0, cash_out: 0, expected_cash: 900, actual_cash: 850, variance: -50 },
                            movements: { data: [], last_page: 1 },
                            denominations: {
                                blind_closing: false,
                                summary: { notes_total: 800, coins_total: 50, total_value: 850 },
                                items: [],
                                by_cashier: [{ cashier_id: 5, cashier_name: 'Cashier One', notes_total: 800, coins_total: 50, total_value: 850 }],
                                by_shift: [{ shift_id: 7, shift_reference: 'SH-7', store_name: 'Main Store', register_name: 'Front Till', cashier_name: 'Cashier One', notes_total: 800, coins_total: 50, total_value: 850 }],
                            },
                            reconciliation: [
                                {
                                    shift_id: 7,
                                    shift_reference: 'SH-7',
                                    register_name: 'Front Till',
                                    cashier_name: 'Cashier One',
                                    status: 'disputed',
                                    expected_closing_cash: 900,
                                    actual_closing_cash: 850,
                                    cash_variance: -50,
                                    approver_name: 'Manager',
                                    approved_at: '2026-12-25T16:15:00Z',
                                    approval_notes: 'Shortage flagged',
                                    dispute_history: [{ id: 91, action: 'reconcile_disputed', actor_name: 'Manager', reason: 'Short by 50', created_at: '2026-12-25T16:15:00Z' }],
                                },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: { denominations: [] } } });
        });

        renderApp(<ShiftReconciliationView />, {
            stores: [{ id: 1, name: 'Main Store' }, { id: 2, name: 'Branch Store' }],
            users: [{ id: 5, attributes: { first_name: 'Cashier', last_name: 'One' } }],
        });

        await waitFor(() => {
            expect(screen.getByText('SH-7')).toBeInTheDocument();
        });
        expect(screen.getByLabelText('Filter shifts by store')).toBeInTheDocument();
        expect(screen.getByLabelText('Filter shifts by cashier')).toBeInTheDocument();
        expect(screen.getByLabelText('Filter shifts by register')).toBeInTheDocument();
        expect(screen.getByText('Next')).toBeInTheDocument();

        fireEvent.click(screen.getByText('Denomination Reports'));
        expect(screen.getByTestId('cash-drawer-denominations-section')).toHaveTextContent('Main Store');
        expect(screen.getByTestId('cash-drawer-denominations-section')).toHaveTextContent('Cashier One');

        fireEvent.click(screen.getByText('Reconciliation & Disputes'));
        fireEvent.click(screen.getByText('View 1 audit event(s)'));
        expect(screen.getByText(/Short by 50/)).toBeInTheDocument();
    });
});
