import React, { useEffect, useState } from "react";
import { Alert, Badge, Button, Form, Modal, Spinner } from "react-bootstrap-v5";
import { useDispatch } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { toastType } from "../../constants";
import { addToast } from "../../store/action/toastAction";
import { canViewProductCost } from "./productPriceHelpers";
import { PACK_SIZE_UNITS, formatPackSizeLabel } from "./productWarehouseStockHelpers";
import { useProductTranslator } from "./productI18n";

const buildDraftRow = (name = "", baseCode = "", index = 1, basePrices = {}) => {
    const suggestedSku = baseCode ? `${baseCode}-V${index}` : "";
    return {
        variation_name: name,
        code: suggestedSku,
        product_code: suggestedSku,
        product_cost: basePrices.product_cost ?? "",
        product_price: basePrices.product_price ?? "",
        showroom_price: basePrices.showroom_price ?? "",
        wholesale_price: basePrices.wholesale_price ?? "",
        pack_size: "",
        pack_size_unit: "g",
        is_active: true,
        image: null,
    };
};

const ConversionPreviewModal = ({
    show,
    handleClose,
    mainProduct,
    config,
    currencySymbol = "",
    onConverted,
}) => {
    const dispatch = useDispatch();
    const t = useProductTranslator();
    const showCost = canViewProductCost(config);

    const [step, setStep] = useState(1); // 1: Configure, 2: Preview & Confirm
    const [loadingPreview, setLoadingPreview] = useState(false);
    const [previewData, setPreviewData] = useState(null);
    const [existingVariationName, setExistingVariationName] = useState("");
    const [bulkNamesText, setBulkNamesText] = useState("");
    const [newRows, setNewRows] = useState([]);
    const [submitting, setSubmitting] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const [fieldErrors, setFieldErrors] = useState({});

    const firstChild = mainProduct?.attributes?.products?.[0] || {};
    const baseCode = firstChild?.code || mainProduct?.attributes?.code || "";

    useEffect(() => {
        if (!show || !mainProduct?.id) return;
        setStep(1);
        setErrorMsg("");
        setFieldErrors({});
        setExistingVariationName("");
        setBulkNamesText("");
        setNewRows([
            buildDraftRow("", baseCode, 2, {
                product_cost: firstChild?.product_cost ?? "",
                product_price: firstChild?.product_price ?? "",
                showroom_price: firstChild?.showroom_price ?? "",
                wholesale_price: firstChild?.wholesale_price ?? "",
            }),
        ]);

        let active = true;
        setLoadingPreview(true);
        apiConfig
            .get(`main-products/${mainProduct.id}/conversion-preview`)
            .then((res) => {
                if (active) {
                    setPreviewData(res?.data?.data || null);
                }
            })
            .catch(() => {
                if (active) setPreviewData(null);
            })
            .finally(() => {
                if (active) setLoadingPreview(false);
            });

        return () => {
            active = false;
        };
    }, [show, mainProduct?.id]);

    const handleGenerateBulkRows = () => {
        const lines = bulkNamesText
            .split(/\r?\n/)
            .map((l) => l.trim())
            .filter(Boolean);
        if (lines.length === 0) return;

        const basePrices = {
            product_cost: firstChild?.product_cost ?? "",
            product_price: firstChild?.product_price ?? "",
            showroom_price: firstChild?.showroom_price ?? "",
            wholesale_price: firstChild?.wholesale_price ?? "",
        };

        setNewRows(
            lines.map((name, idx) => buildDraftRow(name, baseCode, idx + 2, basePrices))
        );
    };

    const updateRow = (idx, key, value) => {
        setNewRows((prev) =>
            prev.map((row, i) => (i === idx ? { ...row, [key]: value } : row))
        );
    };

    const addEmptyRow = () => {
        setNewRows((prev) => [
            ...prev,
            buildDraftRow("", baseCode, prev.length + 2, {
                product_cost: firstChild?.product_cost ?? "",
                product_price: firstChild?.product_price ?? "",
                showroom_price: firstChild?.showroom_price ?? "",
                wholesale_price: firstChild?.wholesale_price ?? "",
            }),
        ]);
    };

    const removeRow = (idx) => {
        setNewRows((prev) => prev.filter((_, i) => i !== idx));
    };

    const validateStep1 = () => {
        setErrorMsg("");
        setFieldErrors({});
        if (!existingVariationName.trim()) {
            setErrorMsg("Please enter a variation name for the existing product (e.g. ১০০ গ্রাম or Regular).");
            return false;
        }
        for (let i = 0; i < newRows.length; i++) {
            const r = newRows[i];
            if (!r.variation_name.trim()) {
                setErrorMsg(`Row #${i + 1}: Variation name is required.`);
                return false;
            }
            if (!r.code.trim()) {
                setErrorMsg(`Row #${i + 1}: SKU is required.`);
                return false;
            }
            if (
                r.product_price === "" ||
                Number(r.product_price) < 0 ||
                Number.isNaN(Number(r.product_price))
            ) {
                setErrorMsg(`Row #${i + 1}: Valid non-negative MRP is required.`);
                return false;
            }
        }
        return true;
    };

    const handleGoToPreview = () => {
        if (validateStep1()) {
            setStep(2);
        }
    };

    const handleConfirmConvert = async () => {
        setErrorMsg("");
        setFieldErrors({});
        setSubmitting(true);

        const fd = new FormData();
        fd.append("existing_variation_name", existingVariationName.trim());
        newRows.forEach((row, idx) => {
            fd.append(`new_variations[${idx}][variation_name]`, row.variation_name.trim());
            fd.append(`new_variations[${idx}][code]`, row.code.trim());
            fd.append(
                `new_variations[${idx}][product_code]`,
                (row.product_code || row.code).trim()
            );
            fd.append(`new_variations[${idx}][product_price]`, String(Number(row.product_price)));
            if (showCost && row.product_cost !== "" && row.product_cost !== null) {
                fd.append(`new_variations[${idx}][product_cost]`, String(Number(row.product_cost)));
            }
            if (row.showroom_price !== "" && row.showroom_price !== null) {
                fd.append(`new_variations[${idx}][showroom_price]`, String(Number(row.showroom_price)));
            }
            if (row.wholesale_price !== "" && row.wholesale_price !== null) {
                fd.append(`new_variations[${idx}][wholesale_price]`, String(Number(row.wholesale_price)));
            }
            if (row.pack_size !== "" && row.pack_size !== null) {
                fd.append(`new_variations[${idx}][pack_size]`, String(Number(row.pack_size)));
                fd.append(`new_variations[${idx}][pack_size_unit]`, row.pack_size_unit || "g");
            }
            fd.append(`new_variations[${idx}][is_active]`, row.is_active ? "1" : "0");
            if (row.image) {
                fd.append(`new_variations[${idx}][image]`, row.image);
            }
        });

        try {
            await apiConfig.post(`main-products/${mainProduct.id}/convert-to-variable`, fd);
            dispatch(
                addToast({
                    text: "Product converted to Variable Product with all existing stock and history preserved.",
                })
            );
            onConverted?.();
            handleClose();
        } catch (err) {
            const errors = err?.response?.data?.errors || {};
            setFieldErrors(errors);
            const firstErr = Object.values(errors)?.[0]?.[0];
            setErrorMsg(firstErr || err?.response?.data?.message || "Conversion failed.");
            setStep(1);
        } finally {
            setSubmitting(false);
        }
    };

    const orig = previewData?.original_product || firstChild;
    const history = previewData?.history_counts || {};
    const fmt = (v) =>
        v !== null && v !== undefined && v !== ""
            ? `${currencySymbol} ${Number(v).toFixed(2)}`.trim()
            : "—";

    return (
        <Modal show={show} onHide={handleClose} size="xl" centered backdrop="static">
            <Modal.Header closeButton>
                <Modal.Title>
                    {step === 1
                        ? t("product.conversion.title", "Convert Single Product → Variable Product")
                        : t("product.conversion.preview.title", "Confirm Conversion Preview")}
                </Modal.Title>
            </Modal.Header>

            <Modal.Body>
                {errorMsg && <Alert variant="danger">{errorMsg}</Alert>}

                {step === 1 ? (
                    <>
                        <div className="p-3 mb-3 rounded border bg-light">
                            <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div>
                                    <span className="text-muted small d-block">Existing Single Product</span>
                                    <strong className="fs-6">{mainProduct?.attributes?.name}</strong>{" "}
                                    <Badge bg="secondary">ID #{orig?.id || "—"}</Badge>{" "}
                                    <Badge bg="info" text="dark">SKU: {orig?.code || "—"}</Badge>
                                </div>
                                <div className="text-end">
                                    <span className="text-muted small d-block">Current Stock (Preserved)</span>
                                    <strong>{orig?.total_stock ?? 0}</strong>
                                </div>
                            </div>
                            <Form.Group>
                                <Form.Label className="fw-semibold">
                                    Variation Name for Existing Product *
                                </Form.Label>
                                <Form.Control
                                    type="text"
                                    value={existingVariationName}
                                    onChange={(e) => setExistingVariationName(e.target.value)}
                                    placeholder="e.g. ১০০ গ্রাম, Regular, 100 Gram"
                                    data-testid="existing-variation-name-input"
                                />
                                <Form.Text className="text-muted">
                                    Original product ID, SKU ({orig?.code}), prices, warehouse stock, and sales history will stay attached to this first variation.
                                </Form.Text>
                            </Form.Group>
                        </div>

                        <div className="p-3 mb-3 rounded border">
                            <Form.Label className="fw-semibold">
                                Quick Bulk Entry (Optional — one variation name per line)
                            </Form.Label>
                            <div className="d-flex gap-2 align-items-start">
                                <Form.Control
                                    as="textarea"
                                    rows={2}
                                    value={bulkNamesText}
                                    onChange={(e) => setBulkNamesText(e.target.value)}
                                    placeholder={"২৫০ গ্রাম\n৫০০ গ্রাম\n১ কেজি"}
                                />
                                <Button
                                    variant="outline-primary"
                                    onClick={handleGenerateBulkRows}
                                    className="text-nowrap"
                                >
                                    Generate Rows
                                </Button>
                            </div>
                        </div>

                        <div className="d-flex justify-content-between align-items-center mb-2">
                            <h6 className="mb-0 fw-bold">New Variations to Add ({newRows.length})</h6>
                            <Button variant="outline-success" size="sm" onClick={addEmptyRow}>
                                + Add Row
                            </Button>
                        </div>

                        <div className="table-responsive">
                            <table className="table table-bordered align-middle mb-0">
                                <thead className="table-light">
                                    <tr>
                                        <th>{t("product.variations.field.name", "Variation Name")} *</th>
                                        <th>SKU *</th>
                                        <th>{t("product.variations.field.barcode", "Barcode")}</th>
                                        <th>{t("product.pack-size.label", "Pack Size")}</th>
                                        {showCost && <th>{t("product.variations.col.cost", "Cost")}</th>}
                                        <th>{t("product.variations.col.mrp", "MRP")} *</th>
                                        <th>{t("product.variations.col.showroom", "Showroom")}</th>
                                        <th>{t("product.variations.col.wholesale", "Wholesale")}</th>
                                        <th>Image</th>
                                        <th className="text-center">Remove</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {newRows.map((row, idx) => (
                                        <tr key={idx}>
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    value={row.variation_name}
                                                    onChange={(e) => updateRow(idx, "variation_name", e.target.value)}
                                                    placeholder="e.g. ২৫০ গ্রাম"
                                                    isInvalid={Boolean(fieldErrors[`new_variations.${idx}.variation_name`])}
                                                />
                                            </td>
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    value={row.code}
                                                    onChange={(e) => updateRow(idx, "code", e.target.value)}
                                                    placeholder="SKU"
                                                    isInvalid={Boolean(fieldErrors[`new_variations.${idx}.code`])}
                                                />
                                            </td>
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    value={row.product_code}
                                                    onChange={(e) => updateRow(idx, "product_code", e.target.value)}
                                                    placeholder="Barcode"
                                                />
                                            </td>
                                            <td>
                                                <div className="d-flex gap-1">
                                                    <Form.Control
                                                        size="sm"
                                                        type="number"
                                                        min="0"
                                                        step="any"
                                                        style={{ width: "72px" }}
                                                        placeholder="Size"
                                                        value={row.pack_size ?? ""}
                                                        onChange={(e) => updateRow(idx, "pack_size", e.target.value)}
                                                    />
                                                    <Form.Select
                                                        size="sm"
                                                        style={{ width: "78px" }}
                                                        value={row.pack_size_unit || "g"}
                                                        onChange={(e) => updateRow(idx, "pack_size_unit", e.target.value)}
                                                    >
                                                        {PACK_SIZE_UNITS.map((u) => (
                                                            <option key={u.value} value={u.value}>{u.en}</option>
                                                        ))}
                                                    </Form.Select>
                                                </div>
                                            </td>
                                            {showCost && (
                                                <td>
                                                    <Form.Control
                                                        size="sm"
                                                        type="number"
                                                        min="0"
                                                        step="any"
                                                        value={row.product_cost}
                                                        onChange={(e) => updateRow(idx, "product_cost", e.target.value)}
                                                    />
                                                </td>
                                            )}
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={row.product_price}
                                                    onChange={(e) => updateRow(idx, "product_price", e.target.value)}
                                                />
                                            </td>
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={row.showroom_price}
                                                    onChange={(e) => updateRow(idx, "showroom_price", e.target.value)}
                                                />
                                            </td>
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={row.wholesale_price}
                                                    onChange={(e) => updateRow(idx, "wholesale_price", e.target.value)}
                                                />
                                            </td>
                                            <td>
                                                <Form.Control
                                                    size="sm"
                                                    type="file"
                                                    accept="image/*"
                                                    onChange={(e) => updateRow(idx, "image", e.target.files?.[0] || null)}
                                                />
                                            </td>
                                            <td className="text-center">
                                                <Button
                                                    variant="outline-danger"
                                                    size="sm"
                                                    onClick={() => removeRow(idx)}
                                                >
                                                    ×
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                ) : (
                    <div data-testid="conversion-preview-summary">
                        {loadingPreview ? (
                            <div className="py-4 text-center">
                                <Spinner animation="border" size="sm" /> Loading conversion impact...
                            </div>
                        ) : (
                            <>
                                <Alert variant="info">
                                    <strong>Conversion Summary:</strong>{" "}
                                    <strong>{mainProduct?.attributes?.name}</strong> (Single Product → Variable Product).
                                    Existing Product <strong>ID #{orig?.id}</strong>, SKU <strong>{orig?.code}</strong>,
                                    warehouse stock (<strong>{orig?.total_stock ?? 0}</strong>), and all historical records
                                    will be preserved intact as variation <strong>{existingVariationName}</strong>.
                                    New variations will start with <strong>0</strong> stock.
                                </Alert>

                                <div className="row g-3 mb-3">
                                    <div className="col-md-6">
                                        <div className="p-3 border rounded h-100">
                                            <h6 className="fw-bold mb-2">{t("product.conversion.preserved.title", "Preserved Original Product")}</h6>
                                            <div className="small">
                                                <div><strong>Product ID:</strong> #{orig?.id}</div>
                                                <div><strong>{t("product.variations.field.name", "Variation Name")}:</strong> {existingVariationName}</div>
                                                <div><strong>SKU / Barcode:</strong> {orig?.code} / {orig?.product_code || orig?.code}</div>
                                                {formatPackSizeLabel(orig?.pack_size, orig?.pack_size_unit) && (
                                                    <div><strong>{t("product.pack-size.label", "Pack Size")}:</strong> {formatPackSizeLabel(orig?.pack_size, orig?.pack_size_unit)}</div>
                                                )}
                                                <div><strong>{t("product.variations.col.mrp", "MRP")}:</strong> {fmt(orig?.product_price)}</div>
                                                {showCost && <div><strong>{t("product.variations.col.cost", "Cost")}:</strong> {fmt(orig?.product_cost)}</div>}
                                                <div><strong>Total Warehouse Stock:</strong> {orig?.total_stock ?? 0}</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div className="col-md-6">
                                        <div className="p-3 border rounded h-100">
                                            <h6 className="fw-bold mb-2">{t("product.conversion.history.title", "Preserved Historical References")}</h6>
                                            <div className="small d-flex flex-wrap gap-2">
                                                <Badge bg="light" text="dark">{t("product.conversion.history.sales", "Sales")}: {history.sales ?? 0}</Badge>
                                                <Badge bg="light" text="dark">{t("product.conversion.history.purchases", "Purchases")}: {history.purchases ?? 0}</Badge>
                                                <Badge bg="light" text="dark">{t("product.conversion.history.sale-returns", "Sale Returns")}: {history.sale_returns ?? 0}</Badge>
                                                <Badge bg="light" text="dark">{t("product.conversion.history.purchase-returns", "Purchase Returns")}: {history.purchase_returns ?? 0}</Badge>
                                                <Badge bg="light" text="dark">{t("product.conversion.history.stock-movements", "Stock Movements")}: {history.stock_movements ?? 0}</Badge>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <h6 className="fw-bold">{t("product.conversion.resulting.title", "Resulting Variations")} ({1 + newRows.length})</h6>
                                <ul className="list-group">
                                    <li className="list-group-item d-flex justify-content-between">
                                        <span>
                                            <strong>{mainProduct?.attributes?.name} — {existingVariationName}</strong>{" "}
                                            <small className="text-muted">({orig?.code})</small>
                                        </span>
                                        <Badge bg="success">Original • Stock: {orig?.total_stock ?? 0}</Badge>
                                    </li>
                                    {newRows.map((r, i) => (
                                        <li key={i} className="list-group-item d-flex justify-content-between">
                                            <span>
                                                <strong>{mainProduct?.attributes?.name} — {r.variation_name}</strong>{" "}
                                                <small className="text-muted">({r.code})</small>
                                            </span>
                                            <Badge bg="primary">New • MRP: {fmt(r.product_price)} • Stock: 0</Badge>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}
                    </div>
                )}
            </Modal.Body>

            <Modal.Footer>
                <Button variant="secondary" onClick={handleClose} disabled={submitting}>
                    {t("globally.cancel-btn", "Cancel")}
                </Button>
                {step === 1 ? (
                    <Button
                        variant="warning"
                        className="text-white fw-semibold"
                        onClick={handleGoToPreview}
                        data-testid="review-conversion-btn"
                    >
                        {t("product.conversion.review.btn", "Review Conversion Preview")}
                    </Button>
                ) : (
                    <>
                        <Button variant="outline-secondary" onClick={() => setStep(1)} disabled={submitting}>
                            {t("product.conversion.back.btn", "Back")}
                        </Button>
                        <Button
                            variant="warning"
                            className="text-white fw-semibold"
                            onClick={handleConfirmConvert}
                            disabled={submitting}
                            data-testid="confirm-convert-btn"
                        >
                            {submitting ? <Spinner animation="border" size="sm" /> : t("product.conversion.confirm.btn", "Confirm & Convert")}
                        </Button>
                    </>
                )}
            </Modal.Footer>
        </Modal>
    );
};

export default ConversionPreviewModal;
