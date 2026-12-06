import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import apiBaseURL from "../config/apiConfig";
import ImportWizardPage from "../components/importExport/ImportWizardPage";
import CustomExportPage from "../components/importExport/CustomExportPage";
import CustomReportBuilderPage from "../components/importExport/CustomReportBuilderPage";

jest.mock("react-redux", () => ({
    useDispatch: () => jest.fn(),
    useSelector: jest.fn((selector) =>
        selector({
            stores: [{ id: 1, attributes: { active: true, name: "Main Store" } }],
        })
    ),
}));

jest.mock("../components/MasterLayout", () => ({ children }) => (
    <div data-testid="master-layout">{children}</div>
));

jest.mock("../components/header/HeaderTitle", () => ({ title }) => (
    <h1>{title}</h1>
));

jest.mock("../config/apiConfig", () => ({
    get: jest.fn(),
    post: jest.fn(),
    put: jest.fn(),
    delete: jest.fn(),
}));

const mockReportModulesRestricted = {
    sales: {
        label: "Sales & POS",
        formats: ["xlsx", "csv", "pdf"],
        fields: {
            reference_code: {
                label: "Reference Code",
                type: "string",
                filterable: true,
                sortable: true,
                groupable: false,
                aggregatable: false,
            },
            grand_total: {
                label: "Grand Total",
                type: "number",
                filterable: true,
                sortable: true,
                groupable: false,
                aggregatable: true,
            },
            date: {
                label: "Sale Date",
                type: "date",
                filterable: true,
                sortable: true,
                groupable: true,
                aggregatable: false,
            },
        },
        calculated_metrics: {
            revenue: { label: "Revenue" },
        },
    },
};

const mockReportModulesFull = {
    sales: {
        ...mockReportModulesRestricted.sales,
        calculated_metrics: {
            revenue: { label: "Revenue" },
            actual_cost: { label: "Actual Cost" },
            estimated_cost: { label: "Estimated Cost" },
            gross_profit: { label: "Gross Profit" },
            profit_margin: { label: "Profit Margin" },
        },
    },
};

describe("Phase 4B-5 Import/Export & Custom Reporting UI", () => {
    beforeEach(() => {
        jest.clearAllMocks();
    });

    test("ImportWizardPage loads modules and job history and renders mapping/reconciliation controls", async () => {
        apiBaseURL.get.mockImplementation((url) => {
            if (url === "import-jobs/modules") {
                return Promise.resolve({
                    data: {
                        data: {
                            products: {
                                label: "Products & Pricing",
                                fields: ["name", "code", "product_price"],
                                required_fields: ["name", "code"],
                            },
                        },
                    },
                });
            }
            if (url.startsWith("import-jobs?store_id=")) {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 42,
                                module: "products",
                                mode: "master_data",
                                duplicate_strategy: "skip",
                                status: "completed",
                                total_rows: 10,
                                successful_rows: 9,
                                processed_rows: 10,
                                failed_rows: 1,
                            },
                        ],
                    },
                });
            }
            return Promise.resolve({ data: { data: {} } });
        });

        render(<ImportWizardPage />);

        await waitFor(() => {
            expect(screen.getByText(/Data Import Wizard/i)).toBeInTheDocument();
            expect(screen.getByText("#42")).toBeInTheDocument();
            expect(screen.getByText("master_data")).toBeInTheDocument();
        });

        expect(screen.getByRole("button", { name: /Reconcile/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Rollback/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Failed CSV/i })).toBeInTheDocument();
    });

    test("CustomExportPage respects RBAC-filtered module fields, runs preview, and renders export history", async () => {
        apiBaseURL.get.mockImplementation((url) => {
            if (url === "custom-reports/modules") {
                return Promise.resolve({ data: { data: mockReportModulesRestricted } });
            }
            if (url.startsWith("custom-reports/exports?store_id=")) {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 7,
                                module: "sales",
                                format: "xlsx",
                                status: "completed",
                                row_count: 15,
                                expires_at: "2026-12-10T10:00:00Z",
                            },
                        ],
                    },
                });
            }
            return Promise.resolve({ data: { data: {} } });
        });

        apiBaseURL.post.mockResolvedValue({
            data: {
                data: {
                    columns: ["reference_code", "grand_total"],
                    rows: [{ reference_code: "SL-001", grand_total: 250 }],
                    row_count: 1,
                },
            },
        });

        render(<CustomExportPage />);

        await waitFor(() => {
            expect(screen.getAllByText("Reference Code").length).toBeGreaterThanOrEqual(1);
        });

        // Restricted cost field is not rendered when absent from API response
        expect(screen.queryByText(/Product Cost/i)).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Preview Dataset/i }));

        await waitFor(() => {
            expect(apiBaseURL.post).toHaveBeenCalledWith(
                "custom-reports/preview",
                expect.objectContaining({
                    store_id: 1,
                    module: "sales",
                })
            );
            expect(screen.getByText("SL-001")).toBeInTheDocument();
        });

        expect(screen.getByRole("button", { name: /Download/i })).toBeInTheDocument();
    });

    test("CustomReportBuilderPage supports AND/OR filters, financial metrics, templates, and schedules", async () => {
        apiBaseURL.get.mockImplementation((url) => {
            if (url === "custom-reports/modules") {
                return Promise.resolve({ data: { data: mockReportModulesFull } });
            }
            if (url.startsWith("custom-reports/templates")) {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 10,
                                name: "Monthly Margin",
                                module: "sales",
                                visibility: "store_shared",
                                config_json: { columns: ["reference_code"] },
                            },
                        ],
                    },
                });
            }
            if (url.startsWith("custom-reports/schedules")) {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 5,
                                report_template_id: 10,
                                frequency: "weekly",
                                run_at: "08:00",
                                format: "xlsx",
                            },
                        ],
                    },
                });
            }
            return Promise.resolve({ data: { data: {} } });
        });

        render(<CustomReportBuilderPage />);

        await waitFor(() => {
            expect(screen.getByText(/Actual Cost \(Sale-Time\)/i)).toBeInTheDocument();
            expect(screen.getByText(/Estimated Cost \(Current Product Fallback\)/i)).toBeInTheDocument();
            expect(screen.getByText(/Profit Margin \(%\)/i)).toBeInTheDocument();
        });

        fireEvent.change(screen.getByLabelText(/Filter Logic/i), {
            target: { value: "OR" },
        });
        expect(screen.getByText(/Filters \(OR\)/i)).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Saved Templates \(1\)/i }));
        expect(screen.getByText("Monthly Margin")).toBeInTheDocument();
        expect(screen.getByText("Store Shared")).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Scheduled Reports \(1\)/i }));
        expect(screen.getAllByText(/weekly/i).length).toBeGreaterThanOrEqual(2);
    });
});
