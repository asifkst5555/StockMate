import React from 'react';
import _ from 'lodash';
global._ = _;
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { applyMiddleware, createStore } from 'redux';
import thunk from 'redux-thunk';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import ProductCategory from '../components/productCategory/ProductCategory';
import CategoryProductsPage from '../components/productCategory/CategoryProductsPage';
import apiConfig from '../config/apiConfig';
import { fetchAllMainProducts } from '../store/action/productAction';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/productCategory/CreateProductCategory', () => () => <button type="button">Create Category</button>);
jest.mock('../components/productCategory/EditProductCategory', () => () => null);
jest.mock('../components/productCategory/DeleteProductCategory', () => () => null);
jest.mock('../components/product/DeleteMainProduct', () => () => null);
jest.mock('../components/product/QuickPriceEditModal', () => () => null);
jest.mock('../components/product/WarehouseStockBreakdownDrawer', () => () => null);
jest.mock('../store/action/productCategoryAction', () => ({
    fetchProductCategories: jest.fn(() => ({ type: 'FETCH_PRODUCT_CATEGORIES' })),
}));
jest.mock('../store/action/productAction', () => ({
    fetchAllMainProducts: jest.fn(() => ({ type: 'FETCH_ALL_MAIN_PRODUCTS' })),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: jest.fn(() => ({ type: 'FETCH_ALL_WAREHOUSES' })),
}));
jest.mock('../store/action/productExcelAction', () => ({
    productExcelAction: jest.fn(() => ({ type: 'PRODUCT_EXCEL' })),
}));
jest.mock('../store/action/baseUnitsAction', () => ({
    fetchAllBaseUnits: jest.fn(() => ({ type: 'FETCH_BASE_UNITS' })),
}));
jest.mock('../store/action/brandsAction', () => ({
    fetchAllBrands: jest.fn(() => ({ type: 'FETCH_BRANDS' })),
}));
jest.mock('../config/apiConfig', () => ({
    get: jest.fn(),
}));

describe('Product Category Management & Dedicated Category Products Page', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        require('../store/action/productCategoryAction').fetchProductCategories.mockImplementation(() => ({ type: 'FETCH_PRODUCT_CATEGORIES' }));
        require('../store/action/productAction').fetchAllMainProducts.mockImplementation(() => ({ type: 'FETCH_ALL_MAIN_PRODUCTS' }));
        require('../store/action/warehouseAction').fetchAllWarehouses.mockImplementation(() => ({ type: 'FETCH_ALL_WAREHOUSES' }));
        require('../store/action/productExcelAction').productExcelAction.mockImplementation(() => ({ type: 'PRODUCT_EXCEL' }));
        require('../store/action/baseUnitsAction').fetchAllBaseUnits.mockImplementation(() => ({ type: 'FETCH_BASE_UNITS' }));
        require('../store/action/brandsAction').fetchAllBrands.mockImplementation(() => ({ type: 'FETCH_BRANDS' }));
    });

    test('ProductCategory renders summary cards, single SearchInput, navigable category links, and View Products action', () => {
        const store = createStore(() => ({
            productCategories: [
                { id: 15, attributes: { name: 'Dairy & Eggs', image: '', products_count: 4 } },
            ],
            totalRecord: 1,
            isLoading: false,
            isCallFetchDataApi: false,
            allConfigData: {
                permissions: ['manage_product_categories', 'create_product_categories', 'edit_product_categories', 'delete_product_categories'],
            },
        }));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter>
                        <ProductCategory />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        expect(screen.getByText('Product Categories')).toBeInTheDocument();
        expect(screen.getByText('Organize and manage your product catalog.')).toBeInTheDocument();
        expect(screen.getByTestId('category-summary-cards')).toBeInTheDocument();
        expect(screen.getAllByRole('searchbox')).toHaveLength(1);

        const categoryLink = screen.getByRole('link', { name: 'Dairy & Eggs' });
        expect(categoryLink).toHaveAttribute('href', '/user/product-categories/15/products');
        expect(screen.getByRole('button', { name: 'View Products in Dairy & Eggs' })).toBeInTheDocument();
    });

    test('CategoryProductsPage loads category by ID, scopes products, and shows empty state with preselected Add Product link', async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: {
                    id: 15,
                    attributes: { name: 'Dairy & Eggs', image: '', products_count: 0 },
                },
            },
        });

        const store = createStore(() => ({
            products: [],
            warehouses: [],
            totalRecord: 0,
            isLoading: false,
            frontSetting: { value: { currency_symbol: '$' } },
            productUnitId: 0,
            allConfigData: {
                permissions: ['view_products', 'create_products', 'edit_products', 'delete_products'],
            },
            isCallFetchDataApi: false,
            brands: [],
            productCategories: [],
            base: [],
            dropDownToggle: false,
            resetOption: false,
            paymentMethods: [],
        }));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter initialEntries={['/user/product-categories/15/products']}>
                        <Routes>
                            <Route path="/user/product-categories/:categoryId/products" element={<CategoryProductsPage />} />
                        </Routes>
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(expect.stringContaining('product-categories/15'));
        });

        expect(screen.getByTestId('category-products-header')).toHaveTextContent('Dairy & Eggs');
        expect(screen.getAllByRole('link', { name: /Back to Categories/i })[0]).toHaveAttribute('href', '/user/product-categories');

        const emptyState = await screen.findByTestId('category-products-empty-state');
        expect(emptyState).toHaveTextContent('No products in Dairy & Eggs yet');
        expect(screen.getByRole('link', { name: /Add Product/i })).toHaveAttribute(
            'href',
            '/user/products/create?product_category_id=15'
        );
    });

    test('CategoryProductsPage renders scoped products and preserves product_category_id in search', async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: {
                    id: 22,
                    attributes: { name: 'Beverages', image: '', products_count: 1 },
                },
            },
        });

        const store = createStore(() => ({
            products: [
                {
                    id: 101,
                    attributes: {
                        name: 'Orange Juice 1L',
                        code: 'OJ-100',
                        min_price: 5,
                        max_price: 5,
                        product_unit: { name: 'Bottle' },
                        images: { imageUrls: [] },
                        products: [{ created_at: '2026-12-05T10:00:00Z', brand_name: 'FreshCo', stock: { quantity: 12 } }],
                    },
                },
            ],
            warehouses: [],
            totalRecord: 1,
            isLoading: false,
            frontSetting: { value: { currency_symbol: '$' } },
            productUnitId: 0,
            allConfigData: {
                permissions: ['view_products', 'create_products', 'edit_products', 'delete_products'],
            },
            isCallFetchDataApi: false,
            brands: [],
            productCategories: [],
            base: [],
            dropDownToggle: false,
            resetOption: false,
            paymentMethods: [],
        }));

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter initialEntries={['/user/product-categories/22/products']}>
                        <Routes>
                            <Route path="/user/product-categories/:categoryId/products" element={<CategoryProductsPage />} />
                        </Routes>
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        await waitFor(() => {
            expect(fetchAllMainProducts).toHaveBeenCalledWith(
                expect.objectContaining({ product_category_id: '22' }),
                true
            );
        });

        expect(screen.getByText('Orange Juice 1L')).toBeInTheDocument();
        expect(screen.getByRole('searchbox')).toHaveAttribute('placeholder', 'Search products in Beverages...');
    });
});
