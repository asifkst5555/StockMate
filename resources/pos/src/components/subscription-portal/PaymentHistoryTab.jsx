import React, { useEffect } from "react";
import { connect } from "react-redux";
import { fetchPortalPayments } from "../../store/action/subscriptionPortalAction";
import { formatPortalDate } from "../../shared/dateFormat";

/**
 * PaymentHistoryTab — read-only transaction records for the Account Owner.
 */
const PaymentHistoryTab = (props) => {
    const { payments, loading, fetchPortalPayments } = props;

    useEffect(() => {
        fetchPortalPayments({ per_page: 15 });
    }, []);

    const rows = payments?.data || [];

    const handlePageChange = (page) => {
        fetchPortalPayments({ per_page: 15, page });
    };

    return (
        <div className="sm-sub-card">
            <div className="sm-sub-card-header">
                <h4 className="fw-bold mb-0" style={{ color: "#092B48" }}>Payment History</h4>
                <span className="text-muted small">Transaction records for your account</span>
            </div>
            <div className="sm-sub-card-body">
                {loading.payments ? (
                    <div className="text-center py-5 text-muted">
                        <span className="spinner-border spinner-border-sm me-2" />
                        Loading payments…
                    </div>
                ) : rows.length === 0 ? (
                    <div className="text-center py-5 text-muted">
                        <i className="fa fa-credit-card fa-3x mb-3 d-block" />
                        <p>No payment records found.</p>
                    </div>
                ) : (
                    <>
                        <div className="table-responsive">
                            <table className="table table-row-dashed table-row-gray-300 align-middle gs-0 gy-4">
                                <thead>
                                    <tr className="fw-bold text-muted">
                                        <th>Transaction ID</th>
                                        <th>Amount</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((tx) => (
                                        <tr key={tx.id}>
                                            <td className="font-monospace fs-8 text-muted">{tx.transaction_id || "—"}</td>
                                            <td className="fw-semibold">{tx.amount}</td>
                                            <td className="text-muted fs-7">{tx.type}</td>
                                            <td>
                                                <span className={`badge ${tx.status === 1 ? "badge-success" : "badge-secondary"} fs-8`}>
                                                    {tx.status_label}
                                                </span>
                                            </td>
                                            <td className="text-muted fs-7">
                                                {formatPortalDate(tx.created_at)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {payments?.last_page > 1 && (
                            <div className="d-flex justify-content-center mt-4 gap-2 flex-wrap">
                                {Array.from({ length: payments.last_page }, (_, i) => i + 1).map((page) => (
                                    <button
                                        key={page}
                                        className={`btn btn-sm ${page === payments.current_page ? "sm-btn-orange" : "sm-btn-reset"}`}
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
    payments: state.subscriptionPortal.payments,
    loading: state.subscriptionPortal.loading,
});

const mapDispatchToProps = { fetchPortalPayments };

export default connect(mapStateToProps, mapDispatchToProps)(PaymentHistoryTab);
