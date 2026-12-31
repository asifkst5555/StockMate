"use strict";
(self["webpackChunk"] = self["webpackChunk"] || []).push([["superadmin-app"],{

/***/ "./resources/pos/src/SuperAdminApp.js":
/*!********************************************!*\
  !*** ./resources/pos/src/SuperAdminApp.js ***!
  \********************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router/index.js");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ./constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var _adminRoutes__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./adminRoutes */ "./resources/pos/src/adminRoutes.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var _shared_components_loaders_TopProgressBar__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./shared/components/loaders/TopProgressBar */ "./resources/pos/src/shared/components/loaders/TopProgressBar.js");
/* harmony import */ var _shared_components_ChunkErrorBoundary__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! ./shared/components/ChunkErrorBoundary */ "./resources/pos/src/shared/components/ChunkErrorBoundary.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
var _jsxFileName = "/Users/macminim4/Projects/StockMate/resources/pos/src/SuperAdminApp.js";











function SuperAdminApp() {
  var _this = this;

  var token = localStorage.getItem(_constants__WEBPACK_IMPORTED_MODULE_1__.Tokens.ADMIN);

  var _useSelector = (0,react_redux__WEBPACK_IMPORTED_MODULE_4__.useSelector)(function (state) {
    return state;
  }),
      loginUser = _useSelector.loginUser;

  (0,react__WEBPACK_IMPORTED_MODULE_0__.useEffect)(function () {
    if ((loginUser === null || loginUser === void 0 ? void 0 : loginUser.roles) !== _constants__WEBPACK_IMPORTED_MODULE_1__.ROLES.SUPER_ADMIN) {
      window.location.href = "/login";
    }
  }, [loginUser]);
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_shared_components_ChunkErrorBoundary__WEBPACK_IMPORTED_MODULE_6__["default"], {
    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(react__WEBPACK_IMPORTED_MODULE_0__.Suspense, {
      fallback: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_shared_components_loaders_TopProgressBar__WEBPACK_IMPORTED_MODULE_5__["default"], {
        isLoading: true
      }),
      children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsxs)(react_router_dom__WEBPACK_IMPORTED_MODULE_8__.Routes, {
        children: [_adminRoutes__WEBPACK_IMPORTED_MODULE_3__.adminRoute.map(function (route, index) {
          return route.ele ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_8__.Route, {
            exact: true,
            path: route.path,
            element: token !== null ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_2__.ProtectedRoute, {
              route: route.path,
              children: route.ele
            }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_8__.Navigate, {
              replace: true,
              to: "/login"
            })
          }, index) : null;
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_8__.Route, {
          path: "*",
          element: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_7__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_8__.Navigate, {
            replace: true,
            to: "/login"
          })
        })]
      })
    })
  });
}

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (SuperAdminApp);

/***/ }),

/***/ "./resources/pos/src/adminRoutes.js":
/*!******************************************!*\
  !*** ./resources/pos/src/adminRoutes.js ***!
  \******************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "adminRoute": () => (/* binding */ adminRoute)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
var _jsxFileName = "/Users/macminim4/Projects/StockMate/resources/pos/src/adminRoutes.js";


var AdminDashboard = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-core */ "superadmin-core").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/dashboard/AdminDashboard */ "./resources/pos/src/components/admin/dashboard/AdminDashboard.jsx"));
});
var Users = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-users */ "superadmin-users").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/users */ "./resources/pos/src/components/admin/users/index.jsx"));
});
var AdminSettings = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-settings */ "superadmin-settings").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/AdminSettings */ "./resources/pos/src/components/admin/AdminSettings/index.jsx"));
});
var Subscriptions = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-subscriptions */ "superadmin-subscriptions").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/subscriptions */ "./resources/pos/src/components/admin/subscriptions/index.jsx"));
});
var CashPayments = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-subscriptions */ "superadmin-subscriptions").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/cash-payments */ "./resources/pos/src/components/admin/cash-payments/index.jsx"));
});
var Plans = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-plans */ "superadmin-plans").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/plans */ "./resources/pos/src/components/admin/plans/index.jsx"));
});
var CreateAdminUser = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-users */ "superadmin-users").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/users/CreateAdminUser */ "./resources/pos/src/components/admin/users/CreateAdminUser.jsx"));
});
var EditAdminUser = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-users */ "superadmin-users").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/users/EditAdminUser */ "./resources/pos/src/components/admin/users/EditAdminUser.jsx"));
});
var CreatePlan = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-plans */ "superadmin-plans").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/plans/CreatePlan */ "./resources/pos/src/components/admin/plans/CreatePlan.jsx"));
});
var EditPlan = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-plans */ "superadmin-plans").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/plans/EditPlan */ "./resources/pos/src/components/admin/plans/EditPlan.jsx"));
});
var PrivateOffers = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-offers */ "superadmin-offers").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/private-offers */ "./resources/pos/src/components/admin/private-offers/index.jsx"));
});
var SubscriptionAuditLogs = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-audit */ "superadmin-audit").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/audit-logs */ "./resources/pos/src/components/admin/audit-logs/index.jsx"));
});
var ModuleRegistry = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-modules */ "superadmin-modules").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/modules/ModuleRegistry */ "./resources/pos/src/components/admin/modules/ModuleRegistry.jsx"));
});
var FeaturesRegistry = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-modules */ "superadmin-modules").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/modules/FeaturesRegistry */ "./resources/pos/src/components/admin/modules/FeaturesRegistry.jsx"));
});
var TenantEntitlements = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-modules */ "superadmin-modules").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/modules/TenantEntitlements */ "./resources/pos/src/components/admin/modules/TenantEntitlements.jsx"));
});
var PaymentSettings = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-settings */ "superadmin-settings").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/AdminSettings/PaymentSettings */ "./resources/pos/src/components/admin/AdminSettings/PaymentSettings.jsx"));
});
var AuthSettings = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-settings */ "superadmin-settings").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/AdminSettings/AuthSettings */ "./resources/pos/src/components/admin/AdminSettings/AuthSettings.jsx"));
});
var TrialSettings = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-settings */ "superadmin-settings").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/AdminSettings/TrialSettings */ "./resources/pos/src/components/admin/AdminSettings/TrialSettings.jsx"));
});
var MailSettings = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-settings */ "superadmin-settings").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/AdminSettings/MailSettings */ "./resources/pos/src/components/admin/AdminSettings/MailSettings.jsx"));
});
var Transactions = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-subscriptions */ "superadmin-subscriptions").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/transactions */ "./resources/pos/src/components/admin/transactions/index.jsx"));
});
var AdminUserDetail = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-users */ "superadmin-users").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/users/AdminUserDetail */ "./resources/pos/src/components/admin/users/AdminUserDetail.jsx"));
});
var HeroSection = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/heroSection */ "./resources/pos/src/components/admin/front-cms/heroSection/index.jsx"));
});
var Services = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/services */ "./resources/pos/src/components/admin/front-cms/services/index.jsx"));
});
var Partners = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/partners */ "./resources/pos/src/components/admin/front-cms/partners/index.jsx"));
});
var WhyChooseUs = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/why-choose-us */ "./resources/pos/src/components/admin/front-cms/why-choose-us/index.jsx"));
});
var Testimonials = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/testimonials */ "./resources/pos/src/components/admin/front-cms/testimonials/index.jsx"));
});
var FAQs = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/FAQs */ "./resources/pos/src/components/admin/front-cms/FAQs/index.jsx"));
});
var ServicesForm = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/services/ServicesForm */ "./resources/pos/src/components/admin/front-cms/services/ServicesForm.jsx"));
});
var PrivacyPolicy = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/pages/PrivacyPolicy */ "./resources/pos/src/components/admin/front-cms/pages/PrivacyPolicy.jsx"));
});
var RefundPolicy = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/pages/RefundPolicy */ "./resources/pos/src/components/admin/front-cms/pages/RefundPolicy.jsx"));
});
var TermsAndConditions = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/pages/TermsAndConditions */ "./resources/pos/src/components/admin/front-cms/pages/TermsAndConditions.jsx"));
});
var Inquiries = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/Inquiries */ "./resources/pos/src/components/admin/Inquiries/index.jsx"));
});
var Features = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/features */ "./resources/pos/src/components/admin/front-cms/features/index.jsx"));
});
var Steps = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-cms */ "superadmin-cms").then(__webpack_require__.bind(__webpack_require__, /*! ./components/admin/front-cms/steps */ "./resources/pos/src/components/admin/front-cms/steps/index.jsx"));
});
var Language = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-shared */ "superadmin-shared").then(__webpack_require__.bind(__webpack_require__, /*! ./components/languages/Language */ "./resources/pos/src/components/languages/Language.js"));
});
var EditLanguageData = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-shared */ "superadmin-shared").then(__webpack_require__.bind(__webpack_require__, /*! ./components/languages/EditLanguageData */ "./resources/pos/src/components/languages/EditLanguageData.js"));
});
var Currencies = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-shared */ "superadmin-shared").then(__webpack_require__.bind(__webpack_require__, /*! ./components/currency/Currencies */ "./resources/pos/src/components/currency/Currencies.js"));
});
var UpdateProfile = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-shared */ "superadmin-shared").then(__webpack_require__.bind(__webpack_require__, /*! ./components/user-profile/UpdateProfile */ "./resources/pos/src/components/user-profile/UpdateProfile.js"));
});
var NotificationsPage = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-shared */ "superadmin-shared").then(__webpack_require__.bind(__webpack_require__, /*! ./components/notifications/NotificationsPage */ "./resources/pos/src/components/notifications/NotificationsPage.js"));
});
var NotificationSettingsPage = /*#__PURE__*/(0,react__WEBPACK_IMPORTED_MODULE_0__.lazy)(function () {
  return __webpack_require__.e(/*! import() | superadmin-shared */ "superadmin-shared").then(__webpack_require__.bind(__webpack_require__, /*! ./components/notifications/NotificationSettingsPage */ "./resources/pos/src/components/notifications/NotificationSettingsPage.js"));
});
var adminRoute = [{
  path: "dashboard",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(AdminDashboard, {}),
  permission: ""
}, {
  path: "users",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Users, {}),
  permission: ""
}, {
  path: "users/create",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(CreateAdminUser, {}),
  permission: ""
}, {
  path: "users/edit/:id",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(EditAdminUser, {}),
  permission: ""
}, {
  path: "users/detail/:id",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(AdminUserDetail, {}),
  permission: ""
}, {
  path: "subscriptions",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Subscriptions, {}),
  permission: ""
}, {
  path: "transactions",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Transactions, {}),
  permission: ""
}, {
  path: "cash-payments",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(CashPayments, {}),
  permission: ""
}, {
  path: "languages",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Language, {}),
  permission: ""
}, {
  path: "languages/:id",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(EditLanguageData, {}),
  permission: ""
}, {
  path: "currencies",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Currencies, {}),
  permission: ""
}, {
  path: "plans",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Plans, {}),
  permission: ""
}, {
  path: "plans/create",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(CreatePlan, {}),
  permission: ""
}, {
  path: "plans/edit/:id",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(EditPlan, {}),
  permission: ""
}, {
  path: "private-offers",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(PrivateOffers, {}),
  permission: ""
}, {
  path: "subscription-audit-logs",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(SubscriptionAuditLogs, {}),
  permission: ""
}, {
  path: "settings",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(AdminSettings, {}),
  permission: ""
}, {
  path: "front-cms/hero-section",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(HeroSection, {}),
  permission: ""
}, {
  path: "front-cms/services",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Services, {}),
  permission: ""
}, {
  path: "front-cms/services/edit/:id",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(ServicesForm, {}),
  permission: ""
}, {
  path: "front-cms/partners",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Partners, {}),
  permission: ""
}, {
  path: "front-cms/why-choose-us",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(WhyChooseUs, {}),
  permission: ""
}, {
  path: "front-cms/testimonials",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Testimonials, {}),
  permission: ""
}, {
  path: "front-cms/faqs",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(FAQs, {}),
  permission: ""
}, {
  path: "front-cms/steps",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Steps, {}),
  permission: ""
}, {
  path: "mail-settings",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(MailSettings, {}),
  permission: ""
}, {
  path: "auth-settings",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(AuthSettings, {}),
  permission: ""
}, {
  path: "payment-settings",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(PaymentSettings, {}),
  permission: ""
}, {
  path: "trial-settings",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(TrialSettings, {}),
  permission: ""
}, {
  path: "modules",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(ModuleRegistry, {}),
  permission: ""
}, {
  path: "features",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(FeaturesRegistry, {}),
  permission: ""
}, {
  path: "tenant-entitlements",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(TenantEntitlements, {}),
  permission: ""
}, {
  path: "profile/edit",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(UpdateProfile, {}),
  permission: ""
}, {
  path: "notifications",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(NotificationsPage, {}),
  permission: ""
}, {
  path: "notification-settings",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(NotificationSettingsPage, {}),
  permission: ""
}, {
  path: "front-cms/pages/privacy-policy",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(PrivacyPolicy, {}),
  permission: ""
}, {
  path: "front-cms/pages/refund-policy",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(RefundPolicy, {}),
  permission: ""
}, {
  path: "front-cms/pages/terms-conditions",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(TermsAndConditions, {}),
  permission: ""
}, {
  path: "front-cms/features",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Features, {}),
  permission: ""
}, {
  path: "inquiries",
  ele: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_1__.jsx)(Inquiries, {}),
  permission: ""
}];

/***/ })

}]);