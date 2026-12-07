<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->newPlanDetails() as $slug => $details) {
            $this->updatePlan($slug, $details);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->previousPlanDetails() as $slug => $details) {
            $this->updatePlan($slug, $details);
        }
    }

    /**
     * @param  array{name: string, audience: string, summary: string, features: list<string>, sort_order: int}  $details
     */
    private function updatePlan(string $slug, array $details): void
    {
        if (! DB::table('plans')->where('slug', $slug)->exists()) {
            throw new RuntimeException("Cannot update missing plan [{$slug}].");
        }

        DB::table('plans')->where('slug', $slug)->update([
            ...$details,
            'features' => json_encode($details['features'], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);
    }

    /**
     * @return array<string, array{name: string, audience: string, summary: string, features: list<string>, sort_order: int}>
     */
    private function newPlanDetails(): array
    {
        return [
            'explore' => [
                'name' => 'Starter',
                'audience' => 'Small teams',
                'summary' => 'For small teams building structured process documentation and workflow visibility.',
                'features' => ['Process registry management', 'Basic process documentation', 'Workflow stage mapping', 'Task and ownership tracking', 'Standard process search', 'Basic activity history', 'Essential dashboard access'],
                'sort_order' => 1,
            ],
            'team' => [
                'name' => 'Professional',
                'audience' => 'Growing organizations',
                'summary' => 'For growing organizations seeking deeper workflow visibility and performance insights.',
                'features' => ['Everything in Starter', 'Advanced workflow mapping', 'Process performance monitoring', 'Bottleneck identification', 'Improvement opportunity tracking', 'AI insight review registry', 'Enhanced operations dashboard'],
                'sort_order' => 2,
            ],
            'operations' => [
                'name' => 'Enterprise',
                'audience' => 'Large enterprises',
                'summary' => 'For large enterprises managing complex processes across multiple departments.',
                'features' => ['Everything in Professional', 'Advanced role-based access', 'Multi-department process management', 'Detailed activity and audit history', 'Comprehensive improvement tracking', 'Configurable process governance', 'Enterprise implementation support'],
                'sort_order' => 3,
            ],
        ];
    }

    /**
     * @return array<string, array{name: string, audience: string, summary: string, features: list<string>, sort_order: int}>
     */
    private function previousPlanDetails(): array
    {
        return [
            'explore' => [
                'name' => 'Explore',
                'audience' => 'For individual evaluation',
                'summary' => 'A guided, read-only look at the Jorvellan sample workspace.',
                'features' => ['Sample operations dashboard', 'Illustrative process records', 'No account required'],
                'sort_order' => 1,
            ],
            'team' => [
                'name' => 'Team',
                'audience' => 'For focused improvement teams',
                'summary' => 'A draft plan for a small team organizing process records and review.',
                'features' => ['Up to 10 team members', 'Process registry and workflow maps', 'Observation and action tracking', 'Monthly review workspace'],
                'sort_order' => 2,
            ],
            'operations' => [
                'name' => 'Operations',
                'audience' => 'For cross-functional operations',
                'summary' => 'A draft plan for teams coordinating multiple departments and improvement programs.',
                'features' => ['Up to 40 team members', 'Unlimited process records', 'Cross-department review views', 'Priority support'],
                'sort_order' => 3,
            ],
        ];
    }
};
