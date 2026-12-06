import React from 'react';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { IntlProvider } from 'react-intl';
import { Provider } from 'react-redux';
import ImagePicker from '../shared/image-picker/ImagePicker';
import Settings from '../components/settings/Settings';
import SystemSettings from '../components/admin/AdminSettings/SystemSettings';
import * as settingAction from '../store/action/settingAction';
import * as adminSettingsAction from '../store/action/admin/adminSettingsAction';

jest.mock('../components/MasterLayout', () => ({ children }) => <div data-testid="master-layout">{children}</div>);
jest.mock('../components/header/HeaderTitle', () => ({ title }) => <h1>{title}</h1>);
jest.mock('../shared/components/loaders/TopProgressBar', () => () => null);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../components/settings/SettingsDashboardCards', () => () => null);
jest.mock('../frontend/components/cart-product/EditHoldConfirmationModal', () => () => null);

jest.mock('../store/action/settingAction', () => ({
    fetchSetting: jest.fn(() => ({ type: 'FETCH_SETTING' })),
    fetchState: jest.fn(() => ({ type: 'FETCH_STATE' })),
    editSetting: jest.fn(() => ({ type: 'EDIT_SETTING' })),
    fetchCacheClear: jest.fn(() => ({ type: 'FETCH_CACHE_CLEAR' })),
}));
jest.mock('../store/action/admin/adminSettingsAction', () => ({
    fetchAdminSettings: jest.fn(() => ({ type: 'FETCH_ADMIN_SETTINGS' })),
    updateAdminSettings: jest.fn(() => ({ type: 'UPDATE_ADMIN_SETTINGS' })),
}));
jest.mock('../store/action/currencyAction', () => ({
    fetchCurrencies: jest.fn(() => ({ type: 'FETCH_CURRENCIES' })),
}));
jest.mock('../store/action/customerAction', () => ({
    fetchAllCustomer: jest.fn(() => ({ type: 'FETCH_CUSTOMERS' })),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: jest.fn(() => ({ type: 'FETCH_WAREHOUSES' })),
}));

const messages = {
    'settings.title': 'Settings',
    'globally.input.change-logo.tooltip': 'Change Logo',
    'settings.system-settings.select.default-currency.label': 'Default Currency',
    'settings.system-settings.select.default-currency.placeholder.label': 'Select Default Currency',
    'settings.system-settings.select.default-currency.validate.label': 'Select Default Currency',
    'globally.input.email.label': 'Email',
    'globally.input.email.placeholder.label': 'Enter Email',
    'globally.input.email.validate.label': 'Enter Email',
    'settings.system-settings.input.company-phone.label': 'Company Phone',
    'settings.system-settings.input.company-phone.placeholder.label': 'Enter Company Phone',
    'settings.system-settings.input.company-phone.validate.label': 'Enter Company Phone',
    'dashboard.recentSales.customer.label': 'Default Customer',
    'sale.select.customer.validate.label': 'Select Customer',
    'warehouse.title': 'Default Warehouse',
    'product.input.warehouse.validate.label': 'Select Warehouse',
    'globally.input.address.label': 'Address',
    'globally.input.address.placeholder.label': 'Enter Address',
    'globally.input.address.validate.label': 'Enter Address',
    'settings.system-settings.select.address.valid.validate.label': 'Address too long',
    'globally.input.city.label': 'City',
    'globally.input.city.placeholder.label': 'Enter City',
    'globally.input.city.validate.label': 'Enter City',
    'globally.input.country.label': 'Country',
    'globally.input.country.placeholder.label': 'Select Country',
    'settings.system-settings.select.country.validate.label': 'Select Country',
    'globally.input.state.label': 'State',
    'globally.input.state.placeholder.label': 'Select State',
    'settings.system-settings.select.state.validate.label': 'Select State',
    'settings.system-settings.input.postal-code.label': 'Postal Code',
    'settings.system-settings.input.postal-code.placeholder.label': 'Enter Postal Code',
    'settings.system-settings.select.default-date-format.label': 'Date Format',
    'settings.system-settings.select.default-date-format.placeholder.label': 'Select Date Format',
    'settings.system-settings.select.default-currency-position.label': 'Currency Position',
    'settings.system-settings.input.default-currency-position.label': 'Currency Icon Right Side',
    'globally.save-btn': 'Save',
    'globally.clear.cache.title': 'Clear Cache',
    'globally.clear.cache.warning.message': 'Clear Cache?',
};

beforeEach(() => {
    jest.clearAllMocks();

    global.URL.createObjectURL = jest.fn(() => 'blob:http://localhost/mock-preview');
    global.URL.revokeObjectURL = jest.fn();

    global.Image = class MockImage {
        constructor() {
            this.naturalWidth = 400;
            this.naturalHeight = 400;
            this._src = '';
        }
        set src(val) {
            this._src = val;
            setTimeout(() => {
                if (this._src && this.onload) this.onload();
            }, 0);
        }
        get src() {
            return this._src;
        }
    };

    HTMLCanvasElement.prototype.getContext = jest.fn(() => ({
        clearRect: jest.fn(),
        save: jest.fn(),
        translate: jest.fn(),
        rotate: jest.fn(),
        scale: jest.fn(),
        drawImage: jest.fn(),
        restore: jest.fn(),
    }));
    HTMLCanvasElement.prototype.toBlob = jest.fn((cb, mime) => {
        cb(new Blob(['mock-logo-bytes'], { type: mime || 'image/png' }));
    });
});

const createMockStore = () => ({
    getState: () => ({
        customers: [{ id: 1, attributes: { name: 'Walk-in Customer' } }],
        warehouses: [{ id: 10, attributes: { name: 'Main Warehouse' } }],
        currencies: [{ id: 1, attributes: { name: 'USD', symbol: '$' } }],
        countryState: { value: ['Dhaka'] },
        dateFormat: 'Y-m-d',
        defaultCountry: 'BD',
        settings: {
            attributes: {
                currency: 1,
                currency_symbol: '$',
                store_email: 'store@example.com',
                store_logo: 'https://pos.ddgbd.com/uploads/settings/old-logo.png',
                store_phone: '01700000000',
                default_language: '1',
                default_customer: 1,
                customer_name: 'Walk-in Customer',
                default_warehouse: 10,
                warehouse_name: 'Main Warehouse',
                store_address: '123 Main Street',
                city: 'Dhaka',
                country: 'Bangladesh',
                countries: [{ id: 18, name: 'Bangladesh' }],
                state: 'Dhaka',
                store_postcode: '1200',
                date_format: 'Y-m-d',
                is_currency_right: 'false',
            },
        },
    }),
    dispatch: jest.fn(),
    subscribe: () => () => {},
});

describe('Store Settings Logo Upload Regression', () => {
    it('ImagePicker supplies a callable preventDefault on handleImageChange without throwing TypeError', async () => {
        const handleImageChange = jest.fn((e) => {
            e.preventDefault();
        });

        const { container } = render(
            <IntlProvider locale="en" messages={messages} onError={() => {}}>
                <ImagePicker
                    imageTitle="Change Logo"
                    outputProfile="original"
                    imagePreviewUrl="https://pos.ddgbd.com/uploads/settings/old-logo.png"
                    handleImageChange={handleImageChange}
                />
            </IntlProvider>
        );

        const input = container.querySelector('input[type="file"]');
        const pngFile = new File(['png-data'], 'store-logo.png', { type: 'image/png' });

        await act(async () => {
            fireEvent.change(input, { target: { files: [pngFile] } });
        });

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Confirm Crop/i })).toBeInTheDocument();
        });

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: /Confirm Crop/i }));
        });

        await waitFor(() => {
            expect(handleImageChange).toHaveBeenCalledTimes(1);
        });

        const eventArg = handleImageChange.mock.calls[0][0];
        expect(typeof eventArg.preventDefault).toBe('function');
        expect(eventArg.target.files[0]).toBeInstanceOf(File);
    });

    it.each([
        ['logo.png', 'image/png', 'click'],
        ['logo.jpg', 'image/jpeg', 'click'],
        ['logo.jpeg', 'image/jpeg', 'drop'],
        ['logo.webp', 'image/webp', 'drop'],
    ])(
        'uploads %s (%s) via %s in Store Settings and appends store_logo to FormData without e.preventDefault error',
        async (fileName, mimeType, method) => {
            const store = createMockStore();
            const { container } = render(
                <Provider store={store}>
                    <IntlProvider locale="en" messages={messages} onError={() => {}}>
                        <Settings />
                    </IntlProvider>
                </Provider>
            );

            const file = new File(['image-bytes'], fileName, { type: mimeType });

            if (method === 'click') {
                const input = container.querySelector('input[type="file"]');
                await act(async () => {
                    fireEvent.change(input, { target: { files: [file] } });
                });
            } else {
                const dropzone = container.querySelector('[role="button"]');
                await act(async () => {
                    fireEvent.drop(dropzone, { dataTransfer: { files: [file] } });
                });
            }

            await waitFor(() => {
                expect(screen.getByRole('button', { name: /Confirm Crop/i })).toBeInTheDocument();
            });

            await act(async () => {
                fireEvent.click(screen.getByRole('button', { name: /Confirm Crop/i }));
            });

            const saveButton = await screen.findByRole('button', { name: 'Save' });
            await waitFor(() => {
                expect(saveButton).not.toBeDisabled();
            });

            await act(async () => {
                fireEvent.click(saveButton);
            });

            await waitFor(() => {
                expect(settingAction.editSetting).toHaveBeenCalledTimes(1);
            });

            const submittedFormData = settingAction.editSetting.mock.calls[0][0];
            expect(submittedFormData).toBeInstanceOf(FormData);
            const uploadedLogo = submittedFormData.get('store_logo');
            expect(uploadedLogo).toBeInstanceOf(File);
            expect(submittedFormData.get('store_email')).toBe('store@example.com');
            expect(submittedFormData.get('store_phone')).toBe('01700000000');
            expect(submittedFormData.get('store_address')).toBe('123 Main Street');
            expect(submittedFormData.get('city')).toBe('Dhaka');
        }
    );

    it('uploads logo in SystemSettings without e.preventDefault is not a function error', async () => {
        const store = {
            getState: () => ({
                currencies: [{ id: 1, attributes: { name: 'USD', symbol: '$' } }],
                adminSetting: {
                    attributes: {
                        app_logo: 'https://pos.ddgbd.com/images/logo.png',
                        app_favicon: 'https://pos.ddgbd.com/images/favicon.ico',
                        app_name: 'StockMate',
                        footer: 'StockMate',
                        show_version_on_footer: '1',
                        show_app_name_in_sidebar: '1',
                        default_currency: 1,
                        send_registration_mail: '1',
                        email_verification: '1',
                        show_landing_page: '1',
                        default_country_code: 'bd',
                    },
                },
            }),
            dispatch: jest.fn(),
            subscribe: () => () => {},
        };

        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <SystemSettings />
                </IntlProvider>
            </Provider>
        );

        const inputs = container.querySelectorAll('input[type="file"]');
        expect(inputs.length).toBeGreaterThanOrEqual(1);

        const webpFile = new File(['webp-bytes'], 'system-logo.webp', { type: 'image/webp' });
        await act(async () => {
            fireEvent.change(inputs[0], { target: { files: [webpFile] } });
        });

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Confirm Crop/i })).toBeInTheDocument();
        });

        await act(async () => {
            fireEvent.click(screen.getByRole('button', { name: /Confirm Crop/i }));
        });

        await waitFor(() => {
            expect(screen.queryByText(/e\.preventDefault is not a function/i)).not.toBeInTheDocument();
        });

        const saveButton = await screen.findByRole('button', { name: 'Save' });
        await act(async () => {
            fireEvent.click(saveButton);
        });

        await waitFor(() => {
            expect(adminSettingsAction.updateAdminSettings).toHaveBeenCalledTimes(1);
        });

        const submittedFormData = adminSettingsAction.updateAdminSettings.mock.calls[0][0];
        expect(submittedFormData).toBeInstanceOf(FormData);
        expect(submittedFormData.get('app_logo')).toBeInstanceOf(File);
    });
});
