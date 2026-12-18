# StockMate H10.4.5 — Bundle & Asset Analysis

**Baseline `origin/main` SHA:** `5972129d6d24c63ca0ab79eff3caf24d6f7625e2` (post-H10.4.4)  
**Total JS Files (`public/js/**/*.js`):** `36` files (`23,955,672 B` / `22.85 MiB` raw, `5,297,265 B` / `5.05 MiB` gz)

---

## 1. Initial-Load vs. Lazy-Loaded Bundles

| Bundle | Load Mode | Raw Size | Gzip (`level=6`) | Inline CSS (`css-loader`) | Primary Contents / Routes |
|---|---|---:|---:|---:|---|
| `public/js/app.js` | **Initial** | `1,916,205 B` | `413,728 B` | `349,031 B` | React/Redux/`122` reducers, `en.json`, `Login`/`Register`, LTR+RTL CSS |
| `admin-app.bc8d61a1.js` | **Lazy (`/user/*`)** | `1,443,036 B` | `315,519 B` | `66,050 B` | `AdminApp`, `PosMainPage`, `PrintData`, `CustomerDisplay` |
| `superadmin-core.8821ac20.js` | **Lazy (`/admin/dashboard`)** | `1,694,435 B` | `449,099 B` | `42,716 B` | `AdminDashboard`, `echarts/core`, `chart.js` |
| `superadmin-cms.d52fc14a.js` | **Lazy (Front CMS)** | `1,416,589 B` | `306,079 B` | `46,922 B` | Front-CMS pages + `react-quill` |
| `superadmin-users.c1c08c4c.js` | **Lazy (SA Users)** | `1,367,382 B` | `318,032 B` | `91,877 B` | Users CRUD + `libphonenumber-js` |
| `dashboard.a5cd2b8a.js` | **Lazy (`/user/dashboard`)** | `1,348,792 B` | `368,549 B` | `10,146 B` | `Dashboard`, `echarts/core`, `chart.js`, **`135` Moment locales** |
| `superadmin-shared.3ca411b9.js` | **Lazy (SA Shared)** | `1,323,511 B` | `293,207 B` | `46,922 B` | Languages, Currencies, Profile |
| `superadmin-subscriptions.95b38268.js` | **Lazy (SA Subs)** | `1,136,740 B` | `248,251 B` | `48,710 B` | Subscriptions, Transactions, Cash Payments |
| `products.7ffdc8a4.js` | **Lazy (Products)** | `1,118,249 B` | `239,062 B` | `24,374 B` | Products, Categories, Brands, Units, full `lodash` |
| `superadmin-plans.fa1c87cd.js` | **Lazy (SA Plans)** | `1,056,852 B` | `230,469 B` | `42,716 B` | Plans CRUD |
| `reports.c2066b31.js` | **Lazy (Reports)** | `992,667 B` | `163,149 B` | `5,974 B` | `15` Report views + CustomReportBuilder |
| `superadmin-settings.3e967a47.js` | **Lazy (SA Settings)** | `977,750 B` | `207,581 B` | `63,022 B` | AdminSettings, MailSettings (`react-quill`) |
| `settings-admin.5ce1854d.js` | **Lazy (Tenant Settings)** | `755,205 B` | `158,891 B` | `38,784 B` | Settings, Roles, Users, Languages, SMS |
| `sales.05b6f093.js` | **Lazy (Sales)** | `732,276 B` | `152,005 B` | `14,190 B` | Sales & Sale Returns |
| `purchases.04699817.js` | **Lazy (Purchases)** | `694,513 B` | `142,569 B` | `11,968 B` | Purchases & Purchase Returns |
| `inventory-ops.7c696195.js` | **Lazy (Inventory)** | `692,154 B` | `145,626 B` | `5,974 B` | Warehouses, Adjustments, Transfers |
| `quotations.e6c8924b.js` | **Lazy (Quotations)** | `623,793 B` | `129,702 B` | `11,968 B` | Quotations & Quotation Sales |
| `expenses.28775d07.js` | **Lazy (Expenses)** | `527,725 B` | `114,503 B` | `5,974 B` | Expenses & Expense Categories |
| `people.03d9b749.js` | **Lazy (People)** | `468,895 B` | `103,064 B` | `5,974 B` | Customers & Suppliers |
| `locale-{bn,ar,vi,fr,sp,gr,tr,cn}.js` | **Lazy (On-demand)** | `50K–88K` each | `12.7K–15.5K` gz | `0 B` | Single selected UI dictionary |

## 2. Largest Non-JS Assets (`public/images` + `public/assets` = `26.79 MB`)
- `public/assets/images/support-img-1.jpeg`: `8,577,974 B` (`8.38 MB`)
- `public/assets/images/support-img-2.jpeg`: `6,716,941 B` (`6.56 MB`)
- `public/assets/images/support-img-3.jpeg`: `6,670,984 B` (`6.51 MB`)
- `public/assets/images/choose-bg.png`: `1,534,228 B` (`1.50 MB`)
- `public/images/logo/stockmate-favicon.png` & `fevicon.png`: `380,456 B` (`371.5 KB`) each
