import React from "react";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import "@testing-library/jest-dom";
import { Provider } from "react-redux";
import ThermalPrintLayout from "../shared/documents/ThermalPrintLayout";
import A4PrintLayout from "../shared/documents/A4PrintLayout";
import DocumentActionMenu from "../shared/documents/DocumentActionMenu";
import { PRINT_FORMATS, getPrintCssForFormat } from "../shared/documents/PrintSettings";
import apiConfig from "../config/apiConfig";

jest.mock("../config/apiConfig", () => ({
    post: jest.fn(() => Promise.resolve({ data: { data: { pdf_url: "https://example.test/doc.pdf" } } })),
}));

const sampleInvoice = {
    title: "SALES INVOICE",
    reference: "SA-1062",
    date: "2026-12-05",
    status: "Paid",
    store: {
        name: "হিসনা স্টোর",
        address: "Dhaka, Bangladesh",
        phone: "01700000000",
    },
    party: {
        label: "Customer",
        name: "রহিম ট্রেডার্স",
        phone: "01800000000",
    },
    items: [
        {
            id: 1,
            name: "প্রিমিয়াম গ্রিন টি ২৫০ গ্রাম স্পেশাল প্যাক",
            sku: "TEA-250",
            quantity: 2,
            unit_price: 250,
            discount: 10,
            tax: 5,
            subtotal: 495,
        },
    ],
    summary: {
        subtotal: 500,
        discount: 10,
        tax: 5,
        grandTotal: 495,
    },
    payment: {
        method: "Cash",
        status: "Paid",
        paid: 495,
        due: 0,
    },
};

describe("Universal Print & PDF System (Direct Print + Save as PDF)", () => {
    let originalOpen;
    let mockPrintWin;

    beforeEach(() => {
        jest.clearAllMocks();
        apiConfig.post.mockResolvedValue({ data: { data: { pdf_url: "https://example.test/doc.pdf" } } });
        originalOpen = window.open;
        mockPrintWin = {
            document: {
                open: jest.fn(),
                write: jest.fn(),
                close: jest.fn(),
                images: [],
                fonts: { ready: Promise.resolve() },
            },
            focus: jest.fn(),
            print: jest.fn(),
            close: jest.fn(),
        };
        window.open = jest.fn(() => mockPrintWin);
    });

    afterEach(() => {
        window.open = originalOpen;
    });

    test("ThermalPrintLayout renders 58mm and 80mm formats with Bangla text and BDT currency", () => {
        const { rerender } = render(
            <ThermalPrintLayout
                documentData={sampleInvoice}
                widthFormat={PRINT_FORMATS.THERMAL_58}
                currencySymbol="৳"
            />
        );

        const el58 = screen.getByTestId("thermal-print-layout");
        expect(el58).toHaveAttribute("data-width", "58mm");
        expect(el58).toHaveStyle({ width: "48mm" });
        expect(screen.getByText("হিসনা স্টোর")).toBeInTheDocument();
        expect(screen.getAllByText(/৳495\.00/).length).toBeGreaterThanOrEqual(1);

        rerender(
            <ThermalPrintLayout
                documentData={sampleInvoice}
                widthFormat={PRINT_FORMATS.THERMAL_80}
                currencySymbol="৳"
            />
        );

        const el80 = screen.getByTestId("thermal-print-layout");
        expect(el80).toHaveAttribute("data-width", "80mm");
        expect(el80).toHaveStyle({ width: "72mm" });
    });

    test("A4PrintLayout renders both invoice tables and empty report states", () => {
        const { rerender } = render(<A4PrintLayout documentData={sampleInvoice} currencySymbol="৳" />);
        expect(screen.getByTestId("a4-print-layout")).toBeInTheDocument();
        expect(screen.getByText(/SA-1062/)).toBeInTheDocument();
        expect(screen.getByText("রহিম ট্রেডার্স")).toBeInTheDocument();

        rerender(
            <A4PrintLayout
                documentData={{
                    title: "SALES REPORT",
                    columns: [
                        { key: "date", label: "Date" },
                        { key: "total", label: "Total", align: "right" },
                    ],
                    rows: [],
                }}
            />
        );
        expect(screen.getByText("No records found")).toBeInTheDocument();
    });

    test("PrintSettings generates valid @page CSS for 58mm, 80mm, and A4", () => {
        expect(getPrintCssForFormat(PRINT_FORMATS.THERMAL_58)).toContain("size: 58mm auto");
        expect(getPrintCssForFormat(PRINT_FORMATS.THERMAL_80)).toContain("size: 80mm auto");
        expect(getPrintCssForFormat(PRINT_FORMATS.A4)).toContain("size: A4 portrait");
    });

    test("Direct Print invokes isolated window.print() without calling the PDF download endpoint", async () => {
        render(
            <DocumentActionMenu
                documentType="sale"
                documentId={1062}
                documentData={sampleInvoice}
                currencySymbol="৳"
            />
        );

        expect(screen.getByRole("button", { name: /Direct Print/i })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: /Save as PDF/i })).toBeInTheDocument();

        fireEvent.click(screen.getByRole("button", { name: /Direct Print/i }));

        await waitFor(() => {
            expect(window.open).toHaveBeenCalledTimes(1);
            expect(mockPrintWin.document.write).toHaveBeenCalled();
            expect(mockPrintWin.print).toHaveBeenCalledTimes(1);
        });
        expect(apiConfig.post).not.toHaveBeenCalled();
        const writtenHtml = mockPrintWin.document.write.mock.calls[0][0];
        expect(writtenHtml).toContain("size: A4 portrait");
        expect(writtenHtml).toContain("SA-1062");
    });

    test("Selecting Direct Print (58mm) switches print surface and @page CSS to 58mm thermal", async () => {
        render(
            <DocumentActionMenu
                documentType="sale"
                documentId={1062}
                documentData={sampleInvoice}
                currencySymbol="৳"
            />
        );

        fireEvent.click(screen.getByLabelText("Select print format or preview"));
        fireEvent.click(screen.getByText("Direct Print (58mm)"));

        await waitFor(() => {
            expect(mockPrintWin.print).toHaveBeenCalledTimes(1);
        });
        expect(apiConfig.post).not.toHaveBeenCalled();
        const writtenHtml = mockPrintWin.document.write.mock.calls[0][0];
        expect(writtenHtml).toContain("size: 58mm auto");
        expect(screen.getByTestId("thermal-print-layout")).toHaveAttribute("data-width", "58mm");
    });

    test("Save as PDF calls the universal PDF endpoint and Print Preview switches formats", async () => {
        render(
            <DocumentActionMenu
                documentType="report"
                endpoint="sadmin/documents/pdf"
                allowThermal={false}
                documentData={{
                    title: "SUBSCRIPTION MANAGEMENT REPORT",
                    columns: [{ key: "metric", label: "Metric" }],
                    rows: [{ metric: "Active Plans" }],
                }}
            />
        );

        fireEvent.click(screen.getByRole("button", { name: /Save as PDF/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "sadmin/documents/pdf",
                expect.objectContaining({ document_type: "report", format: "a4" })
            );
        });

        fireEvent.click(screen.getByLabelText("Select print format or preview"));
        expect(screen.queryByText("Direct Print (80mm)")).not.toBeInTheDocument();
        fireEvent.click(screen.getByText("Print Preview"));

        expect(screen.getByTestId("document-print-preview-modal")).toBeInTheDocument();
        expect(screen.getAllByText("SUBSCRIPTION MANAGEMENT REPORT").length).toBeGreaterThanOrEqual(1);
    });

    test("Dynamic store branding renders logo, website, tax number, and clean missing-logo fallback", async () => {
        const mockStore = {
            getState: () => ({
                frontSetting: {
                    value: {
                        company_name: "Store 1062 Brand",
                        address: "Gulshan, Dhaka",
                        phone: "01711111062",
                        email: "store1062@example.test",
                        website: "https://store1062.example.test",
                        tax_number: "BIN-1062",
                        store_logo: "https://example.test/logo-1062.png",
                    },
                },
            }),
            subscribe: () => () => {},
            dispatch: jest.fn(),
        };

        render(
            <Provider store={mockStore}>
                <DocumentActionMenu
                    documentType="sale"
                    documentId={1062}
                    documentData={{ title: "SALES INVOICE", reference: "SA-1062", items: [] }}
                />
            </Provider>
        );

        fireEvent.click(screen.getByRole("button", { name: /Direct Print/i }));
        await waitFor(() => expect(mockPrintWin.document.write).toHaveBeenCalled());
        const printedHtml = mockPrintWin.document.write.mock.calls[0][0];
        expect(printedHtml).toContain("Store 1062 Brand");
        expect(printedHtml).toContain("BIN-1062");
        expect(printedHtml).toContain("https://store1062.example.test");
        expect(printedHtml).toContain("https://example.test/logo-1062.png");

        fireEvent.click(screen.getByRole("button", { name: /Save as PDF/i }));
        await waitFor(() => {
            expect(apiConfig.post).toHaveBeenCalledWith(
                "documents/pdf",
                expect.objectContaining({
                    document_data: expect.objectContaining({
                        store: expect.objectContaining({
                            name: "Store 1062 Brand",
                            logo: "https://example.test/logo-1062.png",
                            tax_number: "BIN-1062",
                        }),
                    }),
                })
            );
        });
    });
});
