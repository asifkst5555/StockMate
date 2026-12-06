import React, { useEffect, useState } from "react";
import { Modal, Button } from "react-bootstrap-v5";
import apiConfig from "../../../config/apiConfig";
import moment from "moment";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faHistory } from "@fortawesome/free-solid-svg-icons";

const SubscriptionHistoryModal = ({ show, handleClose, subscription }) => {
    const [history, setHistory] = useState([]);
    const [loading, setLoading] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    useEffect(() => {
        if (show && subscription) {
            setLoading(true);
            setErrorMsg("");
            apiConfig
                .get(`sadmin/subscriptions/${subscription.id}/history`)
                .then((res) => {
                    const logs = res.data?.data || [];
                    setHistory(logs);
                })
                .catch((err) => {
                    setErrorMsg("Failed to retrieve subscription history.");
                })
                .finally(() => {
                    setLoading(false);
                });
        }
    }, [show, subscription]);

    if (!subscription) return null;

    const getPerformerInfo = (log) => {
        const p = log?.performer || log?.actor || null;
        if (!p) {
            return {
                name: log?.performed_by || log?.actor_user_id ? `Admin #${log?.performed_by || log?.actor_user_id}` : "System Automated",
                email: "",
            };
        }
        const fullName = [p.first_name, p.last_name].filter(Boolean).join(" ").trim();
        return {
            name: fullName || p.name || `User #${p.id}`,
            email: p.email || "",
        };
    };

    return (
        <Modal show={show} onHide={handleClose} size="lg" centered>
            <Modal.Header closeButton>
                <Modal.Title className="d-flex align-items-center gap-2">
                    <FontAwesomeIcon icon={faHistory} className="text-primary" />
                    <span>Audit Trail: {subscription.user_name} ({subscription.plan_name})</span>
                </Modal.Title>
            </Modal.Header>
            <Modal.Body>
                {errorMsg && <div className="alert alert-danger py-2">{errorMsg}</div>}

                {loading ? (
                    <div className="text-center py-4 text-muted">
                        <span className="spinner-border spinner-border-sm me-2" />
                        Loading audit logs...
                    </div>
                ) : history.length === 0 ? (
                    <div className="text-center py-4 text-muted">
                        No administrative modifications recorded for this subscription yet.
                    </div>
                ) : (
                    <div className="table-responsive">
                        <table className="table table-sm table-striped align-middle fs-7 mb-0">
                            <thead>
                                <tr className="fw-bold text-gray-700 bg-light">
                                    <th>Date & Time</th>
                                    <th>Action Type</th>
                                    <th>Administrative Actor</th>
                                    <th>Reason / Notes</th>
                                    <th>Changes</th>
                                </tr>
                            </thead>
                            <tbody>
                                {history.map((log) => {
                                    const actor = getPerformerInfo(log);
                                    const changes = log.new_state ?? log.new_values ?? null;

                                    return (
                                        <tr key={log.id}>
                                            <td>
                                                <div className="fw-semibold">
                                                    {moment(log.created_at).format("MMM DD, YYYY")}
                                                </div>
                                                <div className="text-muted fs-8">
                                                    {moment(log.created_at).format("hh:mm A")}
                                                </div>
                                            </td>
                                            <td>
                                                <span className="badge bg-light-primary text-primary text-uppercase">
                                                    {log.action_type || log.event_type}
                                                </span>
                                            </td>
                                            <td>
                                                <div className="fw-bold">{actor.name}</div>
                                                {actor.email && (
                                                    <div className="text-muted fs-8">{actor.email}</div>
                                                )}
                                            </td>
                                            <td style={{ maxWidth: "220px" }}>
                                                <span className="text-dark fst-italic">
                                                    "{log.reason || "No reason provided"}"
                                                </span>
                                            </td>
                                            <td style={{ maxWidth: "180px", overflowX: "auto" }}>
                                                {changes && Object.keys(changes).length > 0 ? (
                                                    <code className="fs-8">
                                                        {JSON.stringify(changes)}
                                                    </code>
                                                ) : (
                                                    <span className="text-muted fs-8">—</span>
                                                )}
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

export default SubscriptionHistoryModal;
