import React, {useState, useEffect} from 'react';
import PropTypes from 'prop-types';
import {Col, ListGroup, ListGroupItem, Popover, PopoverBody, Row} from 'reactstrap';
import {dateLabelSelector, Tokens} from '../../constants';
import DatePicker, {registerLocale} from 'react-datepicker';
import moment from 'moment';
import {dateFormat} from '../../constants';
import Form from 'react-bootstrap/Form';
import {getFormattedMessage, placeholderText} from '../sharedMethod';
import {FontAwesomeIcon} from '@fortawesome/react-fontawesome';
import {faCalendarAlt} from '@fortawesome/free-solid-svg-icons';
import {ar, de, enGB, es, fr, tr, vi, zhCN} from "date-fns/locale";
import {useIntl} from "react-intl";
import {useSelector} from "react-redux";

const DateRangePicker = ( props ) => {
    const {onDateSelector, isProfitReport} = props;
    const intl = useIntl();
    const [date, setDate] = useState();
    const [selectedMinDate, setSelectedMinDate] = useState( moment().locale("en").startOf( 'month' ).toDate() );
    const [selectedMaxDate, setSelectedMaxDate] = useState( moment().locale("en").endOf( 'month' ).toDate() );
    const [popoverOpen, setPopoverOpen] = useState( false );
    const [applyButton, setApplyButton] = useState( false );
    const [childPopoverOpen, setChildPopoverOpen] = useState( false );
    const toggle = () => setPopoverOpen( true );
    const toggleChild = () => setChildPopoverOpen( !childPopoverOpen );
    const today = moment().locale("en").format( dateFormat.NATIVE );
    const yesterday = moment().locale("en").subtract( 1, 'days' ).format( dateFormat.NATIVE );
    const nextWeek = moment().locale("en").startOf( 'week' ).format( dateFormat.NATIVE );
    const lastWeek = moment().locale("en").subtract( 1, 'week' ).startOf( 'isoWeek' ).format( dateFormat.NATIVE );
    const startMonth = moment().locale("en").startOf( 'month' ).format( dateFormat.NATIVE );
    const nextMonth = moment().locale("en").endOf( 'month' ).format( dateFormat.NATIVE );
    const startOfLastMonth = moment().locale("en").subtract( 1, 'months' ).startOf( 'month' ).format( dateFormat.NATIVE );
    const endOfLastMonth = moment().locale("en").subtract( 1, 'months' ).endOf( 'month' ).format( dateFormat.NATIVE );
    const startYear = moment().locale("en").startOf( 'year' ).format( dateFormat.NATIVE );
    const interStartMediateDate = moment( selectedMinDate ).locale("en").format( dateFormat.NATIVE );
    const interMediateEndDate = moment( selectedMaxDate ).locale("en").format( dateFormat.NATIVE );
    const inputToady = moment().locale("en").format( dateFormat.CHART_DATE );
    const inputYesterday = moment().locale("en").subtract( 1, 'days' ).format( dateFormat.CHART_DATE );
    const inputNextWeek = moment().locale("en").startOf( 'week' ).format( dateFormat.CHART_DATE );
    const inputLastWeek = moment().locale("en").subtract( 1, 'week' ).startOf( 'isoWeek' ).format( dateFormat.CHART_DATE );
    const inputStartMonth = moment().locale("en").startOf( 'month' ).format( dateFormat.CHART_DATE );
    const inputNextMonth = moment().locale("en").endOf( 'month' ).format( dateFormat.CHART_DATE );
    const inputStartOfLastMonth = moment().locale("en").subtract( 1, 'months' ).startOf( 'month' ).format( dateFormat.CHART_DATE );
    const inputEndOfLastMonth = moment().locale("en").subtract( 1, 'months' ).endOf( 'month' ).format( dateFormat.CHART_DATE );
    const inputStartYear = moment().locale("en").startOf( 'year' ).format( dateFormat.CHART_DATE );
    const inputInterStartMediateDate = moment( selectedMinDate ).format( dateFormat.CHART_DATE );
    const inputInterMediateEndDate = moment( selectedMaxDate ).format( dateFormat.CHART_DATE );
    const [language, setLanguage] = useState( enGB );
    const [languageCode, setLanguageCode] = useState( "enGB" );

    const updatedLanguage = localStorage.getItem( Tokens.UPDATED_LANGUAGE )
    const {selectedLanguage} = useSelector( state => state )
    const messages = updatedLanguage ? updatedLanguage : selectedLanguage;

    useEffect( () => {
        if ( messages === "en" ) {
            setLanguage( enGB )
            setLanguageCode( "enGB" )
        } else if ( messages === "sp" ) {
            setLanguage( es )
            setLanguageCode( "es" )
        } else if ( messages === "gr" ) {
            setLanguage( de )
            setLanguageCode( "de" )
        } else if ( messages === "fr" ) {
            setLanguage( fr )
            setLanguageCode( "fr" )
        } else if ( messages === "ar" ) {
            setLanguage( ar )
            setLanguageCode( "ar" )
        } else if ( messages === "tr" ) {
            setLanguage( tr )
            setLanguageCode( "tr" )
        } else if ( messages === "vi" ) {
            setLanguage( vi )
            setLanguageCode( "vi" )
        } else if ( messages === "cn" ) {
            setLanguage( zhCN )
            setLanguageCode( "zhCN" )
        }
    }, [messages] )

    registerLocale( language, languageCode );

    const cleanParams = {
        type: dateLabelSelector.CLEAN,
        params: ''
    };

    const todayParams = {
        type: dateLabelSelector.TODAY,
        params: {start_date: today, end_date: today}
    };

    const yesterdayParams = {
        type: dateLabelSelector.YESTERDAY,
        params: {start_date: yesterday, end_date: yesterday}
    };

    const currentWeekParams = {
        type: dateLabelSelector.THIS_WEEK,
        params: {start_date: nextWeek, end_date: today}
    };

    const lastWeekParams = {
        type: dateLabelSelector.LAST_WEEK,
        params: {start_date: lastWeek, end_date: nextWeek}
    };

    const currentMonthParams = {
        type: dateLabelSelector.THIS_MONTH,
        params: {start_date: startMonth, end_date: nextMonth}
    };

    const lastMonthParams = {
        type: dateLabelSelector.LAST_MONTH,
        params: {start_date: startOfLastMonth, end_date: endOfLastMonth}
    };

    const thisYearParams = {
        type: dateLabelSelector.THIS_YEAR,
        params: {start_date: startYear, end_date: today}
    };

    const interMediateParams = {
        type: dateLabelSelector.CUSTOM,
        params: {start_date: interStartMediateDate, end_date: interMediateEndDate}
    };

    const [dateColor, setDateColor] = useState( {
        clear: '', today: '', yesterday: '', this_week: '', last_week: '', this_month: '', last_month: '', this_year: '', custom: ''
    } );

    useEffect( () => {
        const close = ( e ) => {
            if ( e.keyCode === 27 ) {
                return setPopoverOpen( false );
            }
            window.removeEventListener( 'keydown', close )
        }
        if ( popoverOpen === true ) {
            window.addEventListener( 'keydown', close )
        }
    }, [popoverOpen] );

    useEffect( () => {
        const handleClick = ( e ) => {
            if ( e.target && e.target.className === 'custom-overlay' ) {
                return setPopoverOpen( false );
            }
        }
        if ( popoverOpen === true ) {
            window.addEventListener( 'click', handleClick );
        }
    }, [popoverOpen] );

    const onClickCustomRange = () => {
        setApplyButton( true );
        setDateColor( 'custom' )
    };

    const onSelectDate = ( type ) => {
        switch ( type ) {
            case dateLabelSelector.CLEAN:
                setDate( '' );
                onDateSelector( cleanParams );
                setDateColor( 'clear' );
                setPopoverOpen( false );
                setSelectedMinDate( moment().locale("en").startOf( 'month' ).toDate() );
                setSelectedMaxDate( moment().locale("en").endOf( 'month' ).toDate() )
                setApplyButton( false )
                break;
            case dateLabelSelector.TODAY:
                setDate( inputToady + '-' + inputToady );
                onDateSelector( todayParams );
                setDateColor( 'today' );
                setPopoverOpen( false )
                break;
            case dateLabelSelector.YESTERDAY:
                setDate( inputYesterday + '-' + inputYesterday );
                onDateSelector( yesterdayParams );
                setDateColor( 'yesterday' );
                setPopoverOpen( false )
                break;
            case dateLabelSelector.THIS_WEEK:
                setDate( inputNextWeek + '-' + inputToady );
                onDateSelector( currentWeekParams );
                setDateColor( 'this_week' )
                setPopoverOpen( false )
                break;
            case dateLabelSelector.LAST_WEEK:
                setDate( inputLastWeek + '-' + inputNextWeek );
                onDateSelector( lastWeekParams );
                setDateColor( 'last_week' )
                setPopoverOpen( false )
                break;
            case dateLabelSelector.THIS_MONTH:
                setDate( inputStartMonth + '-' + inputNextMonth );
                onDateSelector( currentMonthParams );
                setDateColor( 'this_month' )
                setPopoverOpen( false )
                break;
            case dateLabelSelector.LAST_MONTH:
                setDate( inputStartOfLastMonth + '-' + inputEndOfLastMonth );
                onDateSelector( lastMonthParams );
                setDateColor( 'last_month' )
                setPopoverOpen( false )
                break;
            case dateLabelSelector.THIS_YEAR:
                setDate( inputStartYear + '-' + inputToady );
                onDateSelector( thisYearParams );
                setDateColor( 'this_year' )
                setPopoverOpen( false )
                break;
            case dateLabelSelector.CUSTOM:
                setDate( inputInterStartMediateDate + '-' + inputInterMediateEndDate );
                onDateSelector( interMediateParams );
                setPopoverOpen( false )
                break;
            default:
                onDateSelector();
                break;
        }
    };

    const onSelectMinDate = ( date ) => {
        setSelectedMinDate( date );
    };

    const onSelectMaxDate = ( date ) => {
        setSelectedMaxDate( date );
    };

    useEffect( () => {
        if ( isProfitReport ) {
            setDate( inputStartMonth + '-' + inputNextMonth );
            setDateColor( 'this_month' )
        }
    }, [isProfitReport] )

    const onDatepickerRef = ( el ) => {if ( el && el.input ) {el.input.readOnly = true; el.input.cursor = 'pointer'} }

    return (
        <div className='text-end me-sm-3 custom-dateRange-picker mb-md-2 mb-0 w-100 mb-sm-0 order-0 order-sm-1 mb-3 mb-sm-0'>
            <div id='Popover1'>
                <Form.Group className='position-relative' controlId='formBasicDate'>
                    <Form.Control type='search' name='date'
                        className='form-control pe-10 date-input font-weight-normal'
                        placeholder={placeholderText( 'date-picker.filter.placeholder.label' )} readOnly={true}
                        onFocus={dateColor === 'custom' ? () => setPopoverOpen( true ) : null}
                        value={date}
                    />
                    <FontAwesomeIcon icon={faCalendarAlt} className='input-icon' />
                </Form.Group>
            </div>
            <div className={`${popoverOpen === true ? 'custom-overlay' : ''}`}>
                <Popover trigger='click' placement='bottom' isOpen={popoverOpen}
                    target='Popover1' toggle={toggle} >
                    <PopoverBody className='date-picker-popover'>
                        <ListGroup>
                            <ListGroupItem className={`${dateColor === 'today' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.TODAY )}>
                                {getFormattedMessage( 'date-picker.filter.today.label' )}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'yesterday' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.YESTERDAY )}>
                                {intl.formatMessage({ id: 'date-picker.filter.yesterday.label', defaultMessage: 'Yesterday' })}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'this_week' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.THIS_WEEK )}>
                                {getFormattedMessage( 'date-picker.filter.this-week.label' )}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'last_week' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.LAST_WEEK )}>
                                {getFormattedMessage( 'date-picker.filter.last-week.label' )}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'this_month' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.THIS_MONTH )}>
                                {getFormattedMessage( 'date-picker.filter.this-month.label' )}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'last_month' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.LAST_MONTH )}>
                                {getFormattedMessage( 'date-picker.filter.last-month.label' )}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'this_year' ? 'bg-primary text-white' : null} border-0 rounded`}
                                onClick={() => onSelectDate( dateLabelSelector.THIS_YEAR )}>
                                {intl.formatMessage({ id: 'date-picker.filter.this-year.label', defaultMessage: 'This Year' })}
                            </ListGroupItem>
                            <ListGroupItem className={`${dateColor === 'custom' ? 'bg-primary text-white' : null} border-0 rounded`}    >
                                <span id='Popover2' onClick={() => onClickCustomRange()}>
                                    {getFormattedMessage( 'date-picker.filter.Custom-Range.label' )}
                                </span>
                                <Popover trigger='legacy' placement='left' className='date-picker__child-popover'
                                    isOpen={childPopoverOpen} target='Popover2' toggle={toggleChild} >
                                    <PopoverBody>
                                        <Row>
                                            <Col md={6} xs={12}>
                                                <div className='datepicker mb-4 mb-lg-0 p-0'>
                                                    <DatePicker locale={language} wrapperClassName='w-100' className='datepicker__custom-datepicker px-3' name='date'
                                                        selected={selectedMinDate} dateFormat='yyyy/MM/dd' startOpen={false}
                                                        onChange={( date ) => onSelectMinDate( date )} ref={el => onDatepickerRef( el )}
                                                    />
                                                </div>

                                            </Col>
                                            <Col md={6} xs={12}>
                                                <div className='datepicker p-0'>
                                                    <DatePicker locale={language} wrapperClassName='w-100' className='datepicker__custom-datepicker px-3' name='date'
                                                        selected={selectedMaxDate} dateFormat='yyyy/MM/dd' startOpen={false}
                                                        onChange={( date ) => onSelectMaxDate( date )} minDate={selectedMinDate} ref={el => onDatepickerRef( el )}
                                                    />
                                                </div>
                                            </Col>
                                        </Row>
                                    </PopoverBody>
                                </Popover>
                            </ListGroupItem>
                            <div className='mt-3 text-center d-flex flex-row pl-4 align-items-center'>
                                {
                                    applyButton ?
                                        <button className='btn btn-primary text-white me-3' disabled={!childPopoverOpen}
                                            onClick={() => onSelectDate( dateLabelSelector.CUSTOM )}>
                                            {getFormattedMessage( 'date-picker.filter.apply.label' )}
                                        </button> : null
                                }
                                <button className={`${applyButton ? 'ml-3' : '' || dateColor === 'clear' ? 'btn-secondary' : null} btn btn-secondary`}
                                    onClick={() => onSelectDate( dateLabelSelector.CLEAN )}>
                                    {getFormattedMessage( 'reset.title' )}
                                </button>
                            </div>
                        </ListGroup>
                    </PopoverBody>
                </Popover>
            </div>
        </div>
    )
};

DateRangePicker.propTypes = {
    filterKey: PropTypes.object,
    options: PropTypes.array,
    filterKeyName: PropTypes.string,
    initialize: PropTypes.func,
    handleFilter: PropTypes.func,
    change: PropTypes.func,
};

export default DateRangePicker;
