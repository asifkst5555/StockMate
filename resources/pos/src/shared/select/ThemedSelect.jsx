import React, { useMemo } from "react";
import Select from "react-select";
import { createOrangeSelectStyles, orangeSelectTheme } from "./orangeSelectTheme";

/**
 * StockMate themed dropdown built on react-select.
 * Accepts primitive values (string/number) and options [{ value, label }].
 */
const ThemedSelect = ({
    options = [],
    value = "",
    onChange,
    placeholder = "Select...",
    isSearchable,
    isClearable = false,
    isDisabled = false,
    inputId,
    name,
    className = "",
    size = "md",
    ariaLabel,
    menuPortal = true,
    isInvalid = false,
}) => {
    const normalizedOptions = useMemo(
        () =>
            (options || []).map((opt) =>
                typeof opt === "object" && opt !== null
                    ? {
                          value: opt.value ?? "",
                          label: String(opt.label ?? opt.value ?? ""),
                          ...(opt.isDisabled ? { isDisabled: true } : {}),
                      }
                    : { value: opt, label: String(opt) }
            ),
        [options]
    );

    const selectedOption = useMemo(() => {
        if (value && typeof value === "object" && "value" in value) {
            return value;
        }
        const match = normalizedOptions.find((opt) => String(opt.value) === String(value ?? ""));
        return match || null;
    }, [normalizedOptions, value]);

    const styles = useMemo(
        () =>
            createOrangeSelectStyles({
                control: (base, state) => ({
                    ...base,
                    minHeight: size === "sm" ? "36px" : "40px",
                    fontSize: size === "sm" ? "13px" : "14px",
                    ...(isInvalid
                        ? {
                              borderColor: "#DC2626",
                              boxShadow: state.isFocused
                                  ? "0 0 0 0.2rem rgba(220, 38, 38, 0.20)"
                                  : "none",
                              "&:hover": { borderColor: "#DC2626" },
                          }
                        : {}),
                }),
                valueContainer: (base) => ({
                    ...base,
                    padding: size === "sm" ? "1px 8px" : "2px 10px",
                }),
                dropdownIndicator: (base) => ({
                    ...base,
                    padding: size === "sm" ? "5px 6px" : "8px",
                }),
                menu: (base) => ({
                    ...base,
                    minWidth: "100%",
                    width: "max-content",
                    maxWidth: "min(360px, 90vw)",
                }),
                menuPortal: (base) => ({
                    ...base,
                    zIndex: 1090,
                }),
            }),
        [size, isInvalid]
    );

    const autoSearchable =
        typeof isSearchable === "boolean" ? isSearchable : normalizedOptions.length > 6;

    return (
        <div className={`sm-themed-select ${className}`.trim()}>
            {name ? <input type="hidden" name={name} value={selectedOption?.value ?? ""} /> : null}
            <Select
                inputId={inputId}
                aria-label={ariaLabel}
                options={normalizedOptions}
                value={selectedOption}
                onChange={(opt) => {
                    if (onChange) {
                        onChange(opt ? opt.value : "", opt);
                    }
                }}
                placeholder={placeholder}
                isSearchable={autoSearchable}
                isClearable={isClearable}
                isDisabled={isDisabled}
                theme={orangeSelectTheme}
                styles={styles}
                menuPortalTarget={
                    menuPortal && typeof document !== "undefined" ? document.body : null
                }
                menuPosition={menuPortal ? "fixed" : "absolute"}
                classNamePrefix="sm-select"
            />
        </div>
    );
};

export default ThemedSelect;
