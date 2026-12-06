import { constants } from "../../constants";

const initialState = {
    activeImport: null,
    importStatus: null,
    importHistory: [],
    importErrors: [],
    totalHistory: 0,
    historyPage: 1,
    isPolling: false,
    isUploading: false,
};

export default (state = initialState, action) => {
    switch (action.type) {
        case constants.SET_ACTIVE_PRODUCT_IMPORT:
            return {
                ...state,
                activeImport: action.payload,
            };
        case constants.SET_PRODUCT_IMPORT_STATUS:
            return {
                ...state,
                importStatus: action.payload,
                activeImport:
                    action.payload &&
                    (action.payload.status === "pending" || action.payload.status === "processing")
                        ? action.payload
                        : null,
            };
        case constants.SET_PRODUCT_IMPORT_HISTORY:
            return {
                ...state,
                importHistory: action.payload?.data || [],
                totalHistory: action.payload?.total || 0,
                historyPage: action.payload?.current_page || 1,
            };
        case constants.SET_PRODUCT_IMPORT_ERRORS:
            return {
                ...state,
                importErrors: action.payload?.data || [],
            };
        case constants.SET_PRODUCT_IMPORT_POLLING:
            return {
                ...state,
                isPolling: action.payload,
            };
        default:
            return state;
    }
};
