<?php

namespace Tests\Unit;

use App\Models\Complaint;
use App\Models\User;
use App\Services\TicketNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketNumberGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_source_has_an_independent_sequence_with_minimum_three_digits(): void
    {
        $generator = app(TicketNumberGenerator::class);
        $creator = User::factory()->create(['role' => 'cs']);

        $this->assertSame('WCM-CS-001', $generator->next('CS'));
        Complaint::create([
            'ticket_no' => 'WCM-CS-001',
            'source' => 'CS',
            'status' => 'New',
            'category' => 'Damage',
            'description' => 'Ticket CS pertama.',
            'created_by' => $creator->id,
        ]);
        $this->assertSame('WCM-CS-002', $generator->next('CS'));
        $this->assertSame('WCM-VM-001', $generator->next('VM'));
        $this->assertSame('WCM-3PL-001', $generator->next('3PL'));
    }

    public function test_existing_ticket_numbers_are_never_reused_when_sequence_is_stale(): void
    {
        $creator = User::factory()->create(['role' => 'cs']);
        Complaint::create([
            'ticket_no' => 'WCM-CS-009',
            'source' => 'CS',
            'status' => 'New',
            'category' => 'Damage',
            'description' => 'Ticket historis untuk pengujian sequence.',
            'created_by' => $creator->id,
        ]);

        $this->assertSame('WCM-CS-010', app(TicketNumberGenerator::class)->next('CS'));
    }

    public function test_empty_source_resets_a_stale_sequence_to_one(): void
    {
        DB::table('ticket_number_sequences')->insert([
            'period' => 'CS',
            'last_number' => 999,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('WCM-CS-001', app(TicketNumberGenerator::class)->next('CS'));
        $this->assertDatabaseHas('ticket_number_sequences', ['period' => 'CS', 'last_number' => 0]);
    }
}
