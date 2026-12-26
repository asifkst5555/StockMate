import React from "react";
import { Provider } from "react-redux";
import { createStore } from "redux";
import { MemoryRouter } from "react-router-dom";
import { render, screen, fireEvent, waitFor, act } from "@testing-library/react";
import "@testing-library/jest-dom";
import apiConfig from "../config/apiConfig";
import LifecycleAuditViewer from "../shared/lifecycle/LifecycleAuditViewer";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    delete: jest.fn(),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="mock-master-layout">{children}</div>
));

function renderViewer({
    permissions = ["approve_sensitive_operations", "view_lifecycle_audit"],
    loginUser = { token: "tok", user: { id: 10, first_name: "Sup" }, roles: "system_preset_manager" },
    allConfigExtra = {},
} = {}) {
    const store = createStore(() => ({
        allConfigData: { permissions, ...allConfigExtra },
        loginUser,
        frontSetting: { value: { company_name: "StockMate" } },
        settings: { attributes: {} },
        stores: [],
    }));

    return render(
        <Provider store={store}>
            <MemoryRouter>
                <LifecycleAuditViewer />
            </MemoryRouter>
        </Provider>
    );
}

const sampleApprovalsResponse = {
    data: {
        data: {
            current_page: 1,
            last_page: 2,
            per_page: 15,
            total: 2,
            from: 1,
            to: 2,
            summary: {
                total: 5,
                pending: 2,
                approved: 1,
                rejected: 1,
                expired: 1,
            },
            data: [
                {
                    id: 601,
                    entity_type: "sale",
                    entity_id: 44,
                    entity_reference: "SA_0044",
                    action: "reverse",
                    reason: "Closed shift card mismatch",
                    status: "pending",
                    requested_by: 10,
                    requested_role: "system_preset_manager",
                    requester: { id: 10, first_name: "Self", last_name: "Maker", email: "self@test.local" },
                    store: { id: 2, name: "Branch 2" },
                    payload_json: { reason: "Closed shift card mismatch" },
                    expires_at: "2026-12-28 12:00:00",
                    created_at: "2026-12-25 10:00:00",
                },
                {
                    id: 602,
                    entity_type: "purchase",
                    entity_id: 88,
                    entity_reference: "PO_0088",
                    action: "reverse",
                    reason: "Duplicate vendor bill",
                    status: "pending",
                    requested_by: 25,
                    requested_role: "system_preset_inventory_staff",
                    requester: { id: 25, first_name: "Other", last_name: "Maker", email: "other@test.local" },
                    store: { id: 1, name: "Main Store" },
                    payload_json: { reason: "Duplicate vendor bill" },
                    expires_at: "2026-12-28 12:00:00",
                    created_at: "2026-12-25 11:00:00",
                },
            ],
        },
    },
};

const sampleAuditResponse = {
    data: {
        data: {
            current_page: 1,
            last_page: 1,
            per_page: 15,
            total: 1,
            from: 1,
            to: 1,
            summary: {
                total: 12,
                reversals: 5,
                voids: 2,
                archives_restores: 3,
                approvals: 2,
                hard_deletes: 0,
            },
            actors: [{ id: 25, name: "Other Maker" }],
            data: [
                {
                    id: 901,
                    entity_type: "purchase",
                    entity_id: "88",
                    entity_reference: "PO_0088",
                    action: "reverse",
                    reason: "Duplicate vendor bill",
                    actor_user_id: 10,
                    actor_name: "Sup User",
                    actor_role: "system_preset_manager",
                    approval_request_id: 602,
                    approved_by_user_id: 10,
                    approved_by_role: "system_preset_manager",
                    correlation_id: "corr-901-abc",
                    ip_address: "127.0.0.1",
                    before_values: { lifecycle_state: "posted", password: "[REDACTED]" },
                    after_values: { lifecycle_state: "reversed" },
                    related_transaction_ids: { purchase_id: 88 },
                    approval_request: {
                        id: 602,
                        status: "approved",
                        review_note: "Confirmed duplicate",
                    },
                    created_at: "2026-12-25 11:05:00",
                },
            ],
        },
    },
};

describe("Lifecycle Governance Dashboard (Approvals & Audit Trail)", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockImplementation((url) => {
            if (url.includes("/audit-logs")) {
                return Promise.resolve(sampleAuditResponse);
            }
            return Promise.resolve(sampleApprovalsResponse);
        });
    });

    test("renders KPI cards, enforces loginUser.user.id self-approval & self-rejection lock, and shows request details", async () => {
        renderViewer();

        expect(await screen.findByText("SA_0044")).toBeInTheDocument();
        expect(screen.getByText("Total Requests")).toBeInTheDocument();
        expect(screen.getByText("Expired Requests")).toBeInTheDocument();

        // Row 601 (requested_by: 10 matches loginUser.user.id: 10) -> Approve & Reject both disabled
        const approveButtons = screen.getAllByRole("button", { name: /^Approve$/i });
        const rejectButtons = screen.getAllByRole("button", { name: /^Reject$/i });
        expect(approveButtons[0]).toBeDisabled();
        expect(rejectButtons[0]).toBeDisabled();

        // Row 602 (requested_by: 25) -> both enabled
        expect(approveButtons[1]).toBeEnabled();
        expect(rejectButtons[1]).toBeEnabled();

        // Open Request Details modal before approving
        const detailButtons = screen.getAllByRole("button", { name: /^Details$/i });
        fireEvent.click(detailButtons[1]);
        expect(await screen.findByText(/Approval Request #602/i)).toBeInTheDocument();
        expect(screen.getByText("Main Store")).toBeInTheDocument();

        // Trigger approval confirmation from details modal
        apiConfig.post.mockResolvedValueOnce({ data: { success: true, message: "Approved." } });
        fireEvent.click(screen.getByRole("button", { name: /Approve & Execute/i }));
        fireEvent.click(await screen.findByRole("button", { name: /Confirm Approval/i }));

        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith("/lifecycle/approvals/602/approve", {
                note: undefined,
            });
        });
    });

    test("hides decision buttons for read-only view_lifecycle_audit users and supports pagination & search", async () => {
        renderViewer({ permissions: ["view_lifecycle_audit"] });

        expect(await screen.findByText("PO_0088")).toBeInTheDocument();
        expect(screen.queryByRole("button", { name: /^Approve$/i })).not.toBeInTheDocument();
        expect(screen.queryByRole("button", { name: /^Reject$/i })).not.toBeInTheDocument();
        expect(screen.getAllByRole("button", { name: /^Details$/i })).toHaveLength(2);

        // Next page trigger sends page=2
        fireEvent.click(screen.getByRole("button", { name: "2" }));
        await waitFor(() => {
            expect(apiConfig.get).toHaveBeenLastCalledWith(
                "/lifecycle/approvals",
                expect.objectContaining({
                    params: expect.objectContaining({ page: 2, per_page: 15 }),
                })
            );
        });
    });

    test("renders Audit Trail summary, filters, expandable JSON snapshots, and zero edit/delete actions", async () => {
        renderViewer();

        fireEvent.click(screen.getByRole("tab", { name: /Immutable Audit Trail/i }));
        expect(await screen.findByText("Total Audit Events")).toBeInTheDocument();
        expect(screen.getByText("#901")).toBeInTheDocument();
        expect(screen.queryByRole("button", { name: /Edit|Delete/i })).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Inspect/i }));
        expect(await screen.findByText(/Audit Entry #901/i)).toBeInTheDocument();
        expect(screen.getByText("corr-901-abc")).toBeInTheDocument();
        expect(screen.getByText(/"password": "\[REDACTED\]"/)).toBeInTheDocument();
        expect(screen.getByText("Confirmed duplicate")).toBeInTheDocument();
    });

    test("debounces search input (280ms), prevents stale responses, syncs empty actors list, and shows inline error retry controls", async () => {
        jest.useFakeTimers();
        try {
            // 1. Fail initial load -> inline error + Retry recovers cleanly (not empty-state text)
            apiConfig.get.mockRejectedValueOnce({
                response: { data: { message: "Temporary database timeout" } },
            });

            renderViewer();

            expect(
                await screen.findByText(/Temporary database timeout/i)
            ).toBeInTheDocument();
            expect(
                screen.queryByText(/No approval requests found/i)
            ).not.toBeInTheDocument();

            apiConfig.get.mockImplementation((url) => {
                if (String(url).includes("/audit-logs")) {
                    return Promise.resolve(sampleAuditResponse);
                }
                return Promise.resolve(sampleApprovalsResponse);
            });

            fireEvent.click(screen.getByRole("button", { name: /^Retry$/i }));
            expect(await screen.findByText("SA_0044")).toBeInTheDocument();

            // 2. Rapid keystrokes debounce 280ms before issuing a single search request
            const callsBeforeTyping = apiConfig.get.mock.calls.length;
            const searchInput = screen.getByPlaceholderText(/ID, entity, reference/i);
            fireEvent.change(searchInput, { target: { value: "S" } });
            fireEvent.change(searchInput, { target: { value: "SA" } });
            fireEvent.change(searchInput, { target: { value: "SA_0044" } });

            act(() => {
                jest.advanceTimersByTime(200);
            });
            expect(apiConfig.get).toHaveBeenCalledTimes(callsBeforeTyping);

            await act(async () => {
                jest.advanceTimersByTime(100);
            });

            await waitFor(() => {
                expect(apiConfig.get).toHaveBeenCalledTimes(callsBeforeTyping + 1);
            });
            expect(apiConfig.get).toHaveBeenLastCalledWith(
                "/lifecycle/approvals",
                expect.objectContaining({
                    params: expect.objectContaining({ search: "SA_0044", page: 1 }),
                })
            );

            // 3. Stale out-of-order response does not overwrite newer search result
            let resolveStale;
            let resolveFresh;
            apiConfig.get
                .mockImplementationOnce(
                    () =>
                        new Promise((resolve) => {
                            resolveStale = resolve;
                        })
                )
                .mockImplementationOnce(
                    () =>
                        new Promise((resolve) => {
                            resolveFresh = resolve;
                        })
                );

            fireEvent.change(searchInput, { target: { value: "OLD_QUERY" } });
            await act(async () => {
                jest.advanceTimersByTime(300);
            });
            fireEvent.change(searchInput, { target: { value: "NEW_QUERY" } });
            await act(async () => {
                jest.advanceTimersByTime(300);
            });

            await act(async () => {
                resolveFresh?.({
                    data: {
                        data: {
                            current_page: 1,
                            last_page: 1,
                            per_page: 15,
                            total: 1,
                            summary: { total: 1, pending: 1, approved: 0, rejected: 0, expired: 0 },
                            data: [
                                {
                                    ...sampleApprovalsResponse.data.data.data[0],
                                    id: 777,
                                    entity_reference: "FRESH_777",
                                },
                            ],
                        },
                    },
                });
            });
            expect(await screen.findByText("FRESH_777")).toBeInTheDocument();

            await act(async () => {
                resolveStale?.({
                    data: {
                        data: {
                            current_page: 1,
                            last_page: 1,
                            per_page: 15,
                            total: 1,
                            summary: { total: 1, pending: 1, approved: 0, rejected: 0, expired: 0 },
                            data: [
                                {
                                    ...sampleApprovalsResponse.data.data.data[0],
                                    id: 666,
                                    entity_reference: "STALE_666",
                                },
                            ],
                        },
                    },
                });
            });
            expect(screen.getByText("FRESH_777")).toBeInTheDocument();
            expect(screen.queryByText("STALE_666")).not.toBeInTheDocument();

            // 4. Audit tab: failure shows Retry, then empty actors array clears stale actor options
            apiConfig.get.mockRejectedValueOnce({
                response: { data: { message: "Audit service unavailable" } },
            });
            fireEvent.click(screen.getByRole("tab", { name: /Immutable Audit Trail/i }));
            expect(await screen.findByText(/Audit service unavailable/i)).toBeInTheDocument();

            apiConfig.get.mockResolvedValueOnce(sampleAuditResponse);
            fireEvent.click(screen.getByRole("button", { name: /^Retry$/i }));
            await waitFor(() => {
                expect(screen.getByText("#901")).toBeInTheDocument();
            });
            const actorCombo = screen.getByRole("combobox", { name: "Audit actor filter" });
            fireEvent.keyDown(actorCombo, { key: "ArrowDown", code: "ArrowDown" });
            expect(await screen.findByText("Other Maker (#25)")).toBeInTheDocument();

            apiConfig.get.mockResolvedValueOnce({
                data: {
                    data: {
                        current_page: 1,
                        last_page: 1,
                        per_page: 15,
                        total: 0,
                        summary: { total: 0, reversals: 0, voids: 0, archives_restores: 0, approvals: 0, hard_deletes: 0 },
                        actors: [],
                        data: [],
                    },
                },
            });
            fireEvent.click(screen.getByRole("button", { name: /Apply & Refresh/i }));
            await waitFor(() => {
                expect(screen.queryByText("#901")).not.toBeInTheDocument();
            });
            fireEvent.keyDown(actorCombo, { key: "ArrowDown", code: "ArrowDown" });
            expect(screen.queryByText("Other Maker (#25)")).not.toBeInTheDocument();
        } finally {
            jest.useRealTimers();
        }
    });
});
