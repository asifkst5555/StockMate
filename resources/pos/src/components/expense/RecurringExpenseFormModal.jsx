import React, { useCallback, useEffect, useMemo, useState } from "react";
import { Alert, Button, Col, Form, Modal, Row } from "react-bootstrap-v5";
import moment from "moment";
import ThemedSelect from "../../shared/select/ThemedSelect";
import StockMateDatePicker from "../../shared/date-picker/StockMateDatePicker";
import {
    COMMON_TIMEZONES,
    createRecurringExpense,
    FREQUENCY_OPTIONS,
    MONTH_OPTIONS,
    resolveDefaultTimezone,
    updateRecurringExpense,
    WEEKDAY_OPTIONS,
} from "../../shared/recurringExpenses/recurringExpenseApi";

const RecurringExpenseFormModal = ({
    show,
    onHide,
    editingSchedule,
    expenseCategories = [],
    warehouses = [],
    stores = [],
    users = [],
    activeStoreId = null,
    defaultTimezone = null,
    currencySymbol = "",
    onSaved,
}) => {
    const isEdit = Boolean(editingSchedule?.id);
    const defaultTz = useMemo(
        () => defaultTimezone || resolveDefaultTimezone(),
        [defaultTimezone]
    );

    const buildInitialState = useCallback(() => {
        if (editingSchedule) {
            return {
                title: editingSchedule.title || "",
                expense_category_id: String(editingSchedule.expense_category_id || ""),
                amount: editingSchedule.amount !== undefined ? String(editingSchedule.amount) : "",
                frequency: editingSchedule.frequency || "monthly",
                day_of_week:
                    editingSchedule.day_of_week !== null && editingSchedule.day_of_week !== undefined
                        ? String(editingSchedule.day_of_week)
                        : "1",
                day_of_month:
                    editingSchedule.day_of_month !== null && editingSchedule.day_of_month !== undefined
                        ? String(editingSchedule.day_of_month)
                        : "1",
                month_of_year:
                    editingSchedule.month_of_year !== null && editingSchedule.month_of_year !== undefined
                        ? String(editingSchedule.month_of_year)
                        : "1",
                start_date: editingSchedule.start_date || moment().format("YYYY-MM-DD"),
                end_date: editingSchedule.end_date || "",
                store_id: editingSchedule.store_id ? String(editingSchedule.store_id) : "",
                warehouse_id: editingSchedule.warehouse_id ? String(editingSchedule.warehouse_id) : "",
                assigned_user_id: editingSchedule.assigned_user_id
                    ? String(editingSchedule.assigned_user_id)
                    : "",
                timezone: editingSchedule.timezone || defaultTz,
                description: editingSchedule.description || "",
                notes: editingSchedule.notes || "",
            };
        }

        const today = moment().format("YYYY-MM-DD");
        return {
            title: "",
            expense_category_id: "",
            amount: "",
            frequency: "monthly",
            day_of_week: String(moment().day()),
            day_of_month: String(moment().date()),
            month_of_year: String(moment().month() + 1),
            start_date: today,
            end_date: "",
            store_id: activeStoreId ? String(activeStoreId) : "",
            warehouse_id: "",
            assigned_user_id: "",
            timezone: defaultTz,
            description: "",
            notes: "",
        };
    }, [editingSchedule, defaultTz, activeStoreId]);

    const [form, setForm] = useState(buildInitialState);
    const [errors, setErrors] = useState({});
    const [submitError, setSubmitError] = useState(null);
    const [submitting, setSubmitting] = useState(false);

    useEffect(() => {
        if (show) {
            setForm(buildInitialState());
            setErrors({});
            setSubmitError(null);
        }
    }, [show, buildInitialState]);

    const normalizedCategories = useMemo(
        () =>
            (Array.isArray(expenseCategories) ? expenseCategories : [])
                .filter((c) => c?.attributes?.is_active !== false && c?.is_active !== false)
                .map((c) => ({
                    id: String(c.id),
                    name: c.attributes?.name || c.name || `Category #${c.id}`,
                })),
        [expenseCategories]
    );

    const normalizedStores = useMemo(
        () =>
            (Array.isArray(stores) ? stores : []).map((s) => ({
                id: String(s.id),
                name: s.attributes?.name || s.name || `Store #${s.id}`,
            })),
        [stores]
    );

    const normalizedWarehouses = useMemo(() => {
        const list = Array.isArray(warehouses) ? warehouses : [];
        return list
            .filter((w) => {
                if (!form.store_id) return true;
                const wStoreId = w.attributes?.store_id ?? w.store_id;
                return !wStoreId || String(wStoreId) === String(form.store_id);
            })
            .map((w) => ({
                id: String(w.id),
                name: w.attributes?.name || w.name || `Warehouse #${w.id}`,
            }));
    }, [warehouses, form.store_id]);

    const normalizedUsers = useMemo(
        () =>
            (Array.isArray(users) ? users : []).map((u) => {
                const attrs = u.attributes || u;
                const label = `${attrs.first_name || ""} ${attrs.last_name || ""}`.trim() || attrs.email || `User #${u.id}`;
                return { id: String(u.id), name: label };
            }),
        [users]
    );

    const timezoneOptions = useMemo(() => {
        const set = new Set(COMMON_TIMEZONES);
        if (defaultTz) set.add(defaultTz);
        if (form.timezone) set.add(form.timezone);
        return Array.from(set);
    }, [defaultTz, form.timezone]);

    const categoryOptions = useMemo(
        () => normalizedCategories.map((cat) => ({ value: cat.id, label: cat.name })),
        [normalizedCategories]
    );

    const timezoneSelectOptions = useMemo(
        () => timezoneOptions.map((tz) => ({ value: tz, label: tz })),
        [timezoneOptions]
    );

    const weekdaySelectOptions = useMemo(
        () => WEEKDAY_OPTIONS.map((d) => ({ value: String(d.value), label: d.label })),
        []
    );

    const monthSelectOptions = useMemo(
        () => MONTH_OPTIONS.map((m) => ({ value: String(m.value), label: m.label })),
        []
    );

    const storeSelectOptions = useMemo(
        () => [
            { value: "", label: "Active Store (Default)" },
            ...normalizedStores.map((s) => ({ value: s.id, label: s.name })),
        ],
        [normalizedStores]
    );

    const warehouseSelectOptions = useMemo(
        () => [
            { value: "", label: "Store-level expense (No warehouse)" },
            ...normalizedWarehouses.map((w) => ({ value: w.id, label: w.name })),
        ],
        [normalizedWarehouses]
    );

    const staffSelectOptions = useMemo(
        () => [
            { value: "", label: "Unassigned" },
            ...normalizedUsers.map((u) => ({ value: u.id, label: u.name })),
        ],
        [normalizedUsers]
    );

    const handleChange = (field, value) => {
        setForm((prev) => {
            const next = { ...prev, [field]: value };
            if (field === "store_id" && value !== prev.store_id) {
                next.warehouse_id = "";
            }
            return next;
        });
        setErrors((prev) => ({ ...prev, [field]: "" }));
        setSubmitError(null);
    };

    const validate = () => {
        const errs = {};
        if (!String(form.title || "").trim()) {
            errs.title = "Expense title is required.";
        }
        if (!form.expense_category_id) {
            errs.expense_category_id = "Expense category is required.";
        }
        const amt = Number(form.amount);
        if (!form.amount || Number.isNaN(amt) || amt <= 0) {
            errs.amount = "Amount must be greater than 0.";
        }
        if (!form.start_date) {
            errs.start_date = "Start date is required.";
        }
        if (form.end_date && form.start_date && form.end_date < form.start_date) {
            errs.end_date = "End date must be on or after the start date.";
        }
        if (form.frequency === "weekly" && (form.day_of_week === "" || Number(form.day_of_week) < 0 || Number(form.day_of_week) > 6)) {
            errs.day_of_week = "Select a valid weekday.";
        }
        if (["monthly", "yearly"].includes(form.frequency)) {
            const dom = Number(form.day_of_month);
            if (!dom || dom < 1 || dom > 31) {
                errs.day_of_month = "Day of month must be between 1 and 31.";
            }
        }
        if (form.frequency === "yearly") {
            const moy = Number(form.month_of_year);
            if (!moy || moy < 1 || moy > 12) {
                errs.month_of_year = "Select a valid month.";
            }
        }
        setErrors(errs);
        return Object.keys(errs).length === 0;
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (submitting || !validate()) return;

        const payload = {
            title: String(form.title).trim(),
            expense_category_id: Number(form.expense_category_id),
            amount: Number(form.amount),
            frequency: form.frequency,
            day_of_week: form.frequency === "weekly" ? Number(form.day_of_week) : null,
            day_of_month: ["monthly", "yearly"].includes(form.frequency)
                ? Number(form.day_of_month)
                : null,
            month_of_year: form.frequency === "yearly" ? Number(form.month_of_year) : null,
            start_date: form.start_date,
            end_date: form.end_date || null,
            store_id: form.store_id ? Number(form.store_id) : null,
            warehouse_id: form.warehouse_id ? Number(form.warehouse_id) : null,
            assigned_user_id: form.assigned_user_id ? Number(form.assigned_user_id) : null,
            timezone: form.timezone || defaultTz,
            description: form.description ? String(form.description).trim() : null,
            notes: form.notes ? String(form.notes).trim() : null,
        };

        setSubmitting(true);
        setSubmitError(null);
        try {
            const res = isEdit
                ? await updateRecurringExpense(editingSchedule.id, payload)
                : await createRecurringExpense(payload);
            onSaved?.(res?.data?.data, isEdit);
        } catch (err) {
            const resp = err?.response?.data;
            if (resp?.errors && typeof resp.errors === "object") {
                const flatErrors = {};
                Object.entries(resp.errors).forEach(([k, v]) => {
                    flatErrors[k] = Array.isArray(v) ? v[0] : String(v);
                });
                setErrors(flatErrors);
            }
            setSubmitError(resp?.message || "Failed to save recurring expense schedule.");
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Modal show={show} onHide={onHide} size="lg" centered backdrop="static">
            <Form onSubmit={handleSubmit}>
                <Modal.Header closeButton>
                    <Modal.Title className="fw-bold">
                        {isEdit ? "Edit Recurring Expense Schedule" : "New Recurring Expense"}
                    </Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {isEdit && (
                        <Alert variant="warning" className="py-2 small">
                            Updates affect future occurrences only. Previously generated expense records remain untouched.
                        </Alert>
                    )}
                    {submitError && (
                        <Alert variant="danger" className="py-2 small">
                            {submitError}
                        </Alert>
                    )}

                    <Row className="g-3">
                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-title">
                                Expense Title <span className="text-danger">*</span>
                            </Form.Label>
                            <Form.Control
                                id="re-title"
                                type="text"
                                className="sm-re-modal-input"
                                placeholder="e.g. Shop Rent"
                                value={form.title}
                                onChange={(e) => handleChange("title", e.target.value)}
                                isInvalid={Boolean(errors.title)}
                            />
                            <Form.Control.Feedback type="invalid">
                                {errors.title}
                            </Form.Control.Feedback>
                        </Col>

                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-category">
                                Expense Category <span className="text-danger">*</span>
                            </Form.Label>
                            <ThemedSelect
                                inputId="re-category"
                                ariaLabel="Expense Category"
                                placeholder="Select category..."
                                options={categoryOptions}
                                value={form.expense_category_id}
                                isSearchable={true}
                                isInvalid={Boolean(errors.expense_category_id)}
                                onChange={(val) => handleChange("expense_category_id", val)}
                            />
                            {errors.expense_category_id && (
                                <div className="invalid-feedback d-block">
                                    {errors.expense_category_id}
                                </div>
                            )}
                        </Col>

                        <Col md={4}>
                            <Form.Label className="fw-semibold" htmlFor="re-amount">
                                Amount {currencySymbol ? `(${currencySymbol})` : ""}{" "}
                                <span className="text-danger">*</span>
                            </Form.Label>
                            <Form.Control
                                id="re-amount"
                                type="number"
                                step="0.01"
                                min="0.01"
                                className="sm-re-modal-input"
                                placeholder="0.00"
                                value={form.amount}
                                onChange={(e) => handleChange("amount", e.target.value)}
                                isInvalid={Boolean(errors.amount)}
                            />
                            <Form.Control.Feedback type="invalid">
                                {errors.amount}
                            </Form.Control.Feedback>
                        </Col>

                        <Col md={4}>
                            <Form.Label className="fw-semibold" htmlFor="re-frequency">
                                Frequency <span className="text-danger">*</span>
                            </Form.Label>
                            <ThemedSelect
                                inputId="re-frequency"
                                ariaLabel="Frequency"
                                options={FREQUENCY_OPTIONS}
                                value={form.frequency}
                                isSearchable={false}
                                onChange={(val) => handleChange("frequency", val || "monthly")}
                            />
                        </Col>

                        <Col md={4}>
                            <Form.Label className="fw-semibold" htmlFor="re-timezone">
                                Timezone
                            </Form.Label>
                            <ThemedSelect
                                inputId="re-timezone"
                                ariaLabel="Timezone"
                                options={timezoneSelectOptions}
                                value={form.timezone}
                                isSearchable={true}
                                isInvalid={Boolean(errors.timezone)}
                                onChange={(val) => handleChange("timezone", val || defaultTz)}
                            />
                            {errors.timezone && (
                                <div className="invalid-feedback d-block">
                                    {errors.timezone}
                                </div>
                            )}
                        </Col>

                        {form.frequency === "weekly" && (
                            <Col md={6}>
                                <Form.Label className="fw-semibold" htmlFor="re-weekday">
                                    Weekday <span className="text-danger">*</span>
                                </Form.Label>
                                <ThemedSelect
                                    inputId="re-weekday"
                                    ariaLabel="Weekday"
                                    options={weekdaySelectOptions}
                                    value={form.day_of_week}
                                    isSearchable={false}
                                    isInvalid={Boolean(errors.day_of_week)}
                                    onChange={(val) => handleChange("day_of_week", val)}
                                />
                                {errors.day_of_week && (
                                    <div className="invalid-feedback d-block">
                                        {errors.day_of_week}
                                    </div>
                                )}
                            </Col>
                        )}

                        {form.frequency === "yearly" && (
                            <Col md={4}>
                                <Form.Label className="fw-semibold" htmlFor="re-month">
                                    Month <span className="text-danger">*</span>
                                </Form.Label>
                                <ThemedSelect
                                    inputId="re-month"
                                    ariaLabel="Month"
                                    options={monthSelectOptions}
                                    value={form.month_of_year}
                                    isSearchable={true}
                                    isInvalid={Boolean(errors.month_of_year)}
                                    onChange={(val) => handleChange("month_of_year", val)}
                                />
                                {errors.month_of_year && (
                                    <div className="invalid-feedback d-block">
                                        {errors.month_of_year}
                                    </div>
                                )}
                            </Col>
                        )}

                        {(form.frequency === "monthly" || form.frequency === "yearly") && (
                            <Col md={form.frequency === "yearly" ? 4 : 6}>
                                <Form.Label className="fw-semibold" htmlFor="re-dom">
                                    Day of Month (1–31) <span className="text-danger">*</span>
                                </Form.Label>
                                <Form.Control
                                    id="re-dom"
                                    type="number"
                                    min="1"
                                    max="31"
                                    className="sm-re-modal-input"
                                    value={form.day_of_month}
                                    onChange={(e) => handleChange("day_of_month", e.target.value)}
                                    isInvalid={Boolean(errors.day_of_month)}
                                />
                                <Form.Text className="text-muted">
                                    Shorter months automatically use the last day of the month.
                                </Form.Text>
                                <Form.Control.Feedback type="invalid">
                                    {errors.day_of_month}
                                </Form.Control.Feedback>
                            </Col>
                        )}

                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-start-date">
                                Start Date <span className="text-danger">*</span>
                            </Form.Label>
                            <StockMateDatePicker
                                id="re-start-date"
                                ariaLabel="Start Date"
                                value={form.start_date}
                                isClearable={false}
                                isInvalid={Boolean(errors.start_date)}
                                onChange={(val) => handleChange("start_date", val)}
                            />
                            {errors.start_date && (
                                <div className="invalid-feedback d-block">
                                    {errors.start_date}
                                </div>
                            )}
                        </Col>

                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-end-date">
                                End Date (Optional)
                            </Form.Label>
                            <StockMateDatePicker
                                id="re-end-date"
                                ariaLabel="End Date"
                                placeholder="No end date (optional)"
                                value={form.end_date}
                                minDate={form.start_date || undefined}
                                isClearable={true}
                                isInvalid={Boolean(errors.end_date)}
                                onChange={(val) => handleChange("end_date", val)}
                            />
                            {errors.end_date && (
                                <div className="invalid-feedback d-block">
                                    {errors.end_date}
                                </div>
                            )}
                        </Col>

                        {normalizedStores.length > 0 && (
                            <Col md={6}>
                                <Form.Label className="fw-semibold" htmlFor="re-store">
                                    Store
                                </Form.Label>
                                <ThemedSelect
                                    inputId="re-store"
                                    ariaLabel="Store"
                                    options={storeSelectOptions}
                                    value={form.store_id}
                                    isInvalid={Boolean(errors.store_id)}
                                    onChange={(val) => handleChange("store_id", val)}
                                />
                                {errors.store_id && (
                                    <div className="invalid-feedback d-block">
                                        {errors.store_id}
                                    </div>
                                )}
                            </Col>
                        )}

                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-warehouse">
                                Warehouse (Optional)
                            </Form.Label>
                            <ThemedSelect
                                inputId="re-warehouse"
                                ariaLabel="Warehouse"
                                options={warehouseSelectOptions}
                                value={form.warehouse_id}
                                isInvalid={Boolean(errors.warehouse_id)}
                                onChange={(val) => handleChange("warehouse_id", val)}
                            />
                            {errors.warehouse_id && (
                                <div className="invalid-feedback d-block">
                                    {errors.warehouse_id}
                                </div>
                            )}
                        </Col>

                        <Col md={normalizedStores.length > 0 ? 6 : 12}>
                            <Form.Label className="fw-semibold" htmlFor="re-staff">
                                Assigned Staff (Optional)
                            </Form.Label>
                            <ThemedSelect
                                inputId="re-staff"
                                ariaLabel="Assigned Staff"
                                options={staffSelectOptions}
                                value={form.assigned_user_id}
                                onChange={(val) => handleChange("assigned_user_id", val)}
                            />
                        </Col>

                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-description">
                                Description (Copied to Expenses)
                            </Form.Label>
                            <Form.Control
                                id="re-description"
                                as="textarea"
                                rows={2}
                                placeholder="Description included on generated expenses"
                                value={form.description}
                                onChange={(e) => handleChange("description", e.target.value)}
                            />
                        </Col>

                        <Col md={6}>
                            <Form.Label className="fw-semibold" htmlFor="re-notes">
                                Internal Schedule Notes
                            </Form.Label>
                            <Form.Control
                                id="re-notes"
                                as="textarea"
                                rows={2}
                                placeholder="Internal notes (optional)"
                                value={form.notes}
                                onChange={(e) => handleChange("notes", e.target.value)}
                            />
                        </Col>
                    </Row>
                </Modal.Body>
                <Modal.Footer className="border-top bg-light bg-opacity-50">
                    <Button variant="outline-secondary" onClick={onHide} disabled={submitting}>
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        disabled={submitting}
                        style={{ backgroundColor: "#f97316", borderColor: "#f97316", color: "#fff" }}
                    >
                        {submitting
                            ? "Saving..."
                            : isEdit
                            ? "Update Schedule"
                            : "Create Recurring Schedule"}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default RecurringExpenseFormModal;
