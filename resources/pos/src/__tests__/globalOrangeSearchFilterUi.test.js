import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import SearchInput from '../shared/components/SearchInput';
import Warehouses from '../components/warehouse/Warehouses';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/warehouse/DeleteWarehouse', () => () => null);
jest.mock('../store/action/warehouseAction', () => ({
    fetchWarehouses: jest.fn(() => ({ type: 'FETCH_WAREHOUSES' })),
    toggleWarehouseStatus: jest.fn(() => () => Promise.resolve({ ok: true })),
}));
jest.mock('../store/action/storeAction', () => ({
    fetchStore: jest.fn(() => ({ type: 'FETCH_STORE' })),
}));

describe('Global Orange Theme & Search/Filter UI Standardization', () => {
    test('SearchInput supports clear button, Escape clear, and Enter submit', () => {
        const onChange = jest.fn();
        const onClear = jest.fn();
        const onSubmit = jest.fn();

        render(
            <SearchInput
                value="MHT-SF"
                onChange={onChange}
                onClear={onClear}
                onSubmit={onSubmit}
                placeholder="Search warehouses..."
                ariaLabel="Search warehouses"
            />
        );

        const input = screen.getByRole('searchbox', { name: 'Search warehouses' });
        expect(input).toHaveValue('MHT-SF');

        fireEvent.keyDown(input, { key: 'Enter' });
        expect(onSubmit).toHaveBeenCalledTimes(1);

        fireEvent.keyDown(input, { key: 'Escape' });
        expect(onClear).toHaveBeenCalledTimes(1);

        fireEvent.click(screen.getByRole('button', { name: 'Clear search' }));
        expect(onClear).toHaveBeenCalledTimes(2);
    });

    test('Warehouses page eliminates duplicate search bar, uses ThemedSelect dropdowns, and shows professional empty state', () => {
        const emptyStore = createStore(() => ({
            warehouses: [],
            stores: [{ id: 1063, attributes: { name: 'Hishna Agro Food', active: true } }],
            totalRecord: 0,
            isLoading: false,
            isCallFetchDataApi: false,
            allConfigData: {
                permissions: ['view_warehouses', 'create_warehouses', 'edit_warehouses'],
            },
        }));

        const { container } = render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={emptyStore}>
                    <MemoryRouter>
                        <Warehouses />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        // Exactly 1 searchbox (no duplicate DataTable FilterComponent search bar)
        expect(screen.getAllByRole('searchbox')).toHaveLength(1);

        // Uses ThemedSelect (.sm-themed-select) instead of native <select>
        expect(container.querySelectorAll('select')).toHaveLength(0);
        expect(container.querySelectorAll('.sm-themed-select')).toHaveLength(4);

        // Professional empty state displayed when 0 warehouses
        const emptyState = screen.getByTestId('warehouse-empty-state');
        expect(emptyState).toHaveTextContent('No warehouses found');
        expect(emptyState).toHaveTextContent('Add Warehouse');
    });
});
