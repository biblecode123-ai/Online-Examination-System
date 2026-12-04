# Manual QA — Telegram Login, Linking & Unlink (Production)

Step-by-step script for testing the Telegram auth flows against **https://ofijan.barakaagroplc.com**
with a real Telegram account. Covers the `has_password` unlink-guard cases explicitly.

> Companion to `AUTH_AUDIT.md` (Phase A) and the Telegram-auth implementation (Phase B/D).
> Each step lists the expected result — record PASS/FAIL and the user id per step.

---

## 0. Preconditions

| # | Item | Check |
|---|------|-------|
| 0.1 | A **real Telegram account** (phone-verified) | Telegram app opens and can DM |
| 0.2 | The Ofijan login widget bot is configured | The "Continue with Telegram" widget renders on `/login` — if the button is *absent*, `NEXT_PUBLIC_TELEGRAM_BOT_USERNAME` is unset on the deployed frontend (dev builds console-warn "hidden") |
| 0.3 | Bot domain allow-list | In @BotFather → /mybots → Login Widget → the production domain is listed, or the widget shows *"The domain is not authorized"* |
| 0.4 | Backend deploy state | `google_linked` present in profile payload (see 2.2). If absent, steps marked **[needs e6dbaab]** fall back to backend-422-only verification |
| 0.5 | A **dedicated QA Telegram account**, not your personal one |.unlink steps mutate linkage; use a throwaway number if possible |
| 0.6 | Optional curl helper | Logged-in bearer token for API-level assertions (see §6) |

Test matrix this script walks through:

| Scenario | Account state | Guard expectation |
|----------|---------------|-------------------|
| A | New Telegram-only registration | Unlink **blocked** with "set a password first" |
| B | Telegram-only → password set via Set Password modal | Unlink **allowed** |
| C | Password account → link Telegram → unlink | Unlink **allowed**, identity severed |
| D | Telegram-only → link Google instead of setting a password | Unlink **allowed** (password OR Google rule) |
| E | Expired/stale widget payload | 401, no account created |

---

## 1. Telegram login — new user (Scenario A)

1. Open **https://ofijan.barakaagroplc.com/login** in a fresh incognito window.
2. Locate the **Continue with Telegram** widget (official Telegram iframe).
3. Click it → Telegram's OAuth confirmation popup appears ("Log in to Ofijan…").
4. Press **Accept**.
   - **Expect:** redirect back to Ofijan, logged-in state, student dashboard loads.
   - **Record:** user id (Settings/profile page or §6.1).
5. Telegram app check: the bot has a chat with you (account/notify messages may arrive).

**Negative — Scenario E (payload replay):**

```bash
BASE="https://ofijan.barakaagroplc.com"
curl -s -X POST "$BASE/api/v1/auth/telegram" \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"id":123,"auth_date":1,"hash":"deadbeef","first_name":"Fake"}'
```
- **Expect:** HTTP 401, `invalid or expired payload` (verified live in the auth E2E).

---

## 2. Profile surfaces after Telegram registration

1. Go to **/student/profile** → **Security** section.
   - **Expect [Scenario A]:** Telegram card shows **Connected** with your @handle.
   - **Expect:** the Disconnect control is **replaced by an amber "Set a password first" panel**
     with the reason ("Telegram is the only way to sign in…") and a shortcut button.
     - Deployed code older than `e6dbaab` + matching frontend: button may still say Disconnect —
       record FAIL only if the backend also fails to 422 (§6.4).
2. **[needs e6dbaab] Payload check (§6.2):** `has_password: false`, `google_linked: false`, `telegram_linked: true`.
3. **Password-nudge banner:** while `has_password === false`, an amber nudge shows under the
   header on dashboard pages with a CTA to `/student/profile?focus=security`. Dismissing
   ("Later") snoozes it for 7 days; it reappears on the profile only if still applicable.
4. **Email-verification banner:** for Telegram-registered accounts with an email on file
   (or none), the verification banner behavior should match `AUTH_AUDIT.md` — no crash, no
   misleading "verified" state.

---

## 3. Set-password flow (Scenario A → B)

1. From the amber panel (or `?focus=security` deep link), open **Set a password first →**.
2. Enter a strong password (min 8 chars incl. upper/lower/digit/symbol), confirm, submit.
   - **Expect:** success toast; modal closes.
3. **Verify state flips:**
   - The amber unlink-guard panel is gone; a normal **Disconnect** button shows.
   - The password-nudge banner self-clears on next page load.
   - §6.2 shows `has_password: true`.
4. **Password login proof:** log out, then log in with **email + password** on `/login`.
   - Telegram account must now have an email for this step — check profile; if the
     Telegram registration produced no email, use the profile form to set one first.
   - **Expect:** login succeeds → account is not locked out if Telegram access is lost.

---

## 4. Unlink with password (Scenario B → C semantics)

1. Still logged in, **/student/profile → Security → Disconnect** (Telegram).
2. Confirm the confirmation dialog.
   - **Expect:** HTTP 200 (§6.4 shows `telegram_linked: false`); UI flips to **Connect Telegram**.
3. **Re-link:** press Connect → widget popup → Accept.
   - **Expect:** re-linked to the **same account** (user id unchanged — no duplicates; §6.2/6.4).
4. **Account still password-backed:** log out; log back in via email + password.

---

## 5. Google-instead-of-password variant (Scenario D) — optional

1. On a fresh Telegram-only account (repeat §1), open the Set Password modal but cancel —
   do **not** set a password.
2. Link Google via the Google connect control on the profile.
3. **Expect:** Disconnect (Telegram) is now **allowed** (password OR Google), because
   `google_linked === true` satisfies recovery. Unlink, then confirm Google login still works.
4. Cleanup: re-link Telegram or leave the account in the final state you want to keep.

---

## 6. API-level assertions (curl, optional but recommended)

Store the token from any logged-in session (DevTools → Application → Local Storage →
auth/token key, or Network → request Authorization header):

```bash
BASE="https://ofijan.barakaagroplc.com"
TOKEN="<paste bearer>"      # shell-quoted
H="Accept: application/json"
```

### 6.1 Who am I
```bash
curl -s "$BASE/api/v1/profile" -H "$H" -H "Authorization: Bearer $TOKEN"
```
Expect `success:true` and the user id.

### 6.2 Guard inputs
```bash
curl -s "$BASE/api/v1/profile" -H "$H" -H "Authorization: Bearer $TOKEN" \
  | grep -o '"has_password":[^,}]*\|"google_linked":[^,}]*\|"telegram_linked":[^,}]*'
```
- Scenario A ⇒ `has_password:false`, `google_linked:false`, `telegram_linked:true`.
- Scenario B ⇒ `has_password:true`.

### 6.3 Telegram status endpoint
```bash
curl -s "$BASE/api/v1/auth/telegram/status" -H "$H" -H "Authorization: Bearer $TOKEN"
```
Expect `telegram_linked` true/false matching the UI.

### 6.4 Unlink (server-side guard — authoritative)
```bash
curl -s -X DELETE "$BASE/api/v1/auth/telegram" -H "$H" \
  -H "Authorization: Bearer $TOKEN" -D - -o /dev/null
```
- **Expect 422 + "Set a password (or link Google)"** while Telegram is the only identity.
- After §3 (password set): **Expect 200**, then `status` shows `telegram_linked:false`.
- **Unauthenticated probe:** same DELETE without the bearer ⇒ **401** (verified live).

### 6.5 Set-password double-fire guard
```bash
curl -s -X POST "$BASE/api/v1/set-password" -H "Accept: application/json" \
  -H "Content-Type: application/json" -H "Authorization: Bearer $TOKEN" \
  -d '{"password":"AnotherPw1!","password_confirmation":"AnotherPw1!"}'
```
- Already-passworded account ⇒ **409** "You already have a password. Use change password instead."
  (verified live in the auth E2E).

---

## 7. Regression checklist (must not break)

- [ ] Normal email/password login still works after all Telegram flows.
- [ ] Forgot-password for the QA email answers 200 generically (no 500 oracle).
- [ ] Existing attempts/results unchanged (dashboard counts intact).
- [ ] Logout invalidates the bearer (§6.1 then returns 401).
- [ ] No duplicate accounts: the Telegram id maps to a single user id throughout.

---

## 8. Cleanup & result log

1. Note the final state of the QA account (keep as a permanent QA fixture, or delete via CMS).
2. If a second Telegram account was used for the "already linked to another user" ad-hoc
   check, unlink it or delete that user.

| Scenario | Step | Expected | Actual | PASS/FAIL | Notes |
|----------|------|----------|--------|-----------|-------|
| A | 1.4 | dashboard loads, user id noted | | | |
| E | 1.neg | 401 invalid/expired payload | | | |
| A | 2.1 | amber "set a password first" panel | | | |
| A | 2.2 | payload flags correct | | | |
| A | 2.3 | nudge banner shows / snoozes | | | |
| A→B | 3.2 | password set OK | | | |
| B | 3.4 | email+password login works | | | |
| B | 4.2 | unlink 200, identity severed | | | |
| C | 4.3 | re-link same user id | | | |
| D | 5.3 | Google link satisfies guard | | | |
| — | 7 | regressions green | | | |
