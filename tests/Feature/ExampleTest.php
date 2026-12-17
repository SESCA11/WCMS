<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Complaint;
use App\Models\Category;
use App\Models\Vendor;
use App\Models\Assignment;
use App\Models\ActivityLog;
use App\Notifications\ComplaintNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('usernameLoginAvailable', false)
                ->has('loginUrl'));
    }

    public function test_user_can_log_in_with_email(): void
    {
        $user = User::factory()->create([
            'name' => 'VM Admin',
            'email' => 'vm@wcms.test',
            'role' => 'vm',
            'password' => 'password123',
        ]);

        $response = $this->withHeader('X-Inertia', 'true')->post('/login', [
            'login' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_each_role_is_sent_to_the_dashboard_by_default_after_login(): void
    {
        foreach (['cs', 'vm', '3pl'] as $role) {
            $vendorId = $role === '3pl'
                ? Vendor::create(['name' => 'Vendor '.$role, 'code' => 'ROLE-'.strtoupper($role)])->id
                : null;
            $user = User::factory()->create([
                'name' => strtoupper($role).' User',
                'email' => $role.'@wcms.test',
                'role' => $role,
                'vendor_id' => $vendorId,
                'password' => 'password123',
            ]);

            $response = $this->post('/login', [
                'login' => $user->email,
                'password' => 'password123',
            ]);

            $response->assertRedirect(route('dashboard'));
            $this->assertAuthenticatedAs($user);

            $this->get(route('dashboard'))
                ->assertOk()
                ->assertViewIs('dashboard')
                ->assertSee($role === 'cs' ? 'OVERVIEW CS' : ($role === 'vm' ? 'VENDOR MANAGEMENT' : 'PORTAL MITRA 3PL'))
                ->assertSee($role === '3pl' ? 'pl-dashboard' : 'wcms-dashboard-profile', false)
                ->assertSee('wcms-profile-card', false)
                ->assertSee($role === '3pl' ? 'Profil 3PL' : 'Profil Anda')
                ->assertSee(route('profile.edit'), false)
                ->assertSee('data-sidebar-toggle', false)
                ->assertSee('aria-controls="wcmsSidebar"', false)
                ->assertSee('data-sidebar-backdrop', false)
                ->assertSee('wcms-profile-dropdown-logout', false)
                ->assertSee('action="'.route('logout').'"', false)
                ->assertSee('css/sidebar-toggle.css', false);

            $this->post('/logout')->assertRedirect('/login');
        }
    }

    public function test_sidebar_profile_card_shows_the_signed_in_user_identity(): void
    {
        $user = User::factory()->create([
            'name' => 'Ayu Lestari',
            'role' => 'cs',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('wcms-profile-card', false)
            ->assertSee('AL')
            ->assertSee('Ayu Lestari')
            ->assertSee('CS');
    }

    public function test_user_can_update_their_profile_name_and_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create([
            'name' => 'Ayu Lestari',
            'role' => 'cs',
        ]);
        $photo = UploadedFile::fake()->createWithContent(
            'profile.png',
            file_get_contents(public_path('assets/wahana-logo.png'))
        );

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Ayu Wahana',
                'avatar' => $photo,
            ])
            ->assertRedirect()
            ->assertSessionHas('ok', 'Profil berhasil diperbarui.');

        $user->refresh();
        $this->assertSame('Ayu Wahana', $user->name);
        $this->assertNotNull($user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Profil Saya')
            ->assertSee('Ayu Wahana')
            ->assertSee(asset('storage/'.$user->avatar_path), false);
    }

    public function test_profile_update_rejects_unsupported_photo_types(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => 'cs']);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'avatar' => UploadedFile::fake()->create('profile.txt', 10, 'text/plain'),
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_cs_dashboard_uses_owned_complaints_for_period_analytics_and_follow_up(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);

        Complaint::create([
            'ticket_no' => 'CS-DASH-001',
            'category' => 'Lost',
            'description' => 'Menunggu verifikasi',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        Complaint::create([
            'ticket_no' => 'CS-DASH-002',
            'waybill_no' => '1234567890',
            'category' => 'Damage',
            'description' => 'Follow-up customer',
            'created_by' => $cs->id,
            'status' => 'Menunggu Follow-up Customer',
        ]);
        Complaint::create([
            'ticket_no' => 'CS-DASH-003',
            'category' => 'Lost',
            'description' => 'Ticket closed',
            'created_by' => $cs->id,
            'status' => 'Closed',
        ]);
        Complaint::create([
            'ticket_no' => 'CS-DASH-OTHER',
            'category' => 'Lost',
            'description' => 'Complaint milik CS lain',
            'created_by' => $otherCs->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $olderComplaint = Complaint::create([
            'ticket_no' => 'CS-DASH-OLD',
            'category' => 'Stuck',
            'description' => 'Ticket from previous week',
            'created_by' => $cs->id,
            'status' => 'Closed',
        ]);
        $olderComplaint->forceFill([
            'created_at' => now()->subDays(12),
            'updated_at' => now()->subDays(12),
        ])->save();

        $this->actingAs($cs)
            ->get(route('dashboard', ['period' => 7]))
            ->assertOk()
            ->assertViewIs('dashboard')
            ->assertViewHas('isCsDashboard', true)
            ->assertViewHas('stats', [
                'total' => 3,
                'verification' => 1,
                'followup' => 1,
                'closed' => 1,
            ])
            ->assertViewHas('followUpComplaints', fn ($complaints) => $complaints->count() === 1
                && $complaints->first()->ticket_no === 'CS-DASH-002')
            ->assertSee('1234567890')
            ->assertDontSee('CS-DASH-OTHER')
            ->assertSee(route('complaints.list', ['status' => 'Menunggu Verifikasi']), false)
            ->assertSee(route('complaints.followup.index'), false)
            ->assertSee(route('complaints.monitoring', ['status' => 'Closed']), false);

        $this->get(route('dashboard', ['period' => 30]))
            ->assertOk()
            ->assertViewHas('period', 30)
            ->assertViewHas('stats', [
                'total' => 4,
                'verification' => 1,
                'followup' => 1,
                'closed' => 2,
            ]);
    }

    public function test_vm_dashboard_uses_database_stats_attention_activities_and_routes(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor Dashboard', 'code' => 'V-DASH']);
        $verification = Complaint::create([
            'ticket_no' => 'VM-DASH-NEW',
            'waybill_no' => 'WBN-NEW-001',
            'category' => 'Lost',
            'description' => 'Komplain baru menunggu verifikasi',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
            'priority' => 'High',
            'sla_deadline' => now()->subHours(2),
        ]);
        $review = Complaint::create([
            'ticket_no' => 'VM-DASH-REVIEW',
            'waybill_no' => 'WBN-REVIEW-002',
            'category' => 'Damage',
            'description' => 'Penanganan menunggu review VM',
            'created_by' => $cs->id,
            'vendor_id' => $vendor->id,
            'status' => 'Diajukan untuk Review VM',
            'priority' => 'Medium',
        ]);
        $followup = Complaint::create([
            'ticket_no' => 'VM-DASH-FOLLOWUP',
            'category' => 'Stuck',
            'description' => 'Menunggu follow-up customer',
            'created_by' => $cs->id,
            'status' => 'Menunggu Follow-up Customer',
        ]);
        $closed = Complaint::create([
            'ticket_no' => 'VM-DASH-CLOSED',
            'category' => 'Damage',
            'description' => 'Complaint selesai',
            'created_by' => $cs->id,
            'status' => 'Closed',
        ]);
        ActivityLog::create([
            'complaint_id' => $review->id,
            'user_id' => $vm->id,
            'action' => 'status_transition',
            'details' => 'Hasil penanganan menunggu keputusan VM.',
        ]);

        $this->actingAs($vm)
            ->get(route('dashboard', ['period' => 7]))
            ->assertOk()
            ->assertViewHas('isVmDashboard', true)
            ->assertViewHas('stats', [
                'total' => 4,
                'verification' => 1,
                'inProgress' => 2,
                'closed' => 1,
            ])
            ->assertViewHas('attentionComplaints', fn ($complaints) => $complaints->count() === 3
                && $complaints->contains('ticket_no', $verification->ticket_no)
                && $complaints->contains('ticket_no', $review->ticket_no)
                && $complaints->contains('ticket_no', $followup->ticket_no)
                && ! $complaints->contains('ticket_no', $closed->ticket_no))
            ->assertViewHas('recentActivities', fn ($activities) => $activities->contains('complaint_id', $review->id)
                && $activities->first()->user->is($vm))
            ->assertViewHas('csatSummary', ['responses' => 0, 'average' => 0.0])
            ->assertSee('wcms-profile-card', false)
            ->assertDontSee('cs-chart-y-label', false)
            ->assertSee('Perlu Tindak Lanjut')
            ->assertSee('Aktivitas Terbaru')
            ->assertSee('Belum ada respons penilaian')
            ->assertSee('VM-DASH-NEW')
            ->assertSee('WBN-REVIEW-002')
            ->assertSee(route('complaints.show', $review), false)
            ->assertSee(route('complaints.monitoring', ['status' => 'all', 'period' => 7]))
            ->assertSee(route('complaints.monitoring', ['status' => 'Closed', 'period' => 7]))
            ->assertSee('Melewati SLA');

        $this->actingAs($vm)->get(route('complaints.monitoring', ['status' => 'all', 'period' => 7]))
            ->assertOk()->assertSee($closed->ticket_no)->assertSee($review->ticket_no);
        $this->get(route('complaints.monitoring', ['status' => 'Closed', 'period' => 7]))
            ->assertOk()->assertSee($closed->ticket_no)->assertDontSee($review->ticket_no);
        $this->get(route('complaints.list', ['period' => 7]))
            ->assertOk()->assertSee($verification->ticket_no)->assertDontSee($review->ticket_no);
        $this->get(route('complaints.show', $review))->assertOk()->assertSee($review->ticket_no);
    }

    public function test_report_page_lists_searchable_complaints_and_keeps_vendor_scope(): void
    {
        $vendor = Vendor::create(['name' => 'JNE Report', 'code' => 'JNE-REPORT']);
        $otherVendor = Vendor::create(['name' => 'TIKI Report', 'code' => 'TIKI-REPORT']);
        $user = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);

        Complaint::create([
            'ticket_no' => 'REPORT-JNE-ACTIVE',
            'waybill_no' => 'RESI-REPORT-1',
            'category' => 'Paket Hilang',
            'description' => 'Komplain milik vendor JNE',
            'created_by' => User::factory()->create(['role' => 'cs'])->id,
            'vendor_id' => $vendor->id,
            'status' => 'Dalam Penanganan',
        ]);
        $activeJne = Complaint::where('ticket_no', 'REPORT-JNE-ACTIVE')->firstOrFail();
        Assignment::create([
            'complaint_id' => $activeJne->id,
            'vendor_id' => $vendor->id,
            'assigned_by' => User::factory()->create(['role' => 'vm'])->id,
            'instruction' => 'Assignment tiket aktif.',
            'assigned_at' => now()->subDay(),
            'deadline' => now(),
        ]);
        Complaint::create([
            'ticket_no' => 'REPORT-JNE-CLOSED',
            'waybill_no' => 'RESI-REPORT-CLOSED',
            'category' => 'Paket Hilang',
            'description' => 'Kasus selesai milik vendor JNE',
            'created_by' => User::factory()->create(['role' => 'cs'])->id,
            'vendor_id' => $vendor->id,
            'status' => 'Closed',
            'closed_at' => now(),
        ]);
        $closedJne = Complaint::where('ticket_no', 'REPORT-JNE-CLOSED')->firstOrFail();
        Assignment::create([
            'complaint_id' => $closedJne->id,
            'vendor_id' => $vendor->id,
            'assigned_by' => User::factory()->create(['role' => 'vm'])->id,
            'instruction' => 'Riwayat assignment laporan.',
            'assigned_at' => now()->subDay(),
            'deadline' => now(),
        ]);
        Complaint::create([
            'ticket_no' => 'REPORT-TIKI-002',
            'category' => 'Paket Rusak',
            'description' => 'Komplain milik vendor TIKI',
            'created_by' => User::factory()->create(['role' => 'cs'])->id,
            'vendor_id' => $otherVendor->id,
            'status' => 'Closed',
        ]);

        $this->actingAs($user)
            ->get(route('3pl.complaints'))
            ->assertOk()
            ->assertSee('REPORT-JNE-ACTIVE')
            ->assertDontSee('REPORT-JNE-CLOSED');

        $this->get(route('3pl.monitoring'))
            ->assertOk()
            ->assertDontSee('REPORT-JNE-ACTIVE')
            ->assertDontSee('REPORT-JNE-CLOSED');
        $this->post(route('complaints.accept', $activeJne))
            ->assertRedirect(route('3pl.handling.show', $activeJne));
        $this->assertSame('Baru', $activeJne->fresh()->threepl_status);
        $this->get(route('3pl.complaints'))
            ->assertViewHas('complaints', fn ($complaints) => $complaints->contains('ticket_no', 'REPORT-JNE-ACTIVE'));
        $this->get(route('3pl.monitoring'))
            ->assertViewHas('complaints', fn ($complaints) => ! $complaints->contains('ticket_no', 'REPORT-JNE-ACTIVE'));
        $this->post(route('3pl.handling.save', $activeJne), ['intent'=>'progress','source'=>'manual','action'=>'Pengecekan POD','investigation'=>'POD diperiksa.','follow_up'=>'Menunggu kabar kurir.'])->assertRedirect();
        $this->assertSame('Sedang Ditangani', $activeJne->fresh()->threepl_status);
        $this->assertSame('Dalam Penanganan', $activeJne->fresh()->status);
        $this->get(route('3pl.complaints'))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->isEmpty());
        $this->get(route('3pl.monitoring'))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->isEmpty());

        $this->get(route('reports.index', ['search' => 'REPORT-JNE']))
            ->assertOk()
            ->assertViewIs('reports.3pl-index')
            ->assertSee('Riwayat Complaint')
            ->assertSee('REPORT-JNE-CLOSED')
            ->assertDontSee('REPORT-JNE-ACTIVE')
            ->assertDontSee('REPORT-TIKI-002')
            ->assertSee(route('reports.xlsx', ['search' => 'REPORT-JNE']), false)
            ->assertSee('Tanggal Ditutup')
            ->assertSee('wcms-profile-card', false);

        $export = $this->get(route('reports.xlsx', ['search' => 'REPORT-JNE']))->assertOk();
        $this->assertStringContainsString('riwayat-complaint-closed-', $export->headers->get('content-disposition'));
    }

    public function test_cs_history_shows_only_their_closed_tickets_and_active_list_hides_them(): void
    {
        $user = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);
        Complaint::create([
            'ticket_no' => 'CS-HISTORY-CLOSED-OWN',
            'category' => 'Damage',
            'description' => 'Tiket selesai milik CS.',
            'created_by' => $user->id,
            'status' => 'Closed',
            'closed_at' => now(),
        ]);
        Complaint::create([
            'ticket_no' => 'CS-HISTORY-CLOSED-OTHER',
            'category' => 'Damage',
            'description' => 'Tiket CS lain.',
            'created_by' => $otherCs->id,
            'status' => 'Closed',
            'closed_at' => now(),
        ]);
        Complaint::create([
            'ticket_no' => 'CS-HISTORY-ACTIVE',
            'category' => 'Damage',
            'description' => 'Tiket masih aktif.',
            'created_by' => $user->id,
            'status' => 'Dalam Penanganan',
        ]);

        $this->actingAs($user)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee('CS-HISTORY-ACTIVE')
            ->assertDontSee('CS-HISTORY-CLOSED-OWN')
            ->assertSee(route('reports.index'), false);

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertViewIs('reports.index')
            ->assertSee('CS-HISTORY-CLOSED-OWN')
            ->assertDontSee('CS-HISTORY-CLOSED-OTHER')
            ->assertDontSee('CS-HISTORY-ACTIVE')
            ->assertDontSee(route('reports.xlsx'), false);
        $this->get(route('complaints.monitoring', ['status' => 'Closed']))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->isEmpty());
    }

    public function test_operational_guide_and_response_templates_are_available_to_all_workflow_roles(): void
    {
        foreach (['cs', 'vm', '3pl'] as $role) {
            $attributes = ['role' => $role];
            if ($role === '3pl') {
                $attributes['vendor_id'] = Vendor::create(['name' => 'Guide '.$role, 'code' => 'GUIDE-'.strtoupper($role)])->id;
            }

            $this->actingAs(User::factory()->create($attributes))
                ->get(route('guide.index'))
                ->assertOk()
                ->assertSee('Panduan Operasional')
                ->assertSee('Template Respons')
                ->assertSee('Kapan Final Close dapat dilakukan?')
                ->assertSee('data-copy-template', false);
        }
    }

    public function test_cs_can_record_customer_satisfaction_only_for_their_closed_ticket(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'CSAT-'.strtoupper(uniqid()),
            'category' => 'Damage',
            'description' => 'Paket rusak.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'status' => 'Closed',
        ]);

        $this->actingAs($cs)->post(route('complaints.satisfaction', $complaint), [
            'rating' => 4,
            'comment' => 'Customer puas dengan kecepatan tindak lanjut.',
        ])->assertRedirect();

        $this->assertDatabaseHas('customer_satisfaction_surveys', [
            'complaint_id' => $complaint->id,
            'recorded_by' => $cs->id,
            'rating' => 4,
        ]);

        $anotherCs = User::factory()->create(['role' => 'cs']);
        $this->actingAs($anotherCs)->post(route('complaints.satisfaction', $complaint), ['rating' => 5])
            ->assertForbidden();
    }

    public function test_monitoring_keeps_closed_tickets_out_of_the_active_queue(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $closed = Complaint::create([
            'ticket_no' => 'CS-CLOSED-001',
            'category' => 'Lost',
            'description' => 'Ticket closed',
            'created_by' => $cs->id,
            'status' => 'Closed',
        ]);
        $editable = Complaint::create([
            'ticket_no' => 'CS-MONITORING-001',
            'category' => 'Lost',
            'description' => 'Ticket available for CS actions',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
            'priority' => 'High',
            'sla_deadline' => now()->addDay(),
        ]);
        $vendor = Vendor::create([
            'name' => 'JNE Express',
            'code' => 'JNE',
            'active' => true,
        ]);
        $editable->update(['vendor_id' => $vendor->id]);
        $followUp = Complaint::create([
            'ticket_no' => 'CS-FOLLOWUP-001',
            'category' => 'Lost',
            'description' => 'Customer follow-up',
            'created_by' => $cs->id,
            'status' => 'Menunggu Follow-up Customer',
            'sla_deadline' => now()->addDay(),
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.monitoring', ['status' => 'Closed']))
            ->assertOk()
            ->assertViewHas('complaints', fn ($complaints) => $complaints->isEmpty());

        $this->get(route('complaints.monitoring'))
            ->assertOk()
            ->assertDontSee($closed->ticket_no)
            ->assertSee('monitoring-actions-heading', false)
            ->assertSee('monitoring-actions-cell', false)
            ->assertSee('monitoring-actions', false)
            ->assertSee('bi-eye', false)
            ->assertSee('bi-pencil-square', false)
            ->assertDontSee('bi-trash3', false)
            ->assertDontSee('>Detail<', false)
            ->assertSee('monitoring-priority priority-high', false)
            ->assertSee('monitoring-sla-state', false)
            ->assertSee('monitoring-sla-deadline', false)
            ->assertSee('monitoring-vendor--jne', false)
            ->assertSee('bi-truck', false)
            ->assertSee('JNE Express')
            ->assertSee('JNE Express')
            ->assertSee(route('complaints.edit', $editable), false)
            ->assertDontSee('aria-label="Hapus permanen tiket CS-MONITORING-001"', false);

        $this->get(route('complaints.followup.index'))
            ->assertOk()
            ->assertSee('monitoring-ticket-link', false)
            ->assertSee($followUp->ticket_no)
            ->assertSee('monitoring-sla-cell', false)
            ->assertSee('monitoring-sla-deadline', false);
    }

    public function test_user_is_redirected_to_the_intended_page_after_login(): void
    {
        $user = User::factory()->create([
            'role' => 'cs',
            'password' => 'password123',
        ]);

        $this->withHeader('X-Inertia', 'true')->withSession([
            'url.intended' => route('complaints.list'),
        ])->post('/login', [
            'login' => $user->email,
            'password' => 'password123',
        ])->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('complaints.list'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_user_cannot_log_in_with_username_when_schema_only_has_email(): void
    {
        $user = User::factory()->create([
            'name' => 'CS User',
            'email' => 'cs@wcms.test',
            'role' => 'cs',
            'password' => 'password123',
        ]);

        $response = $this->post('/login', [
            'login' => 'cs-user',
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_complaint_create_form_keeps_role_specific_fields_and_existing_endpoints(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);

        $this->actingAs($cs)
            ->get(route('complaints.create'))
            ->assertOk()
            ->assertSee('action="'.route('complaints.store').'"', false)
            ->assertSee('action="'.route('complaints.import').'"', false)
            ->assertSee(route('complaints.template'), false)
            ->assertSee('name="waybill_no"', false)
            ->assertSee('Wajib diisi. Nomor resi ini akan digunakan VM', false)
            ->assertSee('name="agent_name"', false)
            ->assertSee('name="waybill_date"', false)
            ->assertSee('name="category"', false)
            ->assertSee('name="description"', false);

        $vm = User::factory()->create(['role' => 'vm']);

        $this->actingAs($vm)
            ->get(route('complaints.create'))
            ->assertOk()
            ->assertSee('name="waybill_no"', false)
            ->assertSee('name="third_party_waybill"', false)
            ->assertSee('name="complaint_location"', false)
            ->assertSee('name="agent_name"', false)
            ->assertSee('name="agent_id"', false)
            ->assertSee('name="agent_city"', false)
            ->assertSee('name="destination"', false)
            ->assertSee('name="waybill_date"', false)
            ->assertSee('name="office_code"', false)
            ->assertSee('name="last_status"', false)
            ->assertSee('name="category"', false)
            ->assertSee('name="description"', false);
    }

    public function test_cs_complaint_list_shows_creator_and_actions_for_accessible_tickets(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $editable = Complaint::create([
            'ticket_no' => 'CS-EDIT-001',
            'category' => 'Partial Lost',
            'description' => 'Editable ticket',
            'created_by' => $cs->id,
            'status' => 'Baru',
        ]);
        $locked = Complaint::create([
            'ticket_no' => 'CS-EDIT-002',
            'category' => 'Partial Lost',
            'description' => 'Locked ticket',
            'created_by' => $cs->id,
            'status' => 'Dalam Penanganan',
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee('bi-eye', false)
            ->assertSee('bi-pencil-square', false)
            ->assertSee('bi-trash3', false)
            ->assertSee('Diinput Oleh')
            ->assertSee($cs->name)
            ->assertSee(route('complaints.edit', $editable), false)
            ->assertSee(route('complaints.destroy', $editable), false)
            ->assertDontSee(route('complaints.edit', $locked), false);

        $this->get(route('complaints.edit', $locked))->assertForbidden();
        $this->assertFalse(wcmsCanDeleteComplaint($locked, $cs));
    }

    public function test_vm_ticket_list_shows_ticket_fields_and_available_actions(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $csComplaint = Complaint::create([
            'ticket_no' => 'VM-LIST-CS-001',
            'waybill_no' => 'WH-001',
            'agent_name' => 'Agen Jakarta',
            'agent_id' => 'AG-JKT-01',
            'agent_city' => 'Jakarta',
            'origin_city' => 'Bekasi',
            'waybill_date' => '2026-09-18',
            'destination' => 'Bandung',
            'office_code' => 'JKT-01',
            'third_party_waybill' => '3PL-001',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Paket belum diterima customer.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'status' => 'Baru',
        ]);
        $vmComplaint = Complaint::create([
            'ticket_no' => 'VM-LIST-VM-001',
            'category' => 'Damage',
            'description' => 'Input VM tidak ditampilkan pada daftar CS.',
            'source' => 'VM',
            'created_by' => $vm->id,
            'status' => 'Baru',
        ]);
        $readyComplaint = Complaint::create([
            'ticket_no' => 'VM-LIST-ASSIGN-001',
            'category' => 'Damage',
            'description' => 'Sudah diverifikasi dan siap di-assign.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'verified_by' => $vm->id,
            'status' => 'Siap Assignment',
        ]);

        $this->actingAs($vm)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee('No. Tiket')
            ->assertSee('Nomor Resi Wahana')
            ->assertSee('Jenis Complaint')
            ->assertSee('Input Oleh (CS/VM)')
            ->assertSee('Nama 3PL')
            ->assertSee('Tanggal Dibuat')
            ->assertSee('Aksi')
            ->assertSee('vm-ticket-source-badge--cs', false)
            ->assertSee('vm-ticket-source-badge--vm', false)
            ->assertDontSee('No. Resi 3PL')
            ->assertDontSee('Prioritas / Status')
            ->assertDontSee('Nama Agen')
            ->assertDontSee('Deskripsi / Keluhan')
            ->assertSee('WH-001')
            ->assertSee('Belum diisi')
            ->assertSee('Partial Lost')
            ->assertSee('Verifikasi')
            ->assertSee('Assign')
            ->assertDontSee('3PL-001')
            ->assertDontSee($cs->name)
            ->assertSee('Detail')
            ->assertSee('bi-pencil-square', false)
            ->assertSee('bi-trash3', false)
            ->assertDontSee(route('complaints.create', ['ticket_no' => $csComplaint->ticket_no]), false)
            ->assertSee(route('complaints.show', $csComplaint), false)
            ->assertSee(route('complaints.edit', $csComplaint), false)
            ->assertSee($vmComplaint->ticket_no)
            ->assertSee($readyComplaint->ticket_no)
            ->assertDontSee(route('complaints.create', ['ticket_no' => $vmComplaint->ticket_no]), false)
            ->assertSee(route('complaints.edit', $vmComplaint), false);
    }

    public function test_vm_ticket_list_filters_by_ticket_resi_vendor_input_role_and_page_size(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $vendor = Vendor::create(['name' => 'Vendor Filter', 'code' => 'VF-01', 'active' => true]);
        $match = Complaint::create([
            'ticket_no' => 'VM-FILTER-001', 'waybill_no' => 'FILTER-WH-001', 'category' => 'Damage',
            'description' => 'Tiket yang sesuai filter.', 'source' => 'CS', 'created_by' => $cs->id,
            'recommended_vendor_id' => $vendor->id, 'status' => 'Menunggu Verifikasi',
        ]);
        $other = Complaint::create([
            'ticket_no' => 'VM-FILTER-002', 'waybill_no' => 'OTHER-WH-002', 'category' => 'Damage',
            'description' => 'Tiket pembanding.', 'source' => 'VM', 'created_by' => $vm->id,
            'vendor_id' => $vendor->id, 'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($vm)->get(route('complaints.list', [
            'search' => 'FILTER-WH-001', 'status' => 'Menunggu Verifikasi',
            'vendor_id' => $vendor->id, 'input_by' => 'cs', 'per_page' => 25,
        ]))->assertOk()->assertSee($match->ticket_no)->assertDontSee($other->ticket_no)
            ->assertSee('Vendor Filter')
            ->assertSee('value="FILTER-WH-001"', false)
            ->assertSee('value="cs" selected', false)
            ->assertSee('value="25" selected', false)
            ->assertViewHas('complaints', fn ($tickets) => $tickets->total() === 1 && $tickets->perPage() === 25);
    }

    public function test_vm_verification_and_monitoring_pages_hide_create_edit_and_delete_actions(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $verificationTicket = Complaint::create([
            'ticket_no' => 'VM-WORKFLOW-VERIFY',
            'category' => 'Partial Lost',
            'description' => 'Menunggu verifikasi.',
            'waybill_no' => 'VERIFY-WB-001',
            'agent_name' => 'Agen Verify',
            'agent_id' => 'AG-VERIFY',
            'agent_city' => 'Bekasi',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'source' => 'CS',
            'created_by' => $vm->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $monitoringTicket = Complaint::create([
            'ticket_no' => 'VM-WORKFLOW-MONITOR',
            'category' => 'Partial Lost',
            'description' => 'Dalam penanganan.',
            'source' => 'CS',
            'created_by' => $vm->id,
            'status' => 'Dalam Penanganan',
        ]);
        $monitoringVendor = Vendor::create(['name' => 'Monitoring Vendor', 'code' => 'MON-01']);
        $monitoringTicket->update(['vendor_id' => $monitoringVendor->id]);
        Assignment::create([
            'complaint_id' => $monitoringTicket->id,
            'vendor_id' => $monitoringVendor->id,
            'assigned_by' => $vm->id,
            'instruction' => 'Tangani complaint.',
            'assigned_at' => now(),
            'deadline' => now()->addDay(),
        ]);

        $this->actingAs($vm)
            ->get(route('vm.verification'))
            ->assertOk()
            ->assertSee($verificationTicket->ticket_no)
            ->assertSee(route('complaints.show', $verificationTicket), false)
            ->assertDontSee('aria-label="Edit data tiket '.$verificationTicket->ticket_no.'"', false)
            ->assertDontSee('aria-label="Hapus permanen tiket '.$verificationTicket->ticket_no.'"', false)
            ->assertDontSee('class="btn btn-wahana"', false);

        $this->get(route('vm.monitoring'))
            ->assertOk()
            ->assertSee($monitoringTicket->ticket_no)
            ->assertSee(route('vm.complaints.review', $monitoringTicket), false)
            ->assertDontSee('aria-label="Edit data tiket '.$monitoringTicket->ticket_no.'"', false)
            ->assertDontSee('aria-label="Hapus permanen tiket '.$monitoringTicket->ticket_no.'"', false)
            ->assertDontSee('class="btn btn-wahana"', false);
    }

    public function test_vm_rejection_returns_ticket_to_cs_with_reason_notification(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-REJECT-001',
            'waybill_no' => 'REJECT-WB-001',
            'category' => 'Partial Lost',
            'description' => 'Nomor resi perlu diperiksa.',
            'source' => 'CS',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($vm)
            ->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Verifikasi Complaint')
            ->assertSee('vmRejectModal', false)
            ->assertSee('Reject & Kembalikan ke CS')
            ->assertSee('vmVerificationForm', false);

        $this->post(route('complaints.verify', $complaint), [
            'decision' => 'reject',
            'category' => 'Partial Lost',
            'waybill_no' => 'REJECT-WB-001',
            'rejection_reason' => 'Mohon perbaiki nomor resi dan lengkapi alamat.',
        ])->assertRedirect();

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'Perlu Revisi Data',
            'verification_note' => 'Mohon perbaiki nomor resi dan lengkapi alamat.',
        ]);
        $this->assertDatabaseHas('complaint_revisions', [
            'complaint_id' => $complaint->id,
            'user_id' => $vm->id,
            'type' => 'data',
            'reason' => 'Mohon perbaiki nomor resi dan lengkapi alamat.',
            'status' => 'Open',
        ]);
        $this->assertSame(1, $cs->notifications()->count());
        $this->assertSame(0, $otherCs->notifications()->count());
        $notification = $cs->notifications()->firstOrFail();
        $this->assertSame('Complaint perlu diperbaiki', $notification->data['title']);
        $this->assertSame(
            'VM-REJECT-001: Mohon perbaiki nomor resi dan lengkapi alamat.',
            $notification->data['message']
        );
        $this->assertSame(route('complaints.show', $complaint), $notification->data['url']);

        $this->actingAs($cs)
            ->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('Perlu Revisi')
            ->assertSee('Edit Tiket');
    }

    public function test_vm_accept_verification_assigns_to_selected_active_vendor(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'IDX Express', 'code' => 'IDX', 'active' => true]);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-ACCEPT-001',
            'waybill_no' => 'ACCEPT-WB-001',
            'third_party_waybill' => 'IDX-WB-001',
            'agent_name' => 'Agen Accept',
            'agent_id' => 'AG-ACCEPT',
            'agent_city' => 'Bekasi',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Complaint siap untuk assignment.',
            'source' => 'CS',
            'created_by' => User::factory()->create(['role' => 'cs'])->id,
            'recommended_vendor_id' => $vendor->id,
            'recommended_vendor_selected_at' => now(),
            'status' => 'New',
        ]);

        $list = $this->actingAs($vm)->get(route('complaints.list'));
        $list->assertOk()
            ->assertSee(route('complaints.show', $complaint), false)
            ->assertSee('>Verifikasi</a>', false);

        $detail = $this->get(route('complaints.show', $complaint));
        $detail->assertOk()
            ->assertSee('VERIFIKASI &amp; ASSIGNMENT', false)
            ->assertSee('3PL rekomendasi CS')
            ->assertSee('IDX Express')
            ->assertSee('wcms-vendor-card is-selected', false)
            ->assertDontSee('firstWhere(', false)
            ->assertDontSee('@if($complaint->recommended_vendor_id', false)
            ->assertDontSee('@forelse($complaint->evidences', false);

        $this->post(route('complaints.verify', $complaint), [
                'decision' => 'accept',
                'category' => 'Partial Lost',
                'waybill_no' => 'ACCEPT-WB-001',
                'vendor_id' => $vendor->id,
                'priority' => 'Medium',
                'note' => 'Data sudah diperiksa.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'status' => 'Dalam Penanganan',
            'vendor_id' => $vendor->id,
            'priority' => 'Medium',
            'third_party_waybill' => 'IDX-WB-001',
        ]);
        $this->assertDatabaseHas('complaint_assignments', [
            'complaint_id' => $complaint->id,
            'vendor_id' => $vendor->id,
        ]);
    }

    public function test_cs_can_update_owned_complaint_data_before_verification(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-EDIT-003',
            'agent_name' => 'Nama lama',
            'agent_id' => 'AG-OLD',
            'agent_city' => 'Bekasi',
            'origin_city' => 'Jakarta',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-01',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Deskripsi awal',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.edit', $complaint))
            ->assertOk()
            ->assertViewIs('complaints.edit')
            ->assertSee('Nama lama')
            ->assertSee(route('complaints.update', $complaint), false);

        $this->put(route('complaints.update', $complaint), [
            'waybill_no' => 'CS-EDIT-WB-UPDATED',
            'agent_name' => 'Agen Galaxy Bekasi',
            'agent_id' => 'AG-BKS-0192',
            'agent_city' => 'Bekasi',
            'origin_city' => 'Jakarta Timur',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Deskripsi diperbarui',
        ])->assertRedirect(route('complaints.list'));

        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'agent_name' => 'Agen Galaxy Bekasi',
            'description' => 'Deskripsi diperbarui',
            'status' => 'Menunggu Verifikasi',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'complaint_id' => $complaint->id,
            'user_id' => $cs->id,
            'action' => 'complaint_data_updated',
        ]);
    }

    public function test_cs_can_edit_any_owned_ticket_but_not_another_users_ticket(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);
        $otherComplaint = Complaint::create([
            'ticket_no' => 'CS-EDIT-004',
            'category' => 'Partial Lost',
            'description' => 'Other owner ticket',
            'created_by' => $otherCs->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $lockedComplaint = Complaint::create([
            'ticket_no' => 'CS-EDIT-005',
            'category' => 'Partial Lost',
            'description' => 'Ticket already assigned',
            'created_by' => $cs->id,
            'status' => 'Dalam Penanganan',
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.edit', $otherComplaint))
            ->assertForbidden();

        $this->get(route('complaints.edit', $lockedComplaint))
            ->assertForbidden();
    }

    public function test_editing_returned_complaint_resubmits_it_for_verification(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-EDIT-006',
            'category' => 'Partial Lost',
            'description' => 'Needs revision',
            'created_by' => $cs->id,
            'status' => 'Perlu Revisi Data',
        ]);
        $revision = $complaint->revisions()->create([
            'user_id' => $cs->id,
            'type' => 'data',
            'reason' => 'Data kurang lengkap',
            'fields' => 'description',
            'status' => 'Open',
        ]);

        $this->actingAs($cs)
            ->put(route('complaints.update', $complaint), [
                'waybill_no' => 'CS-EDIT-006-WB',
                'agent_name' => 'Agen Galaxy Bekasi',
                'agent_id' => 'AG-BKS-0192',
                'agent_city' => 'Bekasi',
                'origin_city' => 'Jakarta Timur',
                'destination' => 'Bandung',
                'waybill_date' => '2026-10-14',
                'office_code' => 'BKS-01',
                'last_status' => 'Dalam pengiriman',
                'category' => 'Partial Lost',
                'description' => 'Data sudah diperbaiki',
            ])
            ->assertRedirect(route('complaints.list'));

        $this->assertSame('Menunggu Verifikasi', $complaint->fresh()->status);
        $this->assertSame('Closed', $revision->fresh()->status);
        $this->assertDatabaseHas('status_histories', [
            'complaint_id' => $complaint->id,
            'from_status' => 'Perlu Revisi Data',
            'to_status' => 'Menunggu Verifikasi',
        ]);
    }

    public function test_cs_can_permanently_delete_owned_unprocessed_ticket_and_related_database_records(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-DELETE-001',
            'category' => 'Partial Lost',
            'description' => 'Ticket to delete',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $complaint->histories()->create([
            'user_id' => $cs->id,
            'to_status' => 'Menunggu Verifikasi',
            'note' => 'Tiket dibuat',
        ]);
        $cs->notify(new ComplaintNotification('Tiket baru', $complaint->ticket_no, $complaint->id));

        $this->actingAs($cs)
            ->delete(route('complaints.destroy', $complaint))
            ->assertRedirect(route('complaints.list'))
            ->assertSessionHas('ok');

        $this->assertDatabaseMissing('complaints', ['id' => $complaint->id]);
        $this->assertDatabaseMissing('status_histories', ['complaint_id' => $complaint->id]);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $cs->id]);
    }

    public function test_cs_cannot_delete_another_users_ticket_or_a_processed_ticket(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $otherCs = User::factory()->create(['role' => 'cs']);
        $otherComplaint = Complaint::create([
            'ticket_no' => 'CS-DELETE-002',
            'category' => 'Partial Lost',
            'description' => 'Other owner ticket',
            'created_by' => $otherCs->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $processedComplaint = Complaint::create([
            'ticket_no' => 'CS-DELETE-003',
            'category' => 'Partial Lost',
            'description' => 'Assigned ticket',
            'created_by' => $cs->id,
            'status' => 'Dalam Penanganan',
        ]);

        $this->actingAs($cs)
            ->delete(route('complaints.destroy', $otherComplaint))
            ->assertForbidden();

        $this->delete(route('complaints.destroy', $processedComplaint))
            ->assertForbidden();

        $this->assertDatabaseHas('complaints', ['id' => $otherComplaint->id]);
        $this->assertDatabaseHas('complaints', ['id' => $processedComplaint->id]);
    }

    public function test_vm_can_complete_cs_ticket_data_and_3pl_cannot_delete_processed_tickets(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $vendor = Vendor::create(['name' => 'Vendor Action', 'code' => 'V-ACTION']);
        $otherVendor = Vendor::create(['name' => 'Other Vendor Action', 'code' => 'V-OTHER']);
        $threePl = User::factory()->create(['role' => '3pl', 'vendor_id' => $vendor->id]);
        $cs = User::factory()->create(['role' => 'cs']);
        $ownedByCs = Complaint::create([
            'ticket_no' => 'VM-ACTION-001',
            'waybill_no' => 'VM-ACTION-WB',
            'third_party_waybill' => '3PL-OLD',
            'complaint_location' => 'Lokasi lama',
            'agent_name' => 'Agen CS',
            'agent_id' => 'AG-001',
            'source' => 'CS',
            'category' => 'Partial Lost',
            'description' => 'Data awal',
            'created_by' => $cs->id,
            'status' => 'Baru',
        ]);
        $vendorTicket = Complaint::create([
            'ticket_no' => '3PL-ACTION-001',
            'waybill_no' => '3PL-ACTION-WB',
            'category' => 'Stuck',
            'description' => 'Keluhan vendor',
            'created_by' => $vm->id,
            'vendor_id' => $vendor->id,
            'status' => 'Dalam Penanganan',
        ]);
        Assignment::create(['complaint_id'=>$vendorTicket->id,'vendor_id'=>$vendor->id,'assigned_by'=>$vm->id,'instruction'=>'Tindak lanjuti.','assigned_at'=>now(),'deadline'=>now()->addDay()]);
        $otherVendorTicket = Complaint::create([
            'ticket_no' => '3PL-ACTION-OTHER',
            'waybill_no' => '3PL-ACTION-OTHER-WB',
            'category' => 'Damage',
            'description' => 'Tiket vendor lain',
            'created_by' => $vm->id,
            'vendor_id' => $otherVendor->id,
            'status' => 'Dalam Penanganan',
        ]);
        Assignment::create(['complaint_id'=>$otherVendorTicket->id,'vendor_id'=>$otherVendor->id,'assigned_by'=>$vm->id,'instruction'=>'Tindak lanjuti.','assigned_at'=>now(),'deadline'=>now()->addDay()]);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        Category::create([
            'name' => 'Damage',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        Category::create([
            'name' => 'Stuck',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);

        $this->actingAs($vm)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee(route('complaints.edit', $ownedByCs), false);

        $this->get(route('complaints.edit', $ownedByCs))
            ->assertOk()
            ->assertSee('Edit Data Complaint')
            ->assertSee('name="waybill_no"', false);
        $this->put(route('complaints.update', $ownedByCs), [
            'waybill_no' => 'VM-ACTION-WB-UPDATED',
            'third_party_waybill' => '3PL-UPDATED',
            'complaint_location' => 'Bekasi',
            'agent_name' => 'Agen CS',
            'agent_id' => 'AG-001',
            'agent_city' => 'Jakarta',
            'destination' => 'Bekasi',
            'waybill_date' => '2026-10-14',
            'office_code' => 'JKT-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Damage',
            'description' => 'Diperbarui VM',
        ])->assertRedirect(route('complaints.list'));
        $this->assertDatabaseHas('complaints', [
            'id' => $ownedByCs->id,
            'waybill_no' => 'VM-ACTION-WB-UPDATED',
            'agent_name' => 'Agen CS',
            'agent_id' => 'AG-001',
            'status' => 'Baru',
        ]);
        $ownedByCs->update(['status' => 'Dalam Penanganan']);
        $this->delete(route('complaints.destroy', $ownedByCs))->assertForbidden();
        $this->assertDatabaseHas('complaints', ['id' => $ownedByCs->id]);

        $safeTicket = Complaint::create([
            'ticket_no' => 'VM-ACTION-SAFE',
            'source' => 'CS',
            'category' => 'Partial Lost',
            'description' => 'Belum diproses',
            'created_by' => $cs->id,
            'status' => 'Baru',
        ]);
        $this->delete(route('complaints.destroy', $safeTicket))->assertRedirect(route('complaints.list'));
        $this->assertDatabaseMissing('complaints', ['id' => $safeTicket->id]);
        $this->assertDatabaseHas('complaints', ['id' => $ownedByCs->id]);

        $this->actingAs($threePl)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee($vendorTicket->ticket_no)
            ->assertDontSee($otherVendorTicket->ticket_no)
            ->assertDontSee(route('complaints.edit', $vendorTicket), false)
            ->assertDontSee('aria-label="Hapus permanen tiket 3PL-ACTION-001"', false);
        $this->get(route('complaints.edit', $vendorTicket))->assertForbidden();
        $this->get(route('complaints.edit', $otherVendorTicket))->assertForbidden();
        $this->delete(route('complaints.destroy', $otherVendorTicket))->assertForbidden();
        $this->delete(route('complaints.destroy', $vendorTicket))->assertForbidden();
        $this->assertDatabaseHas('complaints', ['id' => $vendorTicket->id]);
        $this->assertDatabaseHas('complaints', ['id' => $otherVendorTicket->id]);
    }

    public function test_vm_can_edit_any_complaint_status_without_changing_workflow_status(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-EDIT-CLOSED-001',
            'source' => 'VM',
            'agent_name' => 'Data Agen',
            'office_code' => 'JKT-01',
            'category' => 'Partial Lost',
            'description' => 'Data sebelum revisi',
            'created_by' => $vm->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        Category::create([
            'name' => 'Damage',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);

        $this->actingAs($vm)
            ->get(route('complaints.edit', $complaint))
            ->assertOk()
            ->assertSee('name="waybill_no"', false);
        $this->put(route('complaints.update', $complaint), [
            'waybill_no' => 'VM-CLOSED-WB-CORRECTED',
            'third_party_waybill' => '3PL-CLOSED-CORRECTED',
            'complaint_location' => 'Bekasi',
            'agent_name' => 'Data Agen',
            'agent_id' => 'AG-CLOSED-001',
            'agent_city' => 'Jakarta',
            'destination' => 'Bekasi',
            'waybill_date' => '2026-10-14',
            'office_code' => 'JKT-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Damage',
            'description' => 'Deskripsi sudah dikoreksi.',
        ])->assertRedirect(route('complaints.list'));
        $this->assertDatabaseHas('complaints', [
            'id' => $complaint->id,
            'waybill_no' => 'VM-CLOSED-WB-CORRECTED',
            'third_party_waybill' => '3PL-CLOSED-CORRECTED',
            'complaint_location' => 'Bekasi',
            'agent_name' => 'Data Agen',
            'office_code' => 'JKT-01',
            'status' => 'Menunggu Verifikasi',
        ]);
    }

    public function test_complaint_edit_can_upload_and_display_supporting_evidence(): void
    {
        Storage::fake('public');
        $cs = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'VM-EDIT-EVIDENCE-001',
            'source' => 'CS',
            'waybill_no' => 'VM-EVIDENCE-WB',
            'agent_name' => 'Agen Bukti',
            'agent_id' => 'AG-BUKTI',
            'agent_city' => 'Bekasi',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Keluhan dengan bukti tambahan.',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.edit', $complaint))
            ->assertOk()
            ->assertSee('Bukti Pendukung')
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="evidence_file"', false);

        $this->put(route('complaints.update', $complaint), [
            'waybill_no' => 'VM-EVIDENCE-WB',
            'agent_name' => 'Agen Bukti',
            'agent_id' => 'AG-BUKTI',
            'agent_city' => 'Bekasi',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Keluhan dengan bukti tambahan.',
            'evidence_title' => 'Foto paket',
            'evidence_description' => 'Kemasan paket saat diterima.',
            'evidence_file' => UploadedFile::fake()->createWithContent('paket.pdf', "%PDF-1.4\n%WCMS evidence\n"),
        ])->assertRedirect(route('complaints.list'));

        $evidence = \App\Models\Evidence::where('complaint_id', $complaint->id)->firstOrFail();
        $this->assertSame('Foto paket', $evidence->title);
        $this->assertSame('Kemasan paket saat diterima.', $evidence->description);
        Storage::disk('public')->assertExists($evidence->path);

        $this->get(route('complaints.edit', $complaint))
            ->assertOk()
            ->assertSee('Foto paket')
            ->assertSee('Kemasan paket saat diterima.')
            ->assertSee(route('evidence.download', $evidence), false);

        $this->from(route('complaints.edit', $complaint))
            ->put(route('complaints.update', $complaint), [
                'waybill_no' => 'VM-EVIDENCE-WB',
                'agent_name' => 'Agen Bukti',
                'agent_id' => 'AG-BUKTI',
                'agent_city' => 'Bekasi',
                'destination' => 'Bandung',
                'waybill_date' => '2026-10-14',
                'office_code' => 'BKS-01',
                'last_status' => 'Dalam pengiriman',
                'category' => 'Partial Lost',
                'description' => 'Keluhan dengan bukti tambahan.',
                'evidence_title' => 'File tidak diizinkan',
                'evidence_file' => UploadedFile::fake()->create('bukti.txt', 1, 'text/plain'),
            ])
            ->assertRedirect(route('complaints.edit', $complaint))
            ->assertSessionHasErrors('evidence_file');

        $this->assertDatabaseCount('evidences', 1);
    }

    public function test_complaint_detail_shows_structured_ticket_information_and_cs_actions(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-DETAIL-001',
            'agent_name' => 'Agen Galaxy Bekasi',
            'agent_id' => 'AG-BKS-0192',
            'agent_city' => 'Bekasi',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Paket belum diterima.',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.show', $complaint))
            ->assertOk()
            ->assertSee('COMPLAINT OPERATIONS · DETAIL TIKET')
            ->assertSee('Agen Galaxy Bekasi')
            ->assertSee('Bekasi')
            ->assertSee('Bandung')
            ->assertSee('Edit Tiket')
            ->assertSee(route('complaints.destroy', $complaint), false);
    }

    public function test_cs_csv_template_headers_match_the_manual_complaint_fields(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $expected = '"No. Resi Wahana *","No. Resi 3PL *","Nama Agen *","ID Agen *","Kota Asal Agen *","Tujuan Pengiriman *","Tanggal Resi Dibuat *","Kode Kantor Tujuan *","Status Terakhir *","Jenis Komplain *","Keluhan *"';

        $this->actingAs($cs)
            ->get(route('complaints.template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertSee($expected, false)
            ->assertDontSee('"Nama 3PL *"', false);
    }

    public function test_cs_can_import_complaints_using_the_labels_from_the_csv_template(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Category::create([
            'name' => 'Partial Lost',
            'default_sla_hours' => 24,
            'evidence_required' => true,
            'active' => true,
        ]);
        $csv = implode("\r\n", [
            '"No. Resi Wahana *","Nama Agen *","ID Agen *","Kota Asal Agen *","Tujuan Pengiriman *","Tanggal Resi Dibuat *","Kode Kantor Tujuan *","Status Terakhir *","Jenis Komplain *","Keluhan *"',
            '"WH-CS-CSV-001","Agen Galaxy Bekasi","AG-BKS-0192","Bekasi","Bandung","14/10/2026","BKS-01","Dalam pengiriman","Partial Lost","Paket belum diterima"',
        ]);

        $preview = $this->actingAs($cs)
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('complaints.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('rows', fn (array $rows) => count($rows) === 1 && $rows[0]['valid'] === true);
        $this->post(route('complaints.import.confirm'), ['token' => $preview->viewData('token')])
            ->assertRedirect(route('complaints.monitoring'))
            ->assertSessionHas('ok', 'Import selesai: 1 berhasil, 0 gagal.');

        $this->assertDatabaseHas('complaints', [
            'agent_name' => 'Agen Galaxy Bekasi',
            'agent_id' => 'AG-BKS-0192',
            'waybill_no' => 'WH-CS-CSV-001',
            'agent_city' => 'Bekasi',
            'destination' => 'Bandung',
            'waybill_date' => '2026-10-14 00:00:00',
            'office_code' => 'BKS-01',
            'last_status' => 'Dalam pengiriman',
            'category' => 'Partial Lost',
            'description' => 'Paket belum diterima',
            'created_by' => $cs->id,
            'status' => 'New',
        ]);
    }

    public function test_vm_csv_template_has_the_exact_five_expected_headers(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);

        $this->actingAs($vm)
            ->get(route('complaints.template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8')
            ->assertSee('"No. Resi Wahana","No. Resi 3PL *","Alamat / Lokasi Keluhan","Jenis Komplain","Deskripsi / Keluhan"', false);
    }

    public function test_vm_can_preview_csv_using_headers_and_import_only_valid_rows(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        foreach (['Damage', 'Partial Lost', 'Stuck', 'Fake POD'] as $name) {
            Category::create(['name' => $name, 'active' => true]);
        }
        $duplicate = Complaint::create([
            'ticket_no' => 'VM-CSV-DUP-001',
            'waybill_no' => 'RESA-EXISTS',
            'category' => 'Partial Lost',
            'description' => 'Existing ticket',
            'created_by' => $vm->id,
            'status' => 'Menunggu Verifikasi',
        ]);
        $csv = implode("\r\n", [
            '"Jenis Komplain","Deskripsi / Keluhan","No. Resi 3PL","No. Resi Wahana","Alamat / Lokasi Keluhan"',
            '"Damage","Deskripsi dengan koma, tanda ""kutip"" dan',
            'baris baru","RESA-3PL-1","RESA-VALID-1","Jalan Mawar, Blok ""A"""',
            '"Partial Lost","Duplikat","", "RESA-EXISTS",""',
            '"Invalid Category","Kategori bukan daftar","", "RESA-INVALID-CATEGORY",""',
            '"Stuck","","","RESA-EMPTY-DESCRIPTION",""',
            '"Fake POD","Valid kedua","RESA-3PL-2", "RESA-VALID-2","Bekasi"',
        ]);

        $preview = $this->actingAs($vm)
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('vm-complaints.csv', $csv),
            ])
            ->assertOk()
            ->assertViewIs('complaints.import-preview')
            ->assertSee('Total Baris Data')
            ->assertSee('Data Valid')
            ->assertSee('Data Tidak Valid')
            ->assertSee('Data Duplikat')
            ->assertSee('Jenis Komplain tidak valid')
            ->assertSee('Deskripsi / Keluhan wajib diisi.')
            ->assertSee('Import Data Valid');

        $token = $preview->viewData('token');
        $this->assertSame(5, count($preview->viewData('rows')));
        $this->assertSame(2, collect($preview->viewData('rows'))->where('valid', true)->count());

        $this->post(route('complaints.import.confirm'), ['token' => $token])
            ->assertRedirect(route('complaints.list'))
            ->assertSessionHas('ok', 'Import selesai: 2 berhasil, 3 gagal.')
            ->assertSessionHas('import_error_report_token');

        $this->assertDatabaseHas('complaints', [
            'waybill_no' => 'RESA-VALID-1',
            'third_party_waybill' => 'RESA-3PL-1',
            'complaint_location' => 'Jalan Mawar, Blok "A"',
            'category' => 'Damage',
            'description' => "Deskripsi dengan koma, tanda \"kutip\" dan\r\nbaris baru",
            'source' => 'VM',
            'status' => 'New',
            'created_by' => $vm->id,
        ]);
        $this->assertDatabaseHas('complaints', ['waybill_no' => 'RESA-VALID-2', 'category' => 'Fake POD']);
        $this->assertDatabaseHas('status_histories', [
            'complaint_id' => Complaint::where('waybill_no', 'RESA-VALID-1')->value('id'),
            'to_status' => 'New',
        ]);
        $this->assertDatabaseMissing('complaints', ['waybill_no' => 'RESA-INVALID-CATEGORY']);
        $this->assertDatabaseHas('complaints', ['id' => $duplicate->id]);

        $this->actingAs($vm)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee('RESA-VALID-1')
            ->assertSee('RESA-VALID-2');
    }

    public function test_vm_csv_import_rejects_header_mismatch_empty_file_and_non_csv_extension(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $this->actingAs($vm)
            ->from(route('complaints.create'))
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('wrong.csv', "Resi,Category,Description\n1,Stuck,Test"),
            ])
            ->assertRedirect(route('complaints.create'))
            ->assertSessionHasErrors('csv');

        $this->from(route('complaints.create'))
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('empty.csv', ''),
            ])
            ->assertRedirect(route('complaints.create'))
            ->assertSessionHasErrors('csv');

        $this->from(route('complaints.create'))
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('complaints.txt', "header\n"),
            ])
            ->assertRedirect(route('complaints.create'))
            ->assertSessionHasErrors('csv');

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_vm_csv_import_rejects_missing_required_fields_and_rows_with_extra_columns(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $csv = implode("\n", [
            '"No. Resi Wahana","No. Resi 3PL","Alamat / Lokasi Keluhan","Jenis Komplain","Deskripsi / Keluhan"',
            '"","",,"Partial Lost","No waybill"',
            '"RESA-EXTRA","","","Stuck","Has an extra field",unexpected',
        ]);

        $this->actingAs($vm)
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('validation.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('rows', fn ($rows) => count($rows) === 2
                && $rows[0]['valid'] === false
                && in_array('No. Resi Wahana wajib diisi.', $rows[0]['errors'], true)
                && $rows[1]['valid'] === false
                && str_contains(implode(' ', $rows[1]['errors']), 'Jumlah kolom'));

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_vm_csv_preview_marks_repeated_waybills_as_duplicates(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        foreach (['Stuck', 'Damage'] as $name) {
            Category::create(['name' => $name, 'active' => true]);
        }
        $csv = implode("\n", [
            '"No. Resi Wahana","No. Resi 3PL","Alamat / Lokasi Keluhan","Jenis Komplain","Deskripsi / Keluhan"',
            '"RESA-DUP-IN-FILE","TP-DUP-1","Bekasi","Stuck","First row"',
            '"resa-dup-in-file","TP-DUP-2","Bekasi","Damage","Repeated row with different case"',
        ]);

        $this->actingAs($vm)
            ->post(route('complaints.import'), [
                'csv' => UploadedFile::fake()->createWithContent('duplicates.csv', $csv),
            ])
            ->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows[0]['valid'] === true
                && $rows[1]['valid'] === false
                && str_contains(implode(' ', $rows[1]['errors']), 'duplikat'));

        $this->assertDatabaseCount('complaints', 0);
    }

    public function test_invalid_credentials_return_a_login_error(): void
    {
        $response = $this->from('/login')->post('/login', [
            'login' => 'unknown@example.test',
            'password' => 'incorrect-password',
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@wcms.test',
            'password' => 'password123',
            'active' => false,
        ]);

        $this->from('/login')->post('/login', [
            'login' => $user->email,
            'password' => 'password123',
        ])->assertRedirect('/login')->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public function test_notification_inbox_only_shows_notifications_for_the_signed_in_user(): void
    {
        $user = User::factory()->create(['role' => 'cs']);
        $otherUser = User::factory()->create(['role' => 'cs']);
        $user->notify(new ComplaintNotification('Tiket baru', 'Ada tiket untuk Anda.'));
        $otherUser->notify(new ComplaintNotification('Rahasia', 'Notifikasi milik pengguna lain.'));
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertViewIs('notifications.index')
            ->assertSee('Ada tiket untuk Anda.')
            ->assertDontSee('Notifikasi milik pengguna lain.')
            ->assertSee('Notifikasi, 1 belum dibaca')
            ->assertSee('wcms-notification-dropdown', false)
            ->assertSee(route('notifications.open', $notification->id), false)
            ->assertSee(route('notifications.read-all'), false);
    }

    public function test_opening_notification_marks_it_read_and_opens_its_complaint(): void
    {
        $user = User::factory()->create(['role' => 'cs']);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-NOTIFICATION-001',
            'category' => 'Lost',
            'description' => 'Follow-up customer',
            'created_by' => $user->id,
            'status' => 'Menunggu Follow-up Customer',
        ]);
        $user->notify(new ComplaintNotification('Follow-up diperlukan', $complaint->ticket_no, $complaint->id));
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->get(route('notifications.open', $notification->id))
            ->assertRedirect(route('complaints.show', $complaint));

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'notifiable_id' => $user->id,
        ]);
    }

    public function test_user_cannot_open_another_users_notification(): void
    {
        $user = User::factory()->create(['role' => 'cs']);
        $otherUser = User::factory()->create(['role' => 'cs']);
        $otherUser->notify(new ComplaintNotification('Privat', 'Notifikasi privat.'));
        $notification = $otherUser->notifications()->firstOrFail();

        $this->actingAs($user)
            ->get(route('notifications.open', $notification->id))
            ->assertNotFound();
    }

    public function test_mark_all_notifications_as_read_updates_only_current_users_unread_notifications(): void
    {
        $user = User::factory()->create(['role' => 'vm']);
        $otherUser = User::factory()->create(['role' => 'vm']);
        $user->notify(new ComplaintNotification('Tiket baru', 'Ada tiket.'));
        $otherUser->notify(new ComplaintNotification('Tiket privat', 'Notifikasi privat.'));
        $otherUnread = $otherUser->unreadNotifications()->firstOrFail();

        $this->actingAs($user)
            ->post(route('notifications.read-all'))
            ->assertRedirect();

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertNull($otherUnread->fresh()->read_at);
    }

    public function test_vm_follow_up_request_sends_a_database_notification_to_the_complaint_owner(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-NOTIFICATION-002',
            'category' => 'Lost',
            'description' => 'Customer follow-up request',
            'created_by' => $cs->id,
            'status' => 'Diajukan untuk Review VM',
        ]);

        $this->actingAs($vm)
            ->post(route('complaints.followup.request', $complaint), ['note' => 'Mohon hubungi customer.'])
            ->assertRedirect();

        $this->assertSame(1, $cs->notifications()->count());
        $this->assertSame(
            'Follow-up customer diperlukan',
            $cs->notifications()->firstOrFail()->data['title']
        );
        $this->assertSame('Menunggu Follow-up Customer', $complaint->fresh()->status);
    }

    public function test_cs_ticket_list_uses_cs_styling_and_shows_ticket_total(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        Complaint::create([
            'ticket_no' => 'CS-LIST-001',
            'category' => 'Lost',
            'description' => 'Ticket list styling',
            'created_by' => $cs->id,
            'status' => 'Menunggu Verifikasi',
            'sla_deadline' => now()->addDay(),
        ]);

        $this->actingAs($cs)
            ->get(route('complaints.list'))
            ->assertOk()
            ->assertSee('wcms-page-heading', false)
            ->assertSee('cs-ticket-panel', false)
            ->assertSee('1 tiket')
            ->assertSee('CS-LIST-001')
            ->assertSee('monitoring-sla-cell', false)
            ->assertSee('monitoring-sla-deadline', false);
    }

    public function test_vm_review_follow_up_sends_a_database_notification_to_the_complaint_owner(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-NOTIFICATION-003',
            'category' => 'Lost',
            'description' => 'Review follow-up request',
            'created_by' => $cs->id,
            'status' => 'Diajukan untuk Review VM',
        ]);

        $this->actingAs($vm)
            ->post(route('complaints.followup.request', $complaint), [
                'note' => 'Mohon hubungi customer.',
            ])
            ->assertRedirect();

        $this->assertSame(1, $cs->notifications()->count());
        $this->assertSame('Menunggu Follow-up Customer', $complaint->fresh()->status);
    }

    public function test_completed_cs_follow_up_sends_a_database_notification_to_vm(): void
    {
        $cs = User::factory()->create(['role' => 'cs']);
        $vm = User::factory()->create(['role' => 'vm']);
        $complaint = Complaint::create([
            'ticket_no' => 'CS-NOTIFICATION-004',
            'category' => 'Lost',
            'description' => 'Follow-up completed',
            'created_by' => $cs->id,
            'status' => 'Menunggu Follow-up Customer',
        ]);

        $this->actingAs($cs)
            ->post(route('complaints.followup', $complaint), [
                'method' => 'Telepon',
                'stage' => 'waiting',
                'result' => 'Customer akan mengecek paket.',
            ])
            ->assertRedirect();

        $this->post(route('complaints.followup', $complaint), [
            'method' => 'Telepon',
            'stage' => 'completed',
            'result' => 'Customer sudah mengonfirmasi.',
        ])->assertRedirect();

        $this->assertSame(1, $vm->notifications()->count());
        $this->assertSame(
            'Follow-up customer selesai',
            $vm->notifications()->firstOrFail()->data['title']
        );
        $this->assertSame('Siap Ditutup', $complaint->fresh()->status);
    }
}
