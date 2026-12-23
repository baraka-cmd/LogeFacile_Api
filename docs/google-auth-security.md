# Google Sign-In and biometric sessions

## Google OAuth configuration

Set `GOOGLE_SERVER_CLIENT_ID` on the API to the OAuth **Web application client ID** used as the ID-token audience. The API verifies the ID-token signature and standard claims with Google's maintained PHP Auth library. It also requires a verified email and a token issued within the last ten minutes. The raw Google ID token is never stored or logged, and a SHA-256 fingerprint is claimed once for ten minutes to reject replay.

Flutter receives only public OAuth client IDs through build-time defines:

```powershell
flutter run --dart-define=GOOGLE_SERVER_CLIENT_ID=<web-client-id> --dart-define=GOOGLE_IOS_CLIENT_ID=<ios-client-id>
```

For a release, pass the same values to `flutter build appbundle` or `flutter build ipa`. Configure an Android OAuth client for the exact application ID and each debug/release signing SHA-1. In the iOS Runner target build settings, set `GOOGLE_IOS_REVERSED_CLIENT_ID` to the reversed value from the iOS OAuth client; `Info.plist` uses this value for the callback URL scheme. Flutter `--dart-define` values do not configure that native URL scheme. Do not add a web OAuth client secret to Flutter.

## Account creation and linking

`POST /api/v1/auth/google` accepts `intent=login` or `intent=register`. Registration requires `account_type=owner|tenant`; Laravel ignores no role claims from Google and never allows public admin creation. Existing Google subjects resolve by stable `sub`. A matching email is never auto-linked: sign in with the existing LogeFacile credentials and use the authenticated `POST /api/v1/auth/google/link` endpoint. The social account table has unique constraints for the provider subject and one Google identity per LogeFacile user. Use a shared Laravel cache store across API instances so the single-use ID-token fingerprint and rate limits are shared.

## Refresh-token families

Every newly issued session links its Sanctum access token and refresh token into one family. Rotation creates a replacement. Reuse of a rotated refresh token revokes the active refresh tokens and Sanctum tokens in that family. Older refresh-token rows are assigned a family at their next rotation.

## Biometric storage

Flutter keeps the short-lived access token in ordinary encrypted platform storage. When biometric login is enabled, the refresh token is written to a separate biometric-gated store and removed from ordinary storage. Android uses a Keystore AES key requiring strong biometric authentication. iOS Keychain uses `biometryCurrentSet` and device-only accessibility. Changing the enrolled biometric set invalidates the protected iOS item; the user must authenticate with password or Google and enable biometrics again.

The API still owns session validity. A biometric unlock uses the protected refresh token to rotate the LogeFacile session and reloads the profile, account status and roles from Laravel. A real logout revokes the linked current-device refresh token and removes both local tokens. Disabling biometric login removes only the biometric gate and does not log out.

## Operational checks

The new migration creates `social_accounts` and adds refresh-family linkage columns. Apply it using the normal deployment migration procedure after taking the deployment's usual database backup. A live Google sign-in still needs the OAuth IDs and Android signing fingerprints configured in Google Cloud Console, then must be exercised on signed Android and iOS devices. Emulator/device prompt behavior cannot be proven by unit tests alone.
