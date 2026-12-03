<?php

namespace Database\Seeders;

use App\Actions\AddReply;
use App\Actions\AssignTicket;
use App\Actions\OpenTicket;
use App\Actions\ResolveTicket;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use App\Services\SlaMonitor;
use App\Support\BusinessCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('helpdesk.demo_password');
        $admin = User::create(['name' => 'Layla Mansour', 'email' => 'admin@helpdesk.test', 'role' => User::ROLE_ADMIN, 'password' => $password]);
        $nour = User::create(['name' => 'Nour Hassan', 'email' => 'nour@helpdesk.test', 'role' => User::ROLE_AGENT, 'password' => $password]);
        $karim = User::create(['name' => 'Karim Adel', 'email' => 'karim@helpdesk.test', 'role' => User::ROLE_AGENT, 'password' => $password]);
        $mona = User::create(['name' => 'Mona Saeed', 'email' => 'mona@customer.test', 'role' => User::ROLE_CUSTOMER, 'password' => $password]);
        $omar = User::create(['name' => 'Omar Fathy', 'email' => 'omar@customer.test', 'role' => User::ROLE_CUSTOMER, 'password' => $password]);
        $salma = User::create(['name' => 'Salma Nabil', 'email' => 'salma@customer.test', 'role' => User::ROLE_CUSTOMER, 'password' => $password]);

        $policy = SlaPolicy::create([
            'name' => 'Standard support',
            'timezone' => 'Africa/Cairo',
            'business_days' => [7, 1, 2, 3, 4],
            'day_start' => '09:00',
            'day_end' => '17:00',
            'warning_percent' => 80,
            'is_default' => true,
        ]);
        foreach ([
            'urgent' => [60, 240],
            'high' => [120, 480],
            'normal' => [240, 960],
            'low' => [480, 2400],
        ] as $priority => [$response, $resolution]) {
            $policy->targets()->create(['priority' => $priority, 'response_minutes' => $response, 'resolution_minutes' => $resolution]);
        }

        $calendar = BusinessCalendar::forPolicy($policy);
        $now = CarbonImmutable::now();
        $open = app(OpenTicket::class);
        $reply = app(AddReply::class);
        $resolve = app(ResolveTicket::class);
        $assign = app(AssignTicket::class);

        // Each ticket is placed N working minutes in the past so the demo reads the same at any time of day.
        $make = function (User $who, string $subject, string $body, string $priority, int $minutesAgo, ?User $assignee = null) use ($calendar, $now, $open, $assign) {
            $created = $calendar->subtractSeconds($now, $minutesAgo * 60);
            $ticket = $open->handle($who, ['subject' => $subject, 'body' => $body, 'priority' => $priority], $created);
            if ($assignee) {
                $assign->handle($ticket, $assignee, $assignee);
            }

            return [$ticket, $created];
        };
        $after = fn ($created, int $minutes) => $calendar->addSeconds($created, $minutes * 60);

        [$t] = $make($mona, 'Checkout page returns a 500 error', 'Customers see a blank page after pressing Pay. Started this morning.', 'urgent', 50, $nour);

        [$t] = $make($omar, 'Invoice PDF shows the wrong VAT number', 'The VAT number on invoice 2291 belongs to our old company.', 'high', 600);

        [$t, $c] = $make($salma, 'How do I add a second admin user?', 'We need a colleague to manage billing. Where do we invite them?', 'normal', 300, $karim);
        $reply->handle($t, $karim, 'Go to Settings, then Team, and send the invite from there. I can do it for you if you prefer.', false, $after($c, 40));
        $reply->handle($t, $karim, 'Checked their plan: seats are available, no upgrade needed.', true, $after($c, 45));

        [$t, $c] = $make($mona, 'Export to CSV drops the last column', 'The notes column is missing from every export since Sunday.', 'normal', 800, $nour);
        $reply->handle($t, $nour, 'Reproduced. The export trims trailing empty values. Working on a fix.', false, $after($c, 30));

        [$t, $c] = $make($omar, 'Request: dark mode for the dashboard', 'Would love a dark theme for night shifts.', 'low', 3000, $karim);
        $reply->handle($t, $karim, 'Thanks, logged as a feature request with the product team.', false, $after($c, 120));
        $resolve->handle($t, $karim, $after($c, 900));

        [$t, $c] = $make($salma, 'Cannot log in after password reset', 'The reset link says it expired immediately.', 'urgent', 2000, $nour);
        $reply->handle($t, $nour, 'Looking into it now.', false, $after($c, 90));
        $resolve->handle($t, $nour, $after($c, 400));

        [$t, $c] = $make($mona, 'Webhook deliveries are delayed', 'Order webhooks arrive 10 to 20 minutes late.', 'normal', 1100, $karim);
        $reply->handle($t, $karim, 'We found a queue backlog and cleared it.', false, $after($c, 25));
        $resolve->handle($t, $karim, $after($c, 300));
        $reply->handle($t, $mona, 'It is happening again this afternoon.', false, $after($c, 700));

        [$t] = $make($omar, 'Where can I download last year invoices?', 'I need all 2025 invoices as a single archive for the accountant.', 'normal', 20);

        [$t, $c] = $make($salma, 'Update billing address', 'Please change our billing address to the new office.', 'low', 400, $nour);
        $reply->handle($t, $nour, 'Updated. You will see it on the next invoice.', false, $after($c, 60));
        $resolve->handle($t, $nour, $after($c, 90));

        app(SlaMonitor::class)->scan($now);
    }
}
