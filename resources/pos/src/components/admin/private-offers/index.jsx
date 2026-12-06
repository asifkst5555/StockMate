import React, { useEffect, useState, useCallback } from "react";
import MasterLayout from "../../MasterLayout";
import TabTitle from "../../../shared/tab-title/TabTitle";
import TopProgressBar from "../../../shared/components/loaders/TopProgressBar";
import apiConfig from "../../../config/apiConfig";
import { normalizePaginatedResponse } from "../../../shared/utils/paginatedResponse";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faPlus,
    faUserCheck,
    faTrash,
    faTag,
    faCalendarAlt,
    faEdit,
    faHistory,
    faSearch,
    faRedo,
} from "@fortawesome/free-solid-svg-icons";
import CreatePrivateOfferModal from "./CreatePrivateOfferModal";
import AssignTargetModal from "./AssignTargetModal";
import OfferRedemptionHistoryModal from "./OfferRedemptionHistoryModal";
import moment from "moment";
import { useInteraction } from "../../../shared/interaction/InteractionProvider";
import ThemedSelect from "../../../shared/select/ThemedSelect";

const PrivateOffers = () => {
    const { confirmAction } = useInteraction();
    const [offers, setOffers] = useState([]);
    const [plans, setPlans] = useState([]);
    const [adminUsers, setAdminUsers] = useState([]);
    const [loading, setLoading] = useState(true);
    const [errorMsg, setErrorMsg] = useState("");
    const [actionError, setActionError] = useState("");

    const [page, setPage] = useState(1);
    const [pageSize] = useState(15);
    const [totalRecords, setTotalRecords] = useState(0);
    const [lastPage, setLastPage] = useState(1);

    const [search, setSearch] = useState("");
    const [statusFilter, setStatusFilter] = useState("");
    const [planFilter, setPlanFilter] = useState("");
    const [userFilter, setUserFilter] = useState("");

    const [showCreateModal, setShowCreateModal] = useState(false);
    const [editOffer, setEditOffer] = useState(null);
    const [selectedOffer, setSelectedOffer] = useState(null);
    const [showAssignModal, setShowAssignModal] = useState(false);
    const [showHistoryModal, setShowHistoryModal] = useState(false);

    useEffect(() => {
        Promise.all([
            apiConfig.get("sadmin/plans?pageSize=100"),
            apiConfig.get("sadmin/admin-users?pageSize=100"),
        ])
            .then(([plansRes, usersRes]) => {
                setPlans(normalizePaginatedResponse(plansRes).items);
                setAdminUsers(normalizePaginatedResponse(usersRes).items);
            })
            .catch(() => {
                // Non-blocking filter dropdown hydration
            });
    }, []);

    const loadOffers = useCallback(() => {
        setLoading(true);
        setErrorMsg("");

        const params = new URLSearchParams();
        params.set("page", String(page));
        params.set("pageSize", String(pageSize));
        if (search.trim()) params.set("search", search.trim());
        if (statusFilter !== "") params.set("is_active", statusFilter);
        if (planFilter) params.set("plan_id", planFilter);
        if (userFilter) params.set("user_id", userFilter);

        apiConfig
            .get(`sadmin/private-offers?${params.toString()}`)
            .then((res) => {
                const { items, meta } = normalizePaginatedResponse(res);
                setOffers(items);
                setTotalRecords(meta.total);
                setLastPage(meta.lastPage);
            })
            .catch((err) => {
                setOffers([]);
                setErrorMsg(
                    err?.response?.data?.message ||
                        "Failed to load private offers. Please try again."
                );
            })
            .finally(() => {
                setLoading(false);
            });
    }, [page, pageSize, search, statusFilter, planFilter, userFilter]);

    useEffect(() => {
        loadOffers();
    }, [loadOffers]);

    const handleResetFilters = () => {
        setSearch("");
        setStatusFilter("");
        setPlanFilter("");
        setUserFilter("");
        setPage(1);
    };

    const handleToggleStatus = (offer) => {
        const nextLabel = offer.is_active ? "deactivate" : "activate";
        confirmAction({
            title: `${offer.is_active ? "Deactivate" : "Activate"} Offer?`,
            message: `Are you sure you want to ${nextLabel} offer "${offer.name}"?`,
            variant: offer.is_active ? "warning" : "info",
            confirmText: `Yes, ${offer.is_active ? "Deactivate" : "Activate"}`,
            cancelText: "Cancel",
            onConfirm: async () => {
                setActionError("");
                try {
                    await apiConfig.post(`sadmin/private-offers/${offer.id}/toggle-status`);
                    loadOffers();
                } catch (err) {
                    const msg = err?.response?.data?.message || "Failed to update offer status.";
                    setActionError(msg);
                    throw new Error(msg);
                }
            },
        });
    };

    const handleDeleteOffer = (offer) => {
        confirmAction({
            title: "Delete Private Offer?",
            message: `Are you sure you want to delete private offer "${offer.name}"? Offers with redemptions cannot be deleted.`,
            variant: "danger",
            confirmText: "Yes, Delete Offer",
            cancelText: "Cancel",
            onConfirm: async () => {
                setActionError("");
                try {
                    await apiConfig.delete(`sadmin/private-offers/${offer.id}`);
                    loadOffers();
                } catch (err) {
                    const msg = err?.response?.data?.message || "Failed to delete private offer.";
                    setActionError(msg);
                    throw new Error(msg);
                }
            },
        });
    };

    const openEditModal = (offer) => {
        setEditOffer(offer);
        setShowCreateModal(true);
    };

    const openAssignModal = (offer) => {
        setSelectedOffer(offer);
        setShowAssignModal(true);
    };

    const openHistoryModal = (offer) => {
        setSelectedOffer(offer);
        setShowHistoryModal(true);
    };

    const safeOffers = Array.isArray(offers) ? offers : [];

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title="Private Plan Offers" />

            <div className="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <h2 className="mb-1 text-dark fw-bold">Private Plan Offers</h2>
                    <p className="text-muted mb-0">
                        Target specific store admins with exclusive pricing, discounts, and custom terms.
                    </p>
                </div>
                <button
                    type="button"
                    className="btn btn-primary d-flex align-items-center gap-2"
                    onClick={() => {
                        setEditOffer(null);
                        setShowCreateModal(true);
                    }}
                >
                    <FontAwesomeIcon icon={faPlus} />
                    <span>Create Offer</span>
                </button>
            </div>

            {actionError && (
                <div className="alert alert-danger d-flex justify-content-between align-items-center mb-3">
                    <span>{actionError}</span>
                    <button
                        type="button"
                        className="btn-close"
                        aria-label="Close"
                        onClick={() => setActionError("")}
                    />
                </div>
            )}

            {/* Filters */}
            <div className="card mb-4">
                <div className="card-body py-3">
                    <div className="row g-2 align-items-end">
                        <div className="col-md-4 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="offer-search">
                                Search
                            </label>
                            <div className="input-group input-group-sm">
                                <span className="input-group-text">
                                    <FontAwesomeIcon icon={faSearch} />
                                </span>
                                <input
                                    id="offer-search"
                                    type="text"
                                    className="form-control"
                                    placeholder="Offer name or code..."
                                    value={search}
                                    onChange={(e) => {
                                        setSearch(e.target.value);
                                        setPage(1);
                                    }}
                                />
                            </div>
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="offer-status-filter">
                                Status
                            </label>
                            <ThemedSelect
                                inputId="offer-status-filter"
                                size="sm"
                                value={statusFilter}
                                onChange={(val) => {
                                    setStatusFilter(val);
                                    setPage(1);
                                }}
                                options={[
                                    { value: "", label: "All Statuses" },
                                    { value: "1", label: "Active" },
                                    { value: "0", label: "Inactive" },
                                ]}
                            />
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="offer-plan-filter">
                                Plan
                            </label>
                            <ThemedSelect
                                inputId="offer-plan-filter"
                                size="sm"
                                value={planFilter}
                                onChange={(val) => {
                                    setPlanFilter(val);
                                    setPage(1);
                                }}
                                options={[
                                    { value: "", label: "All Plans" },
                                    ...plans.map((p) => ({
                                        value: String(p.id),
                                        label: p.attributes?.name || p.name,
                                    })),
                                ]}
                            />
                        </div>
                        <div className="col-md-2 col-sm-6">
                            <label className="form-label fs-7 text-muted mb-1" htmlFor="offer-user-filter">
                                Customer
                            </label>
                            <ThemedSelect
                                inputId="offer-user-filter"
                                size="sm"
                                value={userFilter}
                                onChange={(val) => {
                                    setUserFilter(val);
                                    setPage(1);
                                }}
                                options={[
                                    { value: "", label: "All Customers" },
                                    ...adminUsers.map((u) => ({
                                        value: String(u.id),
                                        label: u.attributes?.first_name
                                            ? `${u.attributes.first_name} ${u.attributes.last_name || ""}`.trim()
                                            : u.email || `User #${u.id}`,
                                    })),
                                ]}
                            />
                        </div>
                        <div className="col-md-2 col-sm-12">
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-secondary w-100"
                                onClick={handleResetFilters}
                            >
                                <FontAwesomeIcon icon={faRedo} className="me-1" />
                                Reset
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div className="card">
                <div className="card-body p-0">
                    {loading ? (
                        <div className="text-center py-5 text-muted">
                            <span className="spinner-border spinner-border-sm me-2" role="status" />
                            Loading private offers...
                        </div>
                    ) : errorMsg ? (
                        <div className="text-center py-5 text-danger">
                            <p className="mb-2 fw-semibold">{errorMsg}</p>
                            <button
                                type="button"
                                className="btn btn-sm btn-outline-primary"
                                onClick={loadOffers}
                            >
                                Retry
                            </button>
                        </div>
                    ) : safeOffers.length === 0 ? (
                        <div className="text-center py-5 text-muted">
                            <FontAwesomeIcon icon={faTag} className="fs-1 mb-3 text-secondary" />
                            <h5>No Private Offers Found</h5>
                            <p className="fs-7">
                                {search || statusFilter || planFilter || userFilter
                                    ? "Try adjusting or resetting your filters."
                                    : "Create exclusive discount codes or custom pricing targeted to specific tenants."}
                            </p>
                            {!(search || statusFilter || planFilter || userFilter) && (
                                <button
                                    type="button"
                                    className="btn btn-sm btn-outline-primary mt-2"
                                    onClick={() => {
                                        setEditOffer(null);
                                        setShowCreateModal(true);
                                    }}
                                >
                                    Create First Offer
                                </button>
                            )}
                        </div>
                    ) : (
                        <>
                            <div className="table-responsive">
                                <table className="table table-row-dashed table-row-gray-300 align-middle gs-4 gy-4 mb-0 sm-sticky-action-table">
                                    <thead className="bg-light">
                                        <tr className="fw-bold fs-7 text-gray-800 border-bottom-2">
                                            <th className="min-w-150px">Offer & Code</th>
                                            <th className="min-w-120px">Target Plan</th>
                                            <th className="min-w-140px">Pricing Override</th>
                                            <th className="min-w-140px">Duration & Validity</th>
                                            <th className="min-w-100px text-center">Redemptions</th>
                                            <th className="min-w-120px text-center">Targets</th>
                                            <th className="min-w-80px text-center">Status</th>
                                            <th className="min-w-160px text-end pe-4">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {safeOffers.map((offer) => {
                                            const planName = offer.plan?.name || `Plan #${offer.plan_id}`;
                                            const currencySymbol = offer.plan?.currency?.symbol || "$";
                                            const targets = Array.isArray(offer.targets) ? offer.targets : [];
                                            const redemptionsCount = offer.redemptions_count || 0;
                                            const maxRedemptions = offer.max_redemptions || "Unlimited";

                                            let pricingDisplay = "Standard Price";
                                            if (offer.custom_price !== null && offer.custom_price !== undefined) {
                                                pricingDisplay = `${currencySymbol}${Number(offer.custom_price).toFixed(2)} (Fixed)`;
                                            } else if (
                                                offer.discount_percentage !== null &&
                                                offer.discount_percentage !== undefined
                                            ) {
                                                pricingDisplay = `${Number(offer.discount_percentage)}% OFF`;
                                            }

                                            const firstTargetUser = targets[0]?.user;
                                            const firstTargetName = firstTargetUser
                                                ? [firstTargetUser.first_name, firstTargetUser.last_name]
                                                      .filter(Boolean)
                                                      .join(" ")
                                                      .trim() || firstTargetUser.email
                                                : null;

                                            return (
                                                <tr key={offer.id}>
                                                    <td>
                                                        <div className="fw-bold text-dark">{offer.name || offer.offer_name}</div>
                                                        <span className="badge bg-light-primary text-primary fs-8 fw-semibold mt-1">
                                                            {offer.offer_code}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span className="fw-semibold text-gray-700">{planName}</span>
                                                    </td>
                                                    <td>
                                                        <span className="badge bg-light-success text-success fs-7">
                                                            {pricingDisplay}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <div className="fs-7 text-muted">
                                                            {offer.custom_duration_days ? (
                                                                <div>{offer.custom_duration_days} Days</div>
                                                            ) : (
                                                                <div>Plan Default</div>
                                                            )}
                                                            {offer.starts_at && (
                                                                <div className="fs-8 text-secondary">
                                                                    From {moment(offer.starts_at).format("MMM DD, YYYY")}
                                                                </div>
                                                            )}
                                                            {offer.expires_at ? (
                                                                <div className="fs-8 text-secondary">
                                                                    <FontAwesomeIcon icon={faCalendarAlt} className="me-1" />
                                                                    Until {moment(offer.expires_at).format("MMM DD, YYYY")}
                                                                </div>
                                                            ) : (
                                                                <div className="fs-8 text-secondary">No expiry</div>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="text-center">
                                                        <span className="fw-bold">{redemptionsCount}</span>
                                                        <span className="text-muted fs-8"> / {maxRedemptions}</span>
                                                    </td>
                                                    <td className="text-center">
                                                        <span className="badge bg-light-info text-info fs-7">
                                                            {targets.length} Assigned
                                                        </span>
                                                        {firstTargetName && (
                                                            <div className="fs-8 text-muted mt-1">
                                                                {firstTargetName}
                                                                {targets.length > 1 ? ` +${targets.length - 1}` : ""}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="text-center">
                                                        <div className="form-check form-switch form-switch-sm d-inline-block">
                                                            <input
                                                                className="form-check-input cursor-pointer"
                                                                type="checkbox"
                                                                aria-label={`Toggle status for ${offer.name}`}
                                                                checked={Boolean(offer.is_active)}
                                                                onChange={() => handleToggleStatus(offer)}
                                                            />
                                                        </div>
                                                    </td>
                                                    <td className="text-end pe-4">
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-icon btn-bg-light btn-active-color-info me-1"
                                                            title="Redemption History"
                                                            onClick={() => openHistoryModal(offer)}
                                                        >
                                                            <FontAwesomeIcon icon={faHistory} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-icon btn-bg-light btn-active-color-warning me-1"
                                                            title="Edit Offer"
                                                            onClick={() => openEditModal(offer)}
                                                        >
                                                            <FontAwesomeIcon icon={faEdit} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-icon btn-bg-light btn-active-color-primary me-1"
                                                            title="Assign Tenants"
                                                            onClick={() => openAssignModal(offer)}
                                                        >
                                                            <FontAwesomeIcon icon={faUserCheck} />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            className="btn btn-sm btn-icon btn-bg-light btn-active-color-danger"
                                                            title="Delete Offer"
                                                            onClick={() => handleDeleteOffer(offer)}
                                                        >
                                                            <FontAwesomeIcon icon={faTrash} />
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination */}
                            <div className="d-flex flex-wrap justify-content-between align-items-center px-4 py-3 border-top">
                                <div className="text-muted fs-7">
                                    Showing page {page} of {lastPage} ({totalRecords} total offers)
                                </div>
                                <div className="d-flex gap-2">
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-secondary"
                                        disabled={page <= 1}
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                    >
                                        Previous
                                    </button>
                                    <button
                                        type="button"
                                        className="btn btn-sm btn-outline-secondary"
                                        disabled={page >= lastPage}
                                        onClick={() => setPage((p) => p + 1)}
                                    >
                                        Next
                                    </button>
                                </div>
                            </div>
                        </>
                    )}
                </div>
            </div>

            {/* Modals */}
            <CreatePrivateOfferModal
                show={showCreateModal}
                editOffer={editOffer}
                handleClose={() => {
                    setShowCreateModal(false);
                    setEditOffer(null);
                }}
                onSuccess={() => loadOffers()}
            />

            <AssignTargetModal
                show={showAssignModal}
                handleClose={() => {
                    setShowAssignModal(false);
                    setSelectedOffer(null);
                }}
                offer={selectedOffer}
                onSuccess={() => loadOffers()}
            />

            <OfferRedemptionHistoryModal
                show={showHistoryModal}
                handleClose={() => {
                    setShowHistoryModal(false);
                    setSelectedOffer(null);
                }}
                offer={selectedOffer}
            />
        </MasterLayout>
    );
};

export default PrivateOffers;
