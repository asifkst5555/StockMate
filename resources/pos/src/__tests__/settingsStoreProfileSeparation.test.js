import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import Settings from '../components/settings/Settings';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../components/header/HeaderTitle', () => ({ title }) => <h1>{title}</h1>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/settings/SettingsDashboardCards', () => () => null);
jest.mock('../frontend/components/cart-product/EditHoldConfirmationModal', () => () => null);
jest.mock('../store/action/settingAction', () => ({
    fetchSetting: jest.fn(() => ({ type: 'FETCH_SETTING' })),
    editSetting: jest.fn(() => ({ type: 'EDIT_SETTING' })),
    fetchCacheClear: jest.fn(() => ({ type: 'FETCH_CACHE_CLEAR' })),
}));
jest.mock('../store/action/customerAction', () => ({
    fetchAllCustomer: jest.fn(() => ({ type: 'FETCH_CUSTOMERS' })),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: jest.fn(() => ({ type: 'FETCH_WAREHOUSES' })),
}));
jest.mock('../store/action/storeAction', () => ({
    fetchStore: jest.fn(() => ({ type: 'FETCH_STORE' })),
    addStore: jest.fn(),
    editStore: jest.fn(),
}));
jest.mock('../store/action/currencyAction', () => ({
    fetchCurrencies: jest.fn(() => ({ type: 'FETCH_CURRENCIES' })),
}));

describe('Settings & Store Profile Separation UI', () => {
    test('Settings displays Store Profile summary card, omits duplicate branding inputs, and opens StoreForm on Edit Store Profile', () => {
        const mockStore = createStore(() => ({
            customers: [{ id: 1, attributes: { name: 'Walk-in Customer' } }],
            warehouses: [{ id: 2, attributes: { name: 'Main Warehouse' } }],
            currencies: [{ id: 1, attributes: { name: 'Bangladeshi Taka', code: 'BDT', symbol: '৳' } }],
            dateFormat: { label: 'YYYY-MM-DD', value: 'y-m-d' },
            settings: {
                attributes: {
                    default_customer: 1,
                    customer_name: 'Walk-in Customer',
                    default_warehouse: 2,
                    warehouse_name: 'Main Warehouse',
                    date_format: 'y-m-d',
                    is_currency_right: '0',
                    currency_symbol: '৳',
                },
            },
            stores: [
                {
                    id: 1062,
                    attributes: {
                        name: 'Store 1062',
                        display_name: 'Hishna Kushtia',
                        phone: '01749-560393',
                        email: 'hishna@test.local',
                        formatted_address: 'Mirpur, Kushtia',
                        currency_symbol: '৳',
                        default_print_format: '80mm',
                        active: true,
                    },
                },
            ],
        }));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={mockStore}>
                    <MemoryRouter>
                        <Settings />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        const summary = screen.getByTestId('store-profile-summary-card');
        expect(summary).toHaveTextContent('Store 1062');
        expect(summary).toHaveTextContent('Store #1062');
        expect(summary).toHaveTextContent('Hishna Kushtia');
        expect(summary).toHaveTextContent('01749-560393');
        expect(summary).toHaveTextContent('hishna@test.local');
        expect(summary).toHaveTextContent('Default Print: 80MM');
        expect(screen.getByTestId('store-summary-logo-box')).toHaveClass('sm-summary-logo-box');

        // Duplicate inputs must NOT exist inside General Settings
        expect(screen.queryByPlaceholderText(/Company Phone/i)).not.toBeInTheDocument();
        expect(screen.queryByPlaceholderText(/Postal Code/i)).not.toBeInTheDocument();

        // Operational preferences card must exist
        expect(screen.getByTestId('operational-settings-card')).toHaveTextContent('Operational & Display Preferences');

        // Clicking Edit Store Profile opens the Store Profile modal
        fireEvent.click(screen.getByText('Edit Store Profile'));
        expect(screen.getByText('Edit Store Profile', { selector: '.modal-title' })).toBeInTheDocument();
        expect(screen.getByDisplayValue('Hishna Kushtia')).toBeInTheDocument();
    });

    test('Settings summary card handles missing logo, missing email, missing phone, and incomplete address gracefully', () => {
        const minimalStore = createStore(() => ({
            customers: [],
            warehouses: [],
            currencies: [],
            dateFormat: { label: 'YYYY-MM-DD', value: 'y-m-d' },
            settings: { attributes: { date_format: 'y-m-d', currency_symbol: '৳' } },
            stores: [
                {
                    id: 1063,
                    attributes: {
                        name: 'Minimal Store 1063',
                        active: true,
                    },
                },
            ],
        }));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={minimalStore}>
                    <MemoryRouter>
                        <Settings />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        const summary = screen.getByTestId('store-profile-summary-card');
        expect(summary).toHaveTextContent('Minimal Store 1063');
        expect(summary).toHaveTextContent('Store #1063');
        expect(summary).toHaveTextContent('Default Print: A4');
    });
});
