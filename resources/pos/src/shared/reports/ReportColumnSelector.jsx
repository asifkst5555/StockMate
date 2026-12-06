import React, { useState } from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faArrowDown, faArrowUp, faGripVertical } from "@fortawesome/free-solid-svg-icons";

/**
 * Show/hide and drag-and-drop (plus keyboard up/down) column selector.
 */
const ReportColumnSelector = ({ columns = [], selectedColumns = [], onChange }) => {
    const [dragIndex, setDragIndex] = useState(null);

    const orderedKeys = [
        ...selectedColumns.filter((k) => columns.some((c) => c.key === k)),
        ...columns.map((c) => c.key).filter((k) => !selectedColumns.includes(k)),
    ];

    const toggleColumn = (key) => {
        if (selectedColumns.includes(key)) {
            if (selectedColumns.length <= 1) {
                return;
            }
            onChange(selectedColumns.filter((k) => k !== key));
        } else {
            onChange([...selectedColumns, key]);
        }
    };

    const moveColumn = (key, dir) => {
        const active = [...selectedColumns];
        const idx = active.indexOf(key);
        if (idx === -1) return;
        const target = idx + dir;
        if (target < 0 || target >= active.length) return;
        [active[idx], active[target]] = [active[target], active[idx]];
        onChange(active);
    };

    const handleDrop = (targetKey) => {
        if (dragIndex === null) return;
        const sourceKey = orderedKeys[dragIndex];
        setDragIndex(null);
        if (!sourceKey || sourceKey === targetKey) return;
        const active = [...selectedColumns];
        const fromIdx = active.indexOf(sourceKey);
        const toIdx = active.indexOf(targetKey);
        if (fromIdx === -1 || toIdx === -1) return;
        active.splice(fromIdx, 1);
        active.splice(toIdx, 0, sourceKey);
        onChange(active);
    };

    return (
        <div data-testid="report-column-selector">
            <div className="small fw-semibold text-muted mb-2">Columns (Show / Hide / Reorder)</div>
            <div className="d-flex flex-column gap-1" style={{ maxHeight: "220px", overflowY: "auto" }}>
                {orderedKeys.map((key, idx) => {
                    const col = columns.find((c) => c.key === key);
                    if (!col) return null;
                    const checked = selectedColumns.includes(key);
                    return (
                        <div
                            key={key}
                            draggable={checked}
                            onDragStart={() => setDragIndex(idx)}
                            onDragOver={(e) => e.preventDefault()}
                            onDrop={() => handleDrop(key)}
                            className="d-flex align-items-center justify-content-between px-2 py-1 border rounded bg-white"
                            style={{ fontSize: "0.84rem" }}
                        >
                            <label className="d-flex align-items-center gap-2 mb-0 cursor-pointer">
                                <FontAwesomeIcon icon={faGripVertical} className="text-muted" />
                                <input
                                    type="checkbox"
                                    className="form-check-input mt-0"
                                    checked={checked}
                                    onChange={() => toggleColumn(key)}
                                />
                                <span>{col.label}</span>
                            </label>
                            {checked && (
                                <div className="d-flex align-items-center gap-1">
                                    <button
                                        type="button"
                                        className="btn btn-xs btn-light px-1 py-0"
                                        aria-label={`Move ${col.label} up`}
                                        onClick={() => moveColumn(key, -1)}
                                    >
                                        <FontAwesomeIcon icon={faArrowUp} style={{ fontSize: "0.7rem" }} />
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-xs btn-light px-1 py-0"
                                        aria-label={`Move ${col.label} down`}
                                        onClick={() => moveColumn(key, 1)}
                                    >
                                        <FontAwesomeIcon icon={faArrowDown} style={{ fontSize: "0.7rem" }} />
                                    </button>
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
};

export default ReportColumnSelector;
