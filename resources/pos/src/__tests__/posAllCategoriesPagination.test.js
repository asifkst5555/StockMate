import React from 'react';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import '@testing-library/jest-dom';
import { Provider } from 'react-redux';
import { combineReducers, createStore, applyMiddleware } from 'redux';
import thunk from 'redux-thunk';
import apiConfig from '../config/apiConfig';
import {
    fetchBrandClickable,
    POS_PRODUCT_PAGE_SIZE,
} from '../store/action/pos/posAllProductAction';
import posAllProductReducer from '../store/reducers/pos/posAllProductReducres';
import totalProductRecordReducer from '../store/reducers/totalProductRecordReducer';
import totalRecordReduce from '../store/reducers/totalRecordReduce';
import Product from '../frontend/components/product/Product';
import Category from '../frontend/components/Category';
import { constants, productActionType } from '../constants';

jest.mock('../shared/sharedMethod', () => ({
    currencySymbolHandling: (config, currency, amount) => `$${Number(amount || 0).toFixed(2)}`,
    getFormattedMessage: (key) => {
        const map = {
            'pos-all.categories.label': 'All Categories',
            'load.more.title': 'Load More',
            'loading.title': 'Loading...',
            'pos-no-product-available.label': 'No Product Available',
        };
        return map[key] || key;
    },
    placeholderText: (key) => key,
}));

jest.mock('../shared/components/loaders/Skelten', () => () => <div data-testid="skeleton-loader" />);
jest.mock('../store/action/pos/posfetchProductAction', () => ({
    posFetchProduct: () => () => Promise.resolve(),
}));
jest.mock('../store/action/productCategoryAction', () => ({
    fetchAllProductCategories: () => () => Promise.resolve(),
}));

const makeProduct = (id, name, categoryId, quantity = 10, warehouseId = 101) => ({
    id,
    attributes: {
        name,
        code: `SKU-${id}`,
        product_code: `SKU-${id}`,
        product_category_id: categoryId,
        brand_id: 1,
        brand_name: 'QA Brand',
        product_price: 25,
        stock_alert: 5,
        stock: {
            quantity,
            warehouse_id: warehouseId,
        },
        images: {
            imageUrls: [],
        },
    },
});

const createTestStore = (initial = {}) => {
    const rootReducer = combineReducers({
        posAllProducts: posAllProductReducer,
        totalProductRecord: totalProductRecordReducer,
        totalRecord: totalRecordReduce,
        isLoading: (state = initial.isLoading || false, action) => {
            if (action.type === constants.IS_LOADING) {
                return action.payload;
            }
            return state;
        },
        allConfigData: (state = { currency: '$' }) => state,
        productCategories: (
            state = initial.productCategories || [
                { id: 10, attributes: { name: 'Electronics' } },
                { id: 20, attributes: { name: 'Beverages' } },
                { id: 30, attributes: { name: 'Empty Category' } },
            ]
        ) => state,
    });

    return createStore(rootReducer, applyMiddleware(thunk));
};

describe('POS All Categories & Server-Side Pagination', () => {
    afterEach(() => {
        jest.restoreAllMocks();
    });

    test('fetchBrandClickable includes page[number] and page[size]=24 and encodes search safely', async () => {
        const getSpy = jest.spyOn(apiConfig, 'get').mockResolvedValue({
            data: {
                data: [makeProduct(1, 'Laptop Pro', 10)],
                meta: { total: 30 },
            },
        });
        const store = createTestStore();

        await store.dispatch(fetchBrandClickable('', '', 101, 2, 'Tea & Milk', false, true, true));

        expect(getSpy).toHaveBeenCalledWith(
            `products?filter[brand_id]=&filter[product_category_id]=&warehouse_id=101&filter[search]=Tea%20%26%20Milk&pos_sort=1&in_stock_only=1&page[size]=${POS_PRODUCT_PAGE_SIZE}&page[number]=2`
        );
        expect(store.getState().totalProductRecord).toBe(30);
        expect(store.getState().posAllProducts).toHaveLength(1);
    });

    test('page 1 replaces products, Load More (page 2+) appends without duplicates, and RESET_PRODUCT clears count', async () => {
        const page1Items = Array.from({ length: 24 }, (_, idx) =>
            makeProduct(100 + idx, `All Item ${idx + 1}`, idx < 12 ? 10 : 20)
        );
        const page2Items = [
            makeProduct(123, 'All Item 24', 20), // overlapping boundary ID should deduplicate cleanly
            makeProduct(124, 'All Item 25', 20),
            makeProduct(125, 'All Item 26', 20),
        ];

        const getSpy = jest.spyOn(apiConfig, 'get').mockImplementation((url) => {
            if (url.includes('page[number]=1')) {
                return Promise.resolve({
                    data: { data: page1Items, meta: { total: 26 } },
                });
            }
            if (url.includes('page[number]=2')) {
                return Promise.resolve({
                    data: { data: page2Items, meta: { total: 26 } },
                });
            }
            return Promise.resolve({ data: { data: [], meta: { total: 0 } } });
        });

        const store = createTestStore();

        await store.dispatch(fetchBrandClickable('', '', 101, 1, '', false, true, true));
        expect(store.getState().posAllProducts).toHaveLength(24);
        expect(store.getState().totalProductRecord).toBe(26);

        await store.dispatch(fetchBrandClickable('', '', 101, 2, '', false, true, true));
        const idsAfterPage2 = store.getState().posAllProducts.map((p) => p.id);
        expect(idsAfterPage2).toHaveLength(26);
        expect(new Set(idsAfterPage2).size).toBe(26);

        // Switching to a specific category (page 1) replaces instead of merging into All Categories items
        getSpy.mockResolvedValueOnce({
            data: {
                data: [makeProduct(501, 'Electronics Only', 10)],
                meta: { total: 1 },
            },
        });
        store.dispatch({ type: productActionType.RESET_PRODUCT });
        expect(store.getState().totalProductRecord).toBe(0);

        await store.dispatch(fetchBrandClickable('', 10, 101, 1, '', false, true, true));
        expect(store.getState().posAllProducts.map((p) => p.id)).toEqual([501]);
        expect(store.getState().totalProductRecord).toBe(1);
    });

    test('ignores stale in-flight response when category changes quickly before previous request resolves', async () => {
        let resolveSlowAllCategories;
        const slowPromise = new Promise((resolve) => {
            resolveSlowAllCategories = resolve;
        });

        jest.spyOn(apiConfig, 'get')
            .mockImplementationOnce(() => slowPromise)
            .mockImplementationOnce(() =>
                Promise.resolve({
                    data: {
                        data: [makeProduct(777, 'Fast Category Item', 10)],
                        meta: { total: 1 },
                    },
                })
            );

        const store = createTestStore();
        const allCategoriesReq = store.dispatch(fetchBrandClickable('', '', 101, 1, '', false, true, true));
        const specificCategoryReq = store.dispatch(fetchBrandClickable('', 10, 101, 1, '', false, true, true));

        await specificCategoryReq;
        expect(store.getState().posAllProducts.map((p) => p.id)).toEqual([777]);
        expect(store.getState().totalProductRecord).toBe(1);

        // Late All Categories response resolves after category switch -> must be discarded
        resolveSlowAllCategories({
            data: {
                data: [makeProduct(888, 'Stale All Categories Item', 20)],
                meta: { total: 50 },
            },
        });
        await allCategoriesReq;

        expect(store.getState().posAllProducts.map((p) => p.id)).toEqual([777]);
        expect(store.getState().totalProductRecord).toBe(1);
    });

    test('clears loading state when fetchBrandClickable rejects and updates totalProductRecord during search', async () => {
        const consoleErrorSpy = jest.spyOn(console, 'error').mockImplementation(() => {});
        const getSpy = jest.spyOn(apiConfig, 'get').mockRejectedValueOnce({
            response: { data: { message: 'Temporary error' } },
        });

        const store = createTestStore();
        await store.dispatch(fetchBrandClickable('', '', 101, 1, '', false, true, true));
        expect(store.getState().isLoading).toBe(false);

        getSpy.mockResolvedValueOnce({
            data: {
                data: [makeProduct(901, 'Matched Barcode Item', 10)],
                meta: { total: 1 },
            },
        });
        await store.dispatch(fetchBrandClickable('', '', 101, 1, 'SKU-901', true, true, true));
        expect(store.getState().totalProductRecord).toBe(1);
        expect(store.getState().posAllProducts).toHaveLength(1);
        consoleErrorSpy.mockRestore();
    });

    test('Product component prevents duplicate Load More dispatches and hides Load More once all items are loaded', async () => {
        const store = createTestStore();
        const page1 = Array.from({ length: 24 }, (_, idx) =>
            makeProduct(200 + idx, `Catalog Item ${idx + 1}`, 10)
        );
        const page2 = [makeProduct(224, 'Catalog Item 25', 20)];

        jest.spyOn(apiConfig, 'get').mockImplementation((url) => {
            if (url.includes('page[number]=2')) {
                return Promise.resolve({ data: { data: page2, meta: { total: 25 } } });
            }
            return Promise.resolve({ data: { data: page1, meta: { total: 25 } } });
        });

        await store.dispatch(fetchBrandClickable('', '', 101, 1, '', false, true, true));

        const Harness = () => {
            const [page, setPage] = React.useState(1);
            const onScrollCallAPI = (nextPage) =>
                store.dispatch(fetchBrandClickable('', '', 101, nextPage, '', false, true, true));

            return (
                <Product
                    cartProducts={[]}
                    updateCart={() => {}}
                    customCart={[]}
                    setCartProductIds={() => {}}
                    cartProductIds={[]}
                    settings={{ attributes: { show_pos_stock_product: 'false' } }}
                    productMsg={0}
                    selectedOption={{ value: 101, label: 'Main Warehouse' }}
                    onScrollCallAPI={onScrollCallAPI}
                    page={page}
                    setPage={setPage}
                />
            );
        };

        render(
            <Provider store={store}>
                <Harness />
            </Provider>
        );

        const loadMoreBtn = screen.getByRole('button', { name: 'Load More' });
        fireEvent.click(loadMoreBtn);
        // Second immediate click in same frame while in flight must be ignored
        fireEvent.click(loadMoreBtn);

        await waitFor(() => {
            expect(screen.getByText('Catalog Item 25')).toBeInTheDocument();
        });
        expect(screen.queryByRole('button', { name: 'Load More' })).not.toBeInTheDocument();
        expect(apiConfig.get).toHaveBeenCalledTimes(2); // Initial page 1 + single page 2 request
    });

    test('Category sidebar syncs active state back to All Categories when categoryId resets', () => {
        const store = createTestStore();
        const setCategory = jest.fn();

        const { rerender } = render(
            <Provider store={store}>
                <Category variant="sidebar" setCategory={setCategory} categoryId={10} />
            </Provider>
        );

        expect(screen.getByRole('button', { name: 'Electronics' })).toHaveClass('is-active');
        expect(screen.getByRole('button', { name: 'All Categories' })).not.toHaveClass('is-active');

        rerender(
            <Provider store={store}>
                <Category variant="sidebar" setCategory={setCategory} categoryId={undefined} />
            </Provider>
        );

        expect(screen.getByRole('button', { name: 'All Categories' })).toHaveClass('is-active');
    });
});
