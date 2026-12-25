import React from "react";
import { render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore, applyMiddleware } from "redux";
import thunk from "redux-thunk";
import { IntlProvider } from "react-intl";
import { MemoryRouter } from "react-router-dom";
import enMessages from "../locales/en.json";
import { Permissions, ROLES, Tokens } from "../constants";
import {
    hasPermissionAccess,
    isMenuEntryAllowed,
    prepareUserMenuRoutes,
    resolveDefaultWorkspacePath,
} from "../config/asideConfig";
import { extractAuthorizedQuickJumpItems } from "../components/header/QuickJumpSearch";
import MasterLayout from "../components/MasterLayout";
import AdminApp from "../AdminApp";
import apiConfig from "../config/apiConfig";
import { changeStore } from "../store/action/storeAction";
import * as subscriptionPortalAction from "../store/action/subscriptionPortalAction";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(() => Promise.resolve({ data: { success: true, data: [] } })),
    post: jest.fn(() => Promise.resolve({ data: { success: true, data: {} } })),
}));

jest.mock("../components/sidebar/asideDefault", () => ({ asideConfig }) => (
    <div
        data-testid="aside-default"
        data-names={JSON.stringify((asideConfig || []).map((item) => item.name))}
        data-sub-routes={JSON.stringify(
            (asideConfig || []).flatMap((item) =>
                Array.isArray(item.newRoute) ? item.newRoute.map((s) => s.to) : [item.to]
            )
        )}
    />
));

jest.mock("../components/sidebar/asideTopSubMenuItem", () => ({ asideConfig }) => (
    <div
        data-testid="aside-top-submenu"
        data-names={JSON.stringify((asideConfig || []).map((item) => item.name))}
    />
));

jest.mock("../components/header/Header", () => ({ newRoutes }) => (
    <div
        data-testid="header-mock"
        data-has-pos={String((newRoutes || []).some((r) => r.to === "/user/pos"))}
    />
));

jest.mock("../components/header/ActiveStoreIndicator", () => () => null);
jest.mock("../components/footer/Footer", () => () => null);
jest.mock("../components/navigation/ReportsSecondaryNav", () => () => <div data-testid="reports-nav" />);
jest.mock("../components/navigation/SettingsSecondaryNav", () => () => <div data-testid="settings-nav" />);
jest.mock("../components/subscription-portal/GlobalSubscriptionBanner", () => () => null);

jest.mock("../store/action/toastAction", () => ({
    addToast: (payload) => ({ type: "ADD_TOAST", payload }),
}));

jest.mock("../store/action/frontSettingAction", () => ({
    fetchFrontSetting: () => () => Promise.resolve(),
}));

jest.mock("../store/action/configAction", () => ({
    fetchConfig: () => () => Promise.resolve(),
}));

jest.mock("../store/action/dashboardPreferencesAction", () => ({
    fetchDashboardPreferences: () => () => Promise.resolve(),
}));

const FULL_ENTITLEMENTS = {
    pos_management: true,
    reports: true,
    emails_support: true,
    sms_support: true,
    inventory_management: true,
    adjustments: true,
    roles_permission: true,
    auth_settings: false,
    trial_settings: false,
};

describe("RBAC Sidebar, Route Authorization & Subscription Call Guards", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        window.localStorage.setItem(Tokens.ADMIN, "test-jwt-token");
        window.localStorage.setItem(Tokens.USER, "staff@stockmate.test");
    });

    afterEach(() => {
        window.localStorage.clear();
    });

    test("1. Account Owner retains store, payment-methods, subscription-portal, and backup-restore", () => {
        const ownerRoutes = prepareUserMenuRoutes(
            [
                Permissions.MANAGE_DASHBOARD,
                Permissions.MANAGE_PRODUCTS,
                Permissions.MANAGE_SETTING,
                Permissions.MANAGE_ROLES,
                Permissions.MANAGE_REPORTS,
                Permissions.MANAGE_POS_SCREEN,
            ],
            {
                is_expired: false,
                is_sub_user: false,
                is_account_owner: true,
                entitlements: FULL_ENTITLEMENTS,
            },
            { roles: ROLES.ADMIN }
        );

        const names = ownerRoutes.map((r) => r.name);
        expect(names).toContain("store");
        expect(names).toContain("subscription-portal");
        expect(names).toContain("roles");

        const settingsEntry = ownerRoutes.find((r) => r.name === "settings");
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/backup-restore")).toBe(true);
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/payment-methods")).toBe(true);
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/dual-screen-settings")).toBe(true);
    });

    test("2. POS Operator / Cashier sees only POS, Dashboard, Sales/Returns, Customers; hides Store, Roles, Expenses, Purchases, Settings, Subscription Portal", () => {
        const cashierPerms = [
            Permissions.VIEW_DASHBOARD,
            Permissions.VIEW_POS_SCREEN,
            Permissions.VIEW_PRODUCTS,
            Permissions.VIEW_CUSTOMERS,
            Permissions.CREATE_CUSTOMERS,
            Permissions.CREATE_SALES,
            Permissions.VIEW_SALES,
            Permissions.CREATE_SALE_RETURN,
            Permissions.VIEW_SALE_RETURN,
        ];

        const routes = prepareUserMenuRoutes(
            cashierPerms,
            {
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: FULL_ENTITLEMENTS,
            },
            { roles: "system_preset_pos_operator" }
        );

        const names = routes.map((r) => r.name);
        expect(names).toContain("dashboard");
        expect(names).toContain("pos");
        expect(names).toContain("sales");
        expect(names).toContain("Pepoles");
        expect(names).not.toContain("purchases");
        expect(names).not.toContain("expenses");
        expect(names).not.toContain("roles");
        expect(names).not.toContain("reports");
        expect(names).not.toContain("settings");
        expect(names).not.toContain("store");
        expect(names).not.toContain("payment-methods");
        expect(names).not.toContain("subscription-portal");
        expect(names).not.toContain("dual-screen-settings");
        expect(names).not.toContain("template");

        // People menu works with only customer permissions (fixes JS || short-circuit bug) and hides Suppliers/Users
        const people = routes.find((r) => r.name === "Pepoles");
        expect(people.to).toBe("/user/customers");
        expect(people.newRoute.map((s) => s.to)).toEqual(["/user/customers"]);

        // Products hides Print Barcode when user only holds view_products
        const products = routes.find((r) => r.name === "products");
        expect(products.newRoute.map((s) => s.to)).toEqual(["/user/products"]);

        // QuickJumpSearch never leaks restricted routes
        const quickJumpPaths = extractAuthorizedQuickJumpItems(routes).map((item) => item.to);
        expect(quickJumpPaths).not.toContain("/user/store");
        expect(quickJumpPaths).not.toContain("/user/payment-methods");
        expect(quickJumpPaths).not.toContain("/user/manage-subscription/portal");
        expect(quickJumpPaths).not.toContain("/user/roles");
    });

    test("3. Accountant sees only permitted Sales, Purchases, Expenses, Reports (without Admin Settings, Roles, Adjustments, POS, Store)", () => {
        const accountantPerms = [
            Permissions.VIEW_DASHBOARD,
            Permissions.VIEW_SALES,
            Permissions.VIEW_PURCHASES,
            Permissions.VIEW_EXPENSES,
            Permissions.VIEW_EXPENSE_CATEGORIES,
            Permissions.VIEW_OPERATIONAL_REPORTS,
            Permissions.VIEW_SALES_REPORTS,
            Permissions.VIEW_COST_MARGIN_REPORTS,
            Permissions.VIEW_PROFIT_LOSS_REPORTS,
            Permissions.EXPORT_CUSTOM_REPORTS,
        ];

        const routes = prepareUserMenuRoutes(
            accountantPerms,
            {
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: FULL_ENTITLEMENTS,
            },
            { roles: "system_preset_accountant" }
        );

        const names = routes.map((r) => r.name);
        expect(names).toContain("dashboard");
        expect(names).toContain("sales");
        expect(names).toContain("purchases");
        expect(names).toContain("expenses");
        expect(names).toContain("reports");
        expect(names).not.toContain("pos");
        expect(names).not.toContain("adjustments");
        expect(names).not.toContain("roles");
        expect(names).not.toContain("settings");
        expect(names).not.toContain("store");
        expect(names).not.toContain("payment-methods");
        expect(names).not.toContain("subscription-portal");

        const reports = routes.find((r) => r.name === "reports");
        expect(reports.newRoute.map((s) => s.to)).toContain("/user/report/report-sale");
        expect(reports.newRoute.map((s) => s.to)).toContain("/user/report/custom-builder");
    });

    test("4. Sub-user with only Sales Report custom permission (Asif scenario) hides all other modules cleanly", () => {
        const asifPerms = [Permissions.VIEW_SALES_REPORTS];
        const routes = prepareUserMenuRoutes(
            asifPerms,
            {
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: FULL_ENTITLEMENTS,
            },
            { roles: "asif_custom_role" }
        );

        expect(routes.map((r) => r.name)).toEqual(["notifications", "reports"]);
        const reports = routes.find((r) => r.name === "reports");
        expect(reports.newRoute.map((s) => s.to)).toEqual([
            "/user/report/report-sale",
            "/user/report/register",
        ]);
        expect(reports.to).toBe("/user/report/report-sale");
    });

    test("5. Delegated Store Admin (system_preset_admin sub-user) sees manage_setting items EXCEPT Account-Owner-only Store, Payment Methods, Subscription Portal, and Backup", () => {
        const delegatedAdminPerms = [
            Permissions.MANAGE_DASHBOARD,
            Permissions.MANAGE_SETTING,
            Permissions.MANAGE_ROLES,
            Permissions.MANAGE_USERS,
        ];
        const routes = prepareUserMenuRoutes(
            delegatedAdminPerms,
            {
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: FULL_ENTITLEMENTS,
            },
            { roles: "system_preset_admin" }
        );

        const names = routes.map((r) => r.name);
        expect(names).toContain("settings");
        expect(names).toContain("roles");
        expect(names).not.toContain("store");
        expect(names).not.toContain("subscription-portal");

        const settingsEntry = routes.find((r) => r.name === "settings");
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/dual-screen-settings")).toBe(true);
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/payment-methods")).toBe(false);
        expect(settingsEntry.newRoute.some((s) => s.to === "/user/backup-restore")).toBe(false);
    });

    test("6. Plan feature gating hides pos_management and reports when disabled on plan", () => {
        const routes = prepareUserMenuRoutes(
            [
                Permissions.VIEW_DASHBOARD,
                Permissions.VIEW_POS_SCREEN,
                Permissions.VIEW_SALES_REPORTS,
                Permissions.VIEW_PRODUCTS,
            ],
            {
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: {
                    ...FULL_ENTITLEMENTS,
                    pos_management: false,
                    reports: false,
                },
            },
            { roles: "system_preset_manager" }
        );

        const names = routes.map((r) => r.name);
        expect(names).toContain("products");
        expect(names).not.toContain("pos");
        expect(names).not.toContain("reports");
    });

    test("7. MasterLayout NEVER calls /api/account/subscription for sub-users, preventing false 'Only Account Owners...' error toast", async () => {
        const subSpy = jest.spyOn(subscriptionPortalAction, "fetchPortalSubscription");

        const subUserStore = createStore(() => ({
            permissions: [],
            settings: {},
            frontSetting: { value: {} },
            config: [Permissions.VIEW_SALES_REPORTS],
            allConfigData: {
                has_role: true,
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: FULL_ENTITLEMENTS,
            },
            loginUser: { roles: "system_preset_pos_operator" },
            subscriptionPortal: { subscription: null },
        }));

        render(
            <Provider store={subUserStore}>
                <MemoryRouter initialEntries={["/user/report/report-sale"]}>
                    <MasterLayout>
                        <div>Sales Report</div>
                    </MasterLayout>
                </MemoryRouter>
            </Provider>
        );

        await waitFor(() => {
            expect(screen.getByText("Sales Report")).toBeInTheDocument();
        });

        expect(subSpy).not.toHaveBeenCalled();
        expect(apiConfig.get).not.toHaveBeenCalledWith("account/subscription");
        subSpy.mockRestore();
    });

    test("8. Store switching via changeStore NEVER calls fetchPortalSubscription or fetchPortalUsage for sub-users, only for Account Owner", async () => {
        const runSwitch = async (isOwner) => {
            const subSpy = jest.fn(() => () => Promise.resolve());
            const store = createStore(
                () => ({
                    loginUser: { roles: isOwner ? ROLES.ADMIN : "system_preset_manager" },
                    allConfigData: {
                        is_sub_user: !isOwner,
                        is_account_owner: isOwner,
                    },
                }),
                applyMiddleware(thunk)
            );
            apiConfig.get.mockResolvedValue({ data: { success: true, data: [] } });
            apiConfig.post.mockResolvedValueOnce({ data: { success: true } });
            await store.dispatch(changeStore(475, { id: 475, attributes: { name: "Branch 2" } }));
            return subSpy;
        };

        await runSwitch(false);
        expect(apiConfig.get).not.toHaveBeenCalledWith("account/subscription");
        expect(apiConfig.get).not.toHaveBeenCalledWith("account/subscription/usage");

        jest.clearAllMocks();
        await runSwitch(true);
        expect(apiConfig.get).toHaveBeenCalledWith("account/subscription");
        expect(apiConfig.get).toHaveBeenCalledWith("account/subscription/usage");
    });

    test("9. Direct navigation to unauthorized URL renders 403 Restricted Route with safe workspace fallback", () => {
        const cashierStore = createStore(() => ({
            allConfigData: {
                has_role: true,
                roles: ["system_preset_pos_operator"],
                is_expired: false,
                is_sub_user: true,
                is_account_owner: false,
                entitlements: FULL_ENTITLEMENTS,
            },
            loginUser: { roles: "system_preset_pos_operator", has_role: true },
        }));

        render(
            <Provider store={cashierStore}>
                <MemoryRouter initialEntries={["/user/roles"]}>
                    <IntlProvider locale="en" messages={enMessages}>
                        <AdminApp config={[Permissions.VIEW_POS_SCREEN, Permissions.VIEW_SALES]} />
                    </IntlProvider>
                </MemoryRouter>
            </Provider>
        );

        expect(screen.getByTestId("pending-role-assignment-page")).toBeInTheDocument();
        expect(screen.getByText("403 • Restricted Route")).toBeInTheDocument();
        expect(screen.getByText("Go to Allowed Workspace")).toBeInTheDocument();
    });

    test("10. hasPermissionAccess handles string, array, empty, and undefined safely", () => {
        expect(hasPermissionAccess("", [])).toBe(true);
        expect(hasPermissionAccess([Permissions.VIEW_PRODUCTS, Permissions.MANAGE_PRODUCTS], [Permissions.VIEW_PRODUCTS])).toBe(true);
        expect(hasPermissionAccess([Permissions.VIEW_ROLES, Permissions.MANAGE_ROLES], [Permissions.VIEW_PRODUCTS])).toBe(false);
        expect(isMenuEntryAllowed(null, [], {}, {})).toBe(false);
    });

    test("11. resolveDefaultWorkspacePath routes granular roles and limited custom roles to valid routes", () => {
        expect(
            resolveDefaultWorkspacePath(
                [Permissions.VIEW_DASHBOARD, Permissions.VIEW_POS_SCREEN],
                { is_sub_user: true, entitlements: FULL_ENTITLEMENTS },
                { roles: "system_preset_pos_operator" }
            )
        ).toBe("/user/dashboard");

        expect(
            resolveDefaultWorkspacePath(
                [Permissions.VIEW_POS_SCREEN],
                { is_sub_user: true, entitlements: FULL_ENTITLEMENTS },
                { roles: "system_preset_pos_operator" }
            )
        ).toBe("/user/pos");

        expect(
            resolveDefaultWorkspacePath(
                [Permissions.VIEW_SALES_REPORTS],
                { is_sub_user: true, entitlements: FULL_ENTITLEMENTS },
                { roles: "asif_custom" }
            )
        ).toBe("/user/report/report-sale");

        expect(
            resolveDefaultWorkspacePath(
                [],
                { has_role: false, is_sub_user: true },
                { roles: "no_role", has_role: false }
            )
        ).toBe("/user/access-pending");
    });
});
