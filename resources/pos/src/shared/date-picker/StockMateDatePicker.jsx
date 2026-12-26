import React, { useMemo, useRef } from "react";
import DatePicker from "react-datepicker";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCalendarAlt, faTimes } from "@fortawesome/free-solid-svg-icons";

/**
 * Parse a YYYY-MM-DD string or Date into a local-midnight Date without UTC drift.
 */
export const parseLocalDate = (val) => {
    if (!val) return null;
    if (val instanceof Date) {
        return Number.isNaN(val.getTime()) ? null : val;
    }
    const str = String(val).trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(str);
    if (match) {
        const y = Number(match[1]);
        const m = Number(match[2]) - 1;
        const d = Number(match[3]);
        const dt = new Date(y, m, d);
        return Number.isNaN(dt.getTime()) ? null : dt;
    }
    const parsed = new Date(str);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
};

/**
 * Format a Date into a YYYY-MM-DD string in local time.
 */
export const formatLocalYmd = (date) => {
    if (!(date instanceof Date) || Number.isNaN(date.getTime())) {
        return "";
    }
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, "0");
    const d = String(date.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
};

/**
 * Reusable StockMate-themed Date & Date-Range Picker built on react-datepicker.
 * Preserves YYYY-MM-DD string contracts for filters and forms.
 */
const StockMateDatePicker = ({
    id,
    name,
    value = "",
    onChange,
    selectsRange = false,
    startDate = "",
    endDate = "",
    onRangeChange,
    minDate,
    maxDate,
    excludeDates,
    filterDate,
    placeholder = "YYYY-MM-DD",
    dateFormat = "yyyy-MM-dd",
    size = "md",
    disabled = false,
    required = false,
    isClearable = true,
    usePortal = true,
    className = "",
    ariaLabel,
    isInvalid = false,
}) => {
    const pickerRef = useRef(null);

    const selectedDate = useMemo(() => parseLocalDate(value), [value]);
    const parsedStart = useMemo(() => parseLocalDate(startDate), [startDate]);
    const parsedEnd = useMemo(() => parseLocalDate(endDate), [endDate]);
    const parsedMin = useMemo(() => parseLocalDate(minDate), [minDate]);
    const parsedMax = useMemo(() => parseLocalDate(maxDate), [maxDate]);
    const parsedExclude = useMemo(
        () => (excludeDates ? excludeDates.map(parseLocalDate).filter(Boolean) : undefined),
        [excludeDates]
    );

    const handleSingleChange = (date) => {
        if (!onChange) return;
        onChange(date ? formatLocalYmd(date) : "", date || null);
    };

    const handleRangeUpdate = (dates) => {
        const [start, end] = dates || [null, null];
        if (onRangeChange) {
            onRangeChange([start ? formatLocalYmd(start) : "", end ? formatLocalYmd(end) : ""], dates);
        }
    };

    const handleToday = () => {
        const today = new Date();
        const normalized = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        if (parsedMin && normalized < parsedMin) return;
        if (parsedMax && normalized > parsedMax) return;
        if (selectsRange) {
            handleRangeUpdate([normalized, normalized]);
        } else {
            handleSingleChange(normalized);
        }
        pickerRef.current?.setOpen(false);
    };

    const handleClear = () => {
        if (selectsRange) {
            handleRangeUpdate([null, null]);
        } else {
            handleSingleChange(null);
        }
        pickerRef.current?.setOpen(false);
    };

    const hasValue = selectsRange ? Boolean(parsedStart || parsedEnd) : Boolean(selectedDate);
    const inputSizeClass = size === "sm" ? "form-control-sm sm-datepicker-input-sm" : "";

    return (
        <div
            className={`sm-datepicker-wrap ${
                isInvalid ? "sm-datepicker-wrap--invalid" : ""
            } ${className}`.trim()}
        >
            <DatePicker
                ref={pickerRef}
                id={id}
                name={name}
                selected={selectsRange ? parsedStart : selectedDate}
                startDate={selectsRange ? parsedStart : undefined}
                endDate={selectsRange ? parsedEnd : undefined}
                selectsRange={selectsRange}
                onChange={selectsRange ? handleRangeUpdate : handleSingleChange}
                minDate={parsedMin}
                maxDate={parsedMax}
                excludeDates={parsedExclude}
                filterDate={filterDate}
                dateFormat={dateFormat}
                placeholderText={placeholder}
                disabled={disabled}
                required={required}
                ariaLabelledBy={ariaLabel ? undefined : id}
                showMonthDropdown
                showYearDropdown
                dropdownMode="select"
                autoComplete="off"
                portalId={usePortal ? "stockmate-datepicker-portal" : undefined}
                popperClassName="sm-datepicker-popper"
                calendarClassName="sm-datepicker-calendar"
                wrapperClassName="w-100"
                className={`form-control sm-datepicker-input ${inputSizeClass}`.trim()}
            >
                <div className="sm-datepicker-footer">
                    <button
                        type="button"
                        className="sm-datepicker-action-btn sm-datepicker-today-btn"
                        onClick={handleToday}
                    >
                        Today
                    </button>
                    <button
                        type="button"
                        className="sm-datepicker-action-btn sm-datepicker-clear-btn"
                        onClick={handleClear}
                    >
                        Clear
                    </button>
                </div>
            </DatePicker>

            {isClearable && hasValue && !disabled ? (
                <button
                    type="button"
                    className="sm-datepicker-inline-clear"
                    onClick={handleClear}
                    aria-label="Clear date"
                >
                    <FontAwesomeIcon icon={faTimes} />
                </button>
            ) : null}

            <span className="sm-datepicker-icon" aria-hidden="true">
                <FontAwesomeIcon icon={faCalendarAlt} />
            </span>
        </div>
    );
};

export default StockMateDatePicker;
