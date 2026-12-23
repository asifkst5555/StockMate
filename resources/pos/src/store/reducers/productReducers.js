import { productActionType } from '../../constants';

export default (state = [], action) => {
    switch (action.type) {
        case productActionType.FETCH_PRODUCTS:
            return Array.isArray(action.payload) ? [...action.payload] : [];
        case productActionType.FETCH_PRODUCT:
            return action.payload ? [action.payload] : [];
        case productActionType.ADD_PRODUCT:
            if (!action.payload) return Array.isArray(state) ? state : [];
            return Array.isArray(state) ? [action.payload, ...state] : [action.payload];
        case productActionType.EDIT_PRODUCT:
            return Array.isArray(state)
                ? state.map(item => item.id === +action.payload.id ? action.payload : item)
                : [];
        case productActionType.DELETE_PRODUCT:
            return Array.isArray(state) ? state.filter(item => item.id !== action.payload) : [];
        case productActionType.FETCH_ALL_PRODUCTS:
            return Array.isArray(action.payload) ? action.payload : [];
        case productActionType.REMOVE_ALL_PRODUCTS:
            return Array.isArray(state) ? state.filter(item => item.id === action.payload) : [];
        case productActionType.FETCH_PRODUCTS_BY_WAREHOUSE:
            return Array.isArray(action.payload) ? action.payload : [];
        case productActionType.ADD_IMPORT_PRODUCT:
            return Array.isArray(action.payload) ? action.payload : Array.isArray(state) ? state : [];
        case productActionType.FETCH_ALL_MAIN_PRODUCTS:
            return Array.isArray(action.payload) ? action.payload : [];
        case productActionType.FETCH_MAIN_PRODUCT:
            return action.payload ? [action.payload] : [];
        case productActionType.DELETE_MAIN_PRODUCT:
            return Array.isArray(state) ? state.filter(item => item.id !== action.payload) : [];
        case productActionType.ADD_MAIN_PRODUCT:
            if (!action.payload) return Array.isArray(state) ? state : [];
            return Array.isArray(state) ? [action.payload, ...state] : [action.payload];
        case productActionType.EDIT_MAIN_PRODUCT:
            return Array.isArray(state)
                ? state.map(item => item.id === +action.payload.id ? action.payload : item)
                : [];
        default:
            return state;
    }
};
