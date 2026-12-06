import React from "react";
import ThemedSelect from "../select/ThemedSelect";

const ReportSortingControl = ({ columns = [], sortBy = "", sortDir = "desc", onChange }) => {
    const columnOptions = [
        { value: "", label: "Default Order" },
        ...columns.map((c) => ({ value: c.key, label: c.label })),
    ];
    const dirOptions = [
        { value: "desc", label: "Descending" },
        { value: "asc", label: "Ascending" },
    ];

    return (
        <div className="row g-2" data-testid="report-sorting-control">
            <div className="col-7">
                <label className="form-label small text-muted mb-1">Sort By</label>
                <ThemedSelect
                    size="sm"
                    value={sortBy}
                    options={columnOptions}
                    isSearchable={false}
                    onChange={(val) => onChange({ sortBy: val || "" })}
                />
            </div>
            <div className="col-5">
                <label className="form-label small text-muted mb-1">Direction</label>
                <ThemedSelect
                    size="sm"
                    value={sortDir}
                    options={dirOptions}
                    isSearchable={false}
                    onChange={(val) => onChange({ sortDir: val || "desc" })}
                />
            </div>
        </div>
    );
};

export default ReportSortingControl;
