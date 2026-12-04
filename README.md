# Tiny Helpdesk with SLA

A small helpdesk where every ticket carries two SLA clocks, first response and resolution, computed in **working time**. A ticket opened at 17:00 on Friday with an 8-hour target is due Monday 17:00, not Saturday.

Laravel 13, PHP 8.3, Blade, a hand-written stylesheet (no CDN, no build step). SQLite for the demo, migrations are MySQL-compatible.

![Dashboard](docs/screenshots/dashboard.png)

## What it does

- **Policies.** An admin edits SLA policies: working days, daily window, timezone, warning threshold (default 80%) and a response and resolution target per priority (urgent, high, normal, low). Weekends are whatever the working-day list leaves out, so a Sunday to Thursday week works.
- **Clocks.** Both start at creation. A staff reply (not an internal note) stops the response clock. Resolving stops the resolution clock. A customer reply on a resolved ticket reopens it and the resolution clock **resumes from the time already used**, it does not restart.
- **Scheduler.** `php artisan helpdesk:check-sla` runs every minute. It marks tickets that crossed the warning threshold or breached a target, writes a timeline entry and fires `SlaWarningReached` or `SlaBreached`. Each state is recorded once, so it never repeats. Alerts are mailed to the assignee, or to the admins when the ticket is unassigned.
- **UI.** Colour-coded remaining time per clock (on track, at risk, breached, met, missed) with a live wall-clock countdown to the due time. Filters by state, priority, SLA state and assignee. Assignment, threaded replies, internal notes the customer never sees, priority changes that recalculate targets.
- **Dashboard.** Breach rate, average first response and resolution time (working time), tickets needing attention, per-agent stats, 7 day / 30 day / all time.

![Ticket](docs/screenshots/ticket-breached.png)

## Design notes

- `App\Support\BusinessCalendar` is the one place that does working-time maths: `secondsBetween`, `addSeconds`, `subtractSeconds`, in the policy timezone, results in UTC.
- `App\Services\SlaClock` owns the clock rules. `SlaMonitor` owns warning and breach marking, inside a row-locked transaction. The `*_warned_at` and `*_breached_at` columns are the memory that keeps events from firing twice.
- Replying or resolving first records a breach the scheduler has not seen yet, so a ticket answered late is never counted as on time. It skips the "at risk" alert, since the ticket is being handled right now.
- Actions (`OpenTicket`, `AddReply`, `ResolveTicket`, `ReopenTicket`, `AssignTicket`, `ChangeTicketPriority`) wrap their work in transactions. Form Requests validate, Policies authorise (`TicketPolicy`, `SlaPolicyPolicy`).
- Breach rate is tickets that missed either target over all tickets in range. Averages use working seconds stored on the ticket.
- Editing a policy changes the working hours for open tickets. Their target lengths are snapshotted at creation and stay as they were, unless the ticket priority changes.

## Run it

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
# in another shell, or via cron: * * * * * php artisan schedule:run
php artisan schedule:work
```

Demo accounts (password is `HELPDESK_DEMO_PASSWORD`, see `.env.example`): `admin@helpdesk.test`, `nour@helpdesk.test` and `karim@helpdesk.test` (agents), `mona@customer.test`, `omar@customer.test`, `salma@customer.test` (customers). The seeder places each ticket a fixed number of working minutes in the past, so the demo shows on-track, at-risk, breached, resolved and reopened tickets at any time of day.

## Tests

```bash
php artisan test
```

The same suite runs on every push and pull request through GitHub Actions (`.github/workflows/tests.yml`).

Covers business-hour maths (Friday evening, weekends, custom weeks, timezones, midnight windows), both clocks, reopen-resumes, warning and breach firing exactly once, alert routing, internal note visibility, filters, dashboard maths, the policy editor validation and a full ticket lifecycle.

Abdallah Elhasany | عبدالله الحسني
