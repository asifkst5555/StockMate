import React from "react";
import "@testing-library/jest-dom";
import { render, screen, waitFor, fireEvent } from "@testing-library/react";
import { MemoryRouter } from "react-router-dom";
import { normalizePaginatedResponse } from "../shared/utils/paginatedResponse";
import PrivateOffers from "../components/admin/private-offers";
import SubscriptionAuditLogs from "../components/admin/audit-logs";
import apiConfig from "../config/apiConfig";

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));
jest.mock("../shared/tab-title/TabTitle", () => () => null);
jest.mock("../shared/components/loaders/TopProgressBar", () => () => null);
jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

describe("normalizePaginatedResponse", () => {
    test("extracts array and metadata from Laravel LengthAwarePaginator", () => {
        const res = {
            data: {
                success: true,
                data: {
                    current_page: 2,
                    last_page: 5,
                    per_page: 25,
                    total: 102,
                    data: [{ id: 1 }, { id: 2 }],
                },
            },
        };
        const out = normalizePaginatedResponse(res);
        expect(out.items).toHaveLength(2);
        expect(out.meta).toEqual({ currentPage: 2, lastPage: 5, perPage: 25, total: 102 });
    });

    test("handles plain array and malformed/empty responses safely", () => {
        expect(normalizePaginatedResponse({ data: { data: [{ id: 10 }] } }).items).toEqual([{ id: 10 }]);
        expect(normalizePaginatedResponse(null).items).toEqual([]);
        expect(normalizePaginatedResponse({ data: { data: { unexpected: true } } }).items).toEqual([]);
    });
});

describe("Super Admin PrivateOffers Page", () => {
    beforeEach(() => {
        jest.clearAllMocks();
        window.confirm = jest.fn(() => true);
    });

    test("renders empty state safely when Laravel paginator returns empty data", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("sadmin/private-offers")) {
                return Promise.resolve({
                    data: { success: true, data: { current_page: 1, last_page: 1, per_page: 15, total: 0, data: [] } },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        render(
            <MemoryRouter>
                <PrivateOffers />
            </MemoryRouter>
        );

        await waitFor(() => expect(screen.getByText(/No Private Offers Found/i)).toBeInTheDocument());
    });

    test("renders offer rows with expires_at date and error retry state", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("sadmin/private-offers")) {
                return Promise.resolve({
                    data: {
                        success: true,
                        data: {
                            current_page: 1,
                            last_page: 1,
                            per_page: 15,
                            total: 1,
                            data: [
                                {
                                    id: 7,
                                    name: "VIP Launch",
                                    offer_code: "VIP2026",
                                    plan_id: 1,
                                    plan: { name: "Pro Plan", currency: { symbol: "$" } },
                                    custom_price: 19.99,
                                    expires_at: "2026-12-31T00:00:00Z",
                                    is_active: true,
                                    redemptions_count: 1,
                                    max_redemptions: 5,
                                    targets: [],
                                },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        render(
            <MemoryRouter>
                <PrivateOffers />
            </MemoryRouter>
        );

        await waitFor(() => expect(screen.getByText("VIP Launch")).toBeInTheDocument());
        expect(screen.getByText(/Until Dec 31, 2026/i)).toBeInTheDocument();
        expect(screen.getByTitle("Edit Offer")).toBeInTheDocument();
        expect(screen.getByTitle("Redemption History")).toBeInTheDocument();
    });

    test("renders error state when API fails", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("sadmin/private-offers")) {
                return Promise.reject({ response: { data: { message: "Server unavailable" } } });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        render(
            <MemoryRouter>
                <PrivateOffers />
            </MemoryRouter>
        );

        await waitFor(() => expect(screen.getByText("Server unavailable")).toBeInTheDocument());
        expect(screen.getByRole("button", { name: /Retry/i })).toBeInTheDocument();
    });
});

describe("Super Admin SubscriptionAuditLogs Page", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("renders paginator records, total count, and triggers search/filter queries", async () => {
        apiConfig.get.mockImplementation((url) => {
            if (url.startsWith("sadmin/subscription-audit-logs")) {
                return Promise.resolve({
                    data: {
                        success: true,
                        data: {
                            current_page: 1,
                            last_page: 2,
                            per_page: 25,
                            total: 30,
                            data: [
                                {
                                    id: 42,
                                    subscription_id: 99,
                                    action_type: "status_updated",
                                    reason: "Approved manual receipt",
                                    created_at: "2026-11-30T10:00:00Z",
                                    performer: { first_name: "Super", last_name: "Admin", email: "superadmin@stockmate.com" },
                                    user: { first_name: "Owner", last_name: "FreshMart", email: "owner@freshmart.demo" },
                                },
                            ],
                        },
                    },
                });
            }
            return Promise.resolve({ data: { data: [] } });
        });

        render(
            <MemoryRouter>
                <SubscriptionAuditLogs />
            </MemoryRouter>
        );

        await waitFor(() => expect(screen.getByText("#99")).toBeInTheDocument());
        expect(screen.getByText(/30 total records/i)).toBeInTheDocument();
        expect(screen.getByText(/"Approved manual receipt"/i)).toBeInTheDocument();

        const searchInput = screen.getByLabelText("Search");
        fireEvent.change(searchInput, { target: { value: "Approved" } });

        await waitFor(() =>
            expect(apiConfig.get).toHaveBeenCalledWith(expect.stringContaining("search=Approved"))
        );
    });
});
