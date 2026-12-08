# Cutover checklist: live site moves to onf-theme + onf-core donations

_Written 2026-11-30. Keep it current; tick items as they're done._

**How we cut over: install on live and redo the setup.** Do not push staging over live.
- Staging is a copy of live from early October. A SiteGround push would wipe everything live has gained since then: the 2026 DuHadaway Cup donations and registrations, new players, Ninja Forms entries.
- It would also bring over staging-only things: Stripe test keys, Do Not Send, Zaps switched off, about 1,000 `staging2` addresses.
- Most of the staging setup is one-click tools that are safe to run again. The hand-made part is small (listed in section 4).

Who does what:
- **Bob** uploads zips, clicks buttons and makes the decisions.
- **Claude** checks results (read-only) and builds whatever is still missing.
- Live is connected to WPVibe (2026-11-30, reads only until cutover). Claude checks each step there. Live and staging post IDs overlap (e.g. 34811 is a GiveWP form on live but an event on staging), which is one more reason never to merge the two databases.

---

## 1. Before cutover day (on staging)

- [x] **Staging runs the zips that go live:** onf-core **0.18.6** and onf-theme **0.1.14** (2026-12-08). WordPress 7.1.5; My WP Login Logo and Custom Post Type UI already removed.
- [x] **Registration hook test — passed on staging 2026-12-08** (onf-core 0.18.6). Gifts → Settings → Registration form = "Event Registration (#4)" (it was Off on staging; **set it on live too**). Private test page with form 4 + draft test event whose Registration link = that page. Submission 1 (new person): new draft player with position, phone, email, company, favorite team; entry in the test event (matched by page, jersey L); registration email logged (blocked by WP Mail SMTP). Submission 2 (same email, new phone): same player (no duplicate), phone updated, old phone moved to private notes, entry jersey → XL, second email logged. Note: an unknown company on the form makes a draft Sponsor ("Test Company").
- [x] **Retire GiveWP's old forms everywhere: built in onf-core 0.11.0** (Bob, 2026-11-30). On live, 39 non-player items use GiveWP. The 150 player pages are handled by Player-page donations = ONF.
  - **Event player lists (11 pages)** → redirect to the event page.
  - **Old event pages and posts with a GiveWP "raised" bar (15)**: once GiveWP is off, onf-core draws the same bar with ONF totals, keeping the message and goal. Nothing to do.
  - **GiveWP system pages (Donation Confirmation + 5 Donor Dashboards)** → move to Trash after GiveWP is off. Redirect their addresses to `/donate/`, since old receipt emails link to them.
  - **Others:**
    - Info Solutions landing pages → their holiday-giving events.
    - Old Donate pages (2021 Pre-Draft, 2021 Chowder, Chowder Cup, Pre-Draft — the player-button lists with Ethan Sharp, Noah Barr…) → **Trash** (Bob, 2026-12-02), addresses → `/donate/`.
    - Make Steve Shave keeps its page; its old form turns into nothing, because that fund doesn't take gifts.
    - The Christopher Lavelle page stays as it is; his old form leads to a historical (unpublished) player, so it shows nothing.
  - Any other `[give_form]` left anywhere becomes a "Support <player>" button, or the fund's ONF form. Donor walls and form grids show nothing.

  **Redirect list.** Paste it into Gifts → Settings → Old addresses. The table under the box shows where each line goes; "not published yet" lines start working once the event is published.
  ```
  # Event player lists → event pages
  /2019-foja-players/ event:2019 Face-off for Juvenile Arthritis
  /teen-mental-health-game/faceoff-players/ event:2018 Face-off for Teen Mental Health
  /2019-chowder-cup/players-2019/ event:2019 Chowder Cup
  /2020-chowder-cup/2020-chowder-cup-players/ event:2020 Chowder Cup
  /2024-herb-mitchell-cup-players/ event:2024 Herb Mitchell Cup
  /2024-duhadaway-cup-players/ event:2024 DuHadaway Cup
  /2025-herb-mitchell-cup-players/ event:2025 Herb Mitchell Cup
  /2025-duhadaway-cup-turkey-shootout-players/ event:2025 DuHadaway Cup
  /2026-rouxter-shootout-players/ event:2026 Rouxster Shootout
  /2026-herb-mitchell-cup-players/ event:2026 Herb Mitchell Cup
  /2026-duhadaway-cup-turkey-shootout-players/ event:2026 DuHadaway Cup
  # Info Solutions fund landing pages
  /info-solutions-team-holiday-giving-fund/ series:Info Solutions Team Holiday Giving Fund
  /2024-info-solutions-team-fund/ event:2024 Info Solutions Team Holiday Giving Fund
  /2025-info-solutions-team-fund/ event:2025 Info Solutions Team Holiday Giving Fund
  # Donate page moved to /donate/ (Bob, 2026-12-02); old donate pages + GiveWP system pages
  /donation/ /donate/
  /2021-pre-draft/donate-2021/ /donate/
  /chowder-cup/donate/ /donate/
  /pre-draft/donate/ /donate/
  /2021-chowder-cup/donate/ /donate/
  /donation-confirmation/ /donate/
  /donor-dashboard/ /donate/
  /donor-dashboard-2/ /donate/
  /donor-dashboard-3/ /donate/
  /donor-dashboard-4/ /donate/
  /donor-dashboard-5/ /donate/
  ```
  Check the series name under Events → Series after grouping, and the event names after the migration (fix the line if a name differs).
- [x] **Delete the staging test gifts and test page** (test-mode only). Done 2026-12-08: 4 Stripe test gifts, their email log and 3 test-only donors deleted; test page trashed; totals refreshed. This keeps staging totals matching live for comparison.
- [ ] **Stripe:**
  - Bob can log in to the live Stripe account (opennetfoundation).
  - Optional: ask Stripe about nonprofit pricing, then set the card fee in Gifts → Settings to match.
- [x] **GiveWP licence: lapsed** (Bob confirmed 2026-12-08). Cut over soon; check Stripe payouts for any GiveWP fee on gifts since Nov 22. Was read on live 2026-11-30: GiveWP last saw an active licence on **Nov 22**; its latest check was Nov 28. It has most likely lapsed. The platform fee setting still reads **0%**. Bob: confirm in GiveWP → Licenses. Cut over soon either way, and check Stripe payouts for any fee on gifts made in the meantime.
- [ ] **Pick a cutover day:** a quiet weekday, no event open, about 2–3 hours.

## 2. Cutover day: safety copies first (live)

- [ ] SiteGround → Backups → **create a backup** (restore point).
- [ ] Duplicator Pro → **full archive** of live, downloaded to the Mac.
- [ ] GiveWP → Donations → Tools → **Export**: donations CSV (all columns), donors CSV. Also the Reports → Forms totals. Save all to the Mac.
- [ ] Ninja Forms → Submissions → **export every form**: 4 Event Registration, 19 20 Something, and legacy forms 6, 8, 13, 14, 15, 18.

## 3. Install onf-core (live)

Player pages keep working on GiveWP throughout this section. Visitors see no change yet.

- [ ] Plugins → Add New → Upload **onf-core-X.Y.Z.zip** → Activate.
  - It takes the `player` post type over from CPT UI. Addresses and IDs stay the same.
- [ ] **Gifts → Settings:**
  - [ ] **Stripe: live keys** (publishable + secret). Live mode only works on opennetfoundation.org.
  - [ ] **Webhook:** in the live Stripe dashboard → Developers → Webhooks, add the endpoint shown in Settings (`https://opennetfoundation.org/wp-json/onf/v1/stripe-webhook`).
    - Events: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `charge.refunded`.
    - Paste its signing secret into Settings.
  - [ ] Click **Check the Stripe connection**.
  - [ ] Organization & receipts (name, EIN, address), Emails (from address, admin emails), Donate form (amounts, minimum, card fee): copy from staging.
  - [ ] Registration: form = **Event Registration (#4)**; "Email each registration to" = bob@ + rroux@.
  - [ ] Player pages (defaults): untick anything that's collected only (e.g. height / weight).
  - [ ] **Player-page donations stays on GiveWP for now.**
- [ ] **Tools → ONF Migration:**
  - [ ] Run the migration: events from GiveWP categories, roster entries, contact fields, GiveWP form IDs. Check the numbers against staging (staging got 21 events and 296 entries; live will have more because of DuHadaway 2026).
  - [ ] **Fill EliteProspects IDs.**
  - [ ] **Clean up old player addresses:** dry run first, then run.
- [ ] **Gifts → Totals → "Group events into series and link funds".** Check Events → Series.
- [ ] **Gifts → Import from GiveWP:**
  - [ ] **Review the map before running.** Check the 2026 DuHadaway Cup forms especially: each one should point to the right player and to the 2026 DuHadaway Cup event, not a new "historical" player.
    - Read on live 2026-11-30: 23 forms, 26 completed live gifts, **$1,925.25**, Oct 14 – Nov 11. Every form already sits on a published player page with the same name, so the map should be clean.
  - [ ] Run the import. Then check **Reconcile: every player, event and fund matches GiveWP to the cent.**
  - [ ] Claude verifies independently (row counts, totals, 0 untagged, 0 emails sent).

## 4. Redo the hand-made staging setup (live)

- [ ] **Merge** Nick Falkowski into Nicholas Falkowski (Players → Merge players; on staging, #5712 stayed).
- [ ] **Archive** old youth/junior players: Players → "Last event before 2025" filter → bulk Archive (staging archived 119).
- [ ] **Events:**
  - Set real dates, venues and featured images.
  - **Publish** the past events that should show as cards (staging published 2025 DuHadaway Cup, 2025 Info Solutions Holiday Giving Fund, 2026 Rouxster Shootout, 2026 Herb Mitchell Cup). Add **2026 DuHadaway Cup**.
  - Set every finished event to **Closed**.
  - Fix the migrated event names (e.g. 2018Player → 2018 Face-off for Teen Mental Health).
- [ ] **Tools → ONF Migration → Turn old photo pages into past events:** dry run, then Create events. It turns 2004–2009 Photos into six published, Closed events in no series with no totals, with a photo grid and card image. Their old addresses are added to Old addresses.
- [ ] **Tools → ONF Migration → Set up sponsors** (onf-core 0.18.0+). Makes a Sponsor for each of the 29 past sponsors, points Event sponsors boxes at them, clears the registration hint text saved as players' sponsor, and makes draft sponsors for other typed company names. Then Sponsors → open each draft, add logo + website, Publish.
- [ ] **Tools → ONF Migration → Rebuild the Sponsors page**, then **Retire it** (the "Open Net Foundation" stub).
- [ ] **Tools → ONF Migration → Staff profiles, About and Staff pages:** 1, 2, 3. Fill teams → From old roster lists, and From GiveWP categories.
- [ ] **Tools → ONF Migration → Fill event sponsors from event pages** (dry run, then Fill). Run it before or after Set up sponsors: it links each logo it finds to its Sponsor (making one if needed).
- [ ] **Tools → ONF Migration → Clean up player pages** (onf-core 0.18.5+), after Set up sponsors and Fill EliteProspects IDs. Dry run, look over the list, then Clean up. It removes the old GiveWP forms, donor lists, "has raised" lines, EliteProspects embeds, sponsor logos and the headings/dividers around them; bios, awards, photos and videos stay. Undo puts the old text back. Before it on live: Bryon DuHadaway's sponsor → DuHadaway Tool & Die; Luxury Hardware gets the other spelling "Jewelry Exchange of Delaware" (trash the JEx draft); Jim Kelly has no sponsor.
- [ ] **Funds:** publish **General Donation** with "Accepting gifts" ticked, plus an excerpt and image. Leave the other funds as drafts.
- [ ] **Donate page** (ID 6, now `/donate/`): delete the old "Support a Player" and "General Donation" buttons (they point at GiveWP pages); replace with the intro line used on staging: "Every gift funds treatment, counseling, education and support for kids facing health problems, disabilities and illnesses. Back a player in an event that is fundraising now, or give to a fund any time." The event and fund cards below come from the template.
- [ ] **Rewards / Show on player pages / suggested amounts:** only needed for an event that's open. Set them when the next event is created.
- [ ] Review Players → From registration (should be empty right after install).

## 5. Switch the look and the donations (live)

- [ ] Appearance → Themes → upload **onf-theme-X.Y.Z.zip** → **Live Preview**:
  - Check Home, Events, an event, a player, Donate, About.
  - Then **Activate**. Astra stays installed as the way back.
- [ ] **Header menu** (Site Editor → Navigation). Copy the current staging menu:
  - 2026 Rouxster Shootout Bracket (page)
  - Events `/events/`
  - Sponsors `/sponsors/`
  - About `/about/`
  - Contact `/contact-us/`
  - Add 20 Something Hockey `/20s/` back if wanted; it isn't in the staging menu right now.
- [ ] Pages → **Donate** (ID 6) → Template **Donate page**, and **slug `donate`** (address `/donate/`; was `/donation/`, Bob 2026-12-02). Trash the four old Donate pages first (pre-draft, chowder-cup, 2021-pre-draft, 2021-chowder-cup) — today live's `/donate/` lands on the old Pre-Draft one. Footer link and header button already point at /donate/.
- [ ] Templates → Theme Builder (Elementor) → set **"player -general"** and the other Theme Builder templates (including the "ONF Header") to **Draft**.
- [ ] Gifts → Settings → **Player-page donations = ONF**. Old GiveWP forms disappear from player pages; the ONF Donate block shows.
- [ ] Paste the **redirect list** (section 1) into Gifts → Settings → Old addresses. Every line should resolve once the past events are published.
- [ ] **Real-money test (Bob):**
  - Give **$5** from a player page with your own card.
  - Check that the gift lands, the receipt email arrives (with PDF), the player and admin emails arrive, and the totals update.
  - Then **Refund** it from the Gifts list and check it shows as refunded.

## 6. Retire GiveWP (live)

- [ ] **Run Import from GiveWP once more** to pick up any gifts made during the cutover window (only new ones are added). Reconcile again.
- [ ] **Deactivate GiveWP** and its add-ons (Stripe, PDF Receipts, Email Reports, Manual Donations, Elementor widgets). onf-core then takes over the old GiveWP shortcodes.
  - Click through a few old pages: 2022 Chowder Cup (raised bar), Save Our Rinks, a redirected player list.
  - Move **Donation Confirmation** and the **five Donor Dashboard** pages to Trash. Their addresses keep redirecting.
  - Its tables stay in the database as the archive. Don't delete them.
- [ ] Delete plugins: **Jetpack**, **iframe**, **My WP Login Logo**, **Custom Post Type UI**. Deactivate **Classic Editor**.
- [ ] Delete legacy Ninja Forms 6, 8, 13, 14, 15, 18 and their Zaps (after the exports in section 2).
- [ ] Leave Ninja Forms form 4 and form 19 and their **Zapier → Google Sheet + Mailchimp** actions untouched.

## 7. After cutover

- [ ] **First week, daily:**
  - Stripe dashboard payments match Gifts.
  - Stripe → Webhooks shows no failed deliveries.
  - Gifts → Email log shows receipts sent, not blocked.
- [ ] **Registration form (live), same sitting as the Zap re-map:**
  - Add College, College Class Year, High School, High School Grad Year, Current Team, Jersey Size if missing.
  - Favorite NHL Team becomes a dropdown.
  - Re-map the Zapier → Google Sheet step (new fields have new keys).
  - Do one test submission with Bob's details and delete its sheet row.
- [ ] Phase 4: rebuild the old Elementor pages on the new templates. Then remove Elementor / Elementor Pro and Ultimate Addons.
- [ ] Update `docs/plan.md`: cutover done, GiveWP retired, dates.

## Way back (if something goes badly on the day)

1. Gifts → Settings → Player-page donations = **GiveWP**: the old forms are back on player pages straight away.
2. Appearance → Themes → activate **Astra**, and set the Elementor Theme Builder templates back to Published.
3. Last resort: restore the SiteGround backup from section 2. Anything given through ONF after that point is still in Stripe and can be re-entered as manual gifts.
