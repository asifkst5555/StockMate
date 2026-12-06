import React from "react";

const QUOTA_LABELS = {
    stores:        { label: "Stores",               icon: "fa-store" },
    products:      { label: "Products",             icon: "fa-boxes" },
    warehouses:    { label: "Warehouses",           icon: "fa-warehouse" },
    users:         { label: "Users",                icon: "fa-user-circle" },
    monthly_sales: { label: "Monthly Transactions", icon: "fa-chart-line" },
    customers:     { label: "Customers",            icon: "fa-users" },
    suppliers:     { label: "Suppliers",            icon: "fa-truck" },
};

const getBarColor = (percentage, isOver) => {
    if (isOver || percentage >= 90) return "#EF4444";
    if (percentage >= 70) return "#F59E0B";
    return "#F97316";
};

const QuotaBar = ({ quotaKey, quota }) => {
    const meta = QUOTA_LABELS[quotaKey] || { label: quotaKey, icon: "fa-circle" };
    const used = Number(quota?.used ?? 0);
    const limit = quota?.limit !== null && quota?.limit !== undefined ? Number(quota.limit) : null;
    const isUnlimited = Boolean(quota?.is_unlimited);
    const percentage = Math.min(100, Math.max(0, Number(quota?.percentage ?? 0)));
    const remaining = limit !== null ? Math.max(0, limit - used) : null;

    return (
        <div className="sm-quota-item" data-testid={`quota-item-${quotaKey}`}>
            <div className="d-flex justify-content-between align-items-center mb-2 gap-2">
                <span className="fw-semibold small d-flex align-items-center gap-2" style={{ color: "#092B48" }}>
                    <i className={`fa ${meta.icon}`} style={{ color: "#F97316" }} aria-hidden="true" />
                    {meta.label}
                </span>
                <span className="small fw-semibold" style={{ color: "#374151" }}>
                    {used}
                    {isUnlimited ? " / Unlimited" : ` / ${limit ?? "—"}`}
                </span>
            </div>

            <div className="sm-quota-bar-track mb-1">
                <div
                    role="progressbar"
                    aria-valuenow={isUnlimited ? 100 : percentage}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-label={`${meta.label} usage`}
                    style={{
                        width: isUnlimited ? "100%" : `${percentage}%`,
                        height: "100%",
                        backgroundColor: isUnlimited ? "#FDBA74" : getBarColor(percentage, quota?.is_over),
                        borderRadius: "999px",
                        transition: "width 0.3s ease",
                    }}
                />
            </div>

            <div className="d-flex justify-content-between align-items-center">
                {quota?.is_over ? (
                    <small className="text-danger fw-semibold">
                        <i className="fa fa-exclamation-triangle me-1" />
                        Over limit ({used - (limit ?? 0)} above quota)
                    </small>
                ) : isUnlimited ? (
                    <small className="text-muted">Unlimited capacity</small>
                ) : (
                    <small className="text-muted">{remaining} remaining</small>
                )}
                {!isUnlimited && <small className="text-muted">{percentage}%</small>}
            </div>
        </div>
    );
};

const UsageQuotaCard = ({ usage, loading, error, onRetry }) => {
    const isLoading = typeof loading === "boolean" ? loading : Boolean(loading?.usage);

    return (
        <div className="sm-sub-card h-100" data-testid="usage-quota-card">
            <div className="sm-sub-card-header d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>Usage &amp; Quotas</h4>
                    <span className="text-muted small">
                        {usage?.plan_name ? `Plan: ${usage.plan_name}` : "Current resource consumption"}
                    </span>
                </div>
                {onRetry && !isLoading && (
                    <button
                        type="button"
                        className="btn btn-sm sm-btn-reset"
                        onClick={onRetry}
                        title="Refresh usage metrics"
                        aria-label="Refresh usage metrics"
                    >
                        <i className="fa fa-rotate-right" />
                    </button>
                )}
            </div>

            <div className="sm-sub-card-body">
                {isLoading ? (
                    <div className="d-flex flex-column gap-3" data-testid="usage-loading-skeleton">
                        {[1, 2, 3, 4].map((i) => (
                            <div key={i} className="sm-quota-item">
                                <div className="sm-quota-skeleton-line mb-2" style={{ width: "55%" }} />
                                <div className="sm-quota-skeleton-line" style={{ height: "8px", width: "100%" }} />
                            </div>
                        ))}
                    </div>
                ) : error ? (
                    <div className="text-center py-4" data-testid="usage-error-state">
                        <i className="fa fa-exclamation-triangle text-danger fs-2 mb-2 d-block" />
                        <p className="text-muted small mb-3">{error}</p>
                        {onRetry && (
                            <button type="button" className="btn btn-sm sm-btn-orange px-3" onClick={onRetry}>
                                <i className="fa fa-rotate-right me-1" />
                                Retry
                            </button>
                        )}
                    </div>
                ) : !usage?.quotas || Object.keys(usage.quotas).length === 0 ? (
                    <div className="text-center py-4 text-muted" data-testid="usage-empty-state">
                        <i className="fa fa-chart-bar fs-2 mb-2 d-block" style={{ color: "#F97316" }} />
                        <p className="mb-0 small">No usage data available for this account.</p>
                    </div>
                ) : (
                    <div className="row g-3">
                        {Object.entries(usage.quotas).map(([key, quota]) => (
                            <div key={key} className="col-sm-6 col-lg-12 col-xl-6">
                                <QuotaBar quotaKey={key} quota={quota} />
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
};

export default UsageQuotaCard;
