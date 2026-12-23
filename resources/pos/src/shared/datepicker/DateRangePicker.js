import React, { useState, useEffect } from "react";
import PropTypes from "prop-types";
import { Col, ListGroup, ListGroupItem, Popover, PopoverBody, Row } from "reactstrap";
import { dateLabelSelector, Tokens, dateFormat } from "../../constants";
import DatePicker, { registerLocale } from "react-datepicker";
import moment from "moment";
import Form from "react-bootstrap/Form";
import { getFormattedMessage, placeholderText } from "../sharedMethod";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { faCalendarAlt } from "@fortawesome/free-solid-svg-icons";
import { ar, de, enGB, es, fr, tr, vi, zhCN } from "date-fns/locale";
import { useIntl } from "react-intl";
import { useSelector } from "react-redux";
import {
    detectMatchingPreset,
    formatDateRangeDisplay,
    getReferenceMoment,
    resolvePresetDateRange,
} from "./dateRangePresets";

const DateRangePicker = (props) => {
    const { onDateSelector, isProfitReport, selectDate, serverToday } = props;
    const intl = useIntl();
    const refMoment = getReferenceMoment(serverToday);
    const initialMin = selectDate?.start_date
        ? moment(selectDate.start_date, dateFormat.NATIVE).toDate()
        : refMoment.clone().toDate();
    const initialMax = selectDate?.end_date
        ? moment(selectDate.end_date, dateFormat.NATIVE).toDate()
        : refMoment.clone().toDate();

    const [date, setDate] = useState(() => formatDateRangeDisplay(selectDate));
    const [selectedMinDate, setSelectedMinDate] = useState(initialMin);
    const [selectedMaxDate, setSelectedMaxDate] = useState(initialMax);
    const [popoverOpen, setPopoverOpen] = useState(false);
    const [applyButton, setApplyButton] = useState(false);
    const [childPopoverOpen, setChildPopoverOpen] = useState(false);
    const toggle = () => setPopoverOpen((prev) => !prev);
    const toggleChild = () => setChildPopoverOpen((prev) => !prev);

    const [language, setLanguage] = useState(enGB);
    const [languageCode, setLanguageCode] = useState("enGB");

    const updatedLanguage = localStorage.getItem(Tokens.UPDATED_LANGUAGE);
    const { selectedLanguage } = useSelector((state) => state);
    const messages = updatedLanguage ? updatedLanguage : selectedLanguage;

    useEffect(() => {
        if (messages === "en") {
            setLanguage(enGB);
            setLanguageCode("enGB");
        } else if (messages === "sp") {
            setLanguage(es);
            setLanguageCode("es");
        } else if (messages === "gr") {
            setLanguage(de);
            setLanguageCode("de");
        } else if (messages === "fr") {
            setLanguage(fr);
            setLanguageCode("fr");
        } else if (messages === "ar") {
            setLanguage(ar);
            setLanguageCode("ar");
        } else if (messages === "tr") {
            setLanguage(tr);
            setLanguageCode("tr");
        } else if (messages === "vi") {
            setLanguage(vi);
            setLanguageCode("vi");
        } else if (messages === "cn") {
            setLanguage(zhCN);
            setLanguageCode("zhCN");
        }
    }, [messages]);

    registerLocale(language, languageCode);

    const [dateColor, setDateColor] = useState(() => {
        const matched = detectMatchingPreset(selectDate, serverToday);
        return matched || (isProfitReport ? dateLabelSelector.THIS_MONTH : "");
    });

    useEffect(() => {
        if (!popoverOpen) return undefined;
        const close = (e) => {
            if (e.keyCode === 27 || e.key === "Escape") {
                setPopoverOpen(false);
                setChildPopoverOpen(false);
            }
        };
        window.addEventListener("keydown", close);
        return () => window.removeEventListener("keydown", close);
    }, [popoverOpen]);

    useEffect(() => {
        if (!popoverOpen) return undefined;
        const handleClick = (e) => {
            if (e.target && e.target.className === "custom-overlay") {
                setPopoverOpen(false);
                setChildPopoverOpen(false);
            }
        };
        window.addEventListener("click", handleClick);
        return () => window.removeEventListener("click", handleClick);
    }, [popoverOpen]);

    // Sync input display & highlighted preset whenever controlled selectDate changes
    useEffect(() => {
        if (selectDate?.start_date && selectDate?.end_date) {
            const formatted = formatDateRangeDisplay(selectDate);
            setDate(formatted);
            const matched = detectMatchingPreset(selectDate, serverToday);
            setDateColor(matched || dateLabelSelector.CUSTOM);
            setApplyButton(matched === dateLabelSelector.CUSTOM);
            const minD = moment(selectDate.start_date, dateFormat.NATIVE, true);
            const maxD = moment(selectDate.end_date, dateFormat.NATIVE, true);
            if (minD.isValid()) setSelectedMinDate(minD.toDate());
            if (maxD.isValid()) setSelectedMaxDate(maxD.toDate());
        } else if (isProfitReport) {
            const fallbackRange = resolvePresetDateRange(dateLabelSelector.THIS_MONTH, serverToday);
            setDate(formatDateRangeDisplay(fallbackRange));
            setDateColor(dateLabelSelector.THIS_MONTH);
        }
    }, [selectDate?.start_date, selectDate?.end_date, isProfitReport, serverToday]);

    const onClickCustomRange = () => {
        setApplyButton(true);
        setDateColor(dateLabelSelector.CUSTOM);
    };

    const onSelectDate = (type) => {
        if (type === dateLabelSelector.CLEAN) {
            setDate("");
            onDateSelector({ type: dateLabelSelector.CLEAN, params: "" });
            setDateColor("clear");
            setPopoverOpen(false);
            setChildPopoverOpen(false);
            const fallbackRange = resolvePresetDateRange(dateLabelSelector.TODAY, serverToday);
            setSelectedMinDate(moment(fallbackRange.start_date, dateFormat.NATIVE).toDate());
            setSelectedMaxDate(moment(fallbackRange.end_date, dateFormat.NATIVE).toDate());
            setApplyButton(false);
            return;
        }

        if (type === dateLabelSelector.CUSTOM) {
            const start = moment(selectedMinDate).locale("en").format(dateFormat.NATIVE);
            const end = moment(selectedMaxDate).locale("en").format(dateFormat.NATIVE);
            const customParams = {
                type: dateLabelSelector.CUSTOM,
                params: { start_date: start, end_date: end },
            };
            setDate(formatDateRangeDisplay(customParams.params));
            onDateSelector(customParams);
            setDateColor(dateLabelSelector.CUSTOM);
            setPopoverOpen(false);
            setChildPopoverOpen(false);
            return;
        }

        const resolved = resolvePresetDateRange(type, serverToday);
        if (resolved?.start_date && resolved?.end_date) {
            setDate(formatDateRangeDisplay(resolved));
            onDateSelector({ type, params: resolved });
            setDateColor(type);
            setApplyButton(false);
            setPopoverOpen(false);
            setChildPopoverOpen(false);
            return;
        }

        onDateSelector();
    };

    const onSelectMinDate = (nextDate) => {
        setSelectedMinDate(nextDate);
        if (nextDate && selectedMaxDate && moment(nextDate).isAfter(moment(selectedMaxDate))) {
            setSelectedMaxDate(nextDate);
        }
    };

    const onSelectMaxDate = (nextDate) => {
        setSelectedMaxDate(nextDate);
    };

    const onDatepickerRef = (el) => {
        if (el && el.input) {
            el.input.readOnly = true;
            el.input.cursor = "pointer";
        }
    };

    return (
        <div className="text-end me-sm-3 custom-dateRange-picker mb-md-2 mb-0 w-100 mb-sm-0 order-0 order-sm-1 mb-3 mb-sm-0">
            <div id="Popover1">
                <Form.Group className="position-relative" controlId="formBasicDate">
                    <Form.Control
                        type="search"
                        name="date"
                        aria-label={placeholderText("date-picker.filter.placeholder.label")}
                        data-testid="date-range-picker-input"
                        className="form-control pe-10 date-input font-weight-normal"
                        placeholder={placeholderText("date-picker.filter.placeholder.label")}
                        readOnly={true}
                        onFocus={dateColor === dateLabelSelector.CUSTOM ? () => setPopoverOpen(true) : null}
                        value={date || ""}
                    />
                    <FontAwesomeIcon icon={faCalendarAlt} className="input-icon" />
                </Form.Group>
            </div>
            <div className={`${popoverOpen === true ? "custom-overlay" : ""}`}>
                <Popover
                    trigger="click"
                    placement="bottom"
                    isOpen={popoverOpen}
                    target="Popover1"
                    toggle={toggle}
                >
                    <PopoverBody className="date-picker-popover">
                        <ListGroup>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.TODAY ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.TODAY)}
                                data-testid="date-preset-today"
                            >
                                {getFormattedMessage("date-picker.filter.today.label")}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.YESTERDAY ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.YESTERDAY)}
                                data-testid="date-preset-yesterday"
                            >
                                {intl.formatMessage({
                                    id: "date-picker.filter.yesterday.label",
                                    defaultMessage: "Yesterday",
                                })}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.THIS_WEEK ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.THIS_WEEK)}
                                data-testid="date-preset-this_week"
                            >
                                {getFormattedMessage("date-picker.filter.this-week.label")}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.LAST_WEEK ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.LAST_WEEK)}
                                data-testid="date-preset-last_week"
                            >
                                {getFormattedMessage("date-picker.filter.last-week.label")}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.THIS_MONTH ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.THIS_MONTH)}
                                data-testid="date-preset-this_month"
                            >
                                {getFormattedMessage("date-picker.filter.this-month.label")}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.LAST_MONTH ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.LAST_MONTH)}
                                data-testid="date-preset-last_month"
                            >
                                {getFormattedMessage("date-picker.filter.last-month.label")}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.THIS_YEAR ? "bg-primary text-white" : null} border-0 rounded`}
                                onClick={() => onSelectDate(dateLabelSelector.THIS_YEAR)}
                                data-testid="date-preset-this_year"
                            >
                                {intl.formatMessage({
                                    id: "date-picker.filter.this-year.label",
                                    defaultMessage: "This Year",
                                })}
                            </ListGroupItem>
                            <ListGroupItem
                                className={`${dateColor === dateLabelSelector.CUSTOM ? "bg-primary text-white" : null} border-0 rounded`}
                            >
                                <span id="Popover2" onClick={() => onClickCustomRange()}>
                                    {getFormattedMessage("date-picker.filter.Custom-Range.label")}
                                </span>
                                <Popover
                                    trigger="legacy"
                                    placement="left"
                                    className="date-picker__child-popover"
                                    isOpen={childPopoverOpen}
                                    target="Popover2"
                                    toggle={toggleChild}
                                >
                                    <PopoverBody>
                                        <Row>
                                            <Col md={6} xs={12}>
                                                <div className="datepicker mb-4 mb-lg-0 p-0">
                                                    <DatePicker
                                                        locale={language}
                                                        wrapperClassName="w-100"
                                                        className="datepicker__custom-datepicker px-3"
                                                        name="date"
                                                        selected={selectedMinDate}
                                                        dateFormat="yyyy/MM/dd"
                                                        startOpen={false}
                                                        onChange={(d) => onSelectMinDate(d)}
                                                        ref={(el) => onDatepickerRef(el)}
                                                    />
                                                </div>
                                            </Col>
                                            <Col md={6} xs={12}>
                                                <div className="datepicker p-0">
                                                    <DatePicker
                                                        locale={language}
                                                        wrapperClassName="w-100"
                                                        className="datepicker__custom-datepicker px-3"
                                                        name="date"
                                                        selected={selectedMaxDate}
                                                        dateFormat="yyyy/MM/dd"
                                                        startOpen={false}
                                                        onChange={(d) => onSelectMaxDate(d)}
                                                        minDate={selectedMinDate}
                                                        ref={(el) => onDatepickerRef(el)}
                                                    />
                                                </div>
                                            </Col>
                                        </Row>
                                    </PopoverBody>
                                </Popover>
                            </ListGroupItem>
                            <div className="mt-3 text-center d-flex flex-row pl-4 align-items-center">
                                {applyButton ? (
                                    <button
                                        type="button"
                                        className="btn btn-primary text-white me-3"
                                        disabled={!childPopoverOpen}
                                        onClick={() => onSelectDate(dateLabelSelector.CUSTOM)}
                                    >
                                        {getFormattedMessage("date-picker.filter.apply.label")}
                                    </button>
                                ) : null}
                                <button
                                    type="button"
                                    className={`${applyButton ? "ml-3" : "" || dateColor === "clear" ? "btn-secondary" : null} btn btn-secondary`}
                                    onClick={() => onSelectDate(dateLabelSelector.CLEAN)}
                                >
                                    {getFormattedMessage("reset.title")}
                                </button>
                            </div>
                        </ListGroup>
                    </PopoverBody>
                </Popover>
            </div>
        </div>
    );
};

DateRangePicker.propTypes = {
    filterKey: PropTypes.object,
    options: PropTypes.array,
    filterKeyName: PropTypes.string,
    initialize: PropTypes.func,
    handleFilter: PropTypes.func,
    change: PropTypes.func,
    onDateSelector: PropTypes.func,
    selectDate: PropTypes.object,
    isProfitReport: PropTypes.bool,
    serverToday: PropTypes.string,
};

export default DateRangePicker;
