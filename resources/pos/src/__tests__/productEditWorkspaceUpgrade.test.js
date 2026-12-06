import React from 'react';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { MemoryRouter } from 'react-router-dom';
import { formatProductVariationLabel } from '../components/product/productWarehouseStockHelpers';
import ProductPricingManager from '../components/product/ProductPricingManager';
import ProductVariationsTab from '../components/product/ProductVariationsTab';
import ProductHistoryTab from '../components/product/ProductHistoryTab';
import apiConfig from '../config/apiConfig';

jest.mock('../config/apiConfig', () => ({
    get: jest.fn(),
    post: jest.fn(),
    patch: jest.fn(),
    delete: jest.fn(),
}));

const mockStore = {
    getState: () => ({}),
    dispatch: jest.fn(),
    subscribe: () => () => {},
};

const variableMainProduct = {
    id: 100,
    attributes: {
        name: 'হলুদের গুঁড়া (কৌটা)',
        code: 'HAF-TP',
        product_type: 2,
        products: [
            {
                id: 101,
                name: 'হলুদের গুঁড়া (কৌটা)',
                code: 'HAF-0004',
                product_cost: 45,
                product_price: 70,
                showroom_price: 63,
                wholesale_price: 60,
                in_stock: 144,
                variation_product: { variation_type_name: '১০০ গ্রাম' },
                sale_unit_name: { name: 'গ্রাম' },
            },
            {
                id: 102,
                name: 'হলুদের গুঁড়া (কৌটা)',
                code: 'HAF-0005',
                product_cost: 85,
                product_price: 130,
                showroom_price: 115,
                wholesale_price: 110,
                in_stock: 25,
                variation_product: { variation_type_name: '২০০ গ্রাম' },
                sale_unit_name: { name: 'গ্রাম' },
            },
        ],
    },
};

const singleMainProduct = {
    id: 200,
    attributes: {
        name: 'মসুরের ডাল',
        code: 'HAF-0060',
        product_type: 1,
        products: [
            {
                id: 201,
                name: 'মসুরের ডাল',
                code: 'HAF-0060',
                product_cost: 110,
                product_price: 140,
                showroom_price: 135,
                wholesale_price: 125,
                in_stock: 50,
            },
        ],
    },
};

describe('Product Edit Workspace Upgrade', () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    it('formats Bangla parent + variation names without duplication and handles single products', () => {
        expect(
            formatProductVariationLabel(variableMainProduct, variableMainProduct.attributes.products[0])
        ).toBe('হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম');

        expect(
            formatProductVariationLabel(
                { attributes: { name: 'হলুদের গুঁড়া — ১০০ গ্রাম' } },
                { variation_product: { variation_type_name: '১০০ গ্রাম' } }
            )
        ).toBe('হলুদের গুঁড়া — ১০০ গ্রাম');

        expect(
            formatProductVariationLabel(singleMainProduct, singleMainProduct.attributes.products[0])
        ).toBe('মসুরের ডাল');
    });

    it('renders independent variation pricing, hides cost when unauthorized, and saves via quick-prices', async () => {
        apiConfig.patch.mockResolvedValueOnce({ data: { data: {} } });

        const { rerender } = render(
            <Provider store={mockStore}>
                <ProductPricingManager
                    mainProduct={variableMainProduct}
                    config={['manage_products']}
                    currencySymbol="৳"
                />
            </Provider>
        );

        expect(screen.getByText('হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম')).toBeInTheDocument();
        expect(screen.getByText('হলুদের গুঁড়া (কৌটা) — ২০০ গ্রাম')).toBeInTheDocument();
        expect(screen.getByText(/POS Default/i)).toBeInTheDocument();

        const mrpInput = screen.getByLabelText('MRP price for হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম');
        fireEvent.change(mrpInput, { target: { value: '75' } });

        const saveButtons = screen.getAllByRole('button', { name: 'Save' });
        await act(async () => {
            fireEvent.click(saveButtons[0]);
        });

        expect(apiConfig.patch).toHaveBeenCalledWith('products/101/quick-prices', {
            product_cost: 45,
            product_price: 75,
            showroom_price: 63,
            wholesale_price: 60,
        });

        // Unauthorized cost viewer (no manage_products/manage_purchase/manage_reports)
        rerender(
            <Provider store={mockStore}>
                <ProductPricingManager
                    mainProduct={variableMainProduct}
                    config={['manage_pos_screen']}
                    currencySymbol="৳"
                />
            </Provider>
        );

        expect(screen.queryByLabelText(/Cost price for/i)).not.toBeInTheDocument();
    });

    it('shows variation table for variable products and notice for single products', async () => {
        apiConfig.post.mockResolvedValueOnce({ data: { data: { id: 103 } } });

        const { rerender } = render(
            <Provider store={mockStore}>
                <MemoryRouter>
                    <ProductVariationsTab mainProduct={variableMainProduct} config={['manage_products']} currencySymbol="৳" />
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByTestId('product-variations-tab')).toBeInTheDocument();
        expect(screen.getByText('হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম')).toBeInTheDocument();
        expect(screen.getByText('HAF-0004')).toBeInTheDocument();
        expect(screen.getByText('+ Add New Variation')).toBeInTheDocument();

        // Open Edit Variation modal and save
        const editButtons = screen.getAllByRole('button', { name: 'Edit' });
        fireEvent.click(editButtons[0]);
        expect(screen.getByLabelText(/Variation Name \/ Size/i)).toHaveValue('১০০ গ্রাম');
        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: 'Save Variation' }));
        });
        expect(apiConfig.post).toHaveBeenCalledWith(
            'products/101/variation',
            expect.any(FormData)
        );

        rerender(
            <Provider store={mockStore}>
                <MemoryRouter>
                    <ProductVariationsTab mainProduct={singleMainProduct} config={['manage_products']} currencySymbol="৳" />
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByTestId('single-product-variations-notice')).toBeInTheDocument();
    });

    it('loads stock movement history and shows honest price history notice', async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                data: {
                    data: [
                        {
                            id: 1,
                            quantity_before: 100,
                            quantity_change: 44,
                            quantity_after: 144,
                            type: 'adjustment',
                            created_at: '2026-12-03T10:00:00Z',
                            warehouse: { id: 731, name: 'Home' },
                            product: {
                                id: 101,
                                name: 'হলুদের গুঁড়া (কৌটা)',
                                code: 'HAF-0004',
                                variation_product: { variation_type_name: '১০০ গ্রাম' },
                            },
                            user: { first_name: 'Admin', last_name: 'User' },
                        },
                    ],
                },
            },
        });

        render(<ProductHistoryTab mainProduct={variableMainProduct} />);

        await waitFor(() => {
            expect(screen.getByText('হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম')).toBeInTheDocument();
        });
        expect(apiConfig.get).toHaveBeenCalledWith('stock-movements?product_ids=101,102&page[size]=50');
        expect(screen.getByText('Home')).toBeInTheDocument();
        expect(screen.getByText('+44')).toBeInTheDocument();
        expect(screen.getByText(/Auditable price-change history is not stored/i)).toBeInTheDocument();
    });
});
