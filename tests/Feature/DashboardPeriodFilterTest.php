<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPeriodFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_cs_dashboard_accepts_custom_date_range_and_exports_excel(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);
        $range = ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-07'];

        $this->actingAs($cs)
            ->get(route('dashboard', $range))
            ->assertOk()
            ->assertViewHas('periodLabel', '01 Oct 2026 – 07 Oct 2026')
            ->assertSee('Rentang tanggal');

        $this->get(route('dashboard.export', $range))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition');
    }

    public function test_dashboard_rejects_invalid_custom_date_range(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);

        $this->actingAs($cs)
            ->get(route('dashboard', ['period' => 'custom', 'from' => '2026-10-10', 'to' => '2026-10-01']))
            ->assertSessionHasErrors('to');
    }

    public function test_vm_dashboard_accepts_90_day_analytics_and_export_period(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);

        $this->actingAs($vm)
            ->get(route('dashboard', ['period' => 90]))
            ->assertOk()
            ->assertViewHas('period', 90)
            ->assertViewHas('periodLabel', '90 hari terakhir')
            ->assertViewHas('trend', fn ($trend) => count($trend) === 90)
            ->assertSee('90 hari');

        $this->get(route('dashboard.export', ['period' => 90]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_non_vm_dashboard_keeps_existing_period_options(): void
    {
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);

        $this->actingAs($cs)
            ->get(route('dashboard', ['period' => 90]))
            ->assertSessionHasErrors('period');
    }

    public function test_vm_activity_history_is_available_only_to_vm_role(): void
    {
        $vm = User::factory()->create(['role' => 'vm', 'active' => true]);
        $cs = User::factory()->create(['role' => 'cs', 'active' => true]);

        $this->actingAs($vm)
            ->get(route('vm.activities.index'))
            ->assertOk()
            ->assertSee('Aktivitas Tiket')
            ->assertSee('Belum ada aktivitas tercatat');

        $this->actingAs($cs)
            ->get(route('vm.activities.index'))
            ->assertForbidden();
    }
}
