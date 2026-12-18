import React from 'react';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { createStore, applyMiddleware, combineReducers } from 'redux';
import thunk from 'redux-thunk';
import { IntlProvider } from 'react-intl';
import { MemoryRouter } from 'react-router-dom';
import PosMainPage from '../frontend/components/PosMainPage';
import apiConfig from '../config/apiConfig';

jest.mock('../config/apiConfig', () => ({
    get: jest.fn(() => Promise.resolve({ data: { data: [], meta: { total: 0 } } })),
    post: jest.fn(() => Promise.resolve({ data: { success: true, message: 'Active store changed.' } })),
}));

const mockFetchSetting = jest.fn(() => () => Promise.resolve());
const mockFetchAllCustomer = jest.fn(() => () => Promise.resolve());
const mockFetchAllWarehouses = jest.fn(() => () => Promise.resolve());
const mockFetchAllProductCategories = jest.fn(() => () => Promise.resolve());
const mockFetchAllBrands = jest.fn(() => () => Promise.resolve());
const mockPosAllProduct = jest.fn(() => () => Promise.resolve());
const mockFetchStore = jest.fn(() => () => Promise.resolve());

jest.mock('../store/action/settingAction', () => ({
    fetchSetting: (...args) => mockFetchSetting(...args),
}));
jest.mock('../store/action/customerAction', () => ({
    fetchAllCustomer: (...args) => mockFetchAllCustomer(...args),
}));
jest.mock('../store/action/warehouseAction', () => ({
    fetchAllWarehouses: (...args) => mockFetchAllWarehouses(...args),
}));
jest.mock('../store/action/productCategoryAction', () => ({
    fetchAllProductCategories: (...args) => mockFetchAllProductCategories(...args),
}));
jest.mock('../store/action/brandsAction', () => ({
    fetchAllBrands: (...args) => mockFetchAllBrands(...args),
}));
jest.mock('../store/action/pos/posAllProductAction', () => ({
    posAllProduct: (...args) => mockPosAllProduct(...args),
    fetchBrandClickable: () => () => Promise.resolve(),
}));
jest.mock('../store/action/storeAction', () => {
    const actual = jest.requireActual('../store/action/storeAction');
    return {
        ...actual,
        fetchStore: (...args) => mockFetchStore(...args),
    };
});
jest.mock('../store/action/frontSettingAction', () => ({
    fetchFrontSetting: () => () => Promise.resolve(),
}));
jest.mock('../store/action/subscriptionPortalAction', () => ({
    clearQuotaExceededAlert: () => ({ type: 'CLEAR_QUOTA' }),
    fetchPortalSubscription: () => () => Promise.resolve(),
    fetchPortalUsage: () => () => Promise.resolve(),
}));
jest.mock('../store/action/pos/posfetchProductAction', () => ({
    posFetchProduct: () => () => Promise.resolve(),
    posSearchNameProduct: () => () => Promise.resolve(),
    posSearchCodeProduct: () => () => Promise.resolve(),
}));
jest.mock('../store/action/pos/posRegisterDetailsAction', () => ({
    closeRegisterAction: () => () => Promise.resolve(),
    fetchTodaySaleOverAllReport: () => () => Promise.resolve(),
    getAllRegisterDetailsAction: () => () => Promise.resolve(),
}));
jest.mock('../store/action/pos/HoldListAction', () => ({
    fetchHoldLists: () => () => Promise.resolve(),
    addHoldList: () => () => Promise.resolve(),
}));
jest.mock('../store/action/salesAction', () => ({
    fetchSales: () => () => Promise.resolve(),
}));
jest.mock('../store/action/paymentMethodAction', () => ({
    fetchPaymentMethods: () => () => Promise.resolve(),
}));
jest.mock('react-to-print', () => ({
    useReactToPrint: () => jest.fn(),
}));
jest.mock('react-id-swiper', () => ({ children }) => <div data-testid="mock-swiper">{children}</div>);
jest.mock('swiper/swiper.scss', () => ({}));
jest.mock('../frontend/components/paymentSlipModal/PaymentSlipModal', () => () => null);
jest.mock('../frontend/components/printModal/PrintData', () => () => null);
jest.mock('../frontend/components/printModal/PrintRegisterDetailsData', () => () => null);
jest.mock('../components/posRegister/PosCloseRegisterDetailsModel.js', () => () => null);

const sampleProducts = [
    {
        id: 101,
        attributes: {
            name: 'Organic Green Tea',
            code: 'GT-101',
            product_price: 15,
            product_cost: 8,
            tax_type: { value: 1 },
            order_tax: 0,
            sale_unit: 1,
            product_unit: 1,
            stock_alert: 5,
            stock: { quantity: 25 },
            brand_name: 'FreshLeaf',
            product_category_name: 'Beverages',
            images: { imageUrls: [] },
            sale_unit_name: { short_name: 'pc' },
            product_unit_name: { name: 'Piece' },
        },
    },
];

const defaultStores = [
    { id: 1, attributes: { name: 'NorthStar Market', tenant_id: 't1', status: 1, active: true } },
    { id: 2, attributes: { name: 'Brooklyn Branch', tenant_id: 't2', status: 1, active: false } },
    { id: 3, attributes: { name: 'Disabled Branch', tenant_id: 't3', status: 0, active: false } },
];

const createStoreForTest = (stores = defaultStores) =>
    createStore(
        combineReducers({
            stores: (state = stores) => state,
            posAllProducts: (state = sampleProducts) => state,
            frontSetting: (state = { value: { currency_symbol: '$' } }) => state,
            settings: (
                state = {
                    attributes: {
                        store_name: 'NorthStar Market',
                        default_customer: '1',
                        customer_name: 'Walk-in Customer',
                        default_warehouse: '1',
                        warehouse_name: 'Main Warehouse',
                        currency_symbol: '$',
                        enable_pos_click_audio: 'false',
                        show_pos_stock_product: 'false',
                        pos_grid_columns: '3',
                    },
                }
            ) => state,
            cashPayment: (state = {}) => state,
            allConfigData: (state = { open_register: false, permissions: [] }) => state,
            posAllTodaySaleOverAllReport: (state = {}) => state,
            holdListData: (state = []) => state,
            taxes: (state = []) => state,
            sales: (state = []) => state,
            paymentMethods: (state = [{ id: 1, attributes: { name: 'Cash', status: 1 } }]) => state,
            productCategories: (state = [{ id: 10, attributes: { name: 'Beverages' } }]) => state,
            brands: (state = [{ id: 1, attributes: { name: 'FreshLeaf' } }]) => state,
            customers: (state = [{ id: 1, attributes: { name: 'Walk-in Customer', phone: '0170000' } }]) => state,
            warehouses: (state = [{ id: 1, attributes: { name: 'Main Warehouse' } }]) => state,
            cart: (state = { cartProduct: [] }) => state,
            config: (state = ['manage_dashboard', 'manage_pos_screen']) => state,
            closeRegisterDetails: (state = {}) => state,
            totalProductRecord: (state = 1) => state,
            isLoading: (state = false) => state,
            toasts: (state = []) => state,
        }),
        applyMiddleware(thunk)
    );

const renderPos = (stores) =>
    render(
        <Provider store={createStoreForTest(stores)}>
            <MemoryRouter>
                <IntlProvider
                    locale="en"
                    messages={{
                        'purchase.order-item.table.label': 'Order Items',
                        'pos-all.categories.label': 'All Categories',
                        'pos-all.brands.label': 'All Brands',
                        'store.changed.message': 'Store switched successfully.',
                    }}
                    onError={() => {}}
                >
                    <PosMainPage onClickFullScreen={jest.fn()} />
                </IntlProvider>
            </MemoryRouter>
        </Provider>
    );

describe('Phase D2.2: Topbar & Secure Multi-Store Switcher', () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockImplementation(() => Promise.resolve({ data: { data: [], meta: { total: 0 } } }));
        apiConfig.post.mockImplementation(() => Promise.resolve({ data: { success: true, message: 'Active store changed.' } }));
        mockFetchSetting.mockImplementation(() => () => Promise.resolve());
        mockFetchAllCustomer.mockImplementation(() => () => Promise.resolve());
        mockFetchAllWarehouses.mockImplementation(() => () => Promise.resolve());
        mockFetchAllProductCategories.mockImplementation(() => () => Promise.resolve());
        mockFetchAllBrands.mockImplementation(() => () => Promise.resolve());
        mockPosAllProduct.mockImplementation(() => () => Promise.resolve());
        mockFetchStore.mockImplementation(() => () => Promise.resolve());
    });

    test('renders StoreSwitcher with active store, excludes disabled stores, and shows Cart indicator & all actions', () => {
        renderPos();

        const toggle = screen.getByLabelText('Active Store: NorthStar Market');
        expect(toggle).toBeInTheDocument();
        toggle.getBoundingClientRect = () => ({
            left: 24,
            top: 16,
            bottom: 58,
            right: 234,
            width: 210,
            height: 42,
        });
        fireEvent.click(toggle);

        expect(screen.getByText('Authorized Stores (2)')).toBeInTheDocument();
        expect(screen.getByText('Brooklyn Branch')).toBeInTheDocument();
        expect(screen.queryByText('Disabled Branch')).not.toBeInTheDocument();

        const menu = screen.getByTestId('pos-store-switcher-menu');
        expect(menu).not.toHaveClass('dropdown-menu');
        expect(menu.style.position).toBe('fixed');
        expect(menu.style.left).toBe('24px');
        expect(menu.style.top).toBe('64px');

        // Right-edge viewport clamp check
        toggle.getBoundingClientRect = () => ({
            left: 1350,
            top: 16,
            bottom: 58,
            right: 1430,
            width: 80,
            height: 42,
        });
        window.innerWidth = 1440;
        fireEvent(window, new Event('resize'));
        expect(parseInt(menu.style.left, 10)).toBeLessThanOrEqual(1440 - 240 - 12);

        // Escape closes menu
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(screen.queryByTestId('pos-store-switcher-menu')).not.toBeInTheDocument();

        // Cart indicator & existing actions present
        expect(screen.getByLabelText('Cart items: 0')).toBeInTheDocument();
        expect(screen.getByLabelText('Add Customer')).toBeInTheDocument();
        expect(document.querySelector('.pos-topbar__left-group.grp-select')).toBeInTheDocument();
        expect(screen.getByLabelText('Customer Display')).toBeInTheDocument();
        expect(screen.getByLabelText('Hold List')).toBeInTheDocument();
        expect(screen.getByLabelText('Recent Sales')).toBeInTheDocument();
        const registerBtn = screen.getByLabelText('Register Details');
        expect(registerBtn).toBeInTheDocument();
        expect(registerBtn.closest('.pe-0')).not.toHaveClass('text-white');
        expect(screen.getByLabelText('Fullscreen')).toBeInTheDocument();
        expect(screen.getByLabelText('Calculator')).toBeInTheDocument();
        const closePosBtn = screen.getByLabelText('Close POS');
        expect(closePosBtn).toBeInTheDocument();
        fireEvent.click(closePosBtn);
        expect(screen.getByText(/register\.is\.still\.open\.message/i)).toBeInTheDocument();
    });

    test('switching store with empty cart calls change-store API and refreshes store-dependent data', async () => {
        renderPos();

        fireEvent.click(screen.getByLabelText('Active Store: NorthStar Market'));
        fireEvent.click(screen.getByText('Brooklyn Branch'));

        await waitFor(() =>
            expect(apiConfig.post).toHaveBeenCalledWith('change-store/2', {
                tenant_id: 't2',
                name: 'Brooklyn Branch',
            })
        );

        await waitFor(() => {
            expect(mockFetchSetting).toHaveBeenCalled();
            expect(mockFetchAllCustomer).toHaveBeenCalled();
            expect(mockFetchAllWarehouses).toHaveBeenCalled();
            expect(mockFetchAllProductCategories).toHaveBeenCalled();
            expect(mockFetchAllBrands).toHaveBeenCalled();
            expect(mockPosAllProduct).not.toHaveBeenCalledWith(1);
        });
    });

    test('switching store with non-empty cart requires confirmation; cancel preserves cart, confirm clears & switches', async () => {
        renderPos();

        // Add product to cart
        fireEvent.click(screen.getByText('Organic Green Tea'));
        expect(screen.getByLabelText('Cart items: 1')).toBeInTheDocument();

        // Attempt store switch
        fireEvent.click(screen.getByLabelText('Active Store: NorthStar Market'));
        fireEvent.click(screen.getByText('Brooklyn Branch'));

        expect(screen.getByText('Switch Active Store?')).toBeInTheDocument();
        expect(apiConfig.post).not.toHaveBeenCalled();

        // Cancel preserves cart
        fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
        expect(screen.getByLabelText('Cart items: 1')).toBeInTheDocument();
        expect(apiConfig.post).not.toHaveBeenCalled();

        // Confirm switches store and clears cart
        fireEvent.click(screen.getByLabelText('Active Store: NorthStar Market'));
        fireEvent.click(screen.getByText('Brooklyn Branch'));
        fireEvent.click(screen.getByRole('button', { name: /Switch Store & Clear Cart/i }));

        await waitFor(() =>
            expect(apiConfig.post).toHaveBeenCalledWith('change-store/2', {
                tenant_id: 't2',
                name: 'Brooklyn Branch',
            })
        );
        await waitFor(() =>
            expect(screen.getByLabelText('Cart items: 0')).toBeInTheDocument()
        );
    });
});
