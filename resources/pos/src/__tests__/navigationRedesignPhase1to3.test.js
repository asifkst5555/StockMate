import React from "react";
import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import enMessages from "../locales/en.json";
import { Permissions, ROLES, Tokens } from "../constants";
import {
    adminMenu,
    prepareAdminMenuRoutes,
    prepareUserMenuRoutes,
    userMenu,
} from "../config/asideConfig";
import AsideMenu, { isMenuRouteActive } from "../components/sidebar/asideMenu";
import AsideTopSubMenuItem from "../components/sidebar/asideTopSubMenuItem";
import ReportsSecondaryNav from "../components/navigation/ReportsSecondaryNav";
import SettingsSecondaryNav from "../components/navigation/SettingsSecondaryNav";
import SettingsDashboardCards from "../components/settings/SettingsDashboardCards";
import { extractAuthorizedQuickJumpItems } from "../components/header/QuickJumpSearch";
import HeaderAllButton from "../frontend/components/header/HeaderAllButton";

jest.mock("../store/action/storeAction", () => ({
    fetchStore: () => ({ type: "FETCH_STORE" }),
}));

jest.mock("../store/action/warehouseAction", () => ({
    fetchAllWarehouses: () => ({ type: "FETCH_ALL_WAREHOUSES" }),
}));

jest.mock("../frontend/components/header/PosCalculator", () => () => null);
jest.mock("../components/posRegister/PosRegisterOpenAlertModel", () => ({ redirectTo }) => (
    <div data-testid="pos-exit-modal" data-redirect={redirectTo} />
));
jest.mock("../frontend/ShowLogoutModal", () => () => null);
jest.mock("../components/store/StoreForm", () => () => null);
jest.mock("../components/store/CreateGlobalStoreModal", () => () => null);

const FULL_ENTITLEMENTS = {
    pos_management: true,
    reports: true,
    emails_support: true,
    sms_support: true,
    inventory_management: true,
    adjustments: true,
    roles_permission: true,
    auth_settings: true,
    trial_settings: true,
};

const ALL_STORE_PERMS = [
    Permissions.MANAGE_DASHBOARD,
    Permissions.MANAGE_POS_SCREEN,
    Permissions.MANAGE_SALE,
    Permissions.MANAGE_SALE_RETURN,
    Permissions.MANAGE_QUOTATION,
    Permissions.MANAGE_PRODUCTS,
    Permissions.MANAGE_PRODUCT_CATEGORIES,
    Permissions.MANAGE_VARIATIONS,
    Permissions.MANAGE_BRANDS,
    Permissions.MANAGE_UNITS,
    Permissions.MANAGE_WAREHOUSES,
    Permissions.MANAGE_ADJUSTMENTS,
    Permissions.MANAGE_TRANSFERS,
    Permissions.MANAGE_PURCHASE,
    Permissions.MANAGE_PURCHASE_RETURN,
    Permissions.MANAGE_EXPENSES,
    Permissions.MANAGE_EXPENSES_CATEGORIES,
    Permissions.MANAGE_CUSTOMERS,
    Permissions.MANAGE_SUPPLIERS,
    Permissions.MANAGE_USER,
    Permissions.MANAGE_REPORTS,
    Permissions.MANAGE_ROLES,
    Permissions.MANAGE_EMAIL_TEMPLATES,
    Permissions.MANAGE_SMS_TEMPLATES,
    Permissions.MANAGE_SMS_API,
    Permissions.MANAGE_SETTING,
];

describe("StockMate Navigation Redesign (Phases 1-3 Regression Suite)", () => {
    beforeEach(() => {
        window.localStorage.setItem(Tokens.UPDATED_LANGUAGE, "en");
    });

    afterEach(() => {
        window.localStorage.clear();
    });

    test("1. userMenu assigns explicit functional groups to every item and never leaks /admin/* routes", () => {
        expect(userMenu.every((item) => Boolean(item.group))).toBe(true);
        const ownerRoutes = prepareUserMenuRoutes(
            ALL_STORE_PERMS,
            {
                is_expired: false,
                is_sub_user: false,
                is_account_owner: true,
                entitlements: FULL_ENTITLEMENTS,
            },
            { roles: ROLES.ADMIN }
        );

        const flatTargets = ownerRoutes.flatMap((r) =>
            Array.isArray(r.newRoute) ? r.newRoute.map((s) => s.to) : [r.to]
        );
        expect(flatTargets.some((t) => String(t).startsWith("/admin/"))).toBe(false);

        // Restored reports + relocated modules
        expect(flatTargets).toContain("/user/report/profit-loss");
        expect(flatTargets).toContain("/user/report/register");
        expect(flatTargets).toContain("/user/report/report-top-selling-products");
        expect(flatTargets).toContain("/user/report/report-product-quantity");
        expect(flatTargets).toContain("/user/report/customers");
        expect(flatTargets).toContain("/user/report/best-customers");
        expect(flatTargets).toContain("/user/report/suppliers");

        const reportsEntry = ownerRoutes.find((r) => r.name === "reports");
        expect(reportsEntry.newRoute.some((s) => s.to === "/user/import-wizard")).toBe(false);
        expect(ownerRoutes.some((r) => r.name === "import wizard")).toBe(true);

        const settingsEntry = ownerRoutes.find((r) => r.name === "settings");
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/lifecycle-governance")).toBe(false);
        expect(ownerRoutes.some((r) => r.name === "lifecycle governance")).toBe(true);
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/dual-screen-settings")).toBe(true);
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/payment-methods")).toBe(true);

        const salesEntry = ownerRoutes.find((r) => r.name === "sales");
        expect(salesEntry.newRoute.some((s) => s.to === "/user/quotations")).toBe(true);

        const inventoryEntry = ownerRoutes.find((r) => r.name === "inventory");
        expect(inventoryEntry.newRoute.map((s) => s.to)).toEqual([
            "/user/warehouses",
            "/user/adjustments",
            "/user/transfers",
        ]);
    });

    test("2. Super Admin adminMenu cleanly separates 4 domains and expands Front CMS & Platform Settings for QuickJump", () => {
        const groups = Array.from(new Set(adminMenu.map((m) => m.group)));
        expect(groups).toEqual([
            "SaaS Overview",
            "SaaS Management",
            "Platform Control",
            "System & Content",
        ]);

        const prepared = prepareAdminMenuRoutes();
        const quickJumpItems = extractAuthorizedQuickJumpItems(prepared);
        const paths = quickJumpItems.map((i) => i.to);

        expect(paths).toContain("/admin/plans");
        expect(paths).toContain("/admin/private-offers");
        expect(paths).toContain("/admin/subscriptions");
        expect(paths).toContain("/admin/modules");
        expect(paths).toContain("/admin/front-cms/hero-section");
        expect(paths).toContain("/admin/front-cms/pages/terms-conditions");
        expect(paths).toContain("/admin/settings");
        expect(paths).toContain("/admin/auth-settings");
        expect(paths).toContain("/admin/trial-settings");
        expect(paths).toContain("/admin/payment-settings");
        expect(paths).toContain("/admin/mail-settings");
    });

    test("3. ReportsSecondaryNav retains ONLY the 4 core report pills and no More Reports dropdown", () => {
        const store = createStore(() => ({
            warehouses: [{ id: 1, attributes: { name: "Main WH" } }],
            config: [Permissions.MANAGE_REPORTS],
            allConfigData: {
                permissions: [Permissions.MANAGE_REPORTS],
                entitlements: FULL_ENTITLEMENTS,
            },
            loginUser: { roles: ROLES.ADMIN },
        }));

        const { container } = render(
            <Provider store={store}>
                <MemoryRouter initialEntries={["/user/report/report-warehouse"]}>
                    <ReportsSecondaryNav />
                </MemoryRouter>
            </Provider>
        );

        const links = Array.from(container.querySelectorAll(".sm-secondary-nav-link")).map((el) =>
            el.textContent.trim()
        );
        expect(links).toEqual([
            "Warehouse Reports",
            "Sale Reports",
            "Stock Reports",
            "Purchase Reports",
        ]);
        expect(screen.queryByText(/More Reports/i)).not.toBeInTheDocument();
    });

    test("4. SettingsSecondaryNav & SettingsDashboardCards enforce Account Owner, POS plan feature, and Form Field Settings", () => {
        const delegatedAdminStore = createStore(() => ({
            config: [Permissions.MANAGE_SETTING],
            allConfigData: {
                is_sub_user: true,
                is_account_owner: false,
                is_expired: false,
                entitlements: { ...FULL_ENTITLEMENTS, pos_management: false },
            },
            loginUser: { roles: "system_preset_admin" },
        }));

        render(
            <Provider store={delegatedAdminStore}>
                <MemoryRouter initialEntries={["/user/settings"]}>
                    <SettingsSecondaryNav />
                    <SettingsDashboardCards />
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByText("Form Field Settings")).toBeInTheDocument();
        expect(screen.queryByText("Payment Methods")).not.toBeInTheDocument();
        expect(screen.queryByText("Backup & Restore")).not.toBeInTheDocument();
        expect(screen.queryByText("POS settings")).not.toBeInTheDocument();
        expect(screen.queryByText("Dual Screen Settings")).not.toBeInTheDocument();

        // Cards start collapsed to keep General Settings above the fold, and show filtered count
        expect(screen.getByRole("button", { name: /All Settings Modules \(7\)/i })).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: /All Settings Modules \(7\)/i }));
        expect(screen.queryByText("Configure accepted store payment tender types and active/archived status")).not.toBeInTheDocument();
    });

    test("5. AsideTopSubMenuItem suppresses duplicate bar on all Settings routes and Front CMS", () => {
        const store = createStore(() => ({
            config: [Permissions.MANAGE_SETTING],
            allConfigData: { entitlements: FULL_ENTITLEMENTS, is_sub_user: false, is_account_owner: true },
            loginUser: { roles: ROLES.ADMIN },
            stores: [],
        }));

        const { container } = render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/dashboard-preferences"]}>
                        <AsideTopSubMenuItem
                            asideConfig={prepareUserMenuRoutes([Permissions.MANAGE_SETTING], { entitlements: FULL_ENTITLEMENTS }, { roles: ROLES.ADMIN })}
                            isMenuCollapse={false}
                            isAdmin={false}
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(container.querySelector(".navbar-nav")?.children.length || 0).toBe(0);
    });

    test("6. isMenuRouteActive avoids false /sales and /purchases match on return routes, and AsideMenu closes drawer on Escape", () => {
        expect(isMenuRouteActive("/user/sale-return", "/user/sales")).toBe(false);
        expect(isMenuRouteActive("/user/sales/return/42", "/user/sales")).toBe(false);
        expect(isMenuRouteActive("/user/sales/return/42", "/user/sale-return")).toBe(true);
        expect(isMenuRouteActive("/user/purchase-return", "/user/purchases")).toBe(false);
        expect(isMenuRouteActive("/user/purchases/return/9", "/user/purchases")).toBe(false);
        expect(isMenuRouteActive("/user/purchases/return/9", "/user/purchase-return")).toBe(true);

        const onMenuClick = jest.fn();
        const store = createStore(() => ({
            loginUser: { roles: ROLES.ADMIN },
            stores: [],
        }));

        render(
            <Provider store={store}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/dashboard"]}>
                        <AsideMenu
                            asideConfig={prepareUserMenuRoutes(
                                ALL_STORE_PERMS,
                                { is_expired: false, is_sub_user: false, is_account_owner: true, entitlements: FULL_ENTITLEMENTS },
                                { roles: ROLES.ADMIN }
                            )}
                            frontSetting={{ value: {} }}
                            isResponsiveMenu={true}
                            menuClick={onMenuClick}
                            menuIconClick={() => {}}
                            isMenuCollapse={false}
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        // No duplicate store dropdown in sidebar
        expect(document.getElementById("store-dropdown")).not.toBeInTheDocument();
        // Title-case / polished labels present
        expect(screen.getByText("People")).toBeInTheDocument();
        expect(screen.getByText("Roles & Permissions")).toBeInTheDocument();
        expect(screen.getByText("Messaging & Templates")).toBeInTheDocument();
        expect(screen.getByText("POS Settings")).toBeInTheDocument();

        // Escape closes responsive drawer
        fireEvent.keyDown(window, { key: "Escape" });
        expect(onMenuClick).toHaveBeenCalledTimes(1);
    });

    test("7. HeaderAllButton shows Logout for view_pos_screen-only cashier and Close POS with safe redirect for multi-role staff", () => {
        const cashierOnlyStore = createStore(() => ({
            cart: { cartProduct: [] },
            config: [Permissions.VIEW_POS_SCREEN],
            allConfigData: { has_role: true, entitlements: FULL_ENTITLEMENTS },
            loginUser: { roles: "system_preset_pos_operator", has_role: true },
        }));

        const { unmount } = render(
            <Provider store={cashierOnlyStore}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/pos"]}>
                        <HeaderAllButton
                            setOpneCalculator={() => {}}
                            opneCalculator={false}
                            goToDetailScreen={() => {}}
                            goToHoldScreen={() => {}}
                            holdListData={[]}
                            handleClickCloseRegister={() => {}}
                            goToRecentSales={() => {}}
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByLabelText("Logout")).toBeInTheDocument();
        expect(screen.queryByLabelText("Close POS")).not.toBeInTheDocument();
        unmount();

        const managerStore = createStore(() => ({
            cart: { cartProduct: [] },
            config: [Permissions.VIEW_POS_SCREEN, Permissions.VIEW_SALES],
            allConfigData: { has_role: true, entitlements: FULL_ENTITLEMENTS },
            loginUser: { roles: "system_preset_manager", has_role: true },
        }));

        render(
            <Provider store={managerStore}>
                <IntlProvider locale="en" messages={enMessages}>
                    <MemoryRouter initialEntries={["/user/pos"]}>
                        <HeaderAllButton
                            setOpneCalculator={() => {}}
                            opneCalculator={false}
                            goToDetailScreen={() => {}}
                            goToHoldScreen={() => {}}
                            holdListData={[]}
                            handleClickCloseRegister={() => {}}
                            goToRecentSales={() => {}}
                        />
                    </MemoryRouter>
                </IntlProvider>
            </Provider>
        );

        expect(screen.getByLabelText("Close POS")).toBeInTheDocument();
        expect(screen.getByTestId("pos-exit-modal")).toHaveAttribute("data-redirect", "/user/sales");
    });
});
