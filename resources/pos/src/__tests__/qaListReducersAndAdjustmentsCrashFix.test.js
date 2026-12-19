import React from 'react';
import { render, screen } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import { IntlProvider } from 'react-intl';

import adjustMentReducer from '../store/reducers/adjustMentReducer';
import transfersReducer from '../store/reducers/transfersReducer';
import salesReturnReducer from '../store/reducers/salesReturnReducer';
import purchaseReturnReducers from '../store/reducers/purchaseReturnReducers';
import quotationReducer from '../store/reducers/quotationReducer';

import Adjustments from '../components/adjustments/Adjustments';
import Quotations from '../components/quotations/Quotations';
import {
    adjustMentActionType,
    transferActionType,
    saleReturnActionType,
    purchaseReturnActionType,
    quotationActionType,
} from '../constants';

jest.mock('../shared/components/loaders/TopProgressBar', () => () => (
    <div data-testid="top-progress-bar" />
));

jest.mock('../components/MasterLayout', () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));

jest.mock('../shared/tab-title/TabTitle', () => () => null);

jest.mock('../shared/table/ReactDataTable', () => ({ items = [], warehouseOptions = [] }) => (
    <div
        data-testid="react-data-table"
        data-items-count={String(items.length)}
        data-warehouses-count={String(warehouseOptions.length)}
    />
));

jest.mock('../shared/documents/DocumentActionMenu', () => () => (
    <div data-testid="document-action-menu" />
));

jest.mock('../store/action/adjustMentAction', () => ({
    fetchAdjustments: () => ({ type: 'MOCK_FETCH_ADJUSTMENTS' }),
}));

jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: () => ({ type: 'MOCK_FETCH_WAREHOUSES' }),
}));

jest.mock('../store/action/quotationAction', () => ({
    fetchQuotations: () => ({ type: 'MOCK_FETCH_QUOTATIONS' }),
}));

jest.mock('../store/action/quotationPdfAction', () => ({
    quotationPdfAction: () => ({ type: 'MOCK_QUOTATION_PDF' }),
}));

describe('Collection reducers & list crash prevention', () => {
    const messages = {
        'adjustments.title': 'Adjustments',
        'adjustments.create.title': 'Create Adjustment',
        'unit.filter.all.label': 'All',
        'globally.detail.reference': 'Reference',
        'warehouse.title': 'Warehouse',
        'globally.detail.total-products': 'Total Products',
        'globally.react-table.column.created-date.label': 'Created On',
        'react-data-table.action.column.label': 'Action',
        'customer.title': 'Customer',
        'globally.detail.status': 'Status',
        'globally.detail.grand.total': 'Grand Total',
        'dashboard.recentSales.paid.label': 'Paid',
        'quotations.title': 'Quotations',
        'create-quotation.title': 'Create Quotation',
    };

    test('collection reducers initialize to [] and handle non-array state on EDIT/DELETE safely', () => {
        expect(adjustMentReducer(undefined, { type: 'INIT' })).toEqual([]);
        expect(transfersReducer(undefined, { type: 'INIT' })).toEqual([]);
        expect(salesReturnReducer(undefined, { type: 'INIT' })).toEqual([]);
        expect(purchaseReturnReducers(undefined, { type: 'INIT' })).toEqual([]);
        expect(quotationReducer(undefined, { type: 'INIT' })).toEqual([]);

        expect(
            adjustMentReducer({ id: 9 }, { type: adjustMentActionType.DELETE_ADJUSTMENT, payload: 9 })
        ).toEqual([]);
        expect(
            transfersReducer({ id: 4 }, { type: transferActionType.DELETE_TRANSFER, payload: 4 })
        ).toEqual([]);
        expect(
            salesReturnReducer({ id: 5 }, { type: saleReturnActionType.DELETE_SALE_RETURN, payload: 5 })
        ).toEqual([]);
        expect(
            purchaseReturnReducers({ id: 6 }, { type: purchaseReturnActionType.DELETE_PURCHASE_RETURN, payload: 6 })
        ).toEqual([]);
        expect(
            quotationReducer({ id: 7 }, { type: quotationActionType.DELETE_QUOTATION, payload: 7 })
        ).toEqual([]);
        expect(
            quotationReducer({ id: 7 }, { type: quotationActionType.EDIT_QUOTATION, payload: { id: 7, attributes: {} } })
        ).toEqual({ id: 7, attributes: {} });
    });

    test('Adjustments renders DataTable cleanly even when reducer returns an object or warehouses are empty', () => {
        const store = createStore(() => ({
            adjustments: {},
            totalRecord: 0,
            isLoading: false,
            warehouses: [],
            frontSetting: { value: { currency_symbol: '$' } },
            allConfigData: { permissions: ['create_adjustments', 'edit_adjustments', 'delete_adjustments'] },
            isCallSaleApi: false,
            isCallFetchDataApi: false,
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MemoryRouter>
                        <Adjustments />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        const table = screen.getByTestId('react-data-table');
        expect(table).toBeInTheDocument();
        expect(table).toHaveAttribute('data-items-count', '0');
    });

    test('Quotations renders row with paid_amount without throwing ReferenceError', () => {
        const store = createStore(() => ({
            quotations: [
                {
                    id: 1,
                    attributes: {
                        date: '2026-12-19',
                        created_at: '2026-12-19T10:00:00Z',
                        is_sale_created: false,
                        reference_code: 'QT_1111',
                        customer_name: 'Walk-in',
                        warehouse_name: 'Main WH',
                        status: 1,
                        grand_total: 120.5,
                        paid_amount: 50.0,
                    },
                },
            ],
            totalRecord: 1,
            isLoading: false,
            frontSetting: { value: { currency_symbol: '$' } },
            allConfigData: { permissions: ['create_quotations'] },
            isCallFetchDataApi: false,
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages}>
                    <MemoryRouter>
                        <Quotations />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        const table = screen.getByTestId('react-data-table');
        expect(table).toBeInTheDocument();
        expect(table).toHaveAttribute('data-items-count', '1');
    });
});
