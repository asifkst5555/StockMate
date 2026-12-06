import React, { useEffect, useMemo, useState } from "react";
import { Alert, Button, Form, Modal, Spinner } from "react-bootstrap-v5";
import { useDispatch, useSelector } from "react-redux";
import Select from "react-select";
import { orangeSelectStyles, orangeSelectTheme } from "../../shared/select/orangeSelectTheme";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import useFormFieldConfig from "../../hooks/useFormFieldConfig";
import { addToast } from "../../store/action/toastAction";
import { canViewProductCost } from "./productPriceHelpers";
import { formatProductVariationLabel } from "./productWarehouseStockHelpers";

const toInputString = (val) => {
    if (val === null || val === undefined || val === "") {
        return "";
    }
    return String(val);
};

const QuickPriceEditModal = ({ show, handleClose, productRow, onSuccess }) => {
    const dispatch = useDispatch();
    const allConfigData = useSelector((state) => state.allConfigData);
    const { isVisible } = useFormFieldConfig("product");
    const checkFieldVisible = (field) =>
        typeof isVisible === "function" ? isVisible(field) : true;

    const canEditCost = canViewProductCost(allConfigData?.permissions);
    const showCostField = canEditCost && checkFieldVisible("product_cost");
    const showShowroomField = checkFieldVisible("showroom_price");
    const showWholesaleField = checkFieldVisible("wholesale_price");

    const skus = useMemo(() => {
        const list = productRow?.sub_products;
        return Array.isArray(list) ? list : [];
    }, [productRow]);

    const [selectedSkuId, setSelectedSkuId] = useState("");
    const [productCost, setProductCost] = useState("");
    const [productPrice, setProductPrice] = useState("");
    const [showroomPrice, setShowroomPrice] = useState("");
    const [wholesalePrice, setWholesalePrice] = useState("");
    const [saving, setSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");

    const selectedSku = useMemo(
        () => skus.find((s) => String(s.id) === String(selectedSkuId)) || skus[0] || null,
        [skus, selectedSkuId]
    );

    useEffect(() => {
        if (!show || skus.length === 0) return;
        setSelectedSkuId(String(skus[0].id));
        setErrorMsg("");
    }, [show, skus]);

    useEffect(() => {
        if (!selectedSku) return;
        setProductCost(toInputString(selectedSku.product_cost));
        setProductPrice(toInputString(selectedSku.product_price));
        setShowroomPrice(toInputString(selectedSku.showroom_price));
        setWholesalePrice(toInputString(selectedSku.wholesale_price));
        setErrorMsg("");
    }, [selectedSku]);

    const validateNonNegative = (label, raw, required = false) => {
        const trimmed = String(raw ?? "").trim();
        if (trimmed === "") {
            return required ? `${label} is required.` : null;
        }
        const num = Number(trimmed);
        if (Number.isNaN(num) || num < 0) {
            return `${label} must be a valid non-negative number.`;
        }
        return null;
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setErrorMsg("");

        if (!selectedSku?.id) {
            setErrorMsg("No product SKU selected.");
            return;
        }

        const mrpErr = validateNonNegative("MRP (Product Price)", productPrice, true);
        if (mrpErr) {
            setErrorMsg(mrpErr);
            return;
        }

        if (showCostField) {
            const costErr = validateNonNegative("Costing", productCost, true);
            if (costErr) {
                setErrorMsg(costErr);
                return;
            }
        }

        if (showShowroomField) {
            const srErr = validateNonNegative("Showroom Price", showroomPrice, false);
            if (srErr) {
                setErrorMsg(srErr);
                return;
            }
        }

        if (showWholesaleField) {
            const wsErr = validateNonNegative("Wholesale Price", wholesalePrice, false);
            if (wsErr) {
                setErrorMsg(wsErr);
                return;
            }
        }

        const payload = {
            product_price: Number(productPrice),
        };
        if (showCostField) {
            payload.product_cost = Number(productCost);
        }
        if (showShowroomField) {
            payload.showroom_price =
                String(showroomPrice).trim() === "" ? null : Number(showroomPrice);
        }
        if (showWholesaleField) {
            payload.wholesale_price =
                String(wholesalePrice).trim() === "" ? null : Number(wholesalePrice);
        }

        setSaving(true);
        try {
            await apiConfig.patch(`products/${selectedSku.id}/quick-prices`, payload);
            dispatch(
                addToast({
                    text: "Product prices updated successfully.",
                })
            );
            if (onSuccess) {
                onSuccess();
            }
            handleClose();
        } catch (err) {
            const msg =
                err?.response?.data?.message || "Failed to update product prices.";
            setErrorMsg(msg);
            dispatch(
                addToast({
                    text: msg,
                    type: toastType.ERROR,
                })
            );
        } finally {
            setSaving(false);
        }
    };

    const skuOptions = useMemo(
        () =>
            skus.map((sku) => {
                const primaryLabel = formatProductVariationLabel(productRow?.name, sku);
                const variationName = String(
                    sku?.variation_product?.variation_type_name ||
                        sku?.variation_type_name ||
                        sku?.variation_type?.name ||
                        ""
                ).trim();
                const code = String(sku?.code || `SKU #${sku.id}`).trim();
                const barcode = String(sku?.product_code || "").trim();
                return {
                    value: String(sku.id),
                    label: primaryLabel,
                    primaryLabel,
                    variationName,
                    code,
                    barcode,
                };
            }),
        [skus, productRow?.name]
    );

    const selectedOption = useMemo(
        () => skuOptions.find((opt) => opt.value === String(selectedSkuId)) || skuOptions[0] || null,
        [skuOptions, selectedSkuId]
    );

    const selectedPrimaryLabel = formatProductVariationLabel(productRow?.name, selectedSku);

    return (
        <Modal show={show} onHide={handleClose} centered>
            <Modal.Header closeButton>
                <Modal.Title>Quick Edit Prices</Modal.Title>
            </Modal.Header>
            <Form onSubmit={handleSubmit}>
                <Modal.Body>
                    {errorMsg && (
                        <Alert variant="danger" className="py-2">
                            {errorMsg}
                        </Alert>
                    )}

                    <div
                        className="mb-3 p-3 rounded"
                        style={{
                            backgroundColor: "#fff7ed",
                            borderLeft: "4px solid #f97316",
                        }}
                    >
                        <div className="fw-bold text-gray-900">{selectedPrimaryLabel}</div>
                        <div className="text-muted small">
                            SKU: {selectedSku?.code || productRow?.code || "-"}
                        </div>
                    </div>

                    {skus.length > 1 && (
                        <Form.Group className="mb-3">
                            <Form.Label htmlFor="quick-price-sku">
                                Select Product / Variation
                            </Form.Label>
                            <Select
                                inputId="quick-price-sku"
                                options={skuOptions}
                                value={selectedOption}
                                onChange={(opt) => opt && setSelectedSkuId(opt.value)}
                                theme={orangeSelectTheme}
                                styles={orangeSelectStyles}
                                isSearchable={true}
                                placeholder="Search by product name, variation, SKU, or barcode..."
                                filterOption={(option, rawInput) => {
                                    const q = String(rawInput || "").trim().toLowerCase();
                                    if (!q) return true;
                                    const d = option.data;
                                    return (
                                        d.primaryLabel.toLowerCase().includes(q) ||
                                        d.variationName.toLowerCase().includes(q) ||
                                        d.code.toLowerCase().includes(q) ||
                                        d.barcode.toLowerCase().includes(q)
                                    );
                                }}
                                formatOptionLabel={(opt) => (
                                    <div className="d-flex flex-column py-1">
                                        <span className="fw-semibold" style={{ fontSize: "0.92rem" }}>
                                            {opt.primaryLabel}
                                        </span>
                                        <span className="text-muted" style={{ fontSize: "0.76rem" }}>
                                            SKU: {opt.code}
                                            {opt.barcode && opt.barcode !== opt.code
                                                ? ` • Barcode: ${opt.barcode}`
                                                : ""}
                                        </span>
                                    </div>
                                )}
                                styles={{
                                    control: (base, state) => ({
                                        ...base,
                                        borderColor: state.isFocused ? "#f97316" : base.borderColor,
                                        boxShadow: state.isFocused
                                            ? "0 0 0 1px #f97316"
                                            : base.boxShadow,
                                        "&:hover": { borderColor: "#f97316" },
                                    }),
                                    option: (base, state) => ({
                                        ...base,
                                        backgroundColor: state.isSelected
                                            ? "#fff7ed"
                                            : state.isFocused
                                            ? "#ffedd5"
                                            : "white",
                                        color: "#1e293b",
                                        borderLeft: state.isSelected
                                            ? "3px solid #f97316"
                                            : "3px solid transparent",
                                    }),
                                }}
                            />
                        </Form.Group>
                    )}

                    <div className="row g-3">
                        {showCostField && (
                            <div className="col-md-6">
                                <Form.Group>
                                    <Form.Label htmlFor="quick-product-cost">
                                        Costing <span className="text-danger">*</span>
                                    </Form.Label>
                                    <Form.Control
                                        id="quick-product-cost"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        value={productCost}
                                        onChange={(e) => setProductCost(e.target.value)}
                                        required
                                    />
                                </Form.Group>
                            </div>
                        )}

                        <div className={showCostField ? "col-md-6" : "col-12"}>
                            <Form.Group>
                                <Form.Label htmlFor="quick-product-price">
                                    MRP <span className="text-danger">*</span>
                                </Form.Label>
                                <Form.Control
                                    id="quick-product-price"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={productPrice}
                                    onChange={(e) => setProductPrice(e.target.value)}
                                    required
                                />
                            </Form.Group>
                        </div>

                        {showShowroomField && (
                            <div className="col-md-6">
                                <Form.Group>
                                    <Form.Label htmlFor="quick-showroom-price">
                                        Showroom Price
                                    </Form.Label>
                                    <Form.Control
                                        id="quick-showroom-price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        placeholder="Optional"
                                        value={showroomPrice}
                                        onChange={(e) => setShowroomPrice(e.target.value)}
                                    />
                                </Form.Group>
                            </div>
                        )}

                        {showWholesaleField && (
                            <div className="col-md-6">
                                <Form.Group>
                                    <Form.Label htmlFor="quick-wholesale-price">
                                        Wholesale Price
                                    </Form.Label>
                                    <Form.Control
                                        id="quick-wholesale-price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        placeholder="Optional"
                                        value={wholesalePrice}
                                        onChange={(e) => setWholesalePrice(e.target.value)}
                                    />
                                </Form.Group>
                            </div>
                        )}
                    </div>
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={handleClose} disabled={saving}>
                        Cancel
                    </Button>
                    <Button type="submit" variant="primary" disabled={saving}>
                        {saving ? (
                            <>
                                <Spinner animation="border" size="sm" className="me-2" />
                                Saving...
                            </>
                        ) : (
                            "Save Prices"
                        )}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default QuickPriceEditModal;
