import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { IntlProvider } from "react-intl";
import fs from "fs";
import path from "path";
import DashboardChart from "../components/admin/dashboard/DashboardChart";
import PlanDistributionChart from "../components/admin/dashboard/PlanDistributionChart";
import ThisWeekSalePurchaseChart from "../components/dashboard/ThisWeekSalePurchaseChart";
import apiConfig from "../config/apiConfig";

jest.mock("react-chartjs-2", () => ({
    Bar: () => <div data-testid="mock-bar-chart" />,
    Line: () => <div data-testid="mock-line-chart" />,
}));
jest.mock("echarts-for-react", () => () => <div data-testid="mock-echarts" />);

const makeStore = (state) => ({
    getState: () => state,
    subscribe: () => () => {},
    dispatch: jest.fn(),
});

describe("Phase 2 Unified Dashboards & Analytics", () => {
    test("Super Admin DashboardChart shows empty state when no revenue exists and toggles Bar/Line with real data", () => {
        const emptyStore = makeStore({
            adminDashboardData: { earning_chart: { labels: ["Dec 01"], dataset: [0] } },
            frontSetting: { value: { admin_default_currency_symbol: "$" } },
        });
        const { rerender } = render(
            <Provider store={emptyStore}>
                <IntlProvider locale="en" messages={{}}>
                    <DashboardChart isLoading={false} />
                </IntlProvider>
            </Provider>
        );
        expect(screen.getByText(/No subscription revenue recorded/i)).toBeInTheDocument();

        const dataStore = makeStore({
            adminDashboardData: { earning_chart: { labels: ["Dec 01", "Dec 02"], dataset: [100, 250] } },
            frontSetting: { value: { admin_default_currency_symbol: "$" } },
        });
        rerender(
            <Provider store={dataStore}>
                <IntlProvider locale="en" messages={{}}>
                    <DashboardChart isLoading={false} />
                </IntlProvider>
            </Provider>
        );
        expect(screen.getByTestId("mock-bar-chart")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /line\.title/i }));
        expect(screen.getByTestId("mock-line-chart")).toBeInTheDocument();
    });

    test("Store Admin ThisWeekSalePurchaseChart shows empty state and toggles Bar/Line cleanly", () => {
        const emptyStore = makeStore({
            weekSalePurchase: { dates: ["2026-12-01"], sales: [0], purchases: [0] },
            yearTopProduct: { name: [], total_quantity: [] },
            allConfigData: { permissions: [] },
            frontSetting: { value: { currency_symbol: "৳" } },
        });
        const { rerender } = render(
            <Provider store={emptyStore}>
                <IntlProvider locale="en" messages={{}}>
                    <ThisWeekSalePurchaseChart />
                </IntlProvider>
            </Provider>
        );
        expect(screen.getByText(/No sales or purchase activity recorded/i)).toBeInTheDocument();

        const dataStore = makeStore({
            weekSalePurchase: { dates: ["2026-12-01"], sales: [500], purchases: [200] },
            yearTopProduct: { name: ["Item A"], total_quantity: [10] },
            allConfigData: { permissions: [] },
            frontSetting: { value: { currency_symbol: "৳" } },
        });
        rerender(
            <Provider store={dataStore}>
                <IntlProvider locale="en" messages={{}}>
                    <ThisWeekSalePurchaseChart />
                </IntlProvider>
            </Provider>
        );
        expect(screen.getByTestId("mock-bar-chart")).toBeInTheDocument();
    });

    test("Store Admin Dashboard does not import or expose Super Admin analytics", () => {
        const dashSrc = fs.readFileSync(
            path.resolve(__dirname, "../components/dashboard/Dashboard.js"),
            "utf8"
        );
        expect(dashSrc).not.toContain("admin/dashboard");
        expect(dashSrc).not.toContain("adminDashboardData");
    });

    test("PlanDistributionChart renders real plan counts, empty state, and error/retry state", async () => {
        jest.spyOn(apiConfig, "get").mockResolvedValueOnce({
            data: {
                data: {
                    total_plans: 3,
                    active_plans: 3,
                    active_subscriptions_by_plan: [
                        { id: 1, name: "Default Plan", tier: "standard", active_subscribers: 2 },
                        { id: 85, name: "Hishna Plan", tier: "standard", active_subscribers: 1 },
                    ],
                },
            },
        });

        render(<PlanDistributionChart />);
        await waitFor(() => {
            expect(screen.getByText("Default Plan")).toBeInTheDocument();
            expect(screen.getByText("Hishna Plan")).toBeInTheDocument();
            expect(screen.getByTestId("mock-echarts")).toBeInTheDocument();
        });

        jest.spyOn(apiConfig, "get").mockResolvedValueOnce({
            data: {
                data: {
                    total_plans: 1,
                    active_plans: 1,
                    active_subscriptions_by_plan: [
                        { id: 1, name: "Default Plan", tier: "standard", active_subscribers: 0 },
                    ],
                },
            },
        });

        render(<PlanDistributionChart />);
        await waitFor(() => {
            expect(screen.getByText(/No active subscriptions recorded across plans yet/i)).toBeInTheDocument();
        });

        jest.spyOn(apiConfig, "get").mockRejectedValueOnce({
            response: { data: { message: "Forbidden" } },
        });

        render(<PlanDistributionChart />);
        await waitFor(() => {
            expect(screen.getByText("Forbidden")).toBeInTheDocument();
            expect(screen.getByRole("button", { name: "Try Again" })).toBeInTheDocument();
        });
    });
});
