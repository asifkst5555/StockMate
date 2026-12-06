import React, { useEffect, useState } from "react";
import { connect } from "react-redux";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import { fetchPortalSubscription, fetchPortalUsage } from "../../store/action/subscriptionPortalAction";
import SubscriptionStatusCard from "./SubscriptionStatusCard";
import UsageQuotaCard from "./UsageQuotaCard";
import PublicPlanCatalog from "./PublicPlanCatalog";
import PrivateOfferSection from "./PrivateOfferSection";
import SubscriptionHistoryTab from "./SubscriptionHistoryTab";
import PaymentHistoryTab from "./PaymentHistoryTab";

const TABS = [
    { key: "overview",  label: "Overview",             icon: "fa-tachometer-alt" },
    { key: "plans",     label: "Available Plans",      icon: "fa-th-large" },
    { key: "offer",     label: "Private Offers",       icon: "fa-tag" },
    { key: "history",   label: "Subscription History", icon: "fa-history" },
    { key: "payments",  label: "Payment History",      icon: "fa-credit-card" },
];

const SubscriptionPortal = (props) => {
    const { subscription, usage, loading, errors, fetchPortalSubscription, fetchPortalUsage } = props;

    const [activeTab, setActiveTab] = useState("overview");

    useEffect(() => {
        fetchPortalSubscription();
        fetchPortalUsage();
    }, []);

    const isOwner = subscription?.is_owner;
    const currentPlanId = subscription?.subscription?.plan_id || null;

    return (
        <MasterLayout>
            <TabTitle title="Subscription & Billing" />

            <div className="sm-sub-portal">
                {/* Page Header */}
                <div className="d-flex align-items-start justify-content-between flex-wrap gap-3">
                    <div>
                        <h2 className="fw-bold mb-1 d-flex align-items-center gap-2" style={{ color: "#092B48" }}>
                            <i className="fa fa-credit-card" style={{ color: "#F97316" }} />
                            Subscription &amp; Billing
                        </h2>
                        <p className="text-muted mb-0">
                            Manage your subscription, usage, payments and billing history.
                        </p>
                    </div>
                    <div className="d-flex flex-wrap align-items-center gap-2">
                        {subscription?.lifecycle_state && (
                            <span
                                className="badge px-3 py-2 rounded-pill fw-semibold"
                                style={{
                                    backgroundColor: "#FFF7ED",
                                    color: "#EA580C",
                                    border: "1px solid #FED7AA",
                                }}
                                data-testid="portal-header-status-badge"
                            >
                                {subscription.lifecycle_state.replace(/_/g, " ")}
                            </span>
                        )}
                        {isOwner && (
                            <button
                                type="button"
                                className="btn btn-sm sm-btn-orange px-3"
                                onClick={() => setActiveTab("plans")}
                            >
                                <i className="fa fa-arrow-up me-2" />
                                Upgrade Plan
                            </button>
                        )}
                    </div>
                </div>

                {/* Sub-user notice */}
                {subscription && !subscription.is_owner && !subscription.lifecycle_state?.includes("SUPER") && (
                    <div className="alert alert-info mb-0 fs-7 border-0 shadow-sm">
                        <i className="fa fa-info-circle me-2" />
                        You are viewing your Account Owner&apos;s subscription. Plan changes can only be made by the Account Owner.
                    </div>
                )}

                {/* Navigation Tabs */}
                <div className="sm-sub-tabs-wrap">
                    <div className="sm-sub-tabs" role="tablist" aria-label="Subscription & Billing Sections">
                        {TABS.map((tab) => {
                            const isActive = activeTab === tab.key;
                            return (
                                <button
                                    key={tab.key}
                                    type="button"
                                    role="tab"
                                    aria-selected={isActive}
                                    className={`sm-sub-tab-btn ${isActive ? "is-active" : ""}`}
                                    onClick={() => setActiveTab(tab.key)}
                                >
                                    <i className={`fa ${tab.icon}`} aria-hidden="true" />
                                    <span>{tab.label}</span>
                                </button>
                            );
                        })}
                    </div>
                </div>

                {/* Tab Content */}
                {activeTab === "overview" && (
                    <div className="row g-4">
                        <div className="col-lg-6 col-xl-7">
                            <SubscriptionStatusCard
                                subscription={subscription?.subscription}
                                lifecycleState={subscription?.lifecycle_state}
                                daysRemaining={subscription?.days_remaining}
                                graceDaysRemaining={subscription?.grace_days_remaining}
                                isTrial={subscription?.is_trial}
                                isInGrace={subscription?.is_in_grace}
                                isOwner={isOwner}
                                loading={Boolean(loading?.subscription)}
                                error={errors?.subscription}
                                onRetry={fetchPortalSubscription}
                                onUpgrade={() => setActiveTab("plans")}
                            />
                        </div>
                        <div className="col-lg-6 col-xl-5">
                            <UsageQuotaCard
                                usage={usage}
                                loading={Boolean(loading?.usage)}
                                error={errors?.usage}
                                onRetry={fetchPortalUsage}
                            />
                        </div>

                        {/* Quick Actions */}
                        <div className="col-12">
                            <div className="sm-sub-card">
                                <div className="card-body py-3 px-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <span className="text-muted small fw-semibold">Quick Actions</span>
                                    <div className="d-flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            className="btn btn-sm sm-btn-orange px-3"
                                            onClick={() => setActiveTab("plans")}
                                        >
                                            <i className="fa fa-th-large me-2" />
                                            Browse Plans
                                        </button>
                                        {isOwner && (
                                            <button
                                                type="button"
                                                className="btn btn-sm sm-btn-reset px-3"
                                                onClick={() => setActiveTab("offer")}
                                            >
                                                <i className="fa fa-tag me-2" style={{ color: "#F97316" }} />
                                                Redeem Private Offer
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            className="btn btn-sm sm-btn-reset px-3"
                                            onClick={() => setActiveTab("history")}
                                        >
                                            <i className="fa fa-history me-2" />
                                            View History
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {activeTab === "plans" && (
                    <PublicPlanCatalog isOwner={isOwner} currentPlanId={currentPlanId} />
                )}

                {activeTab === "offer" && (
                    <>
                        {!isOwner && subscription && !subscription.lifecycle_state?.includes("SUPER") ? (
                            <div className="alert alert-warning mb-0">
                                <i className="fa fa-lock me-2" />
                                Private offer redemption is available to Account Owners only.
                            </div>
                        ) : (
                            <PrivateOfferSection />
                        )}
                    </>
                )}

                {activeTab === "history" && <SubscriptionHistoryTab />}

                {activeTab === "payments" && <PaymentHistoryTab />}
            </div>
        </MasterLayout>
    );
};

const mapStateToProps = (state) => ({
    subscription: state.subscriptionPortal.subscription,
    usage: state.subscriptionPortal.usage,
    loading: state.subscriptionPortal.loading,
    errors: state.subscriptionPortal.errors,
});

const mapDispatchToProps = { fetchPortalSubscription, fetchPortalUsage };

export default connect(mapStateToProps, mapDispatchToProps)(SubscriptionPortal);
