import { THERMAL_80MM_PRINT_CSS } from "../thermalReceiptStyles";

export const PRINT_FORMATS = {
    THERMAL_58: "58mm",
    THERMAL_80: "80mm",
    A4: "a4",
};

export const DEFAULT_PRINT_SETTINGS = {
    defaultFormat: PRINT_FORMATS.A4,
    defaultThermalWidth: PRINT_FORMATS.THERMAL_80,
    showLogo: true,
    showCustomer: true,
    showTaxBreakdown: true,
    showNotes: true,
    footerMessage: "Thank you for your business!",
};

export const formatMoney = (value, currencySymbol = "৳") => {
    const num = Number(value);
    const safe = Number.isFinite(num) ? num : 0;
    const formatted = safe.toLocaleString("en-US", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
    return `${currencySymbol || ""}${formatted}`;
};

export const THERMAL_58MM_PRINT_CSS = `
    @page {
        size: 58mm auto;
        margin: 1.5mm 2mm;
    }
    @media print {
        html, body {
            width: 58mm !important;
            background: #ffffff !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        * {
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
    }
    .sm-thermal-doc.thermal-58mm {
        width: 48mm;
        max-width: 48mm;
        margin: 0 auto !important;
        padding: 0 !important;
        color: #000000 !important;
        font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", monospace, sans-serif;
        font-size: 9.5px !important;
        line-height: 1.3 !important;
        word-break: break-word;
    }
    .sm-thermal-doc.thermal-58mm .sm-thermal-logo {
        max-width: 34mm;
        max-height: 16mm;
        filter: grayscale(100%) contrast(125%);
    }
    .sm-thermal-doc.thermal-58mm .sm-thermal-title {
        font-size: 12px !important;
        font-weight: 700 !important;
    }
`;

export const A4_PRINT_CSS = `
    @page {
        size: A4 portrait;
        margin: 14mm 12mm;
    }
    @media print {
        html, body {
            background: #ffffff !important;
            margin: 0 !important;
            padding: 0 !important;
        }
        * {
            -webkit-print-color-adjust: exact !important;
            color-adjust: exact !important;
        }
        .sm-a4-doc thead {
            display: table-header-group;
        }
        .sm-a4-doc tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
    }
    .sm-a4-doc {
        width: 100%;
        max-width: 210mm;
        margin: 0 auto;
        background: #ffffff;
        color: #17212b;
        font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        font-size: 12.5px;
        line-height: 1.45;
    }
`;

export const getPrintCssForFormat = (format) => {
    if (format === PRINT_FORMATS.THERMAL_58) {
        return THERMAL_58MM_PRINT_CSS;
    }
    if (format === PRINT_FORMATS.THERMAL_80) {
        return `${THERMAL_80MM_PRINT_CSS}
        .sm-thermal-doc.thermal-80mm {
            width: 72mm;
            max-width: 72mm;
            margin: 0 auto;
            color: #000000;
            font-family: "Noto Sans Bengali", "Hind Siliguri", "SolaimanLipi", monospace, sans-serif;
            font-size: 11px;
            line-height: 1.35;
            word-break: break-word;
        }`;
    }
    return A4_PRINT_CSS;
};

export const openIsolatedPrintWindow = (title, htmlMarkup, format = PRINT_FORMATS.A4) => {
    const win = window.open("", "_blank", "width=920,height=720");
    if (!win) {
        return false;
    }
    const css = getPrintCssForFormat(format);
    win.document.open();
    win.document.write(`<!doctype html>
<html>
<head>
<meta charset="utf-8" />
<title>${String(title || "StockMate Document").replace(/</g, "&lt;")}</title>
<style>
${css}
table { width: 100%; border-collapse: collapse; }
@media print {
    .no-print, nav, aside, header, footer { display: none !important; }
}
</style>
</head>
<body>
${htmlMarkup}
</body>
</html>`);
    win.document.close();

    const triggerPrint = () => {
        try {
            win.onafterprint = () => {
                try {
                    win.close();
                } catch (_) {}
            };
            win.focus();
            win.print();
        } catch (_) {}
    };

    const waitForImages = () => {
        const imgs = Array.from(win.document?.images || []);
        const pending = imgs.filter((img) => !img.complete);
        if (pending.length === 0) {
            return Promise.resolve();
        }
        return Promise.all(
            pending.map(
                (img) =>
                    new Promise((resolve) => {
                        img.addEventListener("load", resolve, { once: true });
                        img.addEventListener("error", resolve, { once: true });
                    })
            )
        );
    };

    const fontsReady = win.document?.fonts?.ready || Promise.resolve();
    Promise.all([fontsReady, waitForImages()]).then(
        () => setTimeout(triggerPrint, 60),
        () => setTimeout(triggerPrint, 60)
    );
    return true;
};
