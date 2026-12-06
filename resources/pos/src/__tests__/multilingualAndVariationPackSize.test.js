import React from 'react';
import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import enMessages from '../locales/en.json';
import bnMessages from '../locales/bn.json';
import ProductVariationsTab from '../components/product/ProductVariationsTab';
import { formatPackSizeLabel, formatProductVariationLabel } from '../components/product/productWarehouseStockHelpers';

const mockStore = {
    getState: () => ({}),
    subscribe: () => () => {},
    dispatch: jest.fn(),
};

describe('Multilingual UI + Variation Pack Size System', () => {
    it('formats Single and Variable product labels cleanly in English and Bangla without altering user names', () => {
        const single = { name: 'Pure Honey', pack_size: 500, pack_size_unit: 'g' };
        expect(formatProductVariationLabel('Pure Honey', single, 'en')).toBe('Pure Honey — 500 g');
        expect(formatProductVariationLabel('Pure Honey', single, 'bn')).toBe('Pure Honey — ৫০০ গ্রাম');

        const varWithIndependentPack = {
            variation_product: { variation_type_name: 'Family Pack' },
            pack_size: 500,
            pack_size_unit: 'g',
        };
        expect(formatProductVariationLabel('Pure Honey', varWithIndependentPack, 'en')).toBe('Pure Honey — Family Pack (500 g)');
        expect(formatProductVariationLabel('Pure Honey', varWithIndependentPack, 'bn')).toBe('Pure Honey — Family Pack (৫০০ গ্রাম)');

        // Does not duplicate measurement when variation name already contains it
        const varWithSamePack = {
            variation_product: { variation_type_name: '১০০ গ্রাম' },
            pack_size: 100,
            pack_size_unit: 'g',
        };
        expect(formatProductVariationLabel('গুঁড়ের চিনি', varWithSamePack, 'bn')).toBe('গুঁড়ের চিনি — ১০০ গ্রাম');
        expect(formatPackSizeLabel(1, 'box', 'bn')).toBe('১ বক্স');
    });

    it('renders ProductVariationsTab in Bangla and English while preserving user-defined variation names', () => {
        const variableMainProduct = {
            id: 77,
            attributes: {
                name: 'Pure Honey',
                product_type: 2,
                products: [
                    {
                        id: 301,
                        code: 'HAF-4001',
                        product_price: 450,
                        pack_size: 500,
                        pack_size_unit: 'g',
                        is_active: true,
                        variation_product: { variation_type_name: 'Family Pack' },
                    },
                ],
            },
        };

        const { rerender } = render(
            <Provider store={mockStore}>
                <IntlProvider locale="en" messages={enMessages}>
                    <ProductVariationsTab
                        mainProduct={variableMainProduct}
                        config={['manage_products']}
                        currencySymbol="৳"
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText(/Product Variations \(1\)/i)).toBeInTheDocument();
        expect(screen.getByText('Pack Size')).toBeInTheDocument();
        expect(screen.getByText(/Pure Honey — Family Pack/i)).toBeInTheDocument();

        rerender(
            <Provider store={mockStore}>
                <IntlProvider locale="bn" messages={bnMessages}>
                    <ProductVariationsTab
                        mainProduct={variableMainProduct}
                        config={['manage_products']}
                        currencySymbol="৳"
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText(/পণ্যের ভ্যারিয়েন্ট \(1\)/i)).toBeInTheDocument();
        expect(screen.getByText('প্যাকের পরিমাণ')).toBeInTheDocument();
        // User-defined product & variation name remain unchanged
        expect(screen.getByText(/Pure Honey — Family Pack/i)).toBeInTheDocument();
    });
});
