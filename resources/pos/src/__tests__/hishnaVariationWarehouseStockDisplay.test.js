import React from 'react';
import { render, screen, within, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import { IntlProvider } from 'react-intl';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import ProductDetail from '../components/product/ProductDetail';
import WarehouseStockBreakdownDrawer from '../components/product/WarehouseStockBreakdownDrawer';
import WarehouseStockFilterDropdown from '../components/product/WarehouseStockFilterDropdown';
import {
    buildWarehouseBreakdownRows,
    extractWarehouseList,
    getRootProductWarehouseStock,
    getRootProductTotalStock,
    getSubProductWarehouseStock,
} from '../components/product/productWarehouseStockHelpers';

jest.mock('../store/action/productAction', () => ({
    fetchMainProduct: jest.fn(() => () => Promise.resolve()),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: jest.fn(() => () => Promise.resolve()),
}));
jest.mock('../components/MasterLayout', () => ({ children }) => <div>{children}</div>);
jest.mock('../components/header/HeaderTitle', () => ({ title }) => <h1>{title}</h1>);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../shared/components/loaders/Spinner', () => () => <div>Spinner</div>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../components/product/WareHouseDetailsModal', () => () => null);
jest.mock('../components/product/EditSubProductModal', () => () => null);
jest.mock('../components/product/DeleteProduct', () => () => null);
jest.mock('../components/product/CreateSubProductModal', () => () => null);

describe('Hishna Variation & Root Product Warehouse Stock Display', () => {
    const warehousesFixture = [
        { id: 730, attributes: { name: 'warehouse', pos_enabled: false } },
        { id: 731, attributes: { name: 'Home', pos_enabled: true } },
        { id: 732, attributes: { name: 'Restaurant', pos_enabled: true } },
    ];

    const haf0004Variations = [
        {
            id: 2120,
            code: 'HAF-0004',
            product_price: 75,
            showroom_price: 60,
            wholesale_price: 55,
            product_cost: 47,
            in_stock: 144,
            stock_alert: 0,
            variation_product: { variation_name: '১০০ গ্রাম', variation_type_name: 'Pack Size' },
            warehouse: [
                { warehouse_id: 731, name: 'Home', total_quantity: 144 },
                { warehouse_id: 732, name: 'Restaurant', total_quantity: 0 },
            ],
        },
        {
            id: 2121,
            code: 'HAF-0005',
            product_price: 160,
            showroom_price: 128,
            wholesale_price: 100,
            product_cost: 86,
            in_stock: 25,
            stock_alert: 0,
            variation_product: { variation_name: '২০০ গ্রাম', variation_type_name: 'Pack Size' },
            warehouse: [
                { warehouse_id: 731, name: 'Home', total_quantity: 25 },
                { warehouse_id: 732, name: 'Restaurant', total_quantity: 0 },
            ],
        },
        {
            id: 2122,
            code: 'HAF-0006',
            product_price: 335,
            showroom_price: 268,
            wholesale_price: 250,
            product_cost: 197,
            in_stock: 0,
            stock_alert: 0,
            variation_product: { variation_name: '৫০০ গ্রাম', variation_type_name: 'Pack Size' },
            warehouse: [
                { warehouse_id: 731, name: 'Home', total_quantity: 0 },
                { warehouse_id: 732, name: 'Restaurant', total_quantity: 0 },
            ],
        },
    ];

    test('extractWarehouseList excludes disabled zero-stock warehouse and computes root/variation warehouse totals', () => {
        const list = extractWarehouseList(warehousesFixture, haf0004Variations);
        expect(list).toEqual([
            { id: 731, name: 'Home' },
            { id: 732, name: 'Restaurant' },
        ]);

        expect(getRootProductWarehouseStock(haf0004Variations, { id: 731, name: 'Home' })).toBe(169);
        expect(getRootProductWarehouseStock(haf0004Variations, { id: 732, name: 'Restaurant' })).toBe(0);
        expect(getRootProductTotalStock(haf0004Variations)).toBe(169);
        expect(getSubProductWarehouseStock(haf0004Variations[0], { id: 731, name: 'Home' })).toBe(144);
        expect(getSubProductWarehouseStock(haf0004Variations[2], { id: 731, name: 'Home' })).toBe(0);
    });

    test('works generically for other tenants with custom warehouse names and single products', () => {
        const tenantBWarehouses = [
            { id: 501, attributes: { name: 'Main Store', pos_enabled: true } },
            { id: 502, attributes: { name: 'Outlet', pos_enabled: true } },
        ];
        const singleProductSub = [
            {
                id: 9001,
                in_stock: 15,
                warehouse: [
                    { warehouse_id: 501, name: 'Main Store', total_quantity: 10 },
                    { warehouse_id: 502, name: 'Outlet', total_quantity: 5 },
                ],
            },
        ];

        const cols = extractWarehouseList(tenantBWarehouses, singleProductSub);
        expect(cols).toEqual([
            { id: 501, name: 'Main Store' },
            { id: 502, name: 'Outlet' },
        ]);
        expect(getRootProductWarehouseStock(singleProductSub, cols[0])).toBe(10);
        expect(getRootProductWarehouseStock(singleProductSub, cols[1])).toBe(5);
        expect(getRootProductTotalStock(singleProductSub)).toBe(15);
    });

    test('ProductDetail variation table displays Home Stock, Restaurant Stock, and Total Stock per variation', () => {
        const mainProduct = {
            id: 2120,
            attributes: {
                name: 'হলুদের গুঁড়া (কৌটা)',
                code: 'HAF-0004',
                product_type: 2,
                images: { imageUrls: [] },
                products: haf0004Variations,
            },
        };

        const store = createStore(
            combineReducers({
                products: () => [mainProduct],
                warehouses: () => warehousesFixture,
                isLoading: () => false,
                frontSetting: () => ({ value: { currency_symbol: '৳' } }),
                allConfigData: () => ({ permissions: [] }),
            }),
            applyMiddleware(thunk)
        );

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter initialEntries={['/user/products/detail/2120']}>
                        <Routes>
                            <Route path="/user/products/detail/:id" element={<ProductDetail />} />
                        </Routes>
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.queryByText('Home Stock')).not.toBeInTheDocument();
        expect(screen.queryByText('Restaurant Stock')).not.toBeInTheDocument();
        expect(screen.getByText('Total Stock')).toBeInTheDocument();

        const row100 = screen.getByText(/১০০ গ্রাম\(Pack Size\)/).closest('tr');
        expect(within(row100).getByText('144')).toBeInTheDocument();

        fireEvent.click(within(row100).getByRole('button', { name: /View stock breakdown/i }));
        expect(screen.getByTestId('breakdown-total-stock')).toHaveTextContent('144');
        expect(screen.getByTestId('breakdown-wh-731')).toHaveTextContent('Home');
        expect(screen.getByTestId('breakdown-wh-731')).toHaveTextContent('144');
        expect(screen.getByTestId('breakdown-wh-732')).toHaveTextContent('Restaurant');
        expect(screen.getByTestId('breakdown-wh-732')).toHaveTextContent('0');
    });

    test('WarehouseStockBreakdownDrawer scales to many warehouses and supports search filtering', () => {
        const manyWarehouses = Array.from({ length: 25 }, (_, idx) => ({
            id: idx + 1,
            name: `Warehouse ${idx + 1}`,
        }));
        const rows = buildWarehouseBreakdownRows(manyWarehouses, [
            {
                id: 1,
                in_stock: 12,
                warehouse: [{ warehouse_id: 17, name: 'Warehouse 17', total_quantity: 12 }],
            },
        ]);

        render(
            <WarehouseStockBreakdownDrawer
                show={true}
                onHide={jest.fn()}
                title="Bulk Product"
                code="BLK-01"
                totalStock={12}
                warehouseRows={rows}
            />
        );

        expect(screen.getByTestId('breakdown-total-stock')).toHaveTextContent('12');
        expect(screen.getByTestId('breakdown-wh-17')).toHaveTextContent('12');

        fireEvent.change(screen.getByLabelText('Search warehouses'), {
            target: { value: 'Warehouse 17' },
        });
        expect(screen.getByTestId('breakdown-wh-17')).toBeInTheDocument();
        expect(screen.queryByTestId('breakdown-wh-1')).not.toBeInTheDocument();
    });

    test('WarehouseStockFilterDropdown supports orange selected state, keyboard navigation, outside click, and closes on selection', () => {
        const handleChange = jest.fn();
        const warehouses = [
            { id: 1, name: 'Manhattan Backroom Stock' },
            { id: 2, name: 'Manhattan Sales Floor' },
        ];

        const { container } = render(
            <div>
                <span id="wh-label">Warehouse Stock View:</span>
                <WarehouseStockFilterDropdown
                    id="wh-filter"
                    labelId="wh-label"
                    value="all"
                    warehouses={warehouses}
                    onChange={handleChange}
                />
                <button type="button">Outside</button>
            </div>
        );

        expect(container.querySelector('select')).toBeNull();
        const trigger = screen.getByRole('button', { name: /All Warehouses \(Total\)/i });
        expect(trigger).toHaveAttribute('aria-expanded', 'false');

        // Open with ArrowDown, move down, select with Enter
        fireEvent.keyDown(trigger, { key: 'ArrowDown' });
        expect(trigger).toHaveAttribute('aria-expanded', 'true');
        const selectedOpt = screen.getByRole('option', { name: 'All Warehouses (Total)' });
        expect(selectedOpt).toHaveClass('is-selected');
        expect(selectedOpt.querySelector('svg[data-icon="check"]')).toBeInTheDocument();

        fireEvent.keyDown(trigger, { key: 'ArrowDown' });
        fireEvent.keyDown(trigger, { key: 'Enter' });
        expect(handleChange).toHaveBeenCalledWith('1');
        expect(trigger).toHaveAttribute('aria-expanded', 'false');

        // Open on click, close on Escape
        fireEvent.click(trigger);
        expect(screen.getByRole('listbox')).toBeInTheDocument();
        fireEvent.keyDown(trigger, { key: 'Escape' });
        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();

        // Open on click, close on outside mousedown
        fireEvent.click(trigger);
        expect(screen.getByRole('listbox')).toBeInTheDocument();
        fireEvent.mouseDown(screen.getByText('Outside'));
        expect(screen.queryByRole('listbox')).not.toBeInTheDocument();

        // Verify orange theme CSS rules
        const fs = require('fs');
        const path = require('path');
        const css = fs.readFileSync(
            path.resolve(__dirname, '../components/product/WarehouseStockBreakdown.css'),
            'utf8'
        );
        expect(css).toContain('.sm-wh-dropdown__option.is-selected');
        expect(css).toContain('#ff6b00');
        expect(css).toContain('#fff1e6');
        expect(css).toContain('#fff8f2');
    });
});
