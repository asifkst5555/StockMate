import {saleReturnActionType} from '../../constants';

export default (state = [], action) => {
    switch (action.type) {
        case saleReturnActionType.FETCH_SALES_RETURN:
            return Array.isArray(action.payload)
                ? action.payload
                : (action.payload?.data && Array.isArray(action.payload.data)
                    ? action.payload.data
                    : (action.payload ? [action.payload] : []));
        case saleReturnActionType.FETCH_SALE_RETURN:
            return action.payload;
        case saleReturnActionType.ADD_SALE_RETURN:
            return action.payload;
        case saleReturnActionType.DELETE_SALE_RETURN:
            if (Array.isArray(state)) {
                return state.filter(item => item.id !== action.payload);
            }
            return (state && state.id === action.payload) ? [] : state;
        default:
            return state;
    }
};
