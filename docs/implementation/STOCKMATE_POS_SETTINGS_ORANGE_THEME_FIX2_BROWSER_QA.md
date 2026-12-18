# STOCKMATE POS SETTINGS — PHASE ORANGE THEME FIX 2 BROWSER QA

## Target Environment
- **Local URL:** `http://localhost:8000` (Admin → Settings → POS Settings)

## Chrome DevTools Inspection Result
**Status: BLOCKED BY HOST MACOS PERMISSION (`EPERM`)**

When the browser subagent attempted to connect to Chrome via Chrome DevTools MCP, macOS denied read access to `DevToolsActivePort`:

```text
Encountered error in tool execution: Could not connect to Chrome: macOS blocked reading DevToolsActivePort. Grant the host application (such as your terminal or IDE) access to Google Chrome in System Settings > Privacy & Security > Files & Folders, then try again.
Cause: Could not read DevToolsActivePort for chrome at /Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort: permission denied
Cause: EPERM: operation not permitted, open '/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort'
```

## Notes
- Live Chrome screenshots and runtime computed-style inspection could not be performed automatically in this session due to the host `EPERM` restriction.
- Visual QA is **not** marked passed; instead, the exact winning rule (`style.css:16227` `.form-switch .form-check-input:checked { background-color: #6571FF !important; }`) was identified directly in the compiled theme stylesheet and overridden with scoped `!important` rules in `PosSetting.css`.
- Please hard-refresh (`Cmd+Shift+R`) `http://localhost:8000` → Admin → Settings → POS Settings in Chrome to verify all switches are `#FF6B00` (ON) / `#D1D5DB` (OFF) and `Show` labels are `#FF6B00`.
