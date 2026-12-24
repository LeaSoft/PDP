# 🧪 PDP regression checklist

A manual run before each release, on top of the automated suite (PHPUnit in CI,
plus ESLint, Prettier and vue-tsc). It covers what the suite cannot see: how
pages look and behave in a browser, in both themes, on a desktop and on a phone.

## How to run it

- **Data:** a copy of production (a fresh dump restored into a local or staging
  database). Take a dump of that copy first, so it can be restored after the run:
  the checklist creates, returns, deletes and restores real records.
- **Build:** the commit that goes to production, with `npm run build`.
- **People:** one account per role. A new user is any account that has never
  signed in (no starting level, tour not seen).
- **Matrix:** every section in both themes (light and dark: the sun/moon button in
  the header) and at two sizes: a desktop (1280 px) and a phone (375–390 px).
  A browser's device mode is enough for the phone.
- **On every page:** no errors in the browser console, no horizontal scroll, nothing
  cut off at the right edge, text readable in both themes, dialogs fit the screen
  with their buttons reachable.

Mark each line ✅, or ❌ with a link to the issue.

## 🆕 New user

- [ ] First visit to the dashboard opens **Choose your starting level**; Continue saves it (toast)
- [ ] Then the tour offer: **Start the tour** walks all steps; no step is off screen; the last one closes it
- [ ] **Not now** / finishing the tour: it is not offered again after a reload
- [ ] Empty states: dashboard, PDP List, Mentees tab
- [ ] Settings: change the name, Save, the sidebar shows the new name

## 🌱 Mentee (PDP owner)

- [ ] Create a PDP: PDP for (self), mentors, name, a template ticked, **Publish** → the PDP page; mentors get “You are a mentor”
- [ ] **Save as draft** keeps it under Drafts; publishing it later notifies the mentors then
- [ ] Add Skill, Edit skill (reorder and remove criteria), Delete skill (confirm, Cancel keeps it)
- [ ] **Add from Template** / **Add to My PDP** from Skill Templates adds the skills to the chosen PDP
- [ ] Click a criterion → Progress entries: add an entry with a file → toast, the mentor gets “New progress entry”
- [ ] A returned entry: the note shows who returned it and why; **Edit and resubmit** → the mentor gets “Entry sent again”
- [ ] Progress & Annex tab and **Download Annex** (PDF opens, headings are bold)
- [ ] **Close PDP** → read-only, **Reopen** → editable again; the mentors get both notifications
- [ ] Edit PDP → **Delete PDP** with a reason → gone from the list, its link says “PDP not found”
- [ ] Share PDP: the picker opens, Share asks for confirmation
- [ ] Dashboard: level, PDP progress (the PDP select and **Open PDP** fit the card on a phone), focus skills
- [ ] Bell: unread count, opening a notification goes to its entry, **Mark all as read** clears the badge

## 🧭 Mentor

- [ ] Dashboard → Mentees tab: counters, **Waiting for your approval**, **My mentees** (nothing cut off on a phone)
- [ ] PDP List → Mentees: waiting entries first; **Approve** approves that entry (toast, the mentee gets “Progress confirmed”)
- [ ] From the bell: a new entry opens the PDP with the entry dialog open
- [ ] **Return** with a comment → the mentee gets “Your entry was returned”
- [ ] Approved entries appear in the annex; the skill's status follows its criteria

## 🛠 Moderator

- [ ] Sidebar shows **User Levels**; Skill Templates shows create, edit and delete
- [ ] Create a template: skills, criteria, a link on a criterion → **Create Template**
- [ ] Edit it, then delete it (confirm): PDPs that took its skills keep them
- [ ] User Levels: change someone's starting level → toast; they get “Your level changed”

## 🔐 Admin

- [ ] Sidebar shows **Admin panel**; every tab opens: Overview, Users, Entries, Mentors, PDPs, Deleted, Logs
- [ ] Users: Roles → Moderator on and off (the user gets “Your role changed”), current level select
- [ ] **Log in as** a user: the bar at the bottom names them; **Back to my account** returns to the admin
- [ ] Deleted: the PDP deleted above is listed with its reason; **Restore** brings it back to its owner and mentors
- [ ] Logs list the actions above (roles, level, login as start/stop)

## 👤 Guest

- [ ] `/` landing page, `/login` (Continue with Google), protected pages redirect to `/login`
- [ ] An unknown address answers 404 (signed in: the app's “Page not found” page)

## After the run

Restore the dump taken before the run, and remove the files uploaded during it
(`storage/app/progress/<entry id>`).

## Runs

### 24.12.2026: before the release after PDP-79 and PDP-DEPLOY-71

On a local copy with QA accounts (not a production copy: no dump was available),
in headless Chrome, both themes, 1280 px and 390 px, plus 320–1280 px for the
dashboard. No console errors, no horizontal scroll on any page.

Not done in this run, still to check on a production copy: Save as draft and
publishing a draft, reordering criteria in Edit skill, sharing a PDP to someone
(the picker was opened, not used), saving an edited template, **Not now** on the
tour offer.

Found and fixed (PDP-DEPLOY-72):

- Dashboard → Mentees tab on a phone: **Waiting for your approval** and **My mentees**
  were wider than the screen and cut off on the right (names, progress, “All mentees’ PDPs →”)
- Dashboard → My growth on a phone (≤ 390 px): **Open PDP →** stuck out of the card;
  focus skills were cut off at 320 px
- Dashboard → My growth at 768–800 px with the sidebar open: a long PDP title in the
  PDP select made the whole page wider than the window, cutting off its right edge
  (the cards and the bell)

Noted, not changed:

- White text on the green buttons has a contrast of 2.85:1 (WCAG asks 4.5:1); the
  colour comes from the design
- Small grey text (priority, “Planned”, entry counts) is 3.6–4.4:1 in the light theme
- A guest gets the framework's plain 404 page, light in the dark theme too (signed-in
  users get the app's page; guests keep the plain one on purpose, see `bootstrap/app.php`)
- Long e-mails in Admin → Users on a phone break in the middle of a word
- On a phone the “Logged in as” bar covers part of the page while it is shown
