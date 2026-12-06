import { Tokens } from "../constants";

export const THERMAL_80MM_PRINT_CSS = `
    @page {
        size: 80mm auto;
        margin: 2mm 3mm;
    }
    @media print {
        html, body {
            width: 80mm !important;
            background: #ffffff !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        * {
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
    }
    .print-data.thermal-80mm {
        width: 72mm;
        max-width: 72mm;
        margin: 0 auto !important;
        padding: 0 !important;
        color: #000000 !important;
        font-size: 11px !important;
        line-height: 1.35 !important;
        word-break: break-word;
    }
    .print-data.thermal-80mm .thermal-logo {
        max-width: 48mm;
        max-height: 24mm;
        width: auto;
        height: auto;
        filter: grayscale(100%) contrast(125%);
    }
    .print-data.thermal-80mm .thermal-store-title {
        font-size: 15px !important;
        font-weight: 700 !important;
        line-height: 1.25 !important;
        margin: 4px 0 6px !important;
        color: #000000 !important;
    }
    .print-data.thermal-80mm .product-border {
        border-bottom: 1px dashed #000000 !important;
        padding-bottom: 4px;
        margin-bottom: 4px;
    }
    .print-data.thermal-80mm table th,
    .print-data.thermal-80mm table td {
        font-size: 11px !important;
        padding: 4px 4px !important;
        color: #000000 !important;
    }
    .print-data.thermal-80mm h3 {
        font-size: 12px !important;
        font-weight: 600 !important;
        margin: 6px 0 !important;
        color: #000000 !important;
    }
`;

export const getCashierDisplayName = (paymentPrint) => {
    const explicitName =
        (typeof paymentPrint?.user_name === "string" && paymentPrint.user_name.trim()) ||
        (typeof paymentPrint?.cashier_name === "string" && paymentPrint.cashier_name.trim());
    if (explicitName) {
        return explicitName;
    }

    const first = (localStorage.getItem(Tokens.FIRST_NAME) || "").trim();
    const last = (localStorage.getItem(Tokens.LAST_NAME) || "").trim();
    return [first, last].filter(Boolean).join(" ");
};

export const computeReceiptDueAmount = (grandTotal, paidAmount) => {
    const total = parseFloat(grandTotal) || 0;
    const paid = parseFloat(paidAmount) || 0;
    return Math.max(0, total - paid);
};

export const getReceiptItemVariationName = (item) => {
    if (!item || typeof item !== "object") {
        return "";
    }
    const candidates = [
        item.variation_name,
        item.variation_type_name,
        item.variationProduct?.variationType?.name,
        item.variation_product?.variation_type_name,
        item.variation_product?.variation_type?.name,
        item.product?.variation_product?.variation_type_name,
        item.product?.variation_product?.variation_type?.name,
        item.product?.variationProduct?.variationType?.name,
    ];
    for (const candidate of candidates) {
        if (typeof candidate === "string" && candidate.trim() !== "") {
            return candidate.trim();
        }
    }
    return "";
};
