# StockMate H10.4.4-B — Dynamic Locale Loading Audit (READ-ONLY)

**Audit Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_4_4_Audit` (`audit/h10-4-4-admin-routes-locales`)  
**Baseline `origin/main` SHA:** `7cd8ea11dbf802f5e6e5be0a3ea8a5ec72170eac`

---

## 1. Current Locale Loading Architecture

1. **`resources/pos/src/locales/index.js` (`L1-12`):**
   - Uses `require.context('./', true, /.json$/)` inside `getFiles()` to synchronously bundle and parse **all 9 JSON files** into `public/js/app.js`:
     - `ar.json` (`70K`), `bn.json` (`92K`), `cn.json` (`55K`), `en.json` (`63K`), `fr.json` (`63K`), `gr.json` (`60K`), `sp.json` (`62K`), `tr.json` (`60K`), `vi.json` (`65K`) — **~588 KB raw on disk** (`~500+ KB` minified in `app.js`).
   - Note exact identifiers: German is `gr.json`, Spanish is `sp.json`, Chinese is `cn.json` (`Header.js:97-102` maps `gr` -> `de`, `sp` -> `es`, `cn` -> `zh` for `Intl`/HTML).
2. **Initialization & Switching (`resources/pos/src/App.js`):**
   - `App.js:89`: Calls `getFiles()` in `useEffect` and stores all 9 dictionaries in `allLocales` state.
   - `App.js:36-44, 101-129`: Computes `activeCode = updatedLanguage || selectedLanguage || "en"` (`localStorage` `Tokens.UPDATED_LANGUAGE` + Redux `selectedLanguage` / `updateLanguage?.lang_json_array`), falling back to `allLocales["en"]`.
   - `App.js:182-188`: Calls `addRTLSupport(activeLang)` (`sharedMethod.js:76`, toggles `dir="rtl"` for `ar`) and `moment.locale(activeLang)`.
   - Language switching does **not** reload the page; it updates `localStorage` + Redux state and re-runs `App.js` effects.

---

## 2. Recommended Dynamic Import Architecture

1. **Static English Fallback (`en.json`):** Keep `import enMessages from "./en.json";` synchronous in `locales/index.js` so `IntlProvider` always has complete English fallback messages on frame 1 (zero untranslated flash for default `en` users, and safe fallback if a locale chunk fails).
2. **Explicit Async Loader (`loadLocaleMessages(code)`):**
   - Map exact supported codes (`ar`, `bn`, `cn`, `en`, `fr`, `gr`, `sp`, `tr`, `vi`) to explicit `import(/* webpackChunkName: "locale-[request]" */ `./${safeCode}.json`)` (or an explicit `switch`/map of `() => import(...)` so Webpack only emits chunks for the 8 non-English JSONs and avoids dynamic context warnings).
   - Cache resolved dictionaries in a module-level `Map` (`localeCache`) so switching back and forth never re-fetches a previously loaded locale.
   - Wrap `import(...)` in `try/catch` returning `enMessages` on network/chunk error so a failed locale download never crashes `IntlProvider`.
3. **Preserve `getFiles()` Compatibility (if tested/referenced):** Keep `getDefaultLocale()` / `loadLocaleMessages(code)` cleanly integrated in `App.js` `useEffect` (`[activeCode, language, updateLanguage?.lang_json_array]`) with a cancellation flag (`cancelled`) to prevent out-of-order async race conditions if the user switches languages rapidly.
4. **Expected Bundle Impact:** Removes **8 non-English JSON files** (`~525 KB` raw on disk / estimated **~110–130 KB gzip**) from initial `public/js/app.js`.
