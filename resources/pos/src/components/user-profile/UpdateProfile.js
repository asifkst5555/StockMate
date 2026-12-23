import React, { useEffect, useState } from "react";
import Form from "react-bootstrap/Form";
import { useDispatch, useSelector } from "react-redux";
import { Link, useNavigate } from "react-router-dom";
import * as EmailValidator from "email-validator";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faFloppyDisk, faUserGear } from "@fortawesome/free-solid-svg-icons";
import ImagePicker from "../../shared/image-picker/ImagePicker";
import {
    updateProfile,
    fetchProfile,
} from "../../store/action/updateProfileAction";
import MasterLayout from "../MasterLayout";
import TabTitle from "../../shared/tab-title/TabTitle";
import {
    getAvatarName,
    getFormattedMessage,
    numValidate,
    placeholderText,
} from "../../shared/sharedMethod";
import user from "../../assets/images/avatar.png";
import TopProgressBar from "../../shared/components/loaders/TopProgressBar";
import PhoneInput from "react-phone-input-2";
import "react-phone-input-2/lib/style.css";
import PhoneNumber from "libphonenumber-js";
import { ROLES } from "../../constants";

const UpdateProfile = () => {
    const { userProfile, loginUser, frontSetting } = useSelector((state) => state);
    const dispatch = useDispatch();
    const navigate = useNavigate();
    const imageTitle = placeholderText("globally.input.change-image.tooltip");
    const isAdmin = loginUser.roles === ROLES.SUPER_ADMIN;
    const [profileValue, setProfileValue] = useState({
        first_name: "",
        last_name: "",
        email: "",
        phone: "",
        image: "",
    });

    const [errors, setErrors] = useState({
        first_name: "",
        last_name: "",
        email: "",
        phone: "",
        image: "",
    });

    const [isValidPhone, setIsValidPhone] = useState(false);
    const [isSaving, setIsSaving] = useState(false);

    const avtarName = getAvatarName(
        `${profileValue.first_name || userProfile?.attributes?.first_name || ""} ${
            profileValue.last_name || userProfile?.attributes?.last_name || ""
        }`.trim()
    );
    const [imagePreviewUrl, setImagePreviewUrl] = useState("");
    const [selectImg, setSelectImg] = useState(null);
    const disabled = isSaving
        ? true
        : selectImg
        ? false
        : userProfile.attributes &&
          userProfile.attributes.first_name === profileValue.first_name &&
          userProfile.attributes.last_name === profileValue.last_name &&
          userProfile.attributes.email === profileValue.email &&
          userProfile.attributes.phone === profileValue.phone &&
          (userProfile.attributes.image || "") === (profileValue.image || "");

    useEffect(() => {
        if (userProfile?.attributes) {
            const attrs = userProfile.attributes;
            setProfileValue({
                first_name: attrs.first_name || "",
                last_name: attrs.last_name || "",
                email: attrs.email || "",
                phone: attrs.phone || "",
                image: attrs.image || "",
            });
            setImagePreviewUrl(attrs.image || "");
        }
    }, [userProfile]);

    useEffect(() => {
        dispatch(fetchProfile());
        setIsValidPhone(true);
    }, []);

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        if (!profileValue["first_name"]) {
            errorss["first_name"] = getFormattedMessage(
                "user.input.first-name.validate.label"
            );
        } else if (!profileValue["last_name"]) {
            errorss["last_name"] = getFormattedMessage(
                "user.input.last-name.validate.label"
            );
        } else if (!EmailValidator.validate(profileValue["email"])) {
            if (!profileValue["email"]) {
                errorss["email"] = getFormattedMessage(
                    "globally.input.email.validate.label"
                );
            } else {
                errorss["email"] = getFormattedMessage(
                    "globally.input.email.valid.validate.label"
                );
            }
        } else if (!profileValue["phone"]) {
            errorss["phone"] = getFormattedMessage(
                "globally.input.phone-number.validate.label"
            );
        } else if (isValidPhone === false) {
            errorss["phone"] = getFormattedMessage(
                "user.input.valid.phone-number.validate.label"
            );
        } else {
            isValid = true;
        }
        setErrors(errorss);
        return isValid;
    };

    const validatePhoneNumber = (phoneNumber, country) => {
        const number = PhoneNumber("+" + phoneNumber, country?.countryCode);
        if (number?.isValid()) {
            return setIsValidPhone(true);
        } else {
            return setIsValidPhone(false);
        }
    };

    const onChangeInput = (e, country) => {
        if (e.target.name === "phone") {
            validatePhoneNumber(e.target.value, country);
        }
        setProfileValue((inputs) => ({
            ...inputs,
            [e.target.name]: e.target.value,
        }));
        setErrors("");
    };

    const ALLOWED_IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];
    const MAX_IMAGE_BYTES = 2 * 1024 * 1024; // 2 MB

    const handleImageChanges = (e) => {
        if (e.target.files && e.target.files.length > 0) {
            const file = e.target.files[0];
            if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
                setErrors((prev) => ({
                    ...prev,
                    image: "Please select a valid JPG, PNG, or WebP image.",
                }));
                e.target.value = "";
                return;
            }
            if (file.size > MAX_IMAGE_BYTES) {
                setErrors((prev) => ({
                    ...prev,
                    image: "Profile image must be 2 MB or smaller.",
                }));
                e.target.value = "";
                return;
            }
            setSelectImg(file);
            const fileReader = new FileReader();
            fileReader.onloadend = () => {
                setImagePreviewUrl(fileReader.result);
            };
            fileReader.readAsDataURL(file);
            setErrors((prev) => ({ ...prev, image: "" }));
        }
    };

    const prepareFormData = (data, fileToUpload) => {
        const formData = new FormData();
        formData.append("first_name", data.first_name);
        formData.append("last_name", data.last_name);
        formData.append("email", data.email);
        formData.append("phone", data.phone);
        if (fileToUpload) {
            formData.append("image", fileToUpload);
        }
        return formData;
    };

    const onEdit = async (event) => {
        event.preventDefault();
        const Valid = handleValidation();
        if (!disabled && Valid) {
            setIsSaving(true);
            const result = await dispatch(
                updateProfile(prepareFormData(profileValue, selectImg))
            );
            setIsSaving(false);
            if (result?.success) {
                setSelectImg(null);
            } else {
                // Preserve previous saved profile image if upload failed
                setSelectImg(null);
                setImagePreviewUrl(userProfile?.attributes?.image || "");
                if (result?.errors?.image?.[0]) {
                    setErrors((prev) => ({
                        ...prev,
                        image: result.errors.image[0],
                    }));
                }
            }
        }
    };

    return (
        <MasterLayout>
            <TopProgressBar />
            <TabTitle title={placeholderText("update-profile.title")} />
            <div className="sm-settings-page">
                <div className="sm-settings-header">
                    <div className="sm-settings-header__left">
                        <div className="sm-settings-header__icon">
                            <FontAwesomeIcon icon={faUserGear} />
                        </div>
                        <div>
                            <h1 className="sm-settings-header__title">
                                {getFormattedMessage("update-profile.title")}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Manage your personal account details, contact number, and profile avatar.
                            </p>
                        </div>
                    </div>
                </div>
                <div className="sm-settings-card">
                    <Form onSubmit={onEdit}>
                        <div className="sm-settings-card__body">
                            <div className="row g-3">
                            <div className="col-12">
                                <div className="mb-4">
                                    <ImagePicker
                                        imageTitle={imageTitle}
                                        outputProfile="square"
                                        previewShape="circle"
                                        imagePreviewUrl={imagePreviewUrl}
                                        user={user}
                                        avtarName={avtarName}
                                        accept=".jpg, .jpeg, .png, .webp"
                                        handleImageChange={handleImageChanges}
                                    />
                                    {errors["image"] ? (
                                        <span className="text-danger d-block fw-400 fs-small mt-2">
                                            {errors["image"]}
                                        </span>
                                    ) : null}
                                </div>
                            </div>
                            <div className="col-md-6 mb-3">
                                <label
                                    htmlFor="exampleInputEmail1"
                                    className="form-label"
                                >
                                    {getFormattedMessage(
                                        "user.input.first-name.label"
                                    )}{" "}
                                    :<span className="required" />
                                </label>
                                <input
                                    type="text"
                                    name="first_name"
                                    value={profileValue.first_name || ""}
                                    placeholder={placeholderText(
                                        "user.input.first-name.placeholder.label"
                                    )}
                                    className="form-control"
                                    autoFocus={true}
                                    onChange={(e) => onChangeInput(e)}
                                />
                                <span className="text-danger d-block fw-400 fs-small mt-2">
                                    {errors["first_name"]
                                        ? errors["first_name"]
                                        : null}
                                </span>
                            </div>
                            <div className="col-md-6 mb-3">
                                <label className="form-label">
                                    {getFormattedMessage(
                                        "user.input.last-name.label"
                                    )}
                                    :
                                </label>
                                <span className="required" />
                                <input
                                    type="text"
                                    name="last_name"
                                    className="form-control"
                                    placeholder={placeholderText(
                                        "user.input.last-name.placeholder.label"
                                    )}
                                    onChange={(e) => onChangeInput(e)}
                                    value={profileValue.last_name || ""}
                                />
                                <span className="text-danger d-block fw-400 fs-small mt-2">
                                    {errors["last_name"]
                                        ? errors["last_name"]
                                        : null}
                                </span>
                            </div>
                            <div className="col-md-6 mb-3">
                                <label className="form-label">
                                    {getFormattedMessage(
                                        "globally.input.email.label"
                                    )}
                                    :
                                </label>
                                <span className="required" />
                                <input
                                    type="text"
                                    name="email"
                                    placeholder={placeholderText(
                                        "globally.input.email.placeholder.label"
                                    )}
                                    className="form-control"
                                    value={profileValue.email || ""}
                                    onChange={(e) => onChangeInput(e)}
                                />
                                <span className="text-danger d-block fw-400 fs-small mt-2">
                                    {errors["email"] ? errors["email"] : null}
                                </span>
                            </div>
                            <div className="col-md-6 mb-3">
                                <label className="form-label">
                                    {getFormattedMessage(
                                        "globally.input.phone-number.label"
                                    )}
                                    :
                                </label>
                                <span className="required" />
                                <PhoneInput
                                    country={
                                        frontSetting.value
                                            ?.default_country_code || "bd"
                                    }
                                    specialLabel=""
                                    placeholder={placeholderText(
                                        "globally.input.phone-number.placeholder.label"
                                    )}
                                    value={profileValue.phone || ""}
                                    onChange={(phone, country) =>
                                        onChangeInput(
                                            {
                                                target: {
                                                    name: "phone",
                                                    value: phone,
                                                },
                                            },
                                            country
                                        )
                                    }
                                    containerClass="phone-input-container"
                                    inputClass="form-control"
                                    inputProps={{
                                        name: "phone",
                                        required: true,
                                    }}
                                    enableSearch={true}
                                />
                                <span className="text-danger d-block fs-small mt-2 fw-400">
                                    {errors["phone"] ? errors["phone"] : null}
                                </span>
                            </div>
                            </div>
                        </div>
                        <div className="sm-settings-card__footer justify-content-between">
                            <Link
                                to={
                                    isAdmin
                                        ? "/admin/dashboard"
                                        : "/user/dashboard"
                                }
                                className="btn btn-outline-secondary"
                            >
                                {getFormattedMessage("globally.cancel-btn")}
                            </Link>
                            {userProfile ? (
                                <button
                                    type="submit"
                                    onClick={(event) => onEdit(event)}
                                    className="btn btn-primary px-4"
                                    disabled={disabled}
                                >
                                    <FontAwesomeIcon icon={faFloppyDisk} className="me-2" />
                                    {isSaving
                                        ? "Saving..."
                                        : placeholderText(
                                              "globally.save-btn"
                                          )}
                                </button>
                            ) : null}
                        </div>
                    </Form>
                </div>
            </div>
        </MasterLayout>
    );
};

export default UpdateProfile;
