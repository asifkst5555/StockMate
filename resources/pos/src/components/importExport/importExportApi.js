import apiBaseURL from "../../config/apiConfig";

export const resolveActiveStoreId = (stores) => {
    if (!Array.isArray(stores) || stores.length === 0) {
        return null;
    }
    const active = stores.find((s) => s?.attributes?.active) || stores[0];
    return active?.id ? Number(active.id) : null;
};

export const extractApiError = (error, fallback = "An unexpected error occurred.") => {
    return (
        error?.response?.data?.message ||
        error?.response?.data?.error ||
        error?.message ||
        fallback
    );
};

export const downloadAuthorizedBlob = async (url, filename) => {
    const response = await apiBaseURL.get(url, { responseType: "blob" });
    const blobUrl = window.URL.createObjectURL(new Blob([response.data]));
    const link = document.createElement("a");
    link.href = blobUrl;
    link.setAttribute("download", filename);
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(blobUrl);
};
