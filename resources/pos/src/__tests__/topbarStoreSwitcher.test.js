import React from "react";
import {
    render,
    screen,
    fireEvent,
    waitFor,
    within,
} from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import fs from "fs";
import path from "path";
import ActiveStoreIndicator from "../components/header/ActiveStoreIndicator";
import AsideMenu from "../components/sidebar/asideMenu";
import Dashboard from "../components/dashboard/Dashboard";
import apiConfig from "../config/apiConfig";
import { ROLES, Permissions, storeActionType, configActionType, frontSettingActionType } from "../constants";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
}));

jest.mock("../store/action/toastAction", () => ({
    addToast: (payload) => ({ type: "ADD_TOAST", payload }),
}));

jest.mock("../store/action/subscriptionPortalAction", () => ({
    clearQuotaExceededAlert: () => ({ type: "CLEAR_QUOTA" }),
    fetchPortalSubscription: () => () => Promise.resolve(),
    fetchPortalUsage: () => () => Promise.resolve(),
}));

jest.mock("../store/action/dashboardAction", () => ({
    todaySalePurchaseCount: () => () => Promise.resolve(),
}));

jest.mock("../store/action/allSalePurchaseAction", () => ({
    fetchAllSalePurchaseCount: () => () => Promise.resolve(),
}));

jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => () => Promise.resolve(),
}));

jest.mock("../store/action/weeksalePurchaseAction", () => ({
    weekSalePurchases: () => () => Promise.resolve(),
}));

jest.mock("../store/action/yearlyTopProductAction", () => ({
    yearlyTopProduct: () => () => Promise.resolve(),
}));

jest.mock("../store/action/recentSaleDashboardAction", () => ({
    recentSales: () => () => Promise.resolve(),
}));

jest.mock("../store/action/topSellingProductAction", () => ({
    topSellingProduct: () => () => Promise.resolve(),
}));

jest.mock("../store/action/topCustomersAction", () => ({
    fetchTopCustomers: () => () => Promise.resolve(),
}));

jest.mock("../store/action/stockAlertAction", () => ({
    fetchStockAlert: () => () => Promise.resolve(),
}));

jest.mock("../components/dashboard/TodaySalePurchaseCount", () => {
    const ReactLib = require("react");
    return function MockTodaySalePurchaseCount() {
        const ref = ReactLib.useRef(0);
        ref.current += 1;
        return ReactLib.createElement("div", { "data-testid": "dashboard-summary-widget" }, "Summary");
    };
});

jest.mock("../components/dashboard/DynamicDashboardCategories", () => () => <div data-testid="dashboard-categories" />);
jest.mock("../components/dashboard/ProfitabilityAnalysisChart", () => () => <div data-testid="dashboard-profit" />);
jest.mock("../components/dashboard/ThisWeekSalePurchaseChart", () => () => <div data-testid="dashboard-week" />);
jest.mock("../components/dashboard/TopSellingProduct", () => () => <div data-testid="dashboard-top" />);
jest.mock("../components/dashboard/RecentSale", () => () => <div data-testid="dashboard-recent" />);
jest.mock("../components/dashboard/StockAlert", () => () => <div data-testid="dashboard-stock" />);

const makeStoreList = (activeId = 1062) => [
    {
        id: 1062,
        attributes: {
            name: "Lounge By Hishna",
            tenant_id: "tenant-1062",
            active: activeId === 1062,
            status: 1,
        },
    },
    {
        id: 1063,
        attributes: {
            name: "Hishna Agro Food",
            tenant_id: "tenant-1063",
            active: activeId === 1063,
            status: 1,
        },
    },
    {
        id: 1064,
        attributes: {
            name: "Suspended Outlet",
            tenant_id: "tenant-1064",
            active: false,
            status: 0,
        },
    },
];

const createTestReduxStore = (initialOverrides = {}) => {
    const defaultState = {
        stores: makeStoreList(1062),
        loginUser: { roles: ROLES.ADMIN, user_id: 1161 },
        frontSetting: {
            value: {
                company_name: "Lounge By Hishna",
                city: "Dhaka",
                country: "Bangladesh",
                currency_symbol: "৳",
            },
        },
        config: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SALE],
        allConfigData: {
            roles: ["The Lounge by Hishna"],
            permissions: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SALE],
            is_expired: false,
            open_register: false,
        },
        settings: {},
        subscriptionPortal: { subscription: { id: 1 } },
        asideMenu: [],
        ...initialOverrides,
    };

    const reducer = (state = defaultState, action) => {
        switch (action.type) {
            case storeActionType.FETCH_STORE:
                return { ...state, stores: action.payload };
            case frontSettingActionType.FETCH_FRONT_SETTING:
                return { ...state, frontSetting: action.payload };
            case configActionType.FETCH_CONFIG:
                return { ...state, config: action.payload };
            case configActionType.FETCH_ALL_CONFIG:
                return { ...state, allConfigData: action.payload };
            default:
                return state;
        }
    };

    return createStore(reducer, applyMiddleware(thunk));
};

const messages = {
    "store.header.name.title": "Active Store",
    "store.changed.message": "Active store changed successfully.",
    "dashboard.title": "Dashboard",
    "globally.search.label": "Search",
};

describe("Topbar Active Store Switcher Dropdown", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockImplementation((url) => {
            if (String(url).startsWith("stores")) {
                return Promise.resolve({ data: { data: makeStoreList(1062) } });
            }
            if (url === "front-setting") {
                return Promise.resolve({
                    data: {
                        data: {
                            value: {
                                company_name: "Lounge By Hishna",
                                city: "Dhaka",
                                country: "Bangladesh",
                            },
                        },
                    },
                });
            }
            if (url === "config") {
                return Promise.resolve({
                    data: {
                        data: {
                            roles: ["The Lounge by Hishna"],
                            permissions: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SALE],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });
        apiConfig.post.mockResolvedValue({
            data: { success: true, message: "Active store changed successfully." },
        });
        localStorage.setItem("loginUserArray", JSON.stringify({ roles: ROLES.ADMIN }));
        localStorage.setItem("updated_language", "en");
    });

    afterEach(() => {
        localStorage.clear();
    });

    test("topbar dropdown wrapper does not clip opened menu with overflow:hidden and sets high z-index", () => {
        const themeCss = fs.readFileSync(
            path.resolve(__dirname, "../assets/css/stockmate-theme.css"),
            "utf8"
        );
        const indicatorCss = fs.readFileSync(
            path.resolve(__dirname, "../components/header/ActiveStoreIndicator.css"),
            "utf8"
        );

        expect(themeCss).toMatch(/\.sm-active-store-slot\s*\{[^}]*overflow:\s*visible\s*!important;/s);
        expect(themeCss).toMatch(/\.sm-active-store-dropdown\s*\{[^}]*overflow:\s*visible\s*!important;/s);
        expect(themeCss).toMatch(/\.sm-active-store-btn\s*\{[^}]*overflow:\s*hidden;/s);

        expect(indicatorCss).toMatch(/\.sm-active-store-menu\s*\{[^}]*z-index:\s*1060\s*!important;/s);
        expect(indicatorCss).toMatch(/\.sm-active-store-menu\s*\{[^}]*top:\s*100%\s*!important;/s);
        expect(indicatorCss).toMatch(/\.sm-active-store-menu\s*\{[^}]*overflow-y:\s*auto;/s);
        expect(indicatorCss).toMatch(/@media\s*\(max-width:\s*575\.98px\)[\s\S]*\.sm-active-store-menu\s*\{[\s\S]*position:\s*fixed\s*!important;/);
    });

    test("clicking topbar toggle opens identical store list as sidebar, supports outside click & Escape, and marks active store", () => {
        const reduxStore = createTestReduxStore();
        apiConfig.get.mockResolvedValue({ data: { data: makeStoreList(1062) } });

        const { container } = render(
            <Provider store={reduxStore}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <MemoryRouter initialEntries={["/user/dashboard"]}>
                        <AsideMenu
                            asideConfig={[]}
                            frontSetting={reduxStore.getState().frontSetting}
                            isResponsiveMenu={false}
                            menuClick={() => {}}
                            menuIconClick={() => {}}
                            isMenuCollapse={false}
                        />
                        <ActiveStoreIndicator />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        const topbarToggle = document.getElementById("sm-active-store-toggle");
        const sidebarToggle = document.getElementById("store-dropdown");
        expect(topbarToggle).toBeInTheDocument();
        expect(sidebarToggle).toBeInTheDocument();

        expect(topbarToggle).toHaveTextContent("Lounge By Hishna");
        expect(sidebarToggle).toHaveTextContent("Lounge By Hishna");
        expect(topbarToggle).toHaveAttribute("aria-expanded", "false");

        // Open Topbar dropdown
        fireEvent.click(topbarToggle);
        expect(topbarToggle).toHaveAttribute("aria-expanded", "true");

        const topbarMenu = container.querySelector(".sm-active-store-menu");
        expect(topbarMenu).toBeInTheDocument();
        expect(topbarMenu).toHaveClass("show");

        // Same authorized stores in Topbar as Sidebar, inactive store filtered out
        const topbarItems = Array.from(topbarMenu.querySelectorAll(".sm-active-store-option"));
        expect(topbarItems).toHaveLength(2);
        expect(within(topbarMenu).getByText("Lounge By Hishna")).toBeInTheDocument();
        expect(within(topbarMenu).getByText("Hishna Agro Food")).toBeInTheDocument();
        expect(within(topbarMenu).queryByText("Suspended Outlet")).not.toBeInTheDocument();

        // Active indicator check on Lounge By Hishna only
        expect(topbarItems[0]).toHaveClass("is-active");
        expect(topbarItems[0]).toHaveAttribute("aria-current", "true");
        expect(within(topbarItems[0]).getByText("Active")).toBeInTheDocument();
        expect(topbarItems[1]).not.toHaveClass("is-active");

        // Open Sidebar dropdown and compare store names
        fireEvent.click(sidebarToggle);
        const sidebarMenu = container.querySelector(".sm-sidebar-store-menu");
        const sidebarNames = Array.from(sidebarMenu.querySelectorAll(".sm-sidebar-store-item-name")).map(
            (el) => el.textContent.trim()
        );
        expect(sidebarNames).toEqual(["Lounge By Hishna", "Hishna Agro Food"]);

        // Escape closes Topbar dropdown
        fireEvent.keyDown(topbarMenu, { key: "Escape", code: "Escape" });
        expect(topbarToggle).toHaveAttribute("aria-expanded", "false");
        expect(topbarMenu).not.toHaveClass("show");

        // Re-open, then click outside to close
        fireEvent.click(topbarToggle);
        expect(topbarToggle).toHaveAttribute("aria-expanded", "true");
        fireEvent.mouseDown(document.body);
        fireEvent.click(document.body);
        expect(topbarToggle).toHaveAttribute("aria-expanded", "false");
        expect(topbarMenu).not.toHaveClass("show");
    });

    test("selecting another store from Topbar calls change-store API and updates both Topbar and Sidebar immediately", async () => {
        const reduxStore = createTestReduxStore();

        apiConfig.post.mockResolvedValue({
            data: { success: true, message: "Active store changed successfully." },
        });
        apiConfig.get.mockImplementation((url) => {
            if (String(url).startsWith("stores")) {
                return Promise.resolve({ data: { data: makeStoreList(1063) } });
            }
            if (url === "front-setting") {
                return Promise.resolve({
                    data: {
                        data: {
                            value: {
                                company_name: "Hishna Agro Food",
                                city: "Chattogram",
                                country: "Bangladesh",
                            },
                        },
                    },
                });
            }
            if (url === "config") {
                return Promise.resolve({
                    data: {
                        data: {
                            roles: ["The Lounge by Hishna"],
                            permissions: [Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SALE],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        render(
            <Provider store={reduxStore}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <MemoryRouter initialEntries={["/user/dashboard"]}>
                        <AsideMenu
                            asideConfig={[]}
                            frontSetting={reduxStore.getState().frontSetting}
                            isResponsiveMenu={false}
                            menuClick={() => {}}
                            menuIconClick={() => {}}
                            isMenuCollapse={false}
                        />
                        <ActiveStoreIndicator />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        const topbarToggle = document.getElementById("sm-active-store-toggle");
        const sidebarToggle = document.getElementById("store-dropdown");
        expect(topbarToggle).toHaveTextContent("Lounge By Hishna");
        expect(sidebarToggle).toHaveTextContent("Lounge By Hishna");

        fireEvent.click(topbarToggle);
        const targetOption = within(document.querySelector(".sm-active-store-menu")).getByText(
            "Hishna Agro Food"
        );
        fireEvent.click(targetOption);

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("change-store/1063", {
                tenant_id: "tenant-1063",
                name: "Hishna Agro Food",
            });
        });

        await waitFor(() => {
            expect(document.getElementById("sm-active-store-toggle")).toHaveTextContent(
                "Hishna Agro Food"
            );
            expect(document.getElementById("store-dropdown")).toHaveTextContent(
                "Hishna Agro Food"
            );
        });

        expect(apiConfig.get).toHaveBeenCalledWith("stores?page[size]=0");
        expect(apiConfig.get).toHaveBeenCalledWith("front-setting");
        expect(apiConfig.get).toHaveBeenCalledWith("config");
        expect(document.getElementById("sm-active-store-toggle")).toHaveAttribute(
            "aria-expanded",
            "false"
        );
    });

    test("Dashboard refreshes scoped widgets immediately when active store changes in Redux", async () => {
        const reduxStore = createTestReduxStore();

        const { container } = render(
            <Provider store={reduxStore}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <MemoryRouter initialEntries={["/user/dashboard"]}>
                        <Dashboard />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        await waitFor(() => {
            expect(document.getElementById("sm-active-store-toggle")).toHaveTextContent(
                "Lounge By Hishna"
            );
        });

        const initialSummary = container.querySelector('[data-testid="dashboard-summary-widget"]');
        expect(initialSummary).toBeInTheDocument();

        apiConfig.get.mockImplementation((url) => {
            if (String(url).startsWith("stores")) {
                return Promise.resolve({ data: { data: makeStoreList(1063) } });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        reduxStore.dispatch({
            type: storeActionType.FETCH_STORE,
            payload: makeStoreList(1063),
        });

        await waitFor(() => {
            const updatedSummary = container.querySelector('[data-testid="dashboard-summary-widget"]');
            expect(updatedSummary).toBeInTheDocument();
            expect(updatedSummary).not.toBe(initialSummary);
            expect(document.getElementById("sm-active-store-toggle")).toHaveTextContent(
                "Hishna Agro Food"
            );
        });
    });

    test("handles empty stores on initial mount and renders cleanly when stores load later without hook-order error", async () => {
        const reduxStore = createTestReduxStore({ stores: [] });

        render(
            <Provider store={reduxStore}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <MemoryRouter initialEntries={["/user/dashboard"]}>
                        <ActiveStoreIndicator />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(document.getElementById("sm-active-store-toggle")).not.toBeInTheDocument();

        reduxStore.dispatch({
            type: storeActionType.FETCH_STORE,
            payload: makeStoreList(1062),
        });

        await waitFor(() => {
            expect(document.getElementById("sm-active-store-toggle")).toHaveTextContent(
                "Lounge By Hishna"
            );
        });
    });

    test("Superadmin does not render ActiveStoreIndicator", () => {
        const reduxStore = createTestReduxStore({
            loginUser: { roles: ROLES.SUPER_ADMIN },
        });

        render(
            <Provider store={reduxStore}>
                <IntlProvider locale="en" messages={messages} onError={() => {}}>
                    <MemoryRouter initialEntries={["/admin/dashboard"]}>
                        <ActiveStoreIndicator />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(document.getElementById("sm-active-store-toggle")).not.toBeInTheDocument();
    });
});
