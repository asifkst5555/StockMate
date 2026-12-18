# STOCKMATE POS REDESIGN — PHASE D2.8 STORE DROPDOWN ROOT CAUSE

## Exact Root Cause Found in `resources/pos/src/assets/css/custom.css`

In D2.7, the portal menu rendered onto `document.body` still carried Bootstrap's `.dropdown-menu` and `.show` classes (`className="pos-store-switcher__menu dropdown-menu show"`).

Global CSS in `resources/pos/src/assets/css/custom.css` (lines 2939–2947) defines:

```css
.dropdown-menu {
  position: absolute !important;
  padding: 1rem 0 !important;
  top: 0 !important;
  box-shadow: 0 5px 20px rgba(173, 181, 189, 0.2);
  transition: all 400ms ease-in-out;
  right: 0 !important;
  left: auto !important;
}
```

Because `custom.css` uses `!important` on `position: absolute`, `top: 0`, `right: 0`, and `left: auto`, it overrode `StoreSwitcher.js`'s inline `style={{ position: "fixed", top: ..., left: ... }}`, pinning the portal menu to the **top-right corner of `document.body`** directly over the Cart panel! (This same `!important` rule in `custom.css` also caused the D2.5/D2.6 left-clipping when `right: 0 !important` anchored the `230px` menu to the right edge of the narrower Store button.)
