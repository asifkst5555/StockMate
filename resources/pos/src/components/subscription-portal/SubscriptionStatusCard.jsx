import React from "react";
import { formatPortalDate } from "../../shared/dateFormat";

const STATE_CONFIG = {
    TRIAL:           { label: "Trial",          badgeClass: "bg-info text-white",        icon: "fa-flask" },
    ACTIVE:          { label: "Active",         badgeClass: "bg-success text-white",     icon: "fa-check-circle" },
    GRACE_PERIOD:    { label: "Grace Period",   badgeClass: "bg-warning text-dark",      icon: "fa-clock-o" },
    PAST_DUE:        { label: "Past Due",       badgeClass: "bg-warning text-dark",      icon: "fa-exclamation-circle" },
    EXPIRED:         { label: "Expired",        badgeClass: "bg-danger text-white",      icon: "fa-times-circle" },
    PENDING_PAYMENT: { label: "Pending Review", badgeClass: "bg-info text-white",        icon: "fa-hourglass-half" },
    SUSPENDED:       { label: "Suspended",      badgeClass: "bg-secondary text-white",   icon: "fa-pause-circle" },
    CANCELLED:       { label: "Cancelled",      badgeClass: "bg-dark text-white",        icon: "fa-ban" },
};

const SubscriptionStatusCard = ({
    subscription,
    lifecycleState,
    daysRemaining,
    graceDaysRemaining,
    isTrial,
    isInGrace,
    isOwner,
    loading,
    error,
    onRetry,
    onUpgrade,
}) => {
    const config = STATE_CONFIG[lifecycleState] || {
        label: lifecycleState || "Unknown",
        badgeClass: "bg-secondary text-white",
        icon: "fa-question-circle",
    };

    const parsedAmount = parseFloat(subscription?.plan_amount ?? 0);
    const isFreePlan = Number.isFinite(parsedAmount) && parsedAmount === 0;
    const isExpiredOrGrace = ["EXPIRED", "GRACE_PERIOD", "PAST_DUE"].includes(lifecycleState);

    return (
        <div className="sm-sub-card h-100" data-testid="subscription-status-card">
            <div className="sm-sub-card-header d-flex align-items-center justify-content-between gap-2">
                <div>
                    <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>Current Subscription</h4>
                    <span className="text-muted small">Active plan, billing cycle, and status</span>
                </div>
                {lifecycleState && (
                    <span className={`badge ${config.badgeClass} px-3 py-2 rounded-pill`}>
                        <i className={`fa ${config.icon} me-1`} />
                        {config.label}
                    </span>
                )}
            </div>

            <div className="sm-sub-card-body">
                {loading ? (
                    <div className="d-flex flex-column gap-3" data-testid="subscription-loading-skeleton">
                        <div className="sm-quota-skeleton-line" style={{ width: "60%", height: "24px" }} />
                        <div className="sm-quota-skeleton-line" style={{ width: "40%" }} />
                        <div className="sm-sub-meta-grid mt-2">
                            <div className="sm-quota-skeleton-line" style={{ height: "54px" }} />
                            <div className="sm-quota-skeleton-line" style={{ height: "54px" }} />
                            <div className="sm-quota-skeleton-line" style={{ height: "54px" }} />
                            <div className="sm-quota-skeleton-line" style={{ height: "54px" }} />
                        </div>
                    </div>
                ) : error ? (
                    <div className="text-center py-4" data-testid="subscription-error-state">
                        <i className="fa fa-exclamation-triangle text-danger fs-2 mb-2 d-block" />
                        <p className="text-muted small mb-3">{error}</p>
                        {onRetry && (
                            <button type="button" className="btn btn-sm sm-btn-orange px-3" onClick={onRetry}>
                                <i className="fa fa-rotate-right me-1" />
                                Retry
                            </button>
                        )}
                    </div>
                ) : !subscription ? (
                    <div className="text-center py-4 text-muted">
                        <i className="fa fa-credit-card fa-2x mb-2 d-block" style={{ color: "#F97316" }} />
                        <p className="mb-3">No active subscription found. Browse plans to get started.</p>
                        {isOwner && onUpgrade && (
                            <button type="button" className="btn btn-sm sm-btn-orange px-3" onClick={onUpgrade}>
                                Browse Plans
                            </button>
                        )}
                    </div>
                ) : (
                    <div className="d-flex flex-column gap-3">
                        <div className="sm-sub-status-hero d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div>
                                <div className="d-flex align-items-center gap-2 mb-1">
                                    <h3 className="fw-bold mb-0" style={{ color: "#092B48" }}>
                                        {subscription.plan_name || "—"}
                                    </h3>
                                    {subscription.plan_tier && (
                                        <span className="badge sm-category-count-badge text-uppercase">
                                            {subscription.plan_tier}
                                        </span>
                                    )}
                                </div>
                                <div className="text-muted small">
                                    {isFreePlan ? (
                                        <span>Free Plan ({subscription.plan?.frequency_label || "no charge"})</span>
                                    ) : (
                                        <span>
                                            <strong style={{ color: "#092B48" }}>
                                                {subscription.currency_symbol}
                                                {subscription.plan_amount}
                                            </strong>{" "}
                                            / {subscription.plan?.frequency_label || "period"}
                                        </span>
                                    )}
                                </div>
                            </div>
                            {isOwner && onUpgrade && (
                                <button
                                    type="button"
                                    className="btn btn-sm sm-btn-orange px-3"
                                    onClick={onUpgrade}
                                >
                                    <i className="fa fa-arrow-circle-up me-1" />
                                    {isTrial
                                        ? "Upgrade to Paid Plan"
                                        : isExpiredOrGrace
                                        ? "Renew / Upgrade"
                                        : "Change Plan"}
                                </button>
                            )}
                        </div>

                        <div className="sm-sub-meta-grid">
                            <div className="sm-sub-meta-item">
                                <div className="sm-sub-meta-label">Start Date</div>
                                <div className="sm-sub-meta-value">{formatPortalDate(subscription.start_date)}</div>
                            </div>
                            <div className="sm-sub-meta-item">
                                <div className="sm-sub-meta-label">
                                    {isTrial ? "Trial Ends" : isFreePlan ? "Plan Valid Until" : "End / Renewal Date"}
                                </div>
                                <div className="sm-sub-meta-value">{formatPortalDate(subscription.end_date)}</div>
                            </div>

                            {isTrial && (
                                <div className="sm-sub-meta-item">
                                    <div className="sm-sub-meta-label">Trial Days Remaining</div>
                                    <div className="sm-sub-meta-value" style={{ color: "#EA580C" }}>
                                        {daysRemaining ?? 0} {daysRemaining === 1 ? "day" : "days"}
                                    </div>
                                </div>
                            )}

                            {!isTrial && daysRemaining > 0 && (
                                <div className="sm-sub-meta-item">
                                    <div className="sm-sub-meta-label">Days Remaining</div>
                                    <div className="sm-sub-meta-value text-success">
                                        {daysRemaining} {daysRemaining === 1 ? "day" : "days"}
                                    </div>
                                </div>
                            )}

                            {isInGrace && (
                                <div className="sm-sub-meta-item">
                                    <div className="sm-sub-meta-label">Grace Days Remaining</div>
                                    <div className="sm-sub-meta-value text-warning">
                                        {graceDaysRemaining ?? 0} {graceDaysRemaining === 1 ? "day" : "days"}
                                    </div>
                                </div>
                            )}

                            <div className="sm-sub-meta-item">
                                <div className="sm-sub-meta-label">Payment Method</div>
                                <div className="sm-sub-meta-value">{subscription.payment_type_label || "—"}</div>
                            </div>
                            <div className="sm-sub-meta-item">
                                <div className="sm-sub-meta-label">Subscription Status</div>
                                <div className="sm-sub-meta-value">{subscription.status_label || "—"}</div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
};

export default SubscriptionStatusCard;
