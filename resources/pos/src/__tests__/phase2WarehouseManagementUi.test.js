import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { applyMiddleware, createStore } from 'redux';
import thunk from 'redux-thunk';
import { MemoryRouter } from 'react-router-dom';
import Warehouses from '../components/warehouse/Warehouses';
import StoreForm from '../components/store/StoreForm';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/warehouse/DeleteWarehouse', () => () => null);
jest.mock('../store/action/warehouseAction', () => ({
    fetchWarehouses: jest.fn(() => ({ type: 'FETCH_WAREHOUSES' })),
    fetchAllWarehouses: jest.fn(() => ({ type: 'FETCH_ALL_WAREHOUSES' })),
    toggleWarehouseStatus: jest.fn(() => () => Promise.resolve({ ok: true })),
}));
jest.mock('../store/action/storeAction', () => ({
    fetchStore: jest.fn(() => ({ type: 'FETCH_STORE' })),
    addStore: jest.fn(),
    editStore: jest.fn(),
}));
jest.mock('../store/action/currencyAction', () => ({
    fetchCurrencies: jest.fn(() => ({ type: 'FETCH_CURRENCIES' })),
}));

describe('Phase 2 Warehouse Management UI & Store Integration', () => {
    beforeEach(() => {
        const warehouseActions = require('../store/action/warehouseAction');
        const storeActions = require('../store/action/storeAction');
        const currencyActions = require('../store/action/currencyAction');
        warehouseActions.fetchWarehouses.mockImplementation(() => ({ type: 'FETCH_WAREHOUSES' }));
        warehouseActions.fetchAllWarehouses.mockImplementation(() => ({ type: 'FETCH_ALL_WAREHOUSES' }));
        warehouseActions.toggleWarehouseStatus.mockImplementation(() => () => Promise.resolve({ ok: true }));
        storeActions.fetchStore.mockImplementation(() => ({ type: 'FETCH_STORE' }));
        currencyActions.fetchCurrencies.mockImplementation(() => ({ type: 'FETCH_CURRENCIES' }));
    });

    const sampleState = {
        warehouses: [
            {
                id: 731,
                attributes: {
                    store_id: 1063,
                    store_name: 'Hishna Agro Food',
                    name: 'Home',
                    code: 'HAF-HM',
                    warehouse_type: 'retail',
                    phone: '01711111111',
                    city: 'Dhaka',
                    country: 'Bangladesh',
                    pos_enabled: true,
                    status: true,
                    created_at: '2026-12-01T10:00:00Z',
                },
            },
            {
                id: 730,
                attributes: {
                    store_id: 1063,
                    store_name: 'Hishna Agro Food',
                    name: 'warehouse',
                    code: 'HAF-WH',
                    warehouse_type: 'storage',
                    phone: '01722222222',
                    city: 'Dhaka',
                    country: 'Bangladesh',
                    pos_enabled: false,
                    status: false,
                    created_at: '2026-12-01T10:00:00Z',
                },
            },
        ],
        stores: [
            {
                id: 1063,
                attributes: { name: 'Hishna Agro Food', display_name: 'Hishna Agro Food', active: true },
            },
        ],
        currencies: [],
        totalRecord: 2,
        isLoading: false,
        isCallFetchDataApi: false,
        allConfigData: {
            permissions: ['view_warehouses', 'create_warehouses', 'edit_warehouses', 'delete_warehouses'],
        },
    };

    test('Warehouses page renders header, real summary cards, filters, and table columns', () => {
        const store = createStore(() => sampleState, applyMiddleware(thunk));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter>
                        <Warehouses />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        expect(screen.getByText('Warehouse Management')).toBeInTheDocument();
        expect(screen.getByTestId('warehouse-summary-cards')).toHaveTextContent('Total Warehouses2');
        expect(screen.getByTestId('warehouse-summary-cards')).toHaveTextContent('Active Warehouses1');
        expect(screen.getByTestId('warehouse-summary-cards')).toHaveTextContent('Inactive Warehouses1');
        expect(screen.getByTestId('warehouse-summary-cards')).toHaveTextContent('POS Enabled Warehouses1');

        expect(screen.getByTestId('warehouse-filters')).toBeInTheDocument();
        expect(screen.getByText('HAF-HM')).toBeInTheDocument();
        expect(screen.getByText('Home')).toBeInTheDocument();
    });

    test('StoreForm Edit mode displays Warehouses tab with store-scoped warehouses and navigation links', () => {
        const store = createStore(() => sampleState, applyMiddleware(thunk));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <StoreForm
                        show={true}
                        isEdit={true}
                        data={{ id: 1063, name: 'Hishna Agro Food' }}
                        handleClose={jest.fn()}
                        title="Edit Store"
                    />
                </Provider>
            </IntlProvider>
        );

        const whTabBtn = screen.getByText(/Warehouses \(2\)/);
        expect(whTabBtn).toBeInTheDocument();
        fireEvent.click(whTabBtn);

        const tabPanel = screen.getByTestId('store-profile-warehouses-tab');
        expect(tabPanel).toHaveTextContent('Home');
        expect(tabPanel).toHaveTextContent('HAF-HM');
        expect(screen.getByText('Manage All Warehouses')).toHaveAttribute('href', '/user/warehouse?store_id=1063');
    });
});
