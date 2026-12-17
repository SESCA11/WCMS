<?php

namespace Tests\Feature;

use App\Models\Complaint;
use App\Models\User;
use App\Services\ComplaintIdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComplaintIdentityCombinationTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_resi_is_shared_by_source_but_split_by_category(): void
    {
        $vm = User::factory()->create(['role' => 'vm']);
        $cs = User::factory()->create(['role' => 'cs']);
        $identity = app(ComplaintIdentityService::class);

        $create = function (string $source, string $waybill, string $category, User $user) use ($identity): Complaint {
            return DB::transaction(function () use ($source, $waybill, $category, $user, $identity): Complaint {
                $resolved = $identity->resolveOrReserve($waybill, $category);
                if (!$resolved['created']) return $resolved['complaint'];
                $complaint = Complaint::create([
                    'ticket_no' => strtoupper($source).'-'.uniqid(),
                    'waybill_no' => $waybill,
                    'category' => ComplaintIdentityService::canonicalCategory($category),
                    'description' => 'Test complaint',
                    'source' => $source,
                    'created_by' => $user->id,
                    'status' => 'New',
                ]);
                $identity->bind($resolved['identity_key_id'], $complaint);
                return $complaint;
            });
        };

        $partialVm = $create('VM', ' ABC001 ', 'Partial Loss / Hilang Sebagian', $vm);
        $damageVm = $create('VM', 'ABC001', 'Damage', $vm);
        $partialCs = $create('CS', 'abc001', 'Partial Loss / Hilang Sebagian', $cs);
        $damageCs = $create('CS', ' ABC001 ', 'Damage', $cs);
        $updateAddress = $create('VM', 'ABC001', 'Update Alamat', $vm);
        $xrayVm = $create('VM', 'ABC001', 'Gagal Xray', $vm);
        $xrayCs = $create('CS', 'ABC001', 'Gagal Xray (VM)', $cs);

        $this->assertSame($partialVm->id, $partialCs->id);
        $this->assertSame($damageVm->id, $damageCs->id);
        $this->assertSame($xrayVm->id, $xrayCs->id);
        $this->assertCount(4, Complaint::query()->whereRaw('LOWER(TRIM(waybill_no)) = ?', ['abc001'])->get());
        $this->assertSame('Gagal Xray', $xrayVm->fresh()->category);
        $this->assertSame(4, DB::table('complaint_identity_keys')->count());
    }
}
