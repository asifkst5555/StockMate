import React from "react";
import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";
import { IntlProvider } from "react-intl";
import TodaySalePurchaseCount from "../components/dashboard/TodaySalePurchaseCount";
import ProfitabilityAnalysisChart from "../components/dashboard/ProfitabilityAnalysisChart";
import { currencySymbolHandling, formatAmount } from "../shared/sharedMethod";
import { Permissions } from "../constants";

const mockNavigate = jest.fn();

jest.mock("react-router-dom", () => ({
    ...jest.requireActual("react-router-dom"),
    useNavigate: () => mockNavigate,
}));

jest.mock("react-chartjs-2", () => ({
    Bar: ({ data }) => (
        <div
            data-testid="mock-profit-bar"
            data-datasets={JSON.stringify(data.datasets.map((d) => d.label))}
        />
    ),
    Line: ({ data }) => (
        <div
            data-testid="mock-profit-line"
            data-datasets={JSON.stringify(data.datasets.map((d) => d.label))}
        />
    ),
}));

jest.mock("../store/action/dashboardAction", () => ({
    todaySalePurchaseCount: () => ({ type: "TODAY_MOCK" }),
}));

jest.mock("../store/action/allSalePurchaseAction", () => ({
    fetchAllSalePurchaseCount: () => ({ type: "ALL_MOCK" }),
}));

jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => ({ type: "WH_MOCK" }),
}));

jest.mock("../store/action/profitabilityChartAction", () => ({
    fetchProfitabilityChart: () => ({ type: "PROFIT_CHART_MOCK" }),
}));

const makeStore = (state) => ({
    getState: () => state,
    subscribe: () => () => {},
    dispatch: jest.fn(),
});

const fullAdminPermissions = [
    Permissions.MANAGE_SALE,
    Permissions.MANAGE_PURCHASE,
    Permissions.MANAGE_SALE_RETURN,
    Permissions.MANAGE_PURCHASE_RETURN,
    Permissions.MANAGE_EXPENSES,
    Permissions.MANAGE_REPORTS,
];

describe("Profitability Dashboard KPIs, Chart & Formatting", () => {
    beforeEach(() => {
        mockNavigate.mockReset();
    });

    test("formats negative amounts accurately with formatAmount and currencySymbolHandling", () => {
        expect(formatAmount(-1500)).toBe("-1.5K");
        expect(formatAmount(-2500000)).toBe("-2.5M");
        expect(currencySymbolHandling({}, "৳", -1500, true)).toBe("-৳ 1.5K");
        expect(currencySymbolHandling({}, "৳", -1500, false)).toBe("-৳ 1500.00");
        expect(currencySymbolHandling({ is_currency_right: "true" }, "৳", -250, false)).toBe("-250.00 ৳");
    });

    test("renders all 10 KPI cards including Gross Profit & Net Profit for Admin and marks negative profit clearly", () => {
        const store = makeStore({
            todayCount: { today_sales: 5000, today_purchases: 3000, today_expense_count: 200 },
            allSalePurchase: {
                all_sales_count: 100000,
                all_purchases_count: 65000,
                all_sale_return_count: 0,
                all_purchase_return_count: 0,
                all_sales_received_count: 40000,
                all_expense_count: 10000,
                net_sales: 100000,
                all_gross_profit: 35000,
                all_net_profit: -1500,
            },
            config: fullAdminPermissions,
            allConfigData: { roles: ["admin"], permissions: fullAdminPermissions },
            loginUser: { roles: "admin", user: { first_name: "Owner" } },
            stores: [{ id: 1, attributes: { name: "FreshMart", active: true } }],
            warehouses: [{ id: 10, attributes: { name: "Central WH" } }],
            frontSetting: { value: { currency_symbol: "৳" } },
            isLoading: false,
        });

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter>
                        <TodaySalePurchaseCount />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId("kpi-card-gross_profit")).toBeInTheDocument();
        expect(screen.getByTestId("kpi-card-net_profit")).toBeInTheDocument();
        expect(screen.getByText("Net Loss")).toBeInTheDocument();

        fireEvent.click(screen.getByTestId("kpi-card-gross_profit"));
        expect(mockNavigate).toHaveBeenCalledWith("/user/report/profit-loss");
    });

    test("hides Gross Profit, Net Profit, and Profitability Chart from unauthorized Cashier", () => {
        const store = makeStore({
            todayCount: { today_sales: 500 },
            allSalePurchase: { all_sales_count: 500 },
            config: [Permissions.MANAGE_SALE],
            allConfigData: { roles: ["cashier"], permissions: [Permissions.MANAGE_SALE] },
            loginUser: { roles: "cashier", user: { first_name: "Cashier" } },
            stores: [],
            warehouses: [],
            frontSetting: { value: { currency_symbol: "৳" } },
            profitabilityChart: { data: null, isLoading: false, error: null },
            isLoading: false,
        });

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter>
                        <TodaySalePurchaseCount />
                        <ProfitabilityAnalysisChart
                            frontSetting={{ value: { currency_symbol: "৳" } }}
                            dateRange={{ start_date: "2026-12-01", end_date: "2026-12-19" }}
                            warehouseId="all"
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.queryByTestId("kpi-card-gross_profit")).not.toBeInTheDocument();
        expect(screen.queryByTestId("kpi-card-net_profit")).not.toBeInTheDocument();
        expect(screen.queryByTestId("profitability-analysis-chart")).not.toBeInTheDocument();
    });

    test("ProfitabilityAnalysisChart renders 4 required series, missing cost notice, Bar/Line toggle, and Error state", () => {
        const storeWithData = makeStore({
            allConfigData: { roles: ["admin"], permissions: fullAdminPermissions },
            loginUser: { roles: "admin" },
            profitabilityChart: {
                isLoading: false,
                error: null,
                data: {
                    group_by: "daily",
                    has_missing_cost: true,
                    missing_cost_item_count: 3,
                    cost_source: "mixed",
                    totals: { Revenue: 100000, product_cost: 65000, gross_profit: 35000, net_profit: 25000 },
                    series: [
                        {
                            label: "Dec 05",
                            net_sales: 100000,
                            cogs: 65000,
                            gross_profit: 35000,
                            net_profit: 25000,
                            expenses: 10000,
                            has_missing_cost: true,
                            missing_cost_item_count: 3,
                        },
                    ],
                },
            },
        });

        const { rerender } = render(
            <Provider store={storeWithData}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter>
                        <ProfitabilityAnalysisChart
                            frontSetting={{ value: { currency_symbol: "৳" } }}
                            dateRange={{ start_date: "2026-12-01", end_date: "2026-12-19" }}
                            warehouseId="all"
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByText(/Sales, Cost & Profit Analysis/i)).toBeInTheDocument();
        expect(screen.getByTestId("profit-missing-cost-warning")).toHaveTextContent("3 sold line item(s)");
        const barEl = screen.getByTestId("mock-profit-bar");
        expect(JSON.parse(barEl.getAttribute("data-datasets"))).toEqual([
            "Net Sales",
            "Cost of Goods Sold",
            "Gross Profit",
            "Net Profit",
        ]);

        fireEvent.click(screen.getByRole("button", { name: /Line/i }));
        expect(screen.getByTestId("mock-profit-line")).toBeInTheDocument();

        const errorStore = makeStore({
            allConfigData: { roles: ["admin"], permissions: fullAdminPermissions },
            loginUser: { roles: "admin" },
            profitabilityChart: {
                isLoading: false,
                error: "Network timeout",
                data: null,
            },
        });

        rerender(
            <Provider store={errorStore}>
                <IntlProvider locale="en" messages={{}}>
                    <MemoryRouter>
                        <ProfitabilityAnalysisChart
                            frontSetting={{ value: { currency_symbol: "৳" } }}
                            dateRange={{ start_date: "2026-12-01", end_date: "2026-12-19" }}
                            warehouseId="all"
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByTestId("profit-chart-error")).toHaveTextContent("Network timeout");
        expect(screen.getByRole("button", { name: /Retry/i })).toBeInTheDocument();
    });
});
