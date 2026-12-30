# Money Smart Kids

A subscription web app that teaches kids aged 5–13 to save and invest through 9 game-based modules. Kids earn Bonus Points (BP) that grow in a Savings Vault and can be redeemed for cash, gold, vouchers or donations — with a cooling-off period and parent approval.

## Stack

| Layer | Choice | Why |
| --- | --- | --- |
| Backend | Laravel 13 (PHP 8.3+) | Auth, validation, scheduler, file uploads and admin built in |
| Frontend | React 18 + Inertia.js 2 | One app, no separate API; React for the animated kid UI |
| Styling / animation | Tailwind CSS 3, Framer Motion, canvas-confetti | Playful, bouncy UI |
| Database | **PostgreSQL 14+** | Strict transactions and row locks keep the points ledger and payouts exact; MySQL 8 also works |
| File storage | `public` disk (local) → S3 / DigitalOcean Spaces in production | Uploaded module videos, images and PDFs |
| Payments | Simulated FPX page for testing; Billplz gateway included | Malaysian FPX, cards and e-wallets |

## Server setup (AlmaLinux 9 / Amazon Linux 2023)

Check which one you have with `cat /etc/os-release`.

**AlmaLinux 9** (PHP 8.3 from the Remi repository):

```bash
sudo dnf install -y epel-release https://rpms.remirepo.net/enterprise/remi-release-9.rpm
sudo dnf module reset -y php && sudo dnf module enable -y php:remi-8.3
sudo dnf install -y php php-cli php-fpm php-pgsql php-mbstring php-xml php-bcmath php-intl php-zip php-gd php-opcache unzip git
sudo dnf module enable -y postgresql:16 && sudo dnf install -y postgresql-server
```

**Amazon Linux 2023**:

```bash
sudo dnf install -y php8.3 php8.3-cli php8.3-fpm php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-bcmath php8.3-intl php8.3-zip php8.3-gd php8.3-opcache unzip git
sudo dnf install -y postgresql16-server
```

Then on both:

```bash
sudo postgresql-setup --initdb && sudo systemctl enable --now postgresql
sudo -u postgres psql -c "CREATE USER msk WITH PASSWORD 'choose-a-strong-password';"
sudo -u postgres psql -c "CREATE DATABASE moneysmartkids OWNER msk;"
# allow password logins: in /var/lib/pgsql/data/pg_hba.conf change "ident" to "scram-sha-256" for 127.0.0.1 and ::1, then
sudo systemctl restart postgresql
```

Install Node.js 20+ for the front-end build (`sudo dnf install -y nodejs` gives a recent version on both systems; check with `node -v`).

## Quick start (local)

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
# create a PostgreSQL database and user, then set DB_* in .env
php artisan migrate --seed
php artisan storage:link
npm run build          # or: npm run dev
php artisan serve
```

Open http://localhost:8000.

### Demo accounts (created by the seeder)

| Role | Login |
| --- | --- |
| Admin | admin@moneysmartkids.test / `password` |
| Parent (Family plan, 2 kids) | parent@moneysmartkids.test / `password` |
| Kid: Aina, 9 (has 1,450 BP) | code `AIN-A01` |
| Kid: Danial, 12 | code `DAN-12X` |

| Licensee owner (centre MSK-0001) | licensee@moneysmartkids.test / `password` |
| Teacher (MSK-0001) | teacher@moneysmartkids.test / `password` |

**Change or delete these accounts before going live.**

## MSK LMS 2027 — Module 1: Centre & Cohort Management

Built against the URS (FR-001, FR-002).

| Who | Where | What they can do |
| --- | --- | --- |
| HQ (role `admin`) | Admin → Centres | Create centres (code `MSK-0001` …), set licence package, licence period, status, owner, royalty split (HQ % / centre %), bank account (encrypted); issue, record or cancel licence fees; renew licences; see each centre's change history |
| HQ | Admin → Licence packages | Edit the RM9,000 / RM15,000 packages (length and student cap are placeholders) |
| Licensee owner (role `licensee`) | `/centre` | See their centre, status, licence period, package, royalty split; pay licence fees online |
| HQ and licensee | Teachers, Cohorts | Add, edit, disable teachers; reset passwords; assign teachers to cohorts and learning modules; create cohorts per intake month and age group |
| Teacher (role `teacher`) | `/teacher` | See their centre, cohorts and assigned modules |

- New owners and teachers get a temporary password shown once to whoever created them; they must change it at first login. Disabled accounts cannot log in.
- A centre starts as **pending** and becomes **active** when its first licence fee is paid; the licence period then starts that day unless set. An active centre past its end date shows as **expired**; a warning appears 60 days before.
- Payments now go through `App\Services\PaymentService`, which handles subscriptions and licence fees and ignores duplicate gateway callbacks (FR-006).
- Every change to centres, fees, teachers and cohorts, and every staff login, is written to `audit_logs`.

**Deploying this update:** pull the code, then `composer install`, `npm install && npm run build`, `php artisan migrate`, `php artisan db:seed --class=CentreSeeder` (adds the two licence packages and a demo centre; skip or delete the demo users in production), and `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`.

## MSK LMS 2027 — Module 2: Student Registration

Built against the URS (FR-003, FR-004).

- **Parent sign-up** asks for name, email, a Malaysian mobile number, the parent's centre and PDPA consent (version and time are stored). Before using the parent area the parent must verify the email **or** the phone with a 6-digit code (valid 10 minutes, 5 tries, a new code at most every 60 seconds). The phone number can be corrected on the verify screen.
- **Child profile:** first name, date of birth (ages 5 to 13), boy or girl, avatar, centre, and the parent's consent for that child. The age group (Little Savers 5–7, Smart Spenders 8–10, Young Investors 11–13) comes from the date of birth. Parents can edit the profile from the child's page. Changing the centre takes the child out of their cohort.
- **Cohort placement:** a new child is placed automatically in the open cohort (planned or active, this month or later, not full) for their centre and age group. If none exists, the child waits, and HQ and the licensee place them from **Students** (`/manage/students`), which filters by centre, cohort, "not in a cohort yet" and name or email. Teachers see the students in each of their cohorts.
- Parents can add children before choosing a plan. The per-plan child limit is gone; learning still needs an active plan.

**Settings (.env):**

| Key | Meaning |
| --- | --- |
| `MAIL_MAILER`, `MAIL_HOST` … | Email codes are sent through Laravel mail. With `log`, they only go to `storage/logs`. |
| `SMS_DRIVER=log` | SMS codes are written to the log. A real SMS gateway (for example a Malaysian bulk SMS provider) plugs in as another `App\Services\Sms\SmsSender`. |
| `VERIFICATION_TEST_MODE=false` | When `true`, the code is also shown on screen. For testing only; keep it `false` in production. |

**Deploying this update:** pull, `composer install`, `npm install && npm run build`, `php artisan migrate`, then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`. Existing parents count as unverified until they verify once; existing children keep working, and their centre and date of birth can be added from the child's page.

## MSK LMS 2027 — Module 3: Subscription & Payment

Built against the URS (FR-005, FR-006, FR-008). Royalty settlement (FR-007) follows in Release 1B; the payment report already records each child's centre for it.

- **Plans per child (FR-005):** Monthly RM120 and Annual RM1,200, editable by HQ in Admin → Plans & rules. The free trial plan is kept but switched off (one trial per child if HQ turns it on). Licence packages (RM9,000 / RM15,000) are in Module 1.
- **Checkout:** on Plan & billing the parent ticks the children to pay for, picks monthly or yearly for each, and pays once. Every payment gets a reference (`MSK-YYMM-000123`) and one line per child (`payment_items`). Paying before a plan ends adds the new period after it.
- **Card auto-renewal (FR-006):** if the parent saves the card at payment, `msk:renew-subscriptions` (daily at 09:00 Malaysia time) charges it when the plan is about to end. A declined card is retried once a day, up to 3 times, and the parent is emailed each time. Parents can turn auto-renewal off or on, and remove saved cards. Only the gateway's card token is stored (encrypted), never card numbers. Parents paying by FPX get one reminder email before the plan ends (days set by HQ).
- **Duplicate callbacks** are still ignored: a payment is completed once only.
- **Entitlement (FR-008):** a child can log in and learn while their plan is active, on trial or in the **grace period** (HQ setting, default 7 days) after an unpaid end date. A plan the parent cancelled ends without grace. Older family-wide plans keep covering all children until they end.
- **HQ Payments report** (`/admin/payments`): filter by date range (Malaysia time), status, type (parent plans / licence fees), centre and search; totals, auto-renewal income, failed and pending counts, parent-plan income by centre; CSV export; "Record payment" for bank transfer or cash received outside the gateway (logged in the audit log).
- Licensees see how many of their students have an active plan; teachers see a "plan not active" tag.

**Test payments:** with `PAYMENT_GATEWAY=simulated`, the test page offers FPX or a test card. Card `4242` renews fine; card `0002` is declined at renewal, to try the grace-period flow.

**Live gateway:** the gateway you choose must support saving cards (tokenisation) for auto-renewal; implement `App\Services\Payments\ChargesSavedCards` for it. The included Billplz class takes one-off payments only, so with Billplz parents pay each period by hand and get reminders.

**Deploying this update:** pull, `composer install`, `npm install && npm run build`, `php artisan migrate`, `php artisan db:seed --class=PlanSeeder` (adds the two plans and switches off the old family plans), then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`. Make sure the scheduler runs, with a cron line for the web user: `* * * * * cd /var/www/moneysmartkids && php artisan schedule:run >> /dev/null 2>&1`.

## MSK LMS 2027 — Module 4: Learning Journey

Built against the URS (FR-009, FR-010).

- **Twelve months per age group:** each module has a *month* (1–12) on its age group's journey (`learning_modules.sequence`). The existing modules took months 1–3 in their current order. HQ adds the rest in Admin → Modules & content → **New module** (a hidden draft using one of the 9 game engines), then fills it in and publishes it. The modules page shows how many of the 12 months are ready per age group.
- **Four weeks per module (FR-010):** Week 1 Meet & Experience (class at the centre), Week 2 Story Time & Mission, Week 3 Interact & Learn (live online class), Week 4 Play, Apply & Achieve. Every lesson or upload now has a **week** and an **audience**: child, parent or teacher. HQ can write a short plan for each week, shown to teachers and parents.
- **Cohort-based release (FR-009):** a cohort's journey starts on its *first class day* (new optional field; otherwise the 1st of the intake month). Month *n* starts *n−1* months later, and its weeks open on days 1, 8, 15 and 22. Children see only their own age group's journey; the story and home mission open in week 2, and the game and quiz in week 4, enforced on the server too. Modules a child finished before stay open. A child not yet placed in a cohort follows a personal schedule from the day their profile was made.
- **HQ override:** on a cohort's **Journey** page (Cohorts → Journey), HQ can move a module's start date (and, by default, every following month by the same number of days, e.g. for a holiday), hold a module, open all its weeks now, or open the whole journey. Each change is in the audit log. Licensees and the cohort's teachers can see the journey but not change it.
- **Teachers** see what each cohort is on now and next, and get each module's teacher and parent materials a set number of days before it starts (HQ setting, default 7). **Parents** see this month's module and week, the week's plan and the parent tips on the child's page.

**Deploying this update:** pull, `composer install`, `npm install && npm run build`, `php artisan migrate`, then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`. Do **not** run `ModuleSeeder` on the live server: it replaces each module's lessons with the sample ones. After deploying, set each live cohort's first class day, check its Journey page, and add modules for the months that are still empty.

## MSK LMS 2027 — Module 5: Module Builder & Versioning

Built against the URS (FR-011, FR-012).

- **Module builder** (Admin → Modules & content → *Open builder*): tabs for **About** (title, emoji, colour, thumbnail, summary, objectives, ages, duration, Bonus Points, kid / parent / teacher activity, home mission), **Weeks 1–4** (a plan per week and content slots for child, parent and teacher: story text, video, image or PDF, uploaded up to 200 MB or linked, e.g. YouTube Unlisted), **Quiz**, **Game**, **Preview** (what a child, parent or teacher sees each week) and **Versions**.
- **Spreadsheet import:** the quiz takes an `.xlsx` or `.csv` sheet with the headings *Question, Option A–D, Correct (A–D, 1–4 or the option text), Explanation*. Each list in a game's settings (coins, shop items, swipe cards, events…) can be imported the same way. Every table has a download button that gives a ready-made template. Files are read in the browser; the server checks the result when the draft is saved.
- **Versioning (FR-012):** children always see the live, published version. Editing starts a **draft**; drafts move **Draft → In review → Published**, and a newer publish marks the previous one *Earlier version*. Nothing published is overwritten, every version is kept, and any earlier version can be restored into a new draft. Children's progress stays linked to the module, and each completion records the version the child finished. **Archive** takes a module off every journey without losing history.
- **Publishing checklist:** a version can only be sent for review or published once it has a title, summary, objective, home mission, a Week 2 story for children, a Week 1 teacher guide, 3–5 quiz questions, game settings, Bonus Points, and a file or link for every video / image / PDF item.
- **Content managers** (new `content` role): HQ adds them at the bottom of Modules & content; they get a temporary password and see only the module pages. They create modules and drafts and send them for review; **only HQ** publishes, returns a version with a comment, archives, or changes a module's age group and month on the journey.
- Uploads are stored per module (`storage/app/public/modules/{id}/`) and are never deleted by edits, since earlier versions may still use them.

**Deploying this update:** pull, `composer install`, `npm install && npm run build` (adds the `read-excel-file` package), `php artisan migrate` (gives every existing module its version 1 from today's content), then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`. Make sure `php artisan storage:link` has been run once so uploaded files are reachable.

## MSK LMS 2027 — Module 6: Story Engine

Built against the URS (FR-013, FR-014).

- **Story builder (FR-013):** in the module builder, add an item of type **Interactive story** (usually Week 2, for children). A story has up to 8 **characters** (name and emoji) and up to 40 **scenes**. Each scene has a character, narration text, an optional scene emoji, picture and narration audio (MP3/M4A), and is one of:
  - **Narration**, then the next scene;
  - **Question**: 2–4 answers, one or more correct, feedback for each answer, then the next scene;
  - **Choice (branch)**: "What would you do?" with 2–3 choices, each with feedback and its own next scene;
  - **Ending**: great, okay or try-again, with a message.
  **Test play** runs the story inside the editor. A story can't be saved with broken links, and a module can't be published if a story has a scene that can't be reached, a question with no correct answer, or no reachable ending.
- **Student story journey (FR-014):** children play the story in the module's Story step. The server keeps their place after every step, so they **resume** where they left off. They can **retry** a question; after two wrong tries the right answer is shown so nobody gets stuck. **Score** = questions right on the first try ÷ questions met on their path. They can play again; the best score is kept. The Story step only counts as done once every open interactive story has reached an ending. Answers and feedback are never sent to the child's device; the server checks every move.
- Each lesson has a fixed **uid** that stays the same across module versions, so a child's saved place survives a new publish (if the scene they were on was removed, they start the story again).
- Parents see each story's best score on the child's page. The demo data includes "Ali at the pasar malam" in month 1 of each age group.

**Deploying this update:** pull, `composer install`, `npm install && npm run build`, `php artisan migrate` (adds lesson uids and story progress), then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`.

## MSK LMS 2027 — Module 7: Home Action Engine

Built against the URS (FR-015, FR-016).

- **Home action builder (FR-015):** the module builder has a **Home actions** tab (up to 3 per module, versioned with the module). Each has a title, objective, instructions, the week it opens, a due date (days after that week opens), a checklist (up to 8 steps), the evidence rule (nothing, a note, a photo, or a photo or a note), the verification rule (parent confirms, or parent then teacher) and reward points. The old single "mission" became each module's first home action.
- **Workflow (FR-016):** **Assigned** (automatically, when the action's week opens for the child) → **In progress** (the child ticks the checklist) → **Submitted** (every step ticked, plus the evidence asked for) → **Parent verified** → **Teacher reviewed** → **Completed**. Points are paid once, on completion. A parent (from Submitted) or the teacher (from Parent verified) can **send it back** with a comment. If an action needs teacher review but the child has no cohort teacher yet, the parent's confirmation completes it. Overdue and late submissions are marked.
- **Where it shows:** children see **To do at home** on their adventure map and do the action in the module's Home action step (they can take a photo on the phone). Parents check actions on Family HQ and see all of a child's actions, with a timeline, on the child's page. Teachers get **Home actions to review** on their dashboard, plus each student's counts (done / being checked / late).
- **Privacy:** photos are stored on the private disk (`storage/app/private/home-actions/{child}/`), never in public storage, and are served only to the child's parent, the child's cohort teachers, the centre's licensee and HQ. `msk:prune-evidence` runs daily at 03:30 and deletes photos of actions completed more than **180 days** ago (Admin → Plans & rules → *Delete home action photos…*).
- A child keeps the version of an action they were given; edits apply to new assignments.

**Deploying this update:** pull, `composer install`, `npm install && npm run build`, `php artisan migrate` (turns each module's mission into a home action and carries over missions already sent or confirmed), then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`. Make sure `storage/app/private` is writable by the web user.

## MSK LMS 2027 — Module 8: Live Classes

Built against the URS (FR-019, FR-021; FR-020's waitlist and clash check in basic form).

- **Session creation (FR-019):** HQ → **Live classes** → *Schedule a class*: title, age group, module (optional), date and time (Malaysia time), length, capacity, trainer, meeting link, the licensee centres taking part, and a note for parents. Edit or cancel later; cancelling emails the parents with your reason.
- **Who is invited:** children in planned or active cohorts of that age group at the chosen centres. With a module set, only cohorts that are on that module on the day (so rolling intakes each get the right class). Places beyond the capacity go on a **waitlist** (first come, first served) and move up if places open. The list updates hourly and whenever HQ or the trainer opens it, until the class starts.
- **Clashes:** a trainer can't be booked for two classes that overlap.
- **Google Meet (FR-021):** for the MVP, HQ creates the meeting in Google Calendar and pastes the link (Zoom and Teams links work too; the provider is detected from the link). The link is shown only to booked children's parents, the children, the trainer and HQ. Creating Meet links automatically needs a Google Workspace connection, a later add-on.
- **Joining:** parents see upcoming classes on Family HQ with **Add to calendar** (.ics file) and, from 15 minutes before the start, a **Join** button; children see a banner on their adventure map and the class in the module's Week 3; teachers see their cohorts' classes; licensees see their centre's classes.
- **Attendance:** trainers (role `trainer`, added by HQ on the Live classes page; centre teachers can also be trainers) see their classes on their dashboard and mark each child **Present, Late, Absent or Excused** from 15 minutes before the start. **Close register** after the class records anyone not marked as absent.
- **Reminders:** `msk:live-class-reminders` runs hourly: it refreshes the class lists for the next two weeks and emails parents once in the 24 hours before each class.

**Deploying this update:** pull, `composer install`, `npm install && npm run build`, `php artisan migrate`, then `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`. The scheduler (cron) must be running for reminders.

## How the flow works

1. **Parent** registers → starts the 14-day free trial or picks a paid plan → pays (FPX) → adds children (each gets an access code).
2. **Kid** logs in with the code (or the parent taps *Play*) → each module has 4 steps: Story → Game (score ≥ 50) → Quiz (≥ 2 of 3) → Home mission.
3. Completing a module pays Bonus Points into the **Pocket**. Extras: +20% for a perfect first-try quiz, +50 for a parent-confirmed mission, +30 per 7-day streak, +500 for finishing a tier, chore points (weekly cap).
4. Kids move points to the **Savings Vault** (1% weekly interest, capped at 50 BP/week) or **lock** them for a goal (4 weeks → +10%; unlocking early pays no bonus). Pocket points can buy avatars.
5. With ≥ 1,000 BP in the Vault, kids request a **reward**: cash, gold, voucher or donation. Points are held for a **7-day cooling-off**; cancelling returns them plus 5%.
6. The **parent approves** (entering the bank account or gold account, stored encrypted) or declines (points go back).
7. **Admin** pays out and records the transfer/partner reference. Gold is converted at the gold price on the approval date.

All rates, thresholds and minimums are editable in **Admin → Plans & rules**. Every point movement is a row in `point_transactions`, so balances can always be audited.

## Admin

- **Modules & content**: edit text, Bonus Points, ages, missions, quiz questions; upload videos (MP4/WebM up to 200 MB), images or PDF worksheets, or paste a YouTube link. Advanced game settings are JSON (e.g. items in Swipe It!, events in Island Investor).
- **Payouts**: approved rewards with the parent's payout details → mark paid with a reference.
- **Plans & rules**: subscription prices and child limits, Bonus Points rules, daily gold price.
- **Families**: parents, plans and children.

## Going live checklist

1. **Server**: PHP 8.3+ with `pdo_pgsql`, PostgreSQL, Node 20+ for the build. Laravel Forge + DigitalOcean/AWS, or a Malaysian VPS. Point the web root at `public/`.
2. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`, database, mail (for password reset — not built yet), `FILESYSTEM_DISK` (use `s3` for large videos).
3. **Scheduler** (weekly interest, goal-lock payouts, cooling-off): add a cron entry
   `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`
4. **Payments**: create a Billplz account, then set `PAYMENT_GATEWAY=billplz`, `BILLPLZ_API_KEY`, `BILLPLZ_COLLECTION_ID`, `BILLPLZ_X_SIGNATURE`, `BILLPLZ_SANDBOX=false`. Test in the Billplz sandbox first. Plans are charged per period; automatic renewal reminders are not built yet.
5. **Gold**: sign up with a licensed, Shariah-compliant gold partner and set the daily price in Admin.
6. **Legal**: have a Malaysian lawyer review cash and gold redemption (Bank Negara stored-value rules) and your PDPA privacy notice and terms before launch.
7. Replace the placeholder plan prices, charity list and voucher list (`app/Http/Controllers/Kid/WalletController.php`).

## Known limits of this MVP

- Game scores are reported by the browser; a determined user could fake a score. Points per module are still paid only once.
- No password-reset email, email verification, or renewal reminders yet.
- Billplz integration is written but untested against a live account; the simulated gateway is what has been tested.
- Single language (English). Bahasa Melayu can be added with Laravel's translation files and a React i18n helper.

## Tests

```bash
vendor/bin/phpunit
```

Covers module rewards and perfect-quiz bonus, failed quizzes, cooling-off and gold conversion, cancel bonus and decline refunds, redemption threshold, weekly interest cap, goal locks, family data isolation, kid login gating and plan child limits.

## Project layout

```
app/Services/PointsService.php        all Bonus Point rules (ledger, vault, locks, redemptions)
app/Services/SubscriptionService.php  trials, checkout, renewals
app/Services/Payments/                gateway interface, Simulated + Billplz
app/Http/Controllers/{Parent,Kid,Admin}/
database/seeders/ModuleSeeder.php     the 9 modules: lessons, game settings, quizzes
resources/js/Pages/{Parent,Kid,Admin} React pages
resources/js/Games/                   the 9 mini-games
resources/js/Components/ui.jsx        shared UI, Mubin mascot and logo files (public/images/brand), confetti
```
