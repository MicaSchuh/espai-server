# SKW WordPress connector – review handover (2026-12-24)

The consolidated source patches have been prepared locally but are not yet committed to this branch. This document is a review inventory, not a release or installation approval.

Base: `55fd753d3fd27bf35ee79ba63dad5c1dc73b6f32`.

- Relaunch connector `d21e5329a15b`: film search, grade/school/subject/location filters, language versions, mobile layout, session and address handling, newsletter integration, reservation outcome handling and availability validation.
- Optional appointment-request calendar correction `d5bde7ab1e87` (separate from the SKW-specific redirect to the project office).
- Separate proposal for `[espai_events]`: remove the debug output and premature termination and handle invalid API responses.

Prior independent laboratory evidence for the relaunch connector: 44/44 event checks, 20/20 address/session checks, 165/165 reservation checks, 8/8 additional checks and 24/24 subsequent browser runs. Calendar correction: 40/40 author tests on its own base. The local combined patches passed targeted synthetic checks under PHP 8.3 and 8.4; full combined WordPress/browser/load tests remain outstanding.

Before deployment: verify the actual manager API contract, hosting performance, project-specific mappings (school types, subjects and film discussion ID), and session/duplicate handling. Cross-device idempotency requires server-side support. No production deployment is authorized by this document.

Server-side film editor date correction remains separate in espai-app/espai-server#1. SKW-specific diagnostic, prewarming and redirect plugins are outside this connector review.
