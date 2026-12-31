import { paymentMethodActionType } from "../../constants";

export default (state = [], action) => {
    const safeState = Array.isArray(state) ? state : [];
    switch (action.type) {
        case paymentMethodActionType.FETCH_PAYMENT_METHOD:
            return Array.isArray(action.payload) ? action.payload : [];
        case paymentMethodActionType.ADD_PAYMENT_METHOD:
            return action.payload ? [...safeState, action.payload] : safeState;
        case paymentMethodActionType.EDIT_PAYMENT_METHOD:
            return safeState.map(item => item?.id === +action.payload?.id ? action.payload : item);
        case paymentMethodActionType.DELETE_PAYMENT_METHOD:
            return safeState.filter(item => item?.id !== action.payload);
        default:
            return state;
    }
};