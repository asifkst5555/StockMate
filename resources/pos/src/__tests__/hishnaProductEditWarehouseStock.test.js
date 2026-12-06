import React from 'react';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import apiConfig from '../config/apiConfig';
import ProductWarehouseStockEditor from '../components/product/ProductWarehouseStockEditor';

const buildMainProduct = () => ({
    id: 2120,
    attributes: {
        name: 'হলুদের গুঁড়া (কৌটা)',
        products: [
            {
                id: 2120,
                code: 'HAF-0004',
                name: 'হলুদের গুঁড়া (কৌটা) ১০০ গ্রাম',
                in_stock: 144,
                variation_product: { variation_type_name: '১০০ গ্রাম' },
                warehouse: [
                    { warehouse_id: 731, name: 'Home', total_quantity: 144 },
                    { warehouse_id: 732, name: 'Restaurant', total_quantity: 0 },
                ],
            },
            {
                id: 2121,
                code: 'HAF-0005',
                name: 'হলুদের গুঁড়া (কৌটা) ২০০ গ্রাম',
                in_stock: 25,
                variation_product: { variation_type_name: '২০০ গ্রাম' },
                warehouse: [
                    { warehouse_id: 731, name: 'Home', total_quantity: 25 },
                    { warehouse_id: 732, name: 'Restaurant', total_quantity: 0 },
                ],
            },
            {
                id: 2122,
                code: 'HAF-0006',
                name: 'হলুদের গুঁড়া (কৌটা) ৫০০ গ্রাম',
                in_stock: 0,
                variation_product: { variation_type_name: '৫০০ গ্রাম' },
                warehouse: [
                    { warehouse_id: 731, name: 'Home', total_quantity: 0 },
                    { warehouse_id: 732, name: 'Restaurant', total_quantity: 0 },
                ],
            },
        ],
    },
});

const warehouses = [
    { id: 731, attributes: { name: 'Home' } },
    { id: 732, attributes: { name: 'Restaurant' } },
];

describe('ProductWarehouseStockEditor', () => {
    test('displays selected warehouse stock, total stock separately, and saves auditable adjustment only for selected warehouse', async () => {
        const postSpy = jest.spyOn(apiConfig, 'post').mockResolvedValue({ data: { success: true } });
        const onStockUpdated = jest.fn();
        const store = createStore(combineReducers({ dummy: () => ({}) }), applyMiddleware(thunk));
        const mainProduct = buildMainProduct();

        render(
            <Provider store={store}>
                <ProductWarehouseStockEditor
                    mainProduct={mainProduct}
                    warehouses={warehouses}
                    onStockUpdated={onStockUpdated}
                />
            </Provider>
        );

        expect(screen.getByText('Total Stock (All Warehouses): 169')).toBeInTheDocument();
        expect(screen.getByTestId('selected-warehouse-total')).toHaveTextContent('Home Stock: 169');
        expect(screen.getByTestId('product-variation-label-2120')).toHaveTextContent('হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম');
        expect(screen.getByTestId('product-variation-label-2121')).toHaveTextContent('হলুদের গুঁড়া (কৌটা) — ২০০ গ্রাম');
        expect(screen.getByTestId('product-variation-label-2122')).toHaveTextContent('হলুদের গুঁড়া (কৌটা) — ৫০০ গ্রাম');
        expect(screen.getByTestId('current-wh-stock-2120')).toHaveTextContent('144');
        expect(screen.getByTestId('current-wh-stock-2121')).toHaveTextContent('25');
        expect(screen.getByTestId('current-wh-stock-2122')).toHaveTextContent('0');

        // Switch to Restaurant (732)
        fireEvent.change(screen.getByLabelText('Warehouse'), { target: { value: '732' } });
        expect(screen.getByTestId('selected-warehouse-total')).toHaveTextContent('Restaurant Stock: 0');
        expect(screen.getByTestId('current-wh-stock-2120')).toHaveTextContent('0');

        // Switch back to Home (731) and edit HAF-0004: 144 -> 150
        fireEvent.change(screen.getByLabelText('Warehouse'), { target: { value: '731' } });
        await waitFor(() => expect(screen.getByLabelText('New quantity for HAF-0004')).toHaveValue(144));
        fireEvent.change(screen.getByLabelText('New quantity for HAF-0004'), { target: { value: '150' } });
        const saveBtn = screen.getByText('Save Home Stock');
        await waitFor(() => expect(saveBtn).not.toBeDisabled());
        fireEvent.click(saveBtn);

        await waitFor(() => expect(postSpy).toHaveBeenCalledTimes(1));
        expect(postSpy.mock.calls[0][1]).toMatchObject({
            warehouse_id: 731,
            adjustment_items: [{ product_id: 2120, quantity: 6, method_type: 1 }],
        });
        expect(onStockUpdated).toHaveBeenCalledTimes(1);
        postSpy.mockRestore();
    });

    test('displays single product name directly without duplicating or appending separator', () => {
        const store = createStore(combineReducers({ dummy: () => ({}) }), applyMiddleware(thunk));
        const singleMainProduct = {
            id: 2176,
            attributes: {
                name: 'মসুরের ডাল',
                products: [
                    {
                        id: 2176,
                        code: 'HAF-0060',
                        name: 'মসুরের ডাল',
                        in_stock: 15,
                        warehouse: [
                            { warehouse_id: 731, name: 'Home', total_quantity: 10 },
                            { warehouse_id: 732, name: 'Restaurant', total_quantity: 5 },
                        ],
                    },
                ],
            },
        };

        render(
            <Provider store={store}>
                <ProductWarehouseStockEditor
                    mainProduct={singleMainProduct}
                    warehouses={warehouses}
                    onStockUpdated={jest.fn()}
                />
            </Provider>
        );

        expect(screen.getByTestId('product-variation-label-2176')).toHaveTextContent('মসুরের ডাল');
        expect(screen.getByTestId('product-variation-label-2176')).not.toHaveTextContent('—');
        expect(screen.getByText('HAF-0060')).toBeInTheDocument();
    });
});
