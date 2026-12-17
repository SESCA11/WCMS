<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_active_role_logs_in_and_lands_on_its_role_scoped_dashboard(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        $cases = [
            ['vm@wcms.test', 'vm', null, 'isVmDashboard', true],
            ['cs@wcms.test', 'cs', null, 'isCsDashboard', true],
            ['3pl@wcms.test', '3pl', $vendor->id, 'is3plDashboard', true],
        ];

        foreach ($cases as [$email, $role, $vendorId, $dashboardFlag, $expected]) {
            $user = User::factory()->create([
                'email' => $email,
                'password' => 'test123',
                'role' => $role,
                'vendor_id' => $vendorId,
                'active' => true,
            ]);

            $this->post(route('login.submit'), [
                'login' => $email,
                'password' => 'test123',
            ])->assertRedirect(route('dashboard'));

            $this->assertAuthenticatedAs($user);
            $this->get(route('dashboard'))->assertOk()->assertViewHas($dashboardFlag, $expected);
            $this->post(route('logout'))->assertRedirect('/login');
            $this->assertGuest();
        }
    }

    public function test_inactive_account_cannot_log_in_and_gets_generic_failure(): void
    {
        $user = User::factory()->create([
            'email' => 'off@wcms.test',
            'password' => 'test123',
            'role' => 'cs',
            'active' => false,
        ]);

        $this->from(route('login'))->post(route('login.submit'), [
            'login' => $user->email,
            'password' => 'test123',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_role_routes_and_dashboard_data_are_rejected_for_other_roles(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);

        $this->actingAs($cs)->get(route('vm.verification'))->assertForbidden();
        $this->actingAs($cs)->get(route('users.index'))->assertForbidden();
    }

    public function test_threepl_can_change_password_after_validating_current_password(): void
    {
        $vendor = Vendor::create(['name' => 'IDX Password', 'code' => 'IDXP', 'active' => true]);
        $threepl = User::factory()->create([
            'role' => '3pl', 'vendor_id' => $vendor->id, 'password' => 'test123',
        ]);

        $this->actingAs($threepl)->get(route('profile.edit'))->assertOk()->assertSee('Ubah kata sandi');
        $this->post(route('profile.password.update'), [
            'current_password' => 'wrong-pass',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors('current_password');

        $this->post(route('profile.password.update'), [
            'current_password' => 'test123',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect()->assertSessionHas('ok');

        $this->assertTrue(Hash::check('new-password-123', $threepl->fresh()->password));
    }
}

