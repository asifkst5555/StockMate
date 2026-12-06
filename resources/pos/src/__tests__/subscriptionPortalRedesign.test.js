import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { applyMiddleware, createStore } from 'redux';
import thunk from 'redux-thunk';
import { MemoryRouter } from 'react-router-dom';
import SubscriptionPortal from '../components/subscription-portal';
import UsageQuotaCard from '../components/subscription-portal/UsageQuotaCard';
import SubscriptionStatusCard from '../components/subscription-portal/SubscriptionStatusCard';
import subscriptionPortalReducer, { initialState } from '../store/reducers/subscriptionPortalReducer';
import { portalActionType } from '../constants';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../store/action/subscriptionPortalAction', () => ({
    ...jest.requireActual('../store/action/subscriptionPortalAction'),
    fetchPortalSubscription: jest.fn(() => ({ type: 'FETCH_PORTAL_SUBSCRIPTION_MOCK' })),
    fetchPortalUsage: jest.fn(() => ({ type: 'FETCH_PORTAL_USAGE_MOCK' })),
    fetchPortalPlans: jest.fn(() => ({ type: 'FETCH_PORTAL_PLANS_MOCK' })),
    fetchPortalHistory: jest.fn(() => ({ type: 'FETCH_PORTAL_HISTORY_MOCK' })),
    fetchPortalPayments: jest.fn(() => ({ type: 'FETCH_PORTAL_PAYMENTS_MOCK' })),
}));

const samplePortalState = (overrides = {}) => ({
    subscriptionPortal: {
        ...initialState,
        subscription: {
            is_owner: true,
            lifecycle_state: 'TRIAL',
            is_trial: true,
            is_in_grace: false,
            days_remaining: 11,
            grace_days_remaining: 0,
            subscription: {
                id: 10,
                plan_id: 2,
                plan_name: 'Starter Growth',
                plan_tier: 'starter',
                plan_amount: '29.00',
                currency_symbol: '$',
                start_date: '2026-12-01',
                end_date: '2026-12-16',
                payment_type_label: 'Free Trial',
                status_label: 'Active',
                plan: { frequency_label: 'month' },
            },
        },
        usage: {
            plan_name: 'Starter Growth',
            quotas: {
                stores: { used: 1, limit: 3, is_unlimited: false, percentage: 33, is_over: false },
                products: { used: 45, limit: null, is_unlimited: true, percentage: 0, is_over: false },
                warehouses: { used: 2, limit: 5, is_unlimited: false, percentage: 40, is_over: false },
                users: { used: 3, limit: 10, is_unlimited: false, percentage: 30, is_over: false },
                monthly_sales: { used: 120, limit: 1000, is_unlimited: false, percentage: 12, is_over: false },
            },
        },
        plans: [
            {
                id: 2,
                name: 'Starter Growth',
                tier: 'starter',
                price: '29.00',
                currency_symbol: '$',
                frequency: 2,
                frequency_label: 'month',
                trial_days: 14,
                limits: { max_stores: 3, max_warehouses: 5, max_products: -1, max_users: 10, max_customers: -1 },
                features: { pos: true, inventory_management: true, barcode: true, hrm: false },
            },
        ],
        ...overrides,
    },
});

describe('Subscription Portal Redesign & Usage Loading Fix', () => {
    beforeEach(() => {
        const actions = require('../store/action/subscriptionPortalAction');
        actions.fetchPortalSubscription.mockImplementation(() => ({ type: 'FETCH_PORTAL_SUBSCRIPTION_MOCK' }));
        actions.fetchPortalUsage.mockImplementation(() => ({ type: 'FETCH_PORTAL_USAGE_MOCK' }));
        actions.fetchPortalPlans.mockImplementation(() => ({ type: 'FETCH_PORTAL_PLANS_MOCK' }));
        actions.fetchPortalHistory.mockImplementation(() => ({ type: 'FETCH_PORTAL_HISTORY_MOCK' }));
        actions.fetchPortalPayments.mockImplementation(() => ({ type: 'FETCH_PORTAL_PAYMENTS_MOCK' }));
    });

    test('renders Subscription & Billing header, 5 tabs, status card, and real usage quotas (not stuck loading)', () => {
        const store = createStore(() => samplePortalState(), applyMiddleware(thunk));

        render(
            <Provider store={store}>
                <MemoryRouter>
                    <SubscriptionPortal />
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByText('Subscription & Billing')).toBeInTheDocument();
        expect(screen.getByText('Manage your subscription, usage, payments and billing history.')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: /Upgrade Plan/i })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: /Legacy View/i })).not.toBeInTheDocument();
        expect(screen.getByTestId('portal-header-status-badge')).toHaveTextContent('TRIAL');

        // 5 tabs
        expect(screen.getByRole('tab', { name: /Overview/i })).toBeInTheDocument();
        expect(screen.getByRole('tab', { name: /Available Plans/i })).toBeInTheDocument();
        expect(screen.getByRole('tab', { name: /Private Offers/i })).toBeInTheDocument();
        expect(screen.getByRole('tab', { name: /Subscription History/i })).toBeInTheDocument();
        expect(screen.getByRole('tab', { name: /Payment History/i })).toBeInTheDocument();

        // Status card shows Trial Ends (not misleading renewal) and Trial Days Remaining
        const statusCard = screen.getByTestId('subscription-status-card');
        expect(statusCard).toHaveTextContent('Starter Growth');
        expect(statusCard).toHaveTextContent('Trial Ends');
        expect(statusCard).toHaveTextContent('11 days');

        // Usage card renders actual quotas instead of getting stuck on Loading
        const usageCard = screen.getByTestId('usage-quota-card');
        expect(usageCard).not.toHaveTextContent('Loading usage data');
        expect(screen.getByTestId('quota-item-stores')).toHaveTextContent('1 / 3');
        expect(screen.getByTestId('quota-item-stores')).toHaveTextContent('2 remaining');
        expect(screen.getByTestId('quota-item-products')).toHaveTextContent('45 / Unlimited');
        expect(screen.getByTestId('quota-item-warehouses')).toHaveTextContent('2 / 5');
        expect(screen.getByTestId('quota-item-monthly_sales')).toHaveTextContent('120 / 1000');

        // Switching to Available Plans highlights Current Plan
        fireEvent.click(screen.getByRole('tab', { name: /Available Plans/i }));
        expect(screen.getByText('Current Plan')).toBeInTheDocument();
    });

    test('UsageQuotaCard handles object loading prop safely, skeleton loading, empty state, and error retry', () => {
        const onRetry = jest.fn();

        // Passing loading object with usage: false must NOT spin forever
        const { rerender } = render(
            <UsageQuotaCard usage={null} loading={{ usage: false }} error={null} onRetry={onRetry} />
        );
        expect(screen.getByTestId('usage-empty-state')).toBeInTheDocument();

        // Skeleton loading
        rerender(<UsageQuotaCard usage={null} loading={true} error={null} onRetry={onRetry} />);
        expect(screen.getByTestId('usage-loading-skeleton')).toBeInTheDocument();

        // Error state with retry
        rerender(<UsageQuotaCard usage={null} loading={false} error="Network error" onRetry={onRetry} />);
        expect(screen.getByTestId('usage-error-state')).toHaveTextContent('Network error');
        fireEvent.click(screen.getByRole('button', { name: /Retry/i }));
        expect(onRetry).toHaveBeenCalledTimes(1);
    });

    test('SubscriptionStatusCard renders error retry and free plan label cleanly', () => {
        const onRetry = jest.fn();
        const { rerender } = render(
            <SubscriptionStatusCard error="Failed to load subscription" onRetry={onRetry} />
        );
        expect(screen.getByTestId('subscription-error-state')).toHaveTextContent('Failed to load subscription');
        fireEvent.click(screen.getByRole('button', { name: /Retry/i }));
        expect(onRetry).toHaveBeenCalledTimes(1);

        rerender(
            <SubscriptionStatusCard
                subscription={{ plan_name: 'Free Starter', plan_amount: '0.00', start_date: '2026-12-01', end_date: '2027-12-01' }}
                lifecycleState="ACTIVE"
                isTrial={false}
            />
        );
        expect(screen.getByTestId('subscription-status-card')).toHaveTextContent('Free Plan');
        expect(screen.getByTestId('subscription-status-card')).toHaveTextContent('Plan Valid Until');
    });

    test('reducer tracks errors cleanly on SET_PORTAL_ERROR and clears on SET_PORTAL_LOADING=true', () => {
        const s1 = subscriptionPortalReducer(initialState, {
            type: portalActionType.SET_PORTAL_ERROR,
            payload: { key: 'usage', value: 'Usage timeout' },
        });
        expect(s1.errors.usage).toBe('Usage timeout');

        const s2 = subscriptionPortalReducer(s1, {
            type: portalActionType.SET_PORTAL_LOADING,
            payload: { key: 'usage', value: true },
        });
        expect(s2.loading.usage).toBe(true);
        expect(s2.errors.usage).toBeNull();
    });
});
