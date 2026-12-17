<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\SlaConfiguration;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ComplaintSlaNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_near_and_overdue_sla_notify_only_responsible_cs_vm_and_vendor_users_once_per_status(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'SLA Vendor', 'code' => 'SLA-'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $threePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $otherVendor = Vendor::create(['name' => 'Other Vendor', 'code' => 'OTH-'.strtoupper(substr(uniqid(), -6)), 'active' => true]);
        $otherThreePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $otherVendor->id]);

        SlaConfiguration::updateOrCreate(['priority' => 'High'], ['hours' => 24, 'warning_hours' => 4, 'active' => true]);

        $complaint = Complaint::create([
            'ticket_no' => 'SLA-'.strtoupper(uniqid()),
            'category' => 'Damage',
            'description' => 'Paket perlu dipantau.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'vendor_id' => $vendor->id,
            'priority' => 'High',
            'status' => 'Dalam Penanganan',
            'sla_deadline' => now()->addHours(2),
            'sla_status' => 'On Track',
        ]);

        Artisan::call('wcms:check-sla');

        $this->assertSame('Warning', $complaint->fresh()->sla_status);
        $this->assertSame(1, $vm->notifications()->count());
        $this->assertSame(1, $cs->notifications()->count());
        $this->assertSame(1, $threePl->notifications()->count());
        $this->assertSame(0, $otherCs->notifications()->count());
        $this->assertSame(0, $otherThreePl->notifications()->count());

        Artisan::call('wcms:check-sla');
        $this->assertSame(1, $vm->notifications()->count());

        $complaint->update(['sla_deadline' => now()->subMinutes(25)]);
        Artisan::call('wcms:check-sla');

        $this->assertSame('Breach', $complaint->fresh()->sla_status);
        $this->assertSame(2, $vm->notifications()->count());
        $this->assertSame(2, $cs->notifications()->count());
        $this->assertSame(2, $threePl->notifications()->count());
        $this->assertTrue($vm->notifications()->where('data->title', 'SLA complaint terlewati')->exists());
    }
}
