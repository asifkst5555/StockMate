import {holdListActionType} from '../../../constants';

export default (state = {}, action) => {
    switch (action.type) {
        case holdListActionType.FETCH_HOLDS :
            return action.payload;
        case holdListActionType.ADD_HOLD:
            return action.payload;
        case holdListActionType.DELETE_HOLD:
            return Array.isArray(state)
                ? state.filter(item => item.id !== action.payload)
                : state;

        case holdListActionType.EDIT_SALE:
            return Array.isArray(state)
                ? state.map(item => item.id === +action.payload.id ? action.payload : item)
                : state;
        case holdListActionType.DELETE_SALE:
            return Array.isArray(state)
                ? state.filter(item => item.id !== action.payload)
                : state;
        default:
            return state;
    }
};
