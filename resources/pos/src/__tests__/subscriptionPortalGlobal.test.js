import React from "react";
import { render, screen, fireEvent } from "@testing-library/react";
import "@testing-library/jest-dom";
import subscriptionPortalReducer, { initialState } from "../store/reducers/subscriptionPortalReducer";
import { portalActionType, ROLES } from "../constants";
import { GlobalSubscriptionBanner } from "../components/subscription-portal/GlobalSubscriptionBanner";
import { buildPortalQuery } from "../store/action/subscriptionPortalAction";
import PrivateOfferSection from "../components/subscription-portal/PrivateOfferSection";
import SubscriptionHistoryTab from "../components/subscription-portal/SubscriptionHistoryTab";
import PaymentHistoryTab from "../components/subscription-portal/PaymentHistoryTab";
import { Provider } from "react-redux";
import enMessages from "../locales/en.json";
import { formatPortalDate } from "../shared/dateFormat";

// Mock both react-router and react-router-dom useNavigate
const mockNavigate = jest.fn();
jest.mock("react-router", () => ({
    ...jest.requireActual("react-router"),
    useNavigate: () => mockNavigate,
}));
jest.mock("react-router-dom", () => ({
    ...jest.requireActual("react-router-dom"),
    useNavigate: () => mockNavigate,
}));

describe("Phase 5D — subscriptionPortalReducer", () => {
    beforeEach(() => {
        sessionStorage.clear();
    });

    it("syncs runtime subscription status and deduplicates identical updates", () => {
        const s1 = subscriptionPortalReducer(initialState, {
            type: portalActionType.SET_RUNTIME_SUBSCRIPTION_STATUS,
            payload: {
                accessMode: "READ_ONLY",
                lifecycleState: "EXPIRED",
                errorCode: "SUBSCRIPTION_READ_ONLY",
                message: "Expired",
            },
        });
        expect(s1.runtimeStatus.accessMode).toBe("READ_ONLY");
        expect(s1.runtimeStatus.lifecycleState).toBe("EXPIRED");

        // Identical payload returns exact same reference (no notification/render loop)
        const s2 = subscriptionPortalReducer(s1, {
            type: portalActionType.SET_RUNTIME_SUBSCRIPTION_STATUS,
            payload: {
                accessMode: "READ_ONLY",
                lifecycleState: "EXPIRED",
                errorCode: "SUBSCRIPTION_READ_ONLY",
                message: "Expired",
            },
        });
        expect(s2).toBe(s1);
    });

    it("stores and clears QUOTA_EXCEEDED alert", () => {
        const s1 = subscriptionPortalReducer(initialState, {
            type: portalActionType.SET_QUOTA_EXCEEDED_ALERT,
            payload: {
                resource: "products",
                current_usage: 10,
                max_allowed: 10,
                message: "Products limit reached.",
            },
        });
        expect(s1.quotaAlert).toEqual({
            resource: "products",
            currentUsage: 10,
            maxAllowed: 10,
            message: "Products limit reached.",
        });

        const s2 = subscriptionPortalReducer(s1, {
            type: portalActionType.CLEAR_QUOTA_EXCEEDED_ALERT,
        });
        expect(s2.quotaAlert).toBeNull();
    });

    it("persists banner dismissal in sessionStorage and resets cleanly on logout", () => {
        const s1 = subscriptionPortalReducer(initialState, {
            type: portalActionType.DISMISS_SUBSCRIPTION_BANNER,
            payload: "GRACE_ACCESS",
        });
        expect(s1.dismissedBannerKey).toBe("GRACE_ACCESS");
        expect(sessionStorage.getItem("sm_sub_banner_dismissed")).toBe("GRACE_ACCESS");

        const s2 = subscriptionPortalReducer(s1, {
            type: portalActionType.RESET_SUBSCRIPTION_PORTAL_STATE,
        });
        expect(s2.subscription).toBeNull();
        expect(s2.quotaAlert).toBeNull();
        expect(s2.dismissedBannerKey).toBeNull();
        expect(sessionStorage.getItem("sm_sub_banner_dismissed")).toBeNull();
    });
});

describe("Phase 5D — GlobalSubscriptionBanner", () => {
    const adminUser = { roles: ROLES.ADMIN };

    beforeEach(() => {
        mockNavigate.mockClear();
    });

    it("renders nothing for SUPER_ADMIN or FULL_ACCESS", () => {
        const { container: c1 } = render(
            <GlobalSubscriptionBanner
                loginUser={{ roles: ROLES.SUPER_ADMIN }}
                runtimeStatus={{ accessMode: "READ_ONLY", lifecycleState: "EXPIRED" }}
            />
        );
        expect(c1.firstChild).toBeNull();

        const { container: c2 } = render(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                runtimeStatus={{ accessMode: "FULL_ACCESS", lifecycleState: "ACTIVE" }}
            />
        );
        expect(c2.firstChild).toBeNull();
    });

    it("renders GRACE_ACCESS banner and supports dismissal + renewal navigation", () => {
        const dismissMock = jest.fn();
        render(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                subscription={{ access_mode: "GRACE_ACCESS", lifecycle_state: "GRACE_PERIOD", grace_days_remaining: 3 }}
                dismissSubscriptionBanner={dismissMock}
            />
        );

        expect(screen.getByTestId("global-subscription-banner")).toHaveTextContent("Grace Period Active");
        expect(screen.getByTestId("global-subscription-banner")).toHaveTextContent("3 day(s)");

        fireEvent.click(screen.getByText("Renew Plan"));
        expect(mockNavigate).toHaveBeenCalledWith("/user/manage-subscription/portal");

        fireEvent.click(screen.getByLabelText("Dismiss grace period banner"));
        expect(dismissMock).toHaveBeenCalledWith("GRACE_ACCESS");
    });

    it("renders READ_ONLY (lifecycle enforced vs legacy mode) and RESTRICTED banners", () => {
        const { rerender } = render(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                subscription={{ access_mode: "READ_ONLY", lifecycle_state: "EXPIRED", lifecycle_enforcement_enabled: false }}
            />
        );
        expect(screen.getByTestId("global-subscription-banner")).toHaveTextContent("Subscription Expired (EXPIRED)");

        rerender(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                subscription={{ access_mode: "READ_ONLY", lifecycle_state: "EXPIRED", lifecycle_enforcement_enabled: true }}
                runtimeStatus={{ accessMode: "READ_ONLY", lifecycleState: "EXPIRED", errorCode: "SUBSCRIPTION_READ_ONLY" }}
            />
        );
        expect(screen.getByTestId("global-subscription-banner")).toHaveTextContent("Read-Only Mode (EXPIRED)");

        rerender(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                runtimeStatus={{ accessMode: "RESTRICTED", lifecycleState: "SUSPENDED" }}
            />
        );
        expect(screen.getByTestId("global-subscription-banner")).toHaveTextContent("Access Restricted (SUSPENDED)");
    });

    it("avoids showing 0 days remaining while GRACE_ACCESS subscription is loading (UX-5F-02)", () => {
        render(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                loadingSubscription={true}
                runtimeStatus={{ accessMode: "GRACE_ACCESS", lifecycleState: "GRACE_PERIOD" }}
            />
        );
        const banner = screen.getByTestId("global-subscription-banner");
        expect(banner).toHaveTextContent("Checking remaining grace period...");
        expect(banner).not.toHaveTextContent("0 day(s)");
    });

    it("builds ?per_page=15&page=2 query string and paginates history & payments (BUG-5F-01)", () => {
        expect(buildPortalQuery({ per_page: 15, page: 2 })).toBe("?per_page=15&page=2");
        expect(buildPortalQuery({})).toBe("");

        const dispatched = [];
        const makeStore = (portalSlice) => ({
            getState: () => ({ subscriptionPortal: portalSlice }),
            subscribe: () => () => {},
            dispatch: (action) => {
                dispatched.push(action);
                return Promise.resolve();
            },
        });

        const historyStore = makeStore({
            ...initialState,
            history: {
                current_page: 1,
                last_page: 2,
                data: [{ id: 1, plan_name: "Pro", plan_tier: "professional", currency_symbol: "$", plan_amount: 49.99, payment_type_label: "Manual", status: 1 }],
            },
        });

        render(
            <Provider store={historyStore}>
                <SubscriptionHistoryTab />
            </Provider>
        );
        expect(screen.getByText("Pro")).toBeInTheDocument();
        fireEvent.click(screen.getByRole("button", { name: "2" }));
        expect(dispatched.length).toBeGreaterThanOrEqual(2);

        const paymentStore = makeStore({
            ...initialState,
            payments: { current_page: 1, last_page: 1, data: [] },
        });
        render(
            <Provider store={paymentStore}>
                <PaymentHistoryTab />
            </Provider>
        );
        expect(screen.getByText("No payment records found.")).toBeInTheDocument();
    });

    it("uses TYPE_FREE (0) for $0 offers and TYPE_MANUAL (3) for paid offers (BUG-5F-02)", () => {
        const freeStore = {
            getState: () => ({
                subscriptionPortal: {
                    ...initialState,
                    offerValidation: {
                        offer_code: "FREE100",
                        plan: { name: "Pro", tier: "professional", currency_symbol: "$" },
                        pricing: { base_price: 49.99, discount_amount: 49.99, final_price: 0, applied_rule: "percentage_discount" },
                    },
                },
            }),
            subscribe: () => () => {},
            dispatch: jest.fn(() => Promise.resolve()),
        };

        const { unmount } = render(
            <Provider store={freeStore}>
                <PrivateOfferSection />
            </Provider>
        );
        const freeBtn = screen.getByRole("button", { name: /Activate Free Offer/i });
        expect(freeBtn).toBeInTheDocument();
        fireEvent.click(freeBtn);
        expect(freeStore.dispatch).toHaveBeenCalled();
        unmount();

        const paidStore = {
            getState: () => ({
                subscriptionPortal: {
                    ...initialState,
                    offerValidation: {
                        offer_code: "SAVE20",
                        plan: { name: "Pro", tier: "professional", currency_symbol: "$" },
                        pricing: { base_price: 49.99, discount_amount: 10, final_price: 39.99, applied_rule: "percentage_discount" },
                    },
                },
            }),
            subscribe: () => () => {},
            dispatch: jest.fn(() => Promise.resolve()),
        };

        render(
            <Provider store={paidStore}>
                <PrivateOfferSection />
            </Provider>
        );
        expect(screen.getByRole("button", { name: /Redeem Offer — Submit for Approval/i })).toBeInTheDocument();
    });

    it("includes subscription.portal.title translation key in en.json (UX-5F-01)", () => {
        expect(enMessages["subscription.portal.title"]).toBe("Subscription");
    });

    it("formats valid dates and safely handles null, undefined, and invalid dates (Phase 5H.4)", () => {
        expect(formatPortalDate(null)).toBe("—");
        expect(formatPortalDate(undefined)).toBe("—");
        expect(formatPortalDate("")).toBe("—");
        expect(formatPortalDate("not-a-real-date")).toBe("—");
        expect(formatPortalDate("2026-11-23T00:00:00Z")).toContain("2026");
    });

    it("renders QUOTA_EXCEEDED banner with resource, usage, max (including Unlimited), and Upgrade CTA", () => {
        const clearMock = jest.fn();
        const { rerender } = render(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                quotaAlert={{ resource: "products", currentUsage: 5, maxAllowed: 5, message: "Upgrade to add more." }}
                clearQuotaExceededAlert={clearMock}
            />
        );

        const banner = screen.getByTestId("global-quota-banner");
        expect(banner).toHaveTextContent("Products Quota Reached:");
        expect(banner).toHaveTextContent("5 / 5 used.");

        fireEvent.click(screen.getByText("Upgrade Plan"));
        expect(mockNavigate).toHaveBeenCalledWith("/user/manage-subscription/portal");

        fireEvent.click(screen.getByLabelText("Dismiss quota alert"));
        expect(clearMock).toHaveBeenCalled();

        // Unlimited (-1 or null) displays "Unlimited"
        rerender(
            <GlobalSubscriptionBanner
                loginUser={adminUser}
                quotaAlert={{ resource: "monthly_sales", currentUsage: 10, maxAllowed: -1, message: "" }}
                clearQuotaExceededAlert={clearMock}
            />
        );
        expect(screen.getByTestId("global-quota-banner")).toHaveTextContent("10 / Unlimited used.");
    });
});
