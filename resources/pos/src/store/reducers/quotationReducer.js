import {quotationActionType} from '../../constants';

export default (state = [], action) => {
    switch (action.type) {
        case quotationActionType.FETCH_QUOTATIONS:
            return Array.isArray(action.payload)
                ? action.payload
                : (action.payload?.data && Array.isArray(action.payload.data)
                    ? action.payload.data
                    : (action.payload ? [action.payload] : []));
        case quotationActionType.FETCH_QUOTATION:
            return action.payload;
        case quotationActionType.ADD_QUOTATION:
            return action.payload;
        case quotationActionType.EDIT_QUOTATION:
            if (Array.isArray(state)) {
                return state.map(item => item.id === +action.payload.id ? action.payload : item);
            }
            return action.payload;
        case quotationActionType.DELETE_QUOTATION:
            if (Array.isArray(state)) {
                return state.filter(item => item.id !== action.payload);
            }
            return (state && state.id === action.payload) ? [] : state;
        default:
            return state;
    }
};
