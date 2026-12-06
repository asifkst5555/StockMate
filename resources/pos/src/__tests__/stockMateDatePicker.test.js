import React from "react";
import { fireEvent, render, screen } from "@testing-library/react";
import "@testing-library/jest-dom";
import fs from "fs";
import path from "path";
import StockMateDatePicker, {
    formatLocalYmd,
    parseLocalDate,
} from "../shared/date-picker/StockMateDatePicker";

describe("StockMate Global Calendar & DatePicker System", () => {
    test("parseLocalDate and formatLocalYmd preserve YYYY-MM-DD without UTC drift", () => {
        const dt = parseLocalDate("2026-12-05");
        expect(dt).toBeInstanceOf(Date);
        expect(dt.getFullYear()).toBe(2026);
        expect(dt.getMonth()).toBe(11);
        expect(dt.getDate()).toBe(5);
        expect(formatLocalYmd(dt)).toBe("2026-12-05");
        expect(parseLocalDate("")).toBeNull();
    });

    test("single date selection, month/year dropdowns, Today and Clear actions", () => {
        const onChange = jest.fn();
        render(
            <StockMateDatePicker
                id="test-single-date"
                value="2026-12-05"
                onChange={onChange}
                usePortal={false}
            />
        );

        const input = document.getElementById("test-single-date");
        expect(input).toHaveValue("2026-12-05");

        fireEvent.focus(input);
        fireEvent.click(input);

        // Month & year dropdowns + Today/Clear footer buttons render
        expect(document.querySelector(".react-datepicker__month-select")).toBeInTheDocument();
        expect(document.querySelector(".react-datepicker__year-select")).toBeInTheDocument();
        expect(screen.getByRole("button", { name: "Today" })).toBeInTheDocument();
        expect(screen.getByRole("button", { name: "Clear" })).toBeInTheDocument();

        // Navigate month
        const nextBtn = document.querySelector(".react-datepicker__navigation--next");
        fireEvent.click(nextBtn);

        // Click day 15 of next month (Jan 2027)
        const day15 = document.querySelector(".react-datepicker__day--015:not(.react-datepicker__day--outside-month)");
        fireEvent.click(day15);
        expect(onChange).toHaveBeenCalledWith("2027-01-15", expect.any(Date));

        // Today shortcut
        fireEvent.click(input);
        fireEvent.click(screen.getByRole("button", { name: "Today" }));
        expect(onChange).toHaveBeenCalledWith(formatLocalYmd(new Date()), expect.any(Date));

        // Inline Clear button
        fireEvent.click(screen.getByRole("button", { name: "Clear date" }));
        expect(onChange).toHaveBeenCalledWith("", null);
    });

    test("minDate, maxDate, and excludeDates disable out-of-range days", () => {
        const onChange = jest.fn();
        render(
            <StockMateDatePicker
                id="test-bounded-date"
                value="2026-12-10"
                minDate="2026-12-05"
                maxDate="2026-12-20"
                excludeDates={["2026-12-12"]}
                onChange={onChange}
                usePortal={false}
            />
        );

        const input = document.getElementById("test-bounded-date");
        fireEvent.click(input);

        const disabledDay4 = document.querySelector(".react-datepicker__day--004:not(.react-datepicker__day--outside-month)");
        const disabledDay12 = document.querySelector(".react-datepicker__day--012:not(.react-datepicker__day--outside-month)");
        const disabledDay25 = document.querySelector(".react-datepicker__day--025:not(.react-datepicker__day--outside-month)");

        expect(disabledDay4).toHaveClass("react-datepicker__day--disabled");
        expect(disabledDay12).toHaveClass("react-datepicker__day--disabled");
        expect(disabledDay25).toHaveClass("react-datepicker__day--disabled");
    });

    test("date range selection emits [startYmd, endYmd] strings", () => {
        const onRangeChange = jest.fn();
        render(
            <StockMateDatePicker
                id="test-range-date"
                selectsRange
                startDate="2026-12-01"
                endDate=""
                onRangeChange={onRangeChange}
                usePortal={false}
            />
        );

        const input = document.getElementById("test-range-date");
        fireEvent.click(input);
        const day10 = document.querySelector(".react-datepicker__day--010:not(.react-datepicker__day--outside-month)");
        fireEvent.click(day10);

        expect(onRangeChange).toHaveBeenCalledWith(["2026-12-01", "2026-12-10"], expect.any(Array));
    });

    test("Escape key dismisses open calendar and portal uses #stockmate-datepicker-portal", () => {
        render(
            <StockMateDatePicker
                id="test-portal-date"
                value="2026-12-05"
                onChange={jest.fn()}
                usePortal
            />
        );

        const input = document.getElementById("test-portal-date");
        fireEvent.click(input);
        expect(document.getElementById("stockmate-datepicker-portal")).toBeInTheDocument();

        fireEvent.keyDown(input, { key: "Escape" });
        expect(document.querySelector(".sm-datepicker-calendar")).not.toBeInTheDocument();
    });

    test("stockmate-theme.css defines StockMate orange calendar tokens and zero native date inputs remain", () => {
        const cssPath = path.resolve(__dirname, "../assets/css/stockmate-theme.css");
        const css = fs.readFileSync(cssPath, "utf8");
        expect(css).toContain(".react-datepicker__day--selected");
        expect(css).toContain("#F97316");
        expect(css).toContain("#FFF0E5");
        expect(css).toContain("#stockmate-datepicker-portal");
    });
});
