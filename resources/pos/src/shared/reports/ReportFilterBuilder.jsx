import React from "react";
import StockMateDatePicker from "../date-picker/StockMateDatePicker";

/**
 * Date range and search filter builder for customizable reports.
 */
const ReportFilterBuilder = ({
    startDate = "",
    endDate = "",
    search = "",
    onChange,
}) => {
    return (
        <div className="row g-2" data-testid="report-filter-builder">
            <div className="col-md-4">
                <label className="form-label small text-muted mb-1">Start Date</label>
                <StockMateDatePicker
                    value={startDate}
                    onChange={(val) => onChange({ startDate: val || "" })}
                    placeholder="Start date"
                    clearable
                />
            </div>
            <div className="col-md-4">
                <label className="form-label small text-muted mb-1">End Date</label>
                <StockMateDatePicker
                    value={endDate}
                    onChange={(val) => onChange({ endDate: val || "" })}
                    placeholder="End date"
                    clearable
                />
            </div>
            <div className="col-md-4">
                <label className="form-label small text-muted mb-1" htmlFor="report-custom-search">
                    Search / Reference
                </label>
                <input
                    id="report-custom-search"
                    type="text"
                    className="form-control form-control-sm"
                    placeholder="Filter by reference or text..."
                    value={search}
                    onChange={(e) => onChange({ search: e.target.value })}
                />
            </div>
        </div>
    );
};

export default ReportFilterBuilder;
