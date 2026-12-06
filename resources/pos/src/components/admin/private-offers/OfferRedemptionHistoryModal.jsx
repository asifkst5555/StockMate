import React, { useEffect, useState } from "react";
import { Modal, Button } from "react-bootstrap-v5";
import moment from "moment";
import apiConfig from "../../../config/apiConfig";

const OfferRedemptionHistoryModal = ({ show, handleClose, offer }) => {
    const [details, setDetails] = useState(null);
    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    useEffect(() => {
        if (!show || !offer?.id) {
            setDetails(null);
            setErrorMsg("");
            return;
        }

        let cancelled = false;
        setLoading(true);
        setErrorMsg("");

        apiConfig
            .get(`sadmin/private-offers/${offer.id}`)
            .then((res) => {
                if (!cancelled) {
                    setDetails(res?.data?.data || null);
                }
            })
            .catch((err) => {
                if (!cancelled) {
                    setErrorMsg(
                        err?.response?.data?.message ||
                            "Failed to load offer redemption history."
                    );
                }
            })
            .finally(() => {
                if (!cancelled) {
                    setLoading(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [show, offer?.id]);

    const activeOffer = details || offer || {};
    const subscriptions = Array.isArray(details?.subscriptions)
        ? details.subscriptions
        : [];
    const currencySymbol = activeOffer?.plan?.currency?.symbol || "$";

    const getStatusLabel = (status) => {
        const s = Number(status);
        if (s === 1) return { text: "Active", cls: "bg-light-success text-success" };
        if (s === 2) return { text: "Pending", cls: "bg-light-warning text-warning" };
        if (s === 3) return { text: "Rejected", cls: "bg-light-danger text-danger" };
        return { text: "Inactive", cls: "bg-light-secondary text-secondary" };
    };

    return (
        <Modal show={show} onHide={handleClose} size="lg" centered>
            <Modal.Header closeButton>
                <Modal.Title>
                    Redemption History: {activeOffer?.name || "Private Offer"} (
                    {activeOffer?.offer_code || ""})
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {errorMsg && <div className="alert alert-danger py-2">{errorMsg}</div>}
                {loading ? (
                    <div className="text-center py-4 text-muted">
                        <span className="spinner-border spinner-border-sm me-2" role="status" />
                        Loading redemption history...
                    </div>
                ) : subscriptions.length === 0 ? (
                    <div className="text-center py-4 text-muted">
                        <p className="mb-1 fw-semibold">No redemptions recorded yet</p>
                        <small>
                            When an assigned Account Owner redeems this offer, their subscription
                            reference and applied pricing will appear here.
                        </small>
                    </div>
                ) : (
                    <div className="table-responsive">
                        <table className="table table-row-dashed align-middle gs-3 gy-3 mb-0">
                            <thead className="bg-light">
                                <tr className="fw-bold fs-7 text-gray-800">
                                    <th>Subscription</th>
                                    <th>Customer / Account</th>
                                    <th>Tenant</th>
                                    <th>Applied Price</th>
                                    <th>Redeemed Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                {subscriptions.map((sub) => {
                                    const user = sub?.user || {};
                                    const fullName = [user.first_name, user.last_name]
                                        .filter(Boolean)
                                        .join(" ")
                                        .trim();
                                    const badge = getStatusLabel(sub.status);
                                    return (
                                        <tr key={sub.id}>
                                            <td className="fw-bold">#{sub.id}</td>
                                            <td>
                                                <div className="fw-semibold text-dark">
                                                    {fullName || `User #${sub.user_id}`}
                                                </div>
                                                {user.email && (
                                                    <div className="text-muted fs-8">{user.email}</div>
                                                )}
                                            </td>
                                            <td className="text-muted fs-7">
                                                {user.tenant_id || "—"}
                                            </td>
                                            <td className="fw-semibold">
                                                {currencySymbol}
                                                {Number(sub.payable_amount ?? 0).toFixed(2)}
                                            </td>
                                            <td className="text-muted fs-7">
                                                {sub.created_at
                                                    ? moment(sub.created_at).format(
                                                          "MMM DD, YYYY hh:mm A"
                                                      )
                                                    : "—"}
                                            </td>
                                            <td>
                                                <span className={`badge ${badge.cls}`}>
                                                    {badge.text}
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </Modal.Body>
            <Modal.Footer>
                <Button variant="secondary" onClick={handleClose}>
                    Close
                </Button>
            </Modal.Footer>
        </Modal>
    );
};

export default OfferRedemptionHistoryModal;
