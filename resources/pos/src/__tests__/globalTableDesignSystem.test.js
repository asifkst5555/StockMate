import React from 'react';
import _ from 'lodash';
global._ = _;
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { MemoryRouter } from 'react-router-dom';
import ReactDataTable from '../shared/table/ReactDataTable';
import ActionButton from '../shared/action-buttons/ActionButton';

const buildStore = () =>
    createStore(() => ({
        dropDownToggle: false,
        resetOption: false,
        paymentMethods: [],
        brands: [],
        productCategories: [],
        base: [],
    }));

describe('Global Table, Search Toolbar & Row Action Design System', () => {
    test('ReactDataTable renders unified SearchInput, Filter text+icon button, Columns text+icon button, and Primary CTA', () => {
        const store = buildStore();
        const onChange = jest.fn();

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter>
                        <ReactDataTable
                            columns={[
                                { name: 'Reference', selector: (r) => r.ref },
                                { name: 'Action', button: true, cell: () => null },
                            ]}
                            items={[{ id: 1, ref: 'SA_001' }]}
                            onChange={onChange}
                            totalRows={1}
                            searchPlaceholder="Search sales by reference, customer..."
                            isShowFilterField={true}
                            isStatus={true}
                            buttonValue="Create Sale"
                            to="/user/sales/create"
                        />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        expect(screen.getByTestId('datatable-toolbar')).toHaveClass('sm-table-toolbar');
        expect(screen.getByRole('searchbox')).toHaveAttribute(
            'placeholder',
            'Search sales by reference, customer...'
        );

        const filterBtn = screen.getByRole('button', { name: 'Filter' });
        expect(filterBtn).toHaveTextContent('Filter');

        const columnsBtn = screen.getByRole('button', { name: 'Column Visibility' });
        expect(columnsBtn).toHaveTextContent('Columns');

        expect(screen.getByText('Create Sale').closest('a')).toHaveAttribute('href', '/user/sales/create');
        expect(document.querySelector('.data-table')).toHaveClass('sm-has-sticky-action');
    });

    test('ActionButton groups View, Edit, and Delete inside .sm-row-actions with permission gating', () => {
        const goToDetail = jest.fn();
        const goToEdit = jest.fn();
        const onDelete = jest.fn();

        render(
            <IntlProvider
                locale="en"
                messages={{
                    'globally.view.tooltip.label': 'View',
                    'globally.edit-btn': 'Edit',
                    'globally.delete.tooltip.label': 'Delete',
                }}
                onError={() => {}}
            >
                <ActionButton
                    item={{ id: 77, name: 'Test' }}
                    isViewIcon={true}
                    goToDetailScreen={goToDetail}
                    isEditMode={true}
                    goToEditProduct={goToEdit}
                    isDeleteMode={true}
                    onClickDeleteModel={onDelete}
                />
            </IntlProvider>
        );

        const group = screen.getByRole('group', { name: 'Row Actions' });
        expect(group).toHaveClass('sm-row-actions');

        fireEvent.click(screen.getByRole('button', { name: 'View' }));
        expect(goToDetail).toHaveBeenCalledWith(77);

        const editBtn = screen.getByRole('button', { name: 'Edit' });
        expect(editBtn).toHaveClass('sm-row-action-btn--edit');
        fireEvent.click(editBtn);
        expect(goToEdit).toHaveBeenCalledWith({ id: 77, name: 'Test' });

        const deleteBtn = screen.getByRole('button', { name: 'Delete' });
        expect(deleteBtn).toHaveClass('sm-row-action-btn--delete');
        fireEvent.click(deleteBtn);
        expect(onDelete).toHaveBeenCalledWith({ id: 77, name: 'Test' });
    });

    test('ReactDataTable hides SearchInput when isShowSearch=true while keeping Columns button', () => {
        const store = buildStore();

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter>
                        <ReactDataTable
                            columns={[
                                { name: 'Name', selector: (r) => r.name },
                                { name: 'Action', button: true, cell: () => null },
                            ]}
                            items={[]}
                            onChange={jest.fn()}
                            totalRows={0}
                            isShowSearch={true}
                        />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        expect(screen.queryByRole('searchbox')).not.toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Column Visibility' })).toHaveTextContent('Columns');
    });

    test('ReactDataTable applies sm-has-sticky-action for FormattedMessage and right+button Action columns', () => {
        const store = buildStore();
        const { FormattedMessage } = require('react-intl');

        const { container } = render(
            <IntlProvider locale="en" messages={{ 'react-data-table.action.column.label': 'Action' }} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter>
                        <ReactDataTable
                            columns={[
                                { name: 'Reference', selector: (r) => r.ref },
                                {
                                    name: <FormattedMessage id="react-data-table.action.column.label" />,
                                    right: true,
                                    ignoreRowClick: true,
                                    button: true,
                                    cell: () => <button type="button">Edit</button>,
                                },
                            ]}
                            items={[{ id: 1, ref: 'REF-1' }]}
                            onChange={jest.fn()}
                            totalRows={1}
                        />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        expect(container.querySelector('.data-table.sm-has-sticky-action')).toBeInTheDocument();
        expect(container.querySelector('.table-edge-fade')).toBeNull();
    });

    test('ReactDataTable does NOT apply sm-has-sticky-action when table has no Action column', () => {
        const store = buildStore();

        const { container } = render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={store}>
                    <MemoryRouter>
                        <ReactDataTable
                            columns={[
                                { name: 'Date', selector: (r) => r.date },
                                { name: 'Total Amount', selector: (r) => r.total, right: true },
                            ]}
                            items={[{ id: 1, date: '2026-12-05', total: '$10.00' }]}
                            onChange={jest.fn()}
                            totalRows={1}
                        />
                    </MemoryRouter>
                </Provider>
            </IntlProvider>
        );

        expect(container.querySelector('.data-table')).toBeInTheDocument();
        expect(container.querySelector('.data-table.sm-has-sticky-action')).toBeNull();
    });
});
