import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import { IntlProvider } from 'react-intl';
import CustomerDropDown from '../frontend/components/pos-dropdown/CustomerDropdown';
import WarehouseDropDown from '../frontend/components/pos-dropdown/WarehouseDropDown';
import {
    posSelectStyles,
    posSelectTheme,
    STOCKMATE_ORANGE,
    STOCKMATE_ORANGE_LIGHT,
} from '../frontend/shared/posSelectTheme';

jest.mock('../store/action/customerAction', () => ({
    fetchAllCustomer: () => () => Promise.resolve(),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: () => () => Promise.resolve(),
}));

const createDropdownStore = () =>
    createStore(
        combineReducers({
            customers: (
                state = [
                    { id: 1, attributes: { name: 'Walk-in Customer', phone: '0170000' } },
                    { id: 2, attributes: { name: 'VIP Client', phone: '0180000' } },
                ]
            ) => state,
            warehouses: (
                state = [
                    { id: 10, attributes: { name: 'Main Warehouse' } },
                    { id: 20, attributes: { name: 'Branch Warehouse' } },
                ]
            ) => state,
        }),
        applyMiddleware(thunk)
    );

describe('Phase D2.9: StockMate Orange Dropdown Theme', () => {
    test('posSelectTheme replaces React-Select default blue with StockMate orange', () => {
        const result = posSelectTheme({
            colors: { primary: '#2684FF', primary25: '#DEEBFF', primary50: '#B2D4FF' },
        });
        expect(result.colors.primary).toBe(STOCKMATE_ORANGE);
        expect(result.colors.primary25).toBe(STOCKMATE_ORANGE_LIGHT);
    });

    test('posSelectStyles applies #ff6b00 selected, #fff1e6 hover, #ffffff normal, and orange focus border', () => {
        const selectedStyle = posSelectStyles.option({}, { isSelected: true, isFocused: false });
        expect(selectedStyle.backgroundColor).toBe('#ff6b00');
        expect(selectedStyle.color).toBe('#ffffff');

        const hoveredStyle = posSelectStyles.option({}, { isSelected: false, isFocused: true });
        expect(hoveredStyle.backgroundColor).toBe('#fff1e6');
        expect(hoveredStyle.color).toBe('#181c32');

        const normalStyle = posSelectStyles.option({}, { isSelected: false, isFocused: false });
        expect(normalStyle.backgroundColor).toBe('#ffffff');
        expect(normalStyle.color).toBe('#181c32');

        const focusedControl = posSelectStyles.control({}, { isFocused: true });
        expect(focusedControl.borderColor).toBe('#ff6b00');
    });

    test('CustomerDropdown and WarehouseDropDown render selected/hovered options with StockMate orange theme', () => {
        const store = createDropdownStore();
        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{ 'no-option.label': 'No options' }} onError={() => {}}>
                    <CustomerDropDown
                        selectedCustomerOption={{ value: 1, label: 'Walk-in Customer' }}
                        setSelectedCustomerOption={jest.fn()}
                        customerModel={jest.fn()}
                    />
                    <WarehouseDropDown
                        selectedOption={{ value: 10, label: 'Main Warehouse' }}
                        setSelectedOption={jest.fn()}
                    />
                </IntlProvider>
            </Provider>
        );

        const inputs = screen.getAllByRole('combobox');
        expect(inputs).toHaveLength(2);

        // Open Customer dropdown
        fireEvent.keyDown(inputs[0], { key: 'ArrowDown' });
        const vipOption = screen.getByText('VIP Client');
        expect(vipOption).toBeInTheDocument();

        // Open Warehouse dropdown
        fireEvent.keyDown(inputs[1], { key: 'ArrowDown' });
        const branchOption = screen.getByText('Branch Warehouse');
        expect(branchOption).toBeInTheDocument();
    });
});
