# FR: Core Admin MFA (TOTP + Passkeys / Windows Hello)

Live upstream issue: https://github.com/cmsmadesimple/cmsmadesimple/issues/72

## Architecture (updated)

MFA is a **CMSMS core** concern for best protection:

1. Core admin MFA foundation: TOTP + WebAuthn / Windows Hello (`lib/classes/Mfa/*`, admin challenge/setup)
2. Front-end / member MFA: thin adapters consuming core APIs (separate PR)
3. SMS OTP: optional weaker/alternate factor (separate PR; never SMS-only for admin if avoidable)

Foundation login lifecycle: merged PR #15 (`Core::LoginVerified` + pending auth).

## Related

- Two-stage login foundation: https://github.com/cmsmadesimple/cmsmadesimple/pull/15
- Forced password reset (separate): https://github.com/cmsmadesimple/cmsmadesimple/issues/18
