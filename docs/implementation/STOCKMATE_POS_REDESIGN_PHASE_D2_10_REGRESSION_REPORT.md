# STOCKMATE POS — PHASE D2.10 REGRESSION REPORT

## Verified Non-Regression Areas
1. **Cart Removal & Multi-Item State (`ProductCartList.js`):**
   - `cart-remove-btn-<id>` preserves `aria-label="Remove <Name>"`, `onDeleteCartItem`, and middle-item removal behavior without disturbing remaining cart items.
   - Quantity increment/decrement controls and price-type selector remain functional (`posRedesignPhaseD2_3.test.js` and `multiPricePhase3PosCart.test.js` passed).
2. **Totals, Tax, Discount, Shipping (`CartItemMainCalculation.js`):**
   - All existing calculation formulas, `fixed`/`percentage` discount toggles, tax input, and shipping input remain intact.
3. **Hold, Reset, Cash Checkout (`PaymentButton.js`):**
   - Hold, Reset confirmation, and Cash Payment modal workflows pass regression checks (`phaseC1Batch4Checkout.test.js` passed).
4. **Topbar & Dropdowns (`HeaderAllButton.js`, D2/D2.2/D2.9):**
   - Close POS button preserves `setShowROAlertModel(true)` register-open alert flow while upgrading its icon to bold white `faXmark`.
   - `posRedesignPhaseD2.test.js`, `posRedesignPhaseD2_2.test.js`, `posRedesignPhaseD2_9.test.js`, and `posSettingsPhaseC.test.js` all passed.
5. **Known Limitation:**
   - Automated live Chrome visual verification was blocked by macOS `EPERM` on `DevToolsActivePort` (see `STOCKMATE_POS_REDESIGN_PHASE_D2_10_CHROME_VISUAL_QA.md`).
