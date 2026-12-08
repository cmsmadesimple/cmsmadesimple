# FR: Core Admin MFA (TOTP + Passkeys / Windows Hello)

Live upstream issue: https://github.com/cmsmadesimple/cmsmadesimple/issues/72

## Architecture (updated)

MFA is a **CMSMS core** concern for best protection:

1. Core admin MFA foundation: TOTP + WebAuthn / Windows Hello (`lib/classes/Mfa/*`, admin challenge/setup)
2. Front-end / member MFA: thin adapters consuming core APIs (separate PR)
3. SMS OTP: optional weaker/alternate factor (separate PR; never SMS-only for admin if avoidable)

Foundation login lifecycle: merged PR #15 (`Core::LoginVerified` + pending auth).

## Admin unlock (forgotten MFA)

- **UI:** Users & Groups → Edit User → Multi-factor authentication tab (requires **Manage Users**). Disable one factor, disable all, clear recovery codes, or unlock (all + recovery). Confirm dialogs. Audit log without secrets.
- **CLI** (from CMSMS root):
  - `php cli/mfa.php list Admin`
  - `php cli/mfa.php disable-user Admin --type=all`
  - `php cli/mfa.php unlock-user Admin`
  - `php cli/mfa.php clear-recovery Admin`

## WebAuthn public key storage

COSE `x`/`y` are raw bytes. They must be base64-wrapped in JSON (`v:1` envelope). A bare `json_encode($cose)` stores an empty `public_key` and assertions fail with "That passkey is not recognized for this account." Broken enrollments must be disabled and re-enrolled after the fix.

## Related

- Two-stage login foundation: https://github.com/cmsmadesimple/cmsmadesimple/pull/15
- Forced password reset (separate): https://github.com/cmsmadesimple/cmsmadesimple/issues/18
