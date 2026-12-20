import {constants, productActionType} from '../../constants';

export default (state = 0, action) => {
    switch (action.type) {
        case constants.SET_TOTAL_PRODUCT:
            return action.payload;
        case productActionType.RESET_PRODUCT:
            return 0;
        default:
            return state;
    }
}
