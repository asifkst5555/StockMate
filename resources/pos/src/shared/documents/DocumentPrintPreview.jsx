import React, { useEffect, useRef, useState } from "react";
import { Button, ButtonGroup, Modal, Spinner } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faFilePdf, faPrint, faReceipt, faFileAlt } from "@fortawesome/free-solid-svg-icons";
import ThermalPrintLayout from "./ThermalPrintLayout";
import A4PrintLayout from "./A4PrintLayout";
import { PRINT_FORMATS, openIsolatedPrintWindow } from "./PrintSettings";
import { downloadUniversalPdf } from "./UniversalPdfDownload";

/**
 * Modal preview for 58mm, 80mm thermal receipts and A4 documents/reports.
 */
const DocumentPrintPreview = ({
    show,
    onHide,
    documentType = "document",
    documentId = null,
    documentData = {},
    initialFormat = PRINT_FORMATS.A4,
    allowThermal = true,
    currencySymbol = "৳",
    onLegacyPdfDownload = null,
    endpoint = "documents/pdf",
    storeId = null,
    includeDenominations = false,
}) => {
    const [format, setFormat] = useState(initialFormat);
    const [isDownloading, setIsDownloading] = useState(false);
    const [errorMsg, setErrorMsg] = useState("");
    const contentRef = useRef(null);

    useEffect(() => {
        if (show) {
            setFormat(initialFormat);
            setErrorMsg("");
        }
    }, [show, initialFormat]);

    const handlePrint = () => {
        const html = contentRef.current?.innerHTML || "";
        const opened = openIsolatedPrintWindow(documentData?.title || "StockMate Document", html, format);
        if (!opened) {
            setErrorMsg("Popup blocked by browser. Please allow popups to print.");
        }
    };

    const handleDownloadPdf = async () => {
        setIsDownloading(true);
        setErrorMsg("");
        try {
            await downloadUniversalPdf({
                onLegacyPdfDownload: format === PRINT_FORMATS.A4 ? onLegacyPdfDownload : null,
                documentType,
                documentId,
                format,
                documentData,
                fileName: `${documentType}-${documentData?.reference || documentId || "report"}-${format}.pdf`,
                endpoint,
                storeId,
                includeDenominations,
            });
        } catch (err) {
            setErrorMsg(err?.response?.data?.message || err?.message || "Failed to generate PDF.");
        } finally {
            setIsDownloading(false);
        }
    };

    return (
        <Modal
            show={show}
            onHide={onHide}
            size={format === PRINT_FORMATS.A4 ? "xl" : "md"}
            centered
            dialogClassName="sm-sadmin-modal"
            data-testid="document-print-preview-modal"
        >
            <Modal.Header closeButton>
                <Modal.Title className="d-flex align-items-center gap-2 fs-5">
                    <span>{documentData?.title || "Print Preview"}</span>
                    {documentData?.reference && (
                        <span className="badge bg-light text-dark border">{documentData.reference}</span>
                    )}
                </Modal.Title>
            </Modal.Header>

            <Modal.Body style={{ backgroundColor: "#F8FAFC" }}>
                <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 pb-2 border-bottom">
                    <ButtonGroup size="sm" aria-label="Paper format selector">
                        {allowThermal && (
                            <>
                                <Button
                                    variant={format === PRINT_FORMATS.THERMAL_58 ? "primary" : "outline-secondary"}
                                    onClick={() => setFormat(PRINT_FORMATS.THERMAL_58)}
                                >
                                    <FontAwesomeIcon icon={faReceipt} className="me-1" />
                                    58mm
                                </Button>
                                <Button
                                    variant={format === PRINT_FORMATS.THERMAL_80 ? "primary" : "outline-secondary"}
                                    onClick={() => setFormat(PRINT_FORMATS.THERMAL_80)}
                                >
                                    <FontAwesomeIcon icon={faReceipt} className="me-1" />
                                    80mm
                                </Button>
                            </>
                        )}
                        <Button
                            variant={format === PRINT_FORMATS.A4 ? "primary" : "outline-secondary"}
                            onClick={() => setFormat(PRINT_FORMATS.A4)}
                        >
                            <FontAwesomeIcon icon={faFileAlt} className="me-1" />
                            A4
                        </Button>
                    </ButtonGroup>

                    <div className="d-flex align-items-center gap-2">
                        <Button
                            size="sm"
                            variant="outline-primary"
                            onClick={handleDownloadPdf}
                            disabled={isDownloading}
                        >
                            {isDownloading ? (
                                <Spinner animation="border" size="sm" className="me-1" />
                            ) : (
                                <FontAwesomeIcon icon={faFilePdf} className="me-1" />
                            )}
                            Save as PDF
                        </Button>
                        <Button size="sm" variant="primary" onClick={handlePrint}>
                            <FontAwesomeIcon icon={faPrint} className="me-1" />
                            Direct Print
                        </Button>
                    </div>
                </div>

                {errorMsg && (
                    <div className="alert alert-danger py-2 px-3 small mb-3" role="alert">
                        {errorMsg}
                    </div>
                )}

                <div
                    ref={contentRef}
                    style={{
                        overflowX: "auto",
                        display: "flex",
                        justifyContent: "center",
                    }}
                >
                    {format === PRINT_FORMATS.A4 ? (
                        <A4PrintLayout documentData={documentData} currencySymbol={currencySymbol} />
                    ) : (
                        <ThermalPrintLayout
                            documentData={documentData}
                            widthFormat={format}
                            currencySymbol={currencySymbol}
                        />
                    )}
                </div>
            </Modal.Body>
        </Modal>
    );
};

export default DocumentPrintPreview;
