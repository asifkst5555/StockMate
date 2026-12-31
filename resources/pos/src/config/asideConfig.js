import React from "react";
import { Permissions, ROLES } from "../constants";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import {
    faPieChart,
    faUser,
    faTruck,
    faUserGroup,
    faHome,
    faBoxes,
    faPrint,
    faBookmark,
    faBoxOpen,
    faMoneyCheckDollar,
    faMoneyBills,
    faQuoteRight,
    faDollarSign,
    faReceipt,
    faArrowRight,
    faArrowLeft,
    faEnvelope,
    faCartShopping,
    faChartColumn,
    faGear,
    faMapLocation,
    faBasketShopping,
    faSms,
    faCube,
    faFile,
    faRulerHorizontal,
    faLanguage,
    faShieldHalved,
    faLayerGroup,
    faMoneyBill,
    faTableColumns,
    faMoneyBill1Wave,
    faCircleQuestion,
    faStore,
    faMoneyCheck,
    faDisplay,
    faWarehouse,
    faPercent,
    faSliders,
    faBell,
    faSort,
    faChartLine,
    faCashRegister,
    faTrophy,
    faTriangleExclamation,
    faUsers,
    faTags,
    faCreditCard,
    faFileImport,
    faScaleBalanced,
    faCalendarCheck,
    faRobot,
    faCoins,
} from "@fortawesome/free-solid-svg-icons";
import { getFormattedMessage } from "../shared/sharedMethod";

export const userMenu = [
    {
        title: "dashboard.title",
        name: "dashboard",
        group: "Overview",
        fontIcon: <FontAwesomeIcon icon={faPieChart} />,
        to: "/user/dashboard",
        class: "d-flex",
        permission: [Permissions.VIEW_DASHBOARD, Permissions.MANAGE_DASHBOARD],
        items: [
            {
                title: getFormattedMessage("dashboard.title"),
                to: "/user/dashboard",
            },
        ],
    },
    {
        title: "notifications.title",
        name: "notifications",
        group: "Overview",
        fontIcon: <FontAwesomeIcon icon={faBell} />,
        to: "/user/notifications",
        path: "/user/notification-settings",
        class: "d-flex",
        permission: "",
        isNotifications: true,
        items: [
            {
                title: getFormattedMessage("notifications.title"),
                to: "/user/notifications",
            },
        ],
    },
    {
        title: "sales.title",
        name: "sales",
        group: "Sales & POS",
        fontIcon: <FontAwesomeIcon icon={faCartShopping} />,
        to: "/user/sales",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            salesSubPath: "/user/sales",
            salesReturnSubPath: "/user/sale-return",
            quotationsSubPath: "/user/quotations",
        },
        subMenu: [
            {
                title: "sales.title",
                name: "sales",
                fontIcon: <FontAwesomeIcon icon={faCartShopping} />,
                to: "/user/sales",
                class: "d-flex",
                planFeature: "pos_management",
                permission: [
                    Permissions.VIEW_SALES,
                    Permissions.CREATE_SALES,
                    Permissions.EDIT_SALES,
                    Permissions.DELETE_SALES,
                    Permissions.MANAGE_SALE,
                ],
            },
            {
                title: "sales-return.title",
                name: "sales return",
                fontIcon: <FontAwesomeIcon icon={faArrowRight} />,
                to: "/user/sale-return",
                class: "d-flex",
                planFeature: "pos_management",
                permission: [
                    Permissions.VIEW_SALE_RETURN,
                    Permissions.CREATE_SALE_RETURN,
                    Permissions.EDIT_SALE_RETURN,
                    Permissions.DELETE_SALE_RETURN,
                    Permissions.MANAGE_SALE_RETURN,
                ],
            },
            {
                title: "quotations.title",
                name: "quotations.title",
                fontIcon: <FontAwesomeIcon icon={faBasketShopping} />,
                to: "/user/quotations",
                class: "d-flex",
                planFeature: "pos_management",
                permission: [
                    Permissions.VIEW_QUOTATIONS,
                    Permissions.CREATE_QUOTATIONS,
                    Permissions.EDIT_QUOTATIONS,
                    Permissions.DELETE_QUOTATIONS,
                    Permissions.MANAGE_QUOTATION,
                ],
            },
        ],
    },
    {
        to: "/user/pos",
        class: "d-none",
        name: "pos",
        group: "Sales & POS",
        title: "header.pos.title",
        planFeature: "pos_management",
        permission: [Permissions.VIEW_POS_SCREEN, Permissions.MANAGE_POS_SCREEN],
    },
    {
        title: "products.title",
        name: "products",
        group: "Catalog & Inventory",
        fontIcon: <FontAwesomeIcon icon={faBoxes} />,
        to: "/user/products",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            productsSubPath: "/user/products",
            categoriesSubPath: "/user/product-categories",
            variationsSubPath: "/user/variations",
            brandsSubPath: "/user/brands",
            unitsSubPath: "/user/units",
            baseUnitsSubPath: "/user/base-units",
            barcodeSubPath: "/user/print/barcode",
        },
        subMenu: [
            {
                title: "products.title",
                to: "/user/products",
                name: "products",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faBoxes} />,
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_PRODUCTS,
                    Permissions.CREATE_PRODUCTS,
                    Permissions.EDIT_PRODUCTS,
                    Permissions.DELETE_PRODUCTS,
                    Permissions.MANAGE_PRODUCTS,
                ],
            },
            {
                title: "product.categories.title",
                name: "product categories",
                fontIcon: <FontAwesomeIcon icon={faBoxOpen} />,
                to: "/user/product-categories",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_PRODUCT_CATEGORIES,
                    Permissions.CREATE_PRODUCT_CATEGORIES,
                    Permissions.EDIT_PRODUCT_CATEGORIES,
                    Permissions.DELETE_PRODUCT_CATEGORIES,
                    Permissions.MANAGE_PRODUCT_CATEGORIES,
                ],
            },
            {
                title: "variations.title",
                name: "variations",
                fontIcon: <FontAwesomeIcon icon={faLayerGroup} />,
                to: "/user/variations",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_VARIATIONS,
                    Permissions.CREATE_VARIATIONS,
                    Permissions.EDIT_VARIATIONS,
                    Permissions.DELETE_VARIATIONS,
                    Permissions.MANAGE_VARIATIONS,
                ],
            },
            {
                title: "brands.title",
                name: "brands",
                fontIcon: <FontAwesomeIcon icon={faBookmark} />,
                to: "/user/brands",
                path: "/user/create-brand",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_BRANDS,
                    Permissions.CREATE_BRANDS,
                    Permissions.EDIT_BRANDS,
                    Permissions.DELETE_BRANDS,
                    Permissions.MANAGE_BRANDS,
                ],
            },
            {
                title: "units.title",
                name: "units",
                fontIcon: <FontAwesomeIcon icon={faQuoteRight} />,
                to: "/user/units",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_UNITS,
                    Permissions.CREATE_UNITS,
                    Permissions.EDIT_UNITS,
                    Permissions.DELETE_UNITS,
                    Permissions.MANAGE_UNITS,
                ],
            },
            {
                title: "base-units.title",
                name: "base units",
                fontIcon: <FontAwesomeIcon icon={faRulerHorizontal} />,
                to: "/user/base-units",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_UNITS,
                    Permissions.CREATE_UNITS,
                    Permissions.EDIT_UNITS,
                    Permissions.DELETE_UNITS,
                    Permissions.MANAGE_UNITS,
                ],
            },
            {
                title: "print.barcode.title",
                name: "print barcode",
                fontIcon: <FontAwesomeIcon icon={faPrint} />,
                to: "/user/print/barcode",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.CREATE_PRODUCTS,
                    Permissions.EDIT_PRODUCTS,
                    Permissions.MANAGE_PRODUCTS,
                ],
            },
        ],
    },
    {
        title: "inventory.title",
        name: "inventory",
        group: "Catalog & Inventory",
        fontIcon: <FontAwesomeIcon icon={faWarehouse} />,
        to: "/user/warehouses",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            warehousesSubPath: "/user/warehouses",
            adjustmentsSubPath: "/user/adjustments",
            transfersSubPath: "/user/transfers",
        },
        subMenu: [
            {
                title: "warehouses.title",
                name: "warehouse",
                fontIcon: <FontAwesomeIcon icon={faHome} />,
                to: "/user/warehouses",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_WAREHOUSES,
                    Permissions.CREATE_WAREHOUSES,
                    Permissions.EDIT_WAREHOUSES,
                    Permissions.DELETE_WAREHOUSES,
                    Permissions.MANAGE_WAREHOUSES,
                ],
            },
            {
                title: "adjustments.title",
                name: "adjustments",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                to: "/user/adjustments",
                class: "d-flex",
                planFeature: "adjustments",
                permission: [
                    Permissions.VIEW_ADJUSTMENTS,
                    Permissions.CREATE_ADJUSTMENTS,
                    Permissions.EDIT_ADJUSTMENTS,
                    Permissions.DELETE_ADJUSTMENTS,
                    Permissions.MANAGE_ADJUSTMENTS,
                ],
            },
            {
                title: "transfers.title",
                name: "transfers",
                fontIcon: <FontAwesomeIcon icon={faMapLocation} />,
                to: "/user/transfers",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_TRANSFERS,
                    Permissions.CREATE_TRANSFERS,
                    Permissions.EDIT_TRANSFERS,
                    Permissions.DELETE_TRANSFERS,
                    Permissions.MANAGE_TRANSFERS,
                ],
            },
        ],
    },
    {
        title: "purchases.title",
        name: "purchases",
        group: "Purchases, Finance & People",
        fontIcon: <FontAwesomeIcon icon={faReceipt} />,
        to: "/user/purchases",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            purchasesSubPath: "/user/purchases",
            purchaseReturnSubPath: "/user/purchase-return",
        },
        subMenu: [
            {
                title: "purchases.title",
                name: "purchases",
                fontIcon: <FontAwesomeIcon icon={faReceipt} />,
                to: "/user/purchases",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_PURCHASES,
                    Permissions.CREATE_PURCHASES,
                    Permissions.EDIT_PURCHASES,
                    Permissions.DELETE_PURCHASES,
                    Permissions.MANAGE_PURCHASE,
                ],
            },
            {
                title: "purchases.return.title",
                name: "purchases return",
                fontIcon: <FontAwesomeIcon icon={faArrowLeft} />,
                to: "/user/purchase-return",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_PURCHASE_RETURN,
                    Permissions.CREATE_PURCHASE_RETURN,
                    Permissions.EDIT_PURCHASE_RETURN,
                    Permissions.DELETE_PURCHASE_RETURN,
                    Permissions.MANAGE_PURCHASE_RETURN,
                ],
            },
        ],
    },
    {
        title: "expenses.title",
        name: "expenses",
        group: "Purchases, Finance & People",
        fontIcon: <FontAwesomeIcon icon={faMoneyBills} />,
        to: "/user/expenses",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            expensesSubPath: "/user/expenses",
            recurringExpensesSubPath: "/user/recurring-expenses",
            recurringHistorySubPath: "/user/recurring-expenses/history",
            expenseCategoriesSubPath: "/user/expense-categories",
        },
        subMenu: [
            {
                title: "expenses.title",
                name: "expenses",
                fontIcon: <FontAwesomeIcon icon={faMoneyBills} />,
                to: "/user/expenses",
                class: "d-flex",
                permission: [
                    Permissions.VIEW_EXPENSES,
                    Permissions.CREATE_EXPENSES,
                    Permissions.EDIT_EXPENSES,
                    Permissions.DELETE_EXPENSES,
                    Permissions.MANAGE_EXPENSES,
                ],
            },
            {
                title: "recurring-expenses.title",
                name: "recurring expenses",
                fontIcon: <FontAwesomeIcon icon={faCalendarCheck} />,
                to: "/user/recurring-expenses",
                class: "d-flex",
                permission: [
                    Permissions.VIEW_EXPENSES,
                    Permissions.CREATE_EXPENSES,
                    Permissions.EDIT_EXPENSES,
                    Permissions.DELETE_EXPENSES,
                    Permissions.MANAGE_EXPENSES,
                ],
            },
            {
                title: "expense.categories.title",
                name: "expense categories",
                fontIcon: <FontAwesomeIcon icon={faMoneyCheckDollar} />,
                class: "d-flex",
                permission: [
                    Permissions.VIEW_EXPENSE_CATEGORIES,
                    Permissions.CREATE_EXPENSE_CATEGORIES,
                    Permissions.EDIT_EXPENSE_CATEGORIES,
                    Permissions.DELETE_EXPENSE_CATEGORIES,
                    Permissions.MANAGE_EXPENSES_CATEGORIES,
                ],
                to: "/user/expense-categories",
            },
        ],
    },
    {
        title: "pepole.title",
        name: "Pepoles",
        group: "Purchases, Finance & People",
        fontIcon: <FontAwesomeIcon icon={faUser} />,
        to: "/user/customers",
        class: "d-flex",
        is_submenu: "true",
        subPath: {
            customerSubPath: "/user/customers",
            userSubPath: "/user/users",
            suppliareSubPath: "/user/suppliers",
        },
        permission: "",
        subMenu: [
            {
                title: "customers.title",
                name: "customers",
                fontIcon: <FontAwesomeIcon icon={faUserGroup} />,
                to: "/user/customers",
                class: "d-flex",
                planFeature: "pos_management",
                permission: [
                    Permissions.VIEW_CUSTOMERS,
                    Permissions.CREATE_CUSTOMERS,
                    Permissions.EDIT_CUSTOMERS,
                    Permissions.DELETE_CUSTOMERS,
                    Permissions.MANAGE_CUSTOMERS,
                ],
            },
            {
                title: "suppliers.title",
                name: "suppliers",
                fontIcon: <FontAwesomeIcon icon={faTruck} />,
                to: "/user/suppliers",
                class: "d-flex",
                planFeature: "inventory_management",
                permission: [
                    Permissions.VIEW_SUPPLIERS,
                    Permissions.CREATE_SUPPLIERS,
                    Permissions.EDIT_SUPPLIERS,
                    Permissions.DELETE_SUPPLIERS,
                    Permissions.MANAGE_SUPPLIERS,
                ],
            },
            {
                title: "users.title",
                name: "users",
                fontIcon: <FontAwesomeIcon icon={faUser} />,
                to: "/user/users",
                class: "d-flex",
                permission: [
                    Permissions.VIEW_USERS,
                    Permissions.CREATE_USERS,
                    Permissions.EDIT_USERS,
                    Permissions.DELETE_USERS,
                    Permissions.MANAGE_USER,
                ],
            },
        ],
    },
    {
        title: "reports.title",
        name: "reports",
        group: "Analytics, Data & Governance",
        fontIcon: <FontAwesomeIcon icon={faChartColumn} />,
        to: "/user/report/report-warehouse",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            warehouseReportSubPath: "/user/report/report-warehouse",
            saleReportSubPath: "/user/report/report-sale",
            stockReportSubPath: "/user/report/report-stock",
            purchaseReportSubPath: "/user/report/report-purchase",
            profitLossReportSubPath: "/user/report/profit-loss",
            registerReportSubPath: "/user/report/register",
            topSellingReportSubPath: "/user/report/report-top-selling-products",
            productQuantityReportSubPath: "/user/report/report-product-quantity",
            customerReportSubPath: "/user/report/customers",
            bestCustomerReportSubPath: "/user/report/best-customers",
            supplierReportSubPath: "/user/report/suppliers",
        },
        subMenu: [
            {
                title: "warehouse.reports.title",
                to: "/user/report/report-warehouse",
                name: "warehouse reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faWarehouse} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_OPERATIONAL_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "sale.reports.title",
                to: "/user/report/report-sale",
                name: "sale reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faReceipt} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_SALES_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "stock.reports.title",
                to: "/user/report/report-stock",
                name: "stock reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faBoxes} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_OPERATIONAL_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "purchase.reports.title",
                to: "/user/report/report-purchase",
                name: "purchase reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faTruck} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_COST_MARGIN_REPORTS,
                    Permissions.MANAGE_PURCHASE,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "profit-loss.reports.title",
                to: "/user/report/profit-loss",
                name: "profit loss reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faChartLine} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_PROFIT_LOSS_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "register.report.title",
                to: "/user/report/register",
                name: "register reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faCashRegister} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_SALES_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "top-selling-product.reports.title",
                to: "/user/report/report-top-selling-products",
                name: "top selling products",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faTrophy} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_OPERATIONAL_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "product.quantity.alert.reports.title",
                to: "/user/report/report-product-quantity",
                name: "product quantity alerts",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faTriangleExclamation} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_OPERATIONAL_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "customer.report.title",
                to: "/user/report/customers",
                name: "customer reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faUsers} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "best-customer.report.title",
                to: "/user/report/best-customers",
                name: "best customers",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faUserGroup} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "supplier.report.title",
                to: "/user/report/suppliers",
                name: "supplier reports",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faTruck} />,
                planFeature: "reports",
                permission: [
                    Permissions.VIEW_CUSTOMER_SUPPLIER_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "custom-report-builder.title",
                to: "/user/report/custom-builder",
                name: "custom report builder",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faTableColumns} />,
                planFeature: "reports",
                permission: [
                    Permissions.EXPORT_CUSTOM_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
            {
                title: "custom-data-export.title",
                to: "/user/report/custom-export",
                name: "custom data export",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faFile} />,
                planFeature: "reports",
                permission: [
                    Permissions.EXPORT_CUSTOM_REPORTS,
                    Permissions.MANAGE_REPORTS,
                ],
            },
        ],
    },
    {
        title: "import-wizard.title",
        to: "/user/import-wizard",
        name: "import wizard",
        group: "Analytics, Data & Governance",
        class: "d-flex",
        fontIcon: <FontAwesomeIcon icon={faFileImport} />,
        permission: [
            Permissions.CREATE_PRODUCTS,
            Permissions.MANAGE_PRODUCTS,
            Permissions.MANAGE_PRODUCT_CATEGORIES,
            Permissions.MANAGE_BRANDS,
            Permissions.MANAGE_UNITS,
            Permissions.MANAGE_CUSTOMERS,
            Permissions.CREATE_SUPPLIERS,
            Permissions.MANAGE_SUPPLIERS,
            Permissions.CREATE_WAREHOUSES,
            Permissions.MANAGE_WAREHOUSES,
            Permissions.MANAGE_ADJUSTMENTS,
            Permissions.MANAGE_TRANSFERS,
            Permissions.CREATE_PURCHASES,
            Permissions.MANAGE_PURCHASE,
            Permissions.MANAGE_PURCHASE_RETURN,
            Permissions.MANAGE_SALE,
            Permissions.MANAGE_SALE_RETURN,
            Permissions.MANAGE_EXPENSES,
            Permissions.MANAGE_REPORTS,
        ],
        items: [
            {
                title: "Import Wizard",
                to: "/user/import-wizard",
            },
        ],
    },
    {
        title: "lifecycle-governance.title",
        to: "/user/lifecycle-governance",
        name: "lifecycle governance",
        group: "Analytics, Data & Governance",
        class: "d-flex",
        fontIcon: <FontAwesomeIcon icon={faScaleBalanced} />,
        allowOwnerAccess: true,
        permission: [
            Permissions.VIEW_LIFECYCLE_AUDIT,
            Permissions.APPROVE_SENSITIVE_OPERATIONS,
        ],
        items: [
            {
                title: "Lifecycle & Approvals",
                to: "/user/lifecycle-governance",
            },
        ],
    },
    {
        title: "roles.permissions.title",
        name: "roles",
        group: "Store & Configuration",
        fontIcon: <FontAwesomeIcon icon={faShieldHalved} />,
        to: "/user/roles",
        class: "d-flex",
        planFeature: "roles_permission",
        permission: [
            Permissions.VIEW_ROLES,
            Permissions.CREATE_ROLES,
            Permissions.EDIT_ROLES,
            Permissions.DELETE_ROLES,
            Permissions.MANAGE_ROLES,
        ],
        items: [
            {
                title: getFormattedMessage("roles.title"),
                to: "/user/roles",
            },
        ],
    },
    {
        title: "template.title",
        name: "template",
        group: "Store & Configuration",
        fontIcon: <FontAwesomeIcon icon={faFile} />,
        to: "/user/email-templates",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            emailTemplateSubPath: "/user/email-templates",
            smsTemplateSubPath: "/user/sms-templates",
            smsApiSubPath: "/user/sms-api",
        },
        subMenu: [
            {
                title: "email-template.title",
                name: "email-templates",
                fontIcon: <FontAwesomeIcon icon={faEnvelope} />,
                to: "/user/email-templates",
                class: "d-flex",
                planFeature: "emails_support",
                permission: [
                    Permissions.EDIT_EMAIL_TEMPLATES,
                    Permissions.MANAGE_EMAIL_TEMPLATES,
                ],
            },
            {
                title: "sms-template.title",
                name: "sms-templates",
                fontIcon: <FontAwesomeIcon icon={faSms} />,
                to: "/user/sms-templates",
                class: "d-flex",
                planFeature: "sms_support",
                permission: [
                    Permissions.EDIT_SMS_TEMPLATES,
                    Permissions.MANAGE_SMS_TEMPLATES,
                ],
            },
            {
                title: "sms-api.title",
                name: "sms-api",
                fontIcon: <FontAwesomeIcon icon={faCube} />,
                to: "/user/sms-api",
                class: "d-flex",
                planFeature: "sms_support",
                permission: [
                    Permissions.EDIT_SMS_APIS,
                    Permissions.MANAGE_SMS_API,
                ],
            },
        ],
    },
    {
        title: "settings.title",
        name: "settings",
        group: "Store & Configuration",
        fontIcon: <FontAwesomeIcon icon={faGear} />,
        to: "/user/settings",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subPath: {
            settingsSubPath: "/user/settings",
            prefixesSubPath: "/user/prefixes",
            receiptSettingsSubPath: "/user/receipt-settings",
            taxesSubPath: "/user/taxes",
            posSettingsSubPath: "/user/pos-settings",
            posDisplayOrderSubPath: "/user/pos-display-order",
            dualScreenSettingsSubPath: "/user/dual-screen-settings",
            paymentMethodsSubPath: "/user/payment-methods",
            backupRestoreSubPath: "/user/backup-restore",
            dashboardCustomizationSubPath: "/user/dashboard-customization",
            dashboardPreferencesSubPath: "/user/dashboard-preferences",
            formFieldSettingsSubPath: "/user/form-field-settings",
        },
        subMenu: [
            {
                title: "settings.general.title",
                to: "/user/settings",
                name: "settings",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faGear} />,
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "prefix.title",
                to: "/user/prefixes",
                name: "prefixes",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faQuoteRight} />,
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "receipt-settings.title",
                to: "/user/receipt-settings",
                name: "receipt settings",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faPrint} />,
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "taxes.title",
                to: "/user/taxes",
                name: "taxes",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faPercent} />,
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "pos.settings.title",
                to: "/user/pos-settings",
                name: "pos settings",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faTableColumns} />,
                planFeature: "pos_management",
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "pos.display-order.title",
                to: "/user/pos-display-order",
                name: "pos display order",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faSort} />,
                planFeature: "pos_management",
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "dual.screen.settings.title",
                to: "/user/dual-screen-settings",
                name: "dual-screen-settings",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faDisplay} />,
                planFeature: "pos_management",
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "payment.methods.title",
                to: "/user/payment-methods",
                name: "payment-methods",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faMoneyCheck} />,
                adminOnly: true,
                accountOwnerOnly: true,
                permission: "",
            },
            {
                title: "form-field-settings.title",
                to: "/user/form-field-settings",
                name: "form field settings",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "dashboard-customization.title",
                to: "/user/dashboard-customization",
                name: "dashboard customization",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                permission: [
                    Permissions.MANAGE_DASHBOARD,
                    Permissions.MANAGE_SETTING,
                ],
            },
            {
                title: "dashboard-preferences.title",
                to: "/user/dashboard-preferences",
                name: "dashboard preferences",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                permission: Permissions.MANAGE_SETTING,
            },
            {
                title: "backup.restore.title",
                to: "/user/backup-restore",
                name: "backup restore",
                class: "d-flex",
                fontIcon: <FontAwesomeIcon icon={faShieldHalved} />,
                accountOwnerOnly: true,
                permission: Permissions.MANAGE_SETTING,
            },
        ],
    },
    {
        title: "store.title",
        name: "store",
        group: "Store & Configuration",
        fontIcon: <FontAwesomeIcon icon={faStore} />,
        to: "/user/store",
        class: "d-flex",
        adminOnly: true,
        permission: "",
        items: [
            {
                title: getFormattedMessage("store.title"),
                to: "/user/store",
            },
        ],
    },
    // Phase 4 — Subscription Portal (Account Owner only; hidden for super-admin who uses admin panel)
    {
        title: "subscription.portal.title",
        name: "subscription-portal",
        group: "Store & Configuration",
        fontIcon: <FontAwesomeIcon icon={faMoneyBill1Wave} />,
        to: "/user/manage-subscription/portal",
        class: "d-flex",
        accountOwnerOnly: true,
        permission: "",
        items: [
            {
                title: "Subscription Portal",
                to: "/user/manage-subscription/portal",
            },
        ],
    },
];

export const adminMenu = [
    {
        title: "dashboard.title",
        name: "dashboard",
        group: "SaaS Overview",
        fontIcon: <FontAwesomeIcon icon={faPieChart} />,
        to: "/admin/dashboard",
        class: "d-flex",
        permission: "",
        items: [
            {
                title: getFormattedMessage("dashboard.title"),
                to: "/admin/dashboard",
            },
        ],
    },
    {
        title: "notifications.title",
        name: "notifications",
        group: "SaaS Overview",
        fontIcon: <FontAwesomeIcon icon={faBell} />,
        to: "/admin/notifications",
        path: "/admin/notification-settings",
        class: "d-flex",
        permission: "",
        isNotifications: true,
        items: [
            {
                title: getFormattedMessage("notifications.title"),
                to: "/admin/notifications",
            },
        ],
    },
    {
        title: "users-tenants.title",
        name: "users",
        group: "SaaS Management",
        fontIcon: <FontAwesomeIcon icon={faUser} />,
        to: "/admin/users",
        class: "d-flex",
        permission: "",
        items: [
            {
                title: getFormattedMessage("users.title"),
                to: "/admin/users",
            },
        ],
    },
    {
        title: "plans-offers.title",
        name: "Plans & Offers",
        group: "SaaS Management",
        fontIcon: <FontAwesomeIcon icon={faTags} />,
        to: "/admin/plans",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "plans.title",
                name: "plans",
                fontIcon: <FontAwesomeIcon icon={faTableColumns} />,
                to: "/admin/plans",
                class: "d-flex",
                permission: "",
            },
            {
                title: "private-offers.title",
                name: "Private Offers",
                fontIcon: <FontAwesomeIcon icon={faPercent} />,
                to: "/admin/private-offers",
                class: "d-flex",
                permission: "",
            },
        ],
    },
    {
        title: "billing-subscriptions.title",
        name: "Billing & Subscriptions",
        group: "SaaS Management",
        fontIcon: <FontAwesomeIcon icon={faCreditCard} />,
        to: "/admin/subscriptions",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "subscriptions.title",
                name: "Subscriptions",
                fontIcon: <FontAwesomeIcon icon={faMoneyBills} />,
                to: "/admin/subscriptions",
                class: "d-flex",
                permission: "",
            },
            {
                title: "cash-payments.title",
                name: "Cash Payments",
                fontIcon: <FontAwesomeIcon icon={faMoneyBill} />,
                to: "/admin/cash-payments",
                class: "d-flex",
                permission: "",
            },
            {
                title: "transactions.title",
                name: "Transactions",
                fontIcon: <FontAwesomeIcon icon={faMoneyBill1Wave} />,
                to: "/admin/transactions",
                class: "d-flex",
                permission: "",
            },
            {
                title: "subscription-audit-logs.title",
                name: "Audit Trail",
                fontIcon: <FontAwesomeIcon icon={faShieldHalved} />,
                to: "/admin/subscription-audit-logs",
                class: "d-flex",
                permission: "",
            },
        ],
    },
    {
        title: "modules-entitlements.title",
        name: "Modules & Entitlements",
        group: "Platform Control",
        fontIcon: <FontAwesomeIcon icon={faCube} />,
        to: "/admin/modules",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "modules.title",
                name: "Modules",
                fontIcon: <FontAwesomeIcon icon={faCube} />,
                to: "/admin/modules",
                class: "d-flex",
                permission: "",
            },
            {
                title: "features.title",
                name: "Features",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                to: "/admin/features",
                class: "d-flex",
                permission: "",
            },
            {
                title: "tenant-overrides.title",
                name: "Tenant Overrides",
                fontIcon: <FontAwesomeIcon icon={faLayerGroup} />,
                to: "/admin/tenant-entitlements",
                class: "d-flex",
                permission: "",
            },
        ],
    },
    {
        title: "AI Management",
        name: "AI Management",
        group: "Platform Control",
        fontIcon: <FontAwesomeIcon icon={faRobot} />,
        to: "/admin/ai/dashboard",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "AI Dashboard",
                name: "AI Dashboard",
                fontIcon: <FontAwesomeIcon icon={faChartLine} />,
                to: "/admin/ai/dashboard",
                class: "d-flex",
                permission: "",
            },
            {
                title: "Providers & Keys",
                name: "Providers & Keys",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                to: "/admin/ai/providers",
                class: "d-flex",
                permission: "",
            },
            {
                title: "Models & Pricing",
                name: "Models & Pricing",
                fontIcon: <FontAwesomeIcon icon={faCube} />,
                to: "/admin/ai/models",
                class: "d-flex",
                permission: "",
            },
            {
                title: "Routing & Settings",
                name: "Routing & Settings",
                fontIcon: <FontAwesomeIcon icon={faGear} />,
                to: "/admin/ai/routing",
                class: "d-flex",
                permission: "",
            },
            {
                title: "Prompts & Agents",
                name: "Prompts & Agents",
                fontIcon: <FontAwesomeIcon icon={faRobot} />,
                to: "/admin/ai/prompts",
                class: "d-flex",
                permission: "",
            },
            {
                title: "Budgets & Usage",
                name: "Budgets & Usage",
                fontIcon: <FontAwesomeIcon icon={faCoins} />,
                to: "/admin/ai/budgets",
                class: "d-flex",
                permission: "",
            },
            {
                title: "Error & Audit Logs",
                name: "Error & Audit Logs",
                fontIcon: <FontAwesomeIcon icon={faShieldHalved} />,
                to: "/admin/ai/logs",
                class: "d-flex",
                permission: "",
            },
        ],
    },
    {
        title: "front-cms.title",
        name: "Front CMS",
        group: "System & Content",
        fontIcon: <FontAwesomeIcon icon={faHome} />,
        to: "/admin/front-cms/hero-section",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "front-cms.hero-section.title",
                name: "hero-section",
                fontIcon: <FontAwesomeIcon icon={faHome} />,
                to: "/admin/front-cms/hero-section",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front-cms.services.title",
                name: "services",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                to: "/admin/front-cms/services",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front-cms.partners.title",
                name: "partners",
                fontIcon: <FontAwesomeIcon icon={faUserGroup} />,
                to: "/admin/front-cms/partners",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front-cms.why.choose.us.title",
                name: "why-choose-us",
                fontIcon: <FontAwesomeIcon icon={faShieldHalved} />,
                to: "/admin/front-cms/why-choose-us",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front-cms.testimonials.title",
                name: "testimonials",
                fontIcon: <FontAwesomeIcon icon={faQuoteRight} />,
                to: "/admin/front-cms/testimonials",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front-cms.faqs.title",
                name: "faqs",
                fontIcon: <FontAwesomeIcon icon={faCircleQuestion} />,
                to: "/admin/front-cms/faqs",
                class: "d-flex",
                permission: "",
            },
            {
                title: "features.title",
                name: "cms-features",
                fontIcon: <FontAwesomeIcon icon={faBoxes} />,
                to: "/admin/front-cms/features",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front.cms.step.title",
                name: "steps",
                fontIcon: <FontAwesomeIcon icon={faSort} />,
                to: "/admin/front-cms/steps",
                class: "d-flex",
                permission: "",
            },
            {
                title: "front-cms.pages.title",
                name: "pages",
                fontIcon: <FontAwesomeIcon icon={faFile} />,
                to: "/admin/front-cms/pages/terms-conditions",
                privacyDetail: "/admin/front-cms/pages/privacy-policy",
                refundDetail: "/admin/front-cms/pages/refund-policy",
                class: "d-flex",
                permission: "",
            },
        ],
    },
    {
        title: "inquiries.title",
        name: "Inquiries",
        group: "System & Content",
        fontIcon: <FontAwesomeIcon icon={faCircleQuestion} />,
        to: "/admin/inquiries",
        class: "d-flex",
        permission: "",
        items: [
            {
                title: getFormattedMessage("inquiries.title"),
                to: "/admin/inquiries",
            },
        ],
    },
    {
        title: "localization.title",
        name: "Localization",
        group: "System & Content",
        fontIcon: <FontAwesomeIcon icon={faLanguage} />,
        to: "/admin/currencies",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "currencies.title",
                name: "currencies",
                fontIcon: <FontAwesomeIcon icon={faDollarSign} />,
                to: "/admin/currencies",
                class: "d-flex",
                permission: "",
            },
            {
                title: "languages.title",
                name: "Languages",
                fontIcon: <FontAwesomeIcon icon={faLanguage} />,
                to: "/admin/languages",
                class: "d-flex",
                permission: "",
            },
        ],
    },
    {
        title: "platform-settings.title",
        name: "settings",
        group: "System & Content",
        fontIcon: <FontAwesomeIcon icon={faGear} />,
        to: "/admin/settings",
        class: "d-flex",
        is_submenu: "true",
        permission: "",
        subMenu: [
            {
                title: "settings.general.title",
                name: "general-settings",
                fontIcon: <FontAwesomeIcon icon={faGear} />,
                to: "/admin/settings",
                class: "d-flex",
                permission: "",
            },
            {
                title: "auth-settings.title",
                name: "Auth Settings",
                fontIcon: <FontAwesomeIcon icon={faShieldHalved} />,
                to: "/admin/auth-settings",
                class: "d-flex",
                permission: Permissions.MANAGE_SETTING,
                featureKey: "auth_settings",
            },
            {
                title: "trial-settings.title",
                name: "Trial Settings",
                fontIcon: <FontAwesomeIcon icon={faSliders} />,
                to: "/admin/trial-settings",
                class: "d-flex",
                permission: Permissions.MANAGE_SETTING,
                featureKey: "trial_settings",
                superAdminOnly: true,
            },
            {
                title: "payment-settings.title",
                name: "payment-settings",
                fontIcon: <FontAwesomeIcon icon={faMoneyBill1Wave} />,
                to: "/admin/payment-settings",
                class: "d-flex",
                permission: "",
            },
            {
                title: "mail-settings.title",
                name: "mail-settings",
                fontIcon: <FontAwesomeIcon icon={faEnvelope} />,
                to: "/admin/mail-settings",
                class: "d-flex",
                permission: "",
            },
        ],
    },
];

/**
 * Reusable permission + entitlement + role-aware sidebar menu filter.
 * Enforces:
 * - superAdminOnly gating
 * - featureKey entitlement gating via allConfigData.entitlements (and !allConfigData.is_expired)
 * - role permission gating via permissions array
 * - Super Admin exemption
 */
export const hasPermissionAccess = (
    requiredPermission,
    userPermissions = []
) => {
    if (!requiredPermission || requiredPermission === "") {
        return true;
    }

    const normalizedUserPermissions = Array.isArray(userPermissions)
        ? userPermissions.filter((perm) => typeof perm === "string" && perm.length > 0)
        : [];

    if (Array.isArray(requiredPermission)) {
        const validRequired = requiredPermission.filter(
            (perm) => typeof perm === "string" && perm.length > 0
        );
        if (validRequired.length === 0) {
            return true;
        }
        return validRequired.some((perm) =>
            normalizedUserPermissions.includes(perm)
        );
    }

    return normalizedUserPermissions.includes(requiredPermission);
};

export const isMenuEntryAllowed = (
    entry,
    permissions = [],
    allConfigData = {},
    loginUser = {}
) => {
    if (!entry) {
        return false;
    }

    const isSuperAdmin =
        loginUser?.roles === ROLES.SUPER_ADMIN ||
        allConfigData?.is_super_admin === true;

    const isAccountOwner =
        !isSuperAdmin &&
        loginUser?.roles === ROLES.ADMIN &&
        !allConfigData?.is_sub_user &&
        allConfigData?.is_account_owner !== false;

    if (entry.superAdminOnly && !isSuperAdmin) {
        return false;
    }

    if (entry.accountOwnerOnly && !isSuperAdmin && !isAccountOwner) {
        return false;
    }

    if (entry.adminOnly && !isSuperAdmin && loginUser?.roles !== ROLES.ADMIN) {
        return false;
    }

    if (entry.featureKey && !isSuperAdmin) {
        if (allConfigData?.is_expired) {
            return false;
        }
        const entitlements = allConfigData?.entitlements || {};
        if (entitlements[entry.featureKey] !== true) {
            return false;
        }
    }

    if (entry.planFeature && !isSuperAdmin) {
        if (allConfigData?.is_expired) {
            return false;
        }
        const entitlements = allConfigData?.entitlements;
        if (
            entitlements &&
            typeof entitlements === "object" &&
            Object.prototype.hasOwnProperty.call(entitlements, entry.planFeature) &&
            entitlements[entry.planFeature] !== true
        ) {
            return false;
        }
    }

    if (entry.allowOwnerAccess && (isSuperAdmin || isAccountOwner)) {
        return true;
    }

    if (!hasPermissionAccess(entry.permission, permissions)) {
        return false;
    }

    return true;
};

export const prepareAdminMenuRoutes = () =>
    adminMenu.map((route) => {
        if (Array.isArray(route.subMenu) && route.subMenu.length > 0) {
            return {
                ...route,
                to: route.subMenu[0]?.to || route.to,
                newRoute: route.subMenu,
            };
        }
        return route;
    });

export const prepareUserMenuRoutes = (
    permissions = [],
    allConfigData = {},
    loginUser = {}
) => {
    const filterRoutes = [];
    userMenu.forEach((route) => {
        if (!isMenuEntryAllowed(route, permissions, allConfigData, loginUser)) {
            return;
        }

        const subRoutes = route.subMenu
            ? route.subMenu.filter((item) =>
                  isMenuEntryAllowed(item, permissions, allConfigData, loginUser)
              )
            : null;

        if (route.subMenu && (!subRoutes || subRoutes.length === 0)) {
            return;
        }

        if (route.subMenu && subRoutes.length > 0 && subRoutes[0]?.to) {
            filterRoutes.push({ ...route, to: subRoutes[0].to, newRoute: subRoutes });
            return;
        }

        filterRoutes.push(subRoutes ? { ...route, newRoute: subRoutes } : route);
    });
    return filterRoutes;
};

export const resolveDefaultWorkspacePath = (
    permissions = [],
    allConfigData = {},
    loginUser = {}
) => {
    if (
        loginUser?.roles === ROLES.SUPER_ADMIN ||
        allConfigData?.is_super_admin === true
    ) {
        return "/admin/dashboard";
    }

    const hasValidRole =
        loginUser?.has_role !== false && allConfigData?.has_role !== false;
    const normalizedPermissions = Array.isArray(permissions)
        ? permissions.filter((p) => typeof p === "string" && p.length > 0)
        : [];

    if (!hasValidRole || normalizedPermissions.length === 0) {
        return "/user/access-pending";
    }

    const allowedMenus = prepareUserMenuRoutes(
        normalizedPermissions,
        allConfigData,
        loginUser
    );
    const menuPaths = [];
    allowedMenus.forEach((item) => {
        if (Array.isArray(item.newRoute) && item.newRoute.length > 0) {
            item.newRoute.forEach((sub) => {
                if (sub?.to) menuPaths.push(sub.to);
            });
        } else if (item?.to && item.to !== "/user/notifications") {
            menuPaths.push(item.to);
        }
    });

    if (
        hasPermissionAccess(
            [Permissions.VIEW_DASHBOARD, Permissions.MANAGE_DASHBOARD],
            normalizedPermissions
        )
    ) {
        return "/user/dashboard";
    }

    if (
        menuPaths.includes("/user/pos") &&
        menuPaths.filter((p) => p !== "/user/dashboard").length === 1
    ) {
        return "/user/pos";
    }

    if (
        menuPaths.includes("/user/sales") &&
        hasPermissionAccess(
            [
                Permissions.VIEW_SALES,
                Permissions.CREATE_SALES,
                Permissions.MANAGE_SALE,
            ],
            normalizedPermissions
        )
    ) {
        return "/user/sales";
    }

    if (menuPaths.includes("/user/pos")) {
        return "/user/pos";
    }

    if (menuPaths.length > 0) {
        return menuPaths[0];
    }

    return "/user/access-pending";
};
