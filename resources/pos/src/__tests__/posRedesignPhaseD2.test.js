import React from 'react';
import { render, screen, fireEvent, within } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import { IntlProvider } from 'react-intl';
import { MemoryRouter } from 'react-router-dom';
import PosMainPage from '../frontend/components/PosMainPage';

jest.mock('../config/apiConfig', () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: [], meta: { total: 0 } } })),
    post: jest.fn(() => Promise.resolve({ data: { data: {} } })),
}));

jest.mock('../store/action/settingAction', () => ({
    fetchSetting: () => () => Promise.resolve(),
}));
jest.mock('../store/action/pos/posAllProductAction', () => ({
    posAllProduct: () => () => Promise.resolve(),
    fetchBrandClickable: jest.fn(),
}));
jest.mock('../store/action/pos/posfetchProductAction', () => ({
    posFetchProduct: () => () => Promise.resolve(),
    posSearchNameProduct: () => () => Promise.resolve(),
    posSearchCodeProduct: () => () => Promise.resolve(),
}));
jest.mock('../store/action/pos/posRegisterDetailsAction', () => ({
    closeRegisterAction: () => () => Promise.resolve(),
    fetchTodaySaleOverAllReport: () => () => Promise.resolve(),
    getAllRegisterDetailsAction: () => () => Promise.resolve(),
}));
jest.mock('../store/action/pos/HoldListAction', () => ({
    fetchHoldLists: () => () => Promise.resolve(),
    addHoldList: () => () => Promise.resolve(),
}));
jest.mock('../store/action/salesAction', () => ({
    fetchSales: () => () => Promise.resolve(),
}));
jest.mock('../store/action/paymentMethodAction', () => ({
    fetchPaymentMethods: () => () => Promise.resolve(),
}));
jest.mock('../store/action/productCategoryAction', () => ({
    fetchAllProductCategories: () => () => Promise.resolve(),
}));
jest.mock('../store/action/brandsAction', () => ({
    fetchAllBrands: () => () => Promise.resolve(),
}));
jest.mock('../store/action/customerAction', () => ({
    fetchAllCustomer: () => () => Promise.resolve(),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: () => () => Promise.resolve(),
}));
jest.mock('../store/action/storeAction', () => ({
    fetchStore: () => () => Promise.resolve(),
    changeStore: () => () => Promise.resolve({ ok: true }),
}));
jest.mock('react-to-print', () => ({
    useReactToPrint: () => jest.fn(),
}));
jest.mock('react-id-swiper', () => ({ children }) => <div data-testid="mock-swiper">{children}</div>);
jest.mock('swiper/swiper.scss', () => ({}));
jest.mock('../frontend/components/paymentSlipModal/PaymentSlipModal', () => () => null);
jest.mock('../frontend/components/printModal/PrintData', () => () => null);
jest.mock('../frontend/components/printModal/PrintRegisterDetailsData', () => () => null);
jest.mock('../components/posRegister/PosCloseRegisterDetailsModel.js', () => () => null);
jest.mock('../frontend/components/paymentSlipModal/PaymentSlipModal', () => () => null);
jest.mock('../frontend/components/printModal/PrintData', () => () => null);
jest.mock('../frontend/components/printModal/PrintRegisterDetailsData', () => () => null);
jest.mock('../components/posRegister/PosCloseRegisterDetailsModel.js', () => () => null);

const messages = {
    'pos-all.categories.label': 'All Categories',
    'pos-all.brands.label': 'All Brands',
    'purchase.order-item.table.label': 'Order Items',
    'product.title': 'Product',
    'pos-qty.title': 'Qty',
    'price.title': 'Price',
    'pos.subtotal.small.title': 'Sub Total',
    'sale.product.table.no-data.label': 'No Data Available',
    'globally.detail.paid': 'Paid',
    'globally.detail.tax': 'Tax',
    'globally.detail.discount': 'Discount',
    'globally.detail.shipping': 'Shipping',
    'pos-total-qty.title': 'Total Qty',
    'pos-sub-total.title': 'Sub Total',
    'pos-total.title': 'Total',
    'pos-pay-now.btn': 'Pay Now',
    'pos-hold.btn': 'Hold',
    'pos-reset.btn': 'Reset',
    'pos.search.product.placeholder': 'Scan/Search Product by Code Name',
};

const sampleProducts = [
    {
        id: 101,
        attributes: {
            name: 'Organic Green Tea',
            code: 'GT-101',
            product_price: 15,
            product_cost: 8,
            tax_type: { value: 1 },
            order_tax: 0,
            sale_unit: 1,
            product_unit: 1,
            stock_alert: 5,
            stock: { quantity: 25 },
            brand_name: 'FreshLeaf',
            product_category_name: 'Beverages',
            images: { imageUrls: [] },
            sale_unit_name: { short_name: 'pc' },
            product_unit_name: { name: 'Piece' },
        },
    },
    {
        id: 102,
        attributes: {
            name: 'Arabica Coffee Beans',
            code: 'CF-102',
            product_price: 30,
            product_cost: 18,
            tax_type: { value: 1 },
            order_tax: 0,
            sale_unit: 1,
            product_unit: 1,
            stock_alert: 5,
            stock: { quantity: 10 },
            brand_name: 'RoastCo',
            product_category_name: 'Beverages',
            images: { imageUrls: [] },
            sale_unit_name: { short_name: 'bag' },
            product_unit_name: { name: 'Bag' },
        },
    },
];

const createPosStore = (settingOverrides = {}) =>
    createStore(
        combineReducers({
            stores: (state = [{ id: 1, attributes: { name: 'Main Store', tenant_id: 't1', status: 1, active: true } }]) => state,
            posAllProducts: (state = sampleProducts) => state,
            frontSetting: (state = { value: { currency_symbol: '$' } }) => state,
            settings: (
                state = {
                    attributes: {
                        default_customer: '1',
                        customer_name: 'Walk-in Customer',
                        default_warehouse: '1',
                        warehouse_name: 'Main Warehouse',
                        currency_symbol: '$',
                        enable_pos_click_audio: 'false',
                        show_pos_stock_product: 'false',
                        ...settingOverrides,
                    },
                }
            ) => state,
            cashPayment: (state = {}) => state,
            allConfigData: (state = { open_register: false, permissions: [] }) => state,
            posAllTodaySaleOverAllReport: (state = {}) => state,
            holdListData: (state = []) => state,
            taxes: (state = []) => state,
            sales: (state = []) => state,
            paymentMethods: (state = [{ id: 1, attributes: { name: 'Cash', status: 1 } }]) => state,
            productCategories: (
                state = [
                    { id: 10, attributes: { name: 'Beverages' } },
                    { id: 20, attributes: { name: 'Snacks' } },
                ]
            ) => state,
            brands: (
                state = [
                    { id: 1, attributes: { name: 'FreshLeaf' } },
                    { id: 2, attributes: { name: 'RoastCo' } },
                ]
            ) => state,
            customers: (state = [{ id: 1, attributes: { name: 'Walk-in Customer', phone: '0170000' } }]) => state,
            warehouses: (state = [{ id: 1, attributes: { name: 'Main Warehouse' } }]) => state,
            cart: (state = { cartProduct: [] }) => state,
            config: (state = ['manage_dashboard']) => state,
            closeRegisterDetails: (state = {}) => state,
            totalProductRecord: (state = 2) => state,
            isLoading: (state = false) => state,
            toasts: (state = []) => state,
        }),
        applyMiddleware(thunk)
    );

const renderPos = (store = createPosStore()) =>
    render(
        <Provider store={store}>
            <MemoryRouter>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <PosMainPage onClickFullScreen={jest.fn()} />
                </IntlProvider>
            </MemoryRouter>
        </Provider>
    );

describe('Phase D2: Desktop Three-Column POS Layout', () => {
    beforeEach(() => {
        const { fetchBrandClickable } = require('../store/action/pos/posAllProductAction');
        fetchBrandClickable.mockImplementation(() => () => Promise.resolve());
    });

    test('renders three-column workspace with Category Left, Product Catalog Center, Cart Right, and Top Toolbar', () => {
        const { container } = renderPos();

        const posScreen = container.querySelector('.pos-screen.pos-redesigned');
        expect(posScreen).toBeInTheDocument();

        const categoryCol = screen.getByTestId('pos-category-column');
        const catalogCol = screen.getByTestId('pos-catalog-column');
        const cartCol = screen.getByTestId('pos-cart-column');

        expect(categoryCol).toBeInTheDocument();
        expect(catalogCol).toBeInTheDocument();
        expect(cartCol).toBeInTheDocument();

        // Category sidebar contains All Categories & Beverages
        expect(within(categoryCol).getByRole('button', { name: 'All Categories' })).toBeInTheDocument();
        expect(within(categoryCol).getByText('Beverages')).toBeInTheDocument();
        expect(within(categoryCol).getByText('Snacks')).toBeInTheDocument();

        // Catalog contains Brand filter & Product cards inside .product-list-block
        expect(within(catalogCol).getByRole('button', { name: 'All Brands' })).toBeInTheDocument();
        expect(within(catalogCol).getByRole('button', { name: 'FreshLeaf' })).toBeInTheDocument();
        expect(within(catalogCol).getByText('Organic Green Tea')).toBeInTheDocument();
        expect(catalogCol.querySelector('.product-list-block')).toBeInTheDocument();

        // Topbar contains barcode searchbar (.search-bar) and accessible action buttons
        expect(container.querySelector('.pos-topbar .search-bar')).toBeInTheDocument();
        expect(screen.getByLabelText('Customer Display')).toBeInTheDocument();
        expect(screen.getByLabelText('Hold List')).toBeInTheDocument();
        expect(screen.getByLabelText('Recent Sales')).toBeInTheDocument();
        expect(screen.getByLabelText('Calculator')).toBeInTheDocument();

        // Cart column renders translated Order Items title and Hold, Reset, Pay Now
        expect(within(cartCol).getByText('Order Items')).toBeInTheDocument();
        expect(within(cartCol).queryByText('pos-cart.title')).not.toBeInTheDocument();
        expect(within(cartCol).getByRole('button', { name: /Hold/i })).toBeInTheDocument();
        expect(within(cartCol).getByRole('button', { name: /Reset/i })).toBeInTheDocument();
        expect(within(cartCol).getByRole('button', { name: /Pay Now/i })).toBeInTheDocument();
    });

    test.each([2, 3, 4, 5, 6])(
        'respects pos_grid_columns=%s on the product grid',
        (cols) => {
            const { container } = renderPos(
                createPosStore({ pos_grid_columns: String(cols) })
            );
            const grid = container.querySelector('.product-list-block__product-block');
            expect(grid).toHaveAttribute('data-grid-columns', String(cols));
            expect(grid.style.getPropertyValue('--pos-grid-columns')).toBe(String(cols));
        }
    );

    test('falls back safely to 6 columns when pos_grid_columns is missing or invalid', () => {
        const missingRender = renderPos(createPosStore({}));
        const missingGrid = missingRender.container.querySelector(
            '.product-list-block__product-block'
        );
        expect(missingGrid).toHaveAttribute('data-grid-columns', '6');

        const invalidRender = renderPos(createPosStore({ pos_grid_columns: '99' }));
        const invalidGrid = invalidRender.container.querySelector(
            '.product-list-block__product-block'
        );
        expect(invalidGrid).toHaveAttribute('data-grid-columns', '6');
    });

    test('category and brand selection update active states and trigger filtering', () => {
        const { fetchBrandClickable } = require('../store/action/pos/posAllProductAction');
        renderPos();

        const categoryCol = screen.getByTestId('pos-category-column');
        const beveragesBtn = within(categoryCol).getByRole('button', { name: 'Beverages' });
        fireEvent.click(beveragesBtn);
        expect(beveragesBtn).toHaveClass('is-active');
        expect(fetchBrandClickable).toHaveBeenCalled();

        const catalogCol = screen.getByTestId('pos-catalog-column');
        const roastCoBtn = within(catalogCol).getByRole('button', { name: 'RoastCo' });
        fireEvent.click(roastCoBtn);
        expect(roastCoBtn).toHaveClass('button-list__item-active');
    });

    test('clicking a product card adds it to the right-side cart and updates item count', () => {
        renderPos();

        const catalogCol = screen.getByTestId('pos-catalog-column');
        const cartCol = screen.getByTestId('pos-cart-column');
        const cartHeader = cartCol.querySelector('.pos-cart-panel__header');

        expect(within(cartHeader).getByText('0')).toBeInTheDocument();

        fireEvent.click(within(catalogCol).getByText('Organic Green Tea'));

        expect(within(cartHeader).getByText('1')).toBeInTheDocument();
        expect(within(cartCol).getByText('Organic Green Tea')).toBeInTheDocument();
    });
});
