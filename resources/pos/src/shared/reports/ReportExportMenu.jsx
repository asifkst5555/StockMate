import React from "react";
import { Button, Spinner } from "react-bootstrap-v5";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faEye,
    faFileCsv,
    faFileExcel,
    faFilePdf,
    faPrint,
    faSliders,
} from "@fortawesome/free-solid-svg-icons";

const ReportExportMenu = ({
    isExpanded = false,
    onToggleCustomize,
    onPreview,
    onDirectPrint,
    onExport,
    exportingFormat = "",
}) => {
    return (
        <div
            className="d-inline-flex flex-wrap align-items-center gap-2"
            data-testid="report-export-menu"
        >
            <Button
                size="sm"
                variant={isExpanded ? "primary" : "outline-primary"}
                onClick={onToggleCustomize}
                className="d-inline-flex align-items-center gap-1"
            >
                <FontAwesomeIcon icon={faSliders} />
                <span>Customize Report</span>
            </Button>

            <Button
                size="sm"
                variant="outline-secondary"
                onClick={onPreview}
                className="d-inline-flex align-items-center gap-1"
            >
                <FontAwesomeIcon icon={faEye} />
                <span>Preview Report</span>
            </Button>

            <Button
                size="sm"
                variant="primary"
                onClick={onDirectPrint}
                className="d-inline-flex align-items-center gap-1"
            >
                <FontAwesomeIcon icon={faPrint} />
                <span>Direct Print</span>
            </Button>

            <Button
                size="sm"
                variant="outline-primary"
                disabled={Boolean(exportingFormat)}
                onClick={() => onExport("pdf")}
                className="d-inline-flex align-items-center gap-1"
            >
                {exportingFormat === "pdf" ? (
                    <Spinner animation="border" size="sm" />
                ) : (
                    <FontAwesomeIcon icon={faFilePdf} />
                )}
                <span>Download PDF</span>
            </Button>

            <Button
                size="sm"
                variant="outline-success"
                disabled={Boolean(exportingFormat)}
                onClick={() => onExport("xlsx")}
                className="d-inline-flex align-items-center gap-1"
            >
                {exportingFormat === "xlsx" ? (
                    <Spinner animation="border" size="sm" />
                ) : (
                    <FontAwesomeIcon icon={faFileExcel} />
                )}
                <span>Download Excel</span>
            </Button>

            <Button
                size="sm"
                variant="outline-secondary"
                disabled={Boolean(exportingFormat)}
                onClick={() => onExport("csv")}
                className="d-inline-flex align-items-center gap-1"
            >
                {exportingFormat === "csv" ? (
                    <Spinner animation="border" size="sm" />
                ) : (
                    <FontAwesomeIcon icon={faFileCsv} />
                )}
                <span>Download CSV</span>
            </Button>
        </div>
    );
};

export default ReportExportMenu;
