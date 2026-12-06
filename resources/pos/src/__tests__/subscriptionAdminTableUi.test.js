import React, { useRef } from "react";
import { act, fireEvent, render, screen, within } from "@testing-library/react";
import "@testing-library/jest-dom";
import SubscriptionActionDropdown from "../components/admin/subscriptions/SubscriptionActionDropdown";
import SubscriptionFilterBar, {
    EMPTY_ADVANCED_FILTERS,
} from "../components/admin/subscriptions/SubscriptionFilterBar";
import { useTableScrollDetection } from "../shared/table/useTableScrollDetection";
import { PLAN_STATUS } from "../constants";

describe("Super Admin Subscription Action Dropdown (Portal & Positioning)", () => {
    const baseRow = {
        id: 101,
        user_name: "Demo Owner",
        status: PLAN_STATUS.ACTIVE,
        effective_status: "ACTIVE",
    };

    beforeEach(() => {
        Object.defineProperty(window, "innerHeight", { writable: true, configurable: true, value: 768 });
        Object.defineProperty(window, "innerWidth", { writable: true, configurable: true, value: 1280 });
    });

    test("renders menu into document.body portal outside overflow-hidden container with all actions clickable", () => {
        const onActionClick = jest.fn();
        const onHistoryClick = jest.fn();

        const { container } = render(
            <div data-testid="clipped-wrapper" style={{ overflow: "hidden", height: "40px" }}>
                <SubscriptionActionDropdown
                    row={baseRow}
                    onActionClick={onActionClick}
                    onHistoryClick={onHistoryClick}
                />
            </div>
        );

        const trigger = screen.getByRole("button", { name: /Open actions for Demo Owner/i });
        trigger.getBoundingClientRect = () => ({
            top: 100,
            bottom: 132,
            left: 900,
            right: 932,
            width: 32,
            height: 32,
        });

        fireEvent.click(trigger);

        const menu = screen.getByTestId("subscription-action-menu-101");
        expect(menu).toBeInTheDocument();
        expect(menu).toHaveAttribute("data-placement", "bottom");
        expect(menu.style.zIndex).toBe("9999");
        expect(menu.style.position).toBe("fixed");
        expect(menu.style.top).toBe("138px"); // rect.bottom (132) + 6px gap
        expect(menu.style.left).toBe("712px"); // rect.right (932) - 220px menu width
        // Must be portaled outside clipped-wrapper
        expect(container.querySelector('[data-testid="subscription-action-menu-101"]')).toBeNull();

        const expectedActions = [
            "Extend Trial",
            "Revoke Trial",
            "Extend Grace Period",
            "Suspend Account",
            "Cancel Subscription",
            "View Audit Trail",
        ];
        expectedActions.forEach((label) => {
            expect(within(menu).getByRole("menuitem", { name: label })).toBeInTheDocument();
        });

        fireEvent.click(within(menu).getByRole("menuitem", { name: "Extend Grace Period" }));
        expect(onActionClick).toHaveBeenCalledWith(baseRow, "extend_grace");
    });

    test("opens upward automatically when near the bottom of the viewport and supports Escape key", () => {
        const onActionClick = jest.fn();
        const onHistoryClick = jest.fn();

        render(
            <SubscriptionActionDropdown
                row={{ ...baseRow, id: 202, status: PLAN_STATUS.INACTIVE }}
                onActionClick={onActionClick}
                onHistoryClick={onHistoryClick}
            />
        );

        const trigger = screen.getByRole("button", { name: /Open actions for Demo Owner/i });
        trigger.getBoundingClientRect = () => ({
            top: 710,
            bottom: 742,
            left: 900,
            right: 932,
            width: 32,
            height: 32,
        });

        fireEvent.click(trigger);

        const menu = screen.getByTestId("subscription-action-menu-202");
        expect(menu).toHaveAttribute("data-placement", "top");
        expect(within(menu).getByRole("menuitem", { name: "Reactivate Account" })).toBeInTheDocument();

        fireEvent.keyDown(document, { key: "Escape" });
        expect(screen.queryByTestId("subscription-action-menu-202")).not.toBeInTheDocument();
    });

    test("anchors consecutively clicked rows to their exact trigger buttons without scrollY offset", () => {
        Object.defineProperty(window, "scrollY", { writable: true, configurable: true, value: 500 });
        const onActionClick = jest.fn();
        const onHistoryClick = jest.fn();

        render(
            <>
                <SubscriptionActionDropdown
                    row={{ ...baseRow, id: 301, user_name: "Row One" }}
                    onActionClick={onActionClick}
                    onHistoryClick={onHistoryClick}
                />
                <SubscriptionActionDropdown
                    row={{ ...baseRow, id: 302, user_name: "Row Two" }}
                    onActionClick={onActionClick}
                    onHistoryClick={onHistoryClick}
                />
            </>
        );

        const trigger1 = screen.getByRole("button", { name: /Open actions for Row One/i });
        trigger1.getBoundingClientRect = () => ({
            top: 220,
            bottom: 252,
            left: 950,
            right: 982,
            width: 32,
            height: 32,
        });

        const trigger2 = screen.getByRole("button", { name: /Open actions for Row Two/i });
        trigger2.getBoundingClientRect = () => ({
            top: 380,
            bottom: 412,
            left: 950,
            right: 982,
            width: 32,
            height: 32,
        });

        fireEvent.click(trigger1);
        const menu1 = screen.getByTestId("subscription-action-menu-301");
        expect(menu1.style.top).toBe("258px");
        expect(menu1.style.left).toBe("762px");

        fireEvent.click(trigger2);
        const menu2 = screen.getByTestId("subscription-action-menu-302");
        expect(menu2.style.top).toBe("418px");
        expect(menu2.style.left).toBe("762px");
    });
});

describe("Super Admin SubscriptionFilterBar", () => {
    test("supports global search submit, status quick filter tabs with counts, and advanced filter apply/clear", () => {
        const onSearchChange = jest.fn();
        const onStatusChange = jest.fn();
        const onApplyFilters = jest.fn();
        const onClearAll = jest.fn();

        render(
            <SubscriptionFilterBar
                searchText=""
                onSearchChange={onSearchChange}
                activeStatus="ALL"
                onStatusChange={onStatusChange}
                statusCounts={{ ALL: 12, ACTIVE: 5, EXPIRED: 4, GRACE_PERIOD: 2, TRIAL: 1 }}
                plans={[{ id: 1, name: "Pro Plan" }]}
                appliedFilters={EMPTY_ADVANCED_FILTERS}
                onApplyFilters={onApplyFilters}
                onClearAll={onClearAll}
                totalRecord={12}
            />
        );

        const searchInput = screen.getByLabelText("Search subscriptions");
        fireEvent.change(searchInput, { target: { value: "freshmart" } });
        fireEvent.submit(searchInput.closest("form"));
        expect(onSearchChange).toHaveBeenCalledWith("freshmart");

        fireEvent.click(screen.getByRole("tab", { name: /Expired/i }));
        expect(onStatusChange).toHaveBeenCalledWith("EXPIRED");

        fireEvent.click(screen.getByRole("button", { name: /Advanced Filters/i }));
        fireEvent.keyDown(screen.getByLabelText("Subscription Plan"), {
            key: "ArrowDown",
        });
        fireEvent.click(screen.getByText("Pro Plan"));
        fireEvent.change(screen.getByLabelText("Min Amount"), {
            target: { value: "50" },
        });

        fireEvent.click(screen.getByRole("button", { name: /Apply Filters/i }));
        expect(onApplyFilters).toHaveBeenCalledWith(
            expect.objectContaining({ plan_id: "1", min_amount: "50" })
        );

        fireEvent.click(screen.getByRole("button", { name: /Clear All/i }));
        expect(onClearAll).toHaveBeenCalled();
    });
});

describe("useTableScrollDetection ResizeObserver stability", () => {
    test("does not trigger repeated React renders when dimensions are unchanged and cleans up observers/RAF", () => {
        let roCallback = null;
        const disconnectMock = jest.fn();
        const observeMock = jest.fn();

        global.ResizeObserver = class MockResizeObserver {
            constructor(cb) {
                roCallback = cb;
            }
            observe = observeMock;
            disconnect = disconnectMock;
            unobserve = jest.fn();
        };

        const originalRaf = window.requestAnimationFrame;
        const originalCancelRaf = window.cancelAnimationFrame;
        window.requestAnimationFrame = (cb) => {
            cb();
            return 77;
        };
        window.cancelAnimationFrame = jest.fn();

        let renderCount = 0;
        const TestTableWrapper = () => {
            renderCount += 1;
            const ref = useRef(null);
            const { canScroll, hasRight } = useTableScrollDetection(ref, []);
            return (
                <div ref={ref} data-testid="table-root">
                    <div
                        className="rdt_Table"
                        data-testid="scroll-container"
                    />
                    <span data-testid="scroll-info">
                        {canScroll ? "scrollable" : "fit"}:{hasRight ? "right" : "end"}
                    </span>
                </div>
            );
        };

        const { unmount } = render(<TestTableWrapper />);
        const root = screen.getByTestId("table-root");
        Object.defineProperty(root, "scrollWidth", { configurable: true, value: 1200 });
        Object.defineProperty(root, "clientWidth", { configurable: true, value: 800 });
        Object.defineProperty(root, "scrollLeft", { configurable: true, value: 0, writable: true });

        // Trigger ResizeObserver 10 times with identical dimensions
        const countAfterMount = renderCount;
        act(() => {
            for (let i = 0; i < 10; i += 1) {
                roCallback && roCallback([]);
            }
        });

        // Should render at most once for the state transition (fit -> scrollable), NOT 10 times!
        expect(renderCount - countAfterMount).toBeLessThanOrEqual(1);
        expect(screen.getByTestId("scroll-info")).toHaveTextContent("scrollable:right");

        // Scroll event updates scrollPercent/hasLeft cleanly
        act(() => {
            root.scrollLeft = 400;
            fireEvent.scroll(root);
        });
        expect(screen.getByTestId("scroll-info")).toHaveTextContent("scrollable:end");

        unmount();
        expect(disconnectMock).toHaveBeenCalled();

        delete global.ResizeObserver;
        window.requestAnimationFrame = originalRaf;
        window.cancelAnimationFrame = originalCancelRaf;
    });
});
