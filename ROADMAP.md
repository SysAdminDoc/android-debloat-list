# Android Debloat List roadmap

## Next data review

- Investigate the 278 unsafe records without package-specific warning text.
  Research note, 2026-12-22: published reports already describe the failure for some of these, including UAD-NG issues 1353 (`com.android.uwb.resources`) and 1107 (`com.android.location.fused`).
- Review replacement-app availability and device-specific evidence before updating any recommendation.
  Research note, 2026-12-22: three suggested apps are gone or archived (`com.iven.musicplayergo`, `com.shadow.blackhole`, `com.bnyro.recorder`), and 47 `replace` records point at an empty list.
