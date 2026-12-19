import {saleActionType} from '../../constants';

export default (state = [], action) => {
    switch (action.type) {
        case saleActionType.FETCH_SALES: {
            const nextItems = Array.isArray(action.payload) ? action.payload : [];
            if (action.meta?.append) {
                const prevItems = Array.isArray(state) ? state : [];
                return [...prevItems, ...nextItems];
            }
            return nextItems;
        }
        case saleActionType.FETCH_SALE:
            return action.payload;
        case saleActionType.ADD_SALE:
            return action.payload;
        case saleActionType.DELETE_SALE:
            return Array.isArray(state)
                ? state.filter(item => item.id !== action.payload)
                : state;
        default:
            return state;
    }
};
