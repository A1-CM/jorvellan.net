<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PortalPlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            ['name' => 'Starter', 'slug' => 'explore', 'audience' => 'Small teams', 'summary' => 'For small teams building structured process documentation and workflow visibility.', 'price_cents' => 0, 'features' => ['Process registry management', 'Basic process documentation', 'Workflow stage mapping', 'Task and ownership tracking', 'Standard process search', 'Basic activity history', 'Essential dashboard access'], 'is_demo' => true, 'sort_order' => 1],
            ['name' => 'Professional', 'slug' => 'team', 'audience' => 'Growing organizations', 'summary' => 'For growing organizations seeking deeper workflow visibility and performance insights.', 'price_cents' => 4900, 'features' => ['Everything in Starter', 'Advanced workflow mapping', 'Process performance monitoring', 'Bottleneck identification', 'Improvement opportunity tracking', 'AI insight review registry', 'Enhanced operations dashboard'], 'is_demo' => false, 'sort_order' => 2],
            ['name' => 'Enterprise', 'slug' => 'operations', 'audience' => 'Large enterprises', 'summary' => 'For large enterprises managing complex processes across multiple departments.', 'price_cents' => 14900, 'features' => ['Everything in Professional', 'Advanced role-based access', 'Multi-department process management', 'Detailed activity and audit history', 'Comprehensive improvement tracking', 'Configurable process governance', 'Enterprise implementation support'], 'is_demo' => false, 'sort_order' => 3],
        ];

        foreach ($plans as $plan) {
            Plan::query()->updateOrCreate(['slug' => $plan['slug']], [...$plan, 'currency' => 'USD', 'billing_period' => 'month', 'is_active' => true]);
        }
    }
}
