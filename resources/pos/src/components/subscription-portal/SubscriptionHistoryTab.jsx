import React, { useEffect } from "react";
import { connect } from "react-redux";
import { fetchPortalHistory } from "../../store/action/subscriptionPortalAction";
import { formatPortalDate } from "../../shared/dateFormat";

/**
 * SubscriptionHistoryTab — tenant-isolated, paginated subscription history table.
 */
const STATUS_BADGE = {
    1: { label: "Active",   cls: "badge-success" },
    0: { label: "Inactive", cls: "badge-secondary" },
    2: { label: "Pending",  cls: "badge-warning" },
    3: { label: "Rejected", cls: "badge-danger" },
};

const SubscriptionHistoryTab = (props) => {
    const { history, loading, fetchPortalHistory } = props;

    useEffect(() => {
        fetchPortalHistory({ per_page: 15 });
    }, []);

    const rows = history?.data || [];

    const handlePageChange = (page) => {
        fetchPortalHistory({ per_page: 15, page });
    };

    return (
        <div className="sm-sub-card">
            <div className="sm-sub-card-header">
                <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>Subscription History</h4>
                <span className="text-muted small">All past and current subscriptions for your account</span>
            </div>
            <div className="sm-sub-card-body">
                {loading.history ? (
                    <div className="text-center py-5 text-muted">
                        <span className="spinner-border spinner-border-sm me-2" />
                        Loading history…
                    </div>
                ) : rows.length === 0 ? (
                    <div className="text-center py-5 text-muted">
                        <i className="fa fa-history fa-3x mb-3 d-block" />
                        <p>No subscription history found.</p>
                    </div>
                ) : (
                    <>
                        <div className="table-responsive">
                            <table className="table table-row-dashed table-row-gray-300 align-middle gs-0 gy-4">
                                <thead>
                                    <tr className="fw-bold text-muted">
                                        <th>Plan</th>
                                        <th>Tier</th>
                                        <th>Amount</th>
                                        <th>Payment</th>
                                        <th>Start</th>
                                        <th>End</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((sub) => {
                                        const statusCfg = STATUS_BADGE[sub.status] || { label: "Unknown", cls: "badge-secondary" };
                                        return (
                                            <tr key={sub.id}>
                                                <td className="fw-semibold">{sub.plan_name || "—"}</td>
                                                <td>
                                                    {sub.plan_tier && (
                                                        <span className="badge badge-light-primary text-uppercase fs-8">
                                                            {sub.plan_tier}
                                                        </span>
                                                    )}
                                                </td>
                                                <td>
                                                    {sub.currency_symbol}{sub.plan_amount}
                                                </td>
                                                <td className="text-muted fs-7">{sub.payment_type_label}</td>
                                                <td className="text-muted fs-7">
                                                    {formatPortalDate(sub.start_date)}
                                                </td>
                                                <td className="text-muted fs-7">
                                                    {formatPortalDate(sub.end_date)}
                                                </td>
                                                <td>
                                                    <span className={`badge ${statusCfg.cls} fs-8`}>
                                                        {statusCfg.label}
                                                    </span>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                        {/* Pagination */}
                        {history?.last_page > 1 && (
                            <div className="d-flex justify-content-center mt-4 gap-2 flex-wrap">
                                {Array.from({ length: history.last_page }, (_, i) => i + 1).map((page) => (
                                    <button
                                        key={page}
                                        className={`btn btn-sm ${page === history.current_page ? "sm-btn-orange" : "sm-btn-reset"}`}
                                        onClick={() => handlePageChange(page)}
                                    >
                                        {page}
                                    </button>
                                ))}
                            </div>
                        )}
                    </>
                )}
            </div>
        </div>
    );
};

const mapStateToProps = (state) => ({
    history: state.subscriptionPortal.history,
    loading: state.subscriptionPortal.loading,
});

const mapDispatchToProps = { fetchPortalHistory };

export default connect(mapStateToProps, mapDispatchToProps)(SubscriptionHistoryTab);
