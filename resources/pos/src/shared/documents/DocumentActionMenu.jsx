import React, { useContext, useMemo, useRef, useState } from "react";
import { ReactReduxContext } from "react-redux";
import { Button, Dropdown, Spinner } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faChevronDown,
    faEye,
    faFileAlt,
    faFilePdf,
    faPrint,
    faReceipt,
} from "@fortawesome/free-solid-svg-icons";
import DocumentPrintPreview from "./DocumentPrintPreview";
import ThermalPrintLayout from "./ThermalPrintLayout";
import A4PrintLayout from "./A4PrintLayout";
import { PRINT_FORMATS, openIsolatedPrintWindow } from "./PrintSettings";
import { downloadUniversalPdf } from "./UniversalPdfDownload";

/**
 * Reusable StockMate Orange action toolbar providing two clearly separated actions:
 * 1. Direct Print (native window.print() via isolated layout, zero PDF endpoint calls)
 * 2. Save as PDF (server-side PDF download)
 * Plus format selection (58mm / 80mm / A4) and Print Preview.
 */
const DocumentActionMenu = ({
    documentType = "document",
    documentId = null,
    documentData = {},
    allowThermal = true,
    currencySymbol = "৳",
    onLegacyPdfDownload = null,
    size = "sm",
    className = "",
    endpoint = "documents/pdf",
    storeId = null,
    includeDenominations = false,
}) => {
    const reduxCtx = useContext(ReactReduxContext);
    const frontSettingVal = reduxCtx?.store?.getState()?.frontSetting?.value || {};
    const enrichedDocumentData = useMemo(() => {
        const incomingStore = documentData?.store || {};
        const safeIncomingName =
            incomingStore.name && incomingStore.name !== "StockMate" ? incomingStore.name : "";
        return {
            ...documentData,
            store: {
                name: safeIncomingName || frontSettingVal.company_name || frontSettingVal.store_name || "Store",
                address: incomingStore.address || frontSettingVal.store_address || frontSettingVal.address || "",
                phone: incomingStore.phone || frontSettingVal.store_phone || frontSettingVal.phone || "",
                email: incomingStore.email || frontSettingVal.store_email || frontSettingVal.email || "",
                website: incomingStore.website || frontSettingVal.website || "",
                tax_number: incomingStore.tax_number || frontSettingVal.tax_number || frontSettingVal.vat_number || "",
                logo: incomingStore.logo || frontSettingVal.store_logo || "",
                header_text: incomingStore.header_text || frontSettingVal.invoice_header_text || "",
                footer_text: incomingStore.footer_text || frontSettingVal.invoice_footer_text || "",
                show_logo: incomingStore.show_logo ?? frontSettingVal.show_logo ?? true,
                show_address: incomingStore.show_address ?? frontSettingVal.show_address ?? true,
                show_contact: incomingStore.show_contact ?? frontSettingVal.show_contact ?? true,
                default_print_format: incomingStore.default_print_format || frontSettingVal.default_print_format || PRINT_FORMATS.A4,
            },
        };
    }, [documentData, frontSettingVal]);

    const initialFormat = [PRINT_FORMATS.THERMAL_58, PRINT_FORMATS.THERMAL_80, PRINT_FORMATS.A4].includes(
        enrichedDocumentData?.store?.default_print_format
    )
        ? enrichedDocumentData.store.default_print_format
        : PRINT_FORMATS.A4;

    const [selectedFormat, setSelectedFormat] = useState(initialFormat);
    const [previewOpen, setPreviewOpen] = useState(false);
    const [previewFormat, setPreviewFormat] = useState(PRINT_FORMATS.A4);
    const [isDownloading, setIsDownloading] = useState(false);
    const [printFormatTarget, setPrintFormatTarget] = useState(PRINT_FORMATS.A4);
    const hiddenPrintRef = useRef(null);

    const openPreview = (format) => {
        setPreviewFormat(format);
        setPreviewOpen(true);
    };

    const handleDirectPrint = (format = selectedFormat) => {
        setSelectedFormat(format);
        setPrintFormatTarget(format);
        setTimeout(() => {
            const html = hiddenPrintRef.current?.innerHTML || "";
            openIsolatedPrintWindow(enrichedDocumentData?.title || "StockMate Document", html, format);
        }, 0);
    };

    const handleSaveAsPdf = async (format = selectedFormat) => {
        setIsDownloading(true);
        try {
            await downloadUniversalPdf({
                onLegacyPdfDownload: format === PRINT_FORMATS.A4 ? onLegacyPdfDownload : null,
                documentType,
                documentId,
                format,
                documentData: enrichedDocumentData,
                fileName: `${documentType}-${enrichedDocumentData?.reference || documentId || "report"}-${format}.pdf`,
                endpoint,
                storeId,
                includeDenominations,
            });
        } finally {
            setIsDownloading(false);
        }
    };

    return (
        <>
            <div
                className={`d-inline-flex flex-wrap align-items-center gap-2 ${className}`}
                data-testid="document-action-menu"
            >
                <Button
                    variant="primary"
                    size={size}
                    className="d-inline-flex align-items-center gap-1"
                    onClick={() => handleDirectPrint(selectedFormat)}
                >
                    <FontAwesomeIcon icon={faPrint} />
                    <span>Direct Print</span>
                </Button>

                <Button
                    variant="outline-primary"
                    size={size}
                    className="d-inline-flex align-items-center gap-1"
                    disabled={isDownloading}
                    onClick={() => handleSaveAsPdf(selectedFormat)}
                >
                    {isDownloading ? (
                        <Spinner animation="border" size="sm" />
                    ) : (
                        <FontAwesomeIcon icon={faFilePdf} />
                    )}
                    <span>Save as PDF</span>
                </Button>

                <Dropdown className="d-inline-block">
                    <Dropdown.Toggle
                        variant="outline-secondary"
                        size={size}
                        aria-label="Select print format or preview"
                        className="d-inline-flex align-items-center gap-1"
                    >
                        <span>{selectedFormat.toUpperCase()}</span>
                        <FontAwesomeIcon icon={faChevronDown} style={{ fontSize: "0.7rem" }} />
                    </Dropdown.Toggle>

                    <Dropdown.Menu align="end" style={{ minWidth: "210px" }}>
                        <Dropdown.Item onClick={() => handleDirectPrint(PRINT_FORMATS.A4)}>
                            <FontAwesomeIcon icon={faFileAlt} className="me-2 text-primary" />
                            Direct Print (A4)
                        </Dropdown.Item>
                        {allowThermal && (
                            <>
                                <Dropdown.Item onClick={() => handleDirectPrint(PRINT_FORMATS.THERMAL_80)}>
                                    <FontAwesomeIcon icon={faReceipt} className="me-2" />
                                    Direct Print (80mm)
                                </Dropdown.Item>
                                <Dropdown.Item onClick={() => handleDirectPrint(PRINT_FORMATS.THERMAL_58)}>
                                    <FontAwesomeIcon icon={faReceipt} className="me-2" />
                                    Direct Print (58mm)
                                </Dropdown.Item>
                            </>
                        )}
                        <Dropdown.Divider />
                        <Dropdown.Item onClick={() => openPreview(selectedFormat)}>
                            <FontAwesomeIcon icon={faEye} className="me-2 text-muted" />
                            Print Preview
                        </Dropdown.Item>
                    </Dropdown.Menu>
                </Dropdown>
            </div>

            {/* Dedicated offscreen print surface rendered for Direct Print */}
            <div
                ref={hiddenPrintRef}
                aria-hidden="true"
                style={{ position: "fixed", left: "-99999px", top: 0, width: "210mm", visibility: "hidden" }}
                data-testid="direct-print-surface"
            >
                {printFormatTarget === PRINT_FORMATS.A4 ? (
                    <A4PrintLayout documentData={enrichedDocumentData} currencySymbol={currencySymbol} />
                ) : (
                    <ThermalPrintLayout
                        documentData={enrichedDocumentData}
                        widthFormat={printFormatTarget}
                        currencySymbol={currencySymbol}
                    />
                )}
            </div>

            <DocumentPrintPreview
                show={previewOpen}
                onHide={() => setPreviewOpen(false)}
                documentType={documentType}
                documentId={documentId}
                documentData={enrichedDocumentData}
                initialFormat={previewFormat}
                allowThermal={allowThermal}
                currencySymbol={currencySymbol}
                onLegacyPdfDownload={onLegacyPdfDownload}
                endpoint={endpoint}
                storeId={storeId}
                includeDenominations={includeDenominations}
            />
        </>
    );
};

export default DocumentActionMenu;
