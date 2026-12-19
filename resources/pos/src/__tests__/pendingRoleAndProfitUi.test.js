import React from 'react';
import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import { IntlProvider } from 'react-intl';
import AdminApp from '../AdminApp';
import ProfitLossReport from '../components/report/ProfitLossReport/ProfitLossReport';
import { Tokens } from '../constants';

jest.mock('../shared/components/loaders/TopProgressBar', () => ({ isLoading }) => (
    <div data-testid="top-progress-bar" data-loading={String(Boolean(isLoading))} />
));

jest.mock('../components/MasterLayout', () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));

jest.mock('../shared/reports/ReportCustomizationPanel', () => () => (
    <div data-testid="report-customization-panel" />
));

jest.mock('../shared/datepicker/DateRangePicker', () => () => (
    <div data-testid="date-range-picker" />
));

jest.mock('../store/action/profitAndLossReportAction', () => ({
    fetchProfitAndLossReports: () => ({ type: 'FETCH_PROFIT_AND_LOSS_MOCK' }),
}));

describe('Bug 2: Role-less User & Access Denied Handling in AdminApp', () => {
    beforeEach(() => {
        window.localStorage.setItem(Tokens.ADMIN, 'test-token');
        window.localStorage.setItem(Tokens.USER, 'norole@stockmate.test');
        window.localStorage.setItem(Tokens.FIRST_NAME, 'NoRole');
        window.localStorage.setItem(Tokens.LAST_NAME, 'User');
    });

    afterEach(() => {
        window.localStorage.clear();
    });

    test('renders PendingRoleAssignmentPage instead of blank screen when user has no role after config loads', () => {
        const store = createStore(() => ({
            config: [],
            allConfigData: {
                has_role: false,
                roles: [],
                permissions: [],
                is_sub_user: true,
            },
            loginUser: {
                roles: null,
                has_role: false,
                user: { email: 'norole@stockmate.test', first_name: 'NoRole', last_name: 'User' },
            },
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter initialEntries={['/user/dashboard']}>
                        <AdminApp config={[]} />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId('pending-role-assignment-page')).toBeInTheDocument();
        expect(screen.getByText('Role Assignment Pending')).toBeInTheDocument();
        expect(screen.getByText('norole@stockmate.test')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Sign Out/i })).toBeInTheDocument();
        expect(screen.queryByTestId('top-progress-bar')).not.toBeInTheDocument();
    });

    test('renders Access Denied page instead of blank screen or login loop when cashier visits unauthorized route', () => {
        const store = createStore(() => ({
            config: ['manage_pos_screen', 'manage_sale'],
            allConfigData: {
                has_role: true,
                roles: ['cashier'],
                permissions: ['manage_pos_screen', 'manage_sale'],
                entitlements: { pos_management: true },
                is_expired: false,
            },
            loginUser: {
                roles: 'cashier',
                has_role: true,
                user: { email: 'cashier@stockmate.test', first_name: 'Cashier', last_name: 'User' },
            },
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter initialEntries={['/user/dashboard']}>
                        <AdminApp config={['manage_pos_screen', 'manage_sale']} />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId('pending-role-assignment-page')).toBeInTheDocument();
        expect(screen.getByText('Access Denied')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Go to Allowed Workspace/i })).toBeInTheDocument();
    });

    test('shows TopProgressBar only while initial config is still loading', () => {
        const store = createStore(() => ({
            config: [],
            allConfigData: {},
            loginUser: {},
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter initialEntries={['/user/dashboard']}>
                        <AdminApp config={[]} />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId('top-progress-bar')).toBeInTheDocument();
    });
});

describe('Bug 1: Profit & Loss UI displays Net Profit and Cost Basis Notice', () => {
    test('renders Gross Profit, Net Profit, and missing cost notice when flagged', () => {
        const messages = {
            'profit-loss.reports.title': 'Profit & Loss',
            'sales.title': 'Sales',
            'purchases.title': 'Purchases',
            'sales-return.title': 'Sales Return',
            'purchases.return.title': 'Purchase Return',
            'expenses.title': 'Expenses',
            'global.revenue.title': 'Revenue',
            'global.gross-profit.title': 'Gross Profit',
            'global.payment-received.title': 'Payments Received',
            'product.input.product-cost.label': 'Product Cost',
        };

        const store = createStore(() => ({
            frontSetting: { value: { currency_symbol: '৳' } },
            allConfigData: { is_currency_right: 'false' },
            profitAndLossReport: {
                sales: 950,
                purchases: 800,
                sale_returns: 0,
                purchase_returns: 0,
                expenses: 30,
                Revenue: 950,
                product_cost: 800,
                gross_profit: 150,
                net_profit: 120,
                payments_received: 950,
                sales_payment_amount: 950,
                missing_cost_item_count: 1,
                cost_source: 'mixed',
            },
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MemoryRouter>
                        <ProfitLossReport />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText('Net Profit')).toBeInTheDocument();
        expect(screen.getByText(/120\.00/)).toBeInTheDocument();
        expect(screen.getByText(/Cost Basis Notice:/i)).toBeInTheDocument();
        expect(screen.getByText(/1 sold line item\(s\) have missing\/zero cost data/i)).toBeInTheDocument();
    });
});
