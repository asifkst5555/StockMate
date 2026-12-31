"use strict";
(self["webpackChunk"] = self["webpackChunk"] || []).push([["subscription-portal"],{

/***/ "./resources/pos/src/components/PaymentVerify/PaymentFailed.jsx":
/*!**********************************************************************!*\
  !*** ./resources/pos/src/components/PaymentVerify/PaymentFailed.jsx ***!
  \**********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router-dom/index.js");
/* harmony import */ var _assets_images_paymentFailed_png__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../assets/images/paymentFailed.png */ "./resources/pos/src/assets/images/paymentFailed.png");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }








var PaymentFailed = function PaymentFailed() {
  var location = (0,react_router_dom__WEBPACK_IMPORTED_MODULE_4__.useLocation)();
  var navigate = (0,react_router_dom__WEBPACK_IMPORTED_MODULE_4__.useNavigate)();
  var searchParams = new URLSearchParams(location.search);
  var status = searchParams.get("status");

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(JSON.parse(localStorage.getItem("redirectSeconds")) || 10),
      _useState2 = _slicedToArray(_useState, 2),
      redirectSeconds = _useState2[0],
      setRedirectSeconds = _useState2[1];

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    if (status === null || status === "" || JSON.parse(status) !== false) {
      navigate("/user/manage-subscription/portal");
    }
  }, []);
  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    var redirectInterval;

    if (redirectSeconds >= 0) {
      localStorage.setItem("redirectSeconds", JSON.stringify(redirectSeconds));
      redirectInterval = setInterval(function () {
        setRedirectSeconds(function (prev) {
          return prev - 1;
        });
      }, 1000);
    } else {
      redirectInterval && clearInterval(redirectInterval);
      localStorage.removeItem("redirectSeconds");
      navigate("/user/manage-subscription/portal");
    }

    return function () {
      return redirectInterval && clearInterval(redirectInterval);
    };
  }, [redirectSeconds]);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
    className: "d-flex align-items-center justify-content-center h-100 bg-white",
    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "container",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
        className: "row justify-content-center",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
          className: "col-md-6",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
                className: "text-center",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("img", {
                  src: _assets_images_paymentFailed_png__WEBPACK_IMPORTED_MODULE_1__["default"],
                  alt: "paymentFailed",
                  className: "img-fluid"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("h1", {
                  children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("payment-unsuccessul.title")
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_5__.Link, {
                  to: "/user/manage-subscription/portal",
                  onClick: function onClick() {
                    return localStorage.removeItem("redirectSeconds");
                  },
                  className: "btn btn-danger",
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("try-again.title")
                  })
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("p", {
                  className: "mt-3 text-muted",
                  children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("redirect-dashboard-message.title"), " ", redirectSeconds, " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("seconds.title")]
                })]
              })
            })
          })
        })
      })
    })
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (PaymentFailed);

/***/ }),

/***/ "./resources/pos/src/components/PaymentVerify/PaymentSuccess.jsx":
/*!***********************************************************************!*\
  !*** ./resources/pos/src/components/PaymentVerify/PaymentSuccess.jsx ***!
  \***********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router-dom/index.js");
/* harmony import */ var _assets_images_paymentSuccessful_png__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../assets/images/paymentSuccessful.png */ "./resources/pos/src/assets/images/paymentSuccessful.png");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }








var PaymentSuccess = function PaymentSuccess() {
  var location = (0,react_router_dom__WEBPACK_IMPORTED_MODULE_4__.useLocation)();
  var navigate = (0,react_router_dom__WEBPACK_IMPORTED_MODULE_4__.useNavigate)();
  var searchParams = new URLSearchParams(location.search);
  var status = searchParams.get("status");

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(JSON.parse(localStorage.getItem("redirectSeconds")) || 10),
      _useState2 = _slicedToArray(_useState, 2),
      redirectSeconds = _useState2[0],
      setRedirectSeconds = _useState2[1];

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    if (status === null || status === "" || JSON.parse(status) !== true) {
      navigate("/user/dashboard");
    }
  }, []);
  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    var redirectInterval;

    if (redirectSeconds >= 0) {
      localStorage.setItem("redirectSeconds", JSON.stringify(redirectSeconds));
      redirectInterval = setInterval(function () {
        setRedirectSeconds(function (prev) {
          return prev - 1;
        });
      }, 1000);
    } else {
      redirectInterval && clearInterval(redirectInterval);
      localStorage.removeItem("redirectSeconds");
      navigate("/user/dashboard");
    }

    return function () {
      return redirectInterval && clearInterval(redirectInterval);
    };
  }, [redirectSeconds]);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
    className: "d-flex align-items-center justify-content-center h-100 bg-white",
    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
      className: "container",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
        className: "row justify-content-center",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
          className: "col-md-6",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
                className: "text-center",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("img", {
                  src: _assets_images_paymentSuccessful_png__WEBPACK_IMPORTED_MODULE_1__["default"],
                  alt: "paymentSuccessful",
                  className: "img-fluid"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("h1", {
                  children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("congratulations.title")
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_5__.Link, {
                  to: "/user/dashboard",
                  onClick: function onClick() {
                    return localStorage.removeItem("redirectSeconds");
                  },
                  className: "btn btn-primary",
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
                    className: "ms-2",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("goto-dashboard.title")
                  })
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("p", {
                  className: "mt-3 text-muted",
                  children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("redirect-dashboard-message.title"), " ", redirectSeconds, " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.getFormattedMessage)("seconds.title")]
                })]
              })
            })
          })
        })
      })
    })
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (PaymentSuccess);

/***/ }),

/***/ "./resources/pos/src/components/manage-subscription/ComparePlan.jsx":
/*!**************************************************************************!*\
  !*** ./resources/pos/src/components/manage-subscription/ComparePlan.jsx ***!
  \**************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var react_router__WEBPACK_IMPORTED_MODULE_14__ = __webpack_require__(/*! react-router */ "./node_modules/react-router/index.js");
/* harmony import */ var _assets_images_manual_svg__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../assets/images/manual.svg */ "./resources/pos/src/assets/images/manual.svg");
/* harmony import */ var _assets_images_paypal_svg__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ../../assets/images/paypal.svg */ "./resources/pos/src/assets/images/paypal.svg");
/* harmony import */ var _assets_images_razorpay_svg__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ../../assets/images/razorpay.svg */ "./resources/pos/src/assets/images/razorpay.svg");
/* harmony import */ var _assets_images_paystack_svg__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ../../assets/images/paystack.svg */ "./resources/pos/src/assets/images/paystack.svg");
/* harmony import */ var _assets_images_stripe_svg__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ../../assets/images/stripe.svg */ "./resources/pos/src/assets/images/stripe.svg");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ../../constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! ../../shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var _shared_tab_title_TabTitle__WEBPACK_IMPORTED_MODULE_9__ = __webpack_require__(/*! ../../shared/tab-title/TabTitle */ "./resources/pos/src/shared/tab-title/TabTitle.js");
/* harmony import */ var _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__ = __webpack_require__(/*! ../../store/action/plansAction */ "./resources/pos/src/store/action/plansAction.js");
/* harmony import */ var _MasterLayout__WEBPACK_IMPORTED_MODULE_11__ = __webpack_require__(/*! ../MasterLayout */ "./resources/pos/src/components/MasterLayout.js");
/* harmony import */ var react_razorpay__WEBPACK_IMPORTED_MODULE_12__ = __webpack_require__(/*! react-razorpay */ "./node_modules/react-razorpay/dist/index.js");
/* harmony import */ var react_razorpay__WEBPACK_IMPORTED_MODULE_12___default = /*#__PURE__*/__webpack_require__.n(react_razorpay__WEBPACK_IMPORTED_MODULE_12__);
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function ownKeys(object, enumerableOnly) { var keys = Object.keys(object); if (Object.getOwnPropertySymbols) { var symbols = Object.getOwnPropertySymbols(object); enumerableOnly && (symbols = symbols.filter(function (sym) { return Object.getOwnPropertyDescriptor(object, sym).enumerable; })), keys.push.apply(keys, symbols); } return keys; }

function _objectSpread(target) { for (var i = 1; i < arguments.length; i++) { var source = null != arguments[i] ? arguments[i] : {}; i % 2 ? ownKeys(Object(source), !0).forEach(function (key) { _defineProperty(target, key, source[key]); }) : Object.getOwnPropertyDescriptors ? Object.defineProperties(target, Object.getOwnPropertyDescriptors(source)) : ownKeys(Object(source)).forEach(function (key) { Object.defineProperty(target, key, Object.getOwnPropertyDescriptor(source, key)); }); } return target; }

function _defineProperty(obj, key, value) { if (key in obj) { Object.defineProperty(obj, key, { value: value, enumerable: true, configurable: true, writable: true }); } else { obj[key] = value; } return obj; }

function _toConsumableArray(arr) { return _arrayWithoutHoles(arr) || _iterableToArray(arr) || _unsupportedIterableToArray(arr) || _nonIterableSpread(); }

function _nonIterableSpread() { throw new TypeError("Invalid attempt to spread non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _iterableToArray(iter) { if (typeof Symbol !== "undefined" && iter[Symbol.iterator] != null || iter["@@iterator"] != null) return Array.from(iter); }

function _arrayWithoutHoles(arr) { if (Array.isArray(arr)) return _arrayLikeToArray(arr); }

function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }


















var ComparePlan = function ComparePlan(props) {
  var _userPlans$comparePla11, _userPlans$comparePla12, _userPlans$comparePla13, _userPlans$comparePla14, _userPlans$comparePla15, _userPlans$comparePla16, _userPlans$comparePla17, _userPlans$comparePla18, _userPlans$comparePla19, _userPlans$comparePla20, _userPlans$comparePla21, _userPlans$comparePla22, _userPlans$comparePla23, _userPlans$comparePla24, _userPlans$comparePla25, _userPlans$comparePla26, _userPlans$comparePla27, _userPlans$comparePla28, _userPlans$comparePla29, _userPlans$comparePla30, _userPlans$comparePla31, _userPlans$comparePla32, _userPlans$comparePla33, _userPlans$comparePla34, _userPlans$comparePla35, _userPlans$comparePla36, _userPlans$comparePla37, _userPlans$comparePla38, _userPlans$comparePla39, _userPlans$comparePla40, _userPlans$comparePla41, _userPlans$comparePla42, _userPlans$comparePla43, _userPlans$comparePla44, _userPlans$comparePla45, _userPlans$comparePla46, _userPlans$comparePla47, _userPlans$comparePla48, _userPlans$comparePla49, _userPlans$comparePla50, _userPlans$comparePla51, _userPlans$comparePla52, _userPlans$comparePla53, _userPlans$comparePla54, _userPlans$comparePla55, _userPlans$comparePla56, _userPlans$comparePla57, _userPlans$comparePla58, _userPlans$comparePla59, _userPlans$comparePla60, _userPlans$comparePla61, _userPlans$comparePla62, _userPlans$comparePla63, _userPlans$comparePla64, _userPlans$comparePla65, _userPlans$comparePla66, _userPlans$comparePla67, _userPlans$comparePla68, _userPlans$comparePla69, _userPlans$paymentMet, _userPlans$paymentMet2, _userPlans$paymentMet3, _userPlans$paymentMet4, _userPlans$paymentMet5, _userPlans$paymentMet6, _userPlans$paymentMet7, _userPlans$paymentMet8, _userPlans$paymentMet9, _userPlans$paymentMet10, _userPlans$paymentMet11, _userPlans$comparePla70, _userPlans$comparePla71, _userPlans$comparePla72, _userPlans$comparePla73, _userPlans$comparePla74, _userPlans$comparePla75;

  var fetchPaymentMethods = props.fetchPaymentMethods,
      userPlans = props.userPlans,
      comparePlans = props.comparePlans,
      createSubscription = props.createSubscription,
      handlePaypalPayment = props.handlePaypalPayment,
      handleStripePayment = props.handleStripePayment,
      handleRazorPayPayment = props.handleRazorPayPayment,
      handlePayStackPayment = props.handlePayStackPayment,
      stores = props.stores;

  var _useParams = (0,react_router__WEBPACK_IMPORTED_MODULE_14__.useParams)(),
      id = _useParams.id;

  var navigate = (0,react_router__WEBPACK_IMPORTED_MODULE_14__.useNavigate)();

  var _useRazorpay = (0,react_razorpay__WEBPACK_IMPORTED_MODULE_12__.useRazorpay)(),
      Razorpay = _useRazorpay.Razorpay;

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)([]),
      _useState2 = _slicedToArray(_useState, 2),
      selectStore = _useState2[0],
      setSelectStore = _useState2[1];

  var _useState3 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(""),
      _useState4 = _slicedToArray(_useState3, 2),
      manualNote = _useState4[0],
      setManualNote = _useState4[1];

  var _useState5 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(null),
      _useState6 = _slicedToArray(_useState5, 2),
      manualAttachment = _useState6[0],
      setManualAttachment = _useState6[1];

  var _useState7 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)({
    stores: ""
  }),
      _useState8 = _slicedToArray(_useState7, 2),
      errors = _useState8[0],
      setErrors = _useState8[1];

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    fetchPaymentMethods();
    comparePlans(id);
  }, []);
  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    if (stores.length > 0) {
      var activeStoreIds = stores.filter(function (store) {
        return store.attributes.active;
      }).map(function (store) {
        return store.id;
      });
      setSelectStore(activeStoreIds);
    }
  }, [stores]);

  var _useState9 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(null),
      _useState10 = _slicedToArray(_useState9, 2),
      selectedPaymentMethod = _useState10[0],
      setSelectedPaymentMethod = _useState10[1];

  var handleChanged = function handleChanged(event, store) {
    var checked = event.target.checked;

    var storeData = _toConsumableArray(selectStore);

    if (checked) {
      storeData.push(store.id);
    } else {
      storeData = storeData.filter(function (id) {
        return id !== store.id;
      });
    }

    setSelectStore(storeData);
  };

  var handleValidation = function handleValidation() {
    var _userPlans$comparePla, _userPlans$comparePla2;

    var errorss = {};
    var isValid = true;

    if ((userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla = userPlans.comparePlans) === null || _userPlans$comparePla === void 0 ? void 0 : (_userPlans$comparePla2 = _userPlans$comparePla.new_plan) === null || _userPlans$comparePla2 === void 0 ? void 0 : _userPlans$comparePla2.no_of_stores) < selectStore.length) {
      errorss["stores"] = (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("store.not.grater.validation.title");
      isValid = false;
    }

    setErrors(errorss);
    return isValid;
  };

  var handleSubscription = function handleSubscription() {
    var _current_plan$plan;

    var valid = handleValidation();
    if (!valid) return;

    var _ref = (userPlans === null || userPlans === void 0 ? void 0 : userPlans.comparePlans) || {},
        current_plan = _ref.current_plan,
        new_plan = _ref.new_plan;

    var activeStoresCount = stores === null || stores === void 0 ? void 0 : stores.filter(function (store) {
      return store.attributes.status == 1;
    }).length;
    var shouldIncludeStores = (current_plan === null || current_plan === void 0 ? void 0 : (_current_plan$plan = current_plan.plan) === null || _current_plan$plan === void 0 ? void 0 : _current_plan$plan.no_of_stores) > (new_plan === null || new_plan === void 0 ? void 0 : new_plan.no_of_stores) && (new_plan === null || new_plan === void 0 ? void 0 : new_plan.no_of_stores) < activeStoresCount;

    if (selectedPaymentMethod == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.STRIPE) {
      var _userPlans$comparePla3, _userPlans$comparePla4;

      handleStripePayment(_objectSpread({
        plan_id: id,
        amount: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla3 = userPlans.comparePlans) === null || _userPlans$comparePla3 === void 0 ? void 0 : (_userPlans$comparePla4 = _userPlans$comparePla3.new_plan) === null || _userPlans$comparePla4 === void 0 ? void 0 : _userPlans$comparePla4.payable_amount
      }, shouldIncludeStores && {
        stores: selectStore
      }));
      return;
    }

    if (selectedPaymentMethod == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.PAYPAL) {
      var _userPlans$comparePla5, _userPlans$comparePla6;

      handlePaypalPayment(_objectSpread({
        plan_id: id,
        amount: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla5 = userPlans.comparePlans) === null || _userPlans$comparePla5 === void 0 ? void 0 : (_userPlans$comparePla6 = _userPlans$comparePla5.new_plan) === null || _userPlans$comparePla6 === void 0 ? void 0 : _userPlans$comparePla6.payable_amount
      }, shouldIncludeStores && {
        stores: selectStore
      }));
      return;
    }

    if (selectedPaymentMethod == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.RAZORPAY) {
      var _userPlans$comparePla7, _userPlans$comparePla8;

      handleRazorPayPayment(_objectSpread({
        plan_id: id,
        amount: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla7 = userPlans.comparePlans) === null || _userPlans$comparePla7 === void 0 ? void 0 : (_userPlans$comparePla8 = _userPlans$comparePla7.new_plan) === null || _userPlans$comparePla8 === void 0 ? void 0 : _userPlans$comparePla8.payable_amount
      }, shouldIncludeStores && {
        stores: selectStore
      }), Razorpay);
      return;
    }

    if (selectedPaymentMethod == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.PAYSTACK) {
      var _userPlans$comparePla9, _userPlans$comparePla10;

      handlePayStackPayment(_objectSpread({
        plan_id: id,
        amount: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla9 = userPlans.comparePlans) === null || _userPlans$comparePla9 === void 0 ? void 0 : (_userPlans$comparePla10 = _userPlans$comparePla9.new_plan) === null || _userPlans$comparePla10 === void 0 ? void 0 : _userPlans$comparePla10.payable_amount
      }, shouldIncludeStores && {
        stores: selectStore
      }));
      return;
    }

    if (selectedPaymentMethod == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.MANUAL) {
      var formData = new FormData();
      formData.append("plan_id", id);
      formData.append("payment_type", _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.MANUAL);

      if (shouldIncludeStores) {
        formData.append("branches", JSON.stringify(selectStore));
      }

      if (manualNote) {
        formData.append("notes", manualNote);
      }

      if (manualAttachment) {
        formData.append("attachment", manualAttachment);
      }

      createSubscription(formData, navigate);
      return;
    }

    createSubscription(_objectSpread({
      plan_id: id,
      payment_type: _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.MANUAL
    }, shouldIncludeStores && {
      stores: selectStore
    }), navigate);
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)(_MasterLayout__WEBPACK_IMPORTED_MODULE_11__["default"], {
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)(_shared_tab_title_TabTitle__WEBPACK_IMPORTED_MODULE_9__["default"], {
      title: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.placeholderText)("compare-plan.title")
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
      className: "card",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
        className: "card-body",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
          className: "row gap-md-0 gap-3",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
            className: "col-md-6",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
              className: "card p-5 me-2 shadow rounded",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "card-header py-0 px-0",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h3", {
                  className: "align-items-start flex-column p-sm-5 p-0",
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fw-bolder text-primary fs-1 mb-1 me-0",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("user.current-plan.title")
                  })
                })
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                className: "px-4",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("number.of.stores.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla11 = userPlans.comparePlans) === null || _userPlans$comparePla11 === void 0 ? void 0 : (_userPlans$comparePla12 = _userPlans$comparePla11.current_plan) === null || _userPlans$comparePla12 === void 0 ? void 0 : (_userPlans$comparePla13 = _userPlans$comparePla12.plan) === null || _userPlans$comparePla13 === void 0 ? void 0 : _userPlans$comparePla13.no_of_stores
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("plan-name.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla14 = userPlans.comparePlans) === null || _userPlans$comparePla14 === void 0 ? void 0 : (_userPlans$comparePla15 = _userPlans$comparePla14.current_plan) === null || _userPlans$comparePla15 === void 0 ? void 0 : (_userPlans$comparePla16 = _userPlans$comparePla15.plan) === null || _userPlans$comparePla16 === void 0 ? void 0 : _userPlans$comparePla16.name
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-3 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.price.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 text-muted fw-bold mt-1",
                    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                      className: "mb-2 me-1",
                      children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla17 = userPlans.comparePlans) === null || _userPlans$comparePla17 === void 0 ? void 0 : (_userPlans$comparePla18 = _userPlans$comparePla17.current_plan) === null || _userPlans$comparePla18 === void 0 ? void 0 : _userPlans$comparePla18.currency_symbol
                    }), (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.formatAmount)(userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla19 = userPlans.comparePlans) === null || _userPlans$comparePla19 === void 0 ? void 0 : (_userPlans$comparePla20 = _userPlans$comparePla19.current_plan) === null || _userPlans$comparePla20 === void 0 ? void 0 : _userPlans$comparePla20.plan_amount)]
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.start.date.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla21 = userPlans.comparePlans) === null || _userPlans$comparePla21 === void 0 ? void 0 : (_userPlans$comparePla22 = _userPlans$comparePla21.current_plan) === null || _userPlans$comparePla22 === void 0 ? void 0 : _userPlans$comparePla22.start_date
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.end.date.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla23 = userPlans.comparePlans) === null || _userPlans$comparePla23 === void 0 ? void 0 : (_userPlans$comparePla24 = _userPlans$comparePla23.current_plan) === null || _userPlans$comparePla24 === void 0 ? void 0 : _userPlans$comparePla24.end_date
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.used.days.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla25 = userPlans.comparePlans) === null || _userPlans$comparePla25 === void 0 ? void 0 : (_userPlans$comparePla26 = _userPlans$comparePla25.current_plan) === null || _userPlans$comparePla26 === void 0 ? void 0 : _userPlans$comparePla26.used_days
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.remaining.days.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: [" ", userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla27 = userPlans.comparePlans) === null || _userPlans$comparePla27 === void 0 ? void 0 : (_userPlans$comparePla28 = _userPlans$comparePla27.current_plan) === null || _userPlans$comparePla28 === void 0 ? void 0 : _userPlans$comparePla28.remaining_days]
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.used.balance.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                      className: "mb-2 me-1",
                      children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla29 = userPlans.comparePlans) === null || _userPlans$comparePla29 === void 0 ? void 0 : (_userPlans$comparePla30 = _userPlans$comparePla29.current_plan) === null || _userPlans$comparePla30 === void 0 ? void 0 : _userPlans$comparePla30.currency_symbol
                    }), (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.formatAmount)(userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla31 = userPlans.comparePlans) === null || _userPlans$comparePla31 === void 0 ? void 0 : (_userPlans$comparePla32 = _userPlans$comparePla31.current_plan) === null || _userPlans$comparePla32 === void 0 ? void 0 : _userPlans$comparePla32.used_balance)]
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.remaining.balance.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                      className: "mb-2 me-1",
                      children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla33 = userPlans.comparePlans) === null || _userPlans$comparePla33 === void 0 ? void 0 : (_userPlans$comparePla34 = _userPlans$comparePla33.current_plan) === null || _userPlans$comparePla34 === void 0 ? void 0 : _userPlans$comparePla34.currency_symbol
                    }), (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.formatAmount)(userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla35 = userPlans.comparePlans) === null || _userPlans$comparePla35 === void 0 ? void 0 : (_userPlans$comparePla36 = _userPlans$comparePla35.current_plan) === null || _userPlans$comparePla36 === void 0 ? void 0 : _userPlans$comparePla36.remaining_balance)]
                  })]
                })]
              })]
            })
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
            className: "col-md-6",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
              className: "card h-100 p-5 me-2 shadow rounded",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "card-header py-0 px-0",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h3", {
                  className: "align-items-start flex-column p-sm-5 p-0",
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fw-bolder text-primary fs-1 mb-1 me-0",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("new.plan.title")
                  })
                })
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                className: "px-5 pb-5",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("number.of.stores.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla37 = userPlans.comparePlans) === null || _userPlans$comparePla37 === void 0 ? void 0 : (_userPlans$comparePla38 = _userPlans$comparePla37.new_plan) === null || _userPlans$comparePla38 === void 0 ? void 0 : _userPlans$comparePla38.no_of_stores
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("plan-name.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla39 = userPlans.comparePlans) === null || _userPlans$comparePla39 === void 0 ? void 0 : (_userPlans$comparePla40 = _userPlans$comparePla39.new_plan) === null || _userPlans$comparePla40 === void 0 ? void 0 : _userPlans$comparePla40.name
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.price.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                      className: "mb-2 me-1",
                      children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla41 = userPlans.comparePlans) === null || _userPlans$comparePla41 === void 0 ? void 0 : (_userPlans$comparePla42 = _userPlans$comparePla41.new_plan) === null || _userPlans$comparePla42 === void 0 ? void 0 : _userPlans$comparePla42.currency_symbol
                    }), (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.formatAmount)(userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla43 = userPlans.comparePlans) === null || _userPlans$comparePla43 === void 0 ? void 0 : (_userPlans$comparePla44 = _userPlans$comparePla43.new_plan) === null || _userPlans$comparePla44 === void 0 ? void 0 : _userPlans$comparePla44.price)]
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.start.date.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla45 = userPlans.comparePlans) === null || _userPlans$comparePla45 === void 0 ? void 0 : (_userPlans$comparePla46 = _userPlans$comparePla45.new_plan) === null || _userPlans$comparePla46 === void 0 ? void 0 : _userPlans$comparePla46.start_date
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.end.date.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla47 = userPlans.comparePlans) === null || _userPlans$comparePla47 === void 0 ? void 0 : (_userPlans$comparePla48 = _userPlans$comparePla47.new_plan) === null || _userPlans$comparePla48 === void 0 ? void 0 : _userPlans$comparePla48.end_date
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.plan.total.days.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla49 = userPlans.comparePlans) === null || _userPlans$comparePla49 === void 0 ? void 0 : (_userPlans$comparePla50 = _userPlans$comparePla49.new_plan) === null || _userPlans$comparePla50 === void 0 ? void 0 : _userPlans$comparePla50.total_days
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("new.plan.remaining.prev.balance.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: [userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla51 = userPlans.comparePlans) === null || _userPlans$comparePla51 === void 0 ? void 0 : (_userPlans$comparePla52 = _userPlans$comparePla51.new_plan) === null || _userPlans$comparePla52 === void 0 ? void 0 : _userPlans$comparePla52.currency_symbol, " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.formatAmount)(userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla53 = userPlans.comparePlans) === null || _userPlans$comparePla53 === void 0 ? void 0 : (_userPlans$comparePla54 = _userPlans$comparePla53.current_plan) === null || _userPlans$comparePla54 === void 0 ? void 0 : _userPlans$comparePla54.remaining_balance)]
                  })]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                  className: "d-flex align-items-center  py-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h4", {
                    className: "fs-5 w-50 plan-data mb-0 me-5 fw-bolder",
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("payable-amount.title")
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
                    className: "fs-5 w-50 text-muted fw-bold mt-1",
                    children: [userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla55 = userPlans.comparePlans) === null || _userPlans$comparePla55 === void 0 ? void 0 : (_userPlans$comparePla56 = _userPlans$comparePla55.new_plan) === null || _userPlans$comparePla56 === void 0 ? void 0 : _userPlans$comparePla56.currency_symbol, " ", (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla57 = userPlans.comparePlans) === null || _userPlans$comparePla57 === void 0 ? void 0 : (_userPlans$comparePla58 = _userPlans$comparePla57.new_plan) === null || _userPlans$comparePla58 === void 0 ? void 0 : _userPlans$comparePla58.payable_amount) > 0 ? (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.formatAmount)(userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla59 = userPlans.comparePlans) === null || _userPlans$comparePla59 === void 0 ? void 0 : (_userPlans$comparePla60 = _userPlans$comparePla59.new_plan) === null || _userPlans$comparePla60 === void 0 ? void 0 : _userPlans$comparePla60.payable_amount) : 0]
                  })]
                })]
              })]
            })
          })]
        }), (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla61 = userPlans.comparePlans) === null || _userPlans$comparePla61 === void 0 ? void 0 : (_userPlans$comparePla62 = _userPlans$comparePla61.current_plan) === null || _userPlans$comparePla62 === void 0 ? void 0 : (_userPlans$comparePla63 = _userPlans$comparePla62.plan) === null || _userPlans$comparePla63 === void 0 ? void 0 : _userPlans$comparePla63.no_of_stores) > (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla64 = userPlans.comparePlans) === null || _userPlans$comparePla64 === void 0 ? void 0 : (_userPlans$comparePla65 = _userPlans$comparePla64.new_plan) === null || _userPlans$comparePla65 === void 0 ? void 0 : _userPlans$comparePla65.no_of_stores) && (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla66 = userPlans.comparePlans) === null || _userPlans$comparePla66 === void 0 ? void 0 : (_userPlans$comparePla67 = _userPlans$comparePla66.new_plan) === null || _userPlans$comparePla67 === void 0 ? void 0 : _userPlans$comparePla67.no_of_stores) < (stores === null || stores === void 0 ? void 0 : stores.filter(function (store) {
          return store.attributes.status == 1;
        }).length) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
          className: "card plan-warning",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
            className: "text-center mb-4",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("h5", {
              className: "fw-bold text-warning mb-2",
              children: ["\u26A0\uFE0F ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("plan.downgrade.warning.title")]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("p", {
              className: "text-muted mb-0",
              children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("plan.warning.message.title")
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("p", {
              className: "text-muted",
              children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("plan.warning.message2.title")
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
            className: "mb-3",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
              className: "form-label fw-semibold",
              children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("store.title"), " ", /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
                className: "required",
                children: "*"
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
              className: "row g-3",
              children: stores.filter(function (store) {
                return store.attributes.status == 1;
              }).map(function (store, index) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                  className: "col-md-3 col-sm-6",
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                    className: "form-check form-switch d-flex align-items-center",
                    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                      className: "form-check-input me-2",
                      type: "checkbox",
                      disabled: store.attributes.active,
                      id: "store-".concat(store.id),
                      name: store.attributes.name,
                      value: store.attributes.name,
                      checked: selectStore.includes(store.id),
                      onChange: function onChange(e) {
                        return handleChanged(e, store);
                      }
                    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("label", {
                      className: "form-check-label",
                      htmlFor: "store-".concat(store.id),
                      children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)(store.attributes.name)
                    })]
                  })
                }, index);
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("span", {
              className: "text-danger d-block fw-400 fs-small mt-2",
              children: errors["stores"] ? errors["stores"] : null
            })]
          })]
        }), (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla68 = userPlans.comparePlans) === null || _userPlans$comparePla68 === void 0 ? void 0 : (_userPlans$comparePla69 = _userPlans$comparePla68.new_plan) === null || _userPlans$comparePla69 === void 0 ? void 0 : _userPlans$comparePla69.payable_amount) > 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h1", {
            className: "fs-14h mb-5 mt-5 text-center",
            children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("select-payment-method.title")
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
            className: "position-relative payment-container",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
              className: "row d-flex justify-content-center",
              children: [userPlans !== null && userPlans !== void 0 && (_userPlans$paymentMet = userPlans.paymentMethods) !== null && _userPlans$paymentMet !== void 0 && (_userPlans$paymentMet2 = _userPlans$paymentMet.payment_methods) !== null && _userPlans$paymentMet2 !== void 0 && _userPlans$paymentMet2.some(function (method) {
                return method.type == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.STRIPE;
              }) ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "col-lg-2 p-2",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                  className: "mb-xxl-0 mb-4 border-radius",
                  style: {
                    border: "1px solid rgb(234, 234, 236)"
                  },
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                    className: "selected-box",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                      className: "form-check p-4 input-padding",
                      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                        className: "d-flex gap-3 justify-content-between",
                        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          className: " mb-3",
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("img", {
                            src: _assets_images_stripe_svg__WEBPACK_IMPORTED_MODULE_6__["default"],
                            alt: "stripe-logo"
                          })
                        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                            onClick: function onClick() {
                              return setSelectedPaymentMethod(_constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.STRIPE);
                            },
                            className: "form-check-input capture ",
                            type: "radio",
                            name: "payment_mode",
                            value: "stripe_payment"
                          })
                        })]
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h6", {
                        className: "mb-0",
                        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("stripe.title")
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("p", {
                        className: "fs-14p mb-0",
                        children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("pay-with.label"), " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("stripe.title")]
                      })]
                    })
                  })
                })
              }) : null, userPlans !== null && userPlans !== void 0 && (_userPlans$paymentMet3 = userPlans.paymentMethods) !== null && _userPlans$paymentMet3 !== void 0 && (_userPlans$paymentMet4 = _userPlans$paymentMet3.payment_methods) !== null && _userPlans$paymentMet4 !== void 0 && _userPlans$paymentMet4.some(function (method) {
                return method.type == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.PAYPAL;
              }) ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "col-lg-2 p-2",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                  className: "mb-xxl-0 mb-4 border-radius",
                  style: {
                    border: "1px solid rgb(234, 234, 236)"
                  },
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                    className: "selected-box",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                      className: "form-check p-4 input-padding",
                      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                        className: "d-flex gap-3 justify-content-between",
                        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          className: " mb-3",
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("img", {
                            src: _assets_images_paypal_svg__WEBPACK_IMPORTED_MODULE_3__["default"],
                            alt: "paypal-logo"
                          })
                        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                            onClick: function onClick() {
                              return setSelectedPaymentMethod(_constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.PAYPAL);
                            },
                            className: "form-check-input capture ",
                            type: "radio",
                            name: "payment_mode",
                            value: "paypal_payment"
                          })
                        })]
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h6", {
                        className: "mb-0",
                        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("paypal.title")
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("p", {
                        className: "fs-14p mb-0",
                        children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("pay-with.label"), " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("paypal.title")]
                      })]
                    })
                  })
                })
              }) : null, userPlans !== null && userPlans !== void 0 && (_userPlans$paymentMet5 = userPlans.paymentMethods) !== null && _userPlans$paymentMet5 !== void 0 && (_userPlans$paymentMet6 = _userPlans$paymentMet5.payment_methods) !== null && _userPlans$paymentMet6 !== void 0 && _userPlans$paymentMet6.some(function (method) {
                return method.type == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.RAZORPAY;
              }) ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "col-lg-2 p-2",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                  className: "mb-xxl-0 mb-4 border-radius",
                  style: {
                    border: "1px solid rgb(234, 234, 236)"
                  },
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                    className: "selected-box",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                      className: "form-check p-4 input-padding",
                      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                        className: "d-flex gap-3 justify-content-between",
                        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          className: " mb-3",
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("img", {
                            src: _assets_images_razorpay_svg__WEBPACK_IMPORTED_MODULE_4__["default"],
                            alt: "razorpay-logo"
                          })
                        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                            onClick: function onClick() {
                              return setSelectedPaymentMethod(_constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.RAZORPAY);
                            },
                            className: "form-check-input capture ",
                            type: "radio",
                            name: "payment_mode",
                            value: "paypal_payment"
                          })
                        })]
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h6", {
                        className: "mb-0",
                        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("razorpay.title")
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("p", {
                        className: "fs-14p mb-0",
                        children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("pay-with.label"), " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("razorpay.title")]
                      })]
                    })
                  })
                })
              }) : null, userPlans !== null && userPlans !== void 0 && (_userPlans$paymentMet7 = userPlans.paymentMethods) !== null && _userPlans$paymentMet7 !== void 0 && (_userPlans$paymentMet8 = _userPlans$paymentMet7.payment_methods) !== null && _userPlans$paymentMet8 !== void 0 && _userPlans$paymentMet8.some(function (method) {
                return method.type == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.PAYSTACK;
              }) ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "col-lg-2 p-2",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                  className: "mb-xxl-0 mb-4 border-radius",
                  style: {
                    border: "1px solid rgb(234, 234, 236)"
                  },
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                    className: "selected-box",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                      className: "form-check p-4 input-padding",
                      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                        className: "d-flex gap-3 justify-content-between",
                        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          className: " mb-3",
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("img", {
                            src: _assets_images_paystack_svg__WEBPACK_IMPORTED_MODULE_5__["default"],
                            alt: "paystack-logo"
                          })
                        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                            onClick: function onClick() {
                              return setSelectedPaymentMethod(_constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.PAYSTACK);
                            },
                            className: "form-check-input capture ",
                            type: "radio",
                            name: "payment_mode",
                            value: "paystack_payment"
                          })
                        })]
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h6", {
                        className: "mb-0",
                        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("paystack.title")
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("p", {
                        className: "fs-14p mb-0",
                        children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("pay-with.label"), " ", (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("paystack.title")]
                      })]
                    })
                  })
                })
              }) : null, userPlans !== null && userPlans !== void 0 && (_userPlans$paymentMet9 = userPlans.paymentMethods) !== null && _userPlans$paymentMet9 !== void 0 && (_userPlans$paymentMet10 = _userPlans$paymentMet9.payment_methods) !== null && _userPlans$paymentMet10 !== void 0 && _userPlans$paymentMet10.some(function (method) {
                return method.type == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.MANUAL;
              }) ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                className: "col-lg-2 p-2",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                  className: "mb-xxl-0 mb-4 border-radius",
                  style: {
                    border: "1px solid rgb(234, 234, 236)"
                  },
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                    className: "selected-box",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                      className: "form-check p-4 input-padding",
                      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
                        className: "d-flex gap-3 justify-content-between",
                        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          className: " mb-3",
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("img", {
                            src: _assets_images_manual_svg__WEBPACK_IMPORTED_MODULE_2__["default"],
                            alt: "manual-logo"
                          })
                        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
                          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                            onClick: function onClick() {
                              return setSelectedPaymentMethod(_constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.MANUAL);
                            },
                            className: "form-check-input capture ",
                            type: "radio",
                            name: "payment_mode",
                            value: "manual_payment"
                          })
                        })]
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("h6", {
                        className: "mb-0",
                        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("manual-payment.title")
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("p", {
                        className: "fs-14p mb-0",
                        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("manual-payments-type.title")
                      })]
                    })
                  })
                })
              }) : null]
            })
          })]
        }) : '', selectedPaymentMethod == _constants__WEBPACK_IMPORTED_MODULE_7__.PAYMENT_METHODS.MANUAL && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
          className: "text-center",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("p", {
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("span", {
              className: "fw-bold",
              children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("payment-settings.manual-instructions.label"), ":"]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("br", {}), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
              dangerouslySetInnerHTML: {
                __html: (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$paymentMet11 = userPlans.paymentMethods) === null || _userPlans$paymentMet11 === void 0 ? void 0 : _userPlans$paymentMet11.manual_payment_guide) || ""
              }
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
            className: "row",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
              className: "mt-4 text-start col-md-6",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                className: "fw-bold mb-2",
                children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("globally.input.note.label"), ":"]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("textarea", {
                className: "form-control",
                rows: 2,
                placeholder: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.placeholderText)("globally.input.note.placeholder.label"),
                value: manualNote,
                onChange: function onChange(e) {
                  return setManualNote(e.target.value);
                }
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("div", {
              className: "mt-4 text-start col-md-6",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsxs)("label", {
                className: "fw-bold mb-2",
                children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("payment-settings.manual-attachment.label"), ":"]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("input", {
                type: "file",
                className: "form-control",
                accept: ".jpg,.jpeg,.png,.pdf",
                onChange: function onChange(e) {
                  return setManualAttachment(e.target.files[0]);
                }
              })]
            })]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
          className: "row d-flex justify-content-center align-items-center ".concat((userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla70 = userPlans.comparePlans) === null || _userPlans$comparePla70 === void 0 ? void 0 : (_userPlans$comparePla71 = _userPlans$comparePla70.new_plan) === null || _userPlans$comparePla71 === void 0 ? void 0 : _userPlans$comparePla71.payable_amount) > 0 ? '' : 'mt-5'),
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("div", {
            className: "col-lg-2 p-2 d-flex justify-content-center align-items-center",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_13__.jsx)("button", {
              disabled: !(userPlans !== null && userPlans !== void 0 && (_userPlans$comparePla72 = userPlans.comparePlans) !== null && _userPlans$comparePla72 !== void 0 && (_userPlans$comparePla73 = _userPlans$comparePla72.new_plan) !== null && _userPlans$comparePla73 !== void 0 && _userPlans$comparePla73.payable_amount) < 0 || (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$comparePla74 = userPlans.comparePlans) === null || _userPlans$comparePla74 === void 0 ? void 0 : (_userPlans$comparePla75 = _userPlans$comparePla74.new_plan) === null || _userPlans$comparePla75 === void 0 ? void 0 : _userPlans$comparePla75.payable_amount) > 0 && !selectedPaymentMethod,
              className: "btn btn-primary",
              onClick: handleSubscription,
              children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_8__.getFormattedMessage)("pay-switch.button.title")
            })
          })
        })]
      })
    })]
  });
};

var mapStateToProps = function mapStateToProps(state) {
  var userPlans = state.userPlans,
      stores = state.stores;
  return {
    userPlans: userPlans,
    stores: stores
  };
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, {
  fetchPaymentMethods: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.fetchPaymentMethods,
  comparePlans: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.comparePlans,
  createSubscription: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.createSubscription,
  handlePaypalPayment: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.handlePaypalPayment,
  handleStripePayment: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.handleStripePayment,
  handleRazorPayPayment: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.handleRazorPayPayment,
  handlePayStackPayment: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_10__.handlePayStackPayment
})(ComparePlan));

/***/ }),

/***/ "./resources/pos/src/components/manage-subscription/upgrade-plan/PlanTab.jsx":
/*!***********************************************************************************!*\
  !*** ./resources/pos/src/components/manage-subscription/upgrade-plan/PlanTab.jsx ***!
  \***********************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router-dom/index.js");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../../shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../../constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var _fortawesome_react_fontawesome__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! @fortawesome/react-fontawesome */ "./node_modules/@fortawesome/react-fontawesome/index.es.js");
/* harmony import */ var _fortawesome_free_solid_svg_icons__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! @fortawesome/free-solid-svg-icons */ "./node_modules/@fortawesome/free-solid-svg-icons/index.es.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");










var PlanTab = function PlanTab(props) {
  var plans = props.plans,
      frequencyType = props.frequencyType,
      activePlan = props.activePlan;

  var _useSelector = (0,react_redux__WEBPACK_IMPORTED_MODULE_4__.useSelector)(function (state) {
    return state;
  }),
      allConfigData = _useSelector.allConfigData; // Filter plans based on the frequencyType


  var filteredPlans = plans === null || plans === void 0 ? void 0 : plans.filter(function (plan) {
    var _plan$attributes;

    return (plan === null || plan === void 0 ? void 0 : (_plan$attributes = plan.attributes) === null || _plan$attributes === void 0 ? void 0 : _plan$attributes.frequency) == frequencyType;
  });

  var getFeatureStatus = function getFeatureStatus(plan, featureKey) {
    var _plan$attributes2, _plan$attributes2$fea;

    return (plan === null || plan === void 0 ? void 0 : (_plan$attributes2 = plan.attributes) === null || _plan$attributes2 === void 0 ? void 0 : (_plan$attributes2$fea = _plan$attributes2.features) === null || _plan$attributes2$fea === void 0 ? void 0 : _plan$attributes2$fea[featureKey]) == 1 ? true : false;
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
    className: "row justify-content-center align-items-stretch",
    children: (filteredPlans === null || filteredPlans === void 0 ? void 0 : filteredPlans.length) > 0 ? filteredPlans === null || filteredPlans === void 0 ? void 0 : filteredPlans.map(function (plan) {
      var _plan$attributes3, _plan$attributes4, _plan$attributes5, _plan$attributes6, _plan$attributes7;

      return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
        className: "col-xl-4 col-lg-5 col-md-5 col-sm-6 d-block h-auto my-3",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("div", {
          className: "card pricing-card bg-light p-5 shadow-lg mb-8 h-100",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("h1", {
            children: plan === null || plan === void 0 ? void 0 : (_plan$attributes3 = plan.attributes) === null || _plan$attributes3 === void 0 ? void 0 : _plan$attributes3.name
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("h1", {
            className: "pricing-amount",
            children: [plan === null || plan === void 0 ? void 0 : (_plan$attributes4 = plan.attributes) === null || _plan$attributes4 === void 0 ? void 0 : _plan$attributes4.currency_symbol, (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.formatAmount)(plan === null || plan === void 0 ? void 0 : (_plan$attributes5 = plan.attributes) === null || _plan$attributes5 === void 0 ? void 0 : _plan$attributes5.price)]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("p", {
            children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("trial-days.title"), ": ", plan === null || plan === void 0 ? void 0 : (_plan$attributes6 = plan.attributes) === null || _plan$attributes6 === void 0 ? void 0 : _plan$attributes6.trial_days]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
            className: "d-flex justify-content-center mb-5",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("tbody", {
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("tr", {
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("td", {
                  className: "text-start w-100",
                  children: [(0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("number.of.stores.title"), ": ( ", plan === null || plan === void 0 ? void 0 : (_plan$attributes7 = plan.attributes) === null || _plan$attributes7 === void 0 ? void 0 : _plan$attributes7.no_of_stores, " )"]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("td", {
                  className: "text-success fs-3",
                  children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
                    className: "ml-20px",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)(_fortawesome_react_fontawesome__WEBPACK_IMPORTED_MODULE_3__.FontAwesomeIcon, {
                      icon: _fortawesome_free_solid_svg_icons__WEBPACK_IMPORTED_MODULE_6__.faCheck
                    })
                  })
                })]
              }), _constants__WEBPACK_IMPORTED_MODULE_2__.planFeatures.map(function (feature) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsxs)("tr", {
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("td", {
                    className: getFeatureStatus(plan, feature === null || feature === void 0 ? void 0 : feature.key) ? 'text-start w-100' : 'text-secondary text-start',
                    children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)(feature === null || feature === void 0 ? void 0 : feature.name)
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("td", {
                    className: getFeatureStatus(plan, feature === null || feature === void 0 ? void 0 : feature.key) ? 'text-success fs-3' : 'text-secondary fs-3',
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
                      className: "ml-20px",
                      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)(_fortawesome_react_fontawesome__WEBPACK_IMPORTED_MODULE_3__.FontAwesomeIcon, {
                        icon: getFeatureStatus(plan, feature === null || feature === void 0 ? void 0 : feature.key) ? _fortawesome_free_solid_svg_icons__WEBPACK_IMPORTED_MODULE_6__.faCheck : _fortawesome_free_solid_svg_icons__WEBPACK_IMPORTED_MODULE_6__.faXmark
                      })
                    })
                  }, "".concat(plan === null || plan === void 0 ? void 0 : plan.id, "-").concat(feature === null || feature === void 0 ? void 0 : feature.key))]
                }, feature === null || feature === void 0 ? void 0 : feature.key);
              })]
            })
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
            className: "p-0",
            children: activePlan ? activePlan !== null && (plan === null || plan === void 0 ? void 0 : plan.id) === activePlan ? allConfigData !== null && allConfigData !== void 0 && allConfigData.is_expired ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_7__.Link, {
              className: "btn btn-primary rounded-pill mx-auto my-0",
              to: "/user/compare-plan/".concat(plan.id),
              children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("globally.buy.plan.btn.title")
            }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("p", {
              className: "btn btn-success rounded-pill mx-auto my-0",
              children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("globally.currently.active.btn.title")
            }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_7__.Link, {
              className: "btn btn-primary rounded-pill mx-auto my-0",
              to: "/user/compare-plan/".concat(plan.id),
              children: allConfigData !== null && allConfigData !== void 0 && allConfigData.is_expired ? (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("globally.buy.plan.btn.title") : (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("globally.switch.plan.btn.title")
            }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_7__.Link, {
              className: "btn btn-primary rounded-pill mx-auto my-0",
              to: "/user/compare-plan/".concat(plan.id),
              children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("globally.choose.plan.btn.title")
            })
          })]
        })
      }, plan === null || plan === void 0 ? void 0 : plan.id);
    }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_5__.jsx)("div", {
      className: "text-center fs-3 my-5 nodata",
      children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)("globally.no.plan.available.title")
    })
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (PlanTab);

/***/ }),

/***/ "./resources/pos/src/components/manage-subscription/upgrade-plan/index.jsx":
/*!*********************************************************************************!*\
  !*** ./resources/pos/src/components/manage-subscription/upgrade-plan/index.jsx ***!
  \*********************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_10__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Tabs.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_11__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Tab.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../../constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var _shared_components_loaders_TopProgressBar__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ../../../shared/components/loaders/TopProgressBar */ "./resources/pos/src/shared/components/loaders/TopProgressBar.js");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ../../../shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var _shared_tab_title_TabTitle__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ../../../shared/tab-title/TabTitle */ "./resources/pos/src/shared/tab-title/TabTitle.js");
/* harmony import */ var _store_action_plansAction__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ../../../store/action/plansAction */ "./resources/pos/src/store/action/plansAction.js");
/* harmony import */ var _MasterLayout__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ../../MasterLayout */ "./resources/pos/src/components/MasterLayout.js");
/* harmony import */ var _PlanTab__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! ./PlanTab */ "./resources/pos/src/components/manage-subscription/upgrade-plan/PlanTab.jsx");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }















var UpgradePlan = function UpgradePlan(props) {
  var _userPlans$currentPla, _userPlans$currentPla2, _userPlans$currentPla3, _userPlans$currentPla4;

  var userPlans = props.userPlans,
      fetchPlans = props.fetchPlans,
      fetchCurrentUserPlan = props.fetchCurrentUserPlan,
      allConfigData = props.allConfigData;

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)('Weekly'),
      _useState2 = _slicedToArray(_useState, 2),
      key = _useState2[0],
      setKey = _useState2[1];

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    fetchPlans();
    fetchCurrentUserPlan();
  }, []);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.Fragment, {
    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsxs)(_MasterLayout__WEBPACK_IMPORTED_MODULE_7__["default"], {
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(_shared_components_loaders_TopProgressBar__WEBPACK_IMPORTED_MODULE_3__["default"], {}), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(_shared_tab_title_TabTitle__WEBPACK_IMPORTED_MODULE_5__["default"], {
        title: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__.placeholderText)('upgrade-plan.title')
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
        className: "card",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsxs)("div", {
          className: "card-body",
          children: [(allConfigData === null || allConfigData === void 0 ? void 0 : allConfigData.is_expired) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
            className: "fs-2 text-center text-danger",
            children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__.getFormattedMessage)("subscription.expired.message.title")
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_10__["default"], {
              defaultActiveKey: "Weekly",
              variant: "pills",
              id: "uncontrolled-tab-example",
              onSelect: function onSelect(k) {
                return setKey(k);
              },
              className: "mt-7 mb-5 justify-content-center",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_11__["default"], {
                eventKey: "Weekly",
                title: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__.getFormattedMessage)('weekly.title'),
                tabClassName: "position-relative mb-3",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
                  className: "w-100 mx-auto",
                  children: key === 'Weekly' && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(_PlanTab__WEBPACK_IMPORTED_MODULE_8__["default"], {
                    plans: userPlans === null || userPlans === void 0 ? void 0 : userPlans.plans,
                    activePlan: (userPlans === null || userPlans === void 0 ? void 0 : userPlans.currentPlan) && (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$currentPla = userPlans.currentPlan) === null || _userPlans$currentPla === void 0 ? void 0 : _userPlans$currentPla.plan_id),
                    isDefault: userPlans && userPlans.user_has_plan,
                    frequencyType: _constants__WEBPACK_IMPORTED_MODULE_2__.FREQUENCY_TYPE.WEEKLY
                  })
                })
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_11__["default"], {
                eventKey: "Monthly",
                title: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__.getFormattedMessage)('monthly.title'),
                tabClassName: "position-relative mb-3",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
                  className: "w-100 mx-auto",
                  children: key === 'Monthly' && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(_PlanTab__WEBPACK_IMPORTED_MODULE_8__["default"], {
                    plans: userPlans === null || userPlans === void 0 ? void 0 : userPlans.plans,
                    activePlan: (userPlans === null || userPlans === void 0 ? void 0 : userPlans.currentPlan) && (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$currentPla2 = userPlans.currentPlan) === null || _userPlans$currentPla2 === void 0 ? void 0 : _userPlans$currentPla2.plan_id),
                    isDefault: userPlans && userPlans.user_has_plan,
                    frequencyType: _constants__WEBPACK_IMPORTED_MODULE_2__.FREQUENCY_TYPE.MONTHLY
                  })
                })
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_11__["default"], {
                eventKey: "Yearly",
                title: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__.getFormattedMessage)("yearly.title"),
                tabClassName: "position-relative mb-3",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
                  className: "w-100 mx-auto",
                  children: key === 'Yearly' && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(_PlanTab__WEBPACK_IMPORTED_MODULE_8__["default"], {
                    plans: userPlans === null || userPlans === void 0 ? void 0 : userPlans.plans,
                    activePlan: (userPlans === null || userPlans === void 0 ? void 0 : userPlans.currentPlan) && (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$currentPla3 = userPlans.currentPlan) === null || _userPlans$currentPla3 === void 0 ? void 0 : _userPlans$currentPla3.plan_id),
                    isDefault: userPlans && userPlans.user_has_plan,
                    frequencyType: _constants__WEBPACK_IMPORTED_MODULE_2__.FREQUENCY_TYPE.YEARLY
                  })
                })
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_11__["default"], {
                eventKey: "Unlimited",
                title: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_4__.getFormattedMessage)("unlimited.title"),
                tabClassName: "position-relative mb-3",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)("div", {
                  className: "w-100 mx-auto",
                  children: key === 'Unlimited' && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_9__.jsx)(_PlanTab__WEBPACK_IMPORTED_MODULE_8__["default"], {
                    plans: userPlans === null || userPlans === void 0 ? void 0 : userPlans.plans,
                    activePlan: (userPlans === null || userPlans === void 0 ? void 0 : userPlans.currentPlan) && (userPlans === null || userPlans === void 0 ? void 0 : (_userPlans$currentPla4 = userPlans.currentPlan) === null || _userPlans$currentPla4 === void 0 ? void 0 : _userPlans$currentPla4.plan_id),
                    isDefault: userPlans && userPlans.user_has_plan,
                    frequencyType: _constants__WEBPACK_IMPORTED_MODULE_2__.FREQUENCY_TYPE.UNLIMITED
                  })
                })
              })]
            })
          })]
        })
      })]
    })
  });
};

var mapStateToProps = function mapStateToProps(state) {
  var userPlans = state.userPlans,
      totalRecord = state.totalRecord,
      isLoading = state.isLoading,
      allConfigData = state.allConfigData;
  return {
    userPlans: userPlans,
    totalRecord: totalRecord,
    isLoading: isLoading,
    allConfigData: allConfigData
  };
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, {
  fetchPlans: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_6__.fetchPlans,
  fetchCurrentUserPlan: _store_action_plansAction__WEBPACK_IMPORTED_MODULE_6__.fetchCurrentUserPlan
})(UpgradePlan));

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/CustomerTrialModal.jsx":
/*!*********************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/CustomerTrialModal.jsx ***!
  \*********************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Modal.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Button.js");
/* harmony import */ var _config_apiConfig__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../config/apiConfig */ "./resources/pos/src/config/apiConfig.js");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }









var CustomerTrialModal = function CustomerTrialModal(_ref) {
  var show = _ref.show,
      handleClose = _ref.handleClose,
      plan = _ref.plan,
      onSuccess = _ref.onSuccess;

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(7),
      _useState2 = _slicedToArray(_useState, 2),
      selectedDays = _useState2[0],
      setSelectedDays = _useState2[1];

  var _useState3 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(false),
      _useState4 = _slicedToArray(_useState3, 2),
      submitting = _useState4[0],
      setSubmitting = _useState4[1];

  var _useState5 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(""),
      _useState6 = _slicedToArray(_useState5, 2),
      errorMsg = _useState6[0],
      setErrorMsg = _useState6[1];

  if (!plan) return null;

  var handleConfirm = function handleConfirm() {
    setErrorMsg("");
    setSubmitting(true);
    _config_apiConfig__WEBPACK_IMPORTED_MODULE_1__["default"].post(_constants__WEBPACK_IMPORTED_MODULE_2__.apiBaseURL.ACCOUNT_SUBSCRIPTION_START_TRIAL, {
      plan_id: plan.id,
      trial_days: selectedDays
    }).then(function (res) {
      var _res$data;

      handleClose();
      if (onSuccess) onSuccess((_res$data = res.data) === null || _res$data === void 0 ? void 0 : _res$data.data);
    })["catch"](function (err) {
      var _err$response, _err$response$data;

      var msg = ((_err$response = err.response) === null || _err$response === void 0 ? void 0 : (_err$response$data = _err$response.data) === null || _err$response$data === void 0 ? void 0 : _err$response$data.message) || err.message || "Failed to start free trial.";
      setErrorMsg(msg);
    })["finally"](function () {
      setSubmitting(false);
    });
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_4__["default"], {
    show: show,
    onHide: handleClose,
    centered: true,
    backdrop: "static",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_4__["default"].Header, {
      closeButton: true,
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_4__["default"].Title, {
        className: "fs-5 fw-bold d-flex align-items-center gap-2",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("i", {
          className: "fa fa-flask text-primary"
        }), "Start Free Trial \u2014 ", plan.name]
      })
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_4__["default"].Body, {
      children: [errorMsg && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
        className: "alert alert-danger py-2 fs-7 mb-3",
        children: errorMsg
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
        className: "p-3 bg-light rounded mb-3",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
          className: "d-flex justify-content-between align-items-center mb-1",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            className: "fw-bold fs-6",
            children: plan.name
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            className: "badge badge-light-primary text-uppercase",
            children: plan.tier || "Plan"
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
          className: "text-muted fs-7",
          children: ["Normal price: ", plan.currency_symbol || "$", parseFloat(plan.price || 0).toFixed(2)]
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
        className: "mb-4",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("label", {
          className: "fw-semibold fs-7 mb-2 d-block",
          children: "Choose Trial Duration:"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("div", {
          className: "d-flex gap-2",
          children: [3, 5, 7].map(function (days) {
            return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_5__["default"], {
              type: "button",
              size: "sm",
              variant: selectedDays === days ? "primary" : "outline-secondary",
              className: "flex-fill py-2",
              onClick: function onClick() {
                return setSelectedDays(days);
              },
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("span", {
                className: "fw-bold d-block",
                children: [days, " Days"]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
                className: "fs-8 text-opacity-75",
                children: days === 3 ? "Short" : days === 5 ? "Standard" : "Extended"
              })]
            }, days);
          })
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
        className: "alert alert-info py-2 px-3 fs-8 mb-0",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("div", {
          className: "fw-bold mb-1",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("i", {
            className: "fa fa-info-circle me-1"
          }), " Trial Terms & Conditions"]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("ul", {
          className: "mb-0 ps-3",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)("li", {
            children: ["Enjoy full unrestricted system access during your ", selectedDays, "-day trial."]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("li", {
            children: "No credit card or payment commitment required."
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("li", {
            children: "All customer, store, and inventory data is preserved upon trial expiration."
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("li", {
            children: "Limited to one free trial per account."
          })]
        })]
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_4__["default"].Footer, {
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_5__["default"], {
        variant: "secondary",
        size: "sm",
        onClick: handleClose,
        disabled: submitting,
        children: "Cancel"
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_5__["default"], {
        variant: "primary",
        size: "sm",
        onClick: handleConfirm,
        disabled: submitting,
        children: submitting ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.Fragment, {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_3__.jsx)("span", {
            className: "spinner-border spinner-border-sm me-2"
          }), "Starting Trial..."]
        }) : "Start ".concat(selectedDays, "-Day Free Trial")
      })]
    })]
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (CustomerTrialModal);

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/PaymentHistoryTab.jsx":
/*!********************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/PaymentHistoryTab.jsx ***!
  \********************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../store/action/subscriptionPortalAction */ "./resources/pos/src/store/action/subscriptionPortalAction.js");
/* harmony import */ var _shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ../../shared/dateFormat */ "./resources/pos/src/shared/dateFormat.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");




/**
 * PaymentHistoryTab — read-only transaction records for the Account Owner.
 */





var PaymentHistoryTab = function PaymentHistoryTab(props) {
  var payments = props.payments,
      loading = props.loading,
      fetchPortalPayments = props.fetchPortalPayments;
  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    fetchPortalPayments({
      per_page: 15
    });
  }, []);
  var rows = (payments === null || payments === void 0 ? void 0 : payments.data) || [];

  var handlePageChange = function handlePageChange(page) {
    fetchPortalPayments({
      per_page: 15,
      page: page
    });
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
    className: "sm-sub-card",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "sm-sub-card-header",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("h4", {
        className: "fw-bold mb-0",
        style: {
          color: "#092B48"
        },
        children: "Payment History"
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "text-muted small",
        children: "Transaction records for your account"
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "sm-sub-card-body",
      children: loading.payments ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "text-center py-5 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "spinner-border spinner-border-sm me-2"
        }), "Loading payments\u2026"]
      }) : rows.length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "text-center py-5 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
          className: "fa fa-credit-card fa-3x mb-3 d-block"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
          children: "No payment records found."
        })]
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
          className: "table-responsive",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("table", {
            className: "table table-row-dashed table-row-gray-300 align-middle gs-0 gy-4",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("thead", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tr", {
                className: "fw-bold text-muted",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Transaction ID"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Amount"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Type"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Status"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Date"
                })]
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("tbody", {
              children: rows.map(function (tx) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tr", {
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "font-monospace fs-8 text-muted",
                    children: tx.transaction_id || "—"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "fw-semibold",
                    children: tx.amount
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "text-muted fs-7",
                    children: tx.type
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                      className: "badge ".concat(tx.status === 1 ? "badge-success" : "badge-secondary", " fs-8"),
                      children: tx.status_label
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "text-muted fs-7",
                    children: (0,_shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__.formatPortalDate)(tx.created_at)
                  })]
                }, tx.id);
              })
            })]
          })
        }), (payments === null || payments === void 0 ? void 0 : payments.last_page) > 1 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
          className: "d-flex justify-content-center mt-4 gap-2 flex-wrap",
          children: Array.from({
            length: payments.last_page
          }, function (_, i) {
            return i + 1;
          }).map(function (page) {
            return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("button", {
              className: "btn btn-sm ".concat(page === payments.current_page ? "sm-btn-orange" : "sm-btn-reset"),
              onClick: function onClick() {
                return handlePageChange(page);
              },
              children: page
            }, page);
          })
        })]
      })
    })]
  });
};

var mapStateToProps = function mapStateToProps(state) {
  return {
    payments: state.subscriptionPortal.payments,
    loading: state.subscriptionPortal.loading
  };
};

var mapDispatchToProps = {
  fetchPortalPayments: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.fetchPortalPayments
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, mapDispatchToProps)(PaymentHistoryTab));

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/PrivateOfferSection.jsx":
/*!**********************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/PrivateOfferSection.jsx ***!
  \**********************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var react_router__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react-router */ "./node_modules/react-router/index.js");
/* harmony import */ var _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../store/action/subscriptionPortalAction */ "./resources/pos/src/store/action/subscriptionPortalAction.js");
/* harmony import */ var _shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ../../shared/dateFormat */ "./resources/pos/src/shared/dateFormat.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }






/**
 * PrivateOfferSection — offer code input + validation + redemption.
 * Only usable by Account Owners (server enforces this; frontend hides for sub-users).
 */





var PrivateOfferSection = function PrivateOfferSection(props) {
  var _offerValidation$pric, _offerValidation$plan, _offerValidation$plan2, _offerValidation$plan3, _offerValidation$pric2, _offerValidation$plan4, _offerValidation$pric3, _offerValidation$plan5, _offerValidation$pric4, _offerValidation$pric5, _offerValidation$pric6;

  var offerValidation = props.offerValidation,
      loading = props.loading,
      validateOfferCode = props.validateOfferCode,
      clearOfferValidation = props.clearOfferValidation,
      redeemPrivateOffer = props.redeemPrivateOffer;
  var navigate = (0,react_router__WEBPACK_IMPORTED_MODULE_5__.useNavigate)();

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(""),
      _useState2 = _slicedToArray(_useState, 2),
      offerCode = _useState2[0],
      setOfferCode = _useState2[1];

  var _useState3 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(false),
      _useState4 = _slicedToArray(_useState3, 2),
      redeemLoading = _useState4[0],
      setRedeemLoading = _useState4[1];

  var _useState5 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(false),
      _useState6 = _slicedToArray(_useState5, 2),
      redeemSuccess = _useState6[0],
      setRedeemSuccess = _useState6[1];

  var _useState7 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(false),
      _useState8 = _slicedToArray(_useState7, 2),
      redeemedAsFree = _useState8[0],
      setRedeemedAsFree = _useState8[1];

  var parsedFinalPrice = parseFloat(offerValidation === null || offerValidation === void 0 ? void 0 : (_offerValidation$pric = offerValidation.pricing) === null || _offerValidation$pric === void 0 ? void 0 : _offerValidation$pric.final_price);
  var isFreeOffer = Number.isFinite(parsedFinalPrice) && parsedFinalPrice === 0;

  var handleValidate = function handleValidate(e) {
    e.preventDefault();
    if (!offerCode.trim()) return;
    validateOfferCode(offerCode.trim());
  };

  var handleClear = function handleClear() {
    setOfferCode("");
    clearOfferValidation();
    setRedeemSuccess(false);
    setRedeemedAsFree(false);
  };

  var handleRedeem = function handleRedeem() {
    if (!offerValidation) return;
    var paymentType = isFreeOffer ? 0 : 3; // 0 = TYPE_FREE, 3 = TYPE_MANUAL

    setRedeemLoading(true);
    redeemPrivateOffer({
      offer_code: offerValidation.offer_code,
      payment_type: paymentType,
      notes: ""
    }, function (err) {
      setRedeemLoading(false);

      if (!err) {
        setRedeemedAsFree(isFreeOffer);
        setRedeemSuccess(true);
        clearOfferValidation();
        setOfferCode("");
      }
    });
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
    className: "sm-sub-card",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "sm-sub-card-header",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("h4", {
        className: "fw-bold mb-0",
        style: {
          color: "#092B48"
        },
        children: "Private Offers"
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "text-muted small",
        children: "Enter your exclusive offer code to unlock special pricing"
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "sm-sub-card-body",
      children: redeemSuccess ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "alert alert-success text-center py-4",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
          className: "fa fa-check-circle fa-2x mb-2 d-block"
        }), redeemedAsFree ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("strong", {
            children: "Offer activated!"
          }), " Your free subscription is now active."]
        }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("strong", {
            children: "Offer redeemed!"
          }), " Your subscription request is pending admin approval."]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
          className: "mt-3",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("button", {
            className: "btn btn-primary btn-sm",
            onClick: function onClick() {
              return navigate("/user/manage-subscription/portal");
            },
            children: "View Subscriptions"
          })
        })]
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("form", {
          onSubmit: handleValidate,
          className: "mb-4",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
            className: "input-group",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("input", {
              type: "text",
              className: "form-control",
              placeholder: "Enter offer code (e.g. SPECIAL2024)",
              value: offerCode,
              onChange: function onChange(e) {
                return setOfferCode(e.target.value.toUpperCase());
              },
              maxLength: 100,
              disabled: loading.offer
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("button", {
              type: "submit",
              className: "btn sm-btn-orange px-4",
              disabled: loading.offer || !offerCode.trim(),
              children: [loading.offer ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "spinner-border spinner-border-sm me-1"
              }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
                className: "fa fa-search me-1"
              }), "Validate"]
            }), offerValidation && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("button", {
              type: "button",
              className: "btn btn-light",
              onClick: handleClear,
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
                className: "fa fa-times"
              })
            })]
          })
        }), offerValidation && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
          className: "border rounded p-4 bg-light-success",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
            className: "d-flex align-items-center gap-2 mb-3",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
              className: "fa fa-tag text-success fs-5"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("strong", {
              className: "text-success fs-6",
              children: "Offer Validated!"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
              className: "badge badge-success ms-auto",
              children: offerValidation.offer_code
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
            className: "row g-3 fs-7 mb-3",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
              className: "col-6",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "text-muted",
                children: "Plan"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
                className: "fw-bold",
                children: (_offerValidation$plan = offerValidation.plan) === null || _offerValidation$plan === void 0 ? void 0 : _offerValidation$plan.name
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
              className: "col-6",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "text-muted",
                children: "Tier"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
                className: "fw-bold text-uppercase",
                children: ((_offerValidation$plan2 = offerValidation.plan) === null || _offerValidation$plan2 === void 0 ? void 0 : _offerValidation$plan2.tier) || "—"
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
              className: "col-6",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "text-muted",
                children: "Base Price"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
                className: "fw-bold",
                children: [(_offerValidation$plan3 = offerValidation.plan) === null || _offerValidation$plan3 === void 0 ? void 0 : _offerValidation$plan3.currency_symbol, (_offerValidation$pric2 = offerValidation.pricing) === null || _offerValidation$pric2 === void 0 ? void 0 : _offerValidation$pric2.base_price]
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
              className: "col-6",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "text-muted",
                children: "Discount"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
                className: "fw-bold text-danger",
                children: ["-", (_offerValidation$plan4 = offerValidation.plan) === null || _offerValidation$plan4 === void 0 ? void 0 : _offerValidation$plan4.currency_symbol, (_offerValidation$pric3 = offerValidation.pricing) === null || _offerValidation$pric3 === void 0 ? void 0 : _offerValidation$pric3.discount_amount]
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
              className: "col-12",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                className: "text-muted",
                children: "Your Price"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
                className: "fw-bolder text-success fs-4",
                children: [(_offerValidation$plan5 = offerValidation.plan) === null || _offerValidation$plan5 === void 0 ? void 0 : _offerValidation$plan5.currency_symbol, (_offerValidation$pric4 = offerValidation.pricing) === null || _offerValidation$pric4 === void 0 ? void 0 : _offerValidation$pric4.final_price]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("small", {
                className: "text-muted",
                children: ["Applied rule: ", (_offerValidation$pric5 = offerValidation.pricing) === null || _offerValidation$pric5 === void 0 ? void 0 : (_offerValidation$pric6 = _offerValidation$pric5.applied_rule) === null || _offerValidation$pric6 === void 0 ? void 0 : _offerValidation$pric6.replace(/_/g, " ")]
              })]
            })]
          }), offerValidation.expires_at && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
            className: "alert alert-warning py-2 fs-8 mb-3",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
              className: "fa fa-clock-o me-1"
            }), "Offer expires: ", /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("strong", {
              children: (0,_shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__.formatPortalDate)(offerValidation.expires_at)
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("button", {
            className: "btn btn-success w-100",
            onClick: handleRedeem,
            disabled: redeemLoading,
            children: [redeemLoading ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
              className: "spinner-border spinner-border-sm me-2"
            }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
              className: "fa fa-check me-2"
            }), isFreeOffer ? "Activate Free Offer" : "Redeem Offer — Submit for Approval"]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("small", {
            className: "text-muted d-block mt-2 text-center",
            children: isFreeOffer ? "This offer has a zero payable amount and will be activated immediately." : "Your request will be reviewed by an administrator before activation."
          })]
        })]
      })
    })]
  });
};

var mapStateToProps = function mapStateToProps(state) {
  return {
    offerValidation: state.subscriptionPortal.offerValidation,
    loading: state.subscriptionPortal.loading
  };
};

var mapDispatchToProps = {
  validateOfferCode: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.validateOfferCode,
  clearOfferValidation: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.clearOfferValidation,
  redeemPrivateOffer: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.redeemPrivateOffer
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, mapDispatchToProps)(PrivateOfferSection));

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/PublicPlanCatalog.jsx":
/*!********************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/PublicPlanCatalog.jsx ***!
  \********************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var react_router__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react-router */ "./node_modules/react-router/index.js");
/* harmony import */ var _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../store/action/subscriptionPortalAction */ "./resources/pos/src/store/action/subscriptionPortalAction.js");
/* harmony import */ var _CustomerTrialModal__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./CustomerTrialModal */ "./resources/pos/src/components/subscription-portal/CustomerTrialModal.jsx");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }








var TIER_BADGE = {
  free: "bg-secondary text-white",
  starter: "bg-info text-white",
  professional: "bg-primary text-white",
  business: "bg-success text-white",
  enterprise: "bg-warning text-dark",
  custom: "bg-dark text-white"
};
var FREQUENCY_LABEL = {
  1: "/ week",
  2: "/ month",
  3: "/ year",
  4: "unlimited"
};

var formatLimit = function formatLimit(val) {
  return val === null || val === -1 ? "Unlimited" : val;
};

var PlanCard = function PlanCard(_ref) {
  var _plan$limits$max_stor, _plan$limits, _plan$limits2, _plan$limits3, _plan$limits4, _plan$limits5, _plan$features, _plan$features2, _plan$features3, _plan$features4;

  var plan = _ref.plan,
      navigate = _ref.navigate,
      isOwner = _ref.isOwner,
      isCurrentPlan = _ref.isCurrentPlan,
      onStartTrial = _ref.onStartTrial;
  var tierBadge = TIER_BADGE[plan.tier] || "bg-secondary text-white";
  var freqLabel = plan.frequency_label ? "/ ".concat(plan.frequency_label) : FREQUENCY_LABEL[plan.frequency] || "";

  var handleSelect = function handleSelect() {
    navigate("/user/compare-plan/".concat(plan.id));
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
    className: "col-md-6 col-xl-4",
    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "sm-plan-card h-100 d-flex flex-column p-4 ".concat(isCurrentPlan ? "is-current" : ""),
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "d-flex align-items-center justify-content-between gap-2 mb-2",
        children: [plan.tier ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "badge ".concat(tierBadge, " text-uppercase"),
          style: {
            fontSize: "11px"
          },
          children: plan.tier
        }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {}), isCurrentPlan && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "badge sm-category-count-badge",
          style: {
            fontSize: "11px"
          },
          children: "Current Plan"
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("h4", {
        className: "fw-bold mb-1",
        style: {
          color: "#092B48"
        },
        children: plan.name
      }), plan.description && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
        className: "text-muted small mb-3",
        children: plan.description
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "mb-3 pb-3 border-bottom",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
          className: "fs-2 fw-bold",
          style: {
            color: "#092B48"
          },
          children: [plan.currency_symbol, parseFloat(plan.price).toFixed(2)]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "text-muted small ms-1",
          children: freqLabel
        }), plan.trial_days > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
          className: "mt-1",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            className: "badge bg-light-success text-success",
            children: [plan.trial_days, "-day free trial"]
          })
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("ul", {
        className: "list-unstyled small mb-4 flex-grow-1",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check",
            style: {
              color: "#F97316"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            children: [formatLimit((_plan$limits$max_stor = (_plan$limits = plan.limits) === null || _plan$limits === void 0 ? void 0 : _plan$limits.max_stores) !== null && _plan$limits$max_stor !== void 0 ? _plan$limits$max_stor : plan.no_of_stores), " Store(s)"]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check",
            style: {
              color: "#F97316"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            children: [formatLimit((_plan$limits2 = plan.limits) === null || _plan$limits2 === void 0 ? void 0 : _plan$limits2.max_warehouses), " Warehouses"]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check",
            style: {
              color: "#F97316"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            children: [formatLimit((_plan$limits3 = plan.limits) === null || _plan$limits3 === void 0 ? void 0 : _plan$limits3.max_products), " Products"]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check",
            style: {
              color: "#F97316"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            children: [formatLimit((_plan$limits4 = plan.limits) === null || _plan$limits4 === void 0 ? void 0 : _plan$limits4.max_users), " Users"]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check",
            style: {
              color: "#F97316"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("span", {
            children: [formatLimit((_plan$limits5 = plan.limits) === null || _plan$limits5 === void 0 ? void 0 : _plan$limits5.max_customers), " Customers"]
          })]
        }), ((_plan$features = plan.features) === null || _plan$features === void 0 ? void 0 : _plan$features.pos) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check text-success"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
            children: "POS System"
          })]
        }), ((_plan$features2 = plan.features) === null || _plan$features2 === void 0 ? void 0 : _plan$features2.inventory_management) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check text-success"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
            children: "Inventory Management"
          })]
        }), ((_plan$features3 = plan.features) === null || _plan$features3 === void 0 ? void 0 : _plan$features3.barcode) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check text-success"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
            children: "Barcode Printing"
          })]
        }), ((_plan$features4 = plan.features) === null || _plan$features4 === void 0 ? void 0 : _plan$features4.hrm) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("li", {
          className: "d-flex align-items-center gap-2 mb-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
            className: "fa fa-check text-success"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
            children: "HRM"
          })]
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
        className: "pt-2",
        children: isOwner !== false ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
          className: "d-flex flex-column gap-2",
          children: [!isCurrentPlan && plan.trial_days > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("button", {
            type: "button",
            className: "btn btn-sm sm-btn-reset w-100 d-flex align-items-center justify-content-center gap-2",
            onClick: function onClick() {
              return onStartTrial(plan);
            },
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
              className: "fa fa-flask",
              style: {
                color: "#F97316"
              }
            }), "Start Free Trial"]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("button", {
            type: "button",
            className: "btn btn-sm w-100 ".concat(isCurrentPlan ? "sm-btn-reset" : "sm-btn-orange"),
            onClick: handleSelect,
            children: isCurrentPlan ? "Manage / Renew Plan" : "Select Plan"
          })]
        }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "text-muted small d-block text-center",
          children: "Only Account Owners can change plans"
        })
      })]
    })
  });
};

var PublicPlanCatalog = function PublicPlanCatalog(props) {
  var plans = props.plans,
      loading = props.loading,
      fetchPortalPlans = props.fetchPortalPlans,
      fetchPortalSubscription = props.fetchPortalSubscription,
      isOwner = props.isOwner,
      currentPlanId = props.currentPlanId;
  var navigate = (0,react_router__WEBPACK_IMPORTED_MODULE_5__.useNavigate)();

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(null),
      _useState2 = _slicedToArray(_useState, 2),
      selectedTrialPlan = _useState2[0],
      setSelectedTrialPlan = _useState2[1];

  var _useState3 = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)(false),
      _useState4 = _slicedToArray(_useState3, 2),
      trialModalOpen = _useState4[0],
      setTrialModalOpen = _useState4[1];

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    fetchPortalPlans();
  }, []);

  var handleOpenTrial = function handleOpenTrial(plan) {
    setSelectedTrialPlan(plan);
    setTrialModalOpen(true);
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
    className: "sm-sub-card",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "sm-sub-card-header",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("h4", {
        className: "fw-bold mb-0",
        style: {
          color: "#092B48"
        },
        children: "Available Plans"
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "text-muted small",
        children: "Compare limits, features, and pricing for your business"
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "sm-sub-card-body",
      children: loading.plans ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "text-center py-5 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "spinner-border spinner-border-sm me-2"
        }), "Loading plans\u2026"]
      }) : !plans || plans.length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "text-center py-5 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
          className: "fa fa-credit-card fa-2x mb-2 d-block",
          style: {
            color: "#F97316"
          }
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
          className: "mb-0",
          children: "No public plans are currently available."
        })]
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
        className: "row g-4",
        children: plans.map(function (plan) {
          return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(PlanCard, {
            plan: plan,
            navigate: navigate,
            isOwner: isOwner,
            isCurrentPlan: Boolean(currentPlanId && Number(plan.id) === Number(currentPlanId)),
            onStartTrial: handleOpenTrial
          }, plan.id);
        })
      })
    }), trialModalOpen && selectedTrialPlan && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)(_CustomerTrialModal__WEBPACK_IMPORTED_MODULE_3__["default"], {
      show: trialModalOpen,
      onClose: function onClose() {
        setTrialModalOpen(false);
        setSelectedTrialPlan(null);
      },
      plan: selectedTrialPlan,
      onStarted: function onStarted() {
        setTrialModalOpen(false);
        setSelectedTrialPlan(null);
        fetchPortalSubscription();
      }
    })]
  });
};

var mapStateToProps = function mapStateToProps(state) {
  return {
    plans: state.subscriptionPortal.plans,
    loading: state.subscriptionPortal.loading
  };
};

var mapDispatchToProps = {
  fetchPortalPlans: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.fetchPortalPlans,
  fetchPortalSubscription: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.fetchPortalSubscription
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, mapDispatchToProps)(PublicPlanCatalog));

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/SubscriptionHistoryTab.jsx":
/*!*************************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/SubscriptionHistoryTab.jsx ***!
  \*************************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../store/action/subscriptionPortalAction */ "./resources/pos/src/store/action/subscriptionPortalAction.js");
/* harmony import */ var _shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ../../shared/dateFormat */ "./resources/pos/src/shared/dateFormat.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");




/**
 * SubscriptionHistoryTab — tenant-isolated, paginated subscription history table.
 */




var STATUS_BADGE = {
  1: {
    label: "Active",
    cls: "badge-success"
  },
  0: {
    label: "Inactive",
    cls: "badge-secondary"
  },
  2: {
    label: "Pending",
    cls: "badge-warning"
  },
  3: {
    label: "Rejected",
    cls: "badge-danger"
  }
};

var SubscriptionHistoryTab = function SubscriptionHistoryTab(props) {
  var history = props.history,
      loading = props.loading,
      fetchPortalHistory = props.fetchPortalHistory;
  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    fetchPortalHistory({
      per_page: 15
    });
  }, []);
  var rows = (history === null || history === void 0 ? void 0 : history.data) || [];

  var handlePageChange = function handlePageChange(page) {
    fetchPortalHistory({
      per_page: 15,
      page: page
    });
  };

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
    className: "sm-sub-card",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
      className: "sm-sub-card-header",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("h4", {
        className: "fw-bold mb-0",
        style: {
          color: "#092B48"
        },
        children: "Subscription History"
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
        className: "text-muted small",
        children: "All past and current subscriptions for your account"
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
      className: "sm-sub-card-body",
      children: loading.history ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "text-center py-5 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
          className: "spinner-border spinner-border-sm me-2"
        }), "Loading history\u2026"]
      }) : rows.length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("div", {
        className: "text-center py-5 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("i", {
          className: "fa fa-history fa-3x mb-3 d-block"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("p", {
          children: "No subscription history found."
        })]
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.Fragment, {
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
          className: "table-responsive",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("table", {
            className: "table table-row-dashed table-row-gray-300 align-middle gs-0 gy-4",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("thead", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tr", {
                className: "fw-bold text-muted",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Plan"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Tier"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Amount"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Payment"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Start"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "End"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("th", {
                  children: "Status"
                })]
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("tbody", {
              children: rows.map(function (sub) {
                var statusCfg = STATUS_BADGE[sub.status] || {
                  label: "Unknown",
                  cls: "badge-secondary"
                };
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("tr", {
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "fw-semibold",
                    children: sub.plan_name || "—"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    children: sub.plan_tier && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                      className: "badge badge-light-primary text-uppercase fs-8",
                      children: sub.plan_tier
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsxs)("td", {
                    children: [sub.currency_symbol, sub.plan_amount]
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "text-muted fs-7",
                    children: sub.payment_type_label
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "text-muted fs-7",
                    children: (0,_shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__.formatPortalDate)(sub.start_date)
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    className: "text-muted fs-7",
                    children: (0,_shared_dateFormat__WEBPACK_IMPORTED_MODULE_3__.formatPortalDate)(sub.end_date)
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("td", {
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("span", {
                      className: "badge ".concat(statusCfg.cls, " fs-8"),
                      children: statusCfg.label
                    })
                  })]
                }, sub.id);
              })
            })]
          })
        }), (history === null || history === void 0 ? void 0 : history.last_page) > 1 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("div", {
          className: "d-flex justify-content-center mt-4 gap-2 flex-wrap",
          children: Array.from({
            length: history.last_page
          }, function (_, i) {
            return i + 1;
          }).map(function (page) {
            return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_4__.jsx)("button", {
              className: "btn btn-sm ".concat(page === history.current_page ? "sm-btn-orange" : "sm-btn-reset"),
              onClick: function onClick() {
                return handlePageChange(page);
              },
              children: page
            }, page);
          })
        })]
      })
    })]
  });
};

var mapStateToProps = function mapStateToProps(state) {
  return {
    history: state.subscriptionPortal.history,
    loading: state.subscriptionPortal.loading
  };
};

var mapDispatchToProps = {
  fetchPortalHistory: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_2__.fetchPortalHistory
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, mapDispatchToProps)(SubscriptionHistoryTab));

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/SubscriptionStatusCard.jsx":
/*!*************************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/SubscriptionStatusCard.jsx ***!
  \*************************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var _shared_dateFormat__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../shared/dateFormat */ "./resources/pos/src/shared/dateFormat.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");




var STATE_CONFIG = {
  TRIAL: {
    label: "Trial",
    badgeClass: "bg-info text-white",
    icon: "fa-flask"
  },
  ACTIVE: {
    label: "Active",
    badgeClass: "bg-success text-white",
    icon: "fa-check-circle"
  },
  GRACE_PERIOD: {
    label: "Grace Period",
    badgeClass: "bg-warning text-dark",
    icon: "fa-clock-o"
  },
  PAST_DUE: {
    label: "Past Due",
    badgeClass: "bg-warning text-dark",
    icon: "fa-exclamation-circle"
  },
  EXPIRED: {
    label: "Expired",
    badgeClass: "bg-danger text-white",
    icon: "fa-times-circle"
  },
  PENDING_PAYMENT: {
    label: "Pending Review",
    badgeClass: "bg-info text-white",
    icon: "fa-hourglass-half"
  },
  SUSPENDED: {
    label: "Suspended",
    badgeClass: "bg-secondary text-white",
    icon: "fa-pause-circle"
  },
  CANCELLED: {
    label: "Cancelled",
    badgeClass: "bg-dark text-white",
    icon: "fa-ban"
  }
};

var SubscriptionStatusCard = function SubscriptionStatusCard(_ref) {
  var _subscription$plan_am, _subscription$plan, _subscription$plan2;

  var subscription = _ref.subscription,
      lifecycleState = _ref.lifecycleState,
      daysRemaining = _ref.daysRemaining,
      graceDaysRemaining = _ref.graceDaysRemaining,
      isTrial = _ref.isTrial,
      isInGrace = _ref.isInGrace,
      isOwner = _ref.isOwner,
      loading = _ref.loading,
      error = _ref.error,
      onRetry = _ref.onRetry,
      onUpgrade = _ref.onUpgrade;
  var config = STATE_CONFIG[lifecycleState] || {
    label: lifecycleState || "Unknown",
    badgeClass: "bg-secondary text-white",
    icon: "fa-question-circle"
  };
  var parsedAmount = parseFloat((_subscription$plan_am = subscription === null || subscription === void 0 ? void 0 : subscription.plan_amount) !== null && _subscription$plan_am !== void 0 ? _subscription$plan_am : 0);
  var isFreePlan = Number.isFinite(parsedAmount) && parsedAmount === 0;
  var isExpiredOrGrace = ["EXPIRED", "GRACE_PERIOD", "PAST_DUE"].includes(lifecycleState);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
    className: "sm-sub-card h-100",
    "data-testid": "subscription-status-card",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
      className: "sm-sub-card-header d-flex align-items-center justify-content-between gap-2",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("h4", {
          className: "fw-bold mb-0",
          style: {
            color: "#092B48"
          },
          children: "Current Subscription"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("span", {
          className: "text-muted small",
          children: "Active plan, billing cycle, and status"
        })]
      }), lifecycleState && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("span", {
        className: "badge ".concat(config.badgeClass, " px-3 py-2 rounded-pill"),
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("i", {
          className: "fa ".concat(config.icon, " me-1")
        }), config.label]
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
      className: "sm-sub-card-body",
      children: loading ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
        className: "d-flex flex-column gap-3",
        "data-testid": "subscription-loading-skeleton",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
          className: "sm-quota-skeleton-line",
          style: {
            width: "60%",
            height: "24px"
          }
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
          className: "sm-quota-skeleton-line",
          style: {
            width: "40%"
          }
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
          className: "sm-sub-meta-grid mt-2",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
            className: "sm-quota-skeleton-line",
            style: {
              height: "54px"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
            className: "sm-quota-skeleton-line",
            style: {
              height: "54px"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
            className: "sm-quota-skeleton-line",
            style: {
              height: "54px"
            }
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
            className: "sm-quota-skeleton-line",
            style: {
              height: "54px"
            }
          })]
        })]
      }) : error ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
        className: "text-center py-4",
        "data-testid": "subscription-error-state",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("i", {
          className: "fa fa-exclamation-triangle text-danger fs-2 mb-2 d-block"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("p", {
          className: "text-muted small mb-3",
          children: error
        }), onRetry && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("button", {
          type: "button",
          className: "btn btn-sm sm-btn-orange px-3",
          onClick: onRetry,
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("i", {
            className: "fa fa-rotate-right me-1"
          }), "Retry"]
        })]
      }) : !subscription ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
        className: "text-center py-4 text-muted",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("i", {
          className: "fa fa-credit-card fa-2x mb-2 d-block",
          style: {
            color: "#F97316"
          }
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("p", {
          className: "mb-3",
          children: "No active subscription found. Browse plans to get started."
        }), isOwner && onUpgrade && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("button", {
          type: "button",
          className: "btn btn-sm sm-btn-orange px-3",
          onClick: onUpgrade,
          children: "Browse Plans"
        })]
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
        className: "d-flex flex-column gap-3",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
          className: "sm-sub-status-hero d-flex flex-wrap align-items-center justify-content-between gap-3",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
              className: "d-flex align-items-center gap-2 mb-1",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("h3", {
                className: "fw-bold mb-0",
                style: {
                  color: "#092B48"
                },
                children: subscription.plan_name || "—"
              }), subscription.plan_tier && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("span", {
                className: "badge sm-category-count-badge text-uppercase",
                children: subscription.plan_tier
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "text-muted small",
              children: isFreePlan ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("span", {
                children: ["Free Plan (", ((_subscription$plan = subscription.plan) === null || _subscription$plan === void 0 ? void 0 : _subscription$plan.frequency_label) || "no charge", ")"]
              }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("span", {
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("strong", {
                  style: {
                    color: "#092B48"
                  },
                  children: [subscription.currency_symbol, subscription.plan_amount]
                }), " ", "/ ", ((_subscription$plan2 = subscription.plan) === null || _subscription$plan2 === void 0 ? void 0 : _subscription$plan2.frequency_label) || "period"]
              })
            })]
          }), isOwner && onUpgrade && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("button", {
            type: "button",
            className: "btn btn-sm sm-btn-orange px-3",
            onClick: onUpgrade,
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("i", {
              className: "fa fa-arrow-circle-up me-1"
            }), isTrial ? "Upgrade to Paid Plan" : isExpiredOrGrace ? "Renew / Upgrade" : "Change Plan"]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
          className: "sm-sub-meta-grid",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: "Start Date"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-value",
              children: (0,_shared_dateFormat__WEBPACK_IMPORTED_MODULE_1__.formatPortalDate)(subscription.start_date)
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: isTrial ? "Trial Ends" : isFreePlan ? "Plan Valid Until" : "End / Renewal Date"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-value",
              children: (0,_shared_dateFormat__WEBPACK_IMPORTED_MODULE_1__.formatPortalDate)(subscription.end_date)
            })]
          }), isTrial && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: "Trial Days Remaining"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
              className: "sm-sub-meta-value",
              style: {
                color: "#EA580C"
              },
              children: [daysRemaining !== null && daysRemaining !== void 0 ? daysRemaining : 0, " ", daysRemaining === 1 ? "day" : "days"]
            })]
          }), !isTrial && daysRemaining > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: "Days Remaining"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
              className: "sm-sub-meta-value text-success",
              children: [daysRemaining, " ", daysRemaining === 1 ? "day" : "days"]
            })]
          }), isInGrace && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: "Grace Days Remaining"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
              className: "sm-sub-meta-value text-warning",
              children: [graceDaysRemaining !== null && graceDaysRemaining !== void 0 ? graceDaysRemaining : 0, " ", graceDaysRemaining === 1 ? "day" : "days"]
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: "Payment Method"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-value",
              children: subscription.payment_type_label || "—"
            })]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
            className: "sm-sub-meta-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-label",
              children: "Subscription Status"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("div", {
              className: "sm-sub-meta-value",
              children: subscription.status_label || "—"
            })]
          })]
        })]
      })
    })]
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (SubscriptionStatusCard);

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/UsageQuotaCard.jsx":
/*!*****************************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/UsageQuotaCard.jsx ***!
  \*****************************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }




var QUOTA_LABELS = {
  stores: {
    label: "Stores",
    icon: "fa-store"
  },
  products: {
    label: "Products",
    icon: "fa-boxes"
  },
  warehouses: {
    label: "Warehouses",
    icon: "fa-warehouse"
  },
  users: {
    label: "Users",
    icon: "fa-user-circle"
  },
  monthly_sales: {
    label: "Monthly Transactions",
    icon: "fa-chart-line"
  },
  customers: {
    label: "Customers",
    icon: "fa-users"
  },
  suppliers: {
    label: "Suppliers",
    icon: "fa-truck"
  }
};

var getBarColor = function getBarColor(percentage, isOver) {
  if (isOver || percentage >= 90) return "#EF4444";
  if (percentage >= 70) return "#F59E0B";
  return "#F97316";
};

var QuotaBar = function QuotaBar(_ref) {
  var _quota$used, _quota$percentage;

  var quotaKey = _ref.quotaKey,
      quota = _ref.quota;
  var meta = QUOTA_LABELS[quotaKey] || {
    label: quotaKey,
    icon: "fa-circle"
  };
  var used = Number((_quota$used = quota === null || quota === void 0 ? void 0 : quota.used) !== null && _quota$used !== void 0 ? _quota$used : 0);
  var limit = (quota === null || quota === void 0 ? void 0 : quota.limit) !== null && (quota === null || quota === void 0 ? void 0 : quota.limit) !== undefined ? Number(quota.limit) : null;
  var isUnlimited = Boolean(quota === null || quota === void 0 ? void 0 : quota.is_unlimited);
  var percentage = Math.min(100, Math.max(0, Number((_quota$percentage = quota === null || quota === void 0 ? void 0 : quota.percentage) !== null && _quota$percentage !== void 0 ? _quota$percentage : 0)));
  var remaining = limit !== null ? Math.max(0, limit - used) : null;
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
    className: "sm-quota-item",
    "data-testid": "quota-item-".concat(quotaKey),
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
      className: "d-flex justify-content-between align-items-center mb-2 gap-2",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("span", {
        className: "fw-semibold small d-flex align-items-center gap-2",
        style: {
          color: "#092B48"
        },
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("i", {
          className: "fa ".concat(meta.icon),
          style: {
            color: "#F97316"
          },
          "aria-hidden": "true"
        }), meta.label]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("span", {
        className: "small fw-semibold",
        style: {
          color: "#374151"
        },
        children: [used, isUnlimited ? " / Unlimited" : " / ".concat(limit !== null && limit !== void 0 ? limit : "—")]
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
      className: "sm-quota-bar-track mb-1",
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
        role: "progressbar",
        "aria-valuenow": isUnlimited ? 100 : percentage,
        "aria-valuemin": 0,
        "aria-valuemax": 100,
        "aria-label": "".concat(meta.label, " usage"),
        style: {
          width: isUnlimited ? "100%" : "".concat(percentage, "%"),
          height: "100%",
          backgroundColor: isUnlimited ? "#FDBA74" : getBarColor(percentage, quota === null || quota === void 0 ? void 0 : quota.is_over),
          borderRadius: "999px",
          transition: "width 0.3s ease"
        }
      })
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
      className: "d-flex justify-content-between align-items-center",
      children: [quota !== null && quota !== void 0 && quota.is_over ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("small", {
        className: "text-danger fw-semibold",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("i", {
          className: "fa fa-exclamation-triangle me-1"
        }), "Over limit (", used - (limit !== null && limit !== void 0 ? limit : 0), " above quota)"]
      }) : isUnlimited ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("small", {
        className: "text-muted",
        children: "Unlimited capacity"
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("small", {
        className: "text-muted",
        children: [remaining, " remaining"]
      }), !isUnlimited && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("small", {
        className: "text-muted",
        children: [percentage, "%"]
      })]
    })]
  });
};

var UsageQuotaCard = function UsageQuotaCard(_ref2) {
  var usage = _ref2.usage,
      loading = _ref2.loading,
      error = _ref2.error,
      onRetry = _ref2.onRetry;
  var isLoading = typeof loading === "boolean" ? loading : Boolean(loading === null || loading === void 0 ? void 0 : loading.usage);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
    className: "sm-sub-card h-100",
    "data-testid": "usage-quota-card",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
      className: "sm-sub-card-header d-flex align-items-center justify-content-between gap-2",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("h4", {
          className: "fw-bold mb-0",
          style: {
            color: "#092B48"
          },
          children: "Usage & Quotas"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("span", {
          className: "text-muted small",
          children: usage !== null && usage !== void 0 && usage.plan_name ? "Plan: ".concat(usage.plan_name) : "Current resource consumption"
        })]
      }), onRetry && !isLoading && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("button", {
        type: "button",
        className: "btn btn-sm sm-btn-reset",
        onClick: onRetry,
        title: "Refresh usage metrics",
        "aria-label": "Refresh usage metrics",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("i", {
          className: "fa fa-rotate-right"
        })
      })]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
      className: "sm-sub-card-body",
      children: isLoading ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
        className: "d-flex flex-column gap-3",
        "data-testid": "usage-loading-skeleton",
        children: [1, 2, 3, 4].map(function (i) {
          return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
            className: "sm-quota-item",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
              className: "sm-quota-skeleton-line mb-2",
              style: {
                width: "55%"
              }
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
              className: "sm-quota-skeleton-line",
              style: {
                height: "8px",
                width: "100%"
              }
            })]
          }, i);
        })
      }) : error ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
        className: "text-center py-4",
        "data-testid": "usage-error-state",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("i", {
          className: "fa fa-exclamation-triangle text-danger fs-2 mb-2 d-block"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("p", {
          className: "text-muted small mb-3",
          children: error
        }), onRetry && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("button", {
          type: "button",
          className: "btn btn-sm sm-btn-orange px-3",
          onClick: onRetry,
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("i", {
            className: "fa fa-rotate-right me-1"
          }), "Retry"]
        })]
      }) : !(usage !== null && usage !== void 0 && usage.quotas) || Object.keys(usage.quotas).length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsxs)("div", {
        className: "text-center py-4 text-muted",
        "data-testid": "usage-empty-state",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("i", {
          className: "fa fa-chart-bar fs-2 mb-2 d-block",
          style: {
            color: "#F97316"
          }
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("p", {
          className: "mb-0 small",
          children: "No usage data available for this account."
        })]
      }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
        className: "row g-3",
        children: Object.entries(usage.quotas).map(function (_ref3) {
          var _ref4 = _slicedToArray(_ref3, 2),
              key = _ref4[0],
              quota = _ref4[1];

          return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)("div", {
            className: "col-sm-6 col-lg-12 col-xl-6",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(QuotaBar, {
              quotaKey: key,
              quota: quota
            })
          }, key);
        })
      })
    })]
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (UsageQuotaCard);

/***/ }),

/***/ "./resources/pos/src/components/subscription-portal/index.jsx":
/*!********************************************************************!*\
  !*** ./resources/pos/src/components/subscription-portal/index.jsx ***!
  \********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var _MasterLayout__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../MasterLayout */ "./resources/pos/src/components/MasterLayout.js");
/* harmony import */ var _shared_tab_title_TabTitle__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ../../shared/tab-title/TabTitle */ "./resources/pos/src/shared/tab-title/TabTitle.js");
/* harmony import */ var _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ../../store/action/subscriptionPortalAction */ "./resources/pos/src/store/action/subscriptionPortalAction.js");
/* harmony import */ var _SubscriptionStatusCard__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./SubscriptionStatusCard */ "./resources/pos/src/components/subscription-portal/SubscriptionStatusCard.jsx");
/* harmony import */ var _UsageQuotaCard__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ./UsageQuotaCard */ "./resources/pos/src/components/subscription-portal/UsageQuotaCard.jsx");
/* harmony import */ var _PublicPlanCatalog__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ./PublicPlanCatalog */ "./resources/pos/src/components/subscription-portal/PublicPlanCatalog.jsx");
/* harmony import */ var _PrivateOfferSection__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! ./PrivateOfferSection */ "./resources/pos/src/components/subscription-portal/PrivateOfferSection.jsx");
/* harmony import */ var _SubscriptionHistoryTab__WEBPACK_IMPORTED_MODULE_9__ = __webpack_require__(/*! ./SubscriptionHistoryTab */ "./resources/pos/src/components/subscription-portal/SubscriptionHistoryTab.jsx");
/* harmony import */ var _PaymentHistoryTab__WEBPACK_IMPORTED_MODULE_10__ = __webpack_require__(/*! ./PaymentHistoryTab */ "./resources/pos/src/components/subscription-portal/PaymentHistoryTab.jsx");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
function _slicedToArray(arr, i) { return _arrayWithHoles(arr) || _iterableToArrayLimit(arr, i) || _unsupportedIterableToArray(arr, i) || _nonIterableRest(); }

function _nonIterableRest() { throw new TypeError("Invalid attempt to destructure non-iterable instance.\nIn order to be iterable, non-array objects must have a [Symbol.iterator]() method."); }

function _unsupportedIterableToArray(o, minLen) { if (!o) return; if (typeof o === "string") return _arrayLikeToArray(o, minLen); var n = Object.prototype.toString.call(o).slice(8, -1); if (n === "Object" && o.constructor) n = o.constructor.name; if (n === "Map" || n === "Set") return Array.from(o); if (n === "Arguments" || /^(?:Ui|I)nt(?:8|16|32)(?:Clamped)?Array$/.test(n)) return _arrayLikeToArray(o, minLen); }

function _arrayLikeToArray(arr, len) { if (len == null || len > arr.length) len = arr.length; for (var i = 0, arr2 = new Array(len); i < len; i++) { arr2[i] = arr[i]; } return arr2; }

function _iterableToArrayLimit(arr, i) { var _i = arr == null ? null : typeof Symbol !== "undefined" && arr[Symbol.iterator] || arr["@@iterator"]; if (_i == null) return; var _arr = []; var _n = true; var _d = false; var _s, _e; try { for (_i = _i.call(arr); !(_n = (_s = _i.next()).done); _n = true) { _arr.push(_s.value); if (i && _arr.length === i) break; } } catch (err) { _d = true; _e = err; } finally { try { if (!_n && _i["return"] != null) _i["return"](); } finally { if (_d) throw _e; } } return _arr; }

function _arrayWithHoles(arr) { if (Array.isArray(arr)) return arr; }















var TABS = [{
  key: "overview",
  label: "Overview",
  icon: "fa-tachometer-alt"
}, {
  key: "plans",
  label: "Available Plans",
  icon: "fa-th-large"
}, {
  key: "offer",
  label: "Private Offers",
  icon: "fa-tag"
}, {
  key: "history",
  label: "Subscription History",
  icon: "fa-history"
}, {
  key: "payments",
  label: "Payment History",
  icon: "fa-credit-card"
}];

var SubscriptionPortal = function SubscriptionPortal(props) {
  var _subscription$subscri, _subscription$lifecyc, _subscription$lifecyc2;

  var subscription = props.subscription,
      usage = props.usage,
      loading = props.loading,
      errors = props.errors,
      fetchPortalSubscription = props.fetchPortalSubscription,
      fetchPortalUsage = props.fetchPortalUsage;

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_0__.useState)("overview"),
      _useState2 = _slicedToArray(_useState, 2),
      activeTab = _useState2[0],
      setActiveTab = _useState2[1];

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    fetchPortalSubscription();
    fetchPortalUsage();
  }, []);
  var isOwner = subscription === null || subscription === void 0 ? void 0 : subscription.is_owner;
  var currentPlanId = (subscription === null || subscription === void 0 ? void 0 : (_subscription$subscri = subscription.subscription) === null || _subscription$subscri === void 0 ? void 0 : _subscription$subscri.plan_id) || null;
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)(_MasterLayout__WEBPACK_IMPORTED_MODULE_2__["default"], {
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_shared_tab_title_TabTitle__WEBPACK_IMPORTED_MODULE_3__["default"], {
      title: "Subscription & Billing"
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
      className: "sm-sub-portal",
      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
        className: "d-flex align-items-start justify-content-between flex-wrap gap-3",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("h2", {
            className: "fw-bold mb-1 d-flex align-items-center gap-2",
            style: {
              color: "#092B48"
            },
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
              className: "fa fa-credit-card",
              style: {
                color: "#F97316"
              }
            }), "Subscription & Billing"]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("p", {
            className: "text-muted mb-0",
            children: "Manage your subscription, usage, payments and billing history."
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
          className: "d-flex flex-wrap align-items-center gap-2",
          children: [(subscription === null || subscription === void 0 ? void 0 : subscription.lifecycle_state) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("span", {
            className: "badge px-3 py-2 rounded-pill fw-semibold",
            style: {
              backgroundColor: "#FFF7ED",
              color: "#EA580C",
              border: "1px solid #FED7AA"
            },
            "data-testid": "portal-header-status-badge",
            children: subscription.lifecycle_state.replace(/_/g, " ")
          }), isOwner && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("button", {
            type: "button",
            className: "btn btn-sm sm-btn-orange px-3",
            onClick: function onClick() {
              return setActiveTab("plans");
            },
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
              className: "fa fa-arrow-up me-2"
            }), "Upgrade Plan"]
          })]
        })]
      }), subscription && !subscription.is_owner && !((_subscription$lifecyc = subscription.lifecycle_state) !== null && _subscription$lifecyc !== void 0 && _subscription$lifecyc.includes("SUPER")) && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
        className: "alert alert-info mb-0 fs-7 border-0 shadow-sm",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
          className: "fa fa-info-circle me-2"
        }), "You are viewing your Account Owner's subscription. Plan changes can only be made by the Account Owner."]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
        className: "sm-sub-tabs-wrap",
        children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "sm-sub-tabs",
          role: "tablist",
          "aria-label": "Subscription & Billing Sections",
          children: TABS.map(function (tab) {
            var isActive = activeTab === tab.key;
            return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("button", {
              type: "button",
              role: "tab",
              "aria-selected": isActive,
              className: "sm-sub-tab-btn ".concat(isActive ? "is-active" : ""),
              onClick: function onClick() {
                return setActiveTab(tab.key);
              },
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
                className: "fa ".concat(tab.icon),
                "aria-hidden": "true"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("span", {
                children: tab.label
              })]
            }, tab.key);
          })
        })
      }), activeTab === "overview" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
        className: "row g-4",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "col-lg-6 col-xl-7",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_SubscriptionStatusCard__WEBPACK_IMPORTED_MODULE_5__["default"], {
            subscription: subscription === null || subscription === void 0 ? void 0 : subscription.subscription,
            lifecycleState: subscription === null || subscription === void 0 ? void 0 : subscription.lifecycle_state,
            daysRemaining: subscription === null || subscription === void 0 ? void 0 : subscription.days_remaining,
            graceDaysRemaining: subscription === null || subscription === void 0 ? void 0 : subscription.grace_days_remaining,
            isTrial: subscription === null || subscription === void 0 ? void 0 : subscription.is_trial,
            isInGrace: subscription === null || subscription === void 0 ? void 0 : subscription.is_in_grace,
            isOwner: isOwner,
            loading: Boolean(loading === null || loading === void 0 ? void 0 : loading.subscription),
            error: errors === null || errors === void 0 ? void 0 : errors.subscription,
            onRetry: fetchPortalSubscription,
            onUpgrade: function onUpgrade() {
              return setActiveTab("plans");
            }
          })
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "col-lg-6 col-xl-5",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_UsageQuotaCard__WEBPACK_IMPORTED_MODULE_6__["default"], {
            usage: usage,
            loading: Boolean(loading === null || loading === void 0 ? void 0 : loading.usage),
            error: errors === null || errors === void 0 ? void 0 : errors.usage,
            onRetry: fetchPortalUsage
          })
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "col-12",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
            className: "sm-sub-card",
            children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
              className: "card-body py-3 px-4 d-flex flex-wrap align-items-center justify-content-between gap-2",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("span", {
                className: "text-muted small fw-semibold",
                children: "Quick Actions"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "d-flex flex-wrap gap-2",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("button", {
                  type: "button",
                  className: "btn btn-sm sm-btn-orange px-3",
                  onClick: function onClick() {
                    return setActiveTab("plans");
                  },
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
                    className: "fa fa-th-large me-2"
                  }), "Browse Plans"]
                }), isOwner && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("button", {
                  type: "button",
                  className: "btn btn-sm sm-btn-reset px-3",
                  onClick: function onClick() {
                    return setActiveTab("offer");
                  },
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
                    className: "fa fa-tag me-2",
                    style: {
                      color: "#F97316"
                    }
                  }), "Redeem Private Offer"]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("button", {
                  type: "button",
                  className: "btn btn-sm sm-btn-reset px-3",
                  onClick: function onClick() {
                    return setActiveTab("history");
                  },
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
                    className: "fa fa-history me-2"
                  }), "View History"]
                })]
              })]
            })
          })
        })]
      }), activeTab === "plans" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_PublicPlanCatalog__WEBPACK_IMPORTED_MODULE_7__["default"], {
        isOwner: isOwner,
        currentPlanId: currentPlanId
      }), activeTab === "offer" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.Fragment, {
        children: !isOwner && subscription && !((_subscription$lifecyc2 = subscription.lifecycle_state) !== null && _subscription$lifecyc2 !== void 0 && _subscription$lifecyc2.includes("SUPER")) ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
          className: "alert alert-warning mb-0",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("i", {
            className: "fa fa-lock me-2"
          }), "Private offer redemption is available to Account Owners only."]
        }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_PrivateOfferSection__WEBPACK_IMPORTED_MODULE_8__["default"], {})
      }), activeTab === "history" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_SubscriptionHistoryTab__WEBPACK_IMPORTED_MODULE_9__["default"], {}), activeTab === "payments" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_PaymentHistoryTab__WEBPACK_IMPORTED_MODULE_10__["default"], {})]
    })]
  });
};

var mapStateToProps = function mapStateToProps(state) {
  return {
    subscription: state.subscriptionPortal.subscription,
    usage: state.subscriptionPortal.usage,
    loading: state.subscriptionPortal.loading,
    errors: state.subscriptionPortal.errors
  };
};

var mapDispatchToProps = {
  fetchPortalSubscription: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_4__.fetchPortalSubscription,
  fetchPortalUsage: _store_action_subscriptionPortalAction__WEBPACK_IMPORTED_MODULE_4__.fetchPortalUsage
};
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ((0,react_redux__WEBPACK_IMPORTED_MODULE_1__.connect)(mapStateToProps, mapDispatchToProps)(SubscriptionPortal));

/***/ }),

/***/ "./resources/pos/src/shared/dateFormat.js":
/*!************************************************!*\
  !*** ./resources/pos/src/shared/dateFormat.js ***!
  \************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "formatPortalDate": () => (/* binding */ formatPortalDate)
/* harmony export */ });
/**
 * Safely format a date string or Date object for display.
 * Returns fallback ("—") for null, undefined, empty, or invalid dates.
 */
var formatPortalDate = function formatPortalDate(value) {
  var fallback = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : "—";

  if (value === null || value === undefined || value === "") {
    return fallback;
  }

  var parsed = value instanceof Date ? value : new Date(value);

  if (Number.isNaN(parsed.getTime())) {
    return fallback;
  }

  try {
    return parsed.toLocaleDateString("en-US", {
      year: "numeric",
      month: "short",
      day: "numeric"
    });
  } catch (_unused) {
    return fallback;
  }
};

/***/ }),

/***/ "./resources/pos/src/store/action/plansAction.js":
/*!*******************************************************!*\
  !*** ./resources/pos/src/store/action/plansAction.js ***!
  \*******************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "comparePlans": () => (/* binding */ comparePlans),
/* harmony export */   "createSubscription": () => (/* binding */ createSubscription),
/* harmony export */   "fetchCurrentUserPlan": () => (/* binding */ fetchCurrentUserPlan),
/* harmony export */   "fetchPaymentMethods": () => (/* binding */ fetchPaymentMethods),
/* harmony export */   "fetchPlans": () => (/* binding */ fetchPlans),
/* harmony export */   "getUserSubscriptions": () => (/* binding */ getUserSubscriptions),
/* harmony export */   "handlePayStackPayment": () => (/* binding */ handlePayStackPayment),
/* harmony export */   "handlePaypalPayment": () => (/* binding */ handlePaypalPayment),
/* harmony export */   "handleRazorPayPayment": () => (/* binding */ handleRazorPayPayment),
/* harmony export */   "handleStripePayment": () => (/* binding */ handleStripePayment)
/* harmony export */ });
/* harmony import */ var _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../../config/apiConfig */ "./resources/pos/src/config/apiConfig.js");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var _shared_requestParam__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../shared/requestParam */ "./resources/pos/src/shared/requestParam.js");
/* harmony import */ var _loadingAction__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./loadingAction */ "./resources/pos/src/store/action/loadingAction.js");
/* harmony import */ var _toastAction__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./toastAction */ "./resources/pos/src/store/action/toastAction.js");
/* harmony import */ var _totalRecordAction__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./totalRecordAction */ "./resources/pos/src/store/action/totalRecordAction.js");
/* harmony import */ var lodash_isEmpty__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! lodash/isEmpty */ "./node_modules/lodash/isEmpty.js");
/* harmony import */ var lodash_isEmpty__WEBPACK_IMPORTED_MODULE_6___default = /*#__PURE__*/__webpack_require__.n(lodash_isEmpty__WEBPACK_IMPORTED_MODULE_6__);
function _typeof(obj) { "@babel/helpers - typeof"; return _typeof = "function" == typeof Symbol && "symbol" == typeof Symbol.iterator ? function (obj) { return typeof obj; } : function (obj) { return obj && "function" == typeof Symbol && obj.constructor === Symbol && obj !== Symbol.prototype ? "symbol" : typeof obj; }, _typeof(obj); }

function _regeneratorRuntime() { "use strict"; /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/facebook/regenerator/blob/main/LICENSE */ _regeneratorRuntime = function _regeneratorRuntime() { return exports; }; var exports = {}, Op = Object.prototype, hasOwn = Op.hasOwnProperty, $Symbol = "function" == typeof Symbol ? Symbol : {}, iteratorSymbol = $Symbol.iterator || "@@iterator", asyncIteratorSymbol = $Symbol.asyncIterator || "@@asyncIterator", toStringTagSymbol = $Symbol.toStringTag || "@@toStringTag"; function define(obj, key, value) { return Object.defineProperty(obj, key, { value: value, enumerable: !0, configurable: !0, writable: !0 }), obj[key]; } try { define({}, ""); } catch (err) { define = function define(obj, key, value) { return obj[key] = value; }; } function wrap(innerFn, outerFn, self, tryLocsList) { var protoGenerator = outerFn && outerFn.prototype instanceof Generator ? outerFn : Generator, generator = Object.create(protoGenerator.prototype), context = new Context(tryLocsList || []); return generator._invoke = function (innerFn, self, context) { var state = "suspendedStart"; return function (method, arg) { if ("executing" === state) throw new Error("Generator is already running"); if ("completed" === state) { if ("throw" === method) throw arg; return doneResult(); } for (context.method = method, context.arg = arg;;) { var delegate = context.delegate; if (delegate) { var delegateResult = maybeInvokeDelegate(delegate, context); if (delegateResult) { if (delegateResult === ContinueSentinel) continue; return delegateResult; } } if ("next" === context.method) context.sent = context._sent = context.arg;else if ("throw" === context.method) { if ("suspendedStart" === state) throw state = "completed", context.arg; context.dispatchException(context.arg); } else "return" === context.method && context.abrupt("return", context.arg); state = "executing"; var record = tryCatch(innerFn, self, context); if ("normal" === record.type) { if (state = context.done ? "completed" : "suspendedYield", record.arg === ContinueSentinel) continue; return { value: record.arg, done: context.done }; } "throw" === record.type && (state = "completed", context.method = "throw", context.arg = record.arg); } }; }(innerFn, self, context), generator; } function tryCatch(fn, obj, arg) { try { return { type: "normal", arg: fn.call(obj, arg) }; } catch (err) { return { type: "throw", arg: err }; } } exports.wrap = wrap; var ContinueSentinel = {}; function Generator() {} function GeneratorFunction() {} function GeneratorFunctionPrototype() {} var IteratorPrototype = {}; define(IteratorPrototype, iteratorSymbol, function () { return this; }); var getProto = Object.getPrototypeOf, NativeIteratorPrototype = getProto && getProto(getProto(values([]))); NativeIteratorPrototype && NativeIteratorPrototype !== Op && hasOwn.call(NativeIteratorPrototype, iteratorSymbol) && (IteratorPrototype = NativeIteratorPrototype); var Gp = GeneratorFunctionPrototype.prototype = Generator.prototype = Object.create(IteratorPrototype); function defineIteratorMethods(prototype) { ["next", "throw", "return"].forEach(function (method) { define(prototype, method, function (arg) { return this._invoke(method, arg); }); }); } function AsyncIterator(generator, PromiseImpl) { function invoke(method, arg, resolve, reject) { var record = tryCatch(generator[method], generator, arg); if ("throw" !== record.type) { var result = record.arg, value = result.value; return value && "object" == _typeof(value) && hasOwn.call(value, "__await") ? PromiseImpl.resolve(value.__await).then(function (value) { invoke("next", value, resolve, reject); }, function (err) { invoke("throw", err, resolve, reject); }) : PromiseImpl.resolve(value).then(function (unwrapped) { result.value = unwrapped, resolve(result); }, function (error) { return invoke("throw", error, resolve, reject); }); } reject(record.arg); } var previousPromise; this._invoke = function (method, arg) { function callInvokeWithMethodAndArg() { return new PromiseImpl(function (resolve, reject) { invoke(method, arg, resolve, reject); }); } return previousPromise = previousPromise ? previousPromise.then(callInvokeWithMethodAndArg, callInvokeWithMethodAndArg) : callInvokeWithMethodAndArg(); }; } function maybeInvokeDelegate(delegate, context) { var method = delegate.iterator[context.method]; if (undefined === method) { if (context.delegate = null, "throw" === context.method) { if (delegate.iterator["return"] && (context.method = "return", context.arg = undefined, maybeInvokeDelegate(delegate, context), "throw" === context.method)) return ContinueSentinel; context.method = "throw", context.arg = new TypeError("The iterator does not provide a 'throw' method"); } return ContinueSentinel; } var record = tryCatch(method, delegate.iterator, context.arg); if ("throw" === record.type) return context.method = "throw", context.arg = record.arg, context.delegate = null, ContinueSentinel; var info = record.arg; return info ? info.done ? (context[delegate.resultName] = info.value, context.next = delegate.nextLoc, "return" !== context.method && (context.method = "next", context.arg = undefined), context.delegate = null, ContinueSentinel) : info : (context.method = "throw", context.arg = new TypeError("iterator result is not an object"), context.delegate = null, ContinueSentinel); } function pushTryEntry(locs) { var entry = { tryLoc: locs[0] }; 1 in locs && (entry.catchLoc = locs[1]), 2 in locs && (entry.finallyLoc = locs[2], entry.afterLoc = locs[3]), this.tryEntries.push(entry); } function resetTryEntry(entry) { var record = entry.completion || {}; record.type = "normal", delete record.arg, entry.completion = record; } function Context(tryLocsList) { this.tryEntries = [{ tryLoc: "root" }], tryLocsList.forEach(pushTryEntry, this), this.reset(!0); } function values(iterable) { if (iterable) { var iteratorMethod = iterable[iteratorSymbol]; if (iteratorMethod) return iteratorMethod.call(iterable); if ("function" == typeof iterable.next) return iterable; if (!isNaN(iterable.length)) { var i = -1, next = function next() { for (; ++i < iterable.length;) { if (hasOwn.call(iterable, i)) return next.value = iterable[i], next.done = !1, next; } return next.value = undefined, next.done = !0, next; }; return next.next = next; } } return { next: doneResult }; } function doneResult() { return { value: undefined, done: !0 }; } return GeneratorFunction.prototype = GeneratorFunctionPrototype, define(Gp, "constructor", GeneratorFunctionPrototype), define(GeneratorFunctionPrototype, "constructor", GeneratorFunction), GeneratorFunction.displayName = define(GeneratorFunctionPrototype, toStringTagSymbol, "GeneratorFunction"), exports.isGeneratorFunction = function (genFun) { var ctor = "function" == typeof genFun && genFun.constructor; return !!ctor && (ctor === GeneratorFunction || "GeneratorFunction" === (ctor.displayName || ctor.name)); }, exports.mark = function (genFun) { return Object.setPrototypeOf ? Object.setPrototypeOf(genFun, GeneratorFunctionPrototype) : (genFun.__proto__ = GeneratorFunctionPrototype, define(genFun, toStringTagSymbol, "GeneratorFunction")), genFun.prototype = Object.create(Gp), genFun; }, exports.awrap = function (arg) { return { __await: arg }; }, defineIteratorMethods(AsyncIterator.prototype), define(AsyncIterator.prototype, asyncIteratorSymbol, function () { return this; }), exports.AsyncIterator = AsyncIterator, exports.async = function (innerFn, outerFn, self, tryLocsList, PromiseImpl) { void 0 === PromiseImpl && (PromiseImpl = Promise); var iter = new AsyncIterator(wrap(innerFn, outerFn, self, tryLocsList), PromiseImpl); return exports.isGeneratorFunction(outerFn) ? iter : iter.next().then(function (result) { return result.done ? result.value : iter.next(); }); }, defineIteratorMethods(Gp), define(Gp, toStringTagSymbol, "Generator"), define(Gp, iteratorSymbol, function () { return this; }), define(Gp, "toString", function () { return "[object Generator]"; }), exports.keys = function (object) { var keys = []; for (var key in object) { keys.push(key); } return keys.reverse(), function next() { for (; keys.length;) { var key = keys.pop(); if (key in object) return next.value = key, next.done = !1, next; } return next.done = !0, next; }; }, exports.values = values, Context.prototype = { constructor: Context, reset: function reset(skipTempReset) { if (this.prev = 0, this.next = 0, this.sent = this._sent = undefined, this.done = !1, this.delegate = null, this.method = "next", this.arg = undefined, this.tryEntries.forEach(resetTryEntry), !skipTempReset) for (var name in this) { "t" === name.charAt(0) && hasOwn.call(this, name) && !isNaN(+name.slice(1)) && (this[name] = undefined); } }, stop: function stop() { this.done = !0; var rootRecord = this.tryEntries[0].completion; if ("throw" === rootRecord.type) throw rootRecord.arg; return this.rval; }, dispatchException: function dispatchException(exception) { if (this.done) throw exception; var context = this; function handle(loc, caught) { return record.type = "throw", record.arg = exception, context.next = loc, caught && (context.method = "next", context.arg = undefined), !!caught; } for (var i = this.tryEntries.length - 1; i >= 0; --i) { var entry = this.tryEntries[i], record = entry.completion; if ("root" === entry.tryLoc) return handle("end"); if (entry.tryLoc <= this.prev) { var hasCatch = hasOwn.call(entry, "catchLoc"), hasFinally = hasOwn.call(entry, "finallyLoc"); if (hasCatch && hasFinally) { if (this.prev < entry.catchLoc) return handle(entry.catchLoc, !0); if (this.prev < entry.finallyLoc) return handle(entry.finallyLoc); } else if (hasCatch) { if (this.prev < entry.catchLoc) return handle(entry.catchLoc, !0); } else { if (!hasFinally) throw new Error("try statement without catch or finally"); if (this.prev < entry.finallyLoc) return handle(entry.finallyLoc); } } } }, abrupt: function abrupt(type, arg) { for (var i = this.tryEntries.length - 1; i >= 0; --i) { var entry = this.tryEntries[i]; if (entry.tryLoc <= this.prev && hasOwn.call(entry, "finallyLoc") && this.prev < entry.finallyLoc) { var finallyEntry = entry; break; } } finallyEntry && ("break" === type || "continue" === type) && finallyEntry.tryLoc <= arg && arg <= finallyEntry.finallyLoc && (finallyEntry = null); var record = finallyEntry ? finallyEntry.completion : {}; return record.type = type, record.arg = arg, finallyEntry ? (this.method = "next", this.next = finallyEntry.finallyLoc, ContinueSentinel) : this.complete(record); }, complete: function complete(record, afterLoc) { if ("throw" === record.type) throw record.arg; return "break" === record.type || "continue" === record.type ? this.next = record.arg : "return" === record.type ? (this.rval = this.arg = record.arg, this.method = "return", this.next = "end") : "normal" === record.type && afterLoc && (this.next = afterLoc), ContinueSentinel; }, finish: function finish(finallyLoc) { for (var i = this.tryEntries.length - 1; i >= 0; --i) { var entry = this.tryEntries[i]; if (entry.finallyLoc === finallyLoc) return this.complete(entry.completion, entry.afterLoc), resetTryEntry(entry), ContinueSentinel; } }, "catch": function _catch(tryLoc) { for (var i = this.tryEntries.length - 1; i >= 0; --i) { var entry = this.tryEntries[i]; if (entry.tryLoc === tryLoc) { var record = entry.completion; if ("throw" === record.type) { var thrown = record.arg; resetTryEntry(entry); } return thrown; } } throw new Error("illegal catch attempt"); }, delegateYield: function delegateYield(iterable, resultName, nextLoc) { return this.delegate = { iterator: values(iterable), resultName: resultName, nextLoc: nextLoc }, "next" === this.method && (this.arg = undefined), ContinueSentinel; } }, exports; }

function asyncGeneratorStep(gen, resolve, reject, _next, _throw, key, arg) { try { var info = gen[key](arg); var value = info.value; } catch (error) { reject(error); return; } if (info.done) { resolve(value); } else { Promise.resolve(value).then(_next, _throw); } }

function _asyncToGenerator(fn) { return function () { var self = this, args = arguments; return new Promise(function (resolve, reject) { var gen = fn.apply(self, args); function _next(value) { asyncGeneratorStep(gen, resolve, reject, _next, _throw, "next", value); } function _throw(err) { asyncGeneratorStep(gen, resolve, reject, _next, _throw, "throw", err); } _next(undefined); }); }; }








var fetchPlans = function fetchPlans() {
  var filter = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : {};
  var isLoading = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : true;
  return /*#__PURE__*/function () {
    var _ref = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee(dispatch) {
      var url;
      return _regeneratorRuntime().wrap(function _callee$(_context) {
        while (1) {
          switch (_context.prev = _context.next) {
            case 0:
              if (isLoading) {
                dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(true));
              }

              url = _constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.PLANS;

              if (!lodash_isEmpty__WEBPACK_IMPORTED_MODULE_6___default()(filter) && (filter.page || filter.pageSize || filter.search || filter.order_By || filter.created_at)) {
                url += (0,_shared_requestParam__WEBPACK_IMPORTED_MODULE_2__["default"])(filter);
              }

              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].get(url).then(function (response) {
                dispatch({
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.plansActionType.FETCH_PLANS,
                  payload: response.data.data
                });

                if (isLoading) {
                  dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                }
              })["catch"](function (response) {
                var _response$response, _response$response$da;

                if (isLoading) {
                  dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                }

                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$response = response.response) === null || _response$response === void 0 ? void 0 : (_response$response$da = _response$response.data) === null || _response$response$da === void 0 ? void 0 : _response$response$da.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 4:
            case "end":
              return _context.stop();
          }
        }
      }, _callee);
    }));

    return function (_x) {
      return _ref.apply(this, arguments);
    };
  }();
};
var fetchCurrentUserPlan = function fetchCurrentUserPlan() {
  var isLoading = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : true;
  return /*#__PURE__*/function () {
    var _ref2 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee2(dispatch) {
      return _regeneratorRuntime().wrap(function _callee2$(_context2) {
        while (1) {
          switch (_context2.prev = _context2.next) {
            case 0:
              if (isLoading) {
                dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(true));
              }

              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].get(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.CURRENT_PLAN).then(function (response) {
                dispatch({
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.plansActionType.FETCH_USER_CURRENT_PLAN,
                  payload: response.data.data
                });

                if (isLoading) {
                  dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                }
              })["catch"](function (response) {
                var _response$response2, _response$response2$d;

                if (isLoading) {
                  dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                }

                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$response2 = response.response) === null || _response$response2 === void 0 ? void 0 : (_response$response2$d = _response$response2.data) === null || _response$response2$d === void 0 ? void 0 : _response$response2$d.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 2:
            case "end":
              return _context2.stop();
          }
        }
      }, _callee2);
    }));

    return function (_x2) {
      return _ref2.apply(this, arguments);
    };
  }();
};
var fetchPaymentMethods = function fetchPaymentMethods() {
  return /*#__PURE__*/function () {
    var _ref3 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee3(dispatch) {
      return _regeneratorRuntime().wrap(function _callee3$(_context3) {
        while (1) {
          switch (_context3.prev = _context3.next) {
            case 0:
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].get(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.SUBSCRIPTION_PAYMENT_METHODS).then(function (response) {
                dispatch({
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.plansActionType.FETCH_PAYMENT_METHODS,
                  payload: response.data.data
                });
              })["catch"](function (response) {
                var _response$response3, _response$response3$d;

                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$response3 = response.response) === null || _response$response3 === void 0 ? void 0 : (_response$response3$d = _response$response3.data) === null || _response$response3$d === void 0 ? void 0 : _response$response3$d.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 1:
            case "end":
              return _context3.stop();
          }
        }
      }, _callee3);
    }));

    return function (_x3) {
      return _ref3.apply(this, arguments);
    };
  }();
};
var getUserSubscriptions = function getUserSubscriptions() {
  var filter = arguments.length > 0 && arguments[0] !== undefined ? arguments[0] : {};
  var isLoading = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : true;
  return /*#__PURE__*/function () {
    var _ref4 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee4(dispatch) {
      var url;
      return _regeneratorRuntime().wrap(function _callee4$(_context4) {
        while (1) {
          switch (_context4.prev = _context4.next) {
            case 0:
              if (isLoading) {
                dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(true));
              }

              url = _constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.SUBSCRIPTIONS;

              if (!lodash_isEmpty__WEBPACK_IMPORTED_MODULE_6___default()(filter) && (filter.page || filter.pageSize || filter.search || filter.order_By || filter.created_at)) {
                url += (0,_shared_requestParam__WEBPACK_IMPORTED_MODULE_2__["default"])(filter, null, null, null, url, false);
              }

              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].get(url).then(function (response) {
                dispatch({
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.plansActionType.FETCH_USER_SUBSCRIPTIONS,
                  payload: response.data.data
                });
                dispatch((0,_totalRecordAction__WEBPACK_IMPORTED_MODULE_5__.setTotalRecord)(response.data.meta.total !== undefined && response.data.meta.total >= 0 ? response.data.meta.total : response.data.data.total));

                if (isLoading) {
                  dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                }
              })["catch"](function (_ref5) {
                var _response$data;

                var response = _ref5.response;

                if (isLoading) {
                  dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                }

                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data = response.data) === null || _response$data === void 0 ? void 0 : _response$data.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 4:
            case "end":
              return _context4.stop();
          }
        }
      }, _callee4);
    }));

    return function (_x4) {
      return _ref4.apply(this, arguments);
    };
  }();
};
var comparePlans = function comparePlans(planId) {
  return /*#__PURE__*/function () {
    var _ref6 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee5(dispatch) {
      return _regeneratorRuntime().wrap(function _callee5$(_context5) {
        while (1) {
          switch (_context5.prev = _context5.next) {
            case 0:
              dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(true));
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].get("".concat(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.COMPARE, "/").concat(planId)).then(function (response) {
                dispatch({
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.plansActionType.COMPARE_PLANS,
                  payload: response.data.data
                });
                dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
              })["catch"](function (response) {
                var _response$response4, _response$response4$d;

                dispatch((0,_loadingAction__WEBPACK_IMPORTED_MODULE_3__.setLoading)(false));
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$response4 = response.response) === null || _response$response4 === void 0 ? void 0 : (_response$response4$d = _response$response4.data) === null || _response$response4$d === void 0 ? void 0 : _response$response4$d.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 2:
            case "end":
              return _context5.stop();
          }
        }
      }, _callee5);
    }));

    return function (_x5) {
      return _ref6.apply(this, arguments);
    };
  }();
};
var createSubscription = function createSubscription(data, navigate) {
  return /*#__PURE__*/function () {
    var _ref7 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee6(dispatch) {
      return _regeneratorRuntime().wrap(function _callee6$(_context6) {
        while (1) {
          switch (_context6.prev = _context6.next) {
            case 0:
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].post(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.CREATE_SUBSCRIPTION, data).then(function (response) {
                var _response$data2;

                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data2 = response.data) === null || _response$data2 === void 0 ? void 0 : _response$data2.message
                }));
                navigate("/user/dashboard");
              })["catch"](function (_ref8) {
                var _response$data3;

                var response = _ref8.response;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data3 = response.data) === null || _response$data3 === void 0 ? void 0 : _response$data3.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 1:
            case "end":
              return _context6.stop();
          }
        }
      }, _callee6);
    }));

    return function (_x6) {
      return _ref7.apply(this, arguments);
    };
  }();
};
var handleStripePayment = function handleStripePayment(data) {
  return /*#__PURE__*/function () {
    var _ref9 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee7(dispatch) {
      return _regeneratorRuntime().wrap(function _callee7$(_context7) {
        while (1) {
          switch (_context7.prev = _context7.next) {
            case 0:
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].post(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.STRIPE_PAYMENT, data).then(function (response) {
                var _response$data4;

                window.location.href = response.data.data.url;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data4 = response.data) === null || _response$data4 === void 0 ? void 0 : _response$data4.message
                }));
              })["catch"](function (_ref10) {
                var _response$data5;

                var response = _ref10.response;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data5 = response.data) === null || _response$data5 === void 0 ? void 0 : _response$data5.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 1:
            case "end":
              return _context7.stop();
          }
        }
      }, _callee7);
    }));

    return function (_x7) {
      return _ref9.apply(this, arguments);
    };
  }();
};
var handlePaypalPayment = function handlePaypalPayment(data) {
  return /*#__PURE__*/function () {
    var _ref11 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee8(dispatch) {
      return _regeneratorRuntime().wrap(function _callee8$(_context8) {
        while (1) {
          switch (_context8.prev = _context8.next) {
            case 0:
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].post(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.PAYPAL_PAYMENT, data).then(function (response) {
                var _response$data6;

                window.location.href = response.data.data.url;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data6 = response.data) === null || _response$data6 === void 0 ? void 0 : _response$data6.message
                }));
              })["catch"](function (_ref12) {
                var _response$data7;

                var response = _ref12.response;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data7 = response.data) === null || _response$data7 === void 0 ? void 0 : _response$data7.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 1:
            case "end":
              return _context8.stop();
          }
        }
      }, _callee8);
    }));

    return function (_x8) {
      return _ref11.apply(this, arguments);
    };
  }();
};
var handleRazorPayPayment = function handleRazorPayPayment(data, Razorpay) {
  return /*#__PURE__*/function () {
    var _ref13 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee9(dispatch) {
      return _regeneratorRuntime().wrap(function _callee9$(_context9) {
        while (1) {
          switch (_context9.prev = _context9.next) {
            case 0:
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].post(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.RAZORPAY_PAYMENT, data).then(function (response) {
                var _response$data8;

                displayRazorpay(response.data.data, Razorpay, dispatch);
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data8 = response.data) === null || _response$data8 === void 0 ? void 0 : _response$data8.message
                }));
              })["catch"](function (_ref14) {
                var _response$data9;

                var response = _ref14.response;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data9 = response.data) === null || _response$data9 === void 0 ? void 0 : _response$data9.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 1:
            case "end":
              return _context9.stop();
          }
        }
      }, _callee9);
    }));

    return function (_x9) {
      return _ref13.apply(this, arguments);
    };
  }();
};

function displayRazorpay(_x10, _x11, _x12) {
  return _displayRazorpay.apply(this, arguments);
}

function _displayRazorpay() {
  _displayRazorpay = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee11(sessionData, Razorpay, dispatch) {
    var _ref17, key, razorpayOrder, amount, currency, name, email, contact, plan_id, publishableKey, options, paymentObject;

    return _regeneratorRuntime().wrap(function _callee11$(_context11) {
      while (1) {
        switch (_context11.prev = _context11.next) {
          case 0:
            _ref17 = sessionData || {}, key = _ref17.key, razorpayOrder = _ref17.razorpayOrder, amount = _ref17.amount, currency = _ref17.currency, name = _ref17.name, email = _ref17.email, contact = _ref17.contact, plan_id = _ref17.plan_id;
            publishableKey = key || "";

            if (!(!publishableKey || !razorpayOrder || !amount || !currency)) {
              _context11.next = 5;
              break;
            }

            dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
              text: "Unable to initialize Razorpay checkout session.",
              type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
            }));
            return _context11.abrupt("return");

          case 5:
            options = {
              key: publishableKey,
              amount: amount,
              currency: currency,
              name: name,
              description: "Plan Purchase: ".concat(plan_id),
              order_id: razorpayOrder,
              prefill: {
                name: name,
                email: email,
                contact: contact
              },
              theme: {
                color: "#3399cc"
              },
              callback_url: "/razorpay/success",
              modal: {
                ondismiss: function ondismiss() {
                  dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                    text: "Payment not completed.",
                    type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                  }));
                  window.location.href = "/razorpay/failed?order_id=".concat(encodeURIComponent(razorpayOrder));
                }
              }
            };
            paymentObject = new Razorpay(options);
            paymentObject.open();

          case 8:
          case "end":
            return _context11.stop();
        }
      }
    }, _callee11);
  }));
  return _displayRazorpay.apply(this, arguments);
}

var handlePayStackPayment = function handlePayStackPayment(data) {
  return /*#__PURE__*/function () {
    var _ref15 = _asyncToGenerator( /*#__PURE__*/_regeneratorRuntime().mark(function _callee10(dispatch) {
      return _regeneratorRuntime().wrap(function _callee10$(_context10) {
        while (1) {
          switch (_context10.prev = _context10.next) {
            case 0:
              _config_apiConfig__WEBPACK_IMPORTED_MODULE_0__["default"].post(_constants__WEBPACK_IMPORTED_MODULE_1__.apiBaseURL.PAYSTACK_PAYMENT, data).then(function (response) {
                var _response$data10;

                window.location.href = response.data.data.url;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data10 = response.data) === null || _response$data10 === void 0 ? void 0 : _response$data10.message
                }));
              })["catch"](function (_ref16) {
                var _response$data11;

                var response = _ref16.response;
                dispatch((0,_toastAction__WEBPACK_IMPORTED_MODULE_4__.addToast)({
                  text: response === null || response === void 0 ? void 0 : (_response$data11 = response.data) === null || _response$data11 === void 0 ? void 0 : _response$data11.message,
                  type: _constants__WEBPACK_IMPORTED_MODULE_1__.toastType.ERROR
                }));
              });

            case 1:
            case "end":
              return _context10.stop();
          }
        }
      }, _callee10);
    }));

    return function (_x13) {
      return _ref15.apply(this, arguments);
    };
  }();
};

/***/ }),

/***/ "./resources/pos/src/assets/images/manual.svg":
/*!****************************************************!*\
  !*** ./resources/pos/src/assets/images/manual.svg ***!
  \****************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/manual.svg?b6676b8c6a34d787d859069891e2238f");

/***/ }),

/***/ "./resources/pos/src/assets/images/paymentFailed.png":
/*!***********************************************************!*\
  !*** ./resources/pos/src/assets/images/paymentFailed.png ***!
  \***********************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/paymentFailed.png?eeecd24f48ede14d21810ba2596cdbe6");

/***/ }),

/***/ "./resources/pos/src/assets/images/paymentSuccessful.png":
/*!***************************************************************!*\
  !*** ./resources/pos/src/assets/images/paymentSuccessful.png ***!
  \***************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/paymentSuccessful.png?7eeef6e080de4147d9a1eba96aad7ca0");

/***/ }),

/***/ "./resources/pos/src/assets/images/paypal.svg":
/*!****************************************************!*\
  !*** ./resources/pos/src/assets/images/paypal.svg ***!
  \****************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/paypal.svg?5caad9b9ff9c5033056b2c993e9f1ab4");

/***/ }),

/***/ "./resources/pos/src/assets/images/paystack.svg":
/*!******************************************************!*\
  !*** ./resources/pos/src/assets/images/paystack.svg ***!
  \******************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/paystack.svg?f1cf0337e83f4aaa66bd21c0d6c6383c");

/***/ }),

/***/ "./resources/pos/src/assets/images/razorpay.svg":
/*!******************************************************!*\
  !*** ./resources/pos/src/assets/images/razorpay.svg ***!
  \******************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/razorpay.svg?38164d0660146879f4f1aeddf24d98d1");

/***/ }),

/***/ "./resources/pos/src/assets/images/stripe.svg":
/*!****************************************************!*\
  !*** ./resources/pos/src/assets/images/stripe.svg ***!
  \****************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = ("/images/stripe.svg?6836a866b5b0b70cdd59f560e2ff6a7e");

/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/ElementChildren.js":
/*!********************************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/ElementChildren.js ***!
  \********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "forEach": () => (/* binding */ forEach),
/* harmony export */   "map": () => (/* binding */ map)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");

/**
 * Iterates through children that are typically specified as `props.children`,
 * but only maps over children that are "valid elements".
 *
 * The mapFunction provided index will be normalised to the components mapped,
 * so an invalid component would not increase the index.
 *
 */

function map(children, func) {
  var index = 0;
  return react__WEBPACK_IMPORTED_MODULE_0__.Children.map(children, function (child) {
    return react__WEBPACK_IMPORTED_MODULE_0__.isValidElement(child) ? func(child, index++) : child;
  });
}
/**
 * Iterates through children that are "valid elements".
 *
 * The provided forEachFunc(child, index) will be called for each
 * leaf child with the index reflecting the position relative to "valid components".
 */


function forEach(children, func) {
  var index = 0;
  react__WEBPACK_IMPORTED_MODULE_0__.Children.forEach(children, function (child) {
    if (react__WEBPACK_IMPORTED_MODULE_0__.isValidElement(child)) func(child, index++);
  });
}



/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/Tab.js":
/*!********************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/Tab.js ***!
  \********************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _babel_runtime_helpers_esm_inheritsLoose__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @babel/runtime/helpers/esm/inheritsLoose */ "./node_modules/@babel/runtime/helpers/esm/inheritsLoose.js");
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var _TabContainer__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./TabContainer */ "./node_modules/react-bootstrap-v5/lib/esm/TabContainer.js");
/* harmony import */ var _TabContent__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./TabContent */ "./node_modules/react-bootstrap-v5/lib/esm/TabContent.js");
/* harmony import */ var _TabPane__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./TabPane */ "./node_modules/react-bootstrap-v5/lib/esm/TabPane.js");






/* eslint-disable react/require-render-return, react/no-unused-prop-types */
var Tab = /*#__PURE__*/function (_React$Component) {
  (0,_babel_runtime_helpers_esm_inheritsLoose__WEBPACK_IMPORTED_MODULE_0__["default"])(Tab, _React$Component);

  function Tab() {
    return _React$Component.apply(this, arguments) || this;
  }

  var _proto = Tab.prototype;

  _proto.render = function render() {
    throw new Error('ReactBootstrap: The `Tab` component is not meant to be rendered! ' + "It's an abstract component that is only valid as a direct Child of the `Tabs` Component. " + 'For custom tabs components use TabPane and TabsContainer directly');
    return null;
  };

  return Tab;
}(react__WEBPACK_IMPORTED_MODULE_1__.Component);

Tab.Container = _TabContainer__WEBPACK_IMPORTED_MODULE_2__["default"];
Tab.Content = _TabContent__WEBPACK_IMPORTED_MODULE_3__["default"];
Tab.Pane = _TabPane__WEBPACK_IMPORTED_MODULE_4__["default"];
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (Tab);

/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/TabContainer.js":
/*!*****************************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/TabContainer.js ***!
  \*****************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var uncontrollable__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! uncontrollable */ "./node_modules/uncontrollable/lib/esm/index.js");
/* harmony import */ var _TabContext__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./TabContext */ "./node_modules/react-bootstrap-v5/lib/esm/TabContext.js");
/* harmony import */ var _SelectableContext__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./SelectableContext */ "./node_modules/react-bootstrap-v5/lib/esm/SelectableContext.js");





var TabContainer = function TabContainer(props) {
  var _useUncontrolled = (0,uncontrollable__WEBPACK_IMPORTED_MODULE_1__.useUncontrolled)(props, {
    activeKey: 'onSelect'
  }),
      id = _useUncontrolled.id,
      generateCustomChildId = _useUncontrolled.generateChildId,
      onSelect = _useUncontrolled.onSelect,
      activeKey = _useUncontrolled.activeKey,
      transition = _useUncontrolled.transition,
      mountOnEnter = _useUncontrolled.mountOnEnter,
      unmountOnExit = _useUncontrolled.unmountOnExit,
      children = _useUncontrolled.children;

  var generateChildId = (0,react__WEBPACK_IMPORTED_MODULE_0__.useMemo)(function () {
    return generateCustomChildId || function (key, type) {
      return id ? id + "-" + type + "-" + key : null;
    };
  }, [id, generateCustomChildId]);
  var tabContext = (0,react__WEBPACK_IMPORTED_MODULE_0__.useMemo)(function () {
    return {
      onSelect: onSelect,
      activeKey: activeKey,
      transition: transition,
      mountOnEnter: mountOnEnter || false,
      unmountOnExit: unmountOnExit || false,
      getControlledId: function getControlledId(key) {
        return generateChildId(key, 'tabpane');
      },
      getControllerId: function getControllerId(key) {
        return generateChildId(key, 'tab');
      }
    };
  }, [onSelect, activeKey, transition, mountOnEnter, unmountOnExit, generateChildId]);
  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_0__.createElement(_TabContext__WEBPACK_IMPORTED_MODULE_2__["default"].Provider, {
    value: tabContext
  }, /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_0__.createElement(_SelectableContext__WEBPACK_IMPORTED_MODULE_3__["default"].Provider, {
    value: onSelect || null
  }, children));
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (TabContainer);

/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/TabContent.js":
/*!***************************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/TabContent.js ***!
  \***************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @babel/runtime/helpers/esm/extends */ "./node_modules/@babel/runtime/helpers/esm/extends.js");
/* harmony import */ var _babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @babel/runtime/helpers/esm/objectWithoutPropertiesLoose */ "./node_modules/@babel/runtime/helpers/esm/objectWithoutPropertiesLoose.js");
/* harmony import */ var classnames__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! classnames */ "./node_modules/classnames/index.js");
/* harmony import */ var classnames__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(classnames__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var _ThemeProvider__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./ThemeProvider */ "./node_modules/react-bootstrap-v5/lib/esm/ThemeProvider.js");





var TabContent = react__WEBPACK_IMPORTED_MODULE_3__.forwardRef(function (_ref, ref) {
  var bsPrefix = _ref.bsPrefix,
      _ref$as = _ref.as,
      Component = _ref$as === void 0 ? 'div' : _ref$as,
      className = _ref.className,
      props = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(_ref, ["bsPrefix", "as", "className"]);

  var decoratedBsPrefix = (0,_ThemeProvider__WEBPACK_IMPORTED_MODULE_4__.useBootstrapPrefix)(bsPrefix, 'tab-content');
  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(Component, (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({
    ref: ref
  }, props, {
    className: classnames__WEBPACK_IMPORTED_MODULE_2___default()(className, decoratedBsPrefix)
  }));
});
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (TabContent);

/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/TabPane.js":
/*!************************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/TabPane.js ***!
  \************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @babel/runtime/helpers/esm/extends */ "./node_modules/@babel/runtime/helpers/esm/extends.js");
/* harmony import */ var _babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @babel/runtime/helpers/esm/objectWithoutPropertiesLoose */ "./node_modules/@babel/runtime/helpers/esm/objectWithoutPropertiesLoose.js");
/* harmony import */ var classnames__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! classnames */ "./node_modules/classnames/index.js");
/* harmony import */ var classnames__WEBPACK_IMPORTED_MODULE_2___default = /*#__PURE__*/__webpack_require__.n(classnames__WEBPACK_IMPORTED_MODULE_2__);
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var _ThemeProvider__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ./ThemeProvider */ "./node_modules/react-bootstrap-v5/lib/esm/ThemeProvider.js");
/* harmony import */ var _TabContext__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./TabContext */ "./node_modules/react-bootstrap-v5/lib/esm/TabContext.js");
/* harmony import */ var _SelectableContext__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./SelectableContext */ "./node_modules/react-bootstrap-v5/lib/esm/SelectableContext.js");
/* harmony import */ var _Fade__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ./Fade */ "./node_modules/react-bootstrap-v5/lib/esm/Fade.js");









function useTabContext(props) {
  var context = (0,react__WEBPACK_IMPORTED_MODULE_3__.useContext)(_TabContext__WEBPACK_IMPORTED_MODULE_4__["default"]);
  if (!context) return props;

  var activeKey = context.activeKey,
      getControlledId = context.getControlledId,
      getControllerId = context.getControllerId,
      rest = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(context, ["activeKey", "getControlledId", "getControllerId"]);

  var shouldTransition = props.transition !== false && rest.transition !== false;
  var key = (0,_SelectableContext__WEBPACK_IMPORTED_MODULE_5__.makeEventKey)(props.eventKey);
  return (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({}, props, {
    active: props.active == null && key != null ? (0,_SelectableContext__WEBPACK_IMPORTED_MODULE_5__.makeEventKey)(activeKey) === key : props.active,
    id: getControlledId(props.eventKey),
    'aria-labelledby': getControllerId(props.eventKey),
    transition: shouldTransition && (props.transition || rest.transition || _Fade__WEBPACK_IMPORTED_MODULE_6__["default"]),
    mountOnEnter: props.mountOnEnter != null ? props.mountOnEnter : rest.mountOnEnter,
    unmountOnExit: props.unmountOnExit != null ? props.unmountOnExit : rest.unmountOnExit
  });
}

var TabPane = react__WEBPACK_IMPORTED_MODULE_3__.forwardRef(function (props, ref) {
  var _useTabContext = useTabContext(props),
      bsPrefix = _useTabContext.bsPrefix,
      className = _useTabContext.className,
      active = _useTabContext.active,
      onEnter = _useTabContext.onEnter,
      onEntering = _useTabContext.onEntering,
      onEntered = _useTabContext.onEntered,
      onExit = _useTabContext.onExit,
      onExiting = _useTabContext.onExiting,
      onExited = _useTabContext.onExited,
      mountOnEnter = _useTabContext.mountOnEnter,
      unmountOnExit = _useTabContext.unmountOnExit,
      Transition = _useTabContext.transition,
      _useTabContext$as = _useTabContext.as,
      Component = _useTabContext$as === void 0 ? 'div' : _useTabContext$as,
      _ = _useTabContext.eventKey,
      rest = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(_useTabContext, ["bsPrefix", "className", "active", "onEnter", "onEntering", "onEntered", "onExit", "onExiting", "onExited", "mountOnEnter", "unmountOnExit", "transition", "as", "eventKey"]);

  var prefix = (0,_ThemeProvider__WEBPACK_IMPORTED_MODULE_7__.useBootstrapPrefix)(bsPrefix, 'tab-pane');
  if (!active && !Transition && unmountOnExit) return null;
  var pane = /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(Component, (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({}, rest, {
    ref: ref,
    role: "tabpanel",
    "aria-hidden": !active,
    className: classnames__WEBPACK_IMPORTED_MODULE_2___default()(className, prefix, {
      active: active
    })
  }));
  if (Transition) pane = /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(Transition, {
    in: active,
    onEnter: onEnter,
    onEntering: onEntering,
    onEntered: onEntered,
    onExit: onExit,
    onExiting: onExiting,
    onExited: onExited,
    mountOnEnter: mountOnEnter,
    unmountOnExit: unmountOnExit
  }, pane); // We provide an empty the TabContext so `<Nav>`s in `<TabPane>`s don't
  // conflict with the top level one.

  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(_TabContext__WEBPACK_IMPORTED_MODULE_4__["default"].Provider, {
    value: null
  }, /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(_SelectableContext__WEBPACK_IMPORTED_MODULE_5__["default"].Provider, {
    value: null
  }, pane));
});
TabPane.displayName = 'TabPane';
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (TabPane);

/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/Tabs.js":
/*!*********************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/Tabs.js ***!
  \*********************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! @babel/runtime/helpers/esm/extends */ "./node_modules/@babel/runtime/helpers/esm/extends.js");
/* harmony import */ var _babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! @babel/runtime/helpers/esm/objectWithoutPropertiesLoose */ "./node_modules/@babel/runtime/helpers/esm/objectWithoutPropertiesLoose.js");
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var prop_types_extra_lib_isRequiredForA11y__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! prop-types-extra/lib/isRequiredForA11y */ "./node_modules/prop-types-extra/lib/isRequiredForA11y.js");
/* harmony import */ var prop_types_extra_lib_isRequiredForA11y__WEBPACK_IMPORTED_MODULE_3___default = /*#__PURE__*/__webpack_require__.n(prop_types_extra_lib_isRequiredForA11y__WEBPACK_IMPORTED_MODULE_3__);
/* harmony import */ var uncontrollable__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! uncontrollable */ "./node_modules/uncontrollable/lib/esm/index.js");
/* harmony import */ var _Nav__WEBPACK_IMPORTED_MODULE_9__ = __webpack_require__(/*! ./Nav */ "./node_modules/react-bootstrap-v5/lib/esm/Nav.js");
/* harmony import */ var _NavLink__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ./NavLink */ "./node_modules/react-bootstrap-v5/lib/esm/NavLink.js");
/* harmony import */ var _NavItem__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ./NavItem */ "./node_modules/react-bootstrap-v5/lib/esm/NavItem.js");
/* harmony import */ var _TabContainer__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! ./TabContainer */ "./node_modules/react-bootstrap-v5/lib/esm/TabContainer.js");
/* harmony import */ var _TabContent__WEBPACK_IMPORTED_MODULE_10__ = __webpack_require__(/*! ./TabContent */ "./node_modules/react-bootstrap-v5/lib/esm/TabContent.js");
/* harmony import */ var _TabPane__WEBPACK_IMPORTED_MODULE_11__ = __webpack_require__(/*! ./TabPane */ "./node_modules/react-bootstrap-v5/lib/esm/TabPane.js");
/* harmony import */ var _ElementChildren__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./ElementChildren */ "./node_modules/react-bootstrap-v5/lib/esm/ElementChildren.js");












var defaultProps = {
  variant: 'tabs',
  mountOnEnter: false,
  unmountOnExit: false
};

function getDefaultActiveKey(children) {
  var defaultActiveKey;
  (0,_ElementChildren__WEBPACK_IMPORTED_MODULE_5__.forEach)(children, function (child) {
    if (defaultActiveKey == null) {
      defaultActiveKey = child.props.eventKey;
    }
  });
  return defaultActiveKey;
}

function renderTab(child) {
  var _child$props = child.props,
      title = _child$props.title,
      eventKey = _child$props.eventKey,
      disabled = _child$props.disabled,
      tabClassName = _child$props.tabClassName,
      id = _child$props.id;

  if (title == null) {
    return null;
  }

  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_2__.createElement(_NavItem__WEBPACK_IMPORTED_MODULE_6__["default"], {
    as: _NavLink__WEBPACK_IMPORTED_MODULE_7__["default"],
    eventKey: eventKey,
    disabled: disabled,
    id: id,
    className: tabClassName
  }, title);
}

var Tabs = function Tabs(props) {
  var _useUncontrolled = (0,uncontrollable__WEBPACK_IMPORTED_MODULE_4__.useUncontrolled)(props, {
    activeKey: 'onSelect'
  }),
      id = _useUncontrolled.id,
      onSelect = _useUncontrolled.onSelect,
      transition = _useUncontrolled.transition,
      mountOnEnter = _useUncontrolled.mountOnEnter,
      unmountOnExit = _useUncontrolled.unmountOnExit,
      children = _useUncontrolled.children,
      _useUncontrolled$acti = _useUncontrolled.activeKey,
      activeKey = _useUncontrolled$acti === void 0 ? getDefaultActiveKey(children) : _useUncontrolled$acti,
      controlledProps = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(_useUncontrolled, ["id", "onSelect", "transition", "mountOnEnter", "unmountOnExit", "children", "activeKey"]);

  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_2__.createElement(_TabContainer__WEBPACK_IMPORTED_MODULE_8__["default"], {
    id: id,
    activeKey: activeKey,
    onSelect: onSelect,
    transition: transition,
    mountOnEnter: mountOnEnter,
    unmountOnExit: unmountOnExit
  }, /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_2__.createElement(_Nav__WEBPACK_IMPORTED_MODULE_9__["default"], (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({}, controlledProps, {
    role: "tablist",
    as: "nav"
  }), (0,_ElementChildren__WEBPACK_IMPORTED_MODULE_5__.map)(children, renderTab)), /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_2__.createElement(_TabContent__WEBPACK_IMPORTED_MODULE_10__["default"], null, (0,_ElementChildren__WEBPACK_IMPORTED_MODULE_5__.map)(children, function (child) {
    var childProps = (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({}, child.props);

    delete childProps.title;
    delete childProps.disabled;
    delete childProps.tabClassName;
    return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_2__.createElement(_TabPane__WEBPACK_IMPORTED_MODULE_11__["default"], childProps);
  })));
};

Tabs.defaultProps = defaultProps;
Tabs.displayName = 'Tabs';
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (Tabs);

/***/ }),

/***/ "./node_modules/react-razorpay/dist/index.js":
/*!***************************************************!*\
  !*** ./node_modules/react-razorpay/dist/index.js ***!
  \***************************************************/
/***/ (function(__unused_webpack_module, exports, __webpack_require__) {


var __createBinding = (this && this.__createBinding) || (Object.create ? (function(o, m, k, k2) {
    if (k2 === undefined) k2 = k;
    var desc = Object.getOwnPropertyDescriptor(m, k);
    if (!desc || ("get" in desc ? !m.__esModule : desc.writable || desc.configurable)) {
      desc = { enumerable: true, get: function() { return m[k]; } };
    }
    Object.defineProperty(o, k2, desc);
}) : (function(o, m, k, k2) {
    if (k2 === undefined) k2 = k;
    o[k2] = m[k];
}));
var __setModuleDefault = (this && this.__setModuleDefault) || (Object.create ? (function(o, v) {
    Object.defineProperty(o, "default", { enumerable: true, value: v });
}) : function(o, v) {
    o["default"] = v;
});
var __importStar = (this && this.__importStar) || function (mod) {
    if (mod && mod.__esModule) return mod;
    var result = {};
    if (mod != null) for (var k in mod) if (k !== "default" && Object.prototype.hasOwnProperty.call(mod, k)) __createBinding(result, mod, k);
    __setModuleDefault(result, mod);
    return result;
};
var __importDefault = (this && this.__importDefault) || function (mod) {
    return (mod && mod.__esModule) ? mod : { "default": mod };
};
Object.defineProperty(exports, "__esModule", ({ value: true }));
exports.useRazorpay = void 0;
const React = __importStar(__webpack_require__(/*! react */ "./node_modules/react/index.js"));
const razorpay_1 = __importDefault(__webpack_require__(/*! ./razorpay */ "./node_modules/react-razorpay/dist/razorpay.js"));
const NODE_ENV = "development";
const logger = (message, ...args) => {
    if (NODE_ENV === "prod" || NODE_ENV === "production")
        return;
    console.log(`[react-razorpay]:`, message, ...args);
};
const useRazorpay = () => {
    const [isLoading, setIsLoading] = React.useState(false);
    const [error, setError] = React.useState();
    const isClient = typeof window !== "undefined";
    const checkScriptLoaded = () => {
        if (!isClient)
            return false;
        if (!("Razorpay" in window))
            return false;
        return true;
    };
    function loadScript(src) {
        return new Promise((resolve, reject) => {
            const script = window.document.createElement("script");
            script.src = src;
            script.onload = function () {
                resolve();
            };
            script.onerror = function (e) {
                reject(e.toString());
            };
            document.body.appendChild(script);
        });
    }
    React.useEffect(() => {
        logger(`init... (Logs won't appear in production env)`);
        if (!isClient) {
            logger(`server detected! Skipping script loading...`);
            return;
        }
        setIsLoading(true);
        if (!checkScriptLoaded()) {
            logger(`loading script: https://checkout.razorpay.com/v1/checkout.js`);
            loadScript("https://checkout.razorpay.com/v1/checkout.js")
                .then(() => {
                logger(`script loaded success..`);
                setError(undefined);
            })
                .catch((err) => {
                logger(`script loading error`, err);
                if (err instanceof Error) {
                    setError(err.message);
                }
                else {
                    setError(`Unknown Error`);
                }
            })
                .finally(() => setIsLoading(false));
        }
    }, []);
    return { error, isLoading, Razorpay: razorpay_1.default };
};
exports.useRazorpay = useRazorpay;
//# sourceMappingURL=index.js.map

/***/ }),

/***/ "./node_modules/react-razorpay/dist/razorpay.js":
/*!******************************************************!*\
  !*** ./node_modules/react-razorpay/dist/razorpay.js ***!
  \******************************************************/
/***/ ((__unused_webpack_module, exports) => {


Object.defineProperty(exports, "__esModule", ({ value: true }));
class Razorpay {
    constructor(options) {
        this.instance = undefined;
        this.options = options;
        if (typeof window !== "undefined")
            this.instance = new window.Razorpay(this.options);
    }
    on(event, cb) {
        if (!this.instance)
            throw new Error(`Razorpay Instance in not ready`);
        this.instance.on(event, cb);
    }
    open() {
        if (!this.instance)
            throw new Error(`Razorpay Instance in not ready`);
        this.instance.open();
    }
}
exports["default"] = Razorpay;
//# sourceMappingURL=razorpay.js.map

/***/ })

}]);