import React from 'react';
import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import Settings from '../components/settings/Settings';
import Prefixes from '../components/settings/Prefixes';
import CreateTransfer from '../components/transfers/CreateTransfer';
import { fetchAllCustomer } from '../store/action/customerAction';
import { fetchAllSuppliers } from '../store/action/supplierAction';
import { fetchSetting, editSetting, fetchCacheClear } from '../store/action/settingAction';
import { fetchAllWarehouses } from '../store/action/warehouseAction';
import { fetchStore } from '../store/action/storeAction';
import { fetchCurrencies } from '../store/action/currencyAction';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../components/header/HeaderTitle', () => ({ title }) => <h1>{title}</h1>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/components/loaders/Spinner', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/settings/SettingsDashboardCards', () => () => null);
jest.mock('../frontend/components/cart-product/EditHoldConfirmationModal', () => () => null);
jest.mock('../components/store/StoreForm', () => () => null);
jest.mock('../components/transfers/TransferForm', () => () => <div data-testid="transfer-form" />);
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
jest.mock('../store/action/supplierAction', () => ({
    fetchAllSuppliers: jest.fn(() => ({ type: 'FETCH_SUPPLIERS' })),
}));
jest.mock('../store/action/storeAction', () => ({
    fetchStore: jest.fn(() => ({ type: 'FETCH_STORE' })),
    addStore: jest.fn(),
    editStore: jest.fn(),
}));
jest.mock('../store/action/currencyAction', () => ({
    fetchCurrencies: jest.fn(() => ({ type: 'FETCH_CURRENCIES' })),
}));

const renderWithProviders = (ui, preloadedState) => {
    const store = createStore(() => preloadedState);
    return render(
        <IntlProvider locale="en" messages={{}} onError={() => {}}>
            <Provider store={store}>
                <MemoryRouter>{ui}</MemoryRouter>
            </Provider>
        </IntlProvider>
    );
};

describe('Phase 4 Step 2A Follow-up UI Guardrails', () => {
    beforeEach(() => {
        fetchSetting.mockClear();
        fetchSetting.mockImplementation(() => ({ type: 'FETCH_SETTING' }));
        editSetting.mockClear();
        editSetting.mockImplementation(() => ({ type: 'EDIT_SETTING' }));
        fetchCacheClear.mockClear();
        fetchCacheClear.mockImplementation(() => ({ type: 'FETCH_CACHE_CLEAR' }));
        fetchAllWarehouses.mockClear();
        fetchAllWarehouses.mockImplementation(() => ({ type: 'FETCH_WAREHOUSES' }));
        fetchStore.mockClear();
        fetchStore.mockImplementation(() => ({ type: 'FETCH_STORE' }));
        fetchCurrencies.mockClear();
        fetchCurrencies.mockImplementation(() => ({ type: 'FETCH_CURRENCIES' }));
        fetchAllCustomer.mockClear();
        fetchAllCustomer.mockImplementation(() => ({ type: 'FETCH_CUSTOMERS' }));
        fetchAllSuppliers.mockClear();
        fetchAllSuppliers.mockImplementation(() => ({ type: 'FETCH_SUPPLIERS' }));
    });

    test('Inventory-only plan opens Settings without requesting customers and hides Default Customer selector', () => {
        renderWithProviders(<Settings />, {
            customers: [],
            warehouses: [{ id: 1, attributes: { name: 'Main Warehouse' } }],
            currencies: [],
            dateFormat: { label: 'YYYY-MM-DD', value: 'y-m-d' },
            settings: {
                attributes: {
                    default_customer: 1,
                    customer_name: 'Walk-in Customer',
                    default_warehouse: 1,
                    warehouse_name: 'Main Warehouse',
                    date_format: 'y-m-d',
                    is_currency_right: '0',
                },
            },
            stores: [{ id: 1, attributes: { name: 'Inv Store', active: true } }],
            allConfigData: {
                entitlements: { pos_management: false, inventory_management: true },
            },
        });

        expect(fetchAllCustomer).not.toHaveBeenCalled();
        expect(screen.queryByText(/settings\.system-settings\.select\.default-customer\.label/)).not.toBeInTheDocument();
        expect(screen.getByText(/settings\.system-settings\.select\.default-warehouse\.label/)).toBeInTheDocument();
    });

    test('POS-enabled plan opens Settings and fetches customers for Default Customer selector', () => {
        renderWithProviders(<Settings />, {
            customers: [{ id: 1, attributes: { name: 'Walk-in Customer' } }],
            warehouses: [{ id: 1, attributes: { name: 'Main Warehouse' } }],
            currencies: [],
            dateFormat: { label: 'YYYY-MM-DD', value: 'y-m-d' },
            settings: {
                attributes: {
                    default_customer: 1,
                    customer_name: 'Walk-in Customer',
                    default_warehouse: 1,
                    warehouse_name: 'Main Warehouse',
                    date_format: 'y-m-d',
                    is_currency_right: '0',
                },
            },
            stores: [{ id: 1, attributes: { name: 'POS Store', active: true } }],
            allConfigData: {
                entitlements: { pos_management: true, inventory_management: true },
            },
        });

        expect(fetchAllCustomer).toHaveBeenCalledTimes(1);
        expect(screen.getByText(/settings\.system-settings\.select\.default-customer\.label/)).toBeInTheDocument();
    });

    test('Prefixes does not request customers regardless of plan', () => {
        renderWithProviders(<Prefixes />, {
            warehouses: [],
            currencies: [],
            isLoading: false,
            settings: { attributes: { purchase_code: 'PU', sale_code: 'SA' } },
        });

        expect(fetchAllCustomer).not.toHaveBeenCalled();
    });

    test('CreateTransfer does not dispatch unnecessary fetchAllSuppliers request', () => {
        renderWithProviders(<CreateTransfer />, {
            warehouses: [],
            totalRecord: 0,
        });

        expect(fetchAllSuppliers).not.toHaveBeenCalled();
        expect(screen.getByTestId('transfer-form')).toBeInTheDocument();
    });
});
