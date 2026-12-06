import React from 'react';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import ProductVariationsTab from '../components/product/ProductVariationsTab';
import apiConfig from '../config/apiConfig';

jest.mock('../config/apiConfig', () => ({
    get: jest.fn(),
    post: jest.fn(),
    patch: jest.fn(),
    delete: jest.fn(),
}));

const mockStore = {
    getState: () => ({}),
    subscribe: () => () => {},
    dispatch: jest.fn(),
};

describe('Single Product -> Variable Product Evolution UI', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue({
            data: {
                data: {
                    main_product_id: 42,
                    name: 'গুঁড়ের চিনি',
                    original_product: {
                        id: 100,
                        code: 'HAF-0069',
                        product_code: 'HAF-0069',
                        product_cost: 50,
                        product_price: 70,
                        total_stock: 25,
                    },
                    history_counts: {
                        sales: 3,
                        purchases: 2,
                        sale_returns: 0,
                        purchase_returns: 0,
                        stock_movements: 5,
                    },
                },
            },
        });
        apiConfig.post.mockResolvedValue({ data: { data: {} } });
    });

    it('renders Product Variations (0) and guided conversion preview for Single Products', async () => {
        const singleMainProduct = {
            id: 42,
            attributes: {
                name: 'গুঁড়ের চিনি',
                code: 'HAF-0069',
                product_type: 1,
                products: [
                    {
                        id: 100,
                        code: 'HAF-0069',
                        product_code: 'HAF-0069',
                        product_cost: 50,
                        product_price: 70,
                        total_stock: 25,
                    },
                ],
            },
        };

        render(
            <Provider store={mockStore}>
                <ProductVariationsTab
                    mainProduct={singleMainProduct}
                    config={['manage_products', 'view_product_cost']}
                    currencySymbol="৳"
                />
            </Provider>
        );

        expect(screen.getByText('Product Variations (0)')).toBeInTheDocument();
        expect(screen.getByText(/This product currently has no variations/i)).toBeInTheDocument();

        const addFirstBtn = screen.getByTestId('add-first-variation-btn');
        fireEvent.click(addFirstBtn);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith('main-products/42/conversion-preview');
        });

        const existingInput = screen.getByTestId('existing-variation-name-input');
        fireEvent.change(existingInput, { target: { value: '১০০ গ্রাম' } });

        const firstNewNameInput = screen.getByPlaceholderText('e.g. ২৫০ গ্রাম');
        fireEvent.change(firstNewNameInput, { target: { value: '২৫০ গ্রাম' } });

        fireEvent.click(screen.getByTestId('review-conversion-btn'));

        await waitFor(() => {
            expect(screen.getByTestId('conversion-preview-summary')).toBeInTheDocument();
        });
        expect(screen.getByText(/Sales: 3/i)).toBeInTheDocument();
        expect(screen.getByTestId('confirm-convert-btn')).toBeInTheDocument();
    });

    it('renders Bulk Add button for existing Variable Products', () => {
        const variableMainProduct = {
            id: 55,
            attributes: {
                name: 'হলুদের গুঁড়া',
                product_type: 2,
                products: [
                    {
                        id: 201,
                        code: 'HAF-0004',
                        product_price: 90,
                        is_active: true,
                        variation_product: { variation_type_name: '১০০ গ্রাম' },
                    },
                ],
            },
        };

        render(
            <Provider store={mockStore}>
                <ProductVariationsTab
                    mainProduct={variableMainProduct}
                    config={['manage_products']}
                    currencySymbol="৳"
                />
            </Provider>
        );

        expect(screen.getByTestId('bulk-add-variations-btn')).toBeInTheDocument();
    });
});
