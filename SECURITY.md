# Security & Bot Check — Hospital Management Software

Audit date: 2026-12-23. Scope: `index.html`, `assets/css/style.css`,
`assets/js/data.js`, `assets/js/app.js`. Manual code only, no WordPress/CMS.

## Findings fixed in this refactor

1. **Inline event handlers removed (XSS / CSP).** All `onclick` / `onchange` /
   `oninput` attributes (which interpolated record IDs into JavaScript strings —
   a crafted imported backup ID could break out of the string) were replaced
   with `data-action` / `data-change` / `data-input` attributes and one
   delegated listener in `app.js`. IDs now travel through `dataset`, never
   through code. This also lets the Content-Security-Policy forbid inline
   scripts entirely.
2. **Content-Security-Policy added** (meta): `default-src 'self'`,
   `script-src 'self'`, `object-src 'none'`, `base-uri 'self'`,
   `form-action 'self'`, images/fonts/connect limited to same origin.
   `style-src` still allows `'unsafe-inline'` because templates use inline
   `style=` attributes for layout only (no user data in styles).
3. **`noindex, nofollow` + `referrer: no-referrer`** added — this demo ships
   with published demo passwords, so search engines must not index it and
   outbound clicks must not leak the URL.
4. **Bot check on login and signup:** hidden honeypot field (bots that fill
   every field are rejected) + simple math captcha (`a + b = ?`, regenerated
   on every login-screen render and after failures).
5. **Login attempt limit / lockout:** 5 wrong attempts lock login for
   5 minutes (counter in `localStorage`, cleared on success).
6. **Session timeout:** 30 minutes of inactivity logs the user out
   (checked every minute and on every render; activity extends the session).
7. **Password fields:** all password inputs are `type="password"` with proper
   `autocomplete` (`current-password` / `new-password`). The Admin
   create-user password field previously rendered as plain text — fixed.
8. **Weak default password removed:** Admin create-user no longer defaults to
   `123456`; a password of at least 6 characters and a valid unique User ID
   (`A–Z a–z 0–9 _ . -`, 3–40 chars) are required. Same validation on signup.
9. **Backup import validation:** imported JSON must contain all expected
   sections with array types before it replaces current data; anything else
   is rejected instead of corrupting the app state.
10. **Output escaping audited:** user-entered values are rendered through
    `esc()` (`& < > " '`); remaining unescaped interpolations were internal
    constants, money/number formatting, or fixed labels. Fixed the unescaped
    ticket date and reply-input ID. No `eval`, no `document.write`, no
    external scripts/CDN anywhere.
11. **External link hardening:** WhatsApp links use
    `rel="noopener noreferrer"`; phone number is digits-only before building
    the `wa.me` URL.
12. **Secrets scan:** no API keys, tokens, private keys or credentials in code
    other than the intentional published demo logins in `data.js` / README.

## Known limits — production backend required

This remains a front-end prototype: data and passwords live in the browser's
`localStorage` in plain text, role checks are client-side, and the bot check /
lockout can be bypassed by anyone with browser dev tools. Before storing real
patient data, move to a backend (Laravel + MySQL recommended) with:

- Hashed passwords (bcrypt/argon2), server-side sessions, CSRF protection
- Server-side role authorization on every request (never trust the client)
- Real Google/Facebook OAuth, server-side captcha (e.g. Turnstile) + rate limit
- HTTPS everywhere, security headers at server level (HSTS, frame-ancestors)
- Audit logs, automated encrypted backups, remove demo accounts + `noindex`
