import React from "react";
import ThemedSelect from "../select/ThemedSelect";

const ReportGroupingControl = ({ columns = [], groupBy = "", onChange }) => {
    const groupOptions = [
        { value: "", label: "No Grouping" },
        ...columns
            .filter((c) => c.type !== "currency" && c.type !== "number")
            .map((c) => ({ value: c.key, label: `Group by ${c.label}` })),
    ];

    return (
        <div data-testid="report-grouping-control">
            <label className="form-label small text-muted mb-1">Grouping & Subtotals</label>
            <ThemedSelect
                size="sm"
                value={groupBy}
                options={groupOptions}
                isSearchable={false}
                onChange={(val) => onChange({ groupBy: val || "" })}
            />
        </div>
    );
};

export default ReportGroupingControl;
