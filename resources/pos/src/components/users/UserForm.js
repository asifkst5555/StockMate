import React, { useEffect, useMemo, useState } from "react";
import Form from "react-bootstrap/Form";
import { connect, useDispatch } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import * as EmailValidator from "email-validator";
import { editUser } from "../../store/action/userAction";
import ImagePicker from "../../shared/image-picker/ImagePicker";
import {
    getAvatarName,
    getFormattedMessage,
    placeholderText,
} from "../../shared/sharedMethod";
import user from "../../assets/images/avatar.png";
import ReactSelect from "../../shared/select/reactSelect";
import { fetchAssignableRoles } from "../../store/action/roleAction";
import apiConfig from "../../config/apiConfig";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faCamera,
    faCheckCircle,
    faEye,
    faEyeSlash,
    faLock,
    faShieldAlt,
    faSliders,
    faUser,
} from "@fortawesome/free-solid-svg-icons";
import PhoneInput from "react-phone-input-2";
import "react-phone-input-2/lib/style.css";
import {
    formatE164Display,
    isBangladeshCountryContext,
    normalizePhoneInput,
    resolveDefaultPhoneCountry,
    validatePhoneInput,
} from "../../shared/utils/phoneUtils";
import "./UserForm.css";

const formatPermissionLabel = (name) =>
    String(name || "")
        .replace(/_/g, " ")
        .replace(/\b\w/g, (c) => c.toUpperCase());

const normalizeIdList = (arr) =>
    Array.from(
        new Set(
            (arr || [])
                .map((v) => Number(v))
                .filter((n) => Number.isInteger(n) && n > 0)
        )
    ).sort((a, b) => a - b);

const ACCEPTED_USER_IMAGE_TYPES = [
    "image/jpeg",
    "image/jpg",
    "image/png",
    "image/webp",
    "image/bmp",
    "image/svg+xml",
];

const UserForm = (props) => {
    const {
        addUserData,
        id,
        singleUser,
        isEdit,
        isCreate,
        fetchAssignableRoles,
        roles,
        stores,
        frontSetting,
        isSaving,
    } = props;
    const dispatch = useDispatch();
    const navigate = useNavigate();

    const defaultPhoneCountry = useMemo(
        () => resolveDefaultPhoneCountry(frontSetting),
        [frontSetting]
    );

    const [userValue, setUserValue] = useState({
        first_name: singleUser ? singleUser[0].first_name : "",
        last_name: singleUser ? singleUser[0].last_name : "",
        email: singleUser ? singleUser[0].email : "",
        phone: singleUser ? singleUser[0].phone || "" : "",
        password: "",
        confirm_password: "",
        role_id:
            singleUser && singleUser[0]?.role_id?.value
                ? singleUser[0].role_id
                : "",
        image: singleUser ? singleUser[0].image : "",
        stores: singleUser ? singleUser[0].stores : [],
    });
    const [errors, setErrors] = useState({
        first_name: "",
        last_name: "",
        email: "",
        phone: "",
        password: "",
        confirm_password: "",
        role_id: "",
        stores: "",
        custom_permissions: "",
    });
    const [showPassword, setShowPassword] = useState({
        new: false,
        confirm: false,
    });

    const [phoneCountry, setPhoneCountry] = useState(() => {
        if (isEdit && singleUser?.[0]?.phone) {
            return isBangladeshCountryContext(singleUser[0].phone)
                ? { countryCode: "bd", dialCode: "880" }
                : null;
        }
        return {
            countryCode: defaultPhoneCountry,
            dialCode: defaultPhoneCountry === "bd" ? "880" : "",
        };
    });

    const [isValidPhone, setIsValidPhone] = useState(() => {
        if (isEdit && singleUser?.[0]?.phone) {
            return true;
        }
        return false;
    });
    const [selectStore, setSelectStore] = useState(
        singleUser?.[0]?.stores || []
    );
    const [roleMeta, setRoleMeta] = useState({
        loaded: false,
        requires_create_role_first: false,
        can_customize_permissions: false,
    });

    const [customizingPermissions, setCustomizingPermissions] = useState(false);
    const [loadingPermissions, setLoadingPermissions] = useState(false);
    const [permissionCatalog, setPermissionCatalog] = useState([]);
    const [extraReportPermissions, setExtraReportPermissions] = useState([]);
    const [customPermissionIds, setCustomPermissionIds] = useState([]);

    const avatarName = getAvatarName(
        singleUser &&
            singleUser[0].image === "" &&
            singleUser[0].first_name &&
            singleUser[0].last_name &&
            singleUser[0].first_name + " " + singleUser[0].last_name
    );
    const [imagePreviewUrl, setImagePreviewUrl] = useState(() =>
        singleUser ? singleUser[0].image || user : user
    );
    const [selectImg, setSelectImg] = useState(null);

    const initialRoleId = singleUser?.[0]?.role_id?.value ?? "";
    const currentRoleId = userValue.role_id?.value ?? userValue.role_id ?? "";
    const initialStoresSorted = normalizeIdList(
        singleUser?.[0]?.stores || []
    ).join(",");
    const currentStoresSorted = normalizeIdList(selectStore).join(",");

    const assignableRoles = useMemo(
        () =>
            (roles || []).filter(
                (role) =>
                    role?.attributes?.name !== "superadmin" &&
                    role?.attributes?.name !== "admin"
            ),
        [roles]
    );

    const selectedRoleObj = useMemo(
        () =>
            assignableRoles.find(
                (r) => String(r.id) === String(currentRoleId)
            ) || null,
        [assignableRoles, currentRoleId]
    );

    const baseGranularPermissionIds = useMemo(() => {
        if (!selectedRoleObj?.attributes?.permission_groups) {
            return normalizeIdList(
                selectedRoleObj?.attributes?.permission_ids || []
            );
        }
        const ids = selectedRoleObj.attributes.permission_groups.flatMap(
            (grp) => (grp.permissions || []).map((p) => p.id)
        );
        return ids.length > 0
            ? normalizeIdList(ids)
            : normalizeIdList(selectedRoleObj?.attributes?.permission_ids || []);
    }, [selectedRoleObj]);

    const permissionsChanged = useMemo(() => {
        if (!customizingPermissions || !selectedRoleObj) {
            return false;
        }
        return (
            normalizeIdList(customPermissionIds).join(",") !==
            baseGranularPermissionIds.join(",")
        );
    }, [
        customizingPermissions,
        selectedRoleObj,
        customPermissionIds,
        baseGranularPermissionIds,
    ]);

    const disabled = selectImg
        ? false
        : singleUser &&
          singleUser[0].first_name === userValue.first_name &&
          singleUser[0].last_name === userValue.last_name &&
          singleUser[0].email === userValue.email &&
          String(singleUser[0].phone || "") === String(userValue.phone || "") &&
          singleUser[0].image === userValue.image &&
          String(initialRoleId) === String(currentRoleId) &&
          initialStoresSorted === currentStoresSorted &&
          !permissionsChanged;

    const [selectedRole] = useState(
        singleUser && singleUser[0] && singleUser[0].role_id?.value
            ? {
                  label: singleUser[0].role_id.label,
                  value: singleUser[0].role_id.value,
              }
            : null
    );

    useEffect(() => {
        let active = true;
        Promise.resolve(fetchAssignableRoles()).then((res) => {
            if (active && res?.meta) {
                setRoleMeta({ loaded: true, ...res.meta });
            } else if (active) {
                setRoleMeta((prev) => ({ ...prev, loaded: true }));
            }
        });
        setImagePreviewUrl(singleUser ? singleUser[0].image || user : user);
        return () => {
            active = false;
        };
    }, []);

    useEffect(() => {
        if (selectedRoleObj && customizingPermissions) {
            setCustomPermissionIds(baseGranularPermissionIds);
        }
    }, [selectedRoleObj?.id]);

    useEffect(() => {
        if (isEdit && userValue.phone) {
            setIsValidPhone(true);
        }
        if (singleUser && singleUser.length === 1 && singleUser[0]?.stores) {
            setSelectStore(singleUser[0].stores);
        }
    }, [isEdit]);

    const loadPermissionCatalogIfNeeded = async () => {
        if (permissionCatalog.length > 0) {
            return;
        }
        setLoadingPermissions(true);
        try {
            const res = await apiConfig.get("permissions?page[size]=0");
            setPermissionCatalog(res?.data?.data || []);
            setExtraReportPermissions(res?.data?.meta?.extra_permissions || []);
        } finally {
            setLoadingPermissions(false);
        }
    };

    const handleToggleCustomize = async (checked) => {
        setCustomizingPermissions(checked);
        setErrors((prev) => ({ ...prev, custom_permissions: "" }));
        if (checked) {
            setCustomPermissionIds(baseGranularPermissionIds);
            await loadPermissionCatalogIfNeeded();
        }
    };

    const handleCustomPermissionCheck = (permId, checked, autoViewId = null) => {
        setCustomPermissionIds((prev) => {
            const next = new Set(prev.map(Number));
            if (checked) {
                next.add(Number(permId));
                if (autoViewId) {
                    next.add(Number(autoViewId));
                }
            } else {
                next.delete(Number(permId));
            }
            return Array.from(next);
        });
        setErrors((prev) => ({ ...prev, custom_permissions: "" }));
    };

    const roleSelectOptions = useMemo(() => {
        return assignableRoles.map((r) => {
            const isPreset = Boolean(r?.attributes?.is_system_preset);
            const displayName =
                r?.attributes?.display_name || r?.attributes?.name || "";
            const badge = isPreset ? "Predefined Template" : "Custom Role";
            return {
                value: r.id,
                label: `${displayName} (${badge})`,
                displayName,
                badge,
                isPreset,
                description: r?.attributes?.description || "",
                permCount: Array.isArray(r?.attributes?.permission_names)
                    ? r.attributes.permission_names.length
                    : 0,
                raw: r,
            };
        });
    }, [assignableRoles]);

    const formatRoleOptionLabel = (option, meta) => {
        if (!option?.displayName) {
            return option?.label || "";
        }
        const isMenu = meta?.context === "menu";
        return (
            <div className="d-flex flex-column gap-1 py-1">
                <div className="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <span className="fw-semibold text-dark">
                        {option.displayName}
                    </span>
                    <span
                        className={`sm-role-badge ${
                            option.isPreset
                                ? "sm-role-badge--preset"
                                : "sm-role-badge--custom"
                        }`}
                    >
                        {option.isPreset ? "System Template" : "Custom Role"}
                    </span>
                    {option.label && (
                        <span className="visually-hidden">{option.label}</span>
                    )}
                </div>
                {isMenu && option.description ? (
                    <span
                        className="text-muted small"
                        style={{ lineHeight: 1.35 }}
                    >
                        {option.description}
                    </span>
                ) : null}
            </div>
        );
    };

    const filterRoleOption = (candidate, rawInput) => {
        const q = String(rawInput || "").trim().toLowerCase();
        if (!q) return true;
        const data = candidate?.data || {};
        return (
            String(data.displayName || "").toLowerCase().includes(q) ||
            String(data.description || "").toLowerCase().includes(q) ||
            String(data.label || "").toLowerCase().includes(q)
        );
    };

    const onRolesChange = (obj) => {
        setUserValue((prev) => ({ ...prev, role_id: obj }));
        setErrors((prev) => ({
            ...prev,
            role_id: "",
            custom_permissions: "",
        }));
        setCustomizingPermissions(false);
    };

    const handleValidation = () => {
        const errorss = {};
        let isValid = false;
        const requiresCreateRoleFirst =
            roleMeta.loaded &&
            assignableRoles.length === 0 &&
            (!isEdit || !initialRoleId);

        const rawPhone = String(userValue["phone"] || "").trim();
        const currentPhoneValid =
            rawPhone &&
            (isValidPhone ||
                validatePhoneInput(rawPhone, phoneCountry) ||
                (isEdit &&
                    singleUser?.[0]?.phone &&
                    String(singleUser[0].phone) === rawPhone));

        if (requiresCreateRoleFirst) {
            errorss["role_id"] =
                "Create an active role first before creating or activating staff users.";
        } else if (!userValue["stores"] || !userValue["stores"].length) {
            errorss["stores"] = getFormattedMessage(
                "store.field.must.required.validate"
            );
        } else if (!currentRoleId) {
            errorss["role_id"] = getFormattedMessage(
                "user.input.role.validate.label"
            );
        } else if (
            customizingPermissions &&
            customPermissionIds.length === 0
        ) {
            errorss["custom_permissions"] =
                "Select at least one permission when customizing access.";
        } else if (!userValue["first_name"]?.trim()) {
            errorss["first_name"] = getFormattedMessage(
                "user.input.first-name.validate.label"
            );
        } else if (!userValue["last_name"]?.trim()) {
            errorss["last_name"] = getFormattedMessage(
                "user.input.last-name.validate.label"
            );
        } else if (!EmailValidator.validate(userValue["email"])) {
            if (!userValue["email"]) {
                errorss["email"] = getFormattedMessage(
                    "globally.input.email.validate.label"
                );
            } else {
                errorss["email"] = getFormattedMessage(
                    "globally.input.email.valid.validate.label"
                );
            }
        } else if (!rawPhone) {
            errorss["phone"] = getFormattedMessage(
                "globally.input.phone-number.validate.label"
            );
        } else if (!currentPhoneValid) {
            errorss["phone"] = isBangladeshCountryContext(rawPhone, phoneCountry)
                ? "Enter a valid Bangladeshi mobile number (e.g. +880 1712345678)."
                : getFormattedMessage("user.input.valid.phone-number.validate.label");
        } else if (!isEdit && !userValue["password"]) {
            errorss["password"] = getFormattedMessage(
                "user.input.password.validate.label"
            );
        } else if (!isEdit && userValue["password"]?.length < 6) {
            errorss["password"] = getFormattedMessage(
                "user.input.password.length.validate.label"
            );
        } else if (!isEdit && !userValue["confirm_password"]) {
            errorss["confirm_password"] = getFormattedMessage(
                "user.input.confirm-password.validate.label"
            );
        } else if (
            !isEdit &&
            userValue["password"] !== userValue["confirm_password"]
        ) {
            errorss["confirm_password"] = getFormattedMessage(
                "reset-password.password.validate.label"
            );
        } else {
            isValid = true;
        }
        setErrors(errorss);
        return isValid;
    };

    const handlePhoneChange = (rawPhone, country) => {
        const normalized = normalizePhoneInput(rawPhone, country);
        setPhoneCountry(country || null);
        setIsValidPhone(validatePhoneInput(normalized, country));
        setUserValue((inputs) => ({
            ...inputs,
            phone: normalized,
        }));
        setErrors((prev) => ({ ...prev, phone: "" }));
    };

    const onChangeInput = (e) => {
        const { name, value } = e.target;
        setUserValue((inputs) => ({
            ...inputs,
            [name]: value,
        }));
        setErrors((prev) => ({ ...prev, [name]: "" }));
    };

    const handleChanged = (event, store) => {
        const { name, checked } = event.target;
        let storeData = [...selectStore];
        if (name === "all_check") {
            if (checked) {
                storeData = (stores || [])
                    .filter((item) => item.attributes?.status === 1)
                    .map((s) => s.id);
            } else {
                storeData = [];
            }
        } else {
            if (checked) {
                storeData = Array.from(new Set([...storeData, store.id]));
            } else {
                storeData = storeData.filter((sid) => sid !== store.id);
            }
        }
        setSelectStore(storeData);
        setUserValue((prev) => ({ ...prev, stores: storeData }));
        setErrors((prev) => ({ ...prev, stores: "" }));
        Promise.resolve(
            fetchAssignableRoles(storeData.length > 0 ? storeData : null)
        );
    };

    const handleImageChanges = (e) => {
        e.preventDefault();
        if (e.target.files.length > 0) {
            const file = e.target.files[0];
            if (ACCEPTED_USER_IMAGE_TYPES.includes(file.type)) {
                setSelectImg(file);
                if (e.target.croppedPreviewUrl) {
                    setImagePreviewUrl(e.target.croppedPreviewUrl);
                } else {
                    const fileReader = new FileReader();
                    fileReader.onloadend = () => {
                        setImagePreviewUrl(fileReader.result);
                    };
                    fileReader.readAsDataURL(file);
                }
                setErrors((prev) => ({ ...prev, image: "" }));
            }
        }
    };

    const prepareFormData = (data) => {
        const formData = new FormData();
        formData.append("first_name", data.first_name.trim());
        formData.append("last_name", data.last_name.trim());
        formData.append("email", data.email.trim());
        formData.append(
            "phone",
            normalizePhoneInput(data.phone, phoneCountry) || data.phone
        );
        formData.append("stores", data.stores);
        if (!isEdit) {
            formData.append("password", data.password);
            formData.append("confirm_password", data.confirm_password);
        }
        if (data.role_id?.value) {
            formData.append("role_id", data.role_id.value);
        } else if (data.role_id) {
            formData.append("role_id", data.role_id);
        }
        if (permissionsChanged) {
            formData.append(
                "custom_permissions",
                JSON.stringify(normalizeIdList(customPermissionIds))
            );
        }
        if (selectImg) {
            formData.append("image", data.image);
        }
        return formData;
    };

    const onSubmit = (event) => {
        event.preventDefault();
        if (isSaving) return;
        userValue.image = selectImg;
        const valid = handleValidation();
        if (singleUser && valid) {
            if (!disabled) {
                userValue.image = selectImg;
                dispatch(editUser(id, prepareFormData(userValue), navigate));
            }
        } else if (valid) {
            setUserValue(userValue);
            addUserData(prepareFormData(userValue));
            setImagePreviewUrl(imagePreviewUrl || user);
        }
    };

    const handleHideShowPassword = (type) => {
        if (type === "new") {
            setShowPassword((prev) => ({ ...prev, new: !prev.new }));
        } else if (type === "confirm") {
            setShowPassword((prev) => ({ ...prev, confirm: !prev.confirm }));
        }
    };

    const activeStores = (stores || []).filter(
        (store) => store?.attributes?.status !== 0
    );

    const hasDeleteProductsPerm = useMemo(() => {
        if (customizingPermissions) {
            return customPermissionIds.some((pid) =>
                permissionCatalog.some((m) =>
                    (m?.attributes?.child_permissions || []).some(
                        (c) =>
                            Number(c.id) === Number(pid) &&
                            c.name === "delete_products"
                    )
                )
            );
        }
        return Boolean(
            selectedRoleObj?.attributes?.permission_names?.includes(
                "delete_products"
            )
        );
    }, [
        customizingPermissions,
        customPermissionIds,
        permissionCatalog,
        selectedRoleObj,
    ]);

    const permissionGroups =
        selectedRoleObj?.attributes?.permission_groups || [];
    const fallbackPerms = selectedRoleObj?.attributes?.permission_names || [];

    const noRolesAvailable = roleMeta.loaded && assignableRoles.length === 0;
    const isSaveDisabled = isEdit
        ? disabled || (noRolesAvailable && !initialRoleId) || Boolean(isSaving)
        : !userValue.first_name || noRolesAvailable || Boolean(isSaving);

    const e164Preview = formatE164Display(userValue.phone, phoneCountry);

    return (
        <div className="sm-user-form-shell">
            <Form onSubmit={onSubmit} noValidate>
                <div className="row g-4">
                    {/* Left / Main Column */}
                    <div className="col-12 col-xl-8 d-flex flex-column gap-4">
                        {/* Section 1 & 2: Store Access & Role Assignment */}
                        <div className="sm-user-card">
                            <div className="sm-user-card__header">
                                <div className="sm-user-card__title-group">
                                    <span className="sm-user-card__icon" aria-hidden="true">
                                        <FontAwesomeIcon icon={faShieldAlt} />
                                    </span>
                                    <div>
                                        <h5 className="sm-user-card__title">
                                            Store Access &amp; Role Assignment
                                        </h5>
                                        <p className="sm-user-card__subtitle">
                                            Assign authorized stores and select a predefined role template or custom role.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="sm-user-card__body">
                                {/* Stores */}
                                <div className="mb-4">
                                    <div className="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                                        <label className="sm-user-section-label mb-0">
                                            {getFormattedMessage("store.title")}
                                            <span className="required" />
                                        </label>
                                        {activeStores.length > 0 && (
                                            <label className="sm-store-select-all-btn mb-0">
                                                <input
                                                    type="checkbox"
                                                    checked={
                                                        activeStores.length > 0 &&
                                                        selectStore.length ===
                                                            activeStores.length
                                                    }
                                                    name="all_check"
                                                    onChange={(event) =>
                                                        handleChanged(event)
                                                    }
                                                    className="form-check-input mt-0 cursor-pointer"
                                                />
                                                <span>
                                                    {getFormattedMessage(
                                                        "select.all.store.title"
                                                    )}
                                                </span>
                                            </label>
                                        )}
                                    </div>

                                    <div className="row g-2">
                                        {activeStores.map((store, index) => {
                                            const checked = selectStore.includes(
                                                store.id
                                            );
                                            return (
                                                <div
                                                    className="col-12 col-sm-6 col-md-4"
                                                    key={store.id || index}
                                                >
                                                    <label
                                                        className={`sm-store-option-card ${
                                                            checked
                                                                ? "is-selected"
                                                                : ""
                                                        }`}
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            name={
                                                                store.attributes
                                                                    .name
                                                            }
                                                            value={
                                                                store.attributes
                                                                    .name
                                                            }
                                                            checked={checked}
                                                            onChange={(event) =>
                                                                handleChanged(
                                                                    event,
                                                                    store
                                                                )
                                                            }
                                                            className="form-check-input mt-0 cursor-pointer flex-shrink-0"
                                                        />
                                                        <span className="sm-store-option-card__name">
                                                            {getFormattedMessage(
                                                                store.attributes
                                                                    .name
                                                            )}
                                                        </span>
                                                    </label>
                                                </div>
                                            );
                                        })}
                                    </div>

                                    {errors["stores"] ? (
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["stores"]}
                                        </span>
                                    ) : null}
                                </div>

                                {/* Role Selector */}
                                <div>
                                    {noRolesAvailable ? (
                                        <div
                                            className="alert alert-warning d-flex flex-column gap-2 mb-0"
                                            data-testid="create-role-first-banner"
                                        >
                                            <div className="fw-bold">
                                                Create Role First
                                            </div>
                                            <div className="small">
                                                No active assignable role exists
                                                yet. Create an active role and
                                                assign its permissions before
                                                provisioning staff accounts.
                                            </div>
                                            <div>
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-primary"
                                                    onClick={() =>
                                                        navigate(
                                                            "/user/roles/create"
                                                        )
                                                    }
                                                >
                                                    Create Role First
                                                </button>
                                            </div>
                                        </div>
                                    ) : (
                                        <ReactSelect
                                            title={getFormattedMessage(
                                                "role.title"
                                            )}
                                            placeholder="Select a Role"
                                            value={
                                                roleSelectOptions.find(
                                                    (opt) =>
                                                        String(opt.value) ===
                                                        String(currentRoleId)
                                                ) || selectedRole
                                            }
                                            defaultValue={selectedRole}
                                            data={roleSelectOptions}
                                            onChange={onRolesChange}
                                            errors={errors["role_id"]}
                                            isSearchable={true}
                                            formatOptionLabel={
                                                formatRoleOptionLabel
                                            }
                                            filterOption={filterRoleOption}
                                        />
                                    )}
                                </div>

                                {/* Selected Role Permission Summary */}
                                {selectedRoleObj && (
                                    <div
                                        className="mt-3 sm-role-summary-box"
                                        data-testid="user-role-permission-summary"
                                    >
                                        <div className="d-flex align-items-start justify-content-between flex-wrap gap-2 pb-3 mb-3 border-bottom">
                                            <div>
                                                <div className="d-flex align-items-center gap-2 flex-wrap">
                                                    <span
                                                        className="fw-bold fs-6"
                                                        style={{
                                                            color: "#0F172A",
                                                        }}
                                                    >
                                                        {selectedRoleObj
                                                            .attributes
                                                            .display_name ||
                                                            selectedRoleObj
                                                                .attributes
                                                                .name}
                                                    </span>
                                                    <span
                                                        className={`sm-role-badge ${
                                                            selectedRoleObj
                                                                .attributes
                                                                .is_system_preset
                                                                ? "sm-role-badge--preset"
                                                                : "sm-role-badge--custom"
                                                        }`}
                                                    >
                                                        {selectedRoleObj
                                                            .attributes
                                                            .is_system_preset
                                                            ? "Predefined Template"
                                                            : selectedRoleObj
                                                                  .attributes
                                                                  .is_customized
                                                            ? "Customized Role"
                                                            : "Custom Role"}
                                                    </span>
                                                    <span className="badge bg-white text-dark border">
                                                        {customizingPermissions
                                                            ? customPermissionIds.length
                                                            : selectedRoleObj
                                                                  .attributes
                                                                  .permission_names
                                                                  ?.length || 0}{" "}
                                                        permissions
                                                    </span>
                                                    <span
                                                        className="badge"
                                                        style={
                                                            hasDeleteProductsPerm
                                                                ? {
                                                                      backgroundColor:
                                                                          "#FEF2F2",
                                                                      color: "#B91C1C",
                                                                      border: "1px solid #FECACA",
                                                                  }
                                                                : {
                                                                      backgroundColor:
                                                                          "#FFFFFF",
                                                                      color: "#475569",
                                                                      border: "1px solid #CBD5E1",
                                                                  }
                                                        }
                                                    >
                                                        <FontAwesomeIcon
                                                            icon={faLock}
                                                            className="me-1"
                                                        />
                                                        {hasDeleteProductsPerm
                                                            ? "Product Delete: Allowed (Admin)"
                                                            : "Product Delete: Restricted"}
                                                    </span>
                                                </div>
                                                {selectedRoleObj.attributes
                                                    .description && (
                                                    <p className="text-muted small mb-0 mt-1">
                                                        {
                                                            selectedRoleObj
                                                                .attributes
                                                                .description
                                                        }
                                                    </p>
                                                )}
                                            </div>

                                            {roleMeta.can_customize_permissions && (
                                                <div className="form-check form-switch d-flex align-items-center gap-2 mb-0">
                                                    <input
                                                        className="form-check-input cursor-pointer"
                                                        type="checkbox"
                                                        id="customize-user-permissions-toggle"
                                                        data-testid="toggle-customize-user-permissions"
                                                        checked={
                                                            customizingPermissions
                                                        }
                                                        onChange={(e) =>
                                                            handleToggleCustomize(
                                                                e.target.checked
                                                            )
                                                        }
                                                    />
                                                    <label
                                                        className="form-check-label small fw-semibold cursor-pointer"
                                                        htmlFor="customize-user-permissions-toggle"
                                                    >
                                                        <FontAwesomeIcon
                                                            icon={faSliders}
                                                            className="me-1 text-primary"
                                                        />
                                                        Customize permissions
                                                    </label>
                                                </div>
                                            )}
                                        </div>

                                        {!customizingPermissions ? (
                                            <div className="row g-2">
                                                {permissionGroups.length > 0 ? (
                                                    permissionGroups.map(
                                                        (group) => (
                                                            <div
                                                                className="col-md-6 col-lg-4"
                                                                key={
                                                                    group.category
                                                                }
                                                            >
                                                                <div className="sm-role-perm-group">
                                                                    <div
                                                                        className="fw-semibold small mb-2"
                                                                        style={{
                                                                            color: "#1E293B",
                                                                        }}
                                                                    >
                                                                        {
                                                                            group.category
                                                                        }
                                                                    </div>
                                                                    <div className="d-flex flex-wrap gap-1">
                                                                        {group.permissions.map(
                                                                            (
                                                                                perm
                                                                            ) => (
                                                                                <span
                                                                                    key={
                                                                                        perm.id
                                                                                    }
                                                                                    className="badge bg-light text-dark border fw-normal"
                                                                                    style={{
                                                                                        fontSize:
                                                                                            "11px",
                                                                                    }}
                                                                                >
                                                                                    {perm.display_name ||
                                                                                        formatPermissionLabel(
                                                                                            perm.name
                                                                                        )}
                                                                                </span>
                                                                            )
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        )
                                                    )
                                                ) : (
                                                    <div className="col-12 d-flex flex-wrap gap-1">
                                                        {fallbackPerms.map(
                                                            (pName) => (
                                                                <span
                                                                    key={pName}
                                                                    className="badge bg-white text-dark border fw-normal"
                                                                    style={{
                                                                        fontSize:
                                                                            "11px",
                                                                    }}
                                                                >
                                                                    {formatPermissionLabel(
                                                                        pName
                                                                    )}
                                                                </span>
                                                            )
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        ) : (
                                            <div data-testid="user-custom-permissions-editor">
                                                <div
                                                    className="alert py-2 px-3 small mb-3"
                                                    style={{
                                                        backgroundColor:
                                                            "#FFF7ED",
                                                        color: "#9A3412",
                                                        border: "1px solid #FED7AA",
                                                    }}
                                                >
                                                    Customizing creates a
                                                    dedicated custom role for
                                                    this user without altering
                                                    the predefined template.
                                                </div>
                                                {loadingPermissions ? (
                                                    <div className="text-muted small py-2">
                                                        Loading permission
                                                        matrix...
                                                    </div>
                                                ) : (
                                                    <div
                                                        className="row g-2"
                                                        style={{
                                                            maxHeight: "340px",
                                                            overflowY: "auto",
                                                        }}
                                                    >
                                                        {permissionCatalog.map(
                                                            (mod) => {
                                                                const children =
                                                                    mod
                                                                        ?.attributes
                                                                        ?.child_permissions ||
                                                                    [];
                                                                if (
                                                                    children.length ===
                                                                    0
                                                                )
                                                                    return null;
                                                                const viewPerm =
                                                                    children.find(
                                                                        (c) =>
                                                                            String(
                                                                                c.name ||
                                                                                    ""
                                                                            ).startsWith(
                                                                                "view_"
                                                                            )
                                                                    );
                                                                return (
                                                                    <div
                                                                        className="col-md-6"
                                                                        key={
                                                                            mod.id
                                                                        }
                                                                    >
                                                                        <div className="p-2 rounded border bg-white h-100">
                                                                            <div className="fw-semibold small mb-1 text-dark">
                                                                                {mod
                                                                                    .attributes
                                                                                    ?.display_name ||
                                                                                    mod
                                                                                        .attributes
                                                                                        ?.name}
                                                                            </div>
                                                                            <div className="d-flex flex-wrap gap-2">
                                                                                {children.map(
                                                                                    (
                                                                                        cp
                                                                                    ) => {
                                                                                        const checked =
                                                                                            customPermissionIds.includes(
                                                                                                Number(
                                                                                                    cp.id
                                                                                                )
                                                                                            );
                                                                                        const isWrite =
                                                                                            cp.name.startsWith(
                                                                                                "create_"
                                                                                            ) ||
                                                                                            cp.name.startsWith(
                                                                                                "edit_"
                                                                                            ) ||
                                                                                            cp.name.startsWith(
                                                                                                "delete_"
                                                                                            );
                                                                                        return (
                                                                                            <label
                                                                                                key={
                                                                                                    cp.id
                                                                                                }
                                                                                                className="form-check form-check-inline d-flex align-items-center gap-1 small mb-0 cursor-pointer"
                                                                                            >
                                                                                                <input
                                                                                                    type="checkbox"
                                                                                                    className="form-check-input mt-0 cursor-pointer"
                                                                                                    checked={
                                                                                                        checked
                                                                                                    }
                                                                                                    onChange={(
                                                                                                        e
                                                                                                    ) =>
                                                                                                        handleCustomPermissionCheck(
                                                                                                            cp.id,
                                                                                                            e
                                                                                                                .target
                                                                                                                .checked,
                                                                                                            isWrite
                                                                                                                ? viewPerm?.id
                                                                                                                : null
                                                                                                        )
                                                                                                    }
                                                                                                />
                                                                                                <span>
                                                                                                    {formatPermissionLabel(
                                                                                                        cp.name
                                                                                                    )}
                                                                                                </span>
                                                                                            </label>
                                                                                        );
                                                                                    }
                                                                                )}
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                );
                                                            }
                                                        )}
                                                        {extraReportPermissions.length >
                                                            0 && (
                                                            <div className="col-12">
                                                                <div className="p-2 rounded border bg-white">
                                                                    <div className="fw-semibold small mb-1 text-dark">
                                                                        Reports
                                                                        &amp;
                                                                        Analytics
                                                                    </div>
                                                                    <div className="d-flex flex-wrap gap-2">
                                                                        {extraReportPermissions.map(
                                                                            (
                                                                                ep
                                                                            ) => (
                                                                                <label
                                                                                    key={
                                                                                        ep.id
                                                                                    }
                                                                                    className="form-check form-check-inline d-flex align-items-center gap-1 small mb-0 cursor-pointer"
                                                                                >
                                                                                    <input
                                                                                        type="checkbox"
                                                                                        className="form-check-input mt-0 cursor-pointer"
                                                                                        checked={customPermissionIds.includes(
                                                                                            Number(
                                                                                                ep.id
                                                                                            )
                                                                                        )}
                                                                                        onChange={(
                                                                                            e
                                                                                        ) =>
                                                                                            handleCustomPermissionCheck(
                                                                                                ep.id,
                                                                                                e
                                                                                                    .target
                                                                                                    .checked
                                                                                            )
                                                                                        }
                                                                                    />
                                                                                    <span>
                                                                                        {ep.display_name ||
                                                                                            formatPermissionLabel(
                                                                                                ep.name
                                                                                            )}
                                                                                    </span>
                                                                                </label>
                                                                            )
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        )}
                                                    </div>
                                                )}
                                                {errors[
                                                    "custom_permissions"
                                                ] && (
                                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                                        {
                                                            errors[
                                                                "custom_permissions"
                                                            ]
                                                        }
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Section 4: Personal Information & Account Credentials */}
                        <div className="sm-user-card">
                            <div className="sm-user-card__header">
                                <div className="sm-user-card__title-group">
                                    <span className="sm-user-card__icon" aria-hidden="true">
                                        <FontAwesomeIcon icon={faUser} />
                                    </span>
                                    <div>
                                        <h5 className="sm-user-card__title">
                                            Personal Information &amp; Credentials
                                        </h5>
                                        <p className="sm-user-card__subtitle">
                                            Enter staff contact information and account login credentials.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div className="sm-user-card__body">
                                <div className="row g-3">
                                    <div className="col-md-6">
                                        <label
                                            htmlFor="user-first-name"
                                            className="sm-user-section-label"
                                        >
                                            {getFormattedMessage(
                                                "user.input.first-name.label"
                                            )}
                                            <span className="required" />
                                        </label>
                                        <input
                                            id="user-first-name"
                                            type="text"
                                            name="first_name"
                                            value={userValue.first_name}
                                            placeholder={placeholderText(
                                                "user.input.first-name.placeholder.label"
                                            )}
                                            className="form-control"
                                            onChange={onChangeInput}
                                        />
                                        {errors["first_name"] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-1">
                                                {errors["first_name"]}
                                            </span>
                                        ) : null}
                                    </div>

                                    <div className="col-md-6">
                                        <label
                                            htmlFor="user-last-name"
                                            className="sm-user-section-label"
                                        >
                                            {getFormattedMessage(
                                                "user.input.last-name.label"
                                            )}
                                            <span className="required" />
                                        </label>
                                        <input
                                            id="user-last-name"
                                            type="text"
                                            name="last_name"
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "user.input.last-name.placeholder.label"
                                            )}
                                            onChange={onChangeInput}
                                            value={userValue.last_name}
                                        />
                                        {errors["last_name"] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-1">
                                                {errors["last_name"]}
                                            </span>
                                        ) : null}
                                    </div>

                                    <div className="col-md-6">
                                        <label
                                            htmlFor="user-email"
                                            className="sm-user-section-label"
                                        >
                                            {getFormattedMessage(
                                                "globally.input.email.label"
                                            )}
                                            <span className="required" />
                                        </label>
                                        <input
                                            id="user-email"
                                            type="email"
                                            name="email"
                                            className="form-control"
                                            placeholder={placeholderText(
                                                "globally.input.email.placeholder.label"
                                            )}
                                            onChange={onChangeInput}
                                            value={userValue.email}
                                        />
                                        {errors["email"] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-1">
                                                {errors["email"]}
                                            </span>
                                        ) : null}
                                    </div>

                                    <div className="col-md-6">
                                        <label
                                            htmlFor="user-phone"
                                            className="sm-user-section-label"
                                        >
                                            {getFormattedMessage(
                                                "globally.input.phone-number.label"
                                            )}
                                            <span className="required" />
                                        </label>
                                        <PhoneInput
                                            country={defaultPhoneCountry}
                                            placeholder="+880 1712-345678"
                                            value={userValue.phone}
                                            onChange={(phone, country) =>
                                                handlePhoneChange(
                                                    phone,
                                                    country
                                                )
                                            }
                                            containerClass="phone-input-container"
                                            inputClass="form-control"
                                            inputProps={{
                                                id: "user-phone",
                                                name: "phone",
                                                required: true,
                                            }}
                                            enableSearch={true}
                                            countryCodeEditable={true}
                                        />
                                        <div className="text-muted mt-1" style={{ fontSize: "11.5px" }}>
                                            Default Bangladesh (+880). Accepts 01XXXXXXXXX or international numbers.
                                        </div>
                                        {errors["phone"] ? (
                                            <span className="text-danger d-block fw-400 fs-small mt-1">
                                                {errors["phone"]}
                                            </span>
                                        ) : null}
                                    </div>

                                    {!isEdit && (
                                        <div className="col-md-6">
                                            <label
                                                htmlFor="user-password"
                                                className="sm-user-section-label"
                                            >
                                                {getFormattedMessage(
                                                    "user.input.password.label"
                                                )}
                                                <span className="required" />
                                            </label>
                                            <div className="sm-password-input-wrap">
                                                <input
                                                    id="user-password"
                                                    type={
                                                        showPassword.new
                                                            ? "text"
                                                            : "password"
                                                    }
                                                    name="password"
                                                    placeholder={placeholderText(
                                                        "user.input.password.placeholder.label"
                                                    )}
                                                    className="form-control"
                                                    value={userValue.password}
                                                    onChange={onChangeInput}
                                                />
                                                <button
                                                    type="button"
                                                    className="sm-password-toggle"
                                                    aria-label={
                                                        showPassword.new
                                                            ? "Hide password"
                                                            : "Show password"
                                                    }
                                                    onClick={() =>
                                                        handleHideShowPassword(
                                                            "new"
                                                        )
                                                    }
                                                >
                                                    <FontAwesomeIcon
                                                        icon={
                                                            showPassword.new
                                                                ? faEye
                                                                : faEyeSlash
                                                        }
                                                    />
                                                </button>
                                            </div>
                                            {errors["password"] ? (
                                                <span className="text-danger d-block fw-400 fs-small mt-1">
                                                    {errors["password"]}
                                                </span>
                                            ) : null}
                                        </div>
                                    )}

                                    {!isEdit && (
                                        <div className="col-md-6">
                                            <label
                                                htmlFor="user-confirm-password"
                                                className="sm-user-section-label"
                                            >
                                                {getFormattedMessage(
                                                    "user.input.confirm-password.label"
                                                )}
                                                <span className="required" />
                                            </label>
                                            <div className="sm-password-input-wrap">
                                                <input
                                                    id="user-confirm-password"
                                                    type={
                                                        showPassword.confirm
                                                            ? "text"
                                                            : "password"
                                                    }
                                                    name="confirm_password"
                                                    className="form-control"
                                                    placeholder={placeholderText(
                                                        "user.input.confirm-password.placeholder.label"
                                                    )}
                                                    onChange={onChangeInput}
                                                    value={
                                                        userValue.confirm_password
                                                    }
                                                />
                                                <button
                                                    type="button"
                                                    className="sm-password-toggle"
                                                    aria-label={
                                                        showPassword.confirm
                                                            ? "Hide confirm password"
                                                            : "Show confirm password"
                                                    }
                                                    onClick={() =>
                                                        handleHideShowPassword(
                                                            "confirm"
                                                        )
                                                    }
                                                >
                                                    <FontAwesomeIcon
                                                        icon={
                                                            showPassword.confirm
                                                                ? faEye
                                                                : faEyeSlash
                                                        }
                                                    />
                                                </button>
                                            </div>
                                            {errors["confirm_password"] ? (
                                                <span className="text-danger d-block fw-400 fs-small mt-1">
                                                    {
                                                        errors[
                                                            "confirm_password"
                                                        ]
                                                    }
                                                </span>
                                            ) : null}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Right Column: Section 3 Profile Photo & Provisioning Summary */}
                    <div className="col-12 col-xl-4 d-flex flex-column gap-4">
                        <div className="sm-user-card">
                            <div className="sm-user-card__header">
                                <div className="sm-user-card__title-group">
                                    <span className="sm-user-card__icon" aria-hidden="true">
                                        <FontAwesomeIcon icon={faCamera} />
                                    </span>
                                    <div>
                                        <h5 className="sm-user-card__title">
                                            Profile Photo
                                        </h5>
                                        <p className="sm-user-card__subtitle">
                                            Square 1:1 crop. Supports JPEG, PNG, and WebP.
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div className="sm-user-card__body">
                                <ImagePicker
                                    user={user}
                                    outputProfile="square"
                                    previewShape="circle"
                                    isCreate={isCreate ?? !isEdit}
                                    avtarName={avatarName}
                                    imageTitle={placeholderText(
                                        "globally.input.change-image.tooltip"
                                    )}
                                    imagePreviewUrl={imagePreviewUrl}
                                    handleImageChange={handleImageChanges}
                                    className="sm-user-photo-uploader"
                                    helperText="Drag & drop or click to upload (JPEG, PNG, WebP)"
                                />
                            </div>
                        </div>

                        <div className="sm-user-card">
                            <div className="sm-user-card__header">
                                <div className="sm-user-card__title-group">
                                    <span className="sm-user-card__icon" aria-hidden="true">
                                        <FontAwesomeIcon icon={faCheckCircle} />
                                    </span>
                                    <div>
                                        <h5 className="sm-user-card__title">
                                            Assignment Overview
                                        </h5>
                                        <p className="sm-user-card__subtitle">
                                            Live summary of store scope &amp; access.
                                        </p>
                                    </div>
                                </div>
                            </div>
                            <div className="sm-user-card__body">
                                <ul className="sm-user-readiness-list">
                                    <li className="sm-user-readiness-item">
                                        <span className="text-muted">Assigned Stores</span>
                                        <span className="fw-semibold text-dark">
                                            {selectStore.length}{" "}
                                            {selectStore.length === 1
                                                ? "store"
                                                : "stores"}
                                        </span>
                                    </li>
                                    <li className="sm-user-readiness-item">
                                        <span className="text-muted">Assigned Role</span>
                                        <span className="fw-semibold text-dark">
                                            {selectedRoleObj?.attributes
                                                ?.display_name ||
                                                selectedRole?.label ||
                                                "Not selected"}
                                        </span>
                                    </li>
                                    <li className="sm-user-readiness-item">
                                        <span className="text-muted">Product Delete</span>
                                        <span
                                            className={`fw-semibold ${
                                                hasDeleteProductsPerm
                                                    ? "text-danger"
                                                    : "text-secondary"
                                            }`}
                                        >
                                            {selectedRoleObj
                                                ? hasDeleteProductsPerm
                                                    ? "Allowed (Admin)"
                                                    : "Restricted"
                                                : "Pending Role"}
                                        </span>
                                    </li>
                                    <li className="sm-user-readiness-item">
                                        <span className="text-muted">Phone Format</span>
                                        <span className="fw-semibold text-dark text-break text-end">
                                            {e164Preview || `+${defaultPhoneCountry === "bd" ? "880" : ""}`}
                                        </span>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    {/* Section 5: Action Buttons */}
                    <div className="col-12">
                        <div className="sm-user-action-bar">
                            <span className="text-muted small">
                                Fields marked with <span className="text-danger">*</span> are required.
                            </span>
                            <div className="sm-user-action-bar__buttons">
                                <Link
                                    to="/user/users"
                                    className="btn btn-secondary"
                                >
                                    {getFormattedMessage("globally.cancel-btn")}
                                </Link>
                                <button
                                    onClick={onSubmit}
                                    className="btn btn-primary"
                                    type="submit"
                                    disabled={isSaveDisabled}
                                    aria-busy={Boolean(isSaving)}
                                >
                                    {isSaving
                                        ? placeholderText(
                                              "globally-saving-btn-label"
                                          )
                                        : placeholderText("globally.save-btn")}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </Form>
        </div>
    );
};

const mapStateToProps = (state) => {
    const { roles, stores, frontSetting, isSaving } = state;
    return { roles, stores, frontSetting, isSaving };
};

export default connect(mapStateToProps, { fetchAssignableRoles })(UserForm);
