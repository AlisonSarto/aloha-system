---
name: Manager controls live in the operational page
description: Keep the manager terminal free of the admin navbar while retaining session and factory controls in its own compact toolbar
type: feedback
modified: 2026-12-19
---

The manager role gets a single-screen operational terminal without the admin
shell navbar. Keep the active factory selector, full-screen control, account
name and logout available inside the terminal's own compact utility toolbar.

**Why:** The confirmed tablet-first experience excludes navbar navigation, while
managers still need the existing session and factory controls during a shift.

**How to apply:** Keep role selection and permissions in `api/navbar/index.php`;
the shell hides its top navigation when `menu_habilitado` is false and
`assets/js/navbar.js` mounts the utility toolbar inside the manager page.
