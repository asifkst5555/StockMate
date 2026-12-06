import React, { useEffect, useState } from "react";
import { Button, Collapse, Form, InputGroup } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faSearch,
    faTimes,
    faSlidersH,
    faFilter,
} from "@fortawesome/free-solid-svg-icons";
import ThemedSelect from "../../../shared/select/ThemedSelect";
import StockMateDatePicker from "../../../shared/date-picker/StockMateDatePicker";

export const STATUS_TABS = [
    { key: "ALL", label: "All" },
    { key: "ACTIVE", label: "Active" },
    { key: "TRIAL", label: "Trial" },
    { key: "GRACE_PERIOD", label: "Grace Period" },
    { key: "EXPIRED", label: "Expired" },
    { key: "SUSPENDED", label: "Suspended" },
    { key: "CANCELLED", label: "Cancelled / Revoked" },
    { key: "PENDING_PAYMENT", label: "Pending Payment" },
];

export const PAYMENT_METHOD_OPTIONS = [
    { value: "0", label: "Free" },
    { value: "1", label: "Stripe" },
    { value: "2", label: "PayPal" },
    { value: "3", label: "Manual" },
    { value: "4", label: "RazorPay" },
    { value: "5", label: "Paystack" },
];

export const EMPTY_ADVANCED_FILTERS = {
    plan_id: "",
    effective_status: "ALL",
    payment_type: "",
    start_date_from: "",
    start_date_to: "",
    end_date_from: "",
    end_date_to: "",
    created_from: "",
    created_to: "",
    min_amount: "",
    max_amount: "",
    billing_type: "",
    trial_filter: "",
    grace_filter: "",
    user_id: "",
    store_id: "",
};

const SubscriptionFilterBar = ({
    searchText,
    onSearchChange,
    activeStatus,
    onStatusChange,
    statusCounts = {},
    plans = [],
    appliedFilters,
    onApplyFilters,
    onClearAll,
    totalRecord = 0,
}) => {
    const [localSearch, setLocalSearch] = useState(searchText || "");
    const [advancedOpen, setAdvancedOpen] = useState(false);
    const [draftFilters, setDraftFilters] = useState(appliedFilters);

    useEffect(() => {
        setLocalSearch(searchText || "");
    }, [searchText]);

    useEffect(() => {
        setDraftFilters(appliedFilters);
    }, [appliedFilters]);

    // Debounced global search (350ms)
    useEffect(() => {
        if (localSearch === (searchText || "")) return undefined;
        const timer = setTimeout(() => {
            onSearchChange(localSearch);
        }, 350);
        return () => clearTimeout(timer);
    }, [localSearch, searchText, onSearchChange]);

    const handleSearchSubmit = (e) => {
        e.preventDefault();
        onSearchChange(localSearch);
    };

    const handleClearSearch = () => {
        setLocalSearch("");
        onSearchChange("");
    };

    const activeFilterEntries = Object.entries(appliedFilters || {}).filter(
        ([k, v]) => v !== "" && v !== null && v !== undefined && !(k === "effective_status" && v === "ALL")
    );

    const handleDraftChange = (field, value) => {
        setDraftFilters((prev) => ({ ...prev, [field]: value }));
    };

    const handleApply = (e) => {
        e.preventDefault();
        onApplyFilters(draftFilters);
    };

    return (
        <div className="card mb-4 shadow-sm">
            <div className="card-body">
                {/* 1. Large Global Search Bar */}
                <form onSubmit={handleSearchSubmit} className="mb-3">
                    <div className="row g-2 align-items-center">
                        <div className="col-lg-9 col-md-8">
                            <InputGroup size="lg">
                                <InputGroup.Text className="bg-white">
                                    <FontAwesomeIcon icon={faSearch} className="text-muted" />
                                </InputGroup.Text>
                                <Form.Control
                                    type="text"
                                    aria-label="Search subscriptions"
                                    placeholder="Search by user name, email, phone, user ID, subscription ID, plan, payment method, transaction ID, or status..."
                                    value={localSearch}
                                    onChange={(e) => setLocalSearch(e.target.value)}
                                />
                                {localSearch && (
                                    <Button
                                        type="button"
                                        variant="outline-secondary"
                                        aria-label="Clear search"
                                        onClick={handleClearSearch}
                                    >
                                        <FontAwesomeIcon icon={faTimes} />
                                    </Button>
                                )}
                                <Button type="submit" variant="primary">
                                    Search
                                </Button>
                            </InputGroup>
                        </div>
                        <div className="col-lg-3 col-md-4 d-flex justify-content-md-end gap-2">
                            <Button
                                type="button"
                                variant={advancedOpen ? "primary" : "outline-secondary"}
                                className="w-100 d-flex align-items-center justify-content-center gap-2"
                                onClick={() => setAdvancedOpen((prev) => !prev)}
                                aria-expanded={advancedOpen}
                            >
                                <FontAwesomeIcon icon={faSlidersH} />
                                <span>Advanced Filters</span>
                                {activeFilterEntries.length > 0 && (
                                    <span className="badge bg-warning text-dark">
                                        {activeFilterEntries.length}
                                    </span>
                                )}
                            </Button>
                        </div>
                    </div>
                </form>

                {/* 2. Status Quick Filter Chips */}
                <div
                    className="d-flex flex-wrap gap-2 mb-3"
                    role="tablist"
                    aria-label="Subscription status filters"
                >
                    {STATUS_TABS.map((tab) => {
                        const isActive = (activeStatus || "ALL") === tab.key;
                        const count = statusCounts[tab.key];
                        return (
                            <button
                                key={tab.key}
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                className={`btn btn-sm ${
                                    isActive ? "btn-primary" : "btn-outline-secondary"
                                } d-flex align-items-center gap-2`}
                                onClick={() => onStatusChange(tab.key)}
                            >
                                <span>{tab.label}</span>
                                {count !== undefined && (
                                    <span
                                        className={`badge ${
                                            isActive ? "bg-white text-primary" : "bg-light text-dark"
                                        }`}
                                    >
                                        {count}
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {/* 3. Expandable Advanced Filter Panel */}
                <Collapse in={advancedOpen}>
                    <div className="border-top pt-3 mt-2">
                        <form onSubmit={handleApply}>
                            <div className="row g-3">
                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-plan">
                                        Subscription Plan
                                    </Form.Label>
                                    <ThemedSelect
                                        inputId="filter-plan"
                                        size="sm"
                                        value={draftFilters.plan_id}
                                        onChange={(val) => handleDraftChange("plan_id", val)}
                                        options={[
                                            { value: "", label: "All Plans" },
                                            ...plans.map((p) => ({ value: String(p.id), label: p.name })),
                                        ]}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-status">
                                        Subscription Status
                                    </Form.Label>
                                    <ThemedSelect
                                        inputId="filter-status"
                                        size="sm"
                                        value={draftFilters.effective_status}
                                        onChange={(val) => handleDraftChange("effective_status", val)}
                                        options={STATUS_TABS.map((t) => ({ value: t.key, label: t.label }))}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-payment-method">
                                        Payment Method
                                    </Form.Label>
                                    <ThemedSelect
                                        inputId="filter-payment-method"
                                        size="sm"
                                        value={draftFilters.payment_type}
                                        onChange={(val) => handleDraftChange("payment_type", val)}
                                        options={[
                                            { value: "", label: "All Methods" },
                                            ...PAYMENT_METHOD_OPTIONS,
                                        ]}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-billing">
                                        Free / Paid
                                    </Form.Label>
                                    <ThemedSelect
                                        inputId="filter-billing"
                                        size="sm"
                                        value={draftFilters.billing_type}
                                        onChange={(val) => handleDraftChange("billing_type", val)}
                                        options={[
                                            { value: "", label: "All" },
                                            { value: "paid", label: "Paid Only" },
                                            { value: "free", label: "Free Only" },
                                        ]}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-start-from">
                                        Start Date From
                                    </Form.Label>
                                    <StockMateDatePicker
                                        id="filter-start-from"
                                        size="sm"
                                        value={draftFilters.start_date_from}
                                        maxDate={draftFilters.start_date_to || undefined}
                                        onChange={(val) => handleDraftChange("start_date_from", val)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-start-to">
                                        Start Date To
                                    </Form.Label>
                                    <StockMateDatePicker
                                        id="filter-start-to"
                                        size="sm"
                                        value={draftFilters.start_date_to}
                                        minDate={draftFilters.start_date_from || undefined}
                                        onChange={(val) => handleDraftChange("start_date_to", val)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-end-from">
                                        End Date From
                                    </Form.Label>
                                    <StockMateDatePicker
                                        id="filter-end-from"
                                        size="sm"
                                        value={draftFilters.end_date_from}
                                        maxDate={draftFilters.end_date_to || undefined}
                                        onChange={(val) => handleDraftChange("end_date_from", val)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-end-to">
                                        End Date To
                                    </Form.Label>
                                    <StockMateDatePicker
                                        id="filter-end-to"
                                        size="sm"
                                        value={draftFilters.end_date_to}
                                        minDate={draftFilters.end_date_from || undefined}
                                        onChange={(val) => handleDraftChange("end_date_to", val)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-created-from">
                                        Created From
                                    </Form.Label>
                                    <StockMateDatePicker
                                        id="filter-created-from"
                                        size="sm"
                                        value={draftFilters.created_from}
                                        maxDate={draftFilters.created_to || undefined}
                                        onChange={(val) => handleDraftChange("created_from", val)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-created-to">
                                        Created To
                                    </Form.Label>
                                    <StockMateDatePicker
                                        id="filter-created-to"
                                        size="sm"
                                        value={draftFilters.created_to}
                                        minDate={draftFilters.created_from || undefined}
                                        onChange={(val) => handleDraftChange("created_to", val)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-min-amount">
                                        Min Amount
                                    </Form.Label>
                                    <Form.Control
                                        id="filter-min-amount"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        size="sm"
                                        placeholder="0.00"
                                        value={draftFilters.min_amount}
                                        onChange={(e) => handleDraftChange("min_amount", e.target.value)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-max-amount">
                                        Max Amount
                                    </Form.Label>
                                    <Form.Control
                                        id="filter-max-amount"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        size="sm"
                                        placeholder="9999.00"
                                        value={draftFilters.max_amount}
                                        onChange={(e) => handleDraftChange("max_amount", e.target.value)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-trial">
                                        Trial / Non-Trial
                                    </Form.Label>
                                    <ThemedSelect
                                        inputId="filter-trial"
                                        size="sm"
                                        value={draftFilters.trial_filter}
                                        onChange={(val) => handleDraftChange("trial_filter", val)}
                                        options={[
                                            { value: "", label: "All" },
                                            { value: "trial", label: "Trial Subscriptions" },
                                            { value: "non_trial", label: "Non-Trial Only" },
                                        ]}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-grace">
                                        Grace Period
                                    </Form.Label>
                                    <ThemedSelect
                                        inputId="filter-grace"
                                        size="sm"
                                        value={draftFilters.grace_filter}
                                        onChange={(val) => handleDraftChange("grace_filter", val)}
                                        options={[
                                            { value: "", label: "All" },
                                            { value: "in_grace", label: "Currently In Grace" },
                                            { value: "has_grace", label: "Has Grace Date" },
                                        ]}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-user-id">
                                        User ID
                                    </Form.Label>
                                    <Form.Control
                                        id="filter-user-id"
                                        type="number"
                                        min="1"
                                        size="sm"
                                        placeholder="e.g. 547"
                                        value={draftFilters.user_id}
                                        onChange={(e) => handleDraftChange("user_id", e.target.value)}
                                    />
                                </div>

                                <div className="col-md-3">
                                    <Form.Label className="small fw-semibold" htmlFor="filter-store-id">
                                        Store ID
                                    </Form.Label>
                                    <Form.Control
                                        id="filter-store-id"
                                        type="number"
                                        min="1"
                                        size="sm"
                                        placeholder="e.g. 1"
                                        value={draftFilters.store_id}
                                        onChange={(e) => handleDraftChange("store_id", e.target.value)}
                                    />
                                </div>
                            </div>

                            <div className="d-flex justify-content-end gap-2 mt-3">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline-secondary"
                                    onClick={onClearAll}
                                >
                                    Clear All
                                </Button>
                                <Button type="submit" size="sm" variant="primary">
                                    <FontAwesomeIcon icon={faFilter} className="me-1" />
                                    Apply Filters
                                </Button>
                            </div>
                        </form>
                    </div>
                </Collapse>

                {/* Result & Active Filter Summary */}
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                    <span className="text-muted small">
                        Showing <strong>{totalRecord}</strong> matching subscription(s)
                    </span>
                    {(localSearch || activeFilterEntries.length > 0) && (
                        <div className="d-flex flex-wrap align-items-center gap-2">
                            {localSearch && (
                                <span className="badge bg-light text-dark border">
                                    Search: "{localSearch}"
                                </span>
                            )}
                            {activeFilterEntries.map(([key, val]) => (
                                <span key={key} className="badge bg-light text-dark border">
                                    {key}: {val}
                                </span>
                            ))}
                            <button
                                type="button"
                                className="btn btn-link btn-sm p-0 text-decoration-none"
                                onClick={onClearAll}
                            >
                                Reset All
                            </button>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
};

export default SubscriptionFilterBar;
