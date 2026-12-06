import React from 'react';
import { render, screen, fireEvent } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore } from 'redux';
import { IntlProvider } from 'react-intl';
import StoreForm from '../components/store/StoreForm';
import A4PrintLayout from '../shared/documents/A4PrintLayout';
import ThermalPrintLayout from '../shared/documents/ThermalPrintLayout';

const mockStore = createStore(() => ({
    currencies: [
        { id: 1, attributes: { name: 'Bangladeshi Taka', code: 'BDT', symbol: '৳' } },
    ],
    warehouses: [
        { id: 729, attributes: { store_id: 1062, name: 'warehouse', pos_enabled: true, status: true } },
    ],
    frontSetting: { value: {} },
}));

describe('Store Profile Management UI & Document Branding', () => {
    test('StoreForm renders all 6 Store Profile sections and populates edit data', () => {
        const editData = {
            id: 1062,
            name: 'Store 1062',
            display_name: 'Hishna Fashion',
            description: 'Main retail branch',
            phone: '01700001062',
            alt_phone: '01800001062',
            email: 'store1062@example.com',
            website: 'https://hishna.example.com',
            address_line: 'House 10',
            holding_number: '10/B',
            area: 'Banani',
            city: 'Dhaka',
            postal_code: '1213',
            country: 'Bangladesh',
            business_registration_number: 'REG-101',
            bin_vat_number: 'BIN-202',
            tin_number: 'TIN-303',
            currency_id: 1,
            invoice_header_text: 'Welcome to Hishna',
            invoice_footer_text: 'Thank you for shopping!',
            show_logo: true,
            show_address: true,
            show_contact: true,
            default_print_format: '80mm',
            logo_url: 'https://example.com/logo.png',
        };

        render(
            <IntlProvider locale="en" messages={{}} onError={() => {}}>
                <Provider store={mockStore}>
                    <StoreForm
                        show={true}
                        isEdit={true}
                        data={editData}
                        handleClose={jest.fn()}
                        title="Edit Store"
                    />
                </Provider>
            </IntlProvider>
        );

        expect(screen.getByTestId('store-modal-scroll-body')).toHaveClass('sm-store-modal-body');
        expect(screen.getByText('Save Changes')).toBeInTheDocument();
        expect(screen.getByText('Edit Store Profile')).toBeInTheDocument();

        expect(screen.getByText('Basic Information')).toBeInTheDocument();
        expect(screen.getByText('Logo Upload')).toBeInTheDocument();
        expect(screen.getByText('Contact Information')).toBeInTheDocument();
        expect(screen.getByText('Business Address')).toBeInTheDocument();
        expect(screen.getByText('Business & Tax Information')).toBeInTheDocument();
        expect(screen.getByText('Invoice & Receipt Settings')).toBeInTheDocument();

        expect(screen.getByDisplayValue('Store 1062')).toBeInTheDocument();
        expect(screen.getByDisplayValue('Hishna Fashion')).toBeInTheDocument();
        expect(screen.getByDisplayValue('store1062@example.com')).toBeInTheDocument();
        expect(screen.getByDisplayValue('BIN-202')).toBeInTheDocument();
        expect(screen.getByDisplayValue('Welcome to Hishna')).toBeInTheDocument();
        expect(screen.getByAltText('Store Logo Preview')).toHaveAttribute('src', 'https://example.com/logo.png');

        // Remove logo button removes preview
        fireEvent.click(screen.getByText('Remove Logo'));
        expect(screen.queryByAltText('Store Logo Preview')).not.toBeInTheDocument();
    });

    test('A4PrintLayout and ThermalPrintLayout respect store branding and show/hide flags', () => {
        const docData = {
            title: 'SALES INVOICE',
            reference: 'SA-1001',
            date: '2026-12-05',
            store: {
                name: 'Hishna Fashion',
                address: 'Banani, Dhaka',
                phone: '01700001062',
                email: 'store@hishna.test',
                header_text: 'Grand Opening',
                footer_text: 'Thank you!',
                show_logo: false,
                show_address: false,
                show_contact: true,
                logo: 'data:image/png;base64,AAA',
            },
            items: [{ name: 'Polo Shirt', quantity: 1, unit_price: 500, subtotal: 500 }],
            summary: { subtotal: 500, grandTotal: 500 },
        };

        const { rerender } = render(<A4PrintLayout documentData={docData} />);
        expect(screen.getByText('Hishna Fashion')).toBeInTheDocument();
        expect(screen.getByText('Grand Opening')).toBeInTheDocument();
        expect(screen.getByText('Thank you!')).toBeInTheDocument();
        expect(screen.queryByText('Banani, Dhaka')).not.toBeInTheDocument();
        expect(screen.queryByAltText('Hishna Fashion')).not.toBeInTheDocument();

        rerender(<ThermalPrintLayout documentData={docData} format="80mm" />);
        expect(screen.getByText('Hishna Fashion')).toBeInTheDocument();
        expect(screen.getByText('Tel: 01700001062')).toBeInTheDocument();
        expect(screen.queryByText('Banani, Dhaka')).not.toBeInTheDocument();
    });
});
