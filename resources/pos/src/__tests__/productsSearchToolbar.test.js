import React from 'react';
import _ from 'lodash';
global._ = _;
import { render, screen, fireEvent, act } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import Product from '../components/product/Product';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/product/DeleteMainProduct', () => () => null);
jest.mock('../components/product/ProductImageLightBox', () => () => null);
jest.mock('../components/product/ImportProductModel', () => () => null);
jest.mock('../components/product/QuickPriceEditModal', () => () => null);
jest.mock('../components/product/WarehouseStockBreakdownDrawer', () => () => null);
jest.mock('../components/product/WarehouseStockFilterDropdown', () => () => <div data-testid="warehouse-filter-mock" />);
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: jest.fn(() => ({ type: 'FETCH_ALL_WAREHOUSES' })),
}));
jest.mock('../store/action/baseUnitsAction', () => ({
    fetchAllBaseUnits: jest.fn(() => ({ type: 'FETCH_BASE_UNITS' })),
}));
jest.mock('../store/action/brandsAction', () => ({
    fetchAllBrands: jest.fn(() => ({ type: 'FETCH_BRANDS' })),
}));
jest.mock('../store/action/productCategoryAction', () => ({
    fetchAllProductCategories: jest.fn(() => ({ type: 'FETCH_PRODUCT_CATEGORIES' })),
}));
jest.mock('../store/action/productAction', () => ({
    fetchAllMainProducts: jest.fn(() => ({ type: 'FETCH_MAIN_PRODUCTS' })),
    fetchActiveProductImport: jest.fn(() => ({ type: 'FETCH_ACTIVE_IMPORT' })),
}));
jest.mock('../store/action/productExcelAction', () => ({
    productExcelAction: jest.fn(() => ({ type: 'PRODUCT_EXCEL' })),
}));

const buildMockStore = (permissions = ['view_products', 'create_products', 'edit_products', 'delete_products']) => {
    const dispatchSpy = jest.fn();
    const store = createStore(() => ({
        products: [],
        warehouses: [],
        stores: [{ id: 1, attributes: { name: 'Main Store', active: true } }],
        totalRecord: 0,
        isLoading: false,
        frontSetting: { value: { currency_symbol: '$' } },
        productUnitId: 0,
        allConfigData: { permissions },
        callAPIAfterImport: false,
        isCallFetchDataApi: false,
        productImportQueue: {},
        brands: [],
        productCategories: [],
        base: [],
        dropDownToggle: false,
        resetOption: false,
        paymentMethods: [],
    }));
    const origDispatch = store.dispatch;
    store.dispatch = (action) => {
        dispatchSpy(action);
        return origDispatch(action);
    };
    return { store, dispatchSpy };
};

const renderProductPage = (permissions) => {
    const { store, dispatchSpy } = buildMockStore(permissions);
    const utils = render(
        <IntlProvider locale="en" messages={{ 'product.create.title': 'Create Product' }} onError={() => {}}>
            <Provider store={store}>
                <MemoryRouter>
                    <Product />
                </MemoryRouter>
            </Provider>
        </IntlProvider>
    );
    return { ...utils, dispatchSpy };
};

describe('Products Page Professional Search Toolbar', () => {
    beforeEach(() => {
        jest.useFakeTimers();
    });

    afterEach(() => {
        jest.useRealTimers();
    });

    test('renders single SearchInput, Filter tooltip button, Column Visibility, and Create Product action', () => {
        const { dispatchSpy } = renderProductPage();

        const toolbar = screen.getByTestId('products-search-toolbar');
        expect(toolbar).toHaveClass('sm-products-toolbar');

        // Exactly 1 searchbox (no duplicate search input)
        const searchboxes = screen.getAllByRole('searchbox');
        expect(searchboxes).toHaveLength(1);
        expect(searchboxes[0]).toHaveAttribute(
            'placeholder',
            'Search products by name, SKU, code or brand...'
        );

        // Filter button with tooltip
        const filterBtn = screen.getByRole('button', { name: 'Filter' });
        expect(filterBtn).toHaveAttribute('title', 'Filter');
        fireEvent.click(filterBtn);
        expect(dispatchSpy).toHaveBeenCalledWith(expect.objectContaining({ type: 'ON_TOGGLE' }));

        // Column Visibility button with tooltip
        const colBtn = screen.getByRole('button', { name: 'Column Visibility' });
        expect(colBtn).toHaveAttribute('title', 'Column Visibility');
        fireEvent.click(colBtn);
        expect(colBtn).toHaveAttribute('aria-expanded', 'true');

        // Create Product action preserved
        const createLink = screen.getByText('Create Product').closest('a');
        expect(createLink).toHaveAttribute('href', '/user/products/create');
    });

    test('supports debounced search typing, Enter immediate submit, and Clear/Escape reset', () => {
        const { dispatchSpy } = renderProductPage();
        dispatchSpy.mockClear();

        const input = screen.getByRole('searchbox');
        fireEvent.change(input, { target: { value: 'Milk 1L' } });
        expect(input).toHaveValue('Milk 1L');

        // Debounced 500ms search
        act(() => {
            jest.advanceTimersByTime(500);
        });
        expect(dispatchSpy).toHaveBeenCalledWith(expect.objectContaining({ type: 'FETCH_MAIN_PRODUCTS' }));

        // Enter submits new query immediately without waiting for debounce
        dispatchSpy.mockClear();
        fireEvent.change(input, { target: { value: 'Sugar 2kg' } });
        expect(dispatchSpy).not.toHaveBeenCalled();
        fireEvent.keyDown(input, { key: 'Enter' });
        expect(dispatchSpy).toHaveBeenCalledWith(expect.objectContaining({ type: 'FETCH_MAIN_PRODUCTS' }));

        // Clear button resets value and triggers fetch
        dispatchSpy.mockClear();
        fireEvent.click(screen.getByRole('button', { name: 'Clear search' }));
        expect(input).toHaveValue('');
        expect(dispatchSpy).toHaveBeenCalledWith(expect.objectContaining({ type: 'FETCH_MAIN_PRODUCTS' }));
    });

    test('hides Create Product and Filter when CREATE_PRODUCTS permission is absent', () => {
        renderProductPage(['view_products']);
        expect(screen.getByRole('searchbox')).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Column Visibility' })).toBeInTheDocument();
        expect(screen.queryByRole('button', { name: 'Filter' })).not.toBeInTheDocument();
        expect(screen.queryByText('Create Product')).not.toBeInTheDocument();
    });
});
