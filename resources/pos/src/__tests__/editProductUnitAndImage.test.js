import React from 'react';
import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import EditProduct from '../components/product/EditProduct';

jest.mock('../components/MasterLayout', () => ({ children }) => <div>{children}</div>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../components/header/HeaderTitle', () => () => <div>Edit Product</div>);
jest.mock('../components/product/ProductForm', () => (props) => (
    <div data-testid="mock-product-form">
        <span data-testid="resolved-product-unit-id">{props.productUnit?.[0]?.id ?? 'BLANK'}</span>
        <span data-testid="resolved-product-unit-name">{props.productUnit?.[0]?.attributes?.name ?? 'BLANK'}</span>
        <span data-testid="resolved-sale-unit-id">{props.singleProduct?.[0]?.sale_unit?.value ?? 'BLANK'}</span>
    </div>
));
jest.mock('../store/action/productAction', () => ({
    fetchMainProduct: () => ({ type: 'NOOP' }),
}));
jest.mock('../store/action/baseUnitsAction', () => ({
    fetchAllBaseUnits: () => ({ type: 'NOOP' }),
}));
jest.mock('../store/action/productUnitAction', () => ({
    productUnitDropdown: () => ({ type: 'NOOP' }),
}));
jest.mock('../store/action/unitsAction', () => ({
    fetchAllunits: () => ({ type: 'NOOP' }),
}));

describe('EditProduct product_unit resolution for unit-ID backed products (HAF-0058)', () => {
    it('resolves base_unit ID from subProduct.product_unit_name.base_unit instead of leaving Product Unit blank', () => {
        const mockState = {
            base: [
                { id: 600, attributes: { name: 'piece' } },
                { id: 602, attributes: { name: 'kilogram' } },
            ],
            products: [
                {
                    id: 2174,
                    attributes: {
                        name: 'লিচু ফুলের মধু ৫০০ গ্রাম',
                        code: 'HAF-0058',
                        product_type: 1,
                        product_unit: { id: 602, name: 'kilogram' },
                        images: { imageUrls: [], id: [] },
                        products: [
                            {
                                id: 2174,
                                product_category_id: 438,
                                product_category_name: 'সরিষার তেল, ঘি ও মধু',
                                brand_id: 100,
                                brand_name: 'Hishna Agro Food',
                                barcode_symbol: 1,
                                product_unit: '361',
                                product_unit_name: { id: 361, name: 'Gram', base_unit: 602 },
                                sale_unit_name: { id: 361, name: 'Gram' },
                                purchase_unit_name: { id: 361, name: 'Gram' },
                                expiry_date: null,
                                quantity_limit: null,
                                notes: null,
                            },
                        ],
                    },
                },
            ],
        };

        const store = {
            getState: () => mockState,
            subscribe: () => () => {},
            dispatch: jest.fn(),
        };

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{ 'product.edit.title': 'Edit Product', 'status.filter.received.label': 'Received' }}>
                    <MemoryRouter initialEntries={['/user/products/edit/2174']}>
                        <Routes>
                            <Route path="/user/products/edit/:id" element={<EditProduct />} />
                        </Routes>
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId('resolved-product-unit-id')).toHaveTextContent('602');
        expect(screen.getByTestId('resolved-product-unit-name')).toHaveTextContent('kilogram');
        expect(screen.getByTestId('resolved-sale-unit-id')).toHaveTextContent('361');
    });
});
