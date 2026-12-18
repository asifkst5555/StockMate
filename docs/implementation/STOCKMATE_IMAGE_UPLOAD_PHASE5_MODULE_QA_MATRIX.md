# StockMate POS — Phase 5: Module-by-Module QA Matrix

| Module | Frontend Component | Backend Controller / Repo | Crop Profile | Output Format & Size | Non-Image / Special Notes | QA Status |
|---|---|---|---|---|---|---|
| **Main Products** | `ProductForm.js` → `MultipleImage.js` → `ImageCropUpload` | `MainProductAPIController` → `ImageProcessingService` | `square` (`1:1`, 4-corner square) | `500×500` WebP | Never circular | **PASS** |
| **Product Variations** | `ProductForm.js` → `MultipleImage.js` → `ImageCropUpload` | `MainProductAPIController` / `ProductAPIController` | `square` (`1:1`, 4-corner square) | `500×500` WebP | `SEC-A2` tenant delete verified | **PASS** |
| **Categories** | `ProductCategoryForm.js` → `ImagePicker.js` | `ProductCategoryRepository` | `square` (`1:1`) | `500×500` WebP | Safe replace | **PASS** |
| **Brands** | `BrandsForm.js` → `ImagePicker.js` | `BrandRepository` | `square` (`1:1`) | `500×500` WebP | Safe replace | **PASS** |
| **Customer & Supplier Profiles** | `ImportCustmerFrom.js`, `ImportSupplierForm.js` | `CustomerAPIController`, `SupplierAPIController` | N/A | N/A | CSV/XLSX import only (no image field) | **N/A** |
| **User & Admin Profiles** | `UpdateProfile.js`, `UserForm.js`, `admin/users/UserForm.jsx` | `UserRepository`, `AdminRepository` | `square` (`1:1`, `previewShape="circle"`) | `500×500` WebP | Saved image is square (not circular mask) | **PASS** |
| **Store Logo & Branding** | `Settings.js`, `SystemSettings.jsx` | `SettingRepository`, `SadminSettingRepository` | `original` (`app_logo`, `store_logo`), `square` (`app_favicon`) | `≤500px` WebP (no upscale) | DomPDF `2.0.7` WebP data-URI verified | **PASS** |
| **Dashboard Banner** | `DashboardCustomization.jsx` | `StoreDashboardController@updateBanner` | `landscape` (`16:9`) | `≤500px` WebP | `svg` removed; `CustomPathGenerator` fixed | **PASS** |
| **Dashboard Category Cards** | `DashboardCustomization.jsx` | `StoreDashboardController@storeCategory/@updateCategory` | `square` (`1:1`) | `500×500` WebP | `svg` removed; `CustomPathGenerator` fixed | **PASS** |
| **POS Settings (Click Audio)** | `PosSetting.js` (`accept=".mp3,audio/mp3"`) | `SettingRepository` (`Setting::CLICK_AUDIO`) | N/A | `.mp3` audio | Excluded from image processor | **PASS** |
| **Dual-Screen Settings** | `DualScreenSetting.js` → `ImageCropUpload` | `SettingRepository` (`Setting::DUAL_SCREEN`) | `landscape` (`multiple={true}`) | `≤500px` WebP | Up to 5 images | **PASS** |
| **Sadmin CMS Modules** | `heroSection`, `FeatureForm`, `PartnerForm`, `ServicesForm`, `StepsForm`, `TestimonialsForm`, `WhyChooseUsForm` | `FrontCMSAPIController`, `BusinessInformationAPIController`, etc. | `landscape` (`hero`) / `square` (`testimonials`) | `≤500px` WebP | Safe replace | **PASS** |
| **Subscription Receipts** | `ComparePlan.jsx` (`jpg,jpeg,png,webp,pdf`) | `SubscriptionRepository` (`local_protected`) | `aspect_preserving` (images) | WebP (images) / PDF (unchanged) | Private disk preserved | **PASS** |
