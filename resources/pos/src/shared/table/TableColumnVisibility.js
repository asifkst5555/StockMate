import React, { useMemo, useState, useEffect, useCallback } from "react";
import PropTypes from "prop-types";
import { Dropdown } from "react-bootstrap";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faTableColumns,
    faLock,
    faCheckDouble,
    faRotateLeft,
} from "@fortawesome/free-solid-svg-icons";
import { getFormattedMessage } from "../sharedMethod";

/**
 * Derives a consistent, unique string identifier for a column definition.
 */
export const getColumnKey = (col, index) => {
    if (col.id) return String(col.id);
    if (col.sortField) return String(col.sortField);
    if (typeof col.name === "string" && col.name.trim()) return col.name.trim();
    if (col.name?.props?.id) return String(col.name.props.id);
    return `col_${index}`;
};

/**
 * Determines whether a column is protected (cannot be hidden by user).
 * Action columns, essential identifier columns, or explicitly protected columns are locked.
 */
export const isColumnProtected = (col, index, totalCols, protectedList = []) => {
    if (col.isProtected === true) return true;
    const key = getColumnKey(col, index);
    if (protectedList.includes(key)) return true;

    // Detect action column by name ID, string value, or common identifiers
    const nameId =
        col.name?.props?.id || (typeof col.name === "string" ? col.name : "");
    const lowerName = String(nameId).toLowerCase();
    if (
        lowerName.includes("action") ||
        lowerName.includes("react-data-table.action.column.label")
    ) {
        return true;
    }

    // Last column with custom actions / cell buttons
    if (index === totalCols - 1 && !col.sortField && (col.button || col.cell)) {
        return true;
    }

    return false;
};

/**
 * Custom hook to manage and persist column visibility preferences in localStorage.
 */
export function useColumnVisibility(tableKey, originalColumns = [], protectedKeys = []) {
    const getStorageKey = useCallback(() => {
        let userKey = "default";
        try {
            const user = localStorage.getItem("user") || "user";
            userKey = user.replace(/[^a-zA-Z0-9]/g, "_");
        } catch (e) {}
        const safeTableKey = String(
            tableKey || (typeof window !== "undefined" ? window.location.pathname : "") || "table"
        ).replace(/[^a-zA-Z0-9]/g, "_");
        return `stockmate_col_vis_${safeTableKey}_${userKey}`;
    }, [tableKey]);

    const loadSavedKeys = useCallback(() => {
        const storageKey = getStorageKey();
        try {
            const saved = localStorage.getItem(storageKey);
            if (saved) {
                const parsed = JSON.parse(saved);
                if (Array.isArray(parsed) && parsed.length > 0) {
                    return new Set(parsed);
                }
            }
        } catch (e) {
            console.warn("Failed to load table column preferences:", e);
        }
        return new Set(originalColumns.map((c, i) => getColumnKey(c, i)));
    }, [getStorageKey, originalColumns]);

    const [visibleKeys, setVisibleKeys] = useState(loadSavedKeys);

    // Sync if tableKey changes
    useEffect(() => {
        setVisibleKeys(loadSavedKeys());
    }, [getStorageKey]);

    const toggleColumn = useCallback(
        (key) => {
            setVisibleKeys((prev) => {
                const next = new Set(prev);
                if (next.has(key)) {
                    // Prevent hiding the very last remaining visible column
                    if (next.size <= 1) return prev;
                    next.delete(key);
                } else {
                    next.add(key);
                }
                try {
                    localStorage.setItem(
                        getStorageKey(),
                        JSON.stringify(Array.from(next))
                    );
                } catch (e) {}
                return next;
            });
        },
        [getStorageKey]
    );

    const showAllColumns = useCallback(() => {
        const allKeys = new Set(originalColumns.map((c, i) => getColumnKey(c, i)));
        setVisibleKeys(allKeys);
        try {
            localStorage.setItem(getStorageKey(), JSON.stringify(Array.from(allKeys)));
        } catch (e) {}
    }, [originalColumns, getStorageKey]);

    const resetToDefaults = useCallback(() => {
        try {
            localStorage.removeItem(getStorageKey());
        } catch (e) {}
        const allKeys = new Set(originalColumns.map((c, i) => getColumnKey(c, i)));
        setVisibleKeys(allKeys);
    }, [originalColumns, getStorageKey]);

    // Compute visible columns strictly preserving the original column order
    const visibleColumns = useMemo(() => {
        return originalColumns.filter((col, idx) => {
            const key = getColumnKey(col, idx);
            if (isColumnProtected(col, idx, originalColumns.length, protectedKeys)) {
                return true;
            }
            return visibleKeys.has(key);
        });
    }, [originalColumns, visibleKeys, protectedKeys]);

    return {
        visibleKeys,
        visibleColumns,
        toggleColumn,
        showAllColumns,
        resetToDefaults,
        isColumnProtected: (col, idx) =>
            isColumnProtected(col, idx, originalColumns.length, protectedKeys),
    };
}

/**
 * TableColumnVisibility:
 * Toolbar popover / dropdown component allowing users to show, hide, and reset table columns.
 */
export const TableColumnVisibility = ({
    columns = [],
    visibleKeys,
    toggleColumn,
    showAllColumns,
    resetToDefaults,
    isColumnProtected: checkProtected,
}) => {
    const totalCount = columns.length;
    const visibleCount = useMemo(() => {
        return columns.filter((col, idx) => {
            const key = getColumnKey(col, idx);
            return checkProtected(col, idx) || visibleKeys.has(key);
        }).length;
    }, [columns, visibleKeys, checkProtected]);

    return (
        <Dropdown
            className="column-visibility-dropdown order-1 order-sm-0 me-2 mb-2"
            autoClose="outside"
        >
            <Dropdown.Toggle
                variant="light"
                className="sm-toolbar-btn sm-columns-btn hide-arrow"
                id="columnVisibilityDropdown"
                title="Column Visibility"
                aria-label="Column Visibility"
            >
                <FontAwesomeIcon icon={faTableColumns} className="sm-toolbar-btn__icon" aria-hidden="true" />
                <span className="sm-toolbar-btn__label">Columns</span>
            </Dropdown.Toggle>

            <Dropdown.Menu
                align="end"
                popperConfig={{ strategy: "fixed" }}
                className="sm-colvis-menu column-visibility-menu"
                aria-label="Column Visibility Menu"
            >
                <div className="sm-colvis-inner" data-testid="colvis-inner">
                {/* Header */}
                <div className="sm-colvis-header column-visibility-header">
                    <div className="sm-colvis-header-top">
                        <h6 className="sm-colvis-title m-0">
                            {getFormattedMessage("table.column-visibility.title") ||
                                "Column Visibility"}
                        </h6>
                        <span
                            className="badge sm-colvis-count-badge"
                            data-testid="colvis-count-badge"
                        >
                            {visibleCount} of {totalCount} visible
                        </span>
                    </div>
                    <p className="sm-colvis-subtitle m-0">
                        {getFormattedMessage("table.column-visibility.desc") ||
                            "Choose which columns appear in your table."}
                    </p>
                </div>

                {/* Bulk Actions */}
                <div className="sm-colvis-actions">
                    <button
                        type="button"
                        className="btn btn-sm sm-colvis-btn-show-all"
                        onClick={showAllColumns}
                    >
                        <FontAwesomeIcon icon={faCheckDouble} className="me-1" />
                        {getFormattedMessage("table.column-visibility.show-all") || "Show All"}
                    </button>
                    <button
                        type="button"
                        className="btn btn-sm sm-colvis-btn-reset"
                        onClick={resetToDefaults}
                    >
                        <FontAwesomeIcon icon={faRotateLeft} className="me-1" />
                        {getFormattedMessage("table.column-visibility.reset") || "Reset to Default"}
                    </button>
                </div>

                {/* Columns Checklist */}
                <div className="sm-colvis-list column-visibility-list" role="group" aria-label="Toggle table columns">
                    {columns.map((col, idx) => {
                        const key = getColumnKey(col, idx);
                        const isProtected = checkProtected(col, idx);
                        const isVisible = isProtected || visibleKeys.has(key);

                        // Human-readable fallback title
                        const labelContent = col.name ? (
                            typeof col.name === "function" ? (
                                col.name()
                            ) : (
                                col.name
                            )
                        ) : (
                            col.sortField || `Column ${idx + 1}`
                        );

                        return (
                            <label
                                key={key}
                                htmlFor={`col_vis_${key}`}
                                className={`sm-colvis-item column-visibility-item ${
                                    isProtected ? "is-locked" : ""
                                } ${isVisible ? "is-checked" : ""}`.trim()}
                            >
                                <span className="sm-colvis-item-left">
                                    <input
                                        className="sm-colvis-checkbox"
                                        type="checkbox"
                                        id={`col_vis_${key}`}
                                        checked={isVisible}
                                        disabled={isProtected}
                                        onChange={() => toggleColumn(key)}
                                    />
                                    <span className="sm-colvis-label text-truncate">
                                        {labelContent}
                                    </span>
                                </span>
                                {isProtected && (
                                    <span
                                        title="This column is required"
                                        aria-label="This column is required"
                                        className="sm-colvis-lock"
                                    >
                                        <FontAwesomeIcon icon={faLock} />
                                    </span>
                                )}
                            </label>
                        );
                    })}
                </div>

                {/* Concise Footer */}
                <div className="sm-colvis-footer" data-testid="colvis-footer">
                    <span>Showing {visibleCount} of {totalCount} columns</span>
                </div>
                </div>
            </Dropdown.Menu>
        </Dropdown>
    );
};

TableColumnVisibility.propTypes = {
    columns: PropTypes.array,
    visibleKeys: PropTypes.instanceOf(Set),
    toggleColumn: PropTypes.func,
    showAllColumns: PropTypes.func,
    resetToDefaults: PropTypes.func,
    isColumnProtected: PropTypes.func,
};

export default TableColumnVisibility;
