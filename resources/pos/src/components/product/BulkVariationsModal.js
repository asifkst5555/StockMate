import React, { useEffect, useState } from "react";
import { Alert, Button, Form, Modal, Spinner } from "react-bootstrap-v5";
import { useDispatch } from "react-redux";
import apiConfig from "../../config/apiConfig";
import { addToast } from "../../store/action/toastAction";
import { canViewProductCost } from "./productPriceHelpers";
import { PACK_SIZE_UNITS } from "./productWarehouseStockHelpers";
import { useProductTranslator } from "./productI18n";

const buildRow = (name = "", baseCode = "", index = 1) => {
    const sku = baseCode ? `${baseCode}-V${index}` : "";
    return {
        variation_name: name,
        code: sku,
        product_code: sku,
        product_cost: "",
        product_price: "",
        showroom_price: "",
        wholesale_price: "",
        pack_size: "",
        pack_size_unit: "g",
        is_active: true,
        image: null,
    };
};

const BulkVariationsModal = ({ show, handleClose, mainProduct, config, onSaved }) => {
    const dispatch = useDispatch();
    const t = useProductTranslator();
    const showCost = canViewProductCost(config);

    const existingCount = Array.isArray(mainProduct?.attributes?.products)
        ? mainProduct.attributes.products.length
        : 0;
    const baseCode =
        mainProduct?.attributes?.products?.[0]?.code ||
        mainProduct?.attributes?.code ||
        "";

    const [bulkNamesText, setBulkNamesText] = useState("");
    const [rows, setRows] = useState([]);
    const [saving, setSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const [fieldErrors, setFieldErrors] = useState({});

    useEffect(() => {
        if (!show) return;
        setBulkNamesText("");
        setErrorMsg("");
        setFieldErrors({});
        setRows([buildRow("", baseCode, existingCount + 1)]);
    }, [show, mainProduct?.id]);

    const handleGenerate = () => {
        const names = bulkNamesText
            .split(/\r?\n/)
            .map((s) => s.trim())
            .filter(Boolean);
        if (names.length === 0) return;
        setRows(names.map((name, i) => buildRow(name, baseCode, existingCount + i + 1)));
    };

    const updateRow = (idx, key, val) => {
        setRows((prev) => prev.map((r, i) => (i === idx ? { ...r, [key]: val } : r)));
    };

    const addRow = () => {
        setRows((prev) => [...prev, buildRow("", baseCode, existingCount + prev.length + 1)]);
    };

    const removeRow = (idx) => {
        if (rows.length <= 1) return;
        setRows((prev) => prev.filter((_, i) => i !== idx));
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setErrorMsg("");
        setFieldErrors({});

        for (let i = 0; i < rows.length; i++) {
            const r = rows[i];
            if (!r.variation_name.trim()) {
                setErrorMsg(`Row #${i + 1}: Variation name is required.`);
                return;
            }
            if (!r.code.trim()) {
                setErrorMsg(`Row #${i + 1}: SKU is required.`);
                return;
            }
            if (r.product_price === "" || Number(r.product_price) < 0 || Number.isNaN(Number(r.product_price))) {
                setErrorMsg(`Row #${i + 1}: Valid non-negative MRP is required.`);
                return;
            }
        }

        const fd = new FormData();
        rows.forEach((r, idx) => {
            fd.append(`variations[${idx}][variation_name]`, r.variation_name.trim());
            fd.append(`variations[${idx}][code]`, r.code.trim());
            fd.append(`variations[${idx}][product_code]`, (r.product_code || r.code).trim());
            fd.append(`variations[${idx}][product_price]`, String(Number(r.product_price)));
            if (showCost && r.product_cost !== "" && r.product_cost !== null) {
                fd.append(`variations[${idx}][product_cost]`, String(Number(r.product_cost)));
            }
            if (r.showroom_price !== "" && r.showroom_price !== null) {
                fd.append(`variations[${idx}][showroom_price]`, String(Number(r.showroom_price)));
            }
            if (r.wholesale_price !== "" && r.wholesale_price !== null) {
                fd.append(`variations[${idx}][wholesale_price]`, String(Number(r.wholesale_price)));
            }
            if (r.pack_size !== "" && r.pack_size !== null) {
                fd.append(`variations[${idx}][pack_size]`, String(Number(r.pack_size)));
                fd.append(`variations[${idx}][pack_size_unit]`, r.pack_size_unit || "g");
            }
            fd.append(`variations[${idx}][is_active]`, r.is_active ? "1" : "0");
            if (r.image) {
                fd.append(`variations[${idx}][image]`, r.image);
            }
        });

        setSaving(true);
        try {
            await apiConfig.post(`main-products/${mainProduct.id}/variations/bulk`, fd);
            dispatch(addToast({ text: `${rows.length} variation(s) added successfully.` }));
            onSaved?.();
            handleClose();
        } catch (err) {
            const errors = err?.response?.data?.errors || {};
            setFieldErrors(errors);
            const firstErr = Object.values(errors)?.[0]?.[0];
            setErrorMsg(firstErr || err?.response?.data?.message || "Bulk creation failed.");
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={show} onHide={handleClose} size="xl" centered backdrop="static">
            <Form onSubmit={handleSubmit}>
                <Modal.Header closeButton>
                    <Modal.Title>{t("product.bulk.title", "Bulk Add Variations")}</Modal.Title>
                </Modal.Header>
                <Modal.Body>
                    {errorMsg && <Alert variant="danger">{errorMsg}</Alert>}

                    <div className="p-3 mb-3 rounded border bg-light">
                        <Form.Label className="fw-semibold">
                            {t("product.bulk.textarea.label", "Paste or Type Variation Names (one per line)")}
                        </Form.Label>
                        <div className="d-flex gap-2 align-items-start">
                            <Form.Control
                                as="textarea"
                                rows={3}
                                value={bulkNamesText}
                                onChange={(e) => setBulkNamesText(e.target.value)}
                                placeholder={t("product.variations.bulk.placeholder", "১০০ গ্রাম\n২৫০ গ্রাম\n৫০০ গ্রাম\n১ কেজি")}
                            />
                            <Button
                                type="button"
                                variant="outline-primary"
                                onClick={handleGenerate}
                                className="text-nowrap"
                            >
                                {t("product.bulk.generate.btn", "Generate Drafts")}
                            </Button>
                        </div>
                    </div>

                    <div className="d-flex justify-content-between align-items-center mb-2">
                        <h6 className="mb-0 fw-bold">{t("product.bulk.drafts.title", "Draft Variations")} ({rows.length})</h6>
                        <Button type="button" variant="outline-success" size="sm" onClick={addRow}>
                            {t("product.bulk.add-row.btn", "+ Add Row")}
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
                                    <th>Showroom</th>
                                    <th>Wholesale</th>
                                    <th>Image</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r, idx) => (
                                    <tr key={idx}>
                                        <td>
                                            <Form.Control
                                                size="sm"
                                                value={r.variation_name}
                                                onChange={(e) => updateRow(idx, "variation_name", e.target.value)}
                                                isInvalid={Boolean(fieldErrors[`variations.${idx}.variation_name`])}
                                            />
                                        </td>
                                        <td>
                                            <Form.Control
                                                size="sm"
                                                value={r.code}
                                                onChange={(e) => updateRow(idx, "code", e.target.value)}
                                                isInvalid={Boolean(fieldErrors[`variations.${idx}.code`])}
                                            />
                                        </td>
                                        <td>
                                            <Form.Control
                                                size="sm"
                                                value={r.product_code}
                                                onChange={(e) => updateRow(idx, "product_code", e.target.value)}
                                                isInvalid={Boolean(fieldErrors[`variations.${idx}.product_code`])}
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
                                                    value={r.pack_size ?? ""}
                                                    onChange={(e) => updateRow(idx, "pack_size", e.target.value)}
                                                />
                                                <Form.Select
                                                    size="sm"
                                                    style={{ width: "78px" }}
                                                    value={r.pack_size_unit || "g"}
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
                                                    value={r.product_cost}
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
                                                value={r.product_price}
                                                onChange={(e) => updateRow(idx, "product_price", e.target.value)}
                                            />
                                        </td>
                                        <td>
                                            <Form.Control
                                                size="sm"
                                                type="number"
                                                min="0"
                                                step="any"
                                                value={r.showroom_price}
                                                onChange={(e) => updateRow(idx, "showroom_price", e.target.value)}
                                            />
                                        </td>
                                        <td>
                                            <Form.Control
                                                size="sm"
                                                type="number"
                                                min="0"
                                                step="any"
                                                value={r.wholesale_price}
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
                                                type="button"
                                                variant="outline-danger"
                                                size="sm"
                                                disabled={rows.length <= 1}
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
                </Modal.Body>
                <Modal.Footer>
                    <Button variant="secondary" onClick={handleClose} disabled={saving}>
                        {t("globally.cancel-btn", "Cancel")}
                    </Button>
                    <Button
                        type="submit"
                        variant="warning"
                        className="text-white fw-semibold"
                        disabled={saving}
                    >
                        {saving ? <Spinner animation="border" size="sm" /> : `${t("product.bulk.save.btn", "Save Variations")} (${rows.length})`}
                    </Button>
                </Modal.Footer>
            </Form>
        </Modal>
    );
};

export default BulkVariationsModal;
