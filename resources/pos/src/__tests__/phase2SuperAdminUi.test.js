import React from "react";
import { render, screen, waitFor, fireEvent } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { MemoryRouter } from "react-router-dom";
import { IntlProvider } from "react-intl";
import fs from "fs";
import path from "path";

import ModuleRegistry from "../components/admin/modules/ModuleRegistry";
import FeaturesRegistry from "../components/admin/modules/FeaturesRegistry";
import TenantEntitlements from "../components/admin/modules/TenantEntitlements";
import ThemedSelect from "../shared/select/ThemedSelect";
import ThemedConfirmModal from "../shared/components/ThemedConfirmModal";
import * as saasApi from "../components/admin/modules/saasRegistryApi";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);

const mockStore = {
    getState: () => ({}),
    subscribe: () => () => {},
    dispatch: jest.fn(),
};

const wrap = (ui) => (
    <Provider store={mockStore}>
        <IntlProvider locale="en" messages={{}}>
            <MemoryRouter>{ui}</MemoryRouter>
        </IntlProvider>
    </Provider>
);

describe("Phase 2 Super Admin UI & Design System", () => {
    beforeEach(() => {
        jest.restoreAllMocks();
    });

    test("asideConfig exposes Phase 2 Super Admin routes and avoids duplicate Subscriptions name", () => {
        const asidePath = path.resolve(__dirname, "../config/asideConfig.js");
        const content = fs.readFileSync(asidePath, "utf8");

        expect(content).toContain('"/admin/modules"');
        expect(content).toContain('"/admin/features"');
        expect(content).toContain('"/admin/tenant-entitlements"');
        expect(content).toContain('"/admin/auth-settings"');
        expect(content).toContain('"/admin/trial-settings"');
        expect(content).toContain('name: "Transactions"');
        expect(content).toContain('name: "Modules & Entitlements"');
        expect(content).toContain('group: "Platform Control"');
    });

    test("AdminDashboard uses StockMate Orange KPI classes instead of legacy blue/purple gradients", () => {
        const dashPath = path.resolve(__dirname, "../components/admin/dashboard/AdminDashboard.jsx");
        const content = fs.readFileSync(dashPath, "utf8");

        expect(content).toContain("sm-sadmin-kpi-primary");
        expect(content).toContain("sm-sadmin-kpi-slate");
        expect(content).toContain("sm-sadmin-kpi-amber");
        expect(content).toContain("sm-sadmin-kpi-emerald");
        expect(content).toContain("sm-sadmin-date-badge");
        expect(content).not.toContain("widget-gradient-blue");
        expect(content).not.toContain("widget-gradient-purple");
        expect(content).not.toContain("bg-light-info");
    });

    test("ModuleRegistry renders modules, disables active core toggle, and filters by search", async () => {
        jest.spyOn(saasApi, "fetchSaasModules").mockResolvedValue({
            data: {
                data: [
                    {
                        id: 1,
                        key: "core_pos",
                        name: "Core POS & Sales",
                        category: "core",
                        is_core: true,
                        is_active: true,
                        features: [{ id: 10 }],
                    },
                    {
                        id: 2,
                        key: "reports_analytics",
                        name: "Reports & Analytics",
                        category: "analytics",
                        is_core: false,
                        is_active: true,
                        features: [{ id: 11 }],
                    },
                ],
            },
        });

        render(wrap(<ModuleRegistry />));

        await waitFor(() => {
            expect(screen.getByText("Core POS & Sales")).toBeInTheDocument();
            expect(screen.getByText("Reports & Analytics")).toBeInTheDocument();
        });

        const coreToggle = document.getElementById("module-toggle-1");
        const optionalToggle = document.getElementById("module-toggle-2");
        expect(coreToggle).toBeDisabled();
        expect(optionalToggle).not.toBeDisabled();

        fireEvent.change(screen.getByPlaceholderText(/Search modules/i), {
            target: { value: "Reports" },
        });
        expect(screen.queryByText("Core POS & Sales")).not.toBeInTheDocument();
        expect(screen.getByText("Reports & Analytics")).toBeInTheDocument();
    });

    test("FeaturesRegistry renders dependencies and TenantEntitlements renders overrides & audit logs", async () => {
        jest.spyOn(saasApi, "fetchSaasFeatures").mockResolvedValue({
            data: {
                data: [
                    {
                        id: 10,
                        module_id: 1,
                        key: "adjustments",
                        name: "Stock Adjustments",
                        legacy_plan_feature_column: "adjustments",
                        is_active: true,
                        module: { id: 1, name: "Inventory" },
                        dependencies: [{ id: 9, name: "Inventory Management" }],
                    },
                ],
            },
        });
        jest.spyOn(saasApi, "fetchSaasModules").mockResolvedValue({
            data: { data: [{ id: 1, name: "Inventory" }] },
        });

        render(wrap(<FeaturesRegistry />));
        await waitFor(() => {
            expect(screen.getByText("Stock Adjustments")).toBeInTheDocument();
            expect(screen.getByText("Inventory Management")).toBeInTheDocument();
        });

        jest.spyOn(saasApi, "fetchTenantEntitlements").mockResolvedValue({
            data: {
                data: {
                    overrides: [
                        {
                            id: 5,
                            owner_user_id: 2,
                            tenant_id: "1062",
                            override_mode: "enable",
                            reason: "Pilot store",
                            owner: { first_name: "Hishna", last_name: "Admin", email: "h@test.local" },
                            feature: { key: "reports", name: "Reports" },
                        },
                    ],
                    owners: [{ id: 2, first_name: "Hishna", last_name: "Admin", email: "h@test.local" }],
                    stores: [{ id: 1, name: "Lounge", tenant_id: "1062", user_id: 2 }],
                },
            },
        });
        jest.spyOn(saasApi, "fetchEntitlementAuditLogs").mockResolvedValue({
            data: {
                data: {
                    data: [
                        {
                            id: 1,
                            action: "override_upserted",
                            target_type: "tenant_entitlement_override",
                            target_id: "5",
                            actor_user_id: 1,
                            created_at: "2026-12-05T00:00:00Z",
                        },
                    ],
                },
            },
        });

        render(wrap(<TenantEntitlements />));
        await waitFor(() => {
            expect(screen.getByText("Pilot store")).toBeInTheDocument();
            expect(screen.getByText("override_upserted")).toBeInTheDocument();
        });
    });

    test("ThemedSelect renders StockMate orange dropdown and triggers primitive onChange", () => {
        const handleChange = jest.fn();
        render(
            <ThemedSelect
                inputId="test-themed-select"
                value="active"
                onChange={handleChange}
                options={[
                    { value: "active", label: "Active" },
                    { value: "trial", label: "Trial" },
                ]}
            />
        );

        expect(screen.getByText("Active")).toBeInTheDocument();
        const combobox = screen.getByRole("combobox");
        fireEvent.keyDown(combobox, { key: "ArrowDown" });
        fireEvent.click(screen.getByText("Trial"));
        expect(handleChange).toHaveBeenCalledWith("trial", { value: "trial", label: "Trial" });
    });

    test("ThemedConfirmModal renders themed confirmation dialog and handles confirm/cancel", () => {
        const onConfirm = jest.fn();
        const onHide = jest.fn();
        render(
            <ThemedConfirmModal
                show
                onHide={onHide}
                onConfirm={onConfirm}
                title="Remove Override"
                message="Confirm removal?"
                confirmLabel="Remove"
                cancelLabel="Keep"
            />
        );

        expect(screen.getByText("Remove Override")).toBeInTheDocument();
        expect(screen.getByText("Confirm removal?")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: "Remove" }));
        expect(onConfirm).toHaveBeenCalledTimes(1);
        fireEvent.click(screen.getByRole("button", { name: "Keep" }));
        expect(onHide).toHaveBeenCalledTimes(1);
    });
});
