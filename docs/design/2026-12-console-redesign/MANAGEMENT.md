# Managing things, people and settings: audit and rules (2026-12-03)

The owner asked for the redesign to cover this: "We should also be able to manage things and people properly. Audit how settings and so on are best done."

This doc has two parts:
- **Part 1** is a read-only audit of the console as it stands. Every action key in `admin/index.php` (`$actionCaps` and the handler switch, about 200 keys) was checked against every form in `partials/admin-console/` and `partials/admin-phone/`.
- **Part 2** is what good platforms do, and the rules the redesign adopts.

## Part 1: the audit

### What the office can and cannot manage today

✅ means a console form posts to the action. **Orphan** means the handler exists but nothing posts to it. **None** means there is no handler at all.

| Thing | Create | List | Record page | Edit | Archive / suspend | Delete | Bulk | Import / export |
|---|---|---|---|---|---|---|---|---|
| Students | ✅ `user_create` | ✅ | ✅ (partial) | ✅ `user_edit` | ✅ `member_status_set` | Orphan `user_delete` | ✅ `member_bulk` | export only |
| Guardians | ✅ (role parent) | ✅ | inside the child's page | ✅ scope | ✅ unlink | none | none | none |
| Instructors and staff | ✅ `user_create`, `faculty_invite` | ✅ | **none** | ✅ | ✅ `user_status` | Orphan | none | none |
| Admins and tiers | ✅ | ✅ | **none** | ✅ `set_admin_tier` (2 tiers) | ✅ | Orphan | none | none |
| Programmes, courses | ✅ | ✅ | inline | ✅ | courses only (`course_toggle`) | none | none | none |
| Levels | **none** | read only | — | **none** | — | — | — | — |
| Classes (cohorts) | ✅ | ✅ | ✅ | ✅ | ✅ archive / reopen | none | ✅ | none |
| Sessions | ✅ (single and series) | ✅ | ✅ | ✅ reschedule | ✅ cancel | — | series | calendar feed |
| Rooms | **none** (lib only) | read only | — | **none** | — | — | — | — |
| Terms, closures | ✅ | ✅ | ✅ | ✅ | — | ✅ closures | — | — |
| Price books | raw settings numbers | read only | — | via settings | — | — | — | — |
| Discount codes | ✅ | ✅ | — | ✅ | — | none | — | — |
| Invoices | ✅ | ✅ | ✅ | ✅ | ✅ void | — | none | none |
| Aid on an invoice | ✅ award | — | — | — | Orphan `fee_aid_revoke` | — | — | — |
| Rubrics | Orphan | **none** | none | Orphan | — | Orphan | — | — |
| Lessons | ✅ | ✅ | ✅ | ✅ | ✅ retire | ✅ | ✅ | Orphan import / scaffold |
| Recitals | ✅ | ✅ | ✅ | ✅ | ✅ | — | — | — |
| Vetting records | ✅ | ✅ | — | ✅ (re-record) | — | Orphan | — | — |
| Store items | Orphan | read only | — | Orphan | — | Orphan | — | — |
| Class resources | Orphan `resource_add` | ✅ | — | — | — | ✅ | — | — |
| Promo banners, email branding | Orphan | none | — | Orphan | — | Orphan | — | — |
| Data-protection register | Orphan (requests, breaches) | read only | — | Orphan (processors, notes, assessments) | — | — | — | Orphan (DSAR export, erasure) |

### 42 orphan actions, plus 5 dead capability entries

These actions have a handler but no button anywhere in the console. Section 4y of HANDOFF.md said 86; that figure is out of date, and this is the current count.

- **People (5):** `user_delete`, `set_student_type` (the scholarship tier), `avatar_clear`, `datarights_erase`, `notif_read_all`
- **Admissions (3):** `app_bulk_status`, `app_note`, `app_delete`
- **Teaching (4):** `course_approve`, `meet_reconcile`, `meet_sync`, `save_google_meet`
- **Curriculum (8):** `module_save`, `module_scaffold`, `module_import`, `module_proposal_review`, `rubric_create`, `rubric_update`, `rubric_delete`, `seed_starter`
- **Money (2):** `fee_aid_revoke`, `referral_reward`
- **Compliance (13):** `vetting_delete`, `dp_request_open/ack/close/export`, `dp_breach_record/ndpc/subjects/close`, `dp_processor_save`, `dp_note_save`, `dp_assessment_save`, `dp_retention_run`
- **Settings and content (7):** `save_email_branding`, `save_promo_banner`, `delete_promo_banner`, `acadmail_toggle`, `store_item_save`, `store_item_delete`, `resource_add`
- **Dead capability entries (5):** `survey_create`, `survey_status`, `ticket_reply`, `ticket_assign` and `ticket_resolve` appear in `$actionCaps` but have no handler.

### Settings today

- **One home, but not one place.**
  - The Settings home lists 22 groups by area, each with its own page and save (the 2026-12-03 change).
  - Settings also live on **eight other screens**: System health (live classes, storage, automations), Timetable (live-class keys *again*, plus the meeting provider), Invoices (fee review), Curriculum (lesson settings), Vetting (safeguarding mode, the DSO), Data protection (retention mode), Letters (signatories, templates) and the policy blocks.
  - Nothing on the Settings home links to them, and ⌘K does not search settings.
- **Duplicate controls.** The live-class app id and private key can be saved from two screens. Those two screens write two *different* "meeting provider" settings.
- **Integrations are invisible.**
  - Paystack, Flutterwave and mail (SMTP) are set only in the server's `.env` file. They are neither visible nor editable in the console.
  - The AI provider and Drive are read from settings, but nothing writes them.
  - The Google Meet key's handler is an orphan.
  - There is no single page listing which services are connected and whether they work.
- **Change history.**
  - A generic save writes one audit row holding the new values only, not from → to. Only the admissions policy records from → to.
  - The audit screen shows the last 40 rows of anything, with no filter.
- **Validation.** The generic save clamps numbers to 0 or more and cuts text at 300 characters. There are no ranges, no URL or email checks, and no error beside the field.
- **Secrets.**
  - Secrets are write-only on the page, and the worker secret is shown once.
  - They are stored in plain text in the `settings` table.
  - A few cannot be cleared, because a blank field means "keep".
- **Who may change settings.** Everything sits under one capability, `settings`, which only super admins hold. Nothing finer exists: pricing and integration keys need the same power.

### People and access today

- **Creating accounts.** Accounts are created by invitation: no one types or emails a password. Resetting sends a link. This is good, and it stays.
- **Access is two tiers, manager or super, from a fixed map in code** (`auth.php`). You cannot give one person one ability. So a second person who can check money (`fees`) must be made super, which gives them everything.
- **No screen shows who can do what.** `mam_admin_capabilities()` is never rendered.
- **Suspension needs a reason, ends sessions, and refuses self-lockout and removing the last super.** This is good, and it stays.
- **Offboarding stops at suspension.**
  - There is no step that ends someone's teaching across classes or closes their pay.
  - There is no delete, and no erase from this screen.
- **No staff record page.** A staff member's classes, vetting, access, pay and deductions are spread over five screens.
- **No directory of all people.** Guardians are reached only through their children.

### The ten gaps an office hits most

1. No per-person access and no view of who can do what.
2. Settings changes have no from → to history, and settings cannot be found by name.
3. Settings are spread over nine screens, including the duplicated live-class keys.
4. Payment, mail, AI and Drive keys cannot be seen or managed, and there is no integration status.
5. The store catalogue and class resources are read only.
6. The data-protection register is read only. Requests, breaches and erasure carry statutory clocks.
7. Admissions housekeeping (notes, delete, bulk status) has no buttons.
8. Rubrics cannot be managed. Curriculum import, scaffold and proposal review have no buttons.
9. Rooms and levels cannot be created or edited, and price books are raw settings numbers.
10. There is no import, only two exports, no aid revoke, no scholarship toggle, and no delete or erase for people.

## Part 2: what good platforms do

Sources were opened and read, 2026-12-03.

- **A settings home with search, then one page per section.** Shopify groups settings under headings with a short description (https://shopify.dev/docs/api/app-home/patterns/templates/settings).
- **One save bar per section.** It appears only when a value has changed, offers Save and Discard, and stays if the save fails (https://polaris.shopify.com/components/contextual-save-bar).
- **A danger zone at the foot of the page,** where the name must be typed to confirm. Archiving makes a thing read only rather than deleting it (GitHub, https://docs.github.com/en/organizations/managing-organization-settings/archiving-an-organization).
- **Secrets are shown once, then write only;** rotate them if they leak (Stripe, https://docs.stripe.com/keys; Vercel, https://vercel.com/docs/environment-variables/sensitive-environment-variables).
- **Every settings change goes in an admin log:** who, what, when, old and new value (Google, https://support.google.com/a/answer/4579579). The log names both the person acting and the person affected (GitHub audit log).
- **People join by invitation, with a role chosen first.** Invitations expire. Each person gets the least access their work needs (Stripe, https://docs.stripe.com/get-started/account/teams/roles).
- **Built-in roles first, custom roles only as an exception, and a permission-by-role table** (GitHub, https://docs.github.com/en/organizations/managing-peoples-access-to-your-organization-with-roles/permissions-of-predefined-organization-roles).
  - Google's user admins cannot change admin accounts (https://knowledge.workspace.google.com/admin/users/prebuilt-administrator-roles).
  - Keep top admins few (Okta, https://sec.okta.com/seven-fewer-super-admins).
- **Suspend first, delete later.** Transfer the person's data before deleting them (Google, https://support.google.com/a/answer/33314). Suspension is reversible (Atlassian). The owner cannot be deactivated until ownership moves (Slack).
- **NIST SP 800-53:**
  - AC-2: manage the whole account lifecycle.
  - AC-5: separation of duties.
  - AC-6: least privilege, reviewed periodically.
  - https://csrc.nist.gov/pubs/sp/800/53/r5/final
- **Catalogue things have a list page and a record page in two columns** (Polaris, https://shopify.dev/docs/api/app-home/patterns/templates/resource-index).
- **A price that has been used is never edited:** a new price is made and the old one archived (Stripe, https://docs.stripe.com/products-prices/manage-prices).
- **CSV import.** Overwriting is opt-in, and a review step comes before anything is committed (Shopify, https://help.shopify.com/en/manual/products/import-export/import-products).

## Rules the redesign adopts

1. **Every managed thing has a list and a record.** New is on the list. Edit and History are on the record. Archive (or Suspend, for people) is in the Danger zone. Delete appears only when nothing refers to the record. Archived items stay behind a filter and can be restored.
2. **Settings home: search, then a page per section.** The home lists every section by area and searches labels and keys. It links to every place a setting lives, and the duplicates are removed (one place for live-class keys, one meeting-provider setting).
3. **One save bar per section.** The bar appears only when a value has changed. A failed save keeps what was typed. Leaving with unsaved changes asks first. Money, consent and access settings never autosave.
4. **Defaults are visible.** A changed value reads "Changed from default N", with a Reset to default.
5. **Every save records from → to per key** (a secret records "changed", never the value). Each section links to its own history, and the audit trail can be filtered by person, thing and date.
6. **An Integrations page lists one card per service:** payments, mail, live classes, Meet, Drive, storage, AI.
   - Each card shows its status in words (Not set up, Connected, or Failing with the last error), the last successful call, and a Send a test button.
   - Keys are write only, showing the last 4 characters and who set them and when, with Replace and Remove.
   - Keys that live only in `.env` show as "Set on the server", so the office can see they exist.
7. **Access by ability, granted per person, with role templates:** Owner, Finance, Admissions, Office and Teaching lead.
   - An Access screen shows who can do what, with when each row was last reviewed.
   - Raising anyone's access needs a second admin.
   - No one can remove the last owner or their own access.
   - Rows not reviewed in 90 days go to Compliance.
8. **A staff record page** holds classes taught, vetting, access, pay and deductions, sessions and devices with "Sign out everywhere", and that person's audit trail.
9. **Offboarding is Suspend, then Deactivate, then Erase.**
   - Suspend is reversible, ends sessions, and needs a reason.
   - Deactivate also ends the person's teaching from a date and closes their pay.
   - Erase goes only through the data-protection workflow.
10. **People join only by invitation.** Invitations are single use, expire after 7 days, and can be resent or revoked from the person's row.
11. **Price books get effective dates:** draft, then scheduled, then active, then superseded. Invoices keep the price they were issued at.
12. **Import goes through upload, map columns, validate, then preview.** The preview shows "N new · M updates · K skipped", overwriting is opt-in, and nothing is written until the user confirms. Lists of people, classes and invoices also offer Export.
13. **Every orphan action gets its button** on the record or list it belongs to, or is retired on purpose with a reason written down. The five dead capability entries are removed.

These rules are drawn in the design system as five components: SaveBar, SecretField, IntegrationCard, DangerZone and AccessMatrix (https://claude.ai/artifact/UawitMnxcKU5fYAmVfEtsS). Their screens are drawn in the batches.
