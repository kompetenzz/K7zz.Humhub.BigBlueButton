## v1.19.5
### New
- **BigBlueButton 4 support**: New global setting *BigBlueButton version* (3 or 4, default 3, setting `bbbVersion`, `Module::getBbbVersion()`). Existing installations keep their behaviour until it is switched to 4.
  - **Layouts**: BBB 4 dropped `CUSTOM_LAYOUT`, `SMART_LAYOUT`, `PRESENTATION_FOCUS` and `VIDEO_FOCUS` (BBB silently falls back to its default) and offers `UNIFIED_LAYOUT` plus `CAMERAS_ONLY`, `PRESENTATION_ONLY`, `PARTICIPANTS_AND_CHAT_ONLY` and `MEDIA_ONLY`. The session settings offer the layouts of the configured version. A stored layout of the other version is shown as and started with the version's default (`Layouts::normalize()`), so switching the version doesn't lose anything. `bbb_session.layout` becomes a string instead of an ENUM of the BBB 3 layouts (migration `m261211_000000_bbb_layout_varchar`); `Session` accepts the layouts of all versions (`Layouts::all()`), `SessionForm` only those of the configured one (`Layouts::values()`).
  - **Lost meeting check**: BBB 4 removed `/api/rest/clientSettings`, which the hidden probe user fetched to detect meetings bbb-web reports as running although akka-apps has lost them. The probe user now gets the userdata `humhubprobe`; with BBB 4 it fetches its own metadata (`/api/rest/userMetadata`); if bbb-web accepts the session but the userdata is missing, akka-apps doesn't know the meeting (checked once more after 2 seconds before the meeting is treated as lost). Before, the check was always inconclusive on BBB 4, so lost meetings went undetected and every check registered a new probe user.

### Fixed
- **Queued chat messages never reached BBB**: Messages written in the session chat before a meeting started are documented to be posted into BBB once it starts, but the call of `injectPendingMessages()` got lost in v1.0.0 (it ran on `meeting-created`, where BBB doesn't accept chat messages yet). Also lost were messages written between starting a meeting and the first user entering it: they were assigned to the meeting although `sendChatMessage` failed (`meetingNotFound`, bbb-web accepts chat messages only once a user is in the meeting) and never retried. Now every HumHub message is queued until BBB took it: `SessionService::injectPendingMessages()` sends the queue (oldest first) when a user joined (`user-joined` webhook, one retry after a second in case bbb-web hasn't registered the join yet) and whenever a message is written during a meeting. Messages are marked as sent before the request, so BBB's echo via webhook is always recognised; a cache lock keeps concurrent runs from sending twice. Messages BBB rejects for good (longer than 500 characters) are assigned to the meeting unsent and stay HumHub-only instead of being retried. `SessionService::sendChatToMeeting()` and `WebhookProcessor::injectPendingMessages(Session, SessionMeeting)` are replaced by `SessionService::injectPendingMessages()` and `WebhookProcessor::injectPendingMessages(string $internalId)`.

### Changed
- **littleredbutton/bigbluebutton-api-php 6.3**: Updated from 6.1, which doesn't know the BBB 4 layouts. The presentation is now passed as `InlinePresentation` (the name/content signature of `addPresentation()` is deprecated).
- **API checksums with SHA-256** instead of SHA-1 (`SessionService`, `WebhookProcessor`). Supported by all BBB versions the module works with, and keeps working on servers that disable SHA-1 (`supportedChecksumAlgorithms`).
- **HTTP status in the log**: When BBB answers with an HTTP error, the log names the status (`BBB-IsMeetingRunning failed for session … : HTTP 503: Bad response.`) instead of only the library's *Bad response.*, so a server or proxy that is down (503) can be told apart from a wrong URL (404). The HooksCreate warning no longer calls every failure a *response parse error*.
- **Unified "moderators" for notifications and display**: New `Session::getModerators()` returns all users responsible for a session — the explicitly selected moderators (`bbb_session_user` role *moderator*) plus everyone holding the *Administer conference sessions* permission for the session's container (global admins on global sessions, space owner/admins on space sessions, the profile owner on profile sessions). Users who may moderate only because *Join can moderate* (`join_can_moderate`) is enabled are deliberately not included. All session notifications (`ChatMsgReceived`, `RecordingReady`, `WebhookMissing`) are now sent to exactly this set via a single bulk send; the previous implicit recipients (session creator, profile container owner) are removed, so the creator is only notified if they are a moderator themselves. The moderator badges on the session page and tile (*Show moderators*) now list the same unified set instead of either the explicit list or, if empty, only the permission holders.

## v1.19.4
### New
- **Session tiles with status and actions**: The tiles in the sessions overview now show a status badge on the image (*Live* with a pulsing dot, *Offline* with a static hollow dot) and a footer with a *Start*, *Enter waitingroom* or *Join now* button depending on meeting state and permissions, an edit button for session managers, a chat icon linking straight to the session chat (if the chat is enabled for the session) and a details button. Badge and buttons switch automatically when a meeting starts or ends.
- **Show moderators**: New per-session option *Show moderators* (section *Join & Moderation*). When enabled, the session page and the session tile show the moderators right below the title as badges with avatar and name, linking to their profile. Collapsed, they always take a single line: the first three (tiles: two) are shown, followed by a *+N* badge; if space is short, the badges shrink and cut off the names (full name as tooltip), while avatars, key icon and *+N* keep their size. *+N* expands the remaining moderators in the same row, which then wraps, and turns into *−* to collapse them again. Listed are the specifically selected moderators or, with *Moderate by humhub permissions*, everybody holding the *Administer conference sessions* permission for the space (by space role), profile (the owner) or globally (by group, including subgroups). With *Join can moderate* a single badge *All invitees* is shown instead. Disabled accounts are skipped. Off by default (migration `m261126_000000_bbb_add_show_moderators`).
- **Sessions overview filters**: The sessions overview (global, space and profile) gets a filter bar with a search field (title, description, topics and space/profile name), a topic dropdown and the filter buttons *Running now*, *Recently ended* (last meeting ended within the past 7 days, newest first), *Moderated by me* (same rule as the key icon on the tiles), *Created by me*, *Public* (sessions with a guest link) and *With recordings* (any recording for session managers, otherwise recordings with a published format, like on the session page). Status filters exclude each other, everything else combines. Each button shows how many sessions it would leave, *Reset filters* clears all filters but the container. Filters are part of the URL (`q`, `topic`, `status`, `moderated`, `created`, `public`, `recorded`), so filtered lists can be bookmarked.
- **Only useful filters are shown**: A filter button or topic is only offered if it would keep some, but not all of the listed sessions; active filters always stay visible so they can be switched off. The search field appears from 9 sessions on, the container dropdown only with sessions in at least two places. With a single session, or where nothing would make a difference, the filter bar disappears entirely.
- **Container dropdown in the global overview**: A dropdown switches between *Global sessions* (default), *All sessions* (grouped by global, spaces and profiles) and a single space or profile. It lists only spaces and profiles with sessions the user can see, and is available to all users, not just admins (URL parameter `container=global|all|<guid>`). Users who can't see any global session get *All sessions* by default instead of an empty list.
- **Recently ended tiles**: Tiles of sessions whose last meeting ended within the past 7 days show *Ended 3 hours ago* (exact time as tooltip) instead of *Offline*.

### Fixed
- **Specifically selected moderators joined as attendees**: `Session::isModerator()` never recognised the explicit moderator list because of an operator precedence error (`(bool) $role === 'moderator'`). Selected moderators therefore got moderator rights only when they started the meeting themselves, not when joining a running one.
- **Sessions of inaccessible containers in the overview**: The overview now also checks content visibility, the space's visibility and the profile's state, not only the join permission (which is allowed for everybody by default). Private sessions of a public space no longer show up for non-members, nor do sessions of private spaces or disabled profiles in the admin's *All sessions* view (admins still see private spaces, like in the space itself).
- **Empty card below the session tiles**: The overview no longer renders an empty card below the tiles; the hint to create a session moved into the *No conference sessions found.* message and is only shown to users who may create sessions.

### Changed
- **Session links open the session page**: Wall entries, notifications (session started, chat message, chat reaction, recording ready, webhook missing), the Custom Pages session element, the redirect after creating a session and the quit action now open the session page (`/bbb/session/<slug>`, prefixed with its space/profile) instead of the sessions overview with `?highlight=<id>`. `Session::getUrl()` builds the URL via `SessionUrlRule`, so it always uses the session's current slug.
- **Clearly clickable tiles**: The whole tile links to the session page via a stretched link on the title instead of being wrapped in a link (which must not contain buttons). Hovering lifts the tile and underlines the title; keyboard focus outlines the whole tile. Links in the description and topic badges stay clickable.
- **Equal tile heights**: Tiles in a row now have equal height, so their action buttons line up.
- **Tile chat hint**: The *Session chat* label below the description is replaced by the chat icon in the tile footer; the small running/stopped icons next to the title are replaced by the status badge.
- `views/session/_sessionDetails.php` accepts two new optional parameters, `stretchedLink` and `stateIcons`; the session page and the join page are unchanged.
- **"All sessions" toggle replaced**: The *Global sessions* / *All sessions* button group of the global overview is replaced by the container dropdown. Old links with `?view=all` still open *All sessions*.
- `SessionService::listAllGrouped()` is replaced by `SessionService::listEverywhere()` (ungrouped); grouping now happens in `SessionsController`. New in `SessionService`: `getLastEndedAt()` (end of each session's last meeting, one query), `getTopics()` (topics of many sessions, one query) and `getRecordingFormats()`, which asks BBB for the recordings of up to 50 sessions per request (comma separated meeting IDs) and caches them per session for 5 minutes; after a failed request BBB isn't asked again for a minute. The cache is cleared when a recording is ready (`rap-publish-ended` webhook) or deleted (`clearRecordingsCache()`). The filter logic lives in the new `models/SessionsFilter`, and `SessionCard` accepts an optional `lastEndedAt`.

### Removed
- Unused view `views/session/quit.php` (the quit action redirects without rendering it).

## v1.19.3
**BREAKING: HumHub 1.18 is no longer supported. This release requires HumHub 1.19 or later.**

### New
- **Navigation item sort order**: The position of the navigation item can now be configured in the global settings and per space/profile (default: 1000).

### Fixed
- **Default session image**: The fallback image (`conference.png`) was not displayed on HumHub 1.19, because the asset manager's base URL is now an unresolved alias (`@web/assets`). Asset URLs are now resolved via the new `BBBAssets::getAssetUrl()` helper.
- **Public join page with invalid token**: Opening a public join link with an unknown token crashed with a `TypeError` instead of showing "No such session.". Removed a leftover of the members join link and only show the waiting/join area if the session exists.
- **Sessions overview on HumHub 1.19**: The "all" view crashed with `Call to undefined method ProfileImage::hasImage()`. Space and user avatars now use the new `getImage()` API.
- **Sessions overview layout**: Each user's sessions now get their own card. With more than one user, surplus closing tags broke the page layout.

### Changed
- **HumHub 1.18 compatibility removed**: The module now uses the container image API and file store API of HumHub 1.19 without any fallbacks.
- **Session image URL**: New `Session::getImageUrl()` (session image or default image), `Session::getPublicImageUrl()` (same for guests via the public download) and `Session::getDefaultImageUrl()` replace the duplicated image fallback logic in all views and Custom Pages elements.

## v1.19.2
### Fixed
- **File controls without a preview**: Show the Remove checkbox and Change label whenever a stored session image, camera background or presentation file exists, even if no preview is available.
- **Meeting-start network errors**: Catch BBB network exceptions when creating a meeting, log the error code and use the existing user-facing failure message instead of displaying an unhandled exception. For rejected HTTP responses, the logged code identifies the HTTP status.

## v1.19.1
### Fixed
- **Presentation upload on meeting start**: Read presentation files directly from HumHub's file storage and embed their contents in the BBB create-meeting request instead of fetching the public download URL, which could fail with HTTP 404. Supports HumHub 1.19's new storage API while retaining compatibility with HumHub 1.18. Missing presentation files now produce an explicit error.

## v1.19.0
HumHub 1.19 compatibility release. 

### New
- **Live statistics for running meetings**: Session page, sidebar widget, public guest join page and the Custom Pages elements now show the meeting's start time, the number of participants, moderators and webcams, plus a *REC* badge while a recording is running. 
- **Bookmark sessions**: If the [Content Bookmarks](https://github.com/humhub/content-bookmarks) module is enabled, the session page shows a bookmark button in its footer. Bookmarked sessions are listed under *Bookmarks* in the user's profile. Not available for global sessions (without space or profile), since the Content Bookmarks module only supports content within a container. Feature request is posted.

### Fixed
- **Broken/orphaned meetings**: bbb-web may keep reporting a meeting as running although akka-apps has lost it (e.g. after an akka-apps restart), so joining failed inside the BBB client ("Ooops…"). The module now detects this with a hidden probe user that performs the client's own session check, treats such meetings as ended, asks BBB to end them and allows starting the session again. Probes are throttled per session and locked against concurrent pollers. On BBB < 3.0 (no such endpoint) the check is inconclusive and the previous behavior applies.
- **Pre-join check**: Right before joining a meeting shown as running, the browser asks the server for a fresh state (`is-running?fresh=1`, bypassing all caches). If the meeting is gone, the opened window is closed again, a message is shown and the page falls back to the waiting state instead of sending users to a dead join URL.
- **Public file download**: Files of public sessions (e.g. the session image) are now resolved against the uploads directory.

### Changed
- **HumHub 1.19 deprecations**: Replaced `yii\helpers\Html` / `humhub\libs\Html` with `humhub\helpers\Html` and `humhub\modules\ui\form\widgets\*` (`ActiveForm`, `ContentHiddenCheckbox`, `ContentVisibilitySelect`) with their `humhub\widgets\form\*` counterparts.
- **Public guest join page**: Removed the hint for registered users including the "Copy members join link" button; Login is treated correctly now.
- Code style: unified indentation and alignment in views, notifications and models.

## v1.1.2
### Fixed
- Reconcile stale local meeting state with BBB every 5 minutes and on join/start, so forcibly ended meetings no longer keep showing as running or redirect users to a broken join URL.

### Improved
- Send chat notifications only to moderators if meeting is not running.

## v1.1.1
### New
- Allow deleting recordings

### Improved
- Tiedied up sessions list view: remove controls and recordings and just link to session page
- Align with Humhub's default permission scheme: Administrators hold all global permissions by default, but each permission can be denied, in which case global admins are treated like regular users. Same for spaces but not for *user profiles* they remain editable by system admins — HumHub core grants this for moderation purposes.

## v1.0.2
### Fixed
- **Migrations could run more than once on some installations**: All schema migrations are now idempotent — `createTable`/`addColumn` are guarded by a live `getTableSchema()` check, so re-running a migration against an already-migrated schema is a no-op instead of failing with "table/column already exists". This addresses installations where the migration history and the actual schema had drifted apart (partial/aborted updates, restored dumps, or an interrupted uninstall).
- **Uninstall aborted midway on a mismatched schema**: `uninstall.php` now drops each table only if it exists (still in FK-safe, children-first order). Previously a single missing table threw and left the remaining tables behind, while HumHub wiped the whole migration history regardless — so on reinstall the migrations re-ran against the leftover tables and failed. Combined with the idempotent migrations above, a leftover schema now self-heals on the next migrate.
- **Broken `safeDown()` in the permission-fields migration**: `m250721_..._bbb_add_permission_fields` tried to drop a non-existent `waitingroom` column (the actual column is `has_waitingroom`) and never dropped it; the down migration is now correct and idempotent. Also removed erroneous `return false` after successful drops in the public-join and public-token down migrations, and converted the initial migration to `safeUp()`/`safeDown()` for consistency with the rest.

## v1.0.1 – 2026-07-13
### Docs
- **Manual: Session Chat section**: Documented the SyncroChat feature added in v1.0.0 — how to enable it (global + per-session switch), message queuing/live sync behavior, formatting, reactions, and notification categories. Includes a short note on BBB chat-API limitations (no avatar support on injected messages, unreliable `hooksCreate` response format, name/text-based echo dedup).
- **Screenshots**: Updated `session-page.png` to reflect the current chat UI; removed the now-redundant `session-page-chat.png` / `session-with-chat.png`.

## v1.0.0 – 2026-07-13
### New
- **BBB chat integration: SyncroChat**: Meeting chat is now bridged between HumHub and BBB in both directions, via a new BBB meeting webhook (meeting-started/ended, user-joined/left, chat messages, recording state, recording published).
  - Messages written in the HumHub session chat box are relayed live into the BBB in-meeting chat, and vice versa.
  - Messages written before the meeting has started are queued and automatically injected into BBB once the meeting starts.
  - The chat history shows dividers for day changes, meeting boundaries ("Meeting Start" / "Meeting End" with time) and recording state ("Recording started/stopped").
  - Avatars show the HumHub profile picture when the BBB participant can be matched to a HumHub account, otherwise a colored initial bubble (also for anonymous/guest participants).
  - Toggle via a new global setting ("Enable session chat") and a per-session option; disabled by default.
- **Emoji reactions in the session chat**: React to any chat message with 👍 ❤️ 😂 😮 🎉 via a hover picker; a click on an existing badge toggles your own reaction. The message author receives a notification. Reactions live in HumHub only — BBB has no reaction API, so they are not visible inside a running meeting.
- **Message formatting**: URLs in chat messages are automatically linked (opening in a new tab), and WhatsApp-style inline markup is rendered: `*bold*`, `_italic_`, `~strikethrough~` and `` `code` ``. Input is HTML-encoded before formatting, so no markup can be injected.
- **Chat & recording notifications with own categories**: Moderators are notified when someone writes in the session chat (message text included); users are notified when someone reacts to their message and when a recording of a session they can join becomes available. Each type is a separate category in the personal notification settings ("BBB chat message received", "BBB chat reaction received", "BBB recording available", defaults: web; recordings also by e-mail).
- **Webhook health warning**: If webhook registration with the BBB server fails on session start, the module now warns on all channels instead of failing silently: a log entry, a notification to the session's moderators, a red banner on the session page (visible to users who can start the session), and a bold moderator-only message inside the BBB meeting chat. If webhook events do arrive later, the banner clears itself.

### Fixed
- **Session-state polling caused BBB server overload**: Every `is-running` poll (used for the "Active" badge and the join-waiting page) triggered a live, synchronous API call to the BBB server. During a session with many participants, this added up to a steady stream of blocking outbound requests that competed with the meeting's own media load, degrading the whole HumHub instance. `isRunning()` now answers from the local `bbb_session_meeting` table (kept current via the same BBB webhook introduced for chat, which is now always registered for every session regardless of the chat-integration setting), and only falls back to a live BBB call - throttled to at most once per 15s per session - if no local record is found (e.g. webhook not delivered).
- **Notifications were silently dropped**: Session-start (and other) notifications were stored but never delivered for space-hosted sessions because the category default did not enable the web target; additionally, self-directed system warnings were suppressed by HumHub's originator check. Web notifications are now enabled by default for all BBB categories, and all categories are listed in the module config so they appear in the personal notification settings.
- **Chat polling never started mid-visit**: The 5-second chat refresh only started when the meeting was already running at page load. The chat box now listens to the session-state poller and starts/stops its refresh dynamically when the meeting starts or ends.
- **Empty right column**: When chat is disabled for a session and no recordings exist, the session page no longer shows an empty gray right column; the info card is centered instead. With recordings but no chat, the recordings box is shown without height limit.

### Improved
- **Session state polling**: The client-side poll timer now pauses while its browser tab is hidden, and backs off to a 10-minute interval once a meeting has been confirmed running (only "did it end" is left to detect, which is far less time-sensitive than "did it start"). While still waiting for a meeting to start, polling continues at the normal interval even in a hidden tab, so someone waiting in a background tab won't miss a meeting that starts and ends while they're away. After clicking Start/Join, a few quick follow-up polls pick up the new meeting state within seconds.
- **Chat auto-refresh**: The refresh keeps your scroll position while you read older messages (it only follows new messages when you are already at the bottom) and no longer closes an open reaction picker.
- **Recordings box**: Fixed height with its own scrollbar below the chat; the chat scrolls to the newest message only after the recordings box has finished loading, so the position no longer jumps.
- **Module uninstall**: The uninstall migration now drops all module tables (meetings, chat, reactions, joins, recording formats), not just the two original ones.

## v0.19.15 – 2026-06-29
### Fixed
- **Start with hidden presentation**: The join-API user-data key used to hide the default presentation on login was incorrect (`bbb_presentation_hidden_on_login`, not a valid BBB parameter) and was silently ignored by BBB. Corrected to `bbb_hide_presentation_on_join`.

### Improved
- **Session state polling**: Reduced polling frequency for live session state indicators (sidebar/list "Active" badges) from 5s to 60s to lower server load.

## v0.19.14 – 2026-06-03
### New
- **Custom Pages Element Extension**: Two new element types for the HumHub Custom Pages module.
  - **BBB Session** (single): Renders one selected session as a sidebar-style panel (image, title, live badge, description, start/join buttons). Session is chosen via a grouped dropdown (Global → Spaces → Users) in the template editor.
  - **BBB Sessions** (list): Renders a compact, filterable session list as a grid table (thumbnail | title + live badge | topics + description | buttons). Supports filters "Active sessions only" and "Sidebar sessions only", and an additional sort option "By title (A–Z)".

## v0.19.13 – 2026-05-28
### Improved
- **Fallback navigation for hidden nav items**: When the BBB navigation item is hidden (addNavItem = false), the admin/owner- link now is always labeled "Video-Sessions" regardless of the configured nav item title.

## v0.19.12 – 2026-05-20
### New
- **Notifications on session start**: When a session is started, all explicitly assigned attendees and moderators receive a notification with a call icon. In sessions hosted on a user profile, the profile owner is additionally notified if they are not already among the invitees.
- **Configurable start notifications**: Start notifications are now a named category in HumHub's notification settings ("BBB session started"), allowing each user to opt in or out per target (web, e-mail, mobile). The default is ON for sessions on user profiles and OFF for sessions in spaces.
- **Per-session notification toggle**: New "Enable start notifications" checkbox in the session edit form. Administrators can disable start notifications entirely for individual sessions, regardless of each user's personal preference.

### Improved
- **User profile sessions**: Sessions created in a user profile now correctly appear in the profile right-column sidebar ("Show in right column" now works for profiles).
- **User profile sessions**: The default session title in the sidebar shows "Meet me".
- **User profile sessions**: The session edit form no longer shows "Join by permissions", "Moderate by permissions" and Topics for profile-hosted sessions, as these options are not meaningful in that context.
- **Session edit form**: Labels and hints for "Default session" checkbox now correctly reflect the context (Space / Profile / Global).

## v0.19.11 – 2026-05-12
### New
- **Start with right bar collapsed**: New session option to collapse the participants panel (right bar) when participants join. Chat is automatically unavailable when the right bar is collapsed.
- **Start with chat minimized**: New session option to start with the public chat panel collapsed (only available when the right bar is open).
- **Start with hidden presentation**: New session option to hide the presentation when participants join the session.

### Fixed
- Screenshots in documentation

## v0.19.10 – 2026-05-06
### Fixed
- Consistent path-based public join URLs (`/bbb/public/join/TOKEN`) across all views and form
- Routing accepts both path-based and query-param format (`?token=TOKEN`) for backwards compatibility

## v0.19.9 – 2026-04-30
### Improved
- Restructured session edit form with grouped cards (Basic Information, Visibility, In-Session, Join & Moderation)
- New FilePreviewField widget for consistent image/file upload handling
- Added MANUAL.md and improved README.md

## v0.19.8 – 2026-04-30
### Improved
- New screenshots
- Optimize edit page
- Pickup logged out members in guest join page
- Fix rendering md/html in sidebar widget
- Fix displaying global sessions overview in global admin menu 
- Fix displaying space sessions overview link in space gear menu also for global admins

## v0.19.7 – 2026-04-21
### Improved
- Optimize breakout room handling in tabbed context

## v0.19.6 – 2026-04-20
### Improved
- Fix eternal and aggressive session-state checks via javascript
- Better (key) icon for moderation permissions

## v0.19.5 – 2026-04-17
### New
- **Global sessions list**: Admins may view all sessions of the humhub instance in the global sessions list accessible via /bbb/sessions

### Improved
- Optimize waitingroom/join pages for members and guests. 
- Live reflect session status (running/paused) in session views
- Admins see bbb-sessions-page links in the account menu or space gear dropdown if menu items are disabled by config
- Detect logged in user on public gust join page and redirect to member page

## v0.19.2 – 2026-03-27

### New

- **Session detail page**: Each session now has its own page showing the image, description, topics and status — accessible by clicking the session tile or title.
- **Smarter waiting room**: Members waiting for a session to start no longer experience repeated page reloads. As soon as the session starts, a "Join now" button appears automatically.
- **Join in a new window**: The "Join now" button opens the video conference in a new window, keeping the current page in the background.
- **Recordings on the session page**: Available recordings are now also shown on the session detail page.
- **Guest links wait too**: Guests joining via a public link also get the smart waiting room with an automatic "Join now" button when the session starts.
- **Sidebar widgets for global dashboard**: Use the new sidebar widget settings to display boxes of space sessions in the global dashboard.
- **Live indicator badge** for running sessions in the sidebar widget


### Improved

- Fixed an issue where recordings could load indefinitely on slow connections.
- Shorter, cleaner URLs for session pages.
- Global topics back working from current humub master on

## v0.19.1 - 2026-03-25

### New

- **Sidebar widgets**: Use the new sidebar widget settings to display boxes of space sessions.

### Improved

- Better thumbnail image handling

