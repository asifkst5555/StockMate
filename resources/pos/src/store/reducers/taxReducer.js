import { taxActionType } from "../../constants";

export default (state = [], action) => {
    const safeState = Array.isArray(state) ? state : [];
    switch (action.type) {
        case taxActionType.FETCH_TAX:
            return Array.isArray(action.payload) ? action.payload : [];
        case taxActionType.ADD_TAX:
            return action.payload ? [...safeState, action.payload] : safeState;
        case taxActionType.EDIT_TAXES:
            return safeState.map(item => item?.id === +action.payload?.id ? action.payload : item);
        case taxActionType.DELETE_TAXES:
            return safeState.filter(item => item?.id !== action.payload);
        default:
            return state;
    }
};