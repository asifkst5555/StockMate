import React from "react";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCheckCircle,
    faExclamationTriangle,
    faLink,
    faArchive,
} from "@fortawesome/free-solid-svg-icons";

const DependencySummary = ({ inspection }) => {
    if (!inspection) return null;

    const dependencies = Array.isArray(inspection.dependencies)
        ? inspection.dependencies
        : [];
    const canDelete = Boolean(inspection.can_delete);
    const blockingReason = inspection.blocking_reason;
    const stockSummary = inspection.stock_summary || null;

    return (
        <div className="mb-3" data-testid="dependency-summary">
            <div
                className={`alert ${
                    canDelete ? "alert-success" : "alert-warning"
                } d-flex align-items-start gap-2 mb-3`}
                role="status"
            >
                <FontAwesomeIcon
                    icon={canDelete ? faCheckCircle : faExclamationTriangle}
                    className="mt-1"
                />
                <div>
                    <div className="fw-bold">
                        {canDelete
                            ? "No protected historical dependencies found."
                            : "Protected dependencies detected"}
                    </div>
                    <div className="small">
                        {blockingReason ||
                            (canDelete
                                ? "This record has no stock, ledger, or downstream transaction references and may be permanently deleted."
                                : "Permanent deletion is blocked to preserve financial and inventory integrity.")}
                    </div>
                </div>
            </div>

            {stockSummary && (
                <div className="border rounded p-2 mb-3 bg-light small">
                    <span className="fw-semibold me-2">Current Stock Balance:</span>
                    <span>
                        {Number(stockSummary.total_quantity || 0).toLocaleString()} units across{" "}
                        {Number(stockSummary.warehouse_count || 0)} warehouse(s)
                    </span>
                </div>
            )}

            {dependencies.length > 0 && (
                <div className="border rounded p-3 bg-white">
                    <div className="fw-bold small text-uppercase text-muted mb-2">
                        <FontAwesomeIcon icon={faLink} className="me-1" />
                        Linked Historical & Ledger Records ({dependencies.length})
                    </div>
                    <ul className="list-unstyled mb-0 small">
                        {dependencies.map((dep, idx) => (
                            <li
                                key={`${dep.type || "dep"}-${idx}`}
                                className="d-flex justify-content-between align-items-center py-1 border-bottom"
                            >
                                <span>
                                    <strong>{dep.label || dep.type}</strong>
                                    {dep.description ? (
                                        <span className="text-muted ms-1">
                                            — {dep.description}
                                        </span>
                                    ) : null}
                                </span>
                                <span className="badge bg-light-danger text-danger">
                                    {dep.count !== undefined ? dep.count : dep.quantity ?? "Active"}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {!canDelete && inspection.recommended_action === "archive" && (
                <div className="alert alert-info d-flex align-items-center gap-2 mt-3 mb-0 small">
                    <FontAwesomeIcon icon={faArchive} />
                    <span>
                        <strong>Recommended:</strong> Archive this record instead so historical invoices and reports stay accurate while hiding it from active selections.
                    </span>
                </div>
            )}
        </div>
    );
};

export default DependencySummary;
