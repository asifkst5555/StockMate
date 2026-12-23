import React from "react";

const STATE_CONFIG = {
    active: { label: "Active", className: "bg-light-success text-success" },
    posted: { label: "Posted", className: "bg-light-success text-success" },
    archived: { label: "Archived", className: "bg-light-warning text-warning" },
    voided: { label: "Voided", className: "bg-light-danger text-danger" },
    reversed: { label: "Reversed", className: "bg-light-dark text-dark border border-secondary" },
    pending_approval: { label: "Pending Approval", className: "bg-light-info text-info" },
    draft: { label: "Draft", className: "bg-light-secondary text-secondary" },
};

export const resolveLifecycleState = (record, mode = "auto") => {
    if (!record) return mode === "master" ? "active" : "posted";

    if (record.lifecycle_state) {
        return String(record.lifecycle_state).toLowerCase();
    }

    if (
        mode === "master" ||
        Object.prototype.hasOwnProperty.call(record, "is_active") ||
        Object.prototype.hasOwnProperty.call(record, "archived_at")
    ) {
        if (record.is_active === false || record.is_active === 0) {
            return "archived";
        }
        if (
            Object.prototype.hasOwnProperty.call(record, "status") &&
            (record.status === false || record.status === 0) &&
            record.archived_at
        ) {
            return "archived";
        }
        return "active";
    }

    return "posted";
};

const LifecycleStatusBadge = ({ record, state, mode = "auto", className = "" }) => {
    const resolved = state ? String(state).toLowerCase() : resolveLifecycleState(record, mode);
    const config = STATE_CONFIG[resolved] || {
        label: resolved,
        className: "bg-light-secondary text-secondary",
    };

    const reason = record?.lifecycle_reason || record?.archive_reason;

    return (
        <span
            className={`badge ${config.className} ${className}`}
            title={reason || config.label}
            aria-label={`Lifecycle status: ${config.label}`}
            data-testid={`lifecycle-badge-${resolved}`}
        >
            {config.label}
        </span>
    );
};

export default LifecycleStatusBadge;
