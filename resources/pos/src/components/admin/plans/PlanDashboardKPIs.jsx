import React, { useEffect, useState } from "react";
import apiConfig from "../../../config/apiConfig";
import { adminApiBaseURL } from "../../../constants";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faLayerGroup,
    faCheckCircle,
    faTimesCircle,
    faGlobe,
    faLock,
    faUsers,
} from "@fortawesome/free-solid-svg-icons";

const PlanDashboardKPIs = () => {
    const [stats, setStats] = useState(null);
    const [loading, setLoading] = useState(true);

    const loadDashboardStats = () => {
        setLoading(true);
        apiConfig
            .get(adminApiBaseURL.PLANS_DASHBOARD)
            .then((res) => {
                if (res?.data?.data) {
                    setStats(res.data.data);
                }
            })
            .catch((err) => {
                console.error("Failed to load plan dashboard stats:", err);
            })
            .finally(() => {
                setLoading(false);
            });
    };

    useEffect(() => {
        loadDashboardStats();
    }, []);

    if (loading && !stats) {
        return (
            <div className="row g-3 mb-4">
                <div className="col-12 text-center py-3 text-muted">
                    <span className="spinner-border spinner-border-sm me-2" role="status" />
                    Loading Plan Statistics...
                </div>
            </div>
        );
    }

    if (!stats) {
        return null;
    }

    const cards = [
        {
            title: "Total Plans",
            value: stats.total_plans || 0,
            icon: faLayerGroup,
            bgClass: "bg-light-primary text-primary",
        },
        {
            title: "Active Plans",
            value: stats.active_plans || 0,
            icon: faCheckCircle,
            bgClass: "bg-light-success text-success",
        },
        {
            title: "Inactive Plans",
            value: stats.inactive_plans || 0,
            icon: faTimesCircle,
            bgClass: "bg-light-danger text-danger",
        },
        {
            title: "Public Plans",
            value: stats.public_plans || 0,
            icon: faGlobe,
            bgClass: "bg-light-info text-info",
        },
        {
            title: "Private Offers",
            value: stats.private_plans || 0,
            icon: faLock,
            bgClass: "bg-light-warning text-warning",
        },
        {
            title: "Subscribed Tenants",
            value: stats.plans_with_subscribers || 0,
            icon: faUsers,
            bgClass: "bg-light-dark text-dark",
        },
    ];

    const tiers = stats.tier_breakdown || {};

    return (
        <div className="mb-4">
            <div className="row g-3">
                {cards.map((c, idx) => (
                    <div className="col-xl-2 col-md-4 col-sm-6" key={idx}>
                        <div className="card h-100 shadow-none border">
                            <div className="card-body p-3 d-flex align-items-center justify-content-between">
                                <div>
                                    <div className="text-muted fs-7 fw-semibold mb-1">{c.title}</div>
                                    <div className="fs-3 fw-bold">{c.value}</div>
                                </div>
                                <div
                                    className={`rounded p-3 d-flex align-items-center justify-content-center ${c.bgClass}`}
                                    style={{ width: "48px", height: "48px" }}
                                >
                                    <FontAwesomeIcon icon={c.icon} className="fs-4" />
                                </div>
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            {/* Tier breakdown pills */}
            {Object.keys(tiers).length > 0 && (
                <div className="mt-3 p-2 bg-light rounded d-flex align-items-center flex-wrap gap-2">
                    <span className="fs-7 fw-semibold text-muted me-2">Tiers Breakdown:</span>
                    {Object.entries(tiers).map(([tierName, count]) => (
                        <span key={tierName} className="badge bg-white text-dark border px-2 py-1">
                            <strong className="text-capitalize">{tierName}:</strong> {count}
                        </span>
                    ))}
                </div>
            )}
        </div>
    );
};

export default PlanDashboardKPIs;
