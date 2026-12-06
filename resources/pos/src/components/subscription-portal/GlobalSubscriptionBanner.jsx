import React from "react";
import { connect } from "react-redux";
import { useNavigate } from "react-router-dom";
import { ROLES } from "../../constants";
import {
    clearQuotaExceededAlert,
    dismissSubscriptionBanner,
} from "../../store/action/subscriptionPortalAction";

const RESOURCE_LABELS = {
    stores: "Stores",
    products: "Products",
    customers: "Customers",
    suppliers: "Suppliers",
    warehouses: "Warehouses",
    users: "Users",
    monthly_sales: "Monthly Sales",
};

/**
 * GlobalSubscriptionBanner — single global banner rendered inside MasterLayout
 * for lifecycle access modes (GRACE_ACCESS, READ_ONLY, RESTRICTED) and QUOTA_EXCEEDED alerts.
 * Never duplicates banners and never renders for SUPER_ADMIN.
 */
export const GlobalSubscriptionBanner = ({
    loginUser,
    subscription,
    loadingSubscription,
    runtimeStatus,
    quotaAlert,
    dismissedBannerKey,
    dismissSubscriptionBanner,
    clearQuotaExceededAlert,
}) => {
    const navigate = useNavigate();

    if (!loginUser || loginUser.roles === ROLES.SUPER_ADMIN) {
        return null;
    }

    const accessMode = runtimeStatus?.accessMode || subscription?.access_mode || null;
    const lifecycleState = runtimeStatus?.lifecycleState || subscription?.lifecycle_state || null;
    const hasReliableGraceDays =
        !loadingSubscription &&
        subscription &&
        typeof subscription.grace_days_remaining === "number";
    const graceDaysRemaining = hasReliableGraceDays ? subscription.grace_days_remaining : null;
    const isLifecycleEnforced =
        subscription?.lifecycle_enforcement_enabled === true ||
        Boolean(runtimeStatus?.errorCode);

    const handleNavigatePortal = () => {
        navigate("/user/manage-subscription/portal");
    };

    const renderAccessBanner = () => {
        if (!accessMode || accessMode === "FULL_ACCESS") {
            return null;
        }

        if (accessMode === "GRACE_ACCESS") {
            if (dismissedBannerKey === "GRACE_ACCESS") {
                return null;
            }
            return (
                <div
                    className="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                    role="alert"
                    data-testid="global-subscription-banner"
                >
                    <div className="d-flex align-items-center gap-2">
                        <i className="fa fa-exclamation-triangle fs-5" />
                        <span>
                            <strong>Grace Period Active</strong> — Your subscription has expired.{" "}
                            {graceDaysRemaining !== null ? (
                                <>
                                    <strong>{graceDaysRemaining} day(s)</strong> remaining before read-only mode.
                                </>
                            ) : (
                                "Checking remaining grace period..."
                            )}
                        </span>
                    </div>
                    <div className="d-flex align-items-center gap-2">
                        <button
                            type="button"
                            className="btn btn-sm btn-warning fw-semibold"
                            onClick={handleNavigatePortal}
                        >
                            Renew Plan
                        </button>
                        <button
                            type="button"
                            className="btn-close"
                            aria-label="Dismiss grace period banner"
                            onClick={() => dismissSubscriptionBanner("GRACE_ACCESS")}
                        />
                    </div>
                </div>
            );
        }

        if (accessMode === "READ_ONLY") {
            return (
                <div
                    className="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                    role="alert"
                    data-testid="global-subscription-banner"
                >
                    <div className="d-flex align-items-center gap-2">
                        <i className="fa fa-lock fs-5" />
                        <span>
                            {isLifecycleEnforced ? (
                                <>
                                    <strong>Read-Only Mode ({lifecycleState || "EXPIRED"})</strong> — You can view existing records,
                                    but creating or modifying data is disabled until you renew.
                                </>
                            ) : (
                                <>
                                    <strong>Subscription Expired ({lifecycleState || "EXPIRED"})</strong> — Your subscription has expired.
                                    Please renew your plan to restore full access.
                                </>
                            )}
                        </span>
                    </div>
                    <button
                        type="button"
                        className="btn btn-sm btn-danger fw-semibold"
                        onClick={handleNavigatePortal}
                    >
                        Renew Plan
                    </button>
                </div>
            );
        }

        if (accessMode === "RESTRICTED") {
            return (
                <div
                    className="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                    role="alert"
                    data-testid="global-subscription-banner"
                >
                    <div className="d-flex align-items-center gap-2">
                        <i className="fa fa-ban fs-5" />
                        <span>
                            <strong>Access Restricted ({lifecycleState || "SUSPENDED"})</strong> — Your subscription requires attention.
                            Please renew or contact support.
                        </span>
                    </div>
                    <button
                        type="button"
                        className="btn btn-sm btn-danger fw-semibold"
                        onClick={handleNavigatePortal}
                    >
                        Manage Subscription
                    </button>
                </div>
            );
        }

        return null;
    };

    const renderQuotaBanner = () => {
        if (!quotaAlert) {
            return null;
        }

        const label = RESOURCE_LABELS[quotaAlert.resource] || quotaAlert.resource;
        const maxDisplay =
            quotaAlert.maxAllowed === null || quotaAlert.maxAllowed === -1
                ? "Unlimited"
                : quotaAlert.maxAllowed;

        return (
            <div
                className="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 border border-warning"
                role="alert"
                data-testid="global-quota-banner"
            >
                <div className="d-flex align-items-center gap-2">
                    <i className="fa fa-chart-bar fs-5 text-warning" />
                    <span>
                        <strong>{label} Quota Reached:</strong>{" "}
                        {quotaAlert.currentUsage} / {maxDisplay} used.{" "}
                        {quotaAlert.message}
                    </span>
                </div>
                <div className="d-flex align-items-center gap-2">
                    <button
                        type="button"
                        className="btn btn-sm btn-primary fw-semibold"
                        onClick={handleNavigatePortal}
                    >
                        Upgrade Plan
                    </button>
                    <button
                        type="button"
                        className="btn-close"
                        aria-label="Dismiss quota alert"
                        onClick={clearQuotaExceededAlert}
                    />
                </div>
            </div>
        );
    };

    return (
        <>
            {renderAccessBanner()}
            {renderQuotaBanner()}
        </>
    );
};

const mapStateToProps = (state) => ({
    loginUser: state.loginUser,
    subscription: state.subscriptionPortal?.subscription,
    loadingSubscription: state.subscriptionPortal?.loading?.subscription,
    runtimeStatus: state.subscriptionPortal?.runtimeStatus,
    quotaAlert: state.subscriptionPortal?.quotaAlert,
    dismissedBannerKey: state.subscriptionPortal?.dismissedBannerKey,
});

export default connect(mapStateToProps, {
    dismissSubscriptionBanner,
    clearQuotaExceededAlert,
})(GlobalSubscriptionBanner);
