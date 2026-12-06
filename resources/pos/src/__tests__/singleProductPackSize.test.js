import React from 'react';
import _ from 'lodash';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';

global._ = _;
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { MemoryRouter } from 'react-router-dom';
import ProductForm from '../components/product/ProductForm';
import {
    formatPackSizeLabel,
    formatProductVariationLabel,
    toBanglaDigits,
} from '../components/product/productWarehouseStockHelpers';

jest.mock('../components/product/MultipleImage', () => () => <div data-testid="mock-multiple-image" />);
jest.mock('../shared/datepicker/ReactDatePicker', () => () => <div data-testid="mock-date-picker" />);
jest.mock('../components/units/UnitsForm', () => () => null);
jest.mock('../components/brands/BrandsForm', () => () => null);
jest.mock('../components/productCategory/ProductCategoryForm', () => () => null);
jest.mock('../hooks/useFormFieldConfig', () => () => ({
    isVisible: () => true,
    isRequired: () => false,
    getLabel: (_field, fallback) => fallback,
    getHelpText: () => '',
}));
jest.mock('../store/action/unitsAction', () => ({
    fetchUnits: jest.fn(() => ({ type: 'FETCH_UNITS' })),
    addUnit: jest.fn(() => ({ type: 'ADD_UNIT' })),
}));
jest.mock('../store/action/productCategoryAction', () => ({
    fetchAllProductCategories: jest.fn(() => ({ type: 'FETCH_CATS' })),
    addProductCategory: jest.fn(() => ({ type: 'ADD_CAT' })),
}));
jest.mock('../store/action/brandsAction', () => ({
    fetchAllBrands: jest.fn(() => ({ type: 'FETCH_BRANDS' })),
    addBrand: jest.fn(() => ({ type: 'ADD_BRAND' })),
}));
jest.mock('../store/action/productAction', () => ({
    editMainProduct: jest.fn(() => ({ type: 'EDIT_MAIN_PRODUCT' })),
    fetchProduct: jest.fn(() => ({ type: 'FETCH_PRODUCT' })),
}));
jest.mock('../store/action/productUnitAction', () => ({
    productUnitDropdown: jest.fn(() => ({ type: 'UNIT_DROPDOWN' })),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: jest.fn(() => ({ type: 'FETCH_WAREHOUSES' })),
}));
jest.mock('../store/action/supplierAction', () => ({
    fetchAllSuppliers: jest.fn(() => ({ type: 'FETCH_SUPPLIERS' })),
}));

const createMockStore = () => ({
    getState: () => ({
        warehouses: [],
        suppliers: [],
        brands: [{ id: 1, attributes: { name: 'Hishna' } }],
        productCategories: [{ id: 1, attributes: { name: 'Powder' } }],
        productUnits: [{ id: 1, attributes: { name: 'Piece' } }],
        frontSetting: { value: { currency_symbol: '৳' } },
        config: ['manage_products'],
        variations: [],
    }),
    dispatch: jest.fn(),
    subscribe: () => () => {},
});

describe('Single Product Pack Size / Net Weight', () => {
    beforeEach(() => {
        window.localStorage.setItem('updated_language', 'bn');
    });

    afterEach(() => {
        window.localStorage.removeItem('updated_language');
    });

    it('formats pack size labels in English and Bangla numerals cleanly', () => {
        expect(toBanglaDigits('100')).toBe('১০০');
        expect(formatPackSizeLabel(100, 'g', 'en')).toBe('100 g');
        expect(formatPackSizeLabel(100, 'g', 'bn')).toBe('১০০ গ্রাম');
        expect(formatPackSizeLabel(1000, 'g', 'bn')).toBe('১০০০ গ্রাম');
        expect(formatPackSizeLabel(1000, 'ml', 'bn')).toBe('১০০০ মিলি');
        expect(formatPackSizeLabel(1, 'kg', 'bn')).toBe('১ কেজি');
        expect(formatPackSizeLabel(null, 'g', 'bn')).toBeNull();
        expect(formatPackSizeLabel('', 'g', 'en')).toBeNull();
    });

    it('formats single products with pack size without duplicating labels and preserves variable products', () => {
        expect(
            formatProductVariationLabel('চিয়া সিড', { pack_size: 100, pack_size_unit: 'g' }, 'bn')
        ).toBe('চিয়া সিড — ১০০ গ্রাম');

        expect(
            formatProductVariationLabel('মসুরের ডাল', { pack_size: 1000, pack_size_unit: 'g' }, 'bn')
        ).toBe('মসুরের ডাল — ১০০০ গ্রাম');

        expect(
            formatProductVariationLabel('সরিষার তেল — ১০০০ মিলি', { pack_size: 1000, pack_size_unit: 'ml' }, 'bn')
        ).toBe('সরিষার তেল — ১০০০ মিলি');

        expect(
            formatProductVariationLabel('মসুরের ডাল', { pack_size: null, pack_size_unit: null }, 'bn')
        ).toBe('মসুরের ডাল');

        expect(
            formatProductVariationLabel(
                'হলুদের গুঁড়া (কৌটা)',
                { variation_product: { variation_type_name: '১০০ গ্রাম' } },
                'bn'
            )
        ).toBe('হলুদের গুঁড়া (কৌটা) — ১০০ গ্রাম');
    });

    it('renders Pack Size / Net Weight fields on Edit for Single Product HAF-0073 even when pack_size is NULL', async () => {
        const singleProductHaf0073 = [
            {
                id: 2189,
                name: 'অশগন্ধা মূল পাউডার',
                code: 'HAF-0073',
                product_type: 1,
                product_category_id: { value: 1, label: 'Powder' },
                brand_id: { value: 1, label: 'Hishna' },
                barcode_symbol: 1,
                product_unit: 1,
                sale_unit: { value: 1, label: 'Piece' },
                purchase_unit: { value: 1, label: 'Piece' },
                pack_size: null,
                pack_size_unit: 'g',
                quantity_limit: '',
                notes: '',
                images: {},
                isEdit: true,
            },
        ];

        render(
            <Provider store={createMockStore()}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={{}} onError={() => {}}>
                        <ProductForm
                            singleProduct={singleProductHaf0073}
                            productUnit={[{ id: 1, attributes: { name: 'Piece' } }]}
                            baseUnits={[{ id: 1, attributes: { name: 'Piece' } }]}
                            id="2189"
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByTestId('single-product-pack-size-section')).toBeInTheDocument();
        const sizeInput = screen.getByLabelText('Pack Size');
        expect(sizeInput).toHaveValue(null);
        expect(screen.queryByTestId('pack-size-preview-label')).not.toBeInTheDocument();

        fireEvent.change(sizeInput, { target: { value: '100' } });
        expect(sizeInput).toHaveValue(100);
        await waitFor(() => {
            expect(screen.getByTestId('pack-size-preview-label')).toHaveTextContent('১০০ গ্রাম');
        });
    });

    it('hydrates existing saved pack_size and hides Pack Size section for Variable Products', () => {
        const singleWithSavedPack = [
            {
                id: 2190,
                name: 'চিয়া সিড',
                code: 'HAF-0079',
                product_type: 1,
                product_category_id: { value: 1, label: 'Seeds' },
                brand_id: { value: 1, label: 'Hishna' },
                barcode_symbol: 1,
                product_unit: 1,
                sale_unit: { value: 1, label: 'Piece' },
                purchase_unit: { value: 1, label: 'Piece' },
                pack_size: 250,
                pack_size_unit: 'g',
                isEdit: true,
            },
        ];

        const { rerender } = render(
            <Provider store={createMockStore()}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={{}} onError={() => {}}>
                        <ProductForm
                            singleProduct={singleWithSavedPack}
                            productUnit={[{ id: 1, attributes: { name: 'Piece' } }]}
                            baseUnits={[{ id: 1, attributes: { name: 'Piece' } }]}
                            id="2190"
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByLabelText('Pack Size')).toHaveValue(250);
        expect(screen.getByTestId('pack-size-preview-label')).toHaveTextContent('২৫০ গ্রাম');

        const variableProduct = [
            {
                ...singleWithSavedPack[0],
                product_type: 2,
            },
        ];

        rerender(
            <Provider store={createMockStore()}>
                <MemoryRouter>
                    <IntlProvider locale="en" messages={{}} onError={() => {}}>
                        <ProductForm
                            singleProduct={variableProduct}
                            productUnit={[{ id: 1, attributes: { name: 'Piece' } }]}
                            baseUnits={[{ id: 1, attributes: { name: 'Piece' } }]}
                            id="2190"
                        />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.queryByTestId('single-product-pack-size-section')).not.toBeInTheDocument();
    });
});
