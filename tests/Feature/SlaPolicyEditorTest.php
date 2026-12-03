<?php

namespace Tests\Feature;

use App\Models\SlaPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsHelpdesk;
use Tests\TestCase;

class SlaPolicyEditorTest extends TestCase
{
    use BuildsHelpdesk, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHelpdesk();
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Premium support',
            'timezone' => 'Africa/Cairo',
            'business_days' => [7, 1, 2, 3, 4],
            'day_start' => '08:00',
            'day_end' => '18:00',
            'warning_percent' => 75,
            'targets' => [
                'urgent' => ['response_minutes' => 30, 'resolution_minutes' => 120],
                'high' => ['response_minutes' => 60, 'resolution_minutes' => 240],
                'normal' => ['response_minutes' => 120, 'resolution_minutes' => 480],
                'low' => ['response_minutes' => 240, 'resolution_minutes' => 960],
            ],
        ], $overrides);
    }

    public function test_only_admins_can_reach_the_editor(): void
    {
        $this->actingAs($this->agent)->get('/policies')->assertForbidden();
        $this->actingAs($this->customer)->get('/policies/new')->assertForbidden();
        $this->actingAs($this->agent)->post('/policies', $this->payload())->assertForbidden();
        $this->actingAs($this->agent)->put("/policies/{$this->policy->id}", $this->payload())->assertForbidden();
        $this->actingAs($this->admin)->get('/policies')->assertOk()->assertSee('Standard');
    }

    public function test_an_admin_can_create_a_policy_with_targets(): void
    {
        $this->actingAs($this->admin)->post('/policies', $this->payload())->assertRedirect('/policies');

        $policy = SlaPolicy::where('name', 'Premium support')->firstOrFail();
        $this->assertSame([7, 1, 2, 3, 4], $policy->business_days);
        $this->assertSame(75, $policy->warning_percent);
        $this->assertCount(4, $policy->targets);
        $this->assertSame(30, $policy->targetFor('urgent')->response_minutes);
        $this->assertFalse($policy->is_default);
    }

    public function test_updating_changes_hours_and_targets_and_can_switch_the_default(): void
    {
        $this->actingAs($this->admin)->put("/policies/{$this->policy->id}", $this->payload(['name' => 'Standard v2', 'is_default' => '1']))->assertRedirect('/policies');

        $this->policy->refresh();
        $this->assertSame('Standard v2', $this->policy->name);
        $this->assertSame('18:00', $this->policy->day_end);
        $this->assertSame(30, $this->policy->targetFor('urgent')->response_minutes);
        $this->assertSame(4, $this->policy->targets()->count());
        $this->assertTrue($this->policy->is_default);
    }

    public function test_making_another_policy_the_default_unsets_the_old_one(): void
    {
        $this->actingAs($this->admin)->post('/policies', $this->payload(['is_default' => '1']))->assertRedirect();

        $this->assertSame(1, SlaPolicy::where('is_default', true)->count());
        $this->assertSame('Premium support', SlaPolicy::default()->name);
    }

    public function test_the_working_day_must_end_after_it_starts(): void
    {
        $this->actingAs($this->admin)->post('/policies', $this->payload(['day_start' => '17:00', 'day_end' => '09:00']))
            ->assertSessionHasErrors('day_end');
        $this->actingAs($this->admin)->post('/policies', $this->payload(['day_start' => '09:00', 'day_end' => '09:00']))
            ->assertSessionHasErrors('day_end');
    }

    public function test_at_least_one_valid_working_day_is_required(): void
    {
        $this->actingAs($this->admin)->post('/policies', array_replace($this->payload(), ['business_days' => []]))->assertSessionHasErrors('business_days');
        $this->actingAs($this->admin)->post('/policies', array_replace($this->payload(), ['business_days' => [9]]))->assertSessionHasErrors('business_days.0');
        $this->assertSame(1, SlaPolicy::count());
    }

    public function test_times_timezone_and_warning_percent_are_validated(): void
    {
        $this->actingAs($this->admin)->post('/policies', $this->payload(['day_start' => '9am', 'timezone' => 'Mars/Olympus', 'warning_percent' => 100]))
            ->assertSessionHasErrors(['day_start', 'timezone', 'warning_percent']);
    }

    public function test_targets_must_be_positive_and_resolution_cannot_be_shorter_than_response(): void
    {
        $this->actingAs($this->admin)->post('/policies', $this->payload(['targets' => ['high' => ['response_minutes' => 0]]]))
            ->assertSessionHasErrors('targets.high.response_minutes');
        $this->actingAs($this->admin)->post('/policies', $this->payload(['targets' => ['normal' => ['response_minutes' => 300, 'resolution_minutes' => 120]]]))
            ->assertSessionHasErrors('targets.normal.resolution_minutes');
        $this->assertSame(1, SlaPolicy::count());
    }

    public function test_every_priority_needs_a_target(): void
    {
        $payload = $this->payload();
        unset($payload['targets']['low']);

        $this->actingAs($this->admin)->post('/policies', $payload)->assertSessionHasErrors(['targets.low.response_minutes', 'targets.low.resolution_minutes']);
    }

    public function test_editing_hours_applies_to_open_tickets_but_keeps_their_target_lengths(): void
    {
        $ticket = $this->openTicket('2026-12-07 09:00:00');
        $this->actingAs($this->admin)->put("/policies/{$this->policy->id}", $this->payload([
            'timezone' => 'UTC', 'day_start' => '09:00', 'day_end' => '17:00',
            'targets' => ['normal' => ['response_minutes' => 15, 'resolution_minutes' => 30]],
        ]))->assertRedirect();

        $ticket->refresh();
        $this->assertSame(120, $ticket->response_target_minutes);
        $this->assertSame(480, $ticket->resolution_target_minutes);
    }

    public function test_the_forms_render(): void
    {
        $this->actingAs($this->admin)->get('/policies/new')->assertOk()->assertSee('New SLA policy');
        $this->actingAs($this->admin)->get("/policies/{$this->policy->id}/edit")->assertOk()->assertSee('Edit Standard');
    }
}
