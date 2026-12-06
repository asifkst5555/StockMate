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
    fetchBrandClickable: () => () => Promise.resolve(),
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
    {
        id: 103,
        attributes: {
            name: 'Almond Butter Jar',
            code: 'AB-103',
            product_price: 20,
            product_cost: 12,
            tax_type: { value: 1 },
            order_tax: 0,
            sale_unit: 1,
            product_unit: 1,
            stock_alert: 5,
            stock: { quantity: 15 },
            brand_name: 'NutriCo',
            product_category_name: 'Pantry',
            images: { imageUrls: [] },
            sale_unit_name: { short_name: 'jar' },
            product_unit_name: { name: 'Jar' },
        },
    },
];

const createPosStore = () =>
    createStore(
        combineReducers({
            stores: (state = [{ id: 1, attributes: { name: 'Main Store', tenant_id: 't1', status: 1, active: true } }]) => state,
            posAllProducts: (state = sampleProducts) => state,
            frontSetting: (state = { value: { currency_symbol: '$' } }) => state,
            settings: (
                state = {
                    attributes: {
                        store_name: 'Main Store',
                        default_customer: '1',
                        customer_name: 'Walk-in Customer',
                        default_warehouse: '1',
                        warehouse_name: 'Main Warehouse',
                        currency_symbol: '$',
                        enable_pos_click_audio: 'false',
                        show_pos_stock_product: 'false',
                        pos_grid_columns: '3',
                    },
                }
            ) => state,
            cashPayment: (state = {}) => state,
            allConfigData: (state = { open_register: false, permissions: [], is_currency_right: 'false' }) => state,
            posAllTodaySaleOverAllReport: (state = {}) => state,
            holdListData: (state = []) => state,
            taxes: (state = []) => state,
            sales: (state = []) => state,
            paymentMethods: (state = [{ id: 1, attributes: { name: 'Cash', status: 1 } }]) => state,
            productCategories: (state = [{ id: 10, attributes: { name: 'Beverages' } }]) => state,
            brands: (state = [{ id: 1, attributes: { name: 'FreshLeaf' } }]) => state,
            customers: (state = [{ id: 1, attributes: { name: 'Walk-in Customer', phone: '0170000' } }]) => state,
            warehouses: (state = [{ id: 1, attributes: { name: 'Main Warehouse' } }]) => state,
            cart: (state = { cartProduct: [] }) => state,
            config: (state = ['manage_dashboard', 'manage_pos_screen']) => state,
            closeRegisterDetails: (state = {}) => state,
            totalProductRecord: (state = 3) => state,
            isLoading: (state = false) => state,
            toasts: (state = []) => state,
        }),
        applyMiddleware(thunk)
    );

const renderPos = () =>
    render(
        <Provider store={createPosStore()}>
            <MemoryRouter>
                <IntlProvider
                    locale="en"
                    messages={{
                        'purchase.order-item.table.label': 'Order Items',
                        'pos-all.categories.label': 'All Categories',
                        'pos-all.brands.label': 'All Brands',
                    }}
                    onError={() => {}}
                >
                    <PosMainPage onClickFullScreen={jest.fn()} />
                </IntlProvider>
            </MemoryRouter>
        </Provider>
    );

describe('Phase D2.3: Cart Remove Button, Two-Row Cart UX, and Product Cards', () => {
    test('Workflow A: adds one product, renders accessible Remove button, and removes item cleanly', () => {
        renderPos();

        fireEvent.click(screen.getByText('Organic Green Tea'));

        const removeBtn = screen.getByTestId('cart-remove-btn-101');
        expect(removeBtn).toBeInTheDocument();
        expect(removeBtn).toHaveAttribute('aria-label', 'Remove Organic Green Tea');
        expect(removeBtn).toHaveAttribute('title', 'Remove product');
        expect(removeBtn.querySelector('svg[data-icon="xmark"]')).toBeInTheDocument();
        expect(screen.getByLabelText('Cart items: 1')).toBeInTheDocument();

        fireEvent.click(removeBtn);

        expect(screen.queryByTestId('cart-item-101')).not.toBeInTheDocument();
        expect(screen.getByLabelText('Cart items: 0')).toBeInTheDocument();
    });

    test('Workflow B & C: multiple cart items each expose Remove, middle item removal preserves others, and quantity controls work', () => {
        renderPos();

        fireEvent.click(screen.getByText('Organic Green Tea'));
        fireEvent.click(screen.getByText('Arabica Coffee Beans'));
        fireEvent.click(screen.getByText('Almond Butter Jar'));

        expect(screen.getByLabelText('Cart items: 3')).toBeInTheDocument();
        expect(screen.getByTestId('cart-remove-btn-101')).toBeInTheDocument();
        expect(screen.getByTestId('cart-remove-btn-102')).toBeInTheDocument();
        expect(screen.getByTestId('cart-remove-btn-103')).toBeInTheDocument();

        // Increase quantity of Organic Green Tea
        fireEvent.click(screen.getByLabelText('Increase quantity of Organic Green Tea'));
        expect(screen.getByLabelText('Quantity of Organic Green Tea')).toHaveValue(2);

        // Remove middle item (Arabica Coffee Beans)
        fireEvent.click(screen.getByTestId('cart-remove-btn-102'));

        expect(screen.queryByTestId('cart-item-102')).not.toBeInTheDocument();
        expect(screen.getByTestId('cart-item-101')).toBeInTheDocument();
        expect(screen.getByTestId('cart-item-103')).toBeInTheDocument();
        expect(screen.getByLabelText('Cart items: 2')).toBeInTheDocument();
    });

    test('Phase D2.10: cart summary hierarchy, Hold/Reset/Pay Now buttons, and Close POS X icon render cleanly', () => {
        const { container } = renderPos();

        fireEvent.click(screen.getByText('Organic Green Tea'));

        expect(container.querySelector('.pos-cart-summary__qty')).toBeInTheDocument();
        expect(container.querySelector('.pos-cart-summary__subtotal')).toBeInTheDocument();
        expect(container.querySelector('.pos-cart-summary__total')).toBeInTheDocument();

        expect(container.querySelector('.pos-btn-hold')).toBeInTheDocument();
        expect(container.querySelector('.pos-btn-reset')).toBeInTheDocument();
        expect(container.querySelector('.pos-btn-pay')).toBeInTheDocument();

        const exitBtn = container.querySelector('.pos-exit-btn');
        expect(exitBtn).toBeInTheDocument();
        expect(exitBtn.querySelector('svg[data-icon="xmark"]')).toBeInTheDocument();
    });

    test('Phase D2.11: cart remove button CSS enforces 36x36px perfect circle, #fff1f2/#fecaca/#dc2626 colors, and centered icon', () => {
        const fs = require('fs');
        const path = require('path');
        const cssPath = path.resolve(__dirname, '../frontend/components/pos-redesign.css');
        const css = fs.readFileSync(cssPath, 'utf8');

        const removeBtnBlockMatch = css.match(/\.pos-screen\.pos-redesigned\s+\.pos-cart-item__remove-btn\s*\{([^}]*)\}/);
        expect(removeBtnBlockMatch).not.toBeNull();
        const block = removeBtnBlockMatch[1];

        expect(block).toMatch(/width:\s*36px/);
        expect(block).toMatch(/height:\s*36px/);
        expect(block).toMatch(/min-width:\s*36px/);
        expect(block).toMatch(/min-height:\s*36px/);
        expect(block).toMatch(/border-radius:\s*50%/);
        expect(block).toMatch(/background-color:\s*#fff1f2/);
        expect(block).toMatch(/border:\s*1px solid #fecaca/);
        expect(block).toMatch(/color:\s*#dc2626/);
        expect(block).toMatch(/display:\s*flex/);
        expect(block).toMatch(/align-items:\s*center/);
        expect(block).toMatch(/justify-content:\s*center/);
        expect(block).toMatch(/flex-shrink:\s*0/);
        expect(block).toMatch(/150ms/);

        const removeIconBlockMatch = css.match(/\.pos-screen\.pos-redesigned\s+\.pos-cart-item__remove-icon\s*\{([^}]*)\}/);
        expect(removeIconBlockMatch).not.toBeNull();
        expect(removeIconBlockMatch[1]).toMatch(/font-size:\s*18px/);
        expect(removeIconBlockMatch[1]).toMatch(/font-weight:\s*700/);

        expect(css).toMatch(/\.pos-screen\.pos-redesigned\s+\.pos-cart-item__remove-btn:active\s*\{[^}]*#b91c1c/);
    });

    test('Phase D2.12: cart price dropdown refines Bootstrap select arrow size via scoped CSS and keeps price select accessible', () => {
        const fs = require('fs');
        const path = require('path');
        const cssPath = path.resolve(__dirname, '../frontend/components/pos-redesign.css');
        const css = fs.readFileSync(cssPath, 'utf8');

        const priceSelectBlockMatch = css.match(/\.pos-screen\.pos-redesigned\s+\.pos-cart-item__price-select\s+\.form-select\s*\{([^}]*)\}/);
        expect(priceSelectBlockMatch).not.toBeNull();
        const block = priceSelectBlockMatch[1];

        expect(block).toMatch(/background-size:\s*12px\s+9px/);
        expect(block).toMatch(/background-position:\s*right\s+0\.6rem\s+center/);
        expect(block).toMatch(/background-repeat:\s*no-repeat/);
        expect(css).toMatch(/\.pos-screen\.pos-redesigned\s+\.pos-cart-item__price-select\s+\.form-select:hover,\s*\.pos-screen\.pos-redesigned\s+\.pos-cart-item__price-select\s+\.form-select:focus\s*\{[^}]*border-color:\s*#ff6b00/);

        renderPos();
        fireEvent.click(screen.getByText('Organic Green Tea'));

        const priceSelect = screen.getByTestId('cart-price-select-101');
        expect(priceSelect).toBeInTheDocument();
        expect(priceSelect).toHaveClass('form-select', 'form-select-sm');
        priceSelect.focus();
        expect(priceSelect).toHaveFocus();
        expect(priceSelect.querySelector('option[value="mrp"]')).not.toBeDisabled();
    });
});
