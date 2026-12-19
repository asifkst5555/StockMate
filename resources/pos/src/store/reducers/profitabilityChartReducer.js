import { weekSalePurchasesActionType } from "../../constants";

const initialState = {
    data: null,
    isLoading: false,
    error: null,
};

export default (state = initialState, action) => {
    switch (action.type) {
        case weekSalePurchasesActionType.PROFITABILITY_CHART_LOADING:
            return {
                ...state,
                isLoading: Boolean(action.payload),
                error: action.payload ? null : state.error,
            };
        case weekSalePurchasesActionType.PROFITABILITY_CHART:
            return {
                data: action.payload,
                isLoading: false,
                error: null,
            };
        case weekSalePurchasesActionType.PROFITABILITY_CHART_ERROR:
            return {
                ...state,
                isLoading: false,
                error: action.payload || "Unable to load profitability analysis chart.",
            };
        default:
            return state;
    }
};
