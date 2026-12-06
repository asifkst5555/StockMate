import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import TableColumnVisibility, { useColumnVisibility } from '../shared/table/TableColumnVisibility';

const sampleColumns = [
    { name: 'Product Category', sortField: 'name' },
    { name: 'Product Count', sortField: 'products_count' },
    { name: 'Action', button: true, cell: () => null },
];

const Harness = () => {
    const {
        visibleKeys,
        visibleColumns,
        toggleColumn,
        showAllColumns,
        resetToDefaults,
        isColumnProtected,
    } = useColumnVisibility('test_categories', sampleColumns);

    return (
        <div>
            <div data-testid="visible-col-names">{visibleColumns.map((c) => c.name).join(',')}</div>
            <TableColumnVisibility
                columns={sampleColumns}
                visibleKeys={visibleKeys}
                toggleColumn={toggleColumn}
                showAllColumns={showAllColumns}
                resetToDefaults={resetToDefaults}
                isColumnProtected={isColumnProtected}
            />
        </div>
    );
};

describe('Professional Column Visibility Popover', () => {
    beforeEach(() => {
        localStorage.clear();
    });

    test('renders header, dynamic count badge, bulk actions, required lock tooltip, and concise footer', () => {
        render(
            <IntlProvider
                locale="en"
                messages={{
                    'table.column-visibility.title': 'Column Visibility',
                    'table.column-visibility.desc': 'Choose which columns appear in your table.',
                    'table.column-visibility.show-all': 'Show All',
                    'table.column-visibility.reset': 'Reset to Default',
                }}
                onError={() => {}}
            >
                <Harness />
            </IntlProvider>
        );

        fireEvent.click(screen.getByRole('button', { name: 'Column Visibility' }));

        // Header & dedicated inner padded container
        expect(screen.getByTestId('colvis-inner')).toHaveClass('sm-colvis-inner');
        expect(screen.getByText('Column Visibility')).toBeInTheDocument();
        expect(screen.getByText('Choose which columns appear in your table.')).toBeInTheDocument();
        expect(screen.getByTestId('colvis-count-badge')).toHaveTextContent('3 of 3 visible');

        // Footer
        expect(screen.getByTestId('colvis-footer')).toHaveTextContent('Showing 3 of 3 columns');

        // Mandatory Action column disabled with required tooltip
        const actionCheckbox = screen.getByLabelText('Action');
        expect(actionCheckbox).toBeDisabled();
        expect(actionCheckbox).toBeChecked();
        expect(screen.getByTitle('This column is required')).toBeInTheDocument();

        // Toggle Product Count off -> count updates dynamically
        const countCheckbox = screen.getByLabelText('Product Count');
        expect(countCheckbox).toBeEnabled();
        fireEvent.click(countCheckbox);

        expect(countCheckbox).not.toBeChecked();
        expect(screen.getByTestId('colvis-count-badge')).toHaveTextContent('2 of 3 visible');
        expect(screen.getByTestId('colvis-footer')).toHaveTextContent('Showing 2 of 3 columns');
        expect(screen.getByTestId('visible-col-names')).toHaveTextContent('Product Category,Action');

        // Show All restores 3 of 3
        fireEvent.click(screen.getByRole('button', { name: /Show All/i }));
        expect(screen.getByTestId('colvis-count-badge')).toHaveTextContent('3 of 3 visible');
        expect(countCheckbox).toBeChecked();

        // Toggle off again, then Reset to Default restores 3 of 3
        fireEvent.click(countCheckbox);
        expect(screen.getByTestId('colvis-count-badge')).toHaveTextContent('2 of 3 visible');
        fireEvent.click(screen.getByRole('button', { name: /Reset to Default/i }));
        expect(screen.getByTestId('colvis-count-badge')).toHaveTextContent('3 of 3 visible');
    });
});
