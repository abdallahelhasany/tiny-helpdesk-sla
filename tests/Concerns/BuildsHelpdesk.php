<?php

namespace Tests\Concerns;

use App\Actions\OpenTicket;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;

trait BuildsHelpdesk
{
    protected SlaPolicy $policy;

    protected User $admin;

    protected User $agent;

    protected User $customer;

    protected function setUpHelpdesk(array $policy = []): void
    {
        $this->policy = SlaPolicy::create(array_merge([
            'name' => 'Standard',
            'timezone' => 'UTC',
            'business_days' => [1, 2, 3, 4, 5],
            'day_start' => '09:00',
            'day_end' => '17:00',
            'warning_percent' => 80,
            'is_default' => true,
        ], $policy));
        foreach (['urgent' => [60, 240], 'high' => [120, 480], 'normal' => [120, 480], 'low' => [480, 2400]] as $priority => [$response, $resolution]) {
            $this->policy->targets()->create(['priority' => $priority, 'response_minutes' => $response, 'resolution_minutes' => $resolution]);
        }
        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->agent()->create();
        $this->customer = User::factory()->create();
    }

    /** 2026-12-04 is a Friday: Monday is 2026-12-07. */
    protected function at(string $datetime): CarbonImmutable
    {
        return CarbonImmutable::parse($datetime, 'UTC');
    }

    protected function openTicket(string $when, string $priority = 'normal', ?User $requester = null): Ticket
    {
        $this->travelTo($this->at($when));

        return app(OpenTicket::class)->handle($requester ?? $this->customer, [
            'subject' => 'Printer will not connect',
            'body' => 'It worked yesterday and now it just blinks.',
            'priority' => $priority,
        ]);
    }
}
