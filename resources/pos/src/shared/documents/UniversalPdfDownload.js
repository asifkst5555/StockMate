import apiConfig from "../../config/apiConfig";
import { PRINT_FORMATS } from "./PrintSettings";

/**
 * Triggers a secure PDF download either via an existing module handler
 * or via the centralized POST /api/documents/pdf endpoint.
 */
export const downloadUniversalPdf = async ({
    onLegacyPdfDownload,
    documentType,
    documentId = null,
    format = PRINT_FORMATS.A4,
    documentData = null,
    fileName = "document.pdf",
    endpoint = "documents/pdf",
    storeId = null,
    includeDenominations = false,
}) => {
    if (typeof onLegacyPdfDownload === "function") {
        return onLegacyPdfDownload();
    }

    const shouldIncludeDenominations =
        Boolean(includeDenominations) ||
        Boolean(documentData?.include_denominations);

    const requestEndpoint = shouldIncludeDenominations
        ? `${endpoint}${endpoint.includes("?") ? "&" : "?"}include_denominations=1`
        : endpoint;

    const payload = {
        document_type: documentType,
        document_id: documentId,
        store_id: storeId,
        format,
        document_data: documentData,
    };

    if (shouldIncludeDenominations) {
        payload.include_denominations = 1;
    }

    const response = await apiConfig.post(requestEndpoint, payload);

    const pdfUrl = response?.data?.data?.pdf_url;
    if (!pdfUrl) {
        throw new Error("PDF URL was not returned by the server.");
    }

    const link = document.createElement("a");
    link.href = pdfUrl;
    link.setAttribute("download", fileName);
    link.setAttribute("target", "_blank");
    link.setAttribute("rel", "noopener noreferrer");
    document.body.appendChild(link);
    link.click();
    link.remove();

    return pdfUrl;
};
