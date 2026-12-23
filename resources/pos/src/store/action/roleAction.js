import { apiBaseURL, rolesActionType, toastType } from "../../constants";
import apiConfig from "../../config/apiConfig";
import {
    setTotalRecord,
    addInToTotalRecord,
    removeFromTotalRecord,
} from "./totalRecordAction";
import { addToast } from "./toastAction";
import requestParam from "../../shared/requestParam";
import { setLoading } from "./loadingAction";
import { getFormattedMessage } from "../../shared/sharedMethod";
import { callFetchDataApi } from "./updateBrand";
import isEmpty from "lodash/isEmpty";

export const fetchRoles =
    (filter = {}, isLoading = true) =>
    async (dispatch) => {
        if (isLoading) {
            dispatch(setLoading(true));
        }
        const admin = true;
        let url = apiBaseURL.ROLES;
        if (
            !isEmpty(filter) &&
            (filter.page ||
                filter.pageSize ||
                filter.search ||
                filter.order_By ||
                filter.created_at)
        ) {
            url += requestParam(filter, admin, null, null, url);
        }
        apiConfig
            .get(url)
            .then((response) => {
                dispatch({
                    type: rolesActionType.FETCH_ROLES,
                    payload: response.data.data,
                });
                dispatch(
                    setTotalRecord(
                        response.data.meta.total !== undefined &&
                            response.data.meta.total >= 0
                            ? response.data.meta.total
                            : response.data.data.total
                    )
                );
                if (isLoading) {
                    dispatch(setLoading(false));
                }
            })
            .catch(({ response }) => {
                dispatch(
                    addToast({
                        text: response?.data?.message,
                        type: toastType.ERROR,
                    })
                );
            });
    };

export const fetchRole =
    (rolesId, singleRole, isLoading = true) =>
    async (dispatch) => {
        if (isLoading) {
            dispatch(setLoading(true));
        }
        apiConfig
            .get(apiBaseURL.ROLES + "/" + rolesId, singleRole)
            .then((response) => {
                dispatch({
                    type: rolesActionType.FETCH_ROLE,
                    payload: response.data.data,
                });
                if (isLoading) {
                    dispatch(setLoading(false));
                }
            })
            .catch(({ response }) => {
                dispatch(
                    addToast({
                        text: response?.data?.message,
                        type: toastType.ERROR,
                    })
                );
            });
    };

export const addRole = (roles, navigate) => async (dispatch) => {
    await apiConfig
        .post(apiBaseURL.ROLES, roles)
        .then((response) => {
            dispatch({
                type: rolesActionType.ADD_ROLES,
                payload: response.data.data,
            });
            dispatch(
                addToast({
                    text: getFormattedMessage("role.success.create.message"),
                })
            );
            navigate("/user/roles");
            dispatch(addInToTotalRecord(1));
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const editRole = (rolesId, role, navigate) => async (dispatch) => {
    await apiConfig
        .patch(apiBaseURL.ROLES + "/" + rolesId, role)
        .then((response) => {
            dispatch({
                type: rolesActionType.EDIT_ROLES,
                payload: response.data.data,
            });
            dispatch(
                addToast({
                    text: getFormattedMessage("role.success.edit.message"),
                })
            );
            navigate("/user/roles");
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const deleteRole = (rolesId) => async (dispatch) => {
    apiConfig
        .delete(apiBaseURL.ROLES + "/" + rolesId)
        .then((response) => {
            dispatch(removeFromTotalRecord(1));
            dispatch({ type: rolesActionType.DELETE_ROLES, payload: rolesId });
            dispatch(callFetchDataApi(true));
            dispatch(
                addToast({
                    text: getFormattedMessage("role.success.delete.message"),
                })
            );
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const cloneRole = (roleId, payload = {}, navigate) => async (dispatch) => {
    try {
        const response = await apiConfig.post(
            `${apiBaseURL.ROLES}/${roleId}/clone`,
            payload
        );
        const cloned = response?.data?.data;
        dispatch({
            type: rolesActionType.ADD_ROLES,
            payload: cloned,
        });
        dispatch(
            addToast({
                text: "Role template cloned to custom role successfully.",
            })
        );
        dispatch(addInToTotalRecord(1));
        if (typeof navigate === "function" && cloned?.id) {
            navigate(`/user/roles/edit/${cloned.id}`);
        }
        return { ok: true, data: cloned };
    } catch (error) {
        const message =
            error?.response?.data?.message || "Unable to clone role.";
        dispatch(addToast({ text: message, type: toastType.ERROR }));
        return { ok: false, message };
    }
};

export const fetchAllRoles = () => async (dispatch) => {
    apiConfig
        .get(`roles?page[size]=0`)
        .then((response) => {
            dispatch({
                type: rolesActionType.FETCH_ALL_ROLES,
                payload: response.data.data,
            });
        })
        .catch(({ response }) => {
            dispatch(
                addToast({ text: response?.data?.message, type: toastType.ERROR })
            );
        });
};

export const fetchAssignableRoles = (storeIds = null) => async (dispatch) => {
    const query = Array.isArray(storeIds) && storeIds.length > 0
        ? `roles/assignable?stores=${encodeURIComponent(storeIds.join(','))}`
        : `roles/assignable`;

    try {
        const response = await apiConfig.get(query);
        const list = response?.data?.data || [];
        dispatch({
            type: rolesActionType.FETCH_ALL_ROLES,
            payload: list,
        });
        return {
            roles: list,
            meta: response?.data?.meta || {},
        };
    } catch (error) {
        dispatch({
            type: rolesActionType.FETCH_ALL_ROLES,
            payload: [],
        });
        dispatch(
            addToast({
                text: error?.response?.data?.message || 'Unable to load assignable roles.',
                type: toastType.ERROR,
            })
        );
        return {
            roles: [],
            meta: { requires_create_role_first: false },
        };
    }
};
