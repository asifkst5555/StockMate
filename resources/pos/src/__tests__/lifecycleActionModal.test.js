import React from "react";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import { createStore } from "redux";
import apiConfig from "../config/apiConfig";
import LifecycleActionModal from "../shared/lifecycle/LifecycleActionModal";
import LifecycleStatusBadge from "../shared/lifecycle/LifecycleStatusBadge";
import LifecycleAuditViewer from "../shared/lifecycle/LifecycleAuditViewer";
import { MemoryRouter } from "react-router-dom";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    delete: jest.fn(),
}));

jest.mock("../store/action/toastAction", () => ({
    addToast: (payload) => ({ type: "ADD_TOAST", payload }),
}));

jest.mock("../store/action/updateBrand", () => ({
    callFetchDataApi: (flag) => ({ type: "CALL_FETCH_DATA_API", payload: flag }),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="mock-master-layout">{children}</div>
));

function makeStore(permissions = []) {
    const dispatched = [];
    const store = createStore((state = { allConfigData: { permissions } }, action) => {
        dispatched.push(action);
        return state;
    });
    return { store, dispatched };
}

describe("Data Lifecycle UX Components", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("inspects blocked product, displays dependency summary, and archives instead", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    can_delete: false,
                    can_archive: true,
                    can_restore: false,
                    recommended_action: "archive",
                    blocking_reason: "This product has 4 historical sale lines.",
                    stock_summary: { total_quantity: 12, warehouse_count: 1 },
                    dependencies: [
                        { type: "sales", label: "Sale Items", count: 4 },
                    ],
                },
            },
        });
        apiConfig.post.mockResolvedValueOnce({
            data: {
                success: true,
                message: "Product archived successfully.",
            },
        });

        const onHide = jest.fn();
        const { store, dispatched } = makeStore(["archive_products"]);

        render(
            <Provider store={store}>
                <LifecycleActionModal
                    show={true}
                    onHide={onHide}
                    entityType="product"
                    entityLabel="Product"
                    record={{ id: 10, name: "Blue Shirt", is_active: true }}
                    deleteUrl="/products/10"
                    mode="master"
                />
            </Provider>
        );

        expect(await screen.findByTestId("dependency-summary")).toBeInTheDocument();
        expect(screen.getByText(/4 historical sale lines/i)).toBeInTheDocument();
        expect(screen.getByText(/Sale Items/i)).toBeInTheDocument();
        expect(screen.queryByRole("button", { name: /Permanent Delete/i })).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Archive Instead/i }));
        fireEvent.change(screen.getByLabelText(/Archive Reason/i), {
            target: { value: "Discontinued item" },
        });
        fireEvent.click(screen.getByRole("button", { name: /Confirm Archive/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "/lifecycle/product/10/archive",
                { reason: "Discontinued item" }
            );
        });
        expect(onHide).toHaveBeenCalled();
        expect(dispatched.some((a) => a.type === "CALL_FETCH_DATA_API" && a.payload === true)).toBe(true);
    });

    test("allows safe permanent deletion when unreferenced", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    can_delete: true,
                    can_archive: true,
                    dependencies: [],
                },
            },
        });
        apiConfig.delete.mockResolvedValueOnce({
            data: { success: true, message: "Product deleted successfully" },
        });

        const onHide = jest.fn();
        const { store } = makeStore(["delete_products"]);

        render(
            <Provider store={store}>
                <LifecycleActionModal
                    show={true}
                    onHide={onHide}
                    entityType="product"
                    entityLabel="Product"
                    record={{ id: 11, name: "Unused Sample" }}
                    deleteUrl="/products/11"
                    mode="master"
                />
            </Provider>
        );

        fireEvent.click(await screen.findByRole("button", { name: /Permanent Delete/i }));
        fireEvent.click(await screen.findByRole("button", { name: /Yes, Delete Permanently/i }));

        await waitFor(() => {
            expect(apiConfig.delete).toHaveBeenCalledWith("/products/11");
        });
        expect(onHide).toHaveBeenCalled();
    });

    test("supports restoring an archived record", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    can_delete: false,
                    can_archive: false,
                    can_restore: true,
                    dependencies: [{ type: "sales", label: "Sales", count: 2 }],
                },
            },
        });
        apiConfig.post.mockResolvedValueOnce({
            data: { success: true, message: "Restored successfully" },
        });

        const onHide = jest.fn();
        const { store } = makeStore(["restore_products"]);

        render(
            <Provider store={store}>
                <LifecycleActionModal
                    show={true}
                    onHide={onHide}
                    entityType="product"
                    entityLabel="Product"
                    record={{ id: 12, name: "Old SKU", is_active: false }}
                    deleteUrl="/products/12"
                    mode="master"
                />
            </Provider>
        );

        fireEvent.click(await screen.findByRole("button", { name: /Restore Record/i }));
        fireEvent.click(await screen.findByRole("button", { name: /Confirm Restore/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("/lifecycle/product/12/restore", {});
        });
        expect(onHide).toHaveBeenCalled();
    });

    test("handles posted sale reversal and maker-checker approval pending response", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    can_delete: false,
                    can_reverse: true,
                    requires_approval: true,
                    blocking_reason: "Posted sales cannot be deleted; use compensating reversal.",
                    dependencies: [],
                },
            },
        });
        apiConfig.post.mockResolvedValueOnce({
            data: {
                success: true,
                message: "Approval request submitted.",
                data: {
                    pending_approval: true,
                    approval_request_id: 77,
                },
            },
        });

        const onHide = jest.fn();
        const { store } = makeStore(["reverse_sales"]);

        render(
            <Provider store={store}>
                <LifecycleActionModal
                    show={true}
                    onHide={onHide}
                    entityType="sale"
                    entityLabel="Sale"
                    record={{ id: 25, reference_code: "SA_11125", lifecycle_state: "posted" }}
                    deleteUrl="/sales/25"
                    mode="transaction"
                />
            </Provider>
        );

        fireEvent.click(await screen.findByRole("button", { name: /Request Reversal Approval/i }));
        fireEvent.change(screen.getByLabelText(/Audit Reason for Reversal/i), {
            target: { value: "Cashier rang wrong quantity on closed shift" },
        });
        fireEvent.click(screen.getByRole("button", { name: /Submit Approval Request/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("/lifecycle/sale/25/reverse", {
                reason: "Cashier rang wrong quantity on closed shift",
            });
        });

        expect(screen.getAllByText(/Approval Request Submitted/i).length).toBeGreaterThan(0);
        expect(screen.getByText(/#77/)).toBeInTheDocument();
    });

    test("shows retry UI when inspection API fails", async () => {
        apiConfig.get.mockRejectedValueOnce({
            response: { data: { message: "Forbidden: Cross-tenant inspection denied." } },
        });

        const { store } = makeStore([]);

        render(
            <Provider store={store}>
                <LifecycleActionModal
                    show={true}
                    onHide={jest.fn()}
                    entityType="sale"
                    entityLabel="Sale"
                    record={{ id: 99, reference_code: "SA_99" }}
                    deleteUrl="/sales/99"
                    mode="transaction"
                />
            </Provider>
        );

        expect(await screen.findByText(/Forbidden: Cross-tenant inspection denied/i)).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Retry Inspection/i })).toBeInTheDocument();
    });

    test("LifecycleStatusBadge renders badges for active, archived, voided, reversed", () => {
        const { rerender } = render(
            <LifecycleStatusBadge record={{ is_active: true }} mode="master" />
        );
        expect(screen.getByTestId("lifecycle-badge-active")).toHaveTextContent("Active");

        rerender(<LifecycleStatusBadge record={{ is_active: false }} mode="master" />);
        expect(screen.getByTestId("lifecycle-badge-archived")).toHaveTextContent("Archived");

        rerender(<LifecycleStatusBadge record={{ lifecycle_state: "voided" }} mode="transaction" />);
        expect(screen.getByTestId("lifecycle-badge-voided")).toHaveTextContent("Voided");

        rerender(<LifecycleStatusBadge record={{ lifecycle_state: "reversed" }} mode="transaction" />);
        expect(screen.getByTestId("lifecycle-badge-reversed")).toHaveTextContent("Reversed");
    });

    test("uses requires_approval_for_reverse from eligibility endpoint and voids draft sale with reason", async () => {
        apiConfig.get.mockResolvedValueOnce({
            data: {
                success: true,
                data: {
                    can_delete: false,
                    can_void: true,
                    can_reverse: false,
                    requires_approval_for_reverse: true,
                    blocking_reason: "Pending sales should be voided rather than deleted.",
                    dependencies: [],
                },
            },
        });
        apiConfig.post.mockResolvedValueOnce({
            data: { success: true, message: "Sale voided successfully." },
        });

        const onHide = jest.fn();
        const { store } = makeStore(["void_sales"]);

        render(
            <Provider store={store}>
                <LifecycleActionModal
                    show={true}
                    onHide={onHide}
                    entityType="sale"
                    entityLabel="Sale"
                    record={{ id: 33, reference_code: "SA_33", lifecycle_state: "posted" }}
                    deleteUrl="/sales/33"
                    mode="transaction"
                />
            </Provider>
        );

        fireEvent.click(await screen.findByRole("button", { name: /Void Document/i }));
        fireEvent.change(screen.getByLabelText(/Reason for Voiding/i), {
            target: { value: "Customer cancelled pending order" },
        });
        fireEvent.click(screen.getByRole("button", { name: /Confirm Void/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("/lifecycle/sale/33/void", {
                reason: "Customer cancelled pending order",
            });
        });
        expect(onHide).toHaveBeenCalled();
    });

    test("LifecycleAuditViewer sends singular note on rejection and renders before_values/after_values", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (String(url).includes("audit-logs")) {
                return Promise.resolve({
                    data: {
                        data: {
                            data: [
                                {
                                    id: 801,
                                    entity_type: "sale",
                                    entity_id: "25",
                                    action: "reverse",
                                    reason: "Audit snapshot test",
                                    actor_user_id: 1,
                                    actor_name: "Admin",
                                    before_values: { lifecycle_state: "posted", grand_total: 100 },
                                    after_values: { lifecycle_state: "reversed", grand_total: 100 },
                                    created_at: "2026-12-24 10:05:00",
                                },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({
                data: {
                    data: {
                        data: [
                            {
                                id: 501,
                                entity_type: "sale",
                                entity_id: 25,
                                action: "reverse",
                                reason: "Closed shift error",
                                status: "pending",
                                requested_by: 99,
                                created_at: "2026-12-24 10:00:00",
                            },
                        ],
                    },
                },
            });
        });
        apiConfig.post.mockResolvedValueOnce({
            data: { success: true, message: "Approval request rejected." },
        });

        const store = createStore(() => ({
            allConfigData: { permissions: ["approve_sensitive_operations", "view_lifecycle_audit"] },
            loginUser: { id: 1 },
            frontSetting: { value: { company_name: "StockMate" } },
            settings: { attributes: {} },
            stores: [],
        }));

        render(
            <Provider store={store}>
                <MemoryRouter>
                    <LifecycleAuditViewer />
                </MemoryRouter>
            </Provider>
        );

        fireEvent.click(await screen.findByRole("button", { name: /^Reject$/i }));
        fireEvent.change(screen.getByRole("textbox"), {
            target: { value: "Invalid justification" },
        });
        fireEvent.click(screen.getByRole("button", { name: /Confirm Rejection/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("/lifecycle/approvals/501/reject", {
                note: "Invalid justification",
            });
        });

        fireEvent.click(screen.getByRole("tab", { name: /Immutable Audit Trail/i }));
        fireEvent.click(await screen.findByRole("button", { name: /Inspect/i }));
        expect(await screen.findByText(/"lifecycle_state": "posted"/)).toBeInTheDocument();
        expect(screen.getByText(/"lifecycle_state": "reversed"/)).toBeInTheDocument();
    });
});
