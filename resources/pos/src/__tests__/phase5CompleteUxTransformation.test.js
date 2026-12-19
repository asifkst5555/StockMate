import React from "react";
import fs from "fs";
import path from "path";
import { render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import { IntlProvider } from "react-intl";
import EmptyComponent from "../components/empty-component/EmptyComponent";

describe("Phase 5 — Complete Application UI/UX Transformation", () => {
    test("EmptyComponent renders StockMate Orange empty-state icon and message when not loading", () => {
        const { container } = render(
            <IntlProvider
                locale="en"
                messages={{ "react-data-table.no-record-found.label": "No records found" }}
            >
                <EmptyComponent isLoading={false} />
            </IntlProvider>
        );

        expect(container.querySelector(".sm-empty-state")).toBeInTheDocument();
        expect(container.querySelector(".sm-empty-state__icon")).toBeInTheDocument();
        expect(screen.getByText("No records found")).toBeInTheDocument();
    });

    test("EmptyComponent renders loading spinner when isLoading is true", () => {
        const { container } = render(
            <IntlProvider locale="en" messages={{}}>
                <EmptyComponent isLoading={true} />
            </IntlProvider>
        );

        expect(container.querySelector(".sm-empty-state")).not.toBeInTheDocument();
    });

    test("stockmate-theme.css defines Phase 5 responsive, empty-state, and focus-visible rules", () => {
        const cssPath = path.resolve(__dirname, "../assets/css/stockmate-theme.css");
        const css = fs.readFileSync(cssPath, "utf8");

        expect(css).toContain("PHASE 5 — GLOBAL RESPONSIVE SHELL, STICKY SIDEBAR & HEADER ARCHITECTURE");
        expect(css).toContain("overflow-x: clip");
        expect(css).toContain(".sm-empty-state__icon");
        expect(css).toContain("outline: 2px solid #F97316");
        expect(css).toContain("@media (max-width: 767.98px)");
    });

    test("pos-redesign.css defines Phase 5 responsive breakpoints for tablet and mobile POS", () => {
        const cssPath = path.resolve(__dirname, "../frontend/components/pos-redesign.css");
        const css = fs.readFileSync(cssPath, "utf8");

        expect(css).toContain("PHASE 5 — POS RESPONSIVE LAYOUT");
        expect(css).toContain("@media (max-width: 1199.98px)");
        expect(css).toContain("@media (max-width: 991.98px)");
        expect(css).toContain("@media (max-width: 575.98px)");
    });
});
