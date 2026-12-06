import React, { useRef } from "react";
import { Button, Modal, Spinner } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faFileCsv, faFileExcel, faFilePdf, faPrint } from "@fortawesome/free-solid-svg-icons";
import A4PrintLayout from "../documents/A4PrintLayout";
import { PRINT_FORMATS, openIsolatedPrintWindow } from "../documents/PrintSettings";

const ReportPreview = ({
    show,
    onHide,
    previewData,
    loading = false,
    currencySymbol = "৳",
    onExport,
    exportingFormat = "",
}) => {
    const contentRef = useRef(null);

    const handleDirectPrint = () => {
        const html = contentRef.current?.innerHTML || "";
        openIsolatedPrintWindow(previewData?.title || "Report Preview", html, PRINT_FORMATS.A4);
    };

    return (
        <Modal
            show={show}
            onHide={onHide}
            size="xl"
            centered
            dialogClassName="sm-sadmin-modal"
            data-testid="report-preview-modal"
        >
            <Modal.Header closeButton>
                <Modal.Title className="fs-5 d-flex align-items-center gap-2">
                    <span>{previewData?.title || "Report Preview"}</span>
                    {typeof previewData?.total_rows === "number" && (
                        <span className="badge bg-light text-dark border">
                            {previewData.total_rows} matching records
                        </span>
                    )}
                </Modal.Title>
            </Modal.Header>
            <Modal.Body style={{ backgroundColor: "#F8FAFC" }}>
                <div className="d-flex flex-wrap justify-content-end gap-2 mb-3 pb-2 border-bottom">
                    <Button size="sm" variant="primary" onClick={handleDirectPrint}>
                        <FontAwesomeIcon icon={faPrint} className="me-1" />
                        Direct Print
                    </Button>
                    <Button
                        size="sm"
                        variant="outline-primary"
                        disabled={Boolean(exportingFormat)}
                        onClick={() => onExport("pdf")}
                    >
                        <FontAwesomeIcon icon={faFilePdf} className="me-1" />
                        Download PDF
                    </Button>
                    <Button
                        size="sm"
                        variant="outline-success"
                        disabled={Boolean(exportingFormat)}
                        onClick={() => onExport("xlsx")}
                    >
                        <FontAwesomeIcon icon={faFileExcel} className="me-1" />
                        Download Excel
                    </Button>
                    <Button
                        size="sm"
                        variant="outline-secondary"
                        disabled={Boolean(exportingFormat)}
                        onClick={() => onExport("csv")}
                    >
                        <FontAwesomeIcon icon={faFileCsv} className="me-1" />
                        Download CSV
                    </Button>
                </div>

                {loading ? (
                    <div className="text-center py-5">
                        <Spinner animation="border" variant="primary" />
                    </div>
                ) : (
                    <div ref={contentRef} style={{ overflowX: "auto" }}>
                        <A4PrintLayout
                            currencySymbol={currencySymbol}
                            documentData={{
                                title: previewData?.title || "REPORT",
                                date: new Date().toISOString().slice(0, 10),
                                store: previewData?.store || {},
                                filters: previewData?.filters || [],
                                columns: previewData?.columns || [],
                                rows: previewData?.rows || [],
                                summary: previewData?.totals
                                    ? { grandTotal: Object.values(previewData.totals)[0] }
                                    : {},
                            }}
                        />
                    </div>
                )}
            </Modal.Body>
        </Modal>
    );
};

export default ReportPreview;
