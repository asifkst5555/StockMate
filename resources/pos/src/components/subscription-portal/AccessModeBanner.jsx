import React from "react";

/**
 * AccessModeBanner — displays warning banners for restricted access modes.
 * Props: accessMode (string), graceDaysRemaining (number)
 */
const AccessModeBanner = ({ accessMode, graceDaysRemaining }) => {
    if (!accessMode || accessMode === "FULL_ACCESS") return null;

    if (accessMode === "GRACE_ACCESS") {
        return (
            <div className="alert alert-warning d-flex align-items-center mb-3" role="alert">
                <i className="fa fa-exclamation-triangle me-2 fs-5" />
                <div>
                    <strong>Grace Period Active</strong> — Your subscription has expired.
                    You have <strong>{graceDaysRemaining ?? 0} day(s)</strong> left to renew before access is restricted.
                    Please renew your plan to continue full access.
                </div>
            </div>
        );
    }

    if (accessMode === "READ_ONLY") {
        return (
            <div className="alert alert-danger d-flex align-items-center mb-3" role="alert">
                <i className="fa fa-lock me-2 fs-5" />
                <div>
                    <strong>Read-Only Access</strong> — Your subscription has expired and the grace period has ended.
                    Your data is safe but write operations are disabled. Please renew your plan.
                </div>
            </div>
        );
    }

    if (accessMode === "RESTRICTED") {
        return (
            <div className="alert alert-danger d-flex align-items-center mb-3" role="alert">
                <i className="fa fa-ban me-2 fs-5" />
                <div>
                    <strong>Access Restricted</strong> — Your account is suspended, pending payment review, or cancelled.
                    Please contact support or renew your subscription to restore access.
                </div>
            </div>
        );
    }

    return null;
};

export default AccessModeBanner;
