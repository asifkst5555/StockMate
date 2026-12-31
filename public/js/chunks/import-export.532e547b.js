"use strict";
(self["webpackChunk"] = self["webpackChunk"] || []).push([["import-export"],{

/***/ "./resources/pos/src/components/header/HeaderTitle.js":
/*!************************************************************!*\
  !*** ./resources/pos/src/components/header/HeaderTitle.js ***!
  \************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_router_dom__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! react-router-dom */ "./node_modules/react-router-dom/index.js");
/* harmony import */ var _shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ../../shared/sharedMethod */ "./resources/pos/src/shared/sharedMethod.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");
var _jsxFileName = "/Users/macminim4/Projects/StockMate/resources/pos/src/components/header/HeaderTitle.js",
    _this = undefined;







var HeaderTitle = function HeaderTitle(props) {
  var title = props.title,
      subtitle = props.subtitle,
      to = props.to,
      button = props.button,
      handleBackButton = props.handleBackButton,
      editLink = props.editLink;
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
    className: "d-md-flex align-items-center justify-content-between mb-5",
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
      children: [title ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("h1", {
        className: "mb-0",
        children: title
      }) : '', subtitle ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("p", {
        className: "text-muted small mb-0 mt-1",
        children: subtitle
      }) : null]
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsxs)("div", {
      className: "text-end mt-4 mt-md-0",
      children: [editLink ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_3__.Link, {
        to: editLink,
        className: "btn btn-outline-primary me-2",
        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)('globally.edit-btn')
      }) : null, button ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)("button", {
        className: "btn btn-outline-primary",
        onClick: handleBackButton,
        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)('globally.back-btn')
      }) : to ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_2__.jsx)(react_router_dom__WEBPACK_IMPORTED_MODULE_3__.Link, {
        to: to,
        className: "btn btn-outline-primary",
        children: (0,_shared_sharedMethod__WEBPACK_IMPORTED_MODULE_1__.getFormattedMessage)('globally.back-btn')
      }) : null]
    })]
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (HeaderTitle);

/***/ }),

/***/ "./resources/pos/src/components/importExport/CustomExportPage.js":
/*!***********************************************************************!*\
  !*** ./resources/pos/src/components/importExport/CustomExportPage.js ***!
  \***********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/objectSpread2.js */ "./node_modules/@babel/runtime/helpers/esm/objectSpread2.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_toConsumableArray_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/toConsumableArray.js */ "./node_modules/@babel/runtime/helpers/esm/toConsumableArray.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/regeneratorRuntime.js */ "./node_modules/@babel/runtime/helpers/esm/regeneratorRuntime.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/asyncToGenerator.js */ "./node_modules/@babel/runtime/helpers/esm/asyncToGenerator.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/slicedToArray.js */ "./node_modules/@babel/runtime/helpers/esm/slicedToArray.js");
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var _MasterLayout__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ../MasterLayout */ "./resources/pos/src/components/MasterLayout.js");
/* harmony import */ var _header_HeaderTitle__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! ../header/HeaderTitle */ "./resources/pos/src/components/header/HeaderTitle.js");
/* harmony import */ var _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__ = __webpack_require__(/*! ../../config/apiConfig */ "./resources/pos/src/config/apiConfig.js");
/* harmony import */ var _importExportApi__WEBPACK_IMPORTED_MODULE_10__ = __webpack_require__(/*! ./importExportApi */ "./resources/pos/src/components/importExport/importExportApi.js");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");






var _jsxFileName = "/Users/macminim4/Projects/StockMate/resources/pos/src/components/importExport/CustomExportPage.js",
    _this = undefined;










var FILTER_OPERATORS = [{
  value: "=",
  label: "Equals (=)"
}, {
  value: "!=",
  label: "Not Equals (!=)"
}, {
  value: ">",
  label: "Greater Than (>)"
}, {
  value: ">=",
  label: "Greater or Equal (>=)"
}, {
  value: "<",
  label: "Less Than (<)"
}, {
  value: "<=",
  label: "Less or Equal (<=)"
}, {
  value: "between",
  label: "Between (a,b)"
}, {
  value: "in",
  label: "In List (a,b,c)"
}, {
  value: "contains",
  label: "Contains"
}, {
  value: "is_null",
  label: "Is Empty / Null"
}];

var parseFilterValue = function parseFilterValue(operator, rawValue) {
  if (operator === "is_null") {
    return null;
  }

  if (operator === "between" || operator === "in") {
    return String(rawValue).split(",").map(function (v) {
      return v.trim();
    }).filter(Boolean);
  }

  return rawValue;
};

var CustomExportPage = function CustomExportPage() {
  var _ref23, _previewData$row_coun, _previewData$rows;

  var stores = (0,react_redux__WEBPACK_IMPORTED_MODULE_6__.useSelector)(function (state) {
    return state.stores;
  });
  var activeStoreId = (0,react__WEBPACK_IMPORTED_MODULE_5__.useMemo)(function () {
    return (0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.resolveActiveStoreId)(stores);
  }, [stores]);

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)({}),
      _useState2 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState, 2),
      modules = _useState2[0],
      setModules = _useState2[1];

  var _useState3 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(""),
      _useState4 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState3, 2),
      selectedModule = _useState4[0],
      setSelectedModule = _useState4[1];

  var _useState5 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)([]),
      _useState6 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState5, 2),
      selectedColumns = _useState6[0],
      setSelectedColumns = _useState6[1];

  var _useState7 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)([]),
      _useState8 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState7, 2),
      filters = _useState8[0],
      setFilters = _useState8[1];

  var _useState9 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(""),
      _useState10 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState9, 2),
      sortBy = _useState10[0],
      setSortBy = _useState10[1];

  var _useState11 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)("desc"),
      _useState12 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState11, 2),
      sortDir = _useState12[0],
      setSortDir = _useState12[1];

  var _useState13 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)("all"),
      _useState14 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState13, 2),
      recordScope = _useState14[0],
      setRecordScope = _useState14[1];

  var _useState15 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(""),
      _useState16 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState15, 2),
      selectedIdsText = _useState16[0],
      setSelectedIdsText = _useState16[1];

  var _useState17 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)("xlsx"),
      _useState18 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState17, 2),
      format = _useState18[0],
      setFormat = _useState18[1];

  var _useState19 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(false),
      _useState20 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState19, 2),
      queueExport = _useState20[0],
      setQueueExport = _useState20[1];

  var _useState21 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(null),
      _useState22 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState21, 2),
      previewData = _useState22[0],
      setPreviewData = _useState22[1];

  var _useState23 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)([]),
      _useState24 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState23, 2),
      exportHistory = _useState24[0],
      setExportHistory = _useState24[1];

  var _useState25 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(false),
      _useState26 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState25, 2),
      loadingModules = _useState26[0],
      setLoadingModules = _useState26[1];

  var _useState27 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(false),
      _useState28 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState27, 2),
      loadingAction = _useState28[0],
      setLoadingAction = _useState28[1];

  var _useState29 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(""),
      _useState30 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState29, 2),
      errorMsg = _useState30[0],
      setErrorMsg = _useState30[1];

  var _useState31 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(""),
      _useState32 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState31, 2),
      successMsg = _useState32[0],
      setSuccessMsg = _useState32[1];

  var currentModuleDef = modules[selectedModule] || null;
  var availableFields = (0,react__WEBPACK_IMPORTED_MODULE_5__.useMemo)(function () {
    return Object.entries((currentModuleDef === null || currentModuleDef === void 0 ? void 0 : currentModuleDef.fields) || {});
  }, [currentModuleDef]);
  var supportedFormats = (currentModuleDef === null || currentModuleDef === void 0 ? void 0 : currentModuleDef.formats) || ["xlsx", "csv"];
  var loadExportHistory = (0,react__WEBPACK_IMPORTED_MODULE_5__.useCallback)( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee() {
    var _res$data, res;

    return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee$(_context) {
      while (1) {
        switch (_context.prev = _context.next) {
          case 0:
            if (activeStoreId) {
              _context.next = 2;
              break;
            }

            return _context.abrupt("return");

          case 2:
            _context.prev = 2;
            _context.next = 5;
            return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].get("custom-reports/exports?store_id=".concat(activeStoreId));

          case 5:
            res = _context.sent;
            setExportHistory((res === null || res === void 0 ? void 0 : (_res$data = res.data) === null || _res$data === void 0 ? void 0 : _res$data.data) || []);
            _context.next = 12;
            break;

          case 9:
            _context.prev = 9;
            _context.t0 = _context["catch"](2);
            setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.extractApiError)(_context.t0, "Unable to load export history."));

          case 12:
          case "end":
            return _context.stop();
        }
      }
    }, _callee, null, [[2, 9]]);
  })), [activeStoreId]);
  (0,react__WEBPACK_IMPORTED_MODULE_5__.useEffect)(function () {
    var mounted = true;

    var loadModules = /*#__PURE__*/function () {
      var _ref2 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee2() {
        var _res$data2, _data$firstKey, res, data, firstKey;

        return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee2$(_context2) {
          while (1) {
            switch (_context2.prev = _context2.next) {
              case 0:
                setLoadingModules(true);
                _context2.prev = 1;
                _context2.next = 4;
                return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].get("custom-reports/modules");

              case 4:
                res = _context2.sent;
                data = (res === null || res === void 0 ? void 0 : (_res$data2 = res.data) === null || _res$data2 === void 0 ? void 0 : _res$data2.data) || {};

                if (mounted) {
                  _context2.next = 8;
                  break;
                }

                return _context2.abrupt("return");

              case 8:
                setModules(data);
                firstKey = Object.keys(data)[0] || "";
                setSelectedModule(firstKey);

                if (firstKey && (_data$firstKey = data[firstKey]) !== null && _data$firstKey !== void 0 && _data$firstKey.fields) {
                  setSelectedColumns(Object.keys(data[firstKey].fields).slice(0, 6));
                }

                _context2.next = 17;
                break;

              case 14:
                _context2.prev = 14;
                _context2.t0 = _context2["catch"](1);

                if (mounted) {
                  setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.extractApiError)(_context2.t0, "Failed to load exportable modules."));
                }

              case 17:
                _context2.prev = 17;
                if (mounted) setLoadingModules(false);
                return _context2.finish(17);

              case 20:
              case "end":
                return _context2.stop();
            }
          }
        }, _callee2, null, [[1, 14, 17, 20]]);
      }));

      return function loadModules() {
        return _ref2.apply(this, arguments);
      };
    }();

    loadModules();
    return function () {
      mounted = false;
    };
  }, []);
  (0,react__WEBPACK_IMPORTED_MODULE_5__.useEffect)(function () {
    loadExportHistory();
  }, [loadExportHistory]);

  var handleModuleChange = function handleModuleChange(modKey) {
    setSelectedModule(modKey);
    var mod = modules[modKey];
    var fieldKeys = Object.keys((mod === null || mod === void 0 ? void 0 : mod.fields) || {});
    setSelectedColumns(fieldKeys.slice(0, 6));
    setFilters([]);
    setSortBy("");
    setPreviewData(null);

    if (mod !== null && mod !== void 0 && mod.formats && !mod.formats.includes(format)) {
      setFormat(mod.formats[0] || "xlsx");
    }
  };

  var toggleColumn = function toggleColumn(fieldKey) {
    setSelectedColumns(function (prev) {
      return prev.includes(fieldKey) ? prev.filter(function (c) {
        return c !== fieldKey;
      }) : [].concat((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_toConsumableArray_js__WEBPACK_IMPORTED_MODULE_1__["default"])(prev), [fieldKey]);
    });
  };

  var addFilterRow = function addFilterRow() {
    var _availableFields$find;

    var firstFilterable = ((_availableFields$find = availableFields.find(function (_ref3) {
      var _ref4 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref3, 2),
          meta = _ref4[1];

      return meta.filterable;
    })) === null || _availableFields$find === void 0 ? void 0 : _availableFields$find[0]) || "";
    if (!firstFilterable) return;
    setFilters(function (prev) {
      return [].concat((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_toConsumableArray_js__WEBPACK_IMPORTED_MODULE_1__["default"])(prev), [{
        field: firstFilterable,
        operator: "=",
        value: ""
      }]);
    });
  };

  var updateFilterRow = function updateFilterRow(idx, patch) {
    setFilters(function (prev) {
      return prev.map(function (row, i) {
        return i === idx ? (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_0__["default"])((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_0__["default"])({}, row), patch) : row;
      });
    });
  };

  var removeFilterRow = function removeFilterRow(idx) {
    setFilters(function (prev) {
      return prev.filter(function (_, i) {
        return i !== idx;
      });
    });
  };

  var buildConfig = function buildConfig() {
    var parsedIds = recordScope === "selected" ? selectedIdsText.split(",").map(function (v) {
      return parseInt(v.trim(), 10);
    }).filter(function (n) {
      return !Number.isNaN(n) && n > 0;
    }) : [];
    var normalizedFilters = filters.filter(function (f) {
      return f.field;
    }).map(function (f) {
      return {
        field: f.field,
        operator: f.operator,
        value: parseFilterValue(f.operator, f.value)
      };
    });
    return {
      columns: selectedColumns,
      filters: normalizedFilters.length > 0 ? {
        logic: "AND",
        conditions: normalizedFilters
      } : [],
      sort_by: sortBy || null,
      sort_dir: sortDir,
      selected_ids: parsedIds
    };
  };

  var handlePreview = /*#__PURE__*/function () {
    var _ref5 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee3() {
      var _res$data3, res;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee3$(_context3) {
        while (1) {
          switch (_context3.prev = _context3.next) {
            case 0:
              setErrorMsg("");
              setSuccessMsg("");

              if (activeStoreId) {
                _context3.next = 5;
                break;
              }

              setErrorMsg("No active store selected.");
              return _context3.abrupt("return");

            case 5:
              if (!(selectedColumns.length === 0)) {
                _context3.next = 8;
                break;
              }

              setErrorMsg("Select at least one column to preview.");
              return _context3.abrupt("return");

            case 8:
              setLoadingAction(true);
              _context3.prev = 9;
              _context3.next = 12;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("custom-reports/preview", {
                store_id: activeStoreId,
                module: selectedModule,
                config: buildConfig()
              });

            case 12:
              res = _context3.sent;
              setPreviewData((res === null || res === void 0 ? void 0 : (_res$data3 = res.data) === null || _res$data3 === void 0 ? void 0 : _res$data3.data) || {
                columns: [],
                rows: []
              });
              _context3.next = 19;
              break;

            case 16:
              _context3.prev = 16;
              _context3.t0 = _context3["catch"](9);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.extractApiError)(_context3.t0, "Failed to generate export preview."));

            case 19:
              _context3.prev = 19;
              setLoadingAction(false);
              return _context3.finish(19);

            case 22:
            case "end":
              return _context3.stop();
          }
        }
      }, _callee3, null, [[9, 16, 19, 22]]);
    }));

    return function handlePreview() {
      return _ref5.apply(this, arguments);
    };
  }();

  var handleRunExport = /*#__PURE__*/function () {
    var _ref6 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee4() {
      var _res$data4, res, job;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee4$(_context4) {
        while (1) {
          switch (_context4.prev = _context4.next) {
            case 0:
              setErrorMsg("");
              setSuccessMsg("");

              if (activeStoreId) {
                _context4.next = 5;
                break;
              }

              setErrorMsg("No active store selected.");
              return _context4.abrupt("return");

            case 5:
              if (!(selectedColumns.length === 0)) {
                _context4.next = 8;
                break;
              }

              setErrorMsg("Select at least one column to export.");
              return _context4.abrupt("return");

            case 8:
              if (!(recordScope === "selected" && !selectedIdsText.trim())) {
                _context4.next = 11;
                break;
              }

              setErrorMsg("Enter at least one record ID or switch to All Matching Records.");
              return _context4.abrupt("return");

            case 11:
              setLoadingAction(true);
              _context4.prev = 12;
              _context4.next = 15;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("custom-reports/export", {
                store_id: activeStoreId,
                module: selectedModule,
                format: format,
                config: buildConfig(),
                queue: queueExport
              });

            case 15:
              res = _context4.sent;
              job = res === null || res === void 0 ? void 0 : (_res$data4 = res.data) === null || _res$data4 === void 0 ? void 0 : _res$data4.data;
              setSuccessMsg((job === null || job === void 0 ? void 0 : job.status) === "completed" ? "Export #".concat(job.id, " (").concat(format.toUpperCase(), ") completed and ready to download.") : "Export #".concat((job === null || job === void 0 ? void 0 : job.id) || "", " queued (").concat((job === null || job === void 0 ? void 0 : job.status) || "pending", ")."));
              _context4.next = 20;
              return loadExportHistory();

            case 20:
              _context4.next = 25;
              break;

            case 22:
              _context4.prev = 22;
              _context4.t0 = _context4["catch"](12);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.extractApiError)(_context4.t0, "Export request failed."));

            case 25:
              _context4.prev = 25;
              setLoadingAction(false);
              return _context4.finish(25);

            case 28:
            case "end":
              return _context4.stop();
          }
        }
      }, _callee4, null, [[12, 22, 25, 28]]);
    }));

    return function handleRunExport() {
      return _ref6.apply(this, arguments);
    };
  }();

  var handleRefreshJob = /*#__PURE__*/function () {
    var _ref7 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee5(jobId) {
      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee5$(_context5) {
        while (1) {
          switch (_context5.prev = _context5.next) {
            case 0:
              _context5.prev = 0;
              _context5.next = 3;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].get("custom-reports/exports/".concat(jobId));

            case 3:
              _context5.next = 5;
              return loadExportHistory();

            case 5:
              _context5.next = 10;
              break;

            case 7:
              _context5.prev = 7;
              _context5.t0 = _context5["catch"](0);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.extractApiError)(_context5.t0, "Unable to refresh export status."));

            case 10:
            case "end":
              return _context5.stop();
          }
        }
      }, _callee5, null, [[0, 7]]);
    }));

    return function handleRefreshJob(_x) {
      return _ref7.apply(this, arguments);
    };
  }();

  var handleDownload = /*#__PURE__*/function () {
    var _ref8 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee6(job) {
      var ext;
      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee6$(_context6) {
        while (1) {
          switch (_context6.prev = _context6.next) {
            case 0:
              setErrorMsg("");
              _context6.prev = 1;
              ext = job.format || "xlsx";
              _context6.next = 5;
              return (0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.downloadAuthorizedBlob)("custom-reports/exports/".concat(job.id, "/download"), "".concat(job.module, "_export_").concat(job.id, ".").concat(ext));

            case 5:
              _context6.next = 10;
              break;

            case 7:
              _context6.prev = 7;
              _context6.t0 = _context6["catch"](1);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_10__.extractApiError)(_context6.t0, "Download denied or file expired."));

            case 10:
            case "end":
              return _context6.stop();
          }
        }
      }, _callee6, null, [[1, 7]]);
    }));

    return function handleDownload(_x2) {
      return _ref8.apply(this, arguments);
    };
  }();

  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)(_MasterLayout__WEBPACK_IMPORTED_MODULE_7__["default"], {
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)(_header_HeaderTitle__WEBPACK_IMPORTED_MODULE_8__["default"], {
      title: "Custom Data Export"
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
      className: "container-fluid py-3",
      children: [errorMsg && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
        className: "alert alert-danger",
        role: "alert",
        children: errorMsg
      }), successMsg && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
        className: "alert alert-success",
        role: "alert",
        children: successMsg
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
        className: "card mb-4",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
          className: "card-header d-flex justify-content-between align-items-center",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("h5", {
            className: "mb-0",
            children: "Configure Custom Export"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("span", {
            className: "badge bg-light text-dark",
            children: ["Store ID: ", activeStoreId || "N/A"]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "card-body",
          children: loadingModules ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("p", {
            className: "text-muted mb-0",
            children: "Loading export modules..."
          }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)(react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.Fragment, {
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
              className: "row g-3 mb-3",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "col-md-4",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                  className: "form-label fw-semibold",
                  htmlFor: "export-module",
                  children: "Module"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("select", {
                  id: "export-module",
                  className: "form-select",
                  value: selectedModule,
                  onChange: function onChange(e) {
                    return handleModuleChange(e.target.value);
                  },
                  children: Object.entries(modules).map(function (_ref9) {
                    var _ref10 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref9, 2),
                        key = _ref10[0],
                        mod = _ref10[1];

                    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                      value: key,
                      children: mod.label || key
                    }, key);
                  })
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "col-md-2",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                  className: "form-label fw-semibold",
                  htmlFor: "export-format",
                  children: "Format"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("select", {
                  id: "export-format",
                  className: "form-select",
                  value: format,
                  onChange: function onChange(e) {
                    return setFormat(e.target.value);
                  },
                  children: supportedFormats.map(function (fmt) {
                    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                      value: fmt,
                      children: fmt.toUpperCase()
                    }, fmt);
                  })
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                  className: "form-label fw-semibold",
                  htmlFor: "export-sort-by",
                  children: "Sort By"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("select", {
                  id: "export-sort-by",
                  className: "form-select",
                  value: sortBy,
                  onChange: function onChange(e) {
                    return setSortBy(e.target.value);
                  },
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                    value: "",
                    children: "Default (Newest First)"
                  }), availableFields.filter(function (_ref11) {
                    var _ref12 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref11, 2),
                        meta = _ref12[1];

                    return meta.sortable;
                  }).map(function (_ref13) {
                    var _ref14 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref13, 2),
                        key = _ref14[0],
                        meta = _ref14[1];

                    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                      value: key,
                      children: meta.label
                    }, key);
                  })]
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                  className: "form-label fw-semibold",
                  htmlFor: "export-sort-dir",
                  children: "Direction"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("select", {
                  id: "export-sort-dir",
                  className: "form-select",
                  value: sortDir,
                  onChange: function onChange(e) {
                    return setSortDir(e.target.value);
                  },
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                    value: "desc",
                    children: "Descending"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                    value: "asc",
                    children: "Ascending"
                  })]
                })]
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
              className: "mb-3",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "d-flex justify-content-between align-items-center mb-2",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("span", {
                  className: "fw-semibold",
                  children: "Columns"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                  className: "d-flex gap-2",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                    type: "button",
                    className: "btn btn-sm btn-outline-secondary",
                    onClick: function onClick() {
                      return setSelectedColumns(availableFields.map(function (_ref15) {
                        var _ref16 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref15, 1),
                            k = _ref16[0];

                        return k;
                      }));
                    },
                    children: "Select All"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                    type: "button",
                    className: "btn btn-sm btn-outline-secondary",
                    onClick: function onClick() {
                      return setSelectedColumns([]);
                    },
                    children: "Clear"
                  })]
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                className: "row g-2",
                children: availableFields.map(function (_ref17) {
                  var _ref18 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref17, 2),
                      key = _ref18[0],
                      meta = _ref18[1];

                  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                    className: "col-6 col-md-3",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                      className: "form-check",
                      children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("input", {
                        id: "col-".concat(key),
                        type: "checkbox",
                        className: "form-check-input",
                        checked: selectedColumns.includes(key),
                        onChange: function onChange() {
                          return toggleColumn(key);
                        }
                      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                        className: "form-check-label",
                        htmlFor: "col-".concat(key),
                        children: meta.label
                      })]
                    })
                  }, key);
                })
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
              className: "mb-3",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "d-flex justify-content-between align-items-center mb-2",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("span", {
                  className: "fw-semibold",
                  children: "Filters"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                  type: "button",
                  className: "btn btn-sm btn-outline-primary",
                  onClick: addFilterRow,
                  children: "+ Add Filter"
                })]
              }), filters.length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("p", {
                className: "text-muted small mb-0",
                children: "No filters applied \u2014 exports all store records."
              }) : filters.map(function (row, idx) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                  className: "row g-2 mb-2 align-items-center",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                    className: "col-md-4",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("select", {
                      className: "form-select form-select-sm",
                      value: row.field,
                      onChange: function onChange(e) {
                        return updateFilterRow(idx, {
                          field: e.target.value
                        });
                      },
                      children: availableFields.filter(function (_ref19) {
                        var _ref20 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref19, 2),
                            meta = _ref20[1];

                        return meta.filterable;
                      }).map(function (_ref21) {
                        var _ref22 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref21, 2),
                            k = _ref22[0],
                            meta = _ref22[1];

                        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                          value: k,
                          children: meta.label
                        }, k);
                      })
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                    className: "col-md-3",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("select", {
                      className: "form-select form-select-sm",
                      value: row.operator,
                      onChange: function onChange(e) {
                        return updateFilterRow(idx, {
                          operator: e.target.value
                        });
                      },
                      children: FILTER_OPERATORS.map(function (op) {
                        return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                          value: op.value,
                          children: op.label
                        }, op.value);
                      })
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                    className: "col-md-4",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("input", {
                      type: "text",
                      className: "form-control form-control-sm",
                      placeholder: "Value",
                      disabled: row.operator === "is_null",
                      value: row.value,
                      onChange: function onChange(e) {
                        return updateFilterRow(idx, {
                          value: e.target.value
                        });
                      }
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                    className: "col-md-1",
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                      type: "button",
                      className: "btn btn-sm btn-outline-danger",
                      onClick: function onClick() {
                        return removeFilterRow(idx);
                      },
                      children: "\xD7"
                    })
                  })]
                }, idx);
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
              className: "row g-3 align-items-end mb-3",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "col-md-4",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                  className: "form-label fw-semibold",
                  htmlFor: "record-scope",
                  children: "Record Scope"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("select", {
                  id: "record-scope",
                  className: "form-select",
                  value: recordScope,
                  onChange: function onChange(e) {
                    return setRecordScope(e.target.value);
                  },
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                    value: "all",
                    children: "All Matching Records"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("option", {
                    value: "selected",
                    children: "Selected Record IDs"
                  })]
                })]
              }), recordScope === "selected" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                className: "col-md-5",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                  className: "form-label fw-semibold",
                  htmlFor: "selected-ids",
                  children: "Record IDs (comma-separated)"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("input", {
                  id: "selected-ids",
                  type: "text",
                  className: "form-control",
                  placeholder: "e.g. 101, 102, 105",
                  value: selectedIdsText,
                  onChange: function onChange(e) {
                    return setSelectedIdsText(e.target.value);
                  }
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
                className: "col-md-3",
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
                  className: "form-check",
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("input", {
                    id: "queue-export",
                    type: "checkbox",
                    className: "form-check-input",
                    checked: queueExport,
                    onChange: function onChange(e) {
                      return setQueueExport(e.target.checked);
                    }
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("label", {
                    className: "form-check-label",
                    htmlFor: "queue-export",
                    children: "Run in background queue"
                  })]
                })
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
              className: "d-flex gap-2",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                type: "button",
                className: "btn btn-outline-primary",
                disabled: loadingAction,
                onClick: handlePreview,
                children: "Preview Dataset"
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                type: "button",
                className: "btn btn-primary",
                disabled: loadingAction,
                onClick: handleRunExport,
                children: loadingAction ? "Processing..." : "Export ".concat(format.toUpperCase())
              })]
            })]
          })
        })]
      }), previewData && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
        className: "card mb-4",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "card-header",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("h6", {
            className: "mb-0",
            children: ["Preview (", (_ref23 = (_previewData$row_coun = previewData.row_count) !== null && _previewData$row_coun !== void 0 ? _previewData$row_coun : (_previewData$rows = previewData.rows) === null || _previewData$rows === void 0 ? void 0 : _previewData$rows.length) !== null && _ref23 !== void 0 ? _ref23 : 0, " rows)"]
          })
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "table-responsive",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("table", {
            className: "table table-sm table-striped mb-0",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("thead", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("tr", {
                children: (previewData.columns || []).map(function (col) {
                  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                    children: col
                  }, col);
                })
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("tbody", {
              children: (previewData.rows || []).length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("tr", {
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                  colSpan: Math.max(1, (previewData.columns || []).length),
                  className: "text-center text-muted py-3",
                  children: "No matching records found."
                })
              }) : previewData.rows.map(function (r, idx) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("tr", {
                  children: (previewData.columns || []).map(function (col) {
                    var _r$col;

                    return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                      children: (_r$col = r[col]) !== null && _r$col !== void 0 ? _r$col : ""
                    }, col);
                  })
                }, idx);
              })
            })]
          })
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
        className: "card",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("div", {
          className: "card-header d-flex justify-content-between align-items-center",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("h6", {
            className: "mb-0",
            children: "Export Job Progress & Download History"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
            type: "button",
            className: "btn btn-sm btn-outline-secondary",
            onClick: loadExportHistory,
            children: "Refresh"
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("div", {
          className: "table-responsive",
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("table", {
            className: "table table-hover mb-0",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("thead", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("tr", {
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  children: "ID"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  children: "Module"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  children: "Format"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  children: "Status"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  children: "Rows"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  children: "Expires"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("th", {
                  className: "text-end",
                  children: "Actions"
                })]
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("tbody", {
              children: exportHistory.length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("tr", {
                children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                  colSpan: 7,
                  className: "text-center text-muted py-3",
                  children: "No export jobs yet for this store."
                })
              }) : exportHistory.map(function (job) {
                var _job$row_count;

                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("tr", {
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsxs)("td", {
                    children: ["#", job.id]
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                    children: job.module
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                    className: "text-uppercase",
                    children: job.format
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("span", {
                      className: "badge ".concat(job.status === "completed" ? "bg-success" : job.status === "failed" ? "bg-danger" : "bg-warning text-dark"),
                      children: job.status
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                    children: (_job$row_count = job.row_count) !== null && _job$row_count !== void 0 ? _job$row_count : "-"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                    children: job.expires_at ? String(job.expires_at).slice(0, 16) : "-"
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("td", {
                    className: "text-end",
                    children: job.status === "completed" ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                      type: "button",
                      className: "btn btn-sm btn-outline-primary",
                      onClick: function onClick() {
                        return handleDownload(job);
                      },
                      children: "Download"
                    }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_11__.jsx)("button", {
                      type: "button",
                      className: "btn btn-sm btn-outline-secondary",
                      onClick: function onClick() {
                        return handleRefreshJob(job.id);
                      },
                      children: "Check Status"
                    })
                  })]
                }, job.id);
              })
            })]
          })
        })]
      })]
    })]
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (CustomExportPage);

/***/ }),

/***/ "./resources/pos/src/components/importExport/ImportWizardPage.js":
/*!***********************************************************************!*\
  !*** ./resources/pos/src/components/importExport/ImportWizardPage.js ***!
  \***********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "default": () => (__WEBPACK_DEFAULT_EXPORT__)
/* harmony export */ });
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_defineProperty_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/defineProperty.js */ "./node_modules/@babel/runtime/helpers/esm/defineProperty.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/objectSpread2.js */ "./node_modules/@babel/runtime/helpers/esm/objectSpread2.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/regeneratorRuntime.js */ "./node_modules/@babel/runtime/helpers/esm/regeneratorRuntime.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/asyncToGenerator.js */ "./node_modules/@babel/runtime/helpers/esm/asyncToGenerator.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/slicedToArray.js */ "./node_modules/@babel/runtime/helpers/esm/slicedToArray.js");
/* harmony import */ var react__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! react */ "./node_modules/react/index.js");
/* harmony import */ var react_redux__WEBPACK_IMPORTED_MODULE_6__ = __webpack_require__(/*! react-redux */ "./node_modules/react-redux/es/index.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_15__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Alert.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Card.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Form.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Button.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_19__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Spinner.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_20__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Table.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_21__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/Badge.js");
/* harmony import */ var react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_22__ = __webpack_require__(/*! react-bootstrap-v5 */ "./node_modules/react-bootstrap-v5/lib/esm/ProgressBar.js");
/* harmony import */ var _MasterLayout__WEBPACK_IMPORTED_MODULE_7__ = __webpack_require__(/*! ../MasterLayout */ "./resources/pos/src/components/MasterLayout.js");
/* harmony import */ var _header_HeaderTitle__WEBPACK_IMPORTED_MODULE_8__ = __webpack_require__(/*! ../header/HeaderTitle */ "./resources/pos/src/components/header/HeaderTitle.js");
/* harmony import */ var _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__ = __webpack_require__(/*! ../../config/apiConfig */ "./resources/pos/src/config/apiConfig.js");
/* harmony import */ var _store_action_toastAction__WEBPACK_IMPORTED_MODULE_10__ = __webpack_require__(/*! ../../store/action/toastAction */ "./resources/pos/src/store/action/toastAction.js");
/* harmony import */ var _constants__WEBPACK_IMPORTED_MODULE_11__ = __webpack_require__(/*! ../../constants */ "./resources/pos/src/constants/index.js");
/* harmony import */ var _importExportApi__WEBPACK_IMPORTED_MODULE_12__ = __webpack_require__(/*! ./importExportApi */ "./resources/pos/src/components/importExport/importExportApi.js");
/* harmony import */ var _shared_select_ThemedSelect__WEBPACK_IMPORTED_MODULE_13__ = __webpack_require__(/*! ../../shared/select/ThemedSelect */ "./resources/pos/src/shared/select/ThemedSelect.jsx");
/* harmony import */ var react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__ = __webpack_require__(/*! react/jsx-runtime */ "./node_modules/react/jsx-runtime.js");






var _jsxFileName = "/Users/macminim4/Projects/StockMate/resources/pos/src/components/importExport/ImportWizardPage.js",
    _this = undefined;














var ImportWizardPage = function ImportWizardPage() {
  var dispatch = (0,react_redux__WEBPACK_IMPORTED_MODULE_6__.useDispatch)();
  var stores = (0,react_redux__WEBPACK_IMPORTED_MODULE_6__.useSelector)(function (state) {
    return state.stores;
  });
  var storeId = (0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.resolveActiveStoreId)(stores);

  var _useState = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)({}),
      _useState2 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState, 2),
      modules = _useState2[0],
      setModules = _useState2[1];

  var _useState3 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)("products"),
      _useState4 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState3, 2),
      selectedModule = _useState4[0],
      setSelectedModule = _useState4[1];

  var _useState5 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)("operational"),
      _useState6 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState5, 2),
      mode = _useState6[0],
      setMode = _useState6[1];

  var _useState7 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)("skip"),
      _useState8 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState7, 2),
      duplicateStrategy = _useState8[0],
      setDuplicateStrategy = _useState8[1];

  var _useState9 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(null),
      _useState10 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState9, 2),
      file = _useState10[0],
      setFile = _useState10[1];

  var _useState11 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)({}),
      _useState12 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState11, 2),
      mapping = _useState12[0],
      setMapping = _useState12[1];

  var _useState13 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(null),
      _useState14 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState13, 2),
      currentJob = _useState14[0],
      setCurrentJob = _useState14[1];

  var _useState15 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(null),
      _useState16 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState15, 2),
      previewData = _useState16[0],
      setPreviewData = _useState16[1];

  var _useState17 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(null),
      _useState18 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState17, 2),
      reconcileData = _useState18[0],
      setReconcileData = _useState18[1];

  var _useState19 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)([]),
      _useState20 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState19, 2),
      history = _useState20[0],
      setHistory = _useState20[1];

  var _useState21 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(false),
      _useState22 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState21, 2),
      loading = _useState22[0],
      setLoading = _useState22[1];

  var _useState23 = (0,react__WEBPACK_IMPORTED_MODULE_5__.useState)(""),
      _useState24 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_useState23, 2),
      errorMsg = _useState24[0],
      setErrorMsg = _useState24[1];

  var loadModulesAndHistory = /*#__PURE__*/function () {
    var _ref = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee() {
      var _modRes$data, _histRes$data, _yield$Promise$all, _yield$Promise$all2, modRes, histRes, modMap, keys;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee$(_context) {
        while (1) {
          switch (_context.prev = _context.next) {
            case 0:
              if (storeId) {
                _context.next = 2;
                break;
              }

              return _context.abrupt("return");

            case 2:
              _context.prev = 2;
              _context.next = 5;
              return Promise.all([_config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].get("import-jobs/modules"), _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].get("import-jobs?store_id=".concat(storeId))]);

            case 5:
              _yield$Promise$all = _context.sent;
              _yield$Promise$all2 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_yield$Promise$all, 2);
              modRes = _yield$Promise$all2[0];
              histRes = _yield$Promise$all2[1];
              modMap = (modRes === null || modRes === void 0 ? void 0 : (_modRes$data = modRes.data) === null || _modRes$data === void 0 ? void 0 : _modRes$data.data) || {};
              setModules(modMap);
              keys = Object.keys(modMap);

              if (keys.length > 0 && !modMap[selectedModule]) {
                setSelectedModule(keys[0]);
              }

              setHistory((histRes === null || histRes === void 0 ? void 0 : (_histRes$data = histRes.data) === null || _histRes$data === void 0 ? void 0 : _histRes$data.data) || []);
              _context.next = 19;
              break;

            case 16:
              _context.prev = 16;
              _context.t0 = _context["catch"](2);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.extractApiError)(_context.t0, "Failed to load import modules."));

            case 19:
            case "end":
              return _context.stop();
          }
        }
      }, _callee, null, [[2, 16]]);
    }));

    return function loadModulesAndHistory() {
      return _ref.apply(this, arguments);
    };
  }();

  (0,react__WEBPACK_IMPORTED_MODULE_5__.useEffect)(function () {
    loadModulesAndHistory();
  }, [storeId]);
  var activeModuleDef = modules[selectedModule] || {};
  var supportedModes = activeModuleDef.supported_modes || ["operational"];
  var duplicateStrategies = activeModuleDef.duplicate_strategies || ["skip"];
  (0,react__WEBPACK_IMPORTED_MODULE_5__.useEffect)(function () {
    if (supportedModes.length > 0 && !supportedModes.includes(mode)) {
      setMode(supportedModes[0]);
    }

    if (duplicateStrategies.length > 0 && !duplicateStrategies.includes(duplicateStrategy)) {
      setDuplicateStrategy(duplicateStrategies[0]);
    }
  }, [selectedModule, modules]);

  var handleUploadAndPreview = /*#__PURE__*/function () {
    var _ref2 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee2(e) {
      var _createRes$data, _prevRes$data, formData, createRes, job, prevRes;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee2$(_context2) {
        while (1) {
          switch (_context2.prev = _context2.next) {
            case 0:
              e.preventDefault();

              if (!(!storeId || !file)) {
                _context2.next = 4;
                break;
              }

              setErrorMsg("Please select an active store and a CSV/XLSX file.");
              return _context2.abrupt("return");

            case 4:
              setLoading(true);
              setErrorMsg("");
              setPreviewData(null);
              setReconcileData(null);
              _context2.prev = 8;
              formData = new FormData();
              formData.append("store_id", storeId);
              formData.append("module", selectedModule);
              formData.append("mode", mode);
              formData.append("duplicate_strategy", duplicateStrategy);
              formData.append("file", file);
              _context2.next = 17;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("import-jobs", formData, {
                headers: {
                  "Content-Type": "multipart/form-data"
                }
              });

            case 17:
              createRes = _context2.sent;
              job = createRes === null || createRes === void 0 ? void 0 : (_createRes$data = createRes.data) === null || _createRes$data === void 0 ? void 0 : _createRes$data.data;
              setCurrentJob(job);
              _context2.next = 22;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("import-jobs/".concat(job.id, "/preview"), {
                mapping: mapping
              });

            case 22:
              prevRes = _context2.sent;
              setPreviewData(prevRes === null || prevRes === void 0 ? void 0 : (_prevRes$data = prevRes.data) === null || _prevRes$data === void 0 ? void 0 : _prevRes$data.data);
              dispatch((0,_store_action_toastAction__WEBPACK_IMPORTED_MODULE_10__.addToast)({
                text: "Dry-run preview generated.",
                type: _constants__WEBPACK_IMPORTED_MODULE_11__.toastType.SUCCESS
              }));
              loadModulesAndHistory();
              _context2.next = 31;
              break;

            case 28:
              _context2.prev = 28;
              _context2.t0 = _context2["catch"](8);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.extractApiError)(_context2.t0, "Failed to upload or preview file."));

            case 31:
              _context2.prev = 31;
              setLoading(false);
              return _context2.finish(31);

            case 34:
            case "end":
              return _context2.stop();
          }
        }
      }, _callee2, null, [[8, 28, 31, 34]]);
    }));

    return function handleUploadAndPreview(_x) {
      return _ref2.apply(this, arguments);
    };
  }();

  var handleApplyMappingAndRePreview = /*#__PURE__*/function () {
    var _ref3 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee3() {
      var _prevRes$data2, prevRes;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee3$(_context3) {
        while (1) {
          switch (_context3.prev = _context3.next) {
            case 0:
              if (currentJob) {
                _context3.next = 2;
                break;
              }

              return _context3.abrupt("return");

            case 2:
              setLoading(true);
              setErrorMsg("");
              _context3.prev = 4;
              _context3.next = 7;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("import-jobs/".concat(currentJob.id, "/preview"), {
                mapping: mapping
              });

            case 7:
              prevRes = _context3.sent;
              setPreviewData(prevRes === null || prevRes === void 0 ? void 0 : (_prevRes$data2 = prevRes.data) === null || _prevRes$data2 === void 0 ? void 0 : _prevRes$data2.data);
              dispatch((0,_store_action_toastAction__WEBPACK_IMPORTED_MODULE_10__.addToast)({
                text: "Column mapping applied to preview.",
                type: _constants__WEBPACK_IMPORTED_MODULE_11__.toastType.SUCCESS
              }));
              _context3.next = 15;
              break;

            case 12:
              _context3.prev = 12;
              _context3.t0 = _context3["catch"](4);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.extractApiError)(_context3.t0, "Failed to re-run preview."));

            case 15:
              _context3.prev = 15;
              setLoading(false);
              return _context3.finish(15);

            case 18:
            case "end":
              return _context3.stop();
          }
        }
      }, _callee3, null, [[4, 12, 15, 18]]);
    }));

    return function handleApplyMappingAndRePreview() {
      return _ref3.apply(this, arguments);
    };
  }();

  var handleConfirmProcess = /*#__PURE__*/function () {
    var _ref4 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee4() {
      var _res$data, res;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee4$(_context4) {
        while (1) {
          switch (_context4.prev = _context4.next) {
            case 0:
              if (currentJob) {
                _context4.next = 2;
                break;
              }

              return _context4.abrupt("return");

            case 2:
              setLoading(true);
              setErrorMsg("");
              _context4.prev = 4;
              _context4.next = 7;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("import-jobs/".concat(currentJob.id, "/process"), {
                queue: false
              });

            case 7:
              res = _context4.sent;
              setCurrentJob(res === null || res === void 0 ? void 0 : (_res$data = res.data) === null || _res$data === void 0 ? void 0 : _res$data.data);
              dispatch((0,_store_action_toastAction__WEBPACK_IMPORTED_MODULE_10__.addToast)({
                text: "Import processing completed.",
                type: _constants__WEBPACK_IMPORTED_MODULE_11__.toastType.SUCCESS
              }));
              loadModulesAndHistory();
              _context4.next = 16;
              break;

            case 13:
              _context4.prev = 13;
              _context4.t0 = _context4["catch"](4);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.extractApiError)(_context4.t0, "Import execution failed."));

            case 16:
              _context4.prev = 16;
              setLoading(false);
              return _context4.finish(16);

            case 19:
            case "end":
              return _context4.stop();
          }
        }
      }, _callee4, null, [[4, 13, 16, 19]]);
    }));

    return function handleConfirmProcess() {
      return _ref4.apply(this, arguments);
    };
  }();

  var handleReconcile = /*#__PURE__*/function () {
    var _ref5 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee5(jobId) {
      var _res$data2, res;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee5$(_context5) {
        while (1) {
          switch (_context5.prev = _context5.next) {
            case 0:
              setLoading(true);
              setErrorMsg("");
              _context5.prev = 2;
              _context5.next = 5;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].get("import-jobs/".concat(jobId, "/reconcile"));

            case 5:
              res = _context5.sent;
              setReconcileData(res === null || res === void 0 ? void 0 : (_res$data2 = res.data) === null || _res$data2 === void 0 ? void 0 : _res$data2.data);
              _context5.next = 12;
              break;

            case 9:
              _context5.prev = 9;
              _context5.t0 = _context5["catch"](2);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.extractApiError)(_context5.t0, "Failed to load reconciliation."));

            case 12:
              _context5.prev = 12;
              setLoading(false);
              return _context5.finish(12);

            case 15:
            case "end":
              return _context5.stop();
          }
        }
      }, _callee5, null, [[2, 9, 12, 15]]);
    }));

    return function handleReconcile(_x2) {
      return _ref5.apply(this, arguments);
    };
  }();

  var handleRollback = /*#__PURE__*/function () {
    var _ref6 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_3__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().mark(function _callee6(jobId) {
      var res, _res$data3, _res$data3$data;

      return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_2__["default"])().wrap(function _callee6$(_context6) {
        while (1) {
          switch (_context6.prev = _context6.next) {
            case 0:
              setLoading(true);
              setErrorMsg("");
              _context6.prev = 2;
              _context6.next = 5;
              return _config_apiConfig__WEBPACK_IMPORTED_MODULE_9__["default"].post("import-jobs/".concat(jobId, "/rollback"));

            case 5:
              res = _context6.sent;
              dispatch((0,_store_action_toastAction__WEBPACK_IMPORTED_MODULE_10__.addToast)({
                text: "Import #".concat(jobId, " rolled back safely."),
                type: _constants__WEBPACK_IMPORTED_MODULE_11__.toastType.SUCCESS
              }));

              if ((currentJob === null || currentJob === void 0 ? void 0 : currentJob.id) === jobId) {
                setCurrentJob((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_1__["default"])((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_1__["default"])({}, currentJob), {}, {
                  status: (res === null || res === void 0 ? void 0 : (_res$data3 = res.data) === null || _res$data3 === void 0 ? void 0 : (_res$data3$data = _res$data3.data) === null || _res$data3$data === void 0 ? void 0 : _res$data3$data.status) || "rolled_back"
                }));
              }

              loadModulesAndHistory();
              _context6.next = 14;
              break;

            case 11:
              _context6.prev = 11;
              _context6.t0 = _context6["catch"](2);
              setErrorMsg((0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.extractApiError)(_context6.t0, "Rollback blocked or failed."));

            case 14:
              _context6.prev = 14;
              setLoading(false);
              return _context6.finish(14);

            case 17:
            case "end":
              return _context6.stop();
          }
        }
      }, _callee6, null, [[2, 11, 14, 17]]);
    }));

    return function handleRollback(_x3) {
      return _ref6.apply(this, arguments);
    };
  }();

  var progressPct = currentJob && currentJob.total_rows > 0 ? Math.round(currentJob.processed_rows / currentJob.total_rows * 100) : 0;
  return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(_MasterLayout__WEBPACK_IMPORTED_MODULE_7__["default"], {
    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(_header_HeaderTitle__WEBPACK_IMPORTED_MODULE_8__["default"], {
      title: "Data Import Wizard",
      to: "/user/products"
    }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
      className: "container-fluid py-3",
      children: [errorMsg && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_15__["default"], {
        variant: "danger",
        children: errorMsg
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"], {
        className: "mb-4 shadow-sm",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Header, {
          className: "bg-white fw-bold",
          children: "1. Upload & Configure Import"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Body, {
          children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"], {
            onSubmit: handleUploadAndPreview,
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
              className: "row g-3",
              children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Label, {
                  children: "Module"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(_shared_select_ThemedSelect__WEBPACK_IMPORTED_MODULE_13__["default"], {
                  value: selectedModule,
                  onChange: function onChange(val) {
                    return setSelectedModule(val);
                  },
                  options: Object.entries(modules).map(function (_ref7) {
                    var _ref8 = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_slicedToArray_js__WEBPACK_IMPORTED_MODULE_4__["default"])(_ref7, 2),
                        key = _ref8[0],
                        def = _ref8[1];

                    return {
                      value: key,
                      label: def.label
                    };
                  })
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Label, {
                  children: "Import Mode"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(_shared_select_ThemedSelect__WEBPACK_IMPORTED_MODULE_13__["default"], {
                  value: mode,
                  onChange: function onChange(val) {
                    return setMode(val);
                  },
                  options: supportedModes.map(function (m) {
                    return {
                      value: m,
                      label: m.replace(/_/g, " ").toUpperCase()
                    };
                  })
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Label, {
                  children: "Duplicate Handling"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(_shared_select_ThemedSelect__WEBPACK_IMPORTED_MODULE_13__["default"], {
                  value: duplicateStrategy,
                  onChange: function onChange(val) {
                    return setDuplicateStrategy(val);
                  },
                  options: duplicateStrategies.map(function (s) {
                    return {
                      value: s,
                      label: s.replace(/_/g, " ")
                    };
                  })
                })]
              }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Label, {
                  children: "CSV / XLSX File"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Control, {
                  type: "file",
                  accept: ".csv,.txt,.xlsx,.xls",
                  onChange: function onChange(e) {
                    var _e$target$files;

                    return setFile(((_e$target$files = e.target.files) === null || _e$target$files === void 0 ? void 0 : _e$target$files[0]) || null);
                  }
                })]
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("div", {
              className: "mt-3",
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
                type: "submit",
                variant: "primary",
                disabled: loading || !file,
                children: [loading ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_19__["default"], {
                  animation: "border",
                  size: "sm",
                  className: "me-2"
                }) : null, "Upload & Preview"]
              })
            })]
          })
        })]
      }), previewData && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"], {
        className: "mb-4 shadow-sm",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Header, {
          className: "bg-white d-flex justify-content-between align-items-center",
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("span", {
            className: "fw-bold",
            children: ["2. Header Mapping & Dry-Run Preview (Skipped Blank Rows: ", previewData.skipped_blank_rows, ")"]
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
            className: "d-flex gap-2",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
              size: "sm",
              variant: "outline-secondary",
              onClick: handleApplyMappingAndRePreview,
              disabled: loading,
              children: "Re-Preview with Mapping"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
              size: "sm",
              variant: "success",
              onClick: handleConfirmProcess,
              disabled: loading,
              children: "Confirm & Run Import"
            })]
          })]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Body, {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("div", {
            className: "row g-2 mb-3",
            children: (previewData.headers || []).map(function (hdr) {
              return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
                className: "col-md-3",
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Label, {
                  className: "fs-small text-muted mb-1",
                  children: ["Source: ", hdr]
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_17__["default"].Control, {
                  size: "sm",
                  placeholder: "Map ".concat(hdr, " -> target"),
                  value: mapping[hdr] || "",
                  onChange: function onChange(e) {
                    return setMapping((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_1__["default"])((0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_objectSpread2_js__WEBPACK_IMPORTED_MODULE_1__["default"])({}, mapping), {}, (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_defineProperty_js__WEBPACK_IMPORTED_MODULE_0__["default"])({}, hdr, e.target.value)));
                  }
                })]
              }, hdr);
            })
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_20__["default"], {
            responsive: true,
            bordered: true,
            size: "sm",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("thead", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("tr", {
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Row"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Status"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Data"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Validation Error"
                })]
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("tbody", {
              children: (previewData.preview_rows || []).map(function (r) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("tr", {
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    children: r.row_number
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_21__["default"], {
                      bg: r.valid ? "success" : "danger",
                      children: r.valid ? "Valid" : "Invalid"
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    className: "fs-small",
                    children: JSON.stringify(r.data)
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    className: "text-danger fs-small",
                    children: r.error || "—"
                  })]
                }, r.row_number);
              })
            })]
          })]
        })]
      }), currentJob && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"], {
        className: "mb-4 shadow-sm",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Header, {
          className: "bg-white fw-bold",
          children: ["3. Job Progress \u2014 #", currentJob.id, " (", currentJob.module, ")"]
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Body, {
          children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_22__["default"], {
            now: progressPct,
            label: "".concat(progressPct, "%"),
            className: "mb-2"
          }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("div", {
            className: "d-flex flex-wrap gap-3 align-items-center",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("span", {
              children: ["Status: ", /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_21__["default"], {
                bg: "info",
                children: currentJob.status
              })]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("span", {
              children: ["Total: ", currentJob.total_rows]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("span", {
              className: "text-success",
              children: ["Success: ", currentJob.successful_rows]
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("span", {
              className: "text-danger",
              children: ["Failed: ", currentJob.failed_rows]
            }), currentJob.failed_rows > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
              size: "sm",
              variant: "outline-danger",
              onClick: function onClick() {
                return (0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.downloadAuthorizedBlob)("import-jobs/".concat(currentJob.id, "/failed-csv"), "import_".concat(currentJob.id, "_failed.csv"));
              },
              children: "Download Failed Rows CSV"
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
              size: "sm",
              variant: "outline-primary",
              onClick: function onClick() {
                return handleReconcile(currentJob.id);
              },
              children: "Reconcile"
            }), currentJob.status !== "rolled_back" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
              size: "sm",
              variant: "outline-warning",
              onClick: function onClick() {
                return handleRollback(currentJob.id);
              },
              children: "Controlled Rollback"
            })]
          }), reconcileData && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_15__["default"], {
            variant: "light",
            className: "mt-3 border",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("strong", {
              children: ["Reconciliation Summary (Job #", reconcileData.import_job_id, "):"]
            }), " ", JSON.stringify(reconcileData.metrics)]
          })]
        })]
      }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"], {
        className: "shadow-sm",
        children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Header, {
          className: "bg-white fw-bold",
          children: "Store Import History"
        }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_16__["default"].Body, {
          children: history.length === 0 ? /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("p", {
            className: "text-muted mb-0",
            children: "No import jobs recorded for this store yet."
          }) : /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_20__["default"], {
            responsive: true,
            hover: true,
            size: "sm",
            children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("thead", {
              children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("tr", {
                children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "ID"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Module"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Mode"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Status"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Rows (OK / Fail)"
                }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("th", {
                  children: "Actions"
                })]
              })
            }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("tbody", {
              children: history.map(function (item) {
                return /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("tr", {
                  children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("td", {
                    children: ["#", item.id]
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    children: item.module
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    children: item.mode
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)("td", {
                    children: /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_21__["default"], {
                      bg: "secondary",
                      children: item.status
                    })
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("td", {
                    children: [item.successful_rows, " / ", item.failed_rows]
                  }), /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsxs)("td", {
                    className: "d-flex gap-2",
                    children: [/*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
                      size: "sm",
                      variant: "outline-primary",
                      onClick: function onClick() {
                        return handleReconcile(item.id);
                      },
                      children: "Reconcile"
                    }), item.failed_rows > 0 && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
                      size: "sm",
                      variant: "outline-danger",
                      onClick: function onClick() {
                        return (0,_importExportApi__WEBPACK_IMPORTED_MODULE_12__.downloadAuthorizedBlob)("import-jobs/".concat(item.id, "/failed-csv"), "import_".concat(item.id, "_failed.csv"));
                      },
                      children: "Failed CSV"
                    }), item.status !== "rolled_back" && /*#__PURE__*/(0,react_jsx_runtime__WEBPACK_IMPORTED_MODULE_14__.jsx)(react_bootstrap_v5__WEBPACK_IMPORTED_MODULE_18__["default"], {
                      size: "sm",
                      variant: "outline-warning",
                      onClick: function onClick() {
                        return handleRollback(item.id);
                      },
                      children: "Rollback"
                    })]
                  })]
                }, item.id);
              })
            })]
          })
        })]
      })]
    })]
  });
};

/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (ImportWizardPage);

/***/ }),

/***/ "./resources/pos/src/components/importExport/importExportApi.js":
/*!**********************************************************************!*\
  !*** ./resources/pos/src/components/importExport/importExportApi.js ***!
  \**********************************************************************/
/***/ ((__unused_webpack_module, __webpack_exports__, __webpack_require__) => {

__webpack_require__.r(__webpack_exports__);
/* harmony export */ __webpack_require__.d(__webpack_exports__, {
/* harmony export */   "downloadAuthorizedBlob": () => (/* binding */ downloadAuthorizedBlob),
/* harmony export */   "extractApiError": () => (/* binding */ extractApiError),
/* harmony export */   "resolveActiveStoreId": () => (/* binding */ resolveActiveStoreId)
/* harmony export */ });
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/regeneratorRuntime.js */ "./node_modules/@babel/runtime/helpers/esm/regeneratorRuntime.js");
/* harmony import */ var _Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_1__ = __webpack_require__(/*! ./node_modules/@babel/runtime/helpers/esm/asyncToGenerator.js */ "./node_modules/@babel/runtime/helpers/esm/asyncToGenerator.js");
/* harmony import */ var _config_apiConfig__WEBPACK_IMPORTED_MODULE_2__ = __webpack_require__(/*! ../../config/apiConfig */ "./resources/pos/src/config/apiConfig.js");



var resolveActiveStoreId = function resolveActiveStoreId(stores) {
  if (!Array.isArray(stores) || stores.length === 0) {
    return null;
  }

  var active = stores.find(function (s) {
    var _s$attributes;

    return s === null || s === void 0 ? void 0 : (_s$attributes = s.attributes) === null || _s$attributes === void 0 ? void 0 : _s$attributes.active;
  }) || stores[0];
  return active !== null && active !== void 0 && active.id ? Number(active.id) : null;
};
var extractApiError = function extractApiError(error) {
  var _error$response, _error$response$data, _error$response2, _error$response2$data;

  var fallback = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : "An unexpected error occurred.";
  return (error === null || error === void 0 ? void 0 : (_error$response = error.response) === null || _error$response === void 0 ? void 0 : (_error$response$data = _error$response.data) === null || _error$response$data === void 0 ? void 0 : _error$response$data.message) || (error === null || error === void 0 ? void 0 : (_error$response2 = error.response) === null || _error$response2 === void 0 ? void 0 : (_error$response2$data = _error$response2.data) === null || _error$response2$data === void 0 ? void 0 : _error$response2$data.error) || (error === null || error === void 0 ? void 0 : error.message) || fallback;
};
var downloadAuthorizedBlob = /*#__PURE__*/function () {
  var _ref = (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_asyncToGenerator_js__WEBPACK_IMPORTED_MODULE_1__["default"])( /*#__PURE__*/(0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_0__["default"])().mark(function _callee(url, filename) {
    var response, blobUrl, link;
    return (0,_Users_macminim4_Projects_StockMate_node_modules_babel_runtime_helpers_esm_regeneratorRuntime_js__WEBPACK_IMPORTED_MODULE_0__["default"])().wrap(function _callee$(_context) {
      while (1) {
        switch (_context.prev = _context.next) {
          case 0:
            _context.next = 2;
            return _config_apiConfig__WEBPACK_IMPORTED_MODULE_2__["default"].get(url, {
              responseType: "blob"
            });

          case 2:
            response = _context.sent;
            blobUrl = window.URL.createObjectURL(new Blob([response.data]));
            link = document.createElement("a");
            link.href = blobUrl;
            link.setAttribute("download", filename);
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.URL.revokeObjectURL(blobUrl);

          case 11:
          case "end":
            return _context.stop();
        }
      }
    }, _callee);
  }));

  return function downloadAuthorizedBlob(_x, _x2) {
    return _ref.apply(this, arguments);
  };
}();

/***/ }),

/***/ "./node_modules/react-bootstrap-v5/lib/esm/Badge.js":
/*!**********************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/Badge.js ***!
  \**********************************************************/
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





var defaultProps = {
  pill: false
};
var Badge = react__WEBPACK_IMPORTED_MODULE_3__.forwardRef(function (_ref, ref) {
  var bsPrefix = _ref.bsPrefix,
      bg = _ref.bg,
      pill = _ref.pill,
      text = _ref.text,
      className = _ref.className,
      _ref$as = _ref.as,
      Component = _ref$as === void 0 ? 'span' : _ref$as,
      props = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(_ref, ["bsPrefix", "bg", "pill", "text", "className", "as"]);

  var prefix = (0,_ThemeProvider__WEBPACK_IMPORTED_MODULE_4__.useBootstrapPrefix)(bsPrefix, 'badge');
  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(Component, (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({
    ref: ref
  }, props, {
    className: classnames__WEBPACK_IMPORTED_MODULE_2___default()(className, prefix, pill && "rounded-pill", text && "text-" + text, bg && "bg-" + bg)
  }));
});
Badge.displayName = 'Badge';
Badge.defaultProps = defaultProps;
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (Badge);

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

/***/ "./node_modules/react-bootstrap-v5/lib/esm/ProgressBar.js":
/*!****************************************************************!*\
  !*** ./node_modules/react-bootstrap-v5/lib/esm/ProgressBar.js ***!
  \****************************************************************/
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
/* harmony import */ var _ElementChildren__WEBPACK_IMPORTED_MODULE_5__ = __webpack_require__(/*! ./ElementChildren */ "./node_modules/react-bootstrap-v5/lib/esm/ElementChildren.js");






var ROUND_PRECISION = 1000;
/**
 * Validate that children, if any, are instances of `<ProgressBar>`.
 */

function onlyProgressBar(props, propName, componentName) {
  var children = props[propName];

  if (!children) {
    return null;
  }

  var error = null;
  react__WEBPACK_IMPORTED_MODULE_3__.Children.forEach(children, function (child) {
    if (error) {
      return;
    }
    /**
     * Compare types in a way that works with libraries that patch and proxy
     * components like react-hot-loader.
     *
     * see https://github.com/gaearon/react-hot-loader#checking-element-types
     */


    var element = /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement(ProgressBar, null);
    if (child.type === element.type) return;
    var childType = child.type;
    var childIdentifier = react__WEBPACK_IMPORTED_MODULE_3__.isValidElement(child) ? childType.displayName || childType.name || childType : child;
    error = new Error("Children of " + componentName + " can contain only ProgressBar " + ("components. Found " + childIdentifier + "."));
  });
  return error;
}

var defaultProps = {
  min: 0,
  max: 100,
  animated: false,
  isChild: false,
  srOnly: false,
  striped: false
};

function getPercentage(now, min, max) {
  var percentage = (now - min) / (max - min) * 100;
  return Math.round(percentage * ROUND_PRECISION) / ROUND_PRECISION;
}

function renderProgressBar(_ref, ref) {
  var _classNames;

  var min = _ref.min,
      now = _ref.now,
      max = _ref.max,
      label = _ref.label,
      srOnly = _ref.srOnly,
      striped = _ref.striped,
      animated = _ref.animated,
      className = _ref.className,
      style = _ref.style,
      variant = _ref.variant,
      bsPrefix = _ref.bsPrefix,
      props = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(_ref, ["min", "now", "max", "label", "srOnly", "striped", "animated", "className", "style", "variant", "bsPrefix"]);

  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement("div", (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({
    ref: ref
  }, props, {
    role: "progressbar",
    className: classnames__WEBPACK_IMPORTED_MODULE_2___default()(className, bsPrefix + "-bar", (_classNames = {}, _classNames["bg-" + variant] = variant, _classNames[bsPrefix + "-bar-animated"] = animated, _classNames[bsPrefix + "-bar-striped"] = animated || striped, _classNames)),
    style: (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({
      width: getPercentage(now, min, max) + "%"
    }, style),
    "aria-valuenow": now,
    "aria-valuemin": min,
    "aria-valuemax": max
  }), srOnly ? /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement("span", {
    className: "sr-only"
  }, label) : label);
}

var ProgressBar = react__WEBPACK_IMPORTED_MODULE_3__.forwardRef(function (_ref2, ref) {
  var isChild = _ref2.isChild,
      props = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(_ref2, ["isChild"]);

  props.bsPrefix = (0,_ThemeProvider__WEBPACK_IMPORTED_MODULE_4__.useBootstrapPrefix)(props.bsPrefix, 'progress');

  if (isChild) {
    return renderProgressBar(props, ref);
  }

  var min = props.min,
      now = props.now,
      max = props.max,
      label = props.label,
      srOnly = props.srOnly,
      striped = props.striped,
      animated = props.animated,
      bsPrefix = props.bsPrefix,
      variant = props.variant,
      className = props.className,
      children = props.children,
      wrapperProps = (0,_babel_runtime_helpers_esm_objectWithoutPropertiesLoose__WEBPACK_IMPORTED_MODULE_1__["default"])(props, ["min", "now", "max", "label", "srOnly", "striped", "animated", "bsPrefix", "variant", "className", "children"]);

  return /*#__PURE__*/react__WEBPACK_IMPORTED_MODULE_3__.createElement("div", (0,_babel_runtime_helpers_esm_extends__WEBPACK_IMPORTED_MODULE_0__["default"])({
    ref: ref
  }, wrapperProps, {
    className: classnames__WEBPACK_IMPORTED_MODULE_2___default()(className, bsPrefix)
  }), children ? (0,_ElementChildren__WEBPACK_IMPORTED_MODULE_5__.map)(children, function (child) {
    return (0,react__WEBPACK_IMPORTED_MODULE_3__.cloneElement)(child, {
      isChild: true
    });
  }) : renderProgressBar({
    min: min,
    now: now,
    max: max,
    label: label,
    srOnly: srOnly,
    striped: striped,
    animated: animated,
    bsPrefix: bsPrefix,
    variant: variant
  }, ref));
});
ProgressBar.displayName = 'ProgressBar';
ProgressBar.defaultProps = defaultProps;
/* harmony default export */ const __WEBPACK_DEFAULT_EXPORT__ = (ProgressBar);

/***/ })

}]);