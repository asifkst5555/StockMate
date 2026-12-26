import {saleActionType} from '../../constants';

export default (state = [], action) => {
    const safeState = Array.isArray(state) ? state : [];
    switch (action.type) {
        case saleActionType.FETCH_SALE_PAYMENT:
            return Array.isArray(action.payload) ? action.payload : [];
        case saleActionType.EDIT_SALE_PAYMENT:
            return safeState.map(item => item?.id === action.payload?.id ? action.payload : item);
        case saleActionType.DELETE_SALE_PAYMENT:
            return safeState.filter(item => item?.id !== action.payload);
        default:
            return state;
    }
};
