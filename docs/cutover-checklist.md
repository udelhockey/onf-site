# Cutover checklist: push staging to live

_Rewritten 2026-12-08 for option B (Bob: "go with option B, no other live changes"). Keep it current; tick items as they're done._

**How we cut over: SiteGround pushes staging over live.** Everything already set up on staging (onf-core, onf-theme, events, series, players, sponsors, redirects, cleaned player pages, imported gifts) goes live in one step.
- A push replaces live's database and files with staging's. So anything that exists only on live has to be brought onto staging first (section 2), and live is frozen from then until the push.
- Live-only since the staging copy, read on live 2026-12-08: **27 GiveWP donations ($2,025, Oct 14 – Nov 11)** and the **2026 DuHadaway Cup** (event, 23-player roster, new player Bill Browne). Nothing else.
- Not carried over on purpose: live's Ninja Forms submissions (already in the Google Sheet; exported as an archive in section 3) and its GiveWP forms (unused once GiveWP is off).
- The push also brings staging's safety switches with it. Section 5 turns them back to live settings.

Who does what:
- **Claude** sets up staging (uploads, tool buttons through Bob's Chrome) and checks every step with read-only WPVibe queries on both sites.
- **Bob** does everything on live and in SiteGround / Stripe, enters keys, and makes the decisions.

---

## 1. Already done on staging

- [x] onf-core **0.20.2** (giving reports; Nemours + Tender Hearts on About; CSV import fix) and onf-theme **0.1.15** (Donate in the phone menu) (2026-12-10). WordPress 7.1.5.
- [x] Registration hook test passed (2026-12-08). Registration form = Event Registration (#4).
- [x] Player pages cleaned up (old GiveWP forms, donor lists, EliteProspects embeds, sponsor logos removed; Undo kept). Sponsor fixes: Bryon DuHadaway → DuHadaway Tool & Die; Luxury Hardware = "Jewelry Exchange of Delaware"; Jim Kelly no sponsor.
- [x] Staging test gifts and test page deleted; totals match live's GiveWP for everything before Oct 14.
- [x] Redirects (Gifts → Settings → Old addresses) in place, including `/2026-duhadaway-cup/` → the new event (checked: lands on `/events/2026-duhadaway-cup/`).
- [x] **2026 DuHadaway Cup** made on staging (2026-12-08): event 35163, Nov 11, 2026, Skating Club of Wilmington, benefits Tender Hearts, Closed, series DuHadaway Cup. New player **Bill Browne** (35164: defenseman, shoots left, Wilmington, DE, photo from live). Roster: 23 players.
- [x] Contact page (2026-12-10, client request): contact form plus a "Get in touch" box with the mailing address, how to mail a check, and the 501(c)(3) / EIN line (same details as the footer).
- [x] GiveWP licence lapsed (Bob, 2026-12-08); off-site backup done.

## 2. Bring live's donations onto staging (the freeze starts here)

- [ ] **Stripe check (Bob):** you can log in to the live Stripe account, and payouts show no GiveWP fee on gifts since Nov 22.
- [x] **Pick the day:** Bob, 2026-12-10 (today).
- [x] **Freeze live (Bob):** from the export on 2026-12-10.
- [x] **Export from live (Bob):** `give-export-payments-12-10-2026.csv` (1,883 rows; in onf-site, git-ignored — delete it after cutover).
- [x] **Import on staging (Claude), 2026-12-10, onf-core 0.20.2:** imported 27, skipped 1,782 already here and 74 not completed.
  - Upload the CSV; check the preview.
  - Set every event to **2026 DuHadaway Cup**, then change **Terry Lemper's** row (his form 34410) to **2026 Rouxster Shootout**.
  - Import.
- [x] **Reconcile (Claude): matched.** 27 gifts, $2,025; all 22 players match the CSV to the cent; 2026 DuHadaway Cup $1,925 / 26 gifts; Rouxster Shootout $684.14 (+$100 Terry Lemper); 0 emails.

- [x] **Rouxster Shootout bracket synced (2026-12-10):** the bracket is the Tournaments plugin's tournament 34280; live had newer results (match version 47). Copied live's `_tbm_matches` + `_tbm_match_version` to staging; identical to live (MD5). The event is still running (round 4 and the final to play), so it stays open and keeps its menu link. **If a score is entered on live before the push, tell Claude to re-sync.**

## 3. Safety copies (live, just before the push)

- [ ] SiteGround → Backups → **create a backup of live** (the way back).
- [ ] Duplicator Pro → full archive of live, downloaded to the Mac (Bob already has an off-site backup; this one is from today).
- [ ] Ninja Forms → Submissions → **export every form** to the Mac (4 Event Registration, 19 20 Something, legacy 6, 8, 13, 14, 15, 18).
- [ ] GiveWP → Donations → Export: the donors CSV, kept with the donations CSV as the GiveWP archive.

## 4. Push

- [x] SiteGround → Site Tools → WordPress → Staging → staging2 → **Push to Live** (full push: files and database). Done 2026-12-10.
- [x] Open https://opennetfoundation.org in a private window: Home, Events, the 2026 DuHadaway Cup, a player page, Donate, About all load on the new design, with `opennetfoundation.org` addresses (no `staging2`). Checked 2026-12-10: siteurl/home are opennetfoundation.org; 0 `staging2` in posts or post meta (only in three log/snapshot options, harmless).

## 5. Turn live back into live (right after the push)

- [x] **Emails on:** WP Mail SMTP → Misc → turn **off "Do Not Send"**. Send a test email from WP Mail SMTP. Do Not Send is off; the $5 gift's receipt, player and admin emails all sent.
- [x] **Zapier on:** Ninja Forms → form 4 (Event Registration) and form 19 (20 Something) → Emails & Actions → switch the **Zapier** actions back on (Google Sheet + Mailchimp).
  - Checked 2026-12-10: form 4 action 56 on, **57 and 120 off**; form 19 action 118 on. Bob (2026-12-10): this is what he wants on; leave 57 and 120 off.
- [x] **GiveWP off:** deactivate GiveWP and its add-ons (Stripe, PDF Receipts, Email Reports, Manual Donations, Elementor widgets). Its tables stay as the archive; don't delete them. (This also takes the copied live Stripe keys out of use.) GiveWP and all add-ons inactive (checked 2026-12-10).
- [x] **Stripe live mode (Bob enters the keys):** Gifts → Settings: Done 2026-12-10 with a new restricted key `ONF website` (rk_live_; Checkout Sessions W, Charges and Refunds W, Payment Intents R, Customers W, Products W, payment-method items as Stripe set them; no payouts/balance). Test connection OK.
  - Live secret key only (`sk_live_…`); there is no publishable-key field because Stripe Checkout doesn't need one.
  - Live Stripe dashboard → Developers → Webhooks → add `https://opennetfoundation.org/wp-json/onf/v1/stripe-webhook` with events `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `charge.refunded`. Paste its signing secret.
  - Switch to **Live** mode, then **Check the Stripe connection**.
  - Clear the test keys (optional; they do nothing in live mode).
- [x] **Registration:** Gifts → Settings → Registration form = Event Registration (#4); "Email each registration to" = bob@ + rroux@.
- [ ] **Giving reports:** Gifts → Reports: check who gets each report and when (they replace GiveWP's Email Reports). Click "Email the latest one to me" once to see one arrive.
- [x] **Search engines:** Settings → Reading → "Discourage search engines" stays **unticked**. blog_public = 1, robots.txt allows all.
- [x] **Redirects:** try a few old addresses: `/donation/`, `/2026-duhadaway-cup/`, `/2024-duhadaway-cup-players/`, `/donor-dashboard/`. all four 301 to the right places.
- [x] **Real-money test (Bob):** give **$5** from a player page with your own card. The gift lands, the receipt email arrives (with PDF), the player and admin emails arrive, totals update. Then **Refund** it from the Gifts list and check it shows as refunded.
  - 2026-12-10: gift #1814, $5 to player 5324, live Stripe session, receipt 26-0002, all three emails sent. Refunded from Gifts the same day: worked (no donor email; by design, see plan).
- [x] **Registration test:** one submission with Bob's details reaches the Google Sheet; delete that row. Done 2026-12-10 on a temporary page /ninja-test/ (form 4 isn't on any public page while no event is open): submission saved (#35176), Zapier → sheet, onf-core registration email sent.
- [x] Unfreeze live. **Cutover done 2026-12-10 (Bob).**

- [x] **onf-core 0.21.0 on live (2026-12-10):** refund email + "Email the donor" checkbox. Uploaded by Claude through Chrome with Bob's OK; active, site pages 200, "Donor refund notice" template showing in Gifts → Settings.

- [x] **Live clean-up (2026-12-10):** Rich's notification address changed to rouxr@comcast.net (Gifts → Settings admin + registration emails; Ninja Forms form 4 "Email Roux" and form 19 admin email; reports already had it). His WordPress login and donor record still use rroux@infosolutionsllc.com (his own account, unchanged). Old Bluehost `favicon.ico` in public_html renamed by Bob; `/favicon.ico` now redirects to the ONF site icon. 52 GiveWP "Give Donor" user accounts deleted (Bob approved; donor records in Gifts → Donors untouched). Roles removed: Give Donor/Manager/Accountant/Worker and WooCommerce Customer/Shop Manager; `view_give_forms` cap removed from users 1 and 2. Users left: Bob (1, 57), Rich (2), Lindsay (3).

- [ ] **When the next event opens registration:** submit form 4 once from the event's registration page and check the player lands on the event (Players → From registration). Trash the temporary /ninja-test/ page if it is still there.

## 6. Tidy up (live, within a few days)

- [x] Move **Donation Confirmation** and the five **Donor Dashboard** pages to Trash (their addresses redirect to `/donate/`).
- [x] Delete plugins: Jetpack, iframe. Deactivate Classic Editor.
- [x] Delete legacy Ninja Forms 6, 8, 13, 14, 15, 18 and their Zaps (after the section 3 export).
- [x] Templates → Theme Builder (Elementor): set "player -general", "ONF Header" and the other Theme Builder templates to Draft if they still show anywhere.
- [ ] Keep staging as it is for a week as a reference; then refresh it from live (SiteGround → Staging → create new copy) and switch its safety settings back on (Do Not Send, Zapier off, Stripe test).

- Done 2026-12-10: the six pages trashed (106, 4510, 4557, 4636, 4642, 4722; addresses still 301 to /donate/). Jetpack and iframe were already gone and Classic Editor already inactive (the push brought staging's plugins). Forms 6/8/13/14/15/18 already gone (deleted on staging). Elementor templates set to Draft: ONF Header (3641), Covid-19 popup (3743), player -general (4211), player - DuHadaway Cup (32503), Duhadaway Cup (32922). Kept: Default Kit (3631, styles the old Elementor pages) and player-loop (4368). Home, a player, the DuHadaway event, About and the bracket all load on the ONF header with no Elementor header.

## 7. After cutover

- [ ] **First week, daily:** Stripe payments match Gifts; Stripe → Webhooks shows no failed deliveries; Gifts → Email log shows receipts sent, not blocked.
- [ ] **Registration form, same sitting as the Zap re-map:** add College, College Class Year, High School, High School Grad Year, Current Team, Jersey Size if missing; Favorite NHL Team becomes a dropdown; re-map the Zapier → Google Sheet step; one test submission, delete its row.
- [ ] Phase 4: rebuild the old Elementor pages on the new templates, then remove Elementor / Elementor Pro and Ultimate Addons.
- [ ] Still open from before: real dates for old events, staff photos and bios, logos for the remaining draft sponsors.
- [x] Update `docs/plan.md`: cutover done, GiveWP retired, dates.

## Way back (if something goes badly on the day)

1. **Before section 5's real-money test:** SiteGround → Backups → restore the section 3 backup. Live is exactly as it was this morning (old design, GiveWP).
2. **After real gifts have come in through ONF:** fix forward if at all possible. If you must restore, every ONF gift is still in Stripe and can be re-entered as a manual gift.

- [x] **onf-theme 0.1.17 + onf-core 0.22.0 on live (2026-12-10):** State dropdown fits, form columns stack on phones; event cards show Register + Donate, event buttons spaced, optional "Dates as shown" field. Uploaded by Claude through Chrome with Bob's OK; onf-theme active, onf-core active, /events/ 200 with the new buttons.

- [x] **Tournament Bracket Manager 1.3.2 + onf-core 0.22.2 on live (2026-12-17):** bracket plugin now clears SiteGround's cached bracket page when results change; author Madkel on both. Uploaded by Claude through Chrome with Bob's OK; both active; SG cache purged; public bracket current (38 scores).
- [x] **Inactive plugins removed on live (2026-12-17, Bob OK):** deleted ACF, AI Agent by SiteGround, MC4WP (its 2 unused forms went with it), My Custom Functions (no saved code), Post Type Switcher, Sidebar Manager, Simple Analytics, Ultimate Addons for Elementor Pro, WP Bulk Delete. Kept inactive: Classic Editor and the six GiveWP plugins (GiveWP tables are the donation archive; its "remove data on uninstall" is off). 32 → 23 plugins, 16 active. Small leftovers stay in the database (old ACF field group, 7 Sidebar Manager sidebars).
