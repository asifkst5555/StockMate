import React, { useState } from "react";
import { render, screen, fireEvent, act } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import enMessages from "../locales/en.json";
import {
    useColumnVisibility,
    isColumnProtected,
    getColumnKey,
    TableColumnVisibility,
} from "../shared/table/TableColumnVisibility";
import {
    TableScrollHint,
    TableEdgeIndicators,
    TableScrollProgress,
} from "../shared/table/TableScrollGuidance";
import { useTableScrollDetection } from "../shared/table/useTableScrollDetection";

describe("Global Data Table UX Enhancement Test Suite", () => {
    const mockColumns = [
        { name: "Reference", sortField: "reference_code" },
        { name: "Customer", sortField: "customer_name" },
        { name: "Warehouse", sortField: "warehouse_name" },
        { name: "Total", sortField: "grand_total" },
        { name: "Action", id: "action", isAction: true },
    ];

    beforeEach(() => {
        localStorage.clear();
        jest.clearAllMocks();
    });

    describe("Column Identification & Protection Logic", () => {
        test("derives correct unique column keys", () => {
            expect(getColumnKey(mockColumns[0], 0)).toBe("reference_code");
            expect(getColumnKey(mockColumns[1], 1)).toBe("customer_name");
            expect(getColumnKey(mockColumns[4], 4)).toBe("action");
        });

        test("identifies Action column as protected", () => {
            expect(isColumnProtected(mockColumns[0], 0, 5, [])).toBe(false);
            expect(isColumnProtected(mockColumns[4], 4, 5, [])).toBe(true);
        });

        test("supports explicitly protected column keys", () => {
            expect(isColumnProtected(mockColumns[0], 0, 5, ["reference_code"])).toBe(true);
        });
    });

    describe("useColumnVisibility Hook Component", () => {
        const HookHarness = ({ tableKey = "test_table", columns = mockColumns, onHookData }) => {
            const hookData = useColumnVisibility(tableKey, columns);
            React.useEffect(() => {
                onHookData(hookData);
            });
            return (
                <div>
                    <span data-testid="visible-count">{hookData.visibleColumns.length}</span>
                    <button
                        data-testid="toggle-customer"
                        onClick={() => hookData.toggleColumn("customer_name")}
                    >
                        Toggle Customer
                    </button>
                    <button
                        data-testid="toggle-action"
                        onClick={() => hookData.toggleColumn("action")}
                    >
                        Toggle Action
                    </button>
                    <button
                        data-testid="show-all"
                        onClick={() => hookData.showAllColumns()}
                    >
                        Show All
                    </button>
                    <button
                        data-testid="reset-default"
                        onClick={() => hookData.resetToDefaults()}
                    >
                        Reset Default
                    </button>
                </div>
            );
        };

        test("initializes with all columns visible", () => {
            let hookRef = null;
            render(<HookHarness onHookData={(d) => (hookRef = d)} />);
            expect(screen.getByTestId("visible-count")).toHaveTextContent("5");
            expect(hookRef.visibleColumns.length).toBe(5);
        });

        test("toggles a non-protected column and preserves column order", () => {
            let hookRef = null;
            render(<HookHarness onHookData={(d) => (hookRef = d)} />);

            // Hide Customer
            act(() => {
                fireEvent.click(screen.getByTestId("toggle-customer"));
            });

            expect(screen.getByTestId("visible-count")).toHaveTextContent("4");
            expect(
                hookRef.visibleColumns.map((c) => c.sortField || c.id)
            ).toEqual(["reference_code", "warehouse_name", "grand_total", "action"]);

            // Re-show Customer
            act(() => {
                fireEvent.click(screen.getByTestId("toggle-customer"));
            });

            expect(screen.getByTestId("visible-count")).toHaveTextContent("5");
            expect(
                hookRef.visibleColumns.map((c) => c.sortField || c.id)
            ).toEqual([
                "reference_code",
                "customer_name",
                "warehouse_name",
                "grand_total",
                "action",
            ]);
        });

        test("prevents hiding protected Action column", () => {
            let hookRef = null;
            render(<HookHarness onHookData={(d) => (hookRef = d)} />);

            act(() => {
                fireEvent.click(screen.getByTestId("toggle-action"));
            });

            const actionCol = hookRef.visibleColumns.find((c) => c.id === "action");
            expect(actionCol).toBeDefined();
            expect(screen.getByTestId("visible-count")).toHaveTextContent("5");
        });

        test("persists preferences in localStorage and recovers on remount", () => {
            let hookRef = null;
            const { unmount } = render(
                <HookHarness tableKey="persist_test" onHookData={(d) => (hookRef = d)} />
            );

            act(() => {
                fireEvent.click(screen.getByTestId("toggle-customer"));
            });
            expect(screen.getByTestId("visible-count")).toHaveTextContent("4");
            unmount();

            // Re-mount with same tableKey
            let hookRef2 = null;
            render(
                <HookHarness tableKey="persist_test" onHookData={(d) => (hookRef2 = d)} />
            );
            expect(screen.getByTestId("visible-count")).toHaveTextContent("4");
            expect(
                hookRef2.visibleColumns.find((c) => c.sortField === "customer_name")
            ).toBeUndefined();
        });

        test("resetToDefaults clears persisted preferences and showAllColumns enables all", () => {
            let hookRef = null;
            render(<HookHarness tableKey="reset_test" onHookData={(d) => (hookRef = d)} />);

            act(() => {
                fireEvent.click(screen.getByTestId("toggle-customer"));
            });
            expect(screen.getByTestId("visible-count")).toHaveTextContent("4");

            act(() => {
                fireEvent.click(screen.getByTestId("reset-default"));
            });
            expect(screen.getByTestId("visible-count")).toHaveTextContent("5");

            act(() => {
                fireEvent.click(screen.getByTestId("toggle-customer"));
            });
            expect(screen.getByTestId("visible-count")).toHaveTextContent("4");

            act(() => {
                fireEvent.click(screen.getByTestId("show-all"));
            });
            expect(screen.getByTestId("visible-count")).toHaveTextContent("5");
        });
    });

    describe("TableColumnVisibility UI Component", () => {
        test("renders dropdown toggle button and popover controls", () => {
            const toggleColumn = jest.fn();
            const showAllColumns = jest.fn();
            const resetToDefaults = jest.fn();
            const checkProtected = (col, idx) => col.id === "action";
            const visibleKeys = new Set([
                "reference_code",
                "customer_name",
                "warehouse_name",
                "grand_total",
                "action",
            ]);

            render(
                <IntlProvider locale="en" messages={enMessages}>
                    <TableColumnVisibility
                        columns={mockColumns}
                        visibleKeys={visibleKeys}
                        toggleColumn={toggleColumn}
                        showAllColumns={showAllColumns}
                        resetToDefaults={resetToDefaults}
                        isColumnProtected={checkProtected}
                    />
                </IntlProvider>
            );

            // Toggle button
            const toggleBtn = screen.getByTitle("Column Visibility");
            expect(toggleBtn).toBeInTheDocument();

            // Open dropdown
            act(() => {
                fireEvent.click(toggleBtn);
            });

            expect(screen.getByText("Column Visibility")).toBeInTheDocument();
            expect(screen.getByText("5 of 5 visible")).toBeInTheDocument();
            expect(screen.getByText("Show All")).toBeInTheDocument();
            expect(screen.getByText("Reset to Default")).toBeInTheDocument();

            // Checkboxes
            const checkboxes = screen.getAllByRole("checkbox");
            expect(checkboxes.length).toBe(5);

            // Action checkbox should be disabled (protected)
            const actionCheckbox = screen.getByLabelText("Action");
            expect(actionCheckbox).toBeDisabled();

            // Click an enabled checkbox
            const refCheckbox = screen.getByLabelText("Reference");
            expect(refCheckbox).not.toBeDisabled();
            act(() => {
                fireEvent.click(refCheckbox);
            });
            expect(toggleColumn).toHaveBeenCalledWith("reference_code");

            // Click Show All
            act(() => {
                fireEvent.click(screen.getByText("Show All"));
            });
            expect(showAllColumns).toHaveBeenCalled();

            // Click Reset to Default
            act(() => {
                fireEvent.click(screen.getByText("Reset to Default"));
            });
            expect(resetToDefaults).toHaveBeenCalled();
        });
    });

    describe("TableScrollGuidance Components", () => {
        test("TableScrollHint renders when canScroll=true and hides when canScroll=false", () => {
            const { rerender } = render(
                <IntlProvider locale="en" messages={enMessages}>
                    <TableScrollHint canScroll={false} />
                </IntlProvider>
            );
            expect(screen.queryByTitle("Table has horizontal overflow")).not.toBeInTheDocument();

            rerender(
                <IntlProvider locale="en" messages={enMessages}>
                    <TableScrollHint canScroll={true} />
                </IntlProvider>
            );
            expect(screen.getByTitle("Table has horizontal overflow")).toBeInTheDocument();
            expect(
                screen.getByText("Scroll horizontally to view all columns")
            ).toBeInTheDocument();
            expect(
                screen.getByText("Swipe left/right to view more columns")
            ).toBeInTheDocument();
        });

        test("TableEdgeIndicators renders no edge-fade overlays (shadow-free sticky action)", () => {
            const { container } = render(
                <TableEdgeIndicators
                    canScroll={true}
                    hasLeft={true}
                    hasRight={false}
                    hasStickyAction={true}
                />
            );

            expect(container.querySelector(".table-edge-left")).toBeNull();
            expect(container.querySelector(".table-edge-right")).toBeNull();
            expect(container.querySelector(".table-edge-fade")).toBeNull();
        });

        test("TableScrollProgress renders progress bar reflecting scrollPercent", () => {
            const { container, rerender } = render(
                <TableScrollProgress canScroll={true} scrollPercent={45} />
            );

            const progressBar = container.querySelector(".table-scroll-progress-bar");
            expect(progressBar).toBeInTheDocument();
            expect(progressBar).toHaveStyle({ width: "45%" });

            rerender(
                <TableScrollProgress canScroll={false} scrollPercent={0} />
            );
            expect(
                container.querySelector(".table-scroll-progress-container")
            ).toBeNull();
        });
    });

    describe("useTableScrollDetection Hook", () => {
        const ScrollHarness = ({ mockEl, onData }) => {
            const ref = React.useRef(mockEl);
            const state = useTableScrollDetection(ref, []);
            React.useEffect(() => {
                onData(state);
            });
            return null;
        };

        test("accurately calculates scroll parameters", () => {
            const mockEl = {
                querySelector: jest.fn(() => ({
                    scrollWidth: 1600,
                    clientWidth: 1000,
                    scrollLeft: 300,
                    addEventListener: jest.fn(),
                    removeEventListener: jest.fn(),
                })),
            };

            let data = null;
            render(<ScrollHarness mockEl={mockEl} onData={(d) => (data = d)} />);

            expect(data.canScroll).toBe(true);
            expect(data.hasLeft).toBe(true);
            expect(data.hasRight).toBe(true);
            expect(data.scrollPercent).toBe(50);
        });

        test("handles non-overflowing tables (canScroll = false)", () => {
            const mockEl = {
                querySelector: jest.fn(() => ({
                    scrollWidth: 1000,
                    clientWidth: 1000,
                    scrollLeft: 0,
                    addEventListener: jest.fn(),
                    removeEventListener: jest.fn(),
                })),
            };

            let data = null;
            render(<ScrollHarness mockEl={mockEl} onData={(d) => (data = d)} />);

            expect(data.canScroll).toBe(false);
            expect(data.hasLeft).toBe(false);
            expect(data.hasRight).toBe(false);
            expect(data.scrollPercent).toBe(0);
        });
    });
});
