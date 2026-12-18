# BigBlueButton Module — User & Admin Manual

## Overview

The BigBlueButton (BBB) module integrates video conferencing directly into HumHub spaces and user profiles. It lets you create and manage meetings, control who can start or join, share public guest links, display session widgets in sidebars, and manage recordings — all without leaving HumHub.

---

## 1. Installation & Initial Setup (Global Admin)

1. Install the module and activate it in **Administration → Modules**.
2. Go to **Administration → BigBlueButton** and enter:
   - **BBB Server URL** — the base URL of your BigBlueButton instance (e.g. `https://bbb.example.com`)
   - **Shared Secret** — the API secret from your BBB server (`bbb-conf --secret`)
   - **BigBlueButton version** — the major version of your BBB server (3 or 4, default 3). It determines the layouts offered in the session settings (see [Meeting Options](#meeting-options)) and how the module checks that a running meeting is still usable.
3. Save. The module is now operational for all spaces.

Optionally configure the **global navigation label** ("Live Sessions" by default), its **sort order** (lower = further left, default 1000) and whether a top-navigation link should appear.

---

## 2. Enabling the Module in a Space

A space admin enables the module under **Space Settings → Modules → BigBlueButton**.

Per-space options (under **Space Settings → BigBlueButton**):

| Setting | Description |
|---|---|
| Show navigation link | Adds a "Live Sessions" entry to the space left sidebar |
| Navigation label | Custom label for the menu item |
| Navigation item sort order | Position of the menu item (lower = further up, default 1000) |
| Sidebar widget sort order | Vertical position of the session widget (1 = top, default) |

**Quick start:** Use the "Create Default Session" button to automatically create a ready-to-use default session for the space with sidebar display enabled.

---

## 3. Sessions

### Creating a Session

Navigate to a space's session list and click **New Session**. The form has the following sections:

#### Basic Information

| Field | Notes |
|---|---|
| **Name** | URL slug (lowercase letters, digits, hyphens — must be unique) |
| **Title** | Display name shown to users |
| **Description** | Rich text — appears on the session page and in search results |
| **Topics** | Tag-style labels for filtering and search |
| **Visibility** | Public (visible to all space members) or Private |

#### Meeting Options

| Option | Description |
|---|---|
| **Layout** | BigBlueButton 3: Custom, Smart, Presentation Focus or Video Focus. BigBlueButton 4: Unified (default), Cameras only, Presentation only, Participants and chat only or Media only. A layout of the other version is replaced by the default of the configured one when the meeting starts. |
| **Mute on entry** | Participants join muted |
| **Allow recording** | Enables recording for this session |
| **Waiting room** | Guests must be admitted by a moderator before joining |
| **Enable public join** | Generates a shareable link for external guests (see [Section 5](#5-public--guest-access)) |
| **Show in sidebar** | Displays the session in the space/dashboard sidebar widget |
| **Space default session** | Marks this as the primary session for the space |

#### Multimedia

| Upload | Constraints |
|---|---|
| **Session image** | PNG/JPG, at least 200 × 200 px — used as the session thumbnail |
| **Presentation (PDF)** | Max 40 MB — uploaded directly into the BBB meeting; first page becomes thumbnail |
| **Webcam background** | PNG/JPG, at least 800 × 400 px — suggested as virtual background for participants |

#### Permissions

By default, access is controlled by the space role system. You can override this for individual sessions:

- **Join by permission** — members with the *Join Session* permission (default: all space members) can join
- **Explicit attendee list** — only the listed users can join
- **Moderate by permission** — members with the *Admin* or *Start Session* permission are moderators
- **Explicit moderator list** — only the listed users are moderators
- **Show moderators** — shows the moderators as badges linked to their profiles right below the title of the session page and the session tile, in a single line (the first few, names shortened if needed; *+N* expands the rest): the explicit moderator list or, with *Moderate by permission*, everybody holding the *Administer sessions* permission. With *Participants join as moderators* a single badge "All invitees" is shown instead
- **Participants may start** — attendees can start the meeting without a moderator present
- **Participants join as moderators** — all participants automatically get moderator rights

---

## 4. Permissions

Three permissions can be configured at global, space, and individual session level:

| Permission | Default Holders | What it allows |
|---|---|---|
| **Administer sessions** | Space admins/owners | Create, edit, delete sessions; manage all recordings |
| **Start session** | Space moderators and admins | Start (launch) a meeting |
| **Join session** | All space members | Join a running meeting |

Permissions are set in the standard HumHub permissions interface (**Space Settings → Permissions**).

**Global administrators** hold all three permissions by default, so they can see and manage every session. Unlike in earlier versions this is not hard-wired: each permission can be denied for the administrator group under **Administration → Users → Groups → Administrator → Permissions**, in which case global admins are treated like regular users. (Exception: sessions hosted on *user profiles* remain editable by system admins — HumHub core grants this for moderation purposes.)

---

## 5. Public / Guest Access

When **Enable public join** is turned on for a session, a shareable link is generated:

```
https://your-humhub.example.com/bbb/public/join/<token>
```

Guests visiting this link:

1. See the session title and a name input field.
2. Enter their display name and click **Join**.
3. Are placed in a waiting room if one is configured, or join directly as a viewer.
4. Always join as **viewer** — they can never start a session or become a moderator.

If a logged-in HumHub user opens a public link, they are automatically redirected to the internal session page.

The public token is regenerated each time the session is saved with public join enabled. Deactivating public join invalidates the old token immediately.

---

## 6. Starting and Joining

- **Start** — Creates the BBB meeting and opens the video conference (in a new window by default).
- **Join** — If the meeting is already running, joining opens the conference directly. If not running yet, the waiting page polls automatically — a **Join now** button appears as soon as the meeting starts.

Members who lack the *Start Session* permission see the waiting page until someone with that permission starts the meeting.

Right before joining a meeting shown as running, the module asks BBB again whether it still exists. If it has ended in the meantime (or got lost on the BBB server), a message is shown and the page returns to the waiting state.

### Live Statistics

While a meeting is running, the session page, the sidebar widget, the public guest page and the Custom Pages elements show:

- the start time of the meeting,
- the number of participants, moderators and webcams,
- a red **REC** badge while a recording is running.

The values update automatically. They are cached for about 20 seconds, so they can lag slightly behind the meeting.

### Bookmarking a Session

If the [Content Bookmarks](https://github.com/humhub/content-bookmarks) module is enabled, logged-in users find a bookmark button (<i class="fa fa-bookmark-o"></i>) in the footer of the session page. A click adds the session to the user's bookmarks, a second click removes it again. Bookmarked sessions are listed under **Bookmarks** in the user's own profile.

> **Note:** Bookmarks are only available for sessions in a space or user profile. Global sessions have no bookmark button, because the Content Bookmarks module only supports content within a container.

---

## 7. Session Chat

Sessions can have a live chat box on the session page, bridged in both directions with the actual in-meeting BBB chat — so members without a video window open (or before the meeting has even started) can still follow and take part in the conversation.

**Enabling it** requires two switches:

1. Global: **Administration → BigBlueButton → Enable session chat**
2. Per session: **Integrate BBB chat** (Basic Information section of the session form)

Both must be on for the chat box to appear.

**Behavior:**

- Messages written before the meeting starts are queued and automatically posted into BBB the moment it starts.
- While the meeting is running, messages sync live in both directions — write in HumHub, it shows up in BBB, and vice versa.
- System dividers mark meeting start/end, recording start/stop, and day changes, so the history reads as one continuous timeline across multiple meetings.
- Links are auto-linked; `*bold*`, `_italic_`, `~strikethrough~` and `` `code` `` are rendered.
- Messages can get emoji reactions (👍 ❤️ 😂 😮 🎉); the author is notified. Reactions live in HumHub only — BBB has no reaction API, so they never appear inside the meeting itself.
- Moderators are notified of new chat messages and of BBB webhook problems; message authors are notified of reactions; anyone who can join is notified when a recording is ready. Each is its own category under **My Settings → Notifications**.

> **A short rant on BBB's chat API.** BigBlueButton was not built to be chat-bridged, and it shows. `sendChatMessage` has no avatar parameter — injected messages just carry a name, so the nice profile picture you see in HumHub's chat box is a HumHub-side illusion that doesn't exist inside the actual meeting. The webhook-registration call (`hooksCreate`) routinely comes back as an HTML error page instead of the XML the SDK expects, even though the hook gets registered fine anyway — so the module has to shrug off the parse exception rather than fail session start over it. And because BBB gives no correlation ID linking "message I sent" to "message BBB echoed back at me," dedup is done by string-matching sender name and message text within the same meeting. None of this is a bug you can file against this module — it's just the shape of the surface BBB actually exposes.

---

## 8. Recordings

If recording is enabled for a session, BBB recordings become available after the meeting ends.

### Viewing Recordings

Recordings are shown on the session detail page. Each recording may contain multiple formats:

| Format | Description |
|---|---|
| `presentation` | Standard shared-screen recording |
| `video` | Webcam video recording |
| `podcast` | Audio-only |
| `screenshare` | Screen capture |
| `notes` | Shared notes |

### Publishing Recordings

By default, recordings are **not visible to regular members**. A session admin must explicitly publish each format:

1. Open the session detail page.
2. Find the recording in the list.
3. Click **Publish** next to the format you want to share.

Published formats become visible to all members who can join the session. Formats can be unpublished at any time.

---

## 9. Sidebar Widget

When **Show in sidebar** is enabled for a session, it appears in the right-column sidebar of the space (and optionally on the global dashboard). The widget shows:

- Session title and thumbnail
- A live indicator badge when the session is running
- Live statistics while the session is running (see [Live Statistics](#live-statistics))
- A quick-access join/start button

The widget's vertical position within the sidebar is controlled by the **Sort order** value in the space BBB settings (lower numbers appear higher).

---

## 10. Sessions Overview & Filters

The sessions overview lists all sessions the viewing user can see and join or start: globally at `/bbb/sessions`, and per space or profile via its BBB navigation item. A session counts as visible if the user may see its content and open its space or profile (members only for private spaces; global admins may open them too).

### Filters

A filter bar below the title narrows the list down:

| Filter | Shows |
|---|---|
| **Search** | Sessions whose title, description, topics or space/profile name contain the search term |
| **Topic** | Sessions with the selected topic |
| **Running now** | Sessions with a meeting in progress |
| **Recently ended** | Sessions whose last meeting ended within the past 7 days, newest first |
| **Moderated by me** | Sessions you join as moderator (the same rule as the key icon on the tiles: explicitly selected, by the *Administer sessions* permission, or with *Join can moderate*) |
| **Created by me** | Sessions you created |
| **Public** | Sessions with a public guest link (see section 5) |
| **With recordings** | Sessions with recordings you can watch: any recording if you manage the session, otherwise only recordings with a published format (see section 8) |

*Running now* and *Recently ended* exclude each other; all other filters combine. The number on each button (and next to each topic) is how many sessions would be left with that filter switched on. **Reset filters** clears all filters but the container dropdown. Tiles of recently ended sessions show *Ended 3 hours ago* instead of *Offline*.

Only filters that make a difference are shown, so the bar stays short, e.g. in a space with a handful of sessions:

- A filter button or topic is offered only if it would keep some, but not all of the listed sessions. Nothing running means no *Running now* button; if you moderate every listed session, *Moderated by me* is hidden.
- The search field appears from 9 listed sessions on.
- Active filters always stay visible, so a bookmarked filter can be switched off.
- With a single session, or where no filter would make a difference, the filter bar disappears entirely.

Recordings are fetched from BBB for many sessions at once and cached for 5 minutes, so a new recording may take a moment to count (it counts right away once BBB reports it as ready via webhook).

### Container dropdown (global overview)

In the global overview a dropdown selects whose sessions are listed:

- **Global sessions** (default) — sessions that belong to no space or profile
- **All sessions** — global sessions plus those of every space and profile, each in its own section
- **A single space or profile** — only spaces and profiles with sessions you can see are offered

The dropdown is only shown if you can see sessions in at least two places (global, spaces, profiles). If you can't see any global session, *All sessions* is the default instead. It is available to all users; everybody only gets what they are allowed to see. This page is also linked in the administration area if the global navigation item is disabled.

Filters are part of the URL (`container`, `q`, `topic`, `status`, `moderated`, `created`, `public`, `recorded`), so a filtered list can be bookmarked or shared, e.g. `/bbb/sessions?container=all&status=running` for everything running right now.

---

## 11. Roles Summary

| Who | Can do |
|---|---|
| Global admin | All of the below, plus global settings and sessions of private spaces in the global overview (default — revocable via group permissions, see section 4) |
| Space admin | Create/edit/delete sessions, publish recordings, manage permissions |
| Space moderator | Start sessions |
| Space member | Join running sessions (if *Join Session* permission granted) |
| Guest (public link) | Join as viewer only (session must be running) |
