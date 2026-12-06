import React from 'react';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import { IntlProvider } from 'react-intl';
import PosSetting from '../components/settings/PosSetting';
import posSettingReducer from '../store/reducers/posSettingReducer';
import apiConfig from '../config/apiConfig';

jest.mock('../components/MasterLayout', () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock('../components/header/HeaderTitle', () => ({ title }) => <h1>{title}</h1>);
jest.mock('../shared/tab-title/TabTitle', () => () => null);
jest.mock('../config/apiConfig', () => ({
    get: jest.fn(),
    post: jest.fn(),
}));

const messages = {
    'pos.settings.title': 'POS Settings',
    'enable.pos.sound.title': 'Enable POS Click Audio',
    'pos.sound.title': 'POS Click Sound',
    'upload.audio.title': 'Upload Audio',
    'preview.title': 'Preview',
    'show.out.of.stock.product.in.pos': 'Show Out of Stock Product in POS',
    'globally.save-btn': 'Save Settings',
    'pos.audio.length.tooltip.title': 'Audio must be under 3 seconds',
    'pos.audio.required': 'Click audio is required',
};

const createTestStore = () =>
    createStore(
        combineReducers({
            posSettings: posSettingReducer,
            isLoading: (state = false) => state,
            toasts: (state = []) => state,
        }),
        applyMiddleware(thunk)
    );

const renderPosSetting = (store = createTestStore()) =>
    render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={messages}>
                <PosSetting />
            </IntlProvider>
        </Provider>
    );

const buildApiSettingsPayload = (overrides = {}) => ({
    data: {
        data: {
            type: 'settings',
            attributes: {
                enable_pos_click_audio: 'false',
                click_audio: '',
                show_pos_stock_product: 'false',
                pos_grid_columns: '6',
                pos_show_product_image: 'true',
                pos_show_product_name: 'true',
                pos_show_product_price: 'true',
                pos_show_stock_badge: 'true',
                pos_show_sku: 'false',
                pos_show_brand: 'true',
                pos_show_category_filter: 'true',
                pos_show_brand_filter: 'true',
                warehouses: [
                    { id: 1, name: 'Main Warehouse', is_default: true, pos_enabled: true },
                    { id: 2, name: 'Backup Warehouse', is_default: false, pos_enabled: false },
                ],
                ...overrides,
            },
        },
    },
});

describe('Phase C: Admin POS Settings UI', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue(buildApiSettingsPayload());
        apiConfig.post.mockResolvedValue({
            data: { success: true, message: 'POS settings updated successfully.' },
        });
    });

    test('loads warehouses, renders enabled/disabled/default states, and shows warnings when default or all warehouses disabled', async () => {
        renderPosSetting();

        expect(await screen.findByText('Main Warehouse')).toBeInTheDocument();
        expect(screen.getByText('Backup Warehouse')).toBeInTheDocument();

        const mainToggle = screen.getByLabelText('Enable Main Warehouse for POS');
        const backupToggle = screen.getByLabelText('Enable Backup Warehouse for POS');
        expect(mainToggle).toBeChecked();
        expect(backupToggle).not.toBeChecked();

        const mainCard = screen.getByTestId('warehouse-item-1');
        expect(within(mainCard).getByText('Default')).toBeInTheDocument();
        expect(within(mainCard).getByText('Enabled')).toBeInTheDocument();

        const backupCard = screen.getByTestId('warehouse-item-2');
        expect(within(backupCard).getByText('Disabled')).toBeInTheDocument();

        // Disable default warehouse -> both default warning and all-disabled warning appear
        fireEvent.click(mainToggle);
        expect(mainToggle).not.toBeChecked();
        expect(screen.getByText(/Default warehouse disabled:/i)).toBeInTheDocument();
        expect(screen.getByText(/All warehouses are disabled for POS\./i)).toBeInTheDocument();
    });

    test('grid columns default to 6, allow selecting 2-6 exclusively, and restore saved value', async () => {
        apiConfig.get.mockResolvedValueOnce(
            buildApiSettingsPayload({ pos_grid_columns: '4' })
        );

        renderPosSetting();

        await screen.findByText('Main Warehouse');

        const radio4 = screen.getByRole('radio', { name: /4\s*4 Columns/i });
        const radio6 = screen.getByRole('radio', { name: /6\s*6 Columns/i });
        expect(radio4).toHaveAttribute('aria-checked', 'true');
        expect(radio6).toHaveAttribute('aria-checked', 'false');
        expect(screen.getByText('Selected: 4 Columns')).toBeInTheDocument();

        // Select 3 Columns
        const radio3 = screen.getByRole('radio', { name: /3\s*3 Columns/i });
        fireEvent.click(radio3);
        expect(radio3).toHaveAttribute('aria-checked', 'true');
        expect(radio4).toHaveAttribute('aria-checked', 'false');
        expect(screen.getByText('Selected: 3 Columns')).toBeInTheDocument();
    });

    test('all 8 display toggles load defaults, submit exact backend keys, and preserve legacy POS fields', async () => {
        renderPosSetting();
        await screen.findByText('Main Warehouse');

        expect(screen.getByLabelText('Product Image')).toBeChecked();
        expect(screen.getByLabelText('Product Name')).toBeChecked();
        expect(screen.getByLabelText('Product Price')).toBeChecked();
        expect(screen.getByLabelText('Stock Badge')).toBeChecked();
        expect(screen.getByLabelText('SKU / Barcode')).not.toBeChecked();
        expect(screen.getByLabelText('Brand Name')).toBeChecked();
        expect(screen.getByLabelText('Category Filter')).toBeChecked();
        expect(screen.getByLabelText('Brand Filter')).toBeChecked();

        // Toggle SKU ON, Stock Badge OFF, and legacy Show Out of Stock ON
        fireEvent.click(screen.getByLabelText('SKU / Barcode'));
        fireEvent.click(screen.getByLabelText('Stock Badge'));
        const outOfStockSwitch = screen.getByRole('checkbox', {
            name: /Show Out of Stock Product in POS/i,
        });
        fireEvent.click(outOfStockSwitch);

        // Toggle Backup Warehouse ON
        fireEvent.click(screen.getByLabelText('Enable Backup Warehouse for POS'));

        const saveBtn = screen.getByRole('button', { name: /Save Settings/i });
        expect(saveBtn).toBeEnabled();
        fireEvent.click(saveBtn);

        await waitFor(() => expect(apiConfig.post).toHaveBeenCalledTimes(1));

        const [url, formData] = apiConfig.post.mock.calls[0];
        expect(url).toBe('pos-settings/update');
        expect(formData.get('pos_grid_columns')).toBe('6');
        expect(formData.get('pos_show_sku')).toBe('true');
        expect(formData.get('pos_show_stock_badge')).toBe('false');
        expect(formData.get('pos_show_product_image')).toBe('true');
        expect(formData.get('show_pos_stock_product')).toBe('true');
        expect(formData.get('pos_warehouses[0][id]')).toBe('1');
        expect(formData.get('pos_warehouses[0][pos_enabled]')).toBe('1');
        expect(formData.get('pos_warehouses[1][id]')).toBe('2');
        expect(formData.get('pos_warehouses[1][pos_enabled]')).toBe('1');
    });

    test('failed API save shows error and preserves unsaved draft', async () => {
        apiConfig.post.mockRejectedValueOnce({
            response: { data: { message: 'Validation failed on warehouse.' } },
        });

        renderPosSetting();
        await screen.findByText('Main Warehouse');

        const skuToggle = screen.getByLabelText('SKU / Barcode');
        fireEvent.click(skuToggle);
        expect(skuToggle).toBeChecked();

        fireEvent.click(screen.getByRole('button', { name: /Save Settings/i }));

        expect(
            await screen.findByText('Validation failed on warehouse.')
        ).toBeInTheDocument();
        // Draft must be preserved!
        expect(skuToggle).toBeChecked();
        expect(screen.getByRole('button', { name: /Save Settings/i })).toBeEnabled();
    });

    test('Reset to Defaults requires confirmation and resets only grid/display defaults without altering warehouses', async () => {
        apiConfig.get.mockResolvedValueOnce(
            buildApiSettingsPayload({
                pos_grid_columns: '2',
                pos_show_product_image: 'false',
                pos_show_sku: 'true',
                warehouses: [
                    { id: 1, name: 'Main Warehouse', is_default: true, pos_enabled: false },
                ],
            })
        );

        renderPosSetting();
        await screen.findByText('Main Warehouse');

        expect(screen.getByText('Selected: 2 Columns')).toBeInTheDocument();
        expect(screen.getByLabelText('Product Image')).not.toBeChecked();
        expect(screen.getByLabelText('SKU / Barcode')).toBeChecked();

        fireEvent.click(screen.getByRole('button', { name: /Reset to Defaults/i }));
        expect(
            screen.getByText(/Reset POS Display Settings to Defaults\?/i)
        ).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Confirm Reset/i }));

        expect(screen.getByText('Selected: 6 Columns')).toBeInTheDocument();
        expect(screen.getByLabelText('Product Image')).toBeChecked();
        expect(screen.getByLabelText('SKU / Barcode')).not.toBeChecked();
        // Warehouse availability must NOT be blindly re-enabled by Reset to Defaults
        expect(screen.getByLabelText('Enable Main Warehouse for POS')).not.toBeChecked();
    });

    test('Orange Theme Alignment: PosSetting.css removes purple/blue accents and scopes StockMate orange tokens', async () => {
        const fs = require('fs');
        const path = require('path');
        const cssPath = path.resolve(__dirname, '../components/settings/PosSetting.css');
        const css = fs.readFileSync(cssPath, 'utf8');

        expect(css).not.toMatch(/#6571ff|#f5f6ff|#eef0ff|#3d48d6/i);
        expect(css).toContain('--sm-orange: #FF6B00');
        expect(css).toContain('--sm-orange-hover: #E85D00');
        expect(css).toContain('--sm-orange-light: #FFF1E6');
        expect(css).toContain('--sm-orange-hover-bg: #FFF8F2');
        expect(css).toContain('--sm-orange-border: #FFD1B3');
        expect(css).toContain('--sm-switch-off: #D1D5DB');
        expect(css).toContain('.pos-settings-page .form-switch .form-check-input:checked');
        expect(css).toContain('background-color: var(--sm-orange) !important;');
        expect(css).toContain('background-color: var(--sm-switch-off) !important;');
        expect(css).toContain('.pos-display-toggle-card__state--show');
        expect(css).toContain('.pos-display-toggle-card__state--hide');
        expect(css).toContain('.pos-settings-page .pos-settings-actions .btn-primary');
        expect(css).toContain('.pos-settings-modal .btn-primary');

        renderPosSetting();
        expect(await screen.findByText('Main Warehouse')).toBeInTheDocument();
        const showLabels = screen.getAllByText('Show');
        expect(showLabels.length).toBeGreaterThan(0);
        showLabels.forEach((label) => {
            expect(label).toHaveClass('pos-display-toggle-card__state--show');
            expect(label).not.toHaveClass('text-success');
        });
        const hideLabels = screen.getAllByText('Hide');
        expect(hideLabels.length).toBeGreaterThan(0);
        hideLabels.forEach((label) => {
            expect(label).toHaveClass('pos-display-toggle-card__state--hide');
        });
    });
});
