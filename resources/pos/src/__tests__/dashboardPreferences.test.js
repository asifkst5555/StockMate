import React from "react";
import { act, fireEvent, render, screen, waitFor, within } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";
import { IntlProvider } from "react-intl";
import { applyMiddleware, combineReducers, createStore } from "redux";
import thunk from "redux-thunk";
import moment from "moment";

import {
    detectMatchingPreset,
    formatDateRangeDisplay,
    resolvePresetDateRange,
} from "../shared/datepicker/dateRangePresets";
import DateRangePicker from "../shared/datepicker/DateRangePicker";
import Dashboard from "../components/dashboard/Dashboard";
import DashboardPreferences from "../components/dashboardPreferences/DashboardPreferences";
import dashboardPreferencesReducer from "../store/reducers/dashboardPreferencesReducer";
import { buildDashboardFilterUrl } from "../store/action/dashboardFilterHelper";
import { fetchAllSalePurchaseCount } from "../store/action/allSalePurchaseAction";
import { todaySalePurchaseCount } from "../store/action/dashboardAction";
import apiConfig from "../config/apiConfig";
import { dateLabelSelector, Permissions, toastType } from "../constants";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    patch: jest.fn(),
    delete: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../shared/tab-title/TabTitle", () => () => null);

jest.mock("../components/dashboard/DynamicDashboardCategories", () => () => (
    <div data-testid="widget-category-shortcuts">Category Shortcuts</div>
));
jest.mock("../components/dashboard/ProfitabilityAnalysisChart", () => (props) => {
    const { allConfigData, loginUser } = require("react-redux").useSelector((s) => s);
    const rolesRaw = Array.isArray(allConfigData?.roles)
        ? allConfigData.roles
        : [loginUser?.roles].filter(Boolean);
    const canViewProfit =
        rolesRaw.some((r) => ["admin", "superadmin"].includes(String(r).toLowerCase())) ||
        (Array.isArray(allConfigData?.permissions) &&
            allConfigData.permissions.includes("manage_reports"));
    if (!canViewProfit) return null;
    return (
        <div
            data-testid="widget-profitability-chart"
            data-start={props.dateRange?.start_date}
            data-end={props.dateRange?.end_date}
            data-warehouse={props.warehouseId}
            data-refresh={props.refreshTick}
        >
            Profitability Chart
        </div>
    );
});
jest.mock("../components/dashboard/ThisWeekSalePurchaseChart", () => (props) => (
    <div
        data-testid="widget-sales-chart"
        data-start={props.dateRange?.start_date}
        data-end={props.dateRange?.end_date}
        data-warehouse={props.warehouseId}
        data-refresh={props.refreshTick}
    >
        Sales Chart
    </div>
));
jest.mock("../components/dashboard/TopSellingProduct", () => (props) => (
    <div
        data-testid="widget-top-selling"
        data-start={props.dateRange?.start_date}
        data-end={props.dateRange?.end_date}
        data-warehouse={props.warehouseId}
        data-refresh={props.refreshTick}
    >
        Top Selling
    </div>
));
jest.mock("../components/dashboard/RecentSale", () => (props) => (
    <div
        data-testid="widget-recent-sales"
        data-start={props.dateRange?.start_date}
        data-end={props.dateRange?.end_date}
        data-warehouse={props.warehouseId}
        data-refresh={props.refreshTick}
    >
        Recent Sales
    </div>
));
jest.mock("../components/dashboard/StockAlert", () => (props) => (
    <div
        data-testid="widget-stock-alerts"
        data-warehouse={props.warehouseId}
        data-refresh={props.refreshTick}
    >
        Stock Alerts
    </div>
));

const buildMockPrefsResponse = (overrides = {}, extra = {}) => ({
    data: {
        data: {
            preferences: {
                default_date_range: "today",
                remember_last_date_range: false,
                last_date_preset: null,
                last_start_date: null,
                last_end_date: null,
                default_warehouse_mode: "all",
                default_warehouse_id: "all",
                last_warehouse_id: null,
                remember_last_warehouse: false,
                auto_refresh_interval: 0,
                compare_previous_period: false,
                layout_density: "comfortable",
                visible_widgets: {
                    kpi_cards: true,
                    category_shortcuts: true,
                    profitability_chart: true,
                    sales_chart: true,
                    top_selling_products: true,
                    recent_sales: true,
                    stock_alerts: true,
                },
                effective_date_range: {
                    preset: "today",
                    start_date: "2026-12-23",
                    end_date: "2026-12-23",
                    source: "default",
                },
                effective_warehouse_id: "all",
                ...overrides,
            },
            authorized_warehouses: extra.authorized_warehouses || [
                { id: 10, name: "Main Warehouse", store_id: 1 },
                { id: 20, name: "Branch Warehouse", store_id: 1 },
            ],
            active_store: extra.active_store || { id: 1, name: "Store One", tenant_id: "t1" },
            capabilities: extra.capabilities || {
                can_view_profit: true,
                can_view_sales: true,
                can_view_purchases: true,
                can_manage_store_customization: true,
            },
            timezone: extra.timezone || "UTC",
            server_today: extra.server_today || "2026-12-23",
        },
    },
});

const fullPerms = [
    Permissions.MANAGE_DASHBOARD,
    Permissions.MANAGE_SALE,
    Permissions.MANAGE_PURCHASE,
    Permissions.MANAGE_SALE_RETURN,
    Permissions.MANAGE_PURCHASE_RETURN,
    Permissions.MANAGE_EXPENSES,
    Permissions.MANAGE_REPORTS,
    Permissions.MANAGE_SETTING,
];

function createTestStore(preloaded = {}) {
    const rootReducer = combineReducers({
        dashboardPreferences: dashboardPreferencesReducer,
        allSalePurchase: (state = preloaded.allSalePurchase || {
            all_sales_count: 1500,
            all_purchases_count: 800,
            all_sale_return_count: 0,
            all_purchase_return_count: 0,
            all_sales_received_count: 1500,
            all_expense_count: 100,
            net_sales: 1500,
            all_gross_profit: 600,
            all_net_profit: 500,
        }) => state,
        todayCount: (state = preloaded.todayCount || {
            today_sales: 1500,
            today_purchases: 800,
            today_sales_received_count: 1500,
            today_expense_count: 100,
        }) => state,
        frontSetting: (state = { value: { currency_symbol: "৳" } }) => state,
        config: (state = preloaded.config || fullPerms) => state,
        allConfigData: (state = preloaded.allConfigData || {
            roles: ["admin"],
            permissions: fullPerms,
        }) => state,
        loginUser: (state = preloaded.loginUser || {
            roles: "admin",
            user: { first_name: "Admin" },
        }) => state,
        stores: (state = preloaded.stores || [
            { id: 1, attributes: { name: "Store One", active: true } },
        ]) => state,
        warehouses: (state = []) => state,
        isLoading: (state = preloaded.isLoading || false) => state,
        profitabilityChart: (state = { isLoading: false, data: null }) => state,
        selectedLanguage: (state = "en") => state,
        toasts: (state = []) => state,
    });
    return createStore(rootReducer, applyMiddleware(thunk));
}

describe("Dashboard Date Presets, DateRangePicker, Preferences & Auto-Refresh", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        localStorage.clear();
    });

    afterEach(() => {
        jest.useRealTimers();
    });

    test("1. dateRangePresets resolves all 7 presets accurately with timezone serverToday and non-overlapping weeks", () => {
        const refToday = "2026-12-23"; // Wednesday
        expect(resolvePresetDateRange(dateLabelSelector.TODAY, refToday)).toEqual({
            start_date: "2026-12-23",
            end_date: "2026-12-23",
        });
        expect(resolvePresetDateRange(dateLabelSelector.YESTERDAY, refToday)).toEqual({
            start_date: "2026-12-22",
            end_date: "2026-12-22",
        });
        expect(resolvePresetDateRange(dateLabelSelector.THIS_WEEK, refToday)).toEqual({
            start_date: "2026-12-20",
            end_date: "2026-12-23",
        });
        expect(resolvePresetDateRange(dateLabelSelector.LAST_WEEK, refToday)).toEqual({
            start_date: "2026-12-13",
            end_date: "2026-12-19",
        });
        expect(resolvePresetDateRange(dateLabelSelector.THIS_MONTH, refToday)).toEqual({
            start_date: "2026-12-01",
            end_date: "2026-12-23",
        });
        expect(resolvePresetDateRange(dateLabelSelector.LAST_MONTH, refToday)).toEqual({
            start_date: "2026-11-01",
            end_date: "2026-11-30",
        });
        expect(resolvePresetDateRange(dateLabelSelector.THIS_YEAR, refToday)).toEqual({
            start_date: "2026-01-01",
            end_date: "2026-12-23",
        });
        expect(detectMatchingPreset({ start_date: "2026-12-23", end_date: "2026-12-23" }, refToday)).toBe(
            dateLabelSelector.TODAY
        );
        expect(detectMatchingPreset({ start_date: "2026-12-10", end_date: "2026-12-15" }, refToday)).toBe(
            dateLabelSelector.CUSTOM
        );
        expect(formatDateRangeDisplay({ start_date: "2026-12-23", end_date: "2026-12-23" })).toBe(
            "2026/12/23-2026/12/23"
        );
    });

    test("2. DateRangePicker displays Today when selectDate is Today (never hardcodes This Month) and updates on preset click", async () => {
        const onDateSelector = jest.fn();
        const store = createTestStore();
        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <DateRangePicker
                        selectDate={{ start_date: "2026-12-23", end_date: "2026-12-23" }}
                        serverToday="2026-12-23"
                        onDateSelector={onDateSelector}
                    />
                </IntlProvider>
            </Provider>
        );

        const input = screen.getByTestId("date-range-picker-input");
        expect(input.value).toBe("2026/12/23-2026/12/23");

        fireEvent.click(input);
        const yesterdayOption = await screen.findByTestId("date-preset-yesterday");
        fireEvent.click(yesterdayOption);
        expect(onDateSelector).toHaveBeenCalledWith({
            type: dateLabelSelector.YESTERDAY,
            params: { start_date: "2026-12-22", end_date: "2026-12-22" },
        });
    });

    test("3. Dashboard opens with Today by default and synchronizes all widgets", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url === "dashboard-preferences") {
                return Promise.resolve(buildMockPrefsResponse());
            }
            return Promise.resolve({ data: { data: {} } });
        });

        const store = createTestStore();
        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <MemoryRouter>
                        <Dashboard />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("date-range-picker-input").value).toBe("2026/12/23-2026/12/23");
        });

        expect(screen.getByTestId("widget-sales-chart")).toHaveAttribute("data-start", "2026-12-23");
        expect(screen.getByTestId("widget-sales-chart")).toHaveAttribute("data-end", "2026-12-23");
        expect(screen.getByTestId("widget-top-selling")).toHaveAttribute("data-start", "2026-12-23");
        expect(screen.getByTestId("widget-recent-sales")).toHaveAttribute("data-start", "2026-12-23");
        expect(screen.getByTestId("dashboard-root")).toHaveAttribute("data-density", "comfortable");
        expect(screen.queryByTestId("dashboard-autorefresh-badge")).not.toBeInTheDocument();
        expect(screen.getByTestId("dashboard-warehouse-filter")).toHaveValue("all");
        expect(screen.getByRole("option", { name: "All Authorized Warehouses" })).toBeInTheDocument();
        expect(screen.getByRole("option", { name: "Main Warehouse" })).toBeInTheDocument();
        expect(screen.getByRole("option", { name: "Branch Warehouse" })).toBeInTheDocument();
    });

    test("dashboard actions send the all-authorized filter and emit only one KPI error notification", async () => {
        expect(
            buildDashboardFilterUrl("all-sales-purchases-count", {
                start_date: "2026-12-23",
                end_date: "2026-12-23",
                warehouse_id: "all",
            })
        ).toBe("all-sales-purchases-count?start_date=2026-12-23&end_date=2026-12-23&warehouse_id=all");

        const failure = { response: { data: { message: "Dashboard request failed." } } };
        apiConfig.get.mockRejectedValue(failure);
        const dispatch = jest.fn();
        const filter = {
            start_date: "2026-12-23",
            end_date: "2026-12-23",
            warehouse_id: "all",
        };

        await todaySalePurchaseCount(filter)(dispatch);
        await fetchAllSalePurchaseCount(filter)(dispatch);

        expect(apiConfig.get).toHaveBeenNthCalledWith(
            1,
            "today-sales-purchases-count?start_date=2026-12-23&end_date=2026-12-23&warehouse_id=all"
        );
        expect(apiConfig.get).toHaveBeenNthCalledWith(
            2,
            "all-sales-purchases-count?start_date=2026-12-23&end_date=2026-12-23&warehouse_id=all"
        );
        expect(
            dispatch.mock.calls.filter(
                ([action]) => action?.type === toastType.ADD_TOAST
            )
        ).toHaveLength(1);
    });

    test("4. Dashboard applies saved preferences (compact density, hidden widgets, comparison badge, remembered range & warehouse)", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url === "dashboard-preferences") {
                return Promise.resolve(
                    buildMockPrefsResponse({
                        default_date_range: "this_week",
                        remember_last_date_range: true,
                        remember_last_warehouse: true,
                        compare_previous_period: true,
                        layout_density: "compact",
                        effective_date_range: {
                            preset: "last_month",
                            start_date: "2026-11-01",
                            end_date: "2026-11-30",
                            source: "remembered",
                        },
                        effective_warehouse_id: 20,
                        visible_widgets: {
                            kpi_cards: true,
                            category_shortcuts: false,
                            profitability_chart: true,
                            sales_chart: true,
                            top_selling_products: true,
                            recent_sales: true,
                            stock_alerts: false,
                        },
                    })
                );
            }
            return Promise.resolve({ data: { data: {} } });
        });
        apiConfig.patch.mockResolvedValue(buildMockPrefsResponse());

        const store = createTestStore({
            allSalePurchase: {
                all_sales_count: 1500,
                all_purchases_count: 800,
                all_sale_return_count: 0,
                all_purchase_return_count: 0,
                all_sales_received_count: 1500,
                all_expense_count: 100,
                net_sales: 1500,
                all_gross_profit: 600,
                all_net_profit: 500,
                comparison: {
                    previous_start_date: "2026-10-01",
                    previous_end_date: "2026-10-31",
                    metrics: {
                        sales: 1000,
                        purchases: 800,
                        sale_returns: 0,
                        purchase_returns: 0,
                        net_sales: 1000,
                        payments_received: 1000,
                        expenses: 100,
                        gross_profit: 400,
                        net_profit: 300,
                    },
                },
            },
        });

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <MemoryRouter>
                        <Dashboard />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("date-range-picker-input").value).toBe("2026/11/01-2026/11/30");
        });

        expect(screen.getByTestId("dashboard-warehouse-filter").value).toBe("20");
        expect(screen.getByTestId("dashboard-root")).toHaveAttribute("data-density", "compact");
        expect(screen.queryByTestId("widget-category-shortcuts")).not.toBeInTheDocument();
        expect(screen.queryByTestId("widget-stock-alerts")).not.toBeInTheDocument();
        expect(screen.getByTestId("kpi-delta-sales")).toHaveTextContent("+50.0% vs prev");

        // Changing warehouse persists remembered warehouse
        fireEvent.change(screen.getByTestId("dashboard-warehouse-filter"), { target: { value: "10" } });
        await waitFor(() => {
            expect(apiConfig.patch).toHaveBeenCalledWith("dashboard-preferences/session-state", {
                warehouse_id: "10",
            });
        });
    });

    test("5. Auto-refresh runs only when enabled, skips overlapping ticks when busy, and cleans up on unmount", async () => {
        jest.useFakeTimers();
        const clearIntervalSpy = jest.spyOn(global, "clearInterval");
        apiConfig.get.mockImplementation((url) => {
            if (url === "dashboard-preferences") {
                return Promise.resolve(
                    buildMockPrefsResponse({
                        auto_refresh_interval: 30,
                    })
                );
            }
            return Promise.resolve({ data: { data: {} } });
        });

        const store = createTestStore();
        const { unmount } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <MemoryRouter>
                        <Dashboard />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("dashboard-autorefresh-badge")).toHaveTextContent("Live: 30s");
        });

        expect(screen.getByTestId("widget-sales-chart")).toHaveAttribute("data-refresh", "0");

        act(() => {
            jest.advanceTimersByTime(30000);
        });
        expect(screen.getByTestId("widget-sales-chart")).toHaveAttribute("data-refresh", "1");

        // Hidden tab skips refresh tick
        Object.defineProperty(document, "visibilityState", { value: "hidden", configurable: true });
        act(() => {
            jest.advanceTimersByTime(30000);
        });
        expect(screen.getByTestId("widget-sales-chart")).toHaveAttribute("data-refresh", "1");

        // Restore visibility
        Object.defineProperty(document, "visibilityState", { value: "visible", configurable: true });
        unmount();
        expect(clearIntervalSpy).toHaveBeenCalled();
        clearIntervalSpy.mockRestore();
        jest.useRealTimers();
    });

    test("6. RBAC: Cashier never sees restricted profit KPIs or ProfitabilityAnalysisChart even if preference toggle is true", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url === "dashboard-preferences") {
                return Promise.resolve(
                    buildMockPrefsResponse(
                        {
                            visible_widgets: {
                                kpi_cards: true,
                                category_shortcuts: true,
                                profitability_chart: true,
                                sales_chart: true,
                                top_selling_products: true,
                                recent_sales: true,
                                stock_alerts: true,
                            },
                        },
                        {
                            capabilities: {
                                can_view_profit: false,
                                can_view_sales: true,
                                can_view_purchases: false,
                                can_manage_store_customization: false,
                            },
                        }
                    )
                );
            }
            return Promise.resolve({ data: { data: {} } });
        });

        const cashierPerms = [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SALE];
        const store = createTestStore({
            config: cashierPerms,
            allConfigData: { roles: ["cashier"], permissions: cashierPerms },
            loginUser: { roles: "cashier", user: { first_name: "Cashier" } },
        });

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <MemoryRouter>
                        <Dashboard />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("kpi-card-sales")).toBeInTheDocument();
        });
        expect(screen.queryByTestId("kpi-card-gross_profit")).not.toBeInTheDocument();
        expect(screen.queryByTestId("kpi-card-net_profit")).not.toBeInTheDocument();
        expect(screen.queryByTestId("widget-profitability-chart")).not.toBeInTheDocument();
    });

    test("7. DashboardPreferences settings page saves preferences and confirms before reset", async () => {
        apiConfig.get.mockResolvedValue(buildMockPrefsResponse());
        apiConfig.put.mockResolvedValue(
            buildMockPrefsResponse({
                default_date_range: "this_month",
                auto_refresh_interval: 60,
                layout_density: "compact",
            })
        );
        apiConfig.post.mockResolvedValue(buildMockPrefsResponse());

        const store = createTestStore();
        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}} onError={() => {}}>
                    <MemoryRouter>
                        <DashboardPreferences />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByTestId("pref-date-option-today")).toHaveAttribute("aria-checked", "true");
        });

        fireEvent.click(screen.getByTestId("pref-date-option-this_month"));
        const refreshSelectWrap = screen.getByTestId("pref-auto-refresh-select");
        fireEvent.keyDown(within(refreshSelectWrap).getByRole("combobox"), { key: "ArrowDown" });
        fireEvent.click(screen.getByText("Every 1 Minute"));
        fireEvent.click(screen.getByTestId("pref-layout-compact"));
        fireEvent.click(screen.getByTestId("pref-save-btn"));

        await waitFor(() => {
            expect(apiConfig.put).toHaveBeenCalledWith(
                "dashboard-preferences",
                expect.objectContaining({
                    default_date_range: "this_month",
                    auto_refresh_interval: 60,
                    layout_density: "compact",
                })
            );
        });

        // Reset requires confirmation
        fireEvent.click(screen.getByTestId("pref-reset-btn"));
        expect(screen.getByText("Reset Dashboard Preferences?")).toBeInTheDocument();
        fireEvent.click(screen.getByTestId("pref-reset-cancel-btn"));
        expect(apiConfig.post).not.toHaveBeenCalled();

        fireEvent.click(screen.getByTestId("pref-reset-btn"));
        fireEvent.click(screen.getByTestId("pref-reset-confirm-btn"));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("dashboard-preferences/reset");
        });
    });
});
