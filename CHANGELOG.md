# Changelog

Every release is cut with `scripts/release.sh X.Y.Z` from an up-to-date `main`: it runs the tests and build, creates
the annotated tag `vX.Y.Z` and the branch `release/vX.Y.Z` (`GITHUB_RELEASE=1` adds a public Release page), and writes a private local backup
(Git bundle, working-folder snapshot, Plesk package, manifest, checksums). GitHub rulesets freeze `v*` tags and
`release/**` branches: they cannot be moved, merged into or deleted. Work continues on `main` through pull requests.

## Unreleased (2026-12-04)

### Fixed
- **White "Campus Hub is busy. Please try again." box.** On Plesk the aihubdev gateway (`campus-cgi.cjs`) runs only 2
  requests at once and refuses the rest at once with 503, before PHP starts (nothing is saved). The app now sends such
  a request again after a short wait (about 20 seconds in all): every page visit, form post, autosave, person search
  and photo upload (`resources/js/lib/busy.ts`, `busyHttpClient.ts`), and full page loads through the offline helper
  (`public/sw.js`). Other errors are never repeated. A save is never sent twice: when the save worked and only the page
  it leads to was busy, only that page is loaded again. Proposal autosave sends one save at a time and, after a busy
  answer, saves again from the latest text. `@inertiajs/core` and `@inertiajs/react` are pinned to 3.9.1 (one copy). Browser test: `scripts/uat/proposal_committee.mjs` now fails on the busy box.
  The lasting fix is on the gateway side: the newer `campus-cgi.cjs` in the aihubdev repo (8 at once, with a
  waiting line) must be uploaded to the server.
- **Person search spinner kept spinning** on the proposal committee when the box was emptied mid-search; a failed
  search now says so instead of spinning. A student ID typed without dashes (`202507008503`) finds `QIU-202507-008503`.

### Changed
- **Event committee: no need to press Add.** A position with a person picked (and a role for "Other roles") counts as
  filled in; Sign & submit lists them in "Confirm the event committee", saves them on "Yes, add and continue", then
  carries on to the checks and the signature.

## 2026-12-01

### Fixed
- **"You have an unfinished item" email linked to `/campus-hub/campus-hub/...` (404)** when an older copy of the page
  sent its full address: the server now removes the doubled folder before building the link.
- **"banner.gif" showed as an attachment in Gmail's inbox:** the banner is loaded from the site again, now from
  `public/brand/email-banner.gif` (the `public/email/` folder never reached the Plesk server).
- **Email banner missing** (the image was not on the server): the banner now travels inside every email (embedded
  image), so it shows without a download.
- **Black page (e.g. Calendar) in one browser while the server was fine:** the offline helper (`public/sw.js`) could keep
  an error page saved under a script's name. It now saves only real files, and the new cache version drops every old
  copy. A page that still crashes shows "This page hit a problem" with the reason and Reload, never a black screen; a
  page whose code failed to download reloads itself once.

### Changed
- The official QIU logo replaces the "QIU" text mark in the app, the app icons, the favicon and the email banner.

### Fixed (earlier today)
- **Directory import failed on the whole list** when the database refused one row. Each row now saves on its own;
  refused rows are left out and the message says how many and why (by column, never names or emails). Everyone with an
  email comes in: a missing student ID gets `HUB-<id>`, a missing entry year this year (year group left empty).

### Changed
- **Staff are staff only:** someone on the staff list signs in as staff, never also as a student (an old student role
  is removed at sign-in).
- No SLD Officer is created by default any more (`SLD_OFFICER_EMAIL` is empty); the Super Admin adds officers under
  Admins & roles.

### Added
- **SLD Admin → Students:** search by name, email or student ID; All / Signed in / Not yet with counts; the date each
  student last signed in. The Staff list shows "signed in" or "not signed in yet" for everyone.
- **Runs without cron or a terminal (Plesk).** After each page visit the app sends waiting emails and runs due
  scheduled tasks (`schedule:catch-up`; on with `QUEUE_VIA_SCHEDULER=true` or `WORK_AFTER_RESPONSE=true`). Cached
  config and routes older than the uploaded files or `.env` are dropped automatically. **Update database** on SLD
  Admin → Student records sync applies waiting migrations with one press (Super Admin, audited, 3 a minute).
- **SLD Admin → Email** (Super Admin): one-line email status, waiting and failed counts, **Send me a test email** (own
  address only, 3 a minute, audited), **Send failed emails again**, sample emails. `php artisan mail:test <address>`
  does the same from the server. Errors are shown in plain words; the full error stays in the server log.
- **Clearer emails.** The subject starts with the kind (`[Approval needed]`, `[Payment due]`, `[Returned]`, ...), a
  coloured label and a **What to do** line say what the reader must do, and a moving banner (animated GIF, so it moves
  in Gmail too) replaces the CSS-only header.

### Changed
- Haraka gets 5 seconds (`MAIL_TIMEOUT`) before emails go through Gmail directly, instead of no limit.
- **Students and staff from the QIU Directory Hub.** Set `DIRECTORY_LINK` to this app's secret link from the hub.
  Read only when the Super Admin presses SLD Admin → Student records sync → **Refresh from directory** (3 presses a
  minute) or runs `php artisan directory:sync`. New people are added so they can be appointed before their first
  sign-in; existing ones are linked by the hub's id and their name, phone, programme (students) or number,
  department and title (staff) are updated from the hub. Never deletes, deactivates or changes roles; a student's
  email, ID, intake and status are kept; empty hub values never wipe stored ones; a failed or broken answer changes
  nothing.
  - Database: new nullable `hub_id` on `students` and `staff`, `source` on `camsys_sync_runs` (adds columns only).
  - Rollback: revert the commit and `php artisan migrate:rollback --step=1`. People already added stay.
- Browser test `scripts/uat/directory_import.mjs`.

### Changed
- **No timed student or staff sync.** The nightly camsys sync (02:00) and directory sync are removed from the
  scheduler; records change only when the Super Admin presses Sync now or Refresh from directory. The scheduler
  still recalculates year groups at 02:00, sends reminders and runs the queue, so keep the Plesk `schedule:run` task.

## 2026-11-27

### Fixed
- **Subfolder installs (Plesk `https://aihubdev.qiu.edu.my/campus-hub/`).** One build now works at a domain root
  (Render) and in a subfolder. Before, page code loaded from `/build/` outside the folder (black screen), and many
  links, forms and exports (e.g. SLD Admin meetings Excel/PDF) pointed outside the folder (404).
  - Every in-app path goes through `resources/js/lib/url.ts`; Vite builds with a relative base; manifest, service
    worker, offline page and storage URLs follow the folder. Set `APP_URL=https://host/campus-hub` (no slash).
  - Signed-out deep links (`/campus-hub/feed`) now redirect to `/campus-hub/` (200) instead of `/campus-hub` (404).
  - Rollback: revert the commit, rebuild. No schema or data change.
- UAT layout fixes: SLD fees drive form, clubs table, audit details, dashboard labels, finance and meetings on
  phones, proposal date row, club tabs, profile tabs. Contrast: feed composer, calendar year view, dark dashboard.
- Accessibility: no buttons inside links, names on icon-only controls, labelled inputs, keyboard theme switch.
- Theme switch: quick clicks no longer send parallel saves (HTTP 503); the last choice is saved.
- PHP `X-Powered-By` header removed; valid `favicon.ico`.

## 1.0.1 (2026-11-04)

### Security
- **Student directory (`GET /people/lookup`) requires current authority.** Previously any role assignment ever held,
  including former committees, gave access. Now only: SLD Officer / Super Admin; the acting club committee or advisor
  for the current session (incoming committee after handover included; pending and handover-training excluded;
  deactivated staff advisors excluded); or an event committee member for an event in the current session.
  Denied users get `403` and no student data. No schema or data change.
  - Affected: `app/Http/Controllers/PeopleLookupController.php`; pickers in proposal committee, event helpers,
    AGM candidates, SLD club edit.
  - Rollback: revert the commit, or `git checkout v1.0.0 -- app/Http/Controllers/PeopleLookupController.php`,
    then `php artisan optimize:clear`. Nothing else to restore.

### Deployment
- **PHP 8.4.1+ (64-bit) is required everywhere.** The bundled Symfony 8.1 packages refuse to run on PHP 8.3, but the
  Plesk guide allowed it. `composer.json` now states `^8.4.1`. `docs/DEPLOY_PLESK.md` now sets PHP 8.4 for the
  website handler, SSH commands and the scheduled task, lists every required extension, says `proc_open` must stay
  enabled, warns never to run `key:generate` on updates, and adds checks after deploying for each interpreter.
- **Upload limits match the app.** Event documents (video) may be 50 MB, but PHP allowed only 20 MB. The guide and
  `Dockerfile` now use `upload_max_filesize=55M` and `post_max_size=60M` (plus nginx `client_max_body_size 60m`).
  No app validation rule changed.
  - Rollback: revert the commit. On Plesk, put the previous PHP limits back if wanted (PHP 8.4 itself must stay).

## 1.0.0 (2026-11-04)

Version 1 baseline: commit `f3d991d`, tag `v1.0.0`, branches `release/v1` and `release/v1.0.0`.
