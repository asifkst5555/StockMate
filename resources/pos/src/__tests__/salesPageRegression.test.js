import React from "react";
import "@testing-library/jest-dom";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { Provider } from "react-redux";
import { applyMiddleware, createStore } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter, Route, Routes } from "react-router-dom";
import Cookies from "js-cookie";
import rootReducer from "../store/reducers/index";
import enMessages from "../locales/en.json";
import ChunkErrorBoundary from "../shared/components/ChunkErrorBoundary";
import { InteractionProvider } from "../shared/interaction/InteractionProvider";
import App from "../App";
import Sales from "../components/sales/Sales";
import apiConfig from "../config/apiConfig";
import paymentMethodReducer from "../store/reducers/paymentMethodReducer";
import taxReducer from "../store/reducers/taxReducer";
import salePaymentReducer from "../store/reducers/salePaymentReducer";
import {
    ROLES,
    Tokens,
    configActionType,
    frontSettingActionType,
    paymentMethodActionType,
    saleActionType,
    taxActionType,
} from "../constants";

jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);

jest.mock("../config/apiConfig", () => ({
    __esModule: true,
    default: {
        get: jest.fn(),
        post: jest.fn(),
        put: jest.fn(),
        patch: jest.fn(),
        delete: jest.fn(),
    },
}));

const defaultConfigResponse = (overrides = {}) => ({
    data: {
        data: {
            store_name: "Main Store",
            permissions: ["view_sale", "create_sale", "edit_sale", "delete_sale", "manage_sale"],
            roles: ["admin"],
            role: "admin",
            has_role: true,
            entitlements: { pos_management: true },
            date_format: "y-m-d",
            is_currency_right: "0",
            is_super_admin: false,
            is_sub_user: false,
            is_account_owner: true,
            is_expired: false,
            ...overrides,
        },
    },
});

const makeSalePayload = (id, ref, warehouseName = "Main Warehouse", total = 500) => ({
    id,
    attributes: {
        date: "2026-12-26",
        created_at: "2026-12-26T10:00:00Z",
        reference_code: ref,
        customer_name: "Walk-in",
        user_name: "Admin User",
        warehouse_name: warehouseName,
        status: 1,
        payment_status: 1,
        payment_type: 1,
        grand_total: total,
        paid_amount: total,
        due_amount: 0,
    },
});

function setupApiMocks(overrides = {}) {
    apiConfig.get.mockImplementation((url) => {
        if (url === "config" || url.includes("config")) {
            return overrides.config ? overrides.config() : Promise.resolve(defaultConfigResponse());
        }
        if (url === "front-setting" || url.includes("front-setting")) {
            return overrides.frontSetting
                ? overrides.frontSetting()
                : Promise.resolve({ data: { data: { value: { currency_symbol: "৳", app_name: "StockMate" } } } });
        }
        if (url.includes("/sales")) {
            return overrides.sales
                ? overrides.sales(url)
                : Promise.resolve({
                      data: {
                          data: [makeSalePayload(1, "SA_1001")],
                          meta: { total: 1 },
                      },
                  });
        }
        if (url.includes("payment-methods")) {
            return overrides.paymentMethods
                ? overrides.paymentMethods()
                : Promise.resolve({
                      data: { data: [{ id: 1, attributes: { name: "Cash", status: 1 } }] },
                  });
        }
        if (url.includes("taxes")) {
            return overrides.taxes
                ? overrides.taxes()
                : Promise.resolve({ data: { data: [], meta: { total: 0 } } });
        }
        if (url.includes("settings")) {
            return overrides.settings
                ? overrides.settings()
                : Promise.resolve({ data: { data: { attributes: { currency_symbol: "৳" } } } });
        }
        if (url.includes("stores")) {
            return overrides.stores
                ? overrides.stores()
                : Promise.resolve({
                      data: { data: [{ id: 1, attributes: { name: "Main Store", active: true, status: 1 } }] },
                  });
        }
        if (url.includes("notifications")) {
            return Promise.resolve({ data: { data: { unread_count: 0, items: [] } } });
        }
        return Promise.resolve({ data: { data: [] } });
    });
}

function renderSalesStandalone(store) {
    return render(
        <Provider store={store}>
            <IntlProvider locale="en" messages={enMessages} onError={() => {}}>
                <InteractionProvider>
                    <MemoryRouter initialEntries={["/user/sales"]}>
                        <ChunkErrorBoundary>
                            <Routes>
                                <Route path="/user/sales" element={<Sales />} />
                            </Routes>
                        </ChunkErrorBoundary>
                    </MemoryRouter>
                </InteractionProvider>
            </IntlProvider>
        </Provider>
    );
}

describe("Sales page regression suite", () => {
    let consoleErrorSpy;

    beforeEach(() => {
        jest.clearAllMocks();
        localStorage.clear();
        Cookies.remove("authToken");
        localStorage.setItem(Tokens.ADMIN, "test-token");
        Cookies.set("authToken", "test-token");
        consoleErrorSpy = jest.spyOn(console, "error").mockImplementation(() => {});
    });

    afterEach(() => {
        consoleErrorSpy.mockRestore();
        Cookies.remove("authToken");
    });

    test("reducers initialize safely as arrays and guard non-array payloads", () => {
        expect(paymentMethodReducer(undefined, { type: "INIT" })).toEqual([]);
        expect(taxReducer(undefined, { type: "INIT" })).toEqual([]);
        expect(salePaymentReducer(undefined, { type: "INIT" })).toEqual([]);

        expect(
            paymentMethodReducer(undefined, {
                type: paymentMethodActionType.FETCH_PAYMENT_METHOD,
                payload: null,
            })
        ).toEqual([]);
        expect(
            taxReducer(undefined, {
                type: taxActionType.FETCH_TAX,
                payload: { invalid: true },
            })
        ).toEqual([]);
        expect(
            salePaymentReducer([{ id: 1, amount: 10 }], {
                type: saleActionType.EDIT_SALE_PAYMENT,
                payload: { id: 1, amount: 25 },
            })
        ).toEqual([{ id: 1, amount: 25 }]);
    });

    test("full App route /user/sales renders with real reducers and lazy AdminApp + Sales", async () => {
        setupApiMocks();
        const store = createStore(rootReducer, applyMiddleware(thunk));

        render(
            <Provider store={store}>
                <MemoryRouter initialEntries={["/user/sales"]}>
                    <App />
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByText("SA_1001")).toBeInTheDocument();
        }, { timeout: 4000 });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();
    });

    test("renders empty sales data cleanly without crashing", async () => {
        setupApiMocks({
            sales: () => Promise.resolve({ data: { data: [], meta: { total: 0 } } }),
        });
        const store = createStore(rootReducer, applyMiddleware(thunk));
        store.dispatch({ type: configActionType.FETCH_CONFIG, payload: ["view_sale"] });
        store.dispatch({ type: configActionType.FETCH_ALL_CONFIG, payload: defaultConfigResponse().data.data });
        store.dispatch({ type: frontSettingActionType.FETCH_FRONT_SETTING, payload: { value: { currency_symbol: "৳" } } });

        renderSalesStandalone(store);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(expect.stringContaining("/sales"));
        });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();
        expect(screen.queryByTestId("sales-page-error")).not.toBeInTheDocument();
    });

    test("handles null, incomplete, or malformed paymentMethods/sales/settings/permissions without crashing", async () => {
        setupApiMocks({
            paymentMethods: () => Promise.resolve({ data: { data: null } }),
            taxes: () => Promise.resolve({ data: { data: null } }),
            settings: () => Promise.reject({ response: { status: 403, data: { message: "Forbidden" } } }),
            sales: () =>
                Promise.resolve({
                    data: {
                        data: [
                            null,
                            { id: 99 },
                            makeSalePayload(2, "SA_SAFE_02", "Branch Warehouse", 750),
                        ],
                        meta: { total: 3 },
                    },
                }),
        });

        const store = createStore(rootReducer, applyMiddleware(thunk));
        store.dispatch({ type: configActionType.FETCH_CONFIG, payload: ["view_sale"] });
        store.dispatch({
            type: configActionType.FETCH_ALL_CONFIG,
            payload: {
                ...defaultConfigResponse().data.data,
                permissions: { 0: "view_sale" },
            },
        });
        store.dispatch({ type: frontSettingActionType.FETCH_FRONT_SETTING, payload: {} });

        renderSalesStandalone(store);

        await waitFor(() => {
            expect(screen.getByText("SA_SAFE_02")).toBeInTheDocument();
        });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();
    });

    test("surfaces Sales API failure banner and allows Retry without crashing page", async () => {
        let shouldFail = true;
        setupApiMocks({
            sales: () => {
                if (shouldFail) {
                    return Promise.reject({ response: { status: 500, data: { message: "Sales query failed." } } });
                }
                return Promise.resolve({
                    data: { data: [makeSalePayload(10, "SA_RECOVERED")], meta: { total: 1 } },
                });
            },
        });

        const store = createStore(rootReducer, applyMiddleware(thunk));
        store.dispatch({ type: configActionType.FETCH_CONFIG, payload: ["view_sale"] });
        store.dispatch({ type: configActionType.FETCH_ALL_CONFIG, payload: defaultConfigResponse().data.data });
        store.dispatch({ type: frontSettingActionType.FETCH_FRONT_SETTING, payload: { value: { currency_symbol: "৳" } } });

        renderSalesStandalone(store);

        await waitFor(() => {
            expect(screen.getByTestId("sales-page-error")).toHaveTextContent("Sales query failed.");
        });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();

        shouldFail = false;
        fireEvent.click(screen.getByRole("button", { name: "Retry" }));

        await waitFor(() => {
            expect(screen.getByText("SA_RECOVERED")).toBeInTheDocument();
        });
        expect(screen.queryByTestId("sales-page-error")).not.toBeInTheDocument();
    });

    test("Super Admin initial render before redirect does not crash ChunkErrorBoundary", async () => {
        setupApiMocks({
            config: () =>
                Promise.resolve(
                    defaultConfigResponse({
                        roles: [ROLES.SUPER_ADMIN],
                        role: ROLES.SUPER_ADMIN,
                        is_super_admin: true,
                        permissions: [],
                    })
                ),
            sales: () => Promise.resolve({ data: { data: [], meta: { total: 0 } } }),
        });

        const store = createStore(rootReducer, applyMiddleware(thunk));
        store.dispatch({
            type: configActionType.FETCH_ALL_CONFIG,
            payload: { roles: [ROLES.SUPER_ADMIN], is_super_admin: true, permissions: [] },
        });
        store.dispatch({
            type: "LOGIN_USER",
            payload: { roles: ROLES.SUPER_ADMIN },
        });

        renderSalesStandalone(store);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(expect.stringContaining("/sales"));
        });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();
    });

    test("sends date filter parameters when DateRangePicker preset is selected", async () => {
        setupApiMocks();
        const store = createStore(rootReducer, applyMiddleware(thunk));
        store.dispatch({ type: configActionType.FETCH_CONFIG, payload: ["view_sale"] });
        store.dispatch({ type: configActionType.FETCH_ALL_CONFIG, payload: defaultConfigResponse().data.data });
        store.dispatch({ type: frontSettingActionType.FETCH_FRONT_SETTING, payload: { value: { currency_symbol: "৳" } } });

        renderSalesStandalone(store);

        await waitFor(() => {
            expect(screen.getByText("SA_1001")).toBeInTheDocument();
        });

        fireEvent.click(screen.getByTestId("date-range-picker-input"));
        const todayPreset = await screen.findByTestId("date-preset-today");
        fireEvent.click(todayPreset);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                expect.stringMatching(/\/sales\?.*start_date=\d{4}-\d{2}-\d{2}&end_date=\d{4}-\d{2}-\d{2}/)
            );
        });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();
    });

    test("supports server pagination without crashing", async () => {
        setupApiMocks({
            sales: (url) =>
                Promise.resolve({
                    data: {
                        data: [
                            makeSalePayload(
                                url.includes("page[number]=2") ? 11 : 1,
                                url.includes("page[number]=2") ? "SA_PAGE_2" : "SA_PAGE_1"
                            ),
                        ],
                        meta: { total: 25 },
                    },
                }),
        });
        const store = createStore(rootReducer, applyMiddleware(thunk));
        store.dispatch({ type: configActionType.FETCH_CONFIG, payload: ["view_sale"] });
        store.dispatch({ type: configActionType.FETCH_ALL_CONFIG, payload: defaultConfigResponse().data.data });
        store.dispatch({ type: frontSettingActionType.FETCH_FRONT_SETTING, payload: { value: { currency_symbol: "৳" } } });

        renderSalesStandalone(store);

        await waitFor(() => {
            expect(screen.getByText("SA_PAGE_1")).toBeInTheDocument();
        });

        const nextBtn = screen.getByRole("button", { name: /next page/i });
        await waitFor(() => {
            expect(nextBtn).not.toBeDisabled();
        });
        fireEvent.click(nextBtn);

        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenCalledWith(
                expect.stringContaining("page[number]=2")
            );
        });
        await waitFor(() => {
            expect(screen.getByText("SA_PAGE_2")).toBeInTheDocument();
        });
        expect(screen.queryByText("Something Went Wrong")).not.toBeInTheDocument();
    });
});
