import {purchaseReturnActionType} from '../../constants';

export default (state = [], action) => {
    switch (action.type) {
        case purchaseReturnActionType.FETCH_PURCHASES_RETURN:
            return Array.isArray(action.payload)
                ? action.payload
                : (action.payload?.data && Array.isArray(action.payload.data)
                    ? action.payload.data
                    : (action.payload ? [action.payload] : []));
        case purchaseReturnActionType.FETCH_PURCHASE_RETURN:
            return action.payload;
        case purchaseReturnActionType.ADD_PURCHASE_RETURN:
            return action.payload;
        case purchaseReturnActionType.DELETE_PURCHASE_RETURN:
            if (Array.isArray(state)) {
                return state.filter(item => item.id !== action.payload);
            }
            return (state && state.id === action.payload) ? [] : state;
        default:
            return state;
    }
};
