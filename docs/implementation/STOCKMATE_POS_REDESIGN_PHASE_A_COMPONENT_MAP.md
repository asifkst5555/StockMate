# StockMate POS — Phase A: Frontend Component Dependency Map

## 1. Current Component Hierarchy (`PosMainPage.js`)
```text
PosMainPage.js (Redux: posAllProducts, frontSetting, settings, cashPayment, allConfigData, holdListData, taxes, sales, paymentMethods)
├── TopProgressBar
├── [Left Col: pos-left-scs]
│   ├── WarehouseDropDown.js (Redux: warehouses -> GET /api/warehouses)
│   ├── CustomerDropdown.js
│   ├── Quick Add Customer Button -> CustomerForm.js
│   ├── ProductCartList.js (per-item qty, price edit modal trigger, delete)
│   ├── CartItemMainCalculation.js (discount, tax, shipping, subtotal, grandTotal)
│   └── PaymentButton.js (Hold, Reset, Pay Now)
├── [Right Col: pos-right-scs]
│   ├── ProductSearchbar.js (barcode + name search -> posSearchNameProduct / posSearchCodeProduct)
│   ├── HeaderAllButton.js (Hold badge, Register Details, Fullscreen, Calculator, Recent Sales, Close Register)
│   ├── Category.js (Swiper horizontal strip -> fetchAllProductCategories)
│   ├── Brand.js (Swiper horizontal strip -> fetchAllBrands)
│   └── Product.js (infinite scroll .product-list-block -> fm-pos-card grid)
└── Modals
    ├── ProductDetailsModel.js (cart item unit/price/discount/tax edit)
    ├── CashPaymentModel.js (split payment methods, paid/due/partial, notes)
    ├── HoldListModal.js, RecentSaleModal.js, RegisterDetailsModel.js, PosCloseRegisterDetailsModel.js
    └── PrintData.js, PaymentSlipModal.js
```

---

## 2. Redesign Reuse vs Refactor Strategy

| Component | Action | Target Role in 3-Column POS |
|---|---|---|
| `PosMainPage.js` | **Refactor Layout Only** | Top bar (Warehouse, Customer, Search, `HeaderAllButton`) + 3-column body (`LEFT` Categories, `CENTER` Brand filter + `Product` grid, `RIGHT` Cart + `CartItemMainCalculation` + `PaymentButton`) + Mobile Cart Drawer/Tab toggle. |
| `Category.js` | **Refactor Presentation** | Convert horizontal `Swiper` strip into vertical scrollable **Left Category Sidebar** (`All Categories` + category list; collapsible/drawer on mobile), keeping `fetchAllProductCategories` & `setCategory` props intact. |
| `Product.js` | **Minor Upgrade** | Apply dynamic CSS grid columns (`2–6` from `settings.attributes.pos_grid_columns`) + conditional Show/Hide flags from `settings.attributes`; keep `addToCart`, infinite scroll, and `fm-pos-card` intact. |
| `WarehouseDropDown.js` | **Minor Upgrade** | Filter/fetch POS-enabled warehouses (`pos_enabled = 1`), auto-select first valid enabled warehouse if `default_warehouse` is disabled. |
| `ProductCartList.js`, `CartItemMainCalculation.js`, `PaymentButton.js`, `CashPaymentModel.js`, `ProductSearchbar.js`, `HeaderAllButton.js`, `CustomerDropdown.js`, `Brand.js`, all Modals | **Reuse Unchanged** | Placed cleanly into the new Top / Center / Right containers with zero business logic changes. |
