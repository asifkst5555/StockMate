import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import ReportCustomizationPanel from "../shared/reports/ReportCustomizationPanel";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    delete: jest.fn(),
}));

const sampleColumns = [
    { key: "date", label: "Date", type: "date" },
    { key: "reference_code", label: "Reference", type: "string" },
    { key: "product_name", label: "Product", type: "string" },
    { key: "grand_total", label: "Grand Total", type: "currency", align: "right" },
];

const sampleRows = [
    { date: "2026-12-05", reference_code: "SA-101", product_name: "চা পাতা ২৫০ গ্রাম", grand_total: 500 },
    { date: "2026-12-04", reference_code: "SA-102", product_name: "মসুর ডাল ১ কেজি", grand_total: 250 },
];

describe("Phase 8 — Universal Customizable Reports & PDF/XLSX/CSV Export", () => {
    let originalOpen;
    let mockWin;

    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.get.mockResolvedValue({ data: { data: [] } });
        apiConfig.post.mockImplementation((url) => {
            if (url.includes("/templates")) {
                return Promise.resolve({
                    data: {
                        data: {
                            id: 11,
                            name: "My Sales View",
                            config_json: { selectedColumns: ["reference_code", "grand_total"], sortBy: "grand_total", sortDir: "asc" },
                        },
                    },
                });
            }
            if (url.includes("/preview")) {
                return Promise.resolve({
                    data: { data: { title: "SALES REPORT", columns: sampleColumns, rows: sampleRows, total_rows: 2 } },
                });
            }
            return Promise.resolve({
                data: { data: { download_url: "https://example.test/export.xlsx", format: "xlsx", total_rows: 2 } },
            });
        });

        originalOpen = window.open;
        mockWin = {
            document: { open: jest.fn(), write: jest.fn(), close: jest.fn(), images: [], fonts: { ready: Promise.resolve() } },
            focus: jest.fn(),
            print: jest.fn(),
            close: jest.fn(),
        };
        window.open = jest.fn(() => mockWin);
    });

    afterEach(() => {
        window.open = originalOpen;
    });

    test("renders Customize Report, Preview, Direct Print, PDF, Excel, and CSV actions", async () => {
        render(
            <ReportCustomizationPanel
                module="sales"
                title="SALES REPORT"
                columns={sampleColumns}
                rows={sampleRows}
                currencySymbol="৳"
            />
        );

        expect(screen.getByRole("button", { name: /Customize Report/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Preview Report/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Direct Print/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Download PDF/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Download Excel/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Download CSV/i })).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Direct Print/i }));
        await waitFor(() => expect(mockWin.print).toHaveBeenCalledTimes(1));
        expect(apiConfig.post).not.toHaveBeenCalled();
    });

    test("allows column hiding, saving template, and exporting XLSX/CSV/PDF", async () => {
        render(
            <ReportCustomizationPanel
                module="sales"
                title="SALES REPORT"
                columns={sampleColumns}
                rows={sampleRows}
                currencySymbol="৳"
            />
        );

        fireEvent.click(screen.getByRole("button", { name: /Customize Report/i }));
        expect(screen.getByTestId("report-column-selector")).toBeInTheDocument();
        expect(screen.getByTestId("saved-report-templates")).toBeInTheDocument();

        // Hide "Reference" column
        fireEvent.click(screen.getByLabelText("Reference"));

        // Save template
        fireEvent.change(screen.getByLabelText("Save Current As"), { target: { value: "Compact Sales" } });
        fireEvent.click(screen.getByRole("button", { name: /Save Template/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "reports/templates",
                expect.objectContaining({ module: "sales", name: "Compact Sales" })
            );
        });

        // Download Excel
        fireEvent.click(screen.getByRole("button", { name: /Download Excel/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "reports/export",
                expect.objectContaining({
                    module: "sales",
                    format: "xlsx",
                    selected_columns: ["date", "product_name", "grand_total"],
                })
            );
        });

        // Download CSV
        fireEvent.click(screen.getByRole("button", { name: /Download CSV/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "reports/export",
                expect.objectContaining({ format: "csv" })
            );
        });
    });

    test("Super Admin ReportCustomizationPanel routes to sadmin/reports/export", async () => {
        render(
            <ReportCustomizationPanel
                module="subscriptions"
                title="SUBSCRIPTION REPORT"
                isSuperAdmin={true}
                columns={[{ key: "plan_name", label: "Plan", type: "string" }]}
                rows={[{ plan_name: "Pro" }]}
            />
        );

        fireEvent.click(screen.getByRole("button", { name: /Download Excel/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "sadmin/reports/export",
                expect.objectContaining({ module: "subscriptions", format: "xlsx" })
            );
        });
    });
});
