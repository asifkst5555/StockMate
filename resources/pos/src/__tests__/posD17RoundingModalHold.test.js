import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, combineReducers } from 'redux';
import { IntlProvider } from 'react-intl';
import ProductDetailsModel from '../frontend/shared/ProductDetailsModel';
import { calculateProductCost } from '../frontend/shared/SharedMethod';

jest.mock('../store/action/productUnitAction', () => ({
    productUnitDropdown: () => ({ type: 'NOOP_UNIT' }),
}));

const messages = {
    'tax-type.filter.exclusive.label': 'Exclusive',
    'tax-type.filter.inclusive.label': 'Inclusive',
    'discount-type.filter.percentage.label': 'Percentage',
    'discount-type.filter.fixed.label': 'Fixed',
    'product.input.product-price.label': 'Product Price',
    'purchase.product-modal.select.tax-type.label': 'Tax Type',
    'pos-sale.select.tax-type.placeholder': 'Select Tax Type',
    'globally.detail.tax': 'Tax',
    'purchase.product-modal.select.discount-type.label': 'Discount Type',
    'pos-sale.select.discount-type.placeholder': 'Select Discount Type',
    'globally.detail.discount': 'Discount',
    'product.input.sale-unit.label': 'Sale Unit',
    'pos-sale.select.sale-unit-type.placeholder': 'Select Sale Unit',
    'no-option.label': 'No options',
    'globally.save-btn': 'Save',
    'globally.cancel-btn': 'Cancel',
    'globally.select.placeholder': 'Select',
};

const createModalStore = () =>
    createStore(
        combineReducers({
            productUnits: (state = [{ id: 1, attributes: { name: 'Piece' } }]) => state,
            frontSetting: (state = { value: { currency_symbol: '$' } }) => state,
        })
    );

describe('D17 POS Rounding, ProductDetailsModel Null-Tax, and Hold Restore Parity', () => {
    test('multiplying unrounded unit cost by quantity before rounding avoids 1-cent drift ($25.50 * 1.05 * 2 = 53.55)', () => {
        const lowStockExcl = {
            net_unit_cost: 25.5,
            discount_type: 1,
            discount_value: 0,
            tax_type: 1,
            tax_value: 5,
            quantity: 2,
        };
        const unitCost = calculateProductCost(lowStockExcl);
        expect(unitCost).toBeCloseTo(26.775, 6);

        const lineSubtotal = Number((unitCost * lowStockExcl.quantity).toFixed(2));
        expect(lineSubtotal).toBe(53.55);

        const decimalNullTax = {
            net_unit_cost: 12.34,
            discount_type: 1,
            discount_value: 0,
            tax_type: null,
            tax_value: 0,
            quantity: 3,
        };
        expect(Number((calculateProductCost(decimalNullTax) * decimalNullTax.quantity).toFixed(2))).toBe(37.02);
    });

    test('ProductDetailsModel preserves tax_type = null on open and save instead of defaulting to Inclusive (2)', () => {
        const onProductUpdateInCart = jest.fn();
        const openProductDetailModal = jest.fn();
        const updateCost = jest.fn();

        const cartProduct = {
            id: 1,
            name: 'D17 Null Tax Widget',
            product_price: 100,
            net_unit_cost: 100,
            tax_type: null,
            tax_value: 10,
            discount_type: 1,
            discount_value: 0,
            product_unit: 1,
            sale_unit: 1,
            quantity: 1,
        };

        render(
            <Provider store={createModalStore()}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <ProductDetailsModel
                        openProductDetailModal={openProductDetailModal}
                        isOpenCartItemUpdateModel={true}
                        cartProduct={cartProduct}
                        onProductUpdateInCart={onProductUpdateInCart}
                        productModelId={1}
                        updateCost={updateCost}
                        frontSetting={{ value: { currency_symbol: '$' } }}
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.queryByText('Inclusive')).not.toBeInTheDocument();
        expect(screen.queryByText('Exclusive')).not.toBeInTheDocument();

        fireEvent.click(screen.getByText('Save'));

        expect(onProductUpdateInCart).toHaveBeenCalledTimes(1);
        const saved = onProductUpdateInCart.mock.calls[0][0];
        expect(saved.tax_type).toBeNull();
    });

    test('ProductDetailsModel preserves tax_type = 1 (Exclusive) and 2 (Inclusive) on open and save', () => {
        const onProductUpdateInCart = jest.fn();
        const baseProduct = {
            id: 2,
            name: 'Taxed Widget',
            product_price: 100,
            net_unit_cost: 100,
            tax_value: 10,
            discount_type: 1,
            discount_value: 0,
            product_unit: 1,
            sale_unit: 1,
            quantity: 1,
        };

        const { unmount } = render(
            <Provider store={createModalStore()}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <ProductDetailsModel
                        openProductDetailModal={jest.fn()}
                        isOpenCartItemUpdateModel={true}
                        cartProduct={{ ...baseProduct, tax_type: 1 }}
                        onProductUpdateInCart={onProductUpdateInCart}
                        productModelId={2}
                        updateCost={jest.fn()}
                        frontSetting={{ value: { currency_symbol: '$' } }}
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText('Exclusive')).toBeInTheDocument();
        fireEvent.click(screen.getByText('Save'));
        expect(onProductUpdateInCart.mock.calls[0][0].tax_type).toBe(1);
        unmount();

        const onSaveIncl = jest.fn();
        render(
            <Provider store={createModalStore()}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <ProductDetailsModel
                        openProductDetailModal={jest.fn()}
                        isOpenCartItemUpdateModel={true}
                        cartProduct={{ ...baseProduct, tax_type: 2 }}
                        onProductUpdateInCart={onSaveIncl}
                        productModelId={2}
                        updateCost={jest.fn()}
                        frontSetting={{ value: { currency_symbol: '$' } }}
                    />
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText('Inclusive')).toBeInTheDocument();
        fireEvent.click(screen.getByText('Save'));
        expect(onSaveIncl.mock.calls[0][0].tax_type).toBe(2);
    });
});
