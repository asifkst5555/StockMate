import React, { useEffect, useState } from "react";
import Form from "react-bootstrap/Form";
import { connect, useDispatch } from "react-redux";
import { useNavigate } from "react-router-dom";
import { frequencies, planFeatures, PLAN_TIERS } from "../../../constants";
import ModelFooter from "../../../shared/components/modelFooter";
import ReactSelect from "../../../shared/select/reactSelect";
import {
    getFormattedMessage,
    getFormattedOptions,
    placeholderText,
} from "../../../shared/sharedMethod";
import { fetchCurrencies } from "../../../store/action/currencyAction";
import { editPlan } from "../../../store/action/admin/plansAction";

const PlanForm = (props) => {
    const { singlePlan, createPlan, id, fetchCurrencies, currencies } = props;
    const dispatch = useDispatch();
    const navigate = useNavigate();

    const planData = singlePlan && singlePlan.length === 1 ? singlePlan[0] : null;

    const initialTier = planData?.tier
        ? {
              label:
                  PLAN_TIERS.find((t) => t.id === planData.tier)?.name ||
                  planData.tier.charAt(0).toUpperCase() + planData.tier.slice(1),
              value: planData.tier,
          }
        : { label: "Starter", value: "starter" };

    const [planValue, setPlanValue] = useState({
        name: planData ? planData.name : "",
        price: planData ? planData.price : "",
        frequency: planData
            ? planData.frequency
            : {
                  label: getFormattedMessage("monthly.title"),
                  value: 2,
              },
        currency_id: planData ? planData.currency_id : null,
        trial_days: planData ? planData.trial_days : 7,
        tier: initialTier,
        is_active: planData ? Boolean(planData.is_active) : true,
        is_public: planData ? Boolean(planData.is_public) : true,
        custom_duration_days: planData ? (planData.custom_duration_days || "") : "",
        // Limits
        no_of_stores: planData ? planData.no_of_stores : 1,
        max_products: planData?.limits ? planData.limits.max_products : -1,
        max_customers: planData?.limits ? planData.limits.max_customers : -1,
        max_suppliers: planData?.limits ? planData.limits.max_suppliers : -1,
        max_monthly_sales: planData?.limits ? planData.limits.max_monthly_sales : -1,
        max_users: planData?.limits ? planData.limits.max_users : -1,
        max_warehouses: planData?.limits ? planData.limits.max_warehouses : -1,
    });

    useEffect(() => {
        fetchCurrencies();
    }, []);

    const [errors, setErrors] = useState({
        name: "",
        price: "",
        frequency: "",
        currency_id: "",
        features: "",
    });

    const [features, setFeatures] = useState(planFeatures);
    const [allChecked, setAllChecked] = useState(false);

    useEffect(() => {
        if (planData?.features) {
            const featureData = planData.features;
            const updatedFeatures = planFeatures.map((feature) => ({
                ...feature,
                selected: featureData[feature.key] === 1,
            }));
            setFeatures(updatedFeatures);
        }
    }, [singlePlan]);

    const handleValidation = () => {
        let errorss = {};
        let isValid = true;

        if (!planValue["name"]) {
            errorss["name"] = getFormattedMessage("globally.input.name.validate.label");
            isValid = false;
        } else if (planValue["price"] === "" || planValue["price"] === null) {
            errorss["price"] = getFormattedMessage("price.input.validate.label");
            isValid = false;
        } else if (!planValue["currency_id"]) {
            errorss["currency_id"] = getFormattedMessage("currency.input.validate.label");
            isValid = false;
        } else if (
            planValue["no_of_stores"] === "" ||
            (Number(planValue["no_of_stores"]) < 1 && Number(planValue["no_of_stores"]) !== -1)
        ) {
            errorss["no_of_stores"] = getFormattedMessage("number.of.stores.validate.title");
            isValid = false;
        } else if (!planValue["frequency"]) {
            errorss["frequency"] = getFormattedMessage("frequency.input.validate.label");
            isValid = false;
        }

        if (!features.some((feature) => feature.selected)) {
            errorss["features"] = getFormattedMessage("features.validate.label");
            isValid = false;
        }
        setErrors(errorss);
        return isValid;
    };

    const onChangeInput = (e) => {
        const { name, value } = e.target;
        setPlanValue((inputs) => ({
            ...inputs,
            [name]: value,
        }));
        setErrors((prev) => ({ ...prev, [name]: "" }));
    };

    const handleQuotaToggle = (field, isUnlimited) => {
        setPlanValue((prev) => ({
            ...prev,
            [field]: isUnlimited ? -1 : 1,
        }));
    };

    const formattedFrequencyOptions = getFormattedOptions(frequencies);
    const tierOptions = PLAN_TIERS.map((t) => ({ label: t.name, value: t.id }));

    const onSubmit = (event) => {
        event.preventDefault();
        const valid = handleValidation();

        const selectedFeatures = features
            .filter((feature) => feature.selected)
            .map((key) => key.key);

        const formattedData = {
            ...planValue,
            frequency: planValue.frequency?.value,
            currency_id: planValue?.currency_id?.value,
            tier: planValue.tier?.value || "starter",
            features: selectedFeatures,
            no_of_stores: planValue.no_of_stores,
            max_stores: planValue.no_of_stores,
            max_products: planValue.max_products,
            max_customers: planValue.max_customers,
            max_suppliers: planValue.max_suppliers,
            max_monthly_sales: planValue.max_monthly_sales,
            max_users: planValue.max_users,
            max_warehouses: planValue.max_warehouses,
            is_active: planValue.is_active ? 1 : 0,
            is_public: planValue.is_public ? 1 : 0,
            custom_duration_days:
                Number(planValue.frequency?.value) === 4
                    ? Number(planValue.custom_duration_days) || null
                    : null,
        };

        if (singlePlan && valid) {
            dispatch(editPlan(id, formattedData, navigate));
        } else if (valid) {
            createPlan(formattedData);
        }
    };

    const onFrequencyChange = (obj) => {
        setPlanValue((plan) => ({ ...plan, frequency: obj }));
        setErrors((prev) => ({ ...prev, frequency: "" }));
    };

    const onCurrencyChange = (obj) => {
        setPlanValue((plan) => ({ ...plan, currency_id: obj }));
        setErrors((prev) => ({ ...prev, currency_id: "" }));
    };

    const onTierChange = (obj) => {
        setPlanValue((plan) => ({ ...plan, tier: obj }));
    };

    const handleChanged = (event) => {
        let itemName = event.target.name;
        let checked = event.target.checked;

        if (itemName === "all_check") {
            setAllChecked(!allChecked);
            setFeatures(features.map((item) => ({ ...item, selected: checked })));
        } else {
            setFeatures(
                features.map((item) =>
                    item.key === itemName ? { ...item, selected: checked } : item
                )
            );
        }
    };

    useEffect(() => {
        setAllChecked(features.every((item) => item.selected));
    }, [features]);

    return (
        <div className="card">
            <div className="card-body">
                <Form onSubmit={onSubmit}>
                    <div className="row">
                        {/* Section Header: Plan Details */}
                        <div className="col-12 mb-3">
                            <h5 className="text-primary border-bottom pb-2">Plan Details</h5>
                        </div>

                        {/* Name */}
                        <div className="col-md-6 mb-3">
                            <label className="form-label">
                                {getFormattedMessage("globally.input.name.label")}:
                                <span className="required" />
                            </label>
                            <input
                                type="text"
                                name="name"
                                value={planValue.name}
                                placeholder={placeholderText("globally.input.name.label")}
                                className="form-control"
                                autoFocus={true}
                                onChange={onChangeInput}
                            />
                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                {errors["name"] || null}
                            </span>
                        </div>

                        {/* Tier */}
                        <div className="col-md-6 mb-3">
                            <ReactSelect
                                title="Plan Tier"
                                placeholder="Select Tier"
                                defaultValue={planValue?.tier}
                                value={planValue?.tier}
                                data={tierOptions}
                                onChange={onTierChange}
                            />
                        </div>

                        {/* Frequency */}
                        <div className="col-md-6 mb-3">
                            <ReactSelect
                                title={getFormattedMessage("frequency.title")}
                                placeholder={placeholderText("frequency.title")}
                                defaultValue={planValue?.frequency}
                                value={planValue?.frequency}
                                multiLanguageOption={formattedFrequencyOptions}
                                onChange={onFrequencyChange}
                            />
                        </div>

                        {/* Custom Duration Days (only when frequency is custom/unlimited) */}
                        {Number(planValue.frequency?.value) === 4 && (
                            <div className="col-md-6 mb-3">
                                <label className="form-label">Custom Duration (Days):</label>
                                <input
                                    type="number"
                                    name="custom_duration_days"
                                    min={1}
                                    value={planValue.custom_duration_days}
                                    placeholder="Enter duration in days (e.g. 14, 90)"
                                    className="form-control"
                                    onChange={onChangeInput}
                                />
                            </div>
                        )}

                        {/* Price */}
                        <div className="col-md-6 mb-3">
                            <label className="form-label">
                                {getFormattedMessage("price.title")}:
                                <span className="required" />
                            </label>
                            <input
                                type="number"
                                name="price"
                                min={0}
                                step="0.01"
                                value={planValue.price}
                                placeholder={placeholderText("price.title")}
                                className="form-control"
                                onChange={onChangeInput}
                            />
                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                {errors["price"] || null}
                            </span>
                        </div>

                        {/* Currency */}
                        <div className="col-md-6 mb-3">
                            <ReactSelect
                                title={getFormattedMessage("currency.title")}
                                placeholder={placeholderText("currency.title")}
                                value={planValue?.currency_id}
                                data={currencies}
                                onChange={onCurrencyChange}
                                errors={errors["currency_id"]}
                            />
                        </div>

                        {/* Trial Days */}
                        <div className="col-md-6 mb-3">
                            <label className="form-label">
                                {getFormattedMessage("trial-days.title")}:
                            </label>
                            <input
                                type="number"
                                name="trial_days"
                                min={0}
                                value={planValue.trial_days}
                                placeholder={placeholderText("trial-days.title")}
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Status & Visibility Switches */}
                        <div className="col-md-3 mb-3">
                            <label className="form-label d-block">Status</label>
                            <div className="form-check form-switch mt-2">
                                <input
                                    className="form-check-input"
                                    type="checkbox"
                                    id="planIsActiveSwitch"
                                    checked={planValue.is_active}
                                    onChange={(e) =>
                                        setPlanValue((prev) => ({
                                            ...prev,
                                            is_active: e.target.checked,
                                        }))
                                    }
                                />
                                <label className="form-check-label" htmlFor="planIsActiveSwitch">
                                    {planValue.is_active ? (
                                        <span className="badge bg-success">Active</span>
                                    ) : (
                                        <span className="badge bg-danger">Inactive</span>
                                    )}
                                </label>
                            </div>
                        </div>

                        <div className="col-md-3 mb-3">
                            <label className="form-label d-block">Catalog Visibility</label>
                            <div className="form-check form-switch mt-2">
                                <input
                                    className="form-check-input"
                                    type="checkbox"
                                    id="planIsPublicSwitch"
                                    checked={planValue.is_public}
                                    onChange={(e) =>
                                        setPlanValue((prev) => ({
                                            ...prev,
                                            is_public: e.target.checked,
                                        }))
                                    }
                                />
                                <label className="form-check-label" htmlFor="planIsPublicSwitch">
                                    {planValue.is_public ? (
                                        <span className="badge bg-info">Public</span>
                                    ) : (
                                        <span className="badge bg-secondary">Private Only</span>
                                    )}
                                </label>
                            </div>
                        </div>

                        {/* Section Header: Quotas & Feature Limits */}
                        <div className="col-12 mt-3 mb-3">
                            <h5 className="text-primary border-bottom pb-2">
                                Quota Limits (-1 = Unlimited)
                            </h5>
                        </div>

                        {/* Max Stores */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Max Stores:<span className="required" /></label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.no_of_stores) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("no_of_stores", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="no_of_stores"
                                min={1}
                                disabled={Number(planValue.no_of_stores) === -1}
                                value={
                                    Number(planValue.no_of_stores) === -1
                                        ? ""
                                        : planValue.no_of_stores
                                }
                                placeholder={
                                    Number(planValue.no_of_stores) === -1 ? "Unlimited (-1)" : "1"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                {errors["no_of_stores"] || null}
                            </span>
                        </div>

                        {/* Max Products */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Max Products:</label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.max_products) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("max_products", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="max_products"
                                min={1}
                                disabled={Number(planValue.max_products) === -1}
                                value={
                                    Number(planValue.max_products) === -1
                                        ? ""
                                        : planValue.max_products
                                }
                                placeholder={
                                    Number(planValue.max_products) === -1
                                        ? "Unlimited (-1)"
                                        : "e.g. 500"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Max Customers */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Max Customers:</label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.max_customers) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("max_customers", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="max_customers"
                                min={1}
                                disabled={Number(planValue.max_customers) === -1}
                                value={
                                    Number(planValue.max_customers) === -1
                                        ? ""
                                        : planValue.max_customers
                                }
                                placeholder={
                                    Number(planValue.max_customers) === -1
                                        ? "Unlimited (-1)"
                                        : "e.g. 1000"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Max Suppliers */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Max Suppliers:</label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.max_suppliers) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("max_suppliers", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="max_suppliers"
                                min={1}
                                disabled={Number(planValue.max_suppliers) === -1}
                                value={
                                    Number(planValue.max_suppliers) === -1
                                        ? ""
                                        : planValue.max_suppliers
                                }
                                placeholder={
                                    Number(planValue.max_suppliers) === -1
                                        ? "Unlimited (-1)"
                                        : "e.g. 200"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Max Users */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Max Staff Users:</label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.max_users) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("max_users", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="max_users"
                                min={1}
                                disabled={Number(planValue.max_users) === -1}
                                value={
                                    Number(planValue.max_users) === -1 ? "" : planValue.max_users
                                }
                                placeholder={
                                    Number(planValue.max_users) === -1 ? "Unlimited (-1)" : "e.g. 5"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Max Warehouses */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Max Warehouses:</label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.max_warehouses) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("max_warehouses", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="max_warehouses"
                                min={1}
                                disabled={Number(planValue.max_warehouses) === -1}
                                value={
                                    Number(planValue.max_warehouses) === -1
                                        ? ""
                                        : planValue.max_warehouses
                                }
                                placeholder={
                                    Number(planValue.max_warehouses) === -1
                                        ? "Unlimited (-1)"
                                        : "e.g. 2"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Max Monthly Sales */}
                        <div className="col-md-4 mb-3">
                            <div className="d-flex justify-content-between align-items-center mb-1">
                                <label className="form-label mb-0">Monthly Sales / Invoices:</label>
                                <label className="form-check form-check-inline mb-0 small">
                                    <input
                                        type="checkbox"
                                        className="form-check-input"
                                        checked={Number(planValue.max_monthly_sales) === -1}
                                        onChange={(e) =>
                                            handleQuotaToggle("max_monthly_sales", e.target.checked)
                                        }
                                    />
                                    <span className="form-check-label">Unlimited</span>
                                </label>
                            </div>
                            <input
                                type="number"
                                name="max_monthly_sales"
                                min={1}
                                disabled={Number(planValue.max_monthly_sales) === -1}
                                value={
                                    Number(planValue.max_monthly_sales) === -1
                                        ? ""
                                        : planValue.max_monthly_sales
                                }
                                placeholder={
                                    Number(planValue.max_monthly_sales) === -1
                                        ? "Unlimited (-1)"
                                        : "e.g. 2000"
                                }
                                className="form-control"
                                onChange={onChangeInput}
                            />
                        </div>

                        {/* Section Header: Features */}
                        <div className="col-12 mt-3 mb-3">
                            <div className="d-flex align-items-center justify-content-between border-bottom pb-2">
                                <h5 className="text-primary mb-0">
                                    {getFormattedMessage("features.title")}
                                    <span className="required" />
                                </h5>
                                <label className="form-check form-check-custom form-check-solid form-check-inline d-flex align-items-center cursor-pointer mb-0">
                                    <input
                                        type="checkbox"
                                        checked={allChecked}
                                        name="all_check"
                                        onChange={handleChanged}
                                        className="me-2 form-check-input cursor-pointer"
                                    />
                                    <span className="fw-bold">
                                        {getFormattedMessage("select-all.features.label")}
                                    </span>
                                </label>
                            </div>
                            <span className="text-danger d-block fw-400 fs-small mt-2">
                                {errors["features"] || null}
                            </span>
                        </div>

                        {/* Feature Checkboxes */}
                        <div className="d-flex col-md-12 flex-wrap mb-4">
                            {features.map((feature, index) => (
                                <div className="col-md-4 mb-2" key={feature.key}>
                                    <label className="form-check form-check-custom form-check-solid form-check-inline d-flex align-items-center cursor-pointer">
                                        <input
                                            type="checkbox"
                                            name={feature.key}
                                            value={feature.key}
                                            checked={features[index].selected}
                                            onChange={handleChanged}
                                            className="me-2 form-check-input cursor-pointer"
                                        />
                                        <span>{getFormattedMessage(feature.name)}</span>
                                    </label>
                                </div>
                            ))}
                        </div>

                        <ModelFooter
                            onEditRecord={singlePlan}
                            onSubmit={onSubmit}
                            editDisabled={false}
                            link="/admin/plans"
                            addDisabled={!planValue.name}
                        />
                    </div>
                </Form>
            </div>
        </div>
    );
};

const mapStateToProps = (state) => {
    const { currencies } = state;
    return { currencies };
};

export default connect(mapStateToProps, { fetchCurrencies })(PlanForm);
