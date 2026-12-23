import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import { IntlProvider } from 'react-intl';
import Product from '../frontend/components/product/Product';

jest.mock('../store/action/pos/posAllProductAction', () => ({
    posAllProduct: jest.fn(() => () => Promise.resolve()),
}));
jest.mock('../store/action/pos/posfetchProductAction', () => ({
    posFetchProduct: jest.fn(() => () => Promise.resolve()),
}));

const buildProduct = (id, name, warehouseId, qty, inStockTotal) => ({
    id,
    attributes: {
        name,
        code: `H-${id}`,
        product_price: 100,
        showroom_price: 80,
        wholesale_price: 70,
        stock_alert: 5,
        brand_name: 'Hishna',
        in_stock: inStockTotal,
        images: { thumbUrl: '' },
        stock: {
            warehouse_id: warehouseId,
            quantity: qty,
        },
        product_unit_name: { short_name: 'pc' },
    },
});

const renderProductGrid = ({ showZeroStock, selectedWarehouseId, posAllProducts }) => {
    const store = createStore(
        combineReducers({
            posAllProducts: () => posAllProducts,
            allConfigData: () => ({}),
            isLoading: () => false,
            totalProductRecord: () => posAllProducts.length,
        }),
        applyMiddleware(thunk)
    );

    return render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={{}}>
                <Product
                    cartProducts={[]}
                    updateCart={jest.fn()}
                    customCart={[]}
                    cartProductIds={[]}
                    setCartProductIds={jest.fn()}
                    settings={{
                        attributes: {
                            pos_grid_columns: '4',
                            show_pos_stock_product: showZeroStock ? 'true' : 'false',
                            pos_show_product_image: 'true',
                            pos_show_product_name: 'true',
                            pos_show_product_price: 'true',
                            pos_show_stock_badge: 'true',
                        },
                    }}
                    selectedOption={{ value: selectedWarehouseId, label: selectedWarehouseId === 732 ? 'Restaurant' : 'Home' }}
                    onScrollCallAPI={jest.fn()}
                    page={1}
                    setPage={jest.fn()}
                />
            </IntlProvider>
        </Provider>
    );
};

describe('Hishna Agro Food Multi-Warehouse POS Visibility', () => {
    test('zero-stock filtering enabled (show_pos_stock_product=false) hides 0-stock items for selected warehouse only, ignoring combined in_stock', () => {
        const restaurantProducts = [
            buildProduct(2117, 'Home-Only Chili 100g', 732, 0, 23),
            buildProduct(2118, 'Restaurant-Only Chili 200g', 732, 2, 2),
        ];

        renderProductGrid({
            showZeroStock: false,
            selectedWarehouseId: 732,
            posAllProducts: restaurantProducts,
        });

        expect(screen.queryByText('Home-Only Chili 100g')).not.toBeInTheDocument();
        expect(screen.getByText('Restaurant-Only Chili 200g')).toBeInTheDocument();
    });

    test('zero-stock filtering disabled (show_pos_stock_product=true) shows all products including 0-stock in selected warehouse', () => {
        const restaurantProducts = [
            buildProduct(2117, 'Home-Only Chili 100g', 732, 0, 23),
            buildProduct(2118, 'Restaurant-Only Chili 200g', 732, 2, 2),
        ];

        renderProductGrid({
            showZeroStock: true,
            selectedWarehouseId: 732,
            posAllProducts: restaurantProducts,
        });

        expect(screen.getByText('Home-Only Chili 100g')).toBeInTheDocument();
        expect(screen.getByText('Restaurant-Only Chili 200g')).toBeInTheDocument();
    });

    test('PosMainPage store switch resets previous products instead of calling hardcoded posAllProduct(1)', () => {
        const fs = require('fs');
        const path = require('path');
        const mainPageSrc = fs.readFileSync(
            path.resolve(__dirname, '../frontend/components/PosMainPage.js'),
            'utf8'
        );

        expect(mainPageSrc).not.toMatch(/posAllProduct\(1\)/);
        expect(mainPageSrc).toContain('dispatch({ type: productActionType.RESET_PRODUCT })');
        expect(mainPageSrc).toContain('inStockOnly');
    });

    test('Home warehouse (731) displays Home stock quantities and hides Restaurant-only 0-stock items when show_pos_stock_product=false', () => {
        const homeProducts = [
            buildProduct(2117, 'Home-Only Chili 100g', 731, 23, 23),
            buildProduct(2118, 'Restaurant-Only Chili 200g', 731, 0, 2),
        ];

        renderProductGrid({
            showZeroStock: false,
            selectedWarehouseId: 731,
            posAllProducts: homeProducts,
        });

        expect(screen.getByText('Home-Only Chili 100g')).toBeInTheDocument();
        expect(screen.getByText('23 in stock')).toBeInTheDocument();
        expect(screen.queryByText('Restaurant-Only Chili 200g')).not.toBeInTheDocument();
    });

    test('WarehouseDropDown excludes disabled warehouses (pos_enabled=false) and allows switching Home <-> Restaurant', () => {
        const WarehouseDropDown = require('../frontend/components/pos-dropdown/WarehouseDropDown').default;
        const setSelectedOption = jest.fn();
        const store = createStore(
            combineReducers({
                warehouses: () => [
                    { id: 730, attributes: { name: 'warehouse', pos_enabled: false } },
                    { id: 731, attributes: { name: 'Home', pos_enabled: true } },
                    { id: 732, attributes: { name: 'Restaurant', pos_enabled: true } },
                ],
            }),
            applyMiddleware(thunk)
        );

        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{ 'no-option.label': 'No options' }}>
                    <WarehouseDropDown
                        selectedOption={{ value: 732, label: 'Restaurant' }}
                        setSelectedOption={setSelectedOption}
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTitle('Restaurant')).toBeInTheDocument();
        // Open react-select menu to verify disabled warehouse 730 ('warehouse') is NOT rendered, while Home & Restaurant are
        const input = container.querySelector('input');
        fireEvent.keyDown(input, { key: 'ArrowDown', keyCode: 40 });
        expect(screen.queryByText('warehouse')).not.toBeInTheDocument();
        expect(screen.getByText('Home')).toBeInTheDocument();
    });

    test('fetchBrandClickable appends in_stock_only=1 when inStockOnly is true and omits it when false', async () => {
        const apiConfig = require('../config/apiConfig').default;
        const spy = jest.spyOn(apiConfig, 'get').mockResolvedValue({
            data: { data: [], meta: { total: 0 } },
        });
        const { fetchBrandClickable } = jest.requireActual('../store/action/pos/posAllProductAction');
        const dispatch = jest.fn();

        await fetchBrandClickable('', 5, 732, 1, 'Chili', false, false, true)(dispatch);
        expect(spy).toHaveBeenCalledWith(
            'products?filter[brand_id]=&filter[product_category_id]=5&warehouse_id=732&filter[search]=Chili&pos_sort=1&in_stock_only=1&page[size]=24&page[number]=1'
        );

        spy.mockClear();
        await fetchBrandClickable('', '', 731, 1, '', false, false, false)(dispatch);
        expect(spy).toHaveBeenCalledWith(
            'products?filter[brand_id]=&filter[product_category_id]=&warehouse_id=731&filter[search]=&pos_sort=1&page[size]=24&page[number]=1'
        );

        spy.mockRestore();
    });

    test('Default Warehouse OFF (selectedOption=null) shows warehouse selection prompt and hides products', () => {
        const products = [buildProduct(2120, 'হলুদের গুঁড়া ১০০ গ্রাম', 731, 144, 144)];
        const store = createStore(
            combineReducers({
                posAllProducts: () => products,
                allConfigData: () => ({}),
                isLoading: () => false,
                totalProductRecord: () => products.length,
            }),
            applyMiddleware(thunk)
        );

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <Product
                        cartProducts={[]}
                        updateCart={jest.fn()}
                        customCart={[]}
                        cartProductIds={[]}
                        setCartProductIds={jest.fn()}
                        settings={{ attributes: { show_pos_stock_product: 'false', pos_use_default_warehouse: 'false' } }}
                        selectedOption={null}
                        onScrollCallAPI={jest.fn()}
                        page={1}
                        setPage={jest.fn()}
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId('pos-warehouse-required-prompt')).toBeInTheDocument();
        expect(screen.getByText('Select a Warehouse')).toBeInTheDocument();
        expect(screen.queryByText('হলুদের গুঁড়া ১০০ গ্রাম')).not.toBeInTheDocument();
    });

    test('PaymentButton blocks sale creation when no warehouse is selected', () => {
        const PaymentButton = require('../frontend/components/cart-product/PaymentButton').default;
        const setCashPayment = jest.fn();
        const store = createStore(
            combineReducers({
                allConfigData: () => ({}),
            }),
            applyMiddleware(thunk)
        );

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{
                    'pos.hold-list-btn.title': 'Hold',
                    'pos.cash-payment-btn.title': 'Pay Now',
                    'pos.reset-btn.title': 'Reset',
                }}>
                    <PaymentButton
                        updateProducts={[{ id: 2120, quantity: 1 }]}
                        setCashPayment={setCashPayment}
                        selectedOption={null}
                        cartItemValue={{ discount: 0, tax: 0, shipping: 0 }}
                        subTotal={100}
                        grandTotal={100}
                        holdListId={{ referenceNumber: '' }}
                        cashPaymentValue={{ notes: '' }}
                        setUpdateProducts={jest.fn()}
                        setCartItemValue={jest.fn()}
                    />
                </IntlProvider>
            </Provider>
        );

        fireEvent.click(screen.getByText('pos-pay-now.btn'));
        expect(setCashPayment).not.toHaveBeenCalled();
    });

    test('PosMainPage guards auto-selection with pos_use_default_warehouse and default_warehouse_pos_enabled', () => {
        const fs = require('fs');
        const path = require('path');
        const mainPageSrc = fs.readFileSync(
            path.resolve(__dirname, '../frontend/components/PosMainPage.js'),
            'utf8'
        );

        expect(mainPageSrc).toContain('pos_use_default_warehouse !== "false"');
        expect(mainPageSrc).toContain('default_warehouse_pos_enabled !== "false"');
        expect(mainPageSrc).toContain('setSelectedOption(null)');
    });
});
