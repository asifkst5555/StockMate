import React, { useState, useEffect } from "react";
import { Modal, Button, Form } from "react-bootstrap-v5";
import apiConfig from "../../../config/apiConfig";
import { normalizePaginatedResponse } from "../../../shared/utils/paginatedResponse";
import ThemedSelect from "../../../shared/select/ThemedSelect";
import StockMateDatePicker from "../../../shared/date-picker/StockMateDatePicker";

const EMPTY_FORM = {
    plan_id: "",
    offer_name: "",
    offer_code: "",
    pricing_type: "fixed",
    custom_price: "",
    discount_percentage: "",
    custom_duration_days: "",
    max_redemptions: "",
    valid_from: "",
    valid_until: "",
    is_active: true,
    target_user_ids: [],
    reason: "",
};

const toDateInput = (val) => (val ? String(val).slice(0, 10) : "");

const CreatePrivateOfferModal = ({ show, handleClose, onSuccess, editOffer = null }) => {
    const isEditMode = Boolean(editOffer?.id);
    const [plans, setPlans] = useState([]);
    const [adminUsers, setAdminUsers] = useState([]);
    const [loading, setLoading] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const [formData, setFormData] = useState(EMPTY_FORM);

    useEffect(() => {
        if (show) {
            setLoading(true);
            setErrorMsg("");
            if (editOffer?.id) {
                const hasFixed = editOffer.custom_price !== null && editOffer.custom_price !== undefined;
                setFormData({
                    plan_id: editOffer.plan_id ? String(editOffer.plan_id) : "",
                    offer_name: editOffer.name || "",
                    offer_code: editOffer.offer_code || "",
                    pricing_type: hasFixed ? "fixed" : "percentage",
                    custom_price: hasFixed ? String(editOffer.custom_price) : "",
                    discount_percentage:
                        !hasFixed && editOffer.discount_percentage !== null && editOffer.discount_percentage !== undefined
                            ? String(editOffer.discount_percentage)
                            : "",
                    custom_duration_days: editOffer.custom_duration_days ? String(editOffer.custom_duration_days) : "",
                    max_redemptions: editOffer.max_redemptions ? String(editOffer.max_redemptions) : "",
                    valid_from: toDateInput(editOffer.starts_at),
                    valid_until: toDateInput(editOffer.expires_at),
                    is_active: editOffer.is_active !== false,
                    target_user_ids: (editOffer.targets || []).map((t) => t.user_id),
                    reason: editOffer.notes || "",
                });
            } else {
                setFormData(EMPTY_FORM);
            }

            Promise.all([
                apiConfig.get("sadmin/plans?pageSize=100"),
                apiConfig.get("sadmin/admin-users?pageSize=100"),
            ])
                .then(([plansRes, usersRes]) => {
                    setPlans(normalizePaginatedResponse(plansRes).items);
                    setAdminUsers(normalizePaginatedResponse(usersRes).items);
                })
                .catch((err) => {
                    console.error("Failed to load plans or users:", err);
                    setErrorMsg("Failed to load plans or customers.");
                })
                .finally(() => {
                    setLoading(false);
                });
        }
    }, [show, editOffer]);

    const handleChange = (e) => {
        const { name, value } = e.target;
        setFormData((prev) => ({ ...prev, [name]: value }));
        setErrorMsg("");
    };

    const handleUserToggle = (userId) => {
        setFormData((prev) => {
            const exists = prev.target_user_ids.includes(userId);
            const newUsers = exists
                ? prev.target_user_ids.filter((id) => id !== userId)
                : [...prev.target_user_ids, userId];
            return { ...prev, target_user_ids: newUsers };
        });
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setErrorMsg("");

        if (!formData.plan_id) {
            setErrorMsg("Please select a target plan.");
            return;
        }
        if (!formData.offer_name.trim()) {
            setErrorMsg("Please enter an offer name.");
            return;
        }
        if (!formData.offer_code.trim()) {
            setErrorMsg("Please enter an offer code.");
            return;
        }
        if (
            formData.valid_from &&
            formData.valid_until &&
            formData.valid_from > formData.valid_until
        ) {
            setErrorMsg("Valid Until date must be on or after Valid From date.");
            return;
        }

        // Backend CreatePrivatePlanOfferRequest expects:
        // name, offer_code, custom_price, discount_percentage, custom_duration_days, max_redemptions, starts_at, expires_at, notes, is_active
        const payload = {
            plan_id: formData.plan_id,
            name: formData.offer_name.trim(),
            offer_code: formData.offer_code.trim().toUpperCase(),
            custom_price:
                formData.pricing_type === "fixed" && formData.custom_price !== ""
                    ? Number(formData.custom_price)
                    : null,
            discount_percentage:
                formData.pricing_type === "percentage" && formData.discount_percentage !== ""
                    ? Number(formData.discount_percentage)
                    : null,
            custom_duration_days: formData.custom_duration_days
                ? Number(formData.custom_duration_days)
                : null,
            max_redemptions: formData.max_redemptions ? Number(formData.max_redemptions) : null,
            starts_at: formData.valid_from || null,
            expires_at: formData.valid_until || null,
            notes: formData.reason || (isEditMode ? "Super Admin updated private offer" : "Super Admin private offer created"),
            is_active: Boolean(formData.is_active),
        };

        setSubmitting(true);
        const requestPromise = isEditMode
            ? apiConfig.put(`sadmin/private-offers/${editOffer.id}`, payload).then((res) => res.data?.data)
            : apiConfig
                  .post("sadmin/private-offers", payload)
                  .then((res) => {
                      const createdOffer = res.data?.data;
                      if (createdOffer?.id && formData.target_user_ids.length > 0) {
                          return apiConfig
                              .post(`sadmin/private-offers/${createdOffer.id}/assign`, {
                                  user_ids: formData.target_user_ids,
                                  reason: formData.reason || "Initial target assignment during offer creation",
                              })
                              .then(() => createdOffer);
                      }
                      return createdOffer;
                  });

        requestPromise
            .then((offer) => {
                if (onSuccess) onSuccess(offer);
                handleClose();
            })
            .catch((err) => {
                const message =
                    err.response?.data?.message ||
                    (err.response?.data?.errors
                        ? Object.values(err.response.data.errors).flat().join(" ")
                        : `Failed to ${isEditMode ? "update" : "create"} private offer. Please check inputs.`);
                setErrorMsg(message);
            })
            .finally(() => {
                setSubmitting(false);
            });
    };

    return (
        <Modal show={show} onHide={handleClose} size="lg" centered>
            <Modal.Header closeButton>
                <Modal.Title>{isEditMode ? "Edit Private Plan Offer" : "Create Private Plan Offer"}</Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {errorMsg && <div className="alert alert-danger py-2">{errorMsg}</div>}
                    {loading ? (
                        <div className="text-center py-4 text-muted">
                            <span className="spinner-border spinner-border-sm me-2" />
                            Loading plans & tenants...
                        </div>
                    ) : (
                        <div className="row g-3">
                            {/* Plan Selection */}
                            <div className="col-md-6">
                                <label className="form-label">
                                    Target Plan <span className="text-danger">*</span>
                                </label>
                                <ThemedSelect
                                    name="plan_id"
                                    value={formData.plan_id}
                                    placeholder="-- Select Plan --"
                                    onChange={(val) =>
                                        setFormData((prev) => ({ ...prev, plan_id: val }))
                                    }
                                    options={plans.map((p) => ({
                                        value: String(p.id),
                                        label: `${p.attributes?.name || p.name} (${
                                            p.attributes?.currency_symbol || "$"
                                        }${p.attributes?.price || p.price})`,
                                    }))}
                                />
                            </div>

                            {/* Offer Name */}
                            <div className="col-md-6">
                                <label className="form-label">
                                    Offer Name <span className="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="offer_name"
                                    className="form-control"
                                    placeholder="e.g. VIP Partner Special 2026"
                                    value={formData.offer_name}
                                    onChange={handleChange}
                                    required
                                />
                            </div>

                            {/* Offer Code */}
                            <div className="col-md-6">
                                <label className="form-label">
                                    Offer Code (Promo Code) <span className="text-danger">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="offer_code"
                                    className="form-control text-uppercase"
                                    placeholder="e.g. VIP2026_OFFER"
                                    value={formData.offer_code}
                                    onChange={handleChange}
                                    required
                                />
                            </div>

                            {/* Pricing Model */}
                            <div className="col-md-6">
                                <label className="form-label">Pricing Override</label>
                                <div className="d-flex align-items-center mt-2 gap-4">
                                    <div className="form-check">
                                        <input
                                            className="form-check-input"
                                            type="radio"
                                            name="pricing_type"
                                            id="priceTypeFixed"
                                            value="fixed"
                                            checked={formData.pricing_type === "fixed"}
                                            onChange={handleChange}
                                        />
                                        <label className="form-check-label" htmlFor="priceTypeFixed">
                                            Fixed Price ($)
                                        </label>
                                    </div>
                                    <div className="form-check">
                                        <input
                                            className="form-check-input"
                                            type="radio"
                                            name="pricing_type"
                                            id="priceTypePercent"
                                            value="percentage"
                                            checked={formData.pricing_type === "percentage"}
                                            onChange={handleChange}
                                        />
                                        <label className="form-check-label" htmlFor="priceTypePercent">
                                            Discount Percentage (%)
                                        </label>
                                    </div>
                                </div>
                            </div>

                            {/* Custom Price or Discount Value */}
                            {formData.pricing_type === "fixed" ? (
                                <div className="col-md-6">
                                    <label className="form-label">Custom Price ($)</label>
                                    <input
                                        type="number"
                                        name="custom_price"
                                        step="0.01"
                                        min="0"
                                        className="form-control"
                                        placeholder="Special override price"
                                        value={formData.custom_price}
                                        onChange={handleChange}
                                    />
                                </div>
                            ) : (
                                <div className="col-md-6">
                                    <label className="form-label">Discount Percentage (%)</label>
                                    <input
                                        type="number"
                                        name="discount_percentage"
                                        step="0.01"
                                        min="0"
                                        max="100"
                                        className="form-control"
                                        placeholder="e.g. 25.00"
                                        value={formData.discount_percentage}
                                        onChange={handleChange}
                                    />
                                </div>
                            )}

                            {/* Custom Duration (Days) */}
                            <div className="col-md-6">
                                <label className="form-label">Custom Duration (Days)</label>
                                <input
                                    type="number"
                                    name="custom_duration_days"
                                    min="1"
                                    className="form-control"
                                    placeholder="Leave empty for plan default"
                                    value={formData.custom_duration_days}
                                    onChange={handleChange}
                                />
                            </div>

                            {/* Max Redemptions */}
                            <div className="col-md-6">
                                <label className="form-label">Max Redemptions</label>
                                <input
                                    type="number"
                                    name="max_redemptions"
                                    min="1"
                                    className="form-control"
                                    placeholder="Leave empty for unlimited"
                                    value={formData.max_redemptions}
                                    onChange={handleChange}
                                />
                            </div>

                            {/* Valid From & Valid Until */}
                            <div className="col-md-3">
                                <label className="form-label" htmlFor="offer-valid-from">Valid From</label>
                                <StockMateDatePicker
                                    id="offer-valid-from"
                                    name="valid_from"
                                    value={formData.valid_from}
                                    maxDate={formData.valid_until || undefined}
                                    onChange={(val) =>
                                        setFormData((prev) => ({ ...prev, valid_from: val }))
                                    }
                                />
                            </div>
                            <div className="col-md-3">
                                <label className="form-label" htmlFor="offer-valid-until">Valid Until</label>
                                <StockMateDatePicker
                                    id="offer-valid-until"
                                    name="valid_until"
                                    value={formData.valid_until}
                                    minDate={formData.valid_from || undefined}
                                    onChange={(val) =>
                                        setFormData((prev) => ({ ...prev, valid_until: val }))
                                    }
                                />
                            </div>

                            {/* Target Tenants (Store Admins) */}
                            <div className="col-12">
                                <label className="form-label d-flex justify-content-between">
                                    <span>Target Store Admins (Account Owners)</span>
                                    <span className="text-muted small">
                                        Selected: {formData.target_user_ids.length}
                                    </span>
                                </label>
                                <div
                                    className="border rounded p-2 bg-light"
                                    style={{ maxHeight: "150px", overflowY: "auto" }}
                                >
                                    {adminUsers.length === 0 ? (
                                        <div className="text-muted small py-2 text-center">
                                            No store admin users found
                                        </div>
                                    ) : (
                                        adminUsers.map((u) => {
                                            const userId = u.id;
                                            const userName =
                                                u.attributes?.first_name
                                                    ? `${u.attributes.first_name} ${u.attributes.last_name || ""}`
                                                    : u.name || `User #${userId}`;
                                            const userEmail = u.attributes?.email || u.email || "";
                                            const isChecked = formData.target_user_ids.includes(userId);

                                            return (
                                                <div key={userId} className="form-check mb-1">
                                                    <input
                                                        type="checkbox"
                                                        className="form-check-input"
                                                        id={`user_${userId}`}
                                                        checked={isChecked}
                                                        onChange={() => handleUserToggle(userId)}
                                                    />
                                                    <label
                                                        className="form-check-label fs-7 cursor-pointer"
                                                        htmlFor={`user_${userId}`}
                                                    >
                                                        <strong>{userName}</strong>{" "}
                                                        <span className="text-muted">({userEmail})</span>
                                                    </label>
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            </div>

                            {/* Reason / Notes */}
                            <div className="col-12">
                                <label className="form-label">Administrative Reason / Notes</label>
                                <textarea
                                    name="reason"
                                    className="form-control"
                                    rows="2"
                                    placeholder="Enter internal business justification for this private offer..."
                                    value={formData.reason}
                                    onChange={handleChange}
                                />
                            </div>
                        </div>
                    )}
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={handleClose} disabled={submitting}>
                        Cancel
                    </Button>
                    <Button variant="primary" type="submit" disabled={submitting || loading}>
                        {submitting
                            ? isEditMode
                                ? "Saving Changes..."
                                : "Creating Offer..."
                            : isEditMode
                              ? "Save Changes"
                              : "Create Offer"}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default CreatePrivateOfferModal;
