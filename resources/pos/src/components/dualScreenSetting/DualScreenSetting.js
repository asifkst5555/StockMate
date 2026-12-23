import React, { useEffect, useState } from 'react'
import { useDispatch, useSelector } from 'react-redux'
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome'
import { faDesktop, faFloppyDisk, faQuestionCircle, faTrash } from '@fortawesome/free-solid-svg-icons'
import MasterLayout from '../MasterLayout'
import TabTitle from '../../shared/tab-title/TabTitle'
import TopProgressBar from '../../shared/components/loaders/TopProgressBar'
import { getFormattedMessage, placeholderText } from '../../shared/sharedMethod'
import { editDualScreenSetting, fetchDualScreenSetting } from '../../store/action/dualScreenAction'
import { addToast } from '../../store/action/toastAction'
import { toastType } from '../../constants'
import { OverlayTrigger, Tooltip } from 'react-bootstrap'
import ImageCropUpload from '../../shared/image-upload/ImageCropUpload'

const DualScreenSetting = () => {
    const dispatch = useDispatch();
    const { dualScreenSetting } = useSelector((state) => state);
    const [disable, setDisable] = useState(true);
    const [dualSettingValue, setDualSettingValue] = useState({
        display_header: "",
        image: []
    });

    const [errors, setErrors] = useState({
        display_header: "",
    });

    const [imagePreviewUrls, setImagePreviewUrls] = useState([]);

    useEffect(() => {
        setDualSettingValue({
            display_header: dualScreenSetting?.attributes?.dual_screen_header_text || "",
            images: dualScreenSetting?.attributes?.dual_screen_images ? dualScreenSetting?.attributes?.dual_screen_images : []
        });
        setImagePreviewUrls(dualScreenSetting?.attributes?.dual_screen_images ? dualScreenSetting?.attributes?.dual_screen_images : []);
    }, [dualScreenSetting]);

    useEffect(() => {
        dispatch(fetchDualScreenSetting());
    }, []);

    const onChangeInput = (event) => {
        event.preventDefault();
        setDisable(false);
        setDualSettingValue((inputs) => ({
            ...inputs,
            [event.target.name]: event.target.value,
        }));
        setErrors("");
    };

    const handleMultipleImageChange = (e) => {
        const files = Array.from(e.target.files);
        const validFiles = [];

        files.forEach((file) => {
            if (["image/jpeg", "image/png", "image/webp", "image/bmp", "image/svg+xml"].includes(file.type)) {
                validFiles.push(file);
                const reader = new FileReader();
                reader.onloadend = () => {
                    setImagePreviewUrls((prev) => [...prev, reader.result]);
                };
                reader.readAsDataURL(file);
            }
        });

        setDualSettingValue((prev) => ({
            ...prev,
            images: [...(prev.images || []), ...validFiles],
        }));

        setDisable(false);
        setErrors("");
    };

    const handleDeleteImage = (index) => {
        const updatedPreviews = [...imagePreviewUrls];
        const updatedFiles = [...dualSettingValue.images];
        updatedPreviews.splice(index, 1);
        updatedFiles.splice(index, 1);

        setImagePreviewUrls(updatedPreviews);
        setDualSettingValue((prev) => ({
            ...prev,
            images: updatedFiles
        }));
        setDisable(false);
    };

    const prepareFormData = (data) => {
        const formData = new FormData();
        formData.append("dual_screen_header_text", data.display_header);
        data.images.forEach((file, index) => {
            formData.append(`image${index + 1}`, file);
        });

        return formData;
    };

    const handleValidation = () => {
        let errorss = {};
        let isValid = false;
        if (!dualSettingValue["display_header"]) {
            errorss["display_header"] = getFormattedMessage(
                "please.enter.display.header.title"
            );
        } else {
            isValid = true;
        }
        setErrors(errorss);
        return isValid;
    };

    const onEdit = (event) => {
        event.preventDefault();
        const valid = handleValidation();
        if (valid) {
            if(imagePreviewUrls?.length > 5) {
                dispatch(
                    addToast({
                        text: getFormattedMessage("validation.you.can.upload.maximum.images"),
                        type: toastType.ERROR,
                    })
                );
            } else{
                dispatch(editDualScreenSetting(prepareFormData(dualSettingValue)));
                setDisable(true);
            }
        }
    };

    const renderTooltip = () => (
        <Tooltip id="button-tooltip" >
            {getFormattedMessage("upload.maximum.images")}
        </Tooltip>
    );

    return (
        <MasterLayout>
            <TabTitle title={placeholderText("dual.screen.settings.title")} />
            <TopProgressBar />
            <div className="sm-settings-page">
                <div className="sm-settings-header">
                    <div className="sm-settings-header__left">
                        <div className="sm-settings-header__icon">
                            <FontAwesomeIcon icon={faDesktop} />
                        </div>
                        <div>
                            <h1 className="sm-settings-header__title">
                                {getFormattedMessage("dual.screen.settings.title")}
                            </h1>
                            <p className="sm-settings-header__subtitle">
                                Customize the customer-facing secondary POS screen header text and promotional image slides.
                            </p>
                        </div>
                    </div>
                </div>
                <div className="sm-settings-card">
                    <div className="sm-settings-card__header">
                        <div>
                            <h2 className="sm-settings-card__title">Display Header &amp; Carousel Media</h2>
                            <p className="sm-settings-card__subtitle">
                                Upload up to 5 landscape promotional images shown when customers review their cart.
                            </p>
                        </div>
                    </div>
                    <div className="sm-settings-card__body">
                        <div className="row g-3">
                            <div className="col-lg-6">
                                <label className="form-label">
                                    {getFormattedMessage("dual.screen.display.header.title")}:<span className="required" />
                                </label>
                                <input
                                    type="text"
                                    className="form-control"
                                    placeholder={placeholderText("dual.screen.display.header.placeholder.title")}
                                    name="display_header"
                                    value={dualSettingValue.display_header}
                                    onChange={(e) => onChangeInput(e)}
                                />
                                {errors["display_header"] ? (
                                    <span className="text-danger d-block fw-400 fs-small mt-2">
                                        {errors["display_header"]}
                                    </span>
                                ) : null}
                            </div>
                        </div>
                        <div className="row g-3 mt-2">
                            <div className="col-lg-6">
                                <label className="form-label d-inline-flex align-items-center gap-1">
                                    <span>{placeholderText("carousel.image.title")}</span>
                                    <OverlayTrigger placement="top" overlay={renderTooltip()}>
                                        <span className="text-muted cursor-pointer">
                                            <FontAwesomeIcon icon={faQuestionCircle} />
                                        </span>
                                    </OverlayTrigger>
                                </label>
                                <ImageCropUpload
                                    label=""
                                    outputProfile="landscape"
                                    multiple={true}
                                    disabled={imagePreviewUrls?.length >= 5}
                                    helperText="Drag & drop dual-screen images (up to 5, JPEG/PNG/WebP/BMP)"
                                    onCropComplete={({ file }) => {
                                        handleMultipleImageChange({ target: { files: [file] } });
                                    }}
                                />
                            </div>

                            {imagePreviewUrls?.length > 0 && (
                                <div className="col-lg-6 d-flex align-items-end">
                                    <div className="d-flex flex-wrap gap-3">
                                        {imagePreviewUrls.map((url, index) => (
                                            <div className="position-relative border rounded-3 p-1 bg-light" key={index}>
                                                <img
                                                    src={url}
                                                    alt={`Preview ${index + 1}`}
                                                    className="rounded-2"
                                                    style={{ width: "100px", height: "72px", objectFit: "cover" }}
                                                />
                                                <button
                                                    type="button"
                                                    className="btn btn-sm btn-light border text-danger position-absolute top-0 end-0 m-1 p-1"
                                                    title="Remove slide"
                                                    onClick={() => handleDeleteImage(index)}
                                                >
                                                    <FontAwesomeIcon icon={faTrash} />
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                    <div className="sm-settings-card__footer">
                        <button
                            disabled={disable}
                            className="btn btn-primary px-4"
                            onClick={(event) => onEdit(event)}
                        >
                            <FontAwesomeIcon icon={faFloppyDisk} className="me-2" />
                            {getFormattedMessage("globally.save-btn")}
                        </button>
                    </div>
                </div>
            </div>
        </MasterLayout>
    )
}

export default DualScreenSetting