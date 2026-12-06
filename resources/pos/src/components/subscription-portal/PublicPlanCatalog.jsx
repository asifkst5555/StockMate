import React, { useEffect, useState } from "react";
import { connect } from "react-redux";
import { useNavigate } from "react-router";
import { fetchPortalPlans, fetchPortalSubscription } from "../../store/action/subscriptionPortalAction";
import CustomerTrialModal from "./CustomerTrialModal";

const TIER_BADGE = {
    free:         "bg-secondary text-white",
    starter:      "bg-info text-white",
    professional: "bg-primary text-white",
    business:     "bg-success text-white",
    enterprise:   "bg-warning text-dark",
    custom:       "bg-dark text-white",
};

const FREQUENCY_LABEL = {
    1: "/ week",
    2: "/ month",
    3: "/ year",
    4: "unlimited",
};

const formatLimit = (val) => (val === null || val === -1 ? "Unlimited" : val);

const PlanCard = ({ plan, navigate, isOwner, isCurrentPlan, onStartTrial }) => {
    const tierBadge = TIER_BADGE[plan.tier] || "bg-secondary text-white";
    const freqLabel = plan.frequency_label ? `/ ${plan.frequency_label}` : FREQUENCY_LABEL[plan.frequency] || "";

    const handleSelect = () => {
        navigate(`/user/compare-plan/${plan.id}`);
    };

    return (
        <div className="col-md-6 col-xl-4">
            <div className={`sm-plan-card h-100 d-flex flex-column p-4 ${isCurrentPlan ? "is-current" : ""}`}>
                <div className="d-flex align-items-center justify-content-between gap-2 mb-2">
                    {plan.tier ? (
                        <span className={`badge ${tierBadge} text-uppercase`} style={{ fontSize: "11px" }}>
                            {plan.tier}
                        </span>
                    ) : <span />}
                    {isCurrentPlan && (
                        <span className="badge sm-category-count-badge" style={{ fontSize: "11px" }}>
                            Current Plan
                        </span>
                    )}
                </div>

                <h4 className="fw-bold mb-1" style={{ color: "#092B48" }}>{plan.name}</h4>
                {plan.description && (
                    <p className="text-muted small mb-3">{plan.description}</p>
                )}

                <div className="mb-3 pb-3 border-bottom">
                    <span className="fs-2 fw-bold" style={{ color: "#092B48" }}>
                        {plan.currency_symbol}
                        {parseFloat(plan.price).toFixed(2)}
                    </span>
                    <span className="text-muted small ms-1">{freqLabel}</span>
                    {plan.trial_days > 0 && (
                        <div className="mt-1">
                            <span className="badge bg-light-success text-success">
                                {plan.trial_days}-day free trial
                            </span>
                        </div>
                    )}
                </div>

                <ul className="list-unstyled small mb-4 flex-grow-1">
                    <li className="d-flex align-items-center gap-2 mb-2">
                        <i className="fa fa-check" style={{ color: "#F97316" }} />
                        <span>{formatLimit(plan.limits?.max_stores ?? plan.no_of_stores)} Store(s)</span>
                    </li>
                    <li className="d-flex align-items-center gap-2 mb-2">
                        <i className="fa fa-check" style={{ color: "#F97316" }} />
                        <span>{formatLimit(plan.limits?.max_warehouses)} Warehouses</span>
                    </li>
                    <li className="d-flex align-items-center gap-2 mb-2">
                        <i className="fa fa-check" style={{ color: "#F97316" }} />
                        <span>{formatLimit(plan.limits?.max_products)} Products</span>
                    </li>
                    <li className="d-flex align-items-center gap-2 mb-2">
                        <i className="fa fa-check" style={{ color: "#F97316" }} />
                        <span>{formatLimit(plan.limits?.max_users)} Users</span>
                    </li>
                    <li className="d-flex align-items-center gap-2 mb-2">
                        <i className="fa fa-check" style={{ color: "#F97316" }} />
                        <span>{formatLimit(plan.limits?.max_customers)} Customers</span>
                    </li>
                    {plan.features?.pos && (
                        <li className="d-flex align-items-center gap-2 mb-2">
                            <i className="fa fa-check text-success" />
                            <span>POS System</span>
                        </li>
                    )}
                    {plan.features?.inventory_management && (
                        <li className="d-flex align-items-center gap-2 mb-2">
                            <i className="fa fa-check text-success" />
                            <span>Inventory Management</span>
                        </li>
                    )}
                    {plan.features?.barcode && (
                        <li className="d-flex align-items-center gap-2 mb-2">
                            <i className="fa fa-check text-success" />
                            <span>Barcode Printing</span>
                        </li>
                    )}
                    {plan.features?.hrm && (
                        <li className="d-flex align-items-center gap-2 mb-2">
                            <i className="fa fa-check text-success" />
                            <span>HRM</span>
                        </li>
                    )}
                </ul>

                <div className="pt-2">
                    {isOwner !== false ? (
                        <div className="d-flex flex-column gap-2">
                            {!isCurrentPlan && plan.trial_days > 0 && (
                                <button
                                    type="button"
                                    className="btn btn-sm sm-btn-reset w-100 d-flex align-items-center justify-content-center gap-2"
                                    onClick={() => onStartTrial(plan)}
                                >
                                    <i className="fa fa-flask" style={{ color: "#F97316" }} />
                                    Start Free Trial
                                </button>
                            )}
                            <button
                                type="button"
                                className={`btn btn-sm w-100 ${isCurrentPlan ? "sm-btn-reset" : "sm-btn-orange"}`}
                                onClick={handleSelect}
                            >
                                {isCurrentPlan ? "Manage / Renew Plan" : "Select Plan"}
                            </button>
                        </div>
                    ) : (
                        <span className="text-muted small d-block text-center">
                            Only Account Owners can change plans
                        </span>
                    )}
                </div>
            </div>
        </div>
    );
};

const PublicPlanCatalog = (props) => {
    const { plans, loading, fetchPortalPlans, fetchPortalSubscription, isOwner, currentPlanId } = props;
    const navigate = useNavigate();
    const [selectedTrialPlan, setSelectedTrialPlan] = useState(null);
    const [trialModalOpen, setTrialModalOpen] = useState(false);

    useEffect(() => {
        fetchPortalPlans();
    }, []);

    const handleOpenTrial = (plan) => {
        setSelectedTrialPlan(plan);
        setTrialModalOpen(true);
    };

    return (
        <div className="sm-sub-card">
            <div className="sm-sub-card-header">
                <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>Available Plans</h4>
                <span className="text-muted small">Compare limits, features, and pricing for your business</span>
            </div>
            <div className="sm-sub-card-body">
                {loading.plans ? (
                    <div className="text-center py-5 text-muted">
                        <span className="spinner-border spinner-border-sm me-2" />
                        Loading plans…
                    </div>
                ) : !plans || plans.length === 0 ? (
                    <div className="text-center py-5 text-muted">
                        <i className="fa fa-credit-card fa-2x mb-2 d-block" style={{ color: "#F97316" }} />
                        <p className="mb-0">No public plans are currently available.</p>
                    </div>
                ) : (
                    <div className="row g-4">
                        {plans.map((plan) => (
                            <PlanCard
                                key={plan.id}
                                plan={plan}
                                navigate={navigate}
                                isOwner={isOwner}
                                isCurrentPlan={Boolean(currentPlanId && Number(plan.id) === Number(currentPlanId))}
                                onStartTrial={handleOpenTrial}
                            />
                        ))}
                    </div>
                )}
            </div>

            {trialModalOpen && selectedTrialPlan && (
                <CustomerTrialModal
                    show={trialModalOpen}
                    onClose={() => {
                        setTrialModalOpen(false);
                        setSelectedTrialPlan(null);
                    }}
                    plan={selectedTrialPlan}
                    onStarted={() => {
                        setTrialModalOpen(false);
                        setSelectedTrialPlan(null);
                        fetchPortalSubscription();
                    }}
                />
            )}
        </div>
    );
};

const mapStateToProps = (state) => ({
    plans: state.subscriptionPortal.plans,
    loading: state.subscriptionPortal.loading,
});

const mapDispatchToProps = { fetchPortalPlans, fetchPortalSubscription };

export default connect(mapStateToProps, mapDispatchToProps)(PublicPlanCatalog);
