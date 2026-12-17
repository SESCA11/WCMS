<?php

namespace App\Services;

use App\Models\Complaint;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Resolves a complaint by the business identity: Wahana waybill + category.
 * The identity row is deliberately separate from complaints so old duplicate
 * data can remain intact while new concurrent submissions are serialized.
 */
final class ComplaintIdentityService
{
    public static function normalizeWaybill(?string $value): string
    {
        return mb_strtolower(trim((string) $value), 'UTF-8');
    }

    public static function normalizeCategory(?string $value): string
    {
        $value = trim((string) $value);
        return mb_strtolower($value === 'Gagal Xray (VM)' ? 'Gagal Xray' : $value, 'UTF-8');
    }

    public static function canonicalCategory(?string $value): string
    {
        return trim((string) $value) === 'Gagal Xray (VM)' ? 'Gagal Xray' : trim((string) $value);
    }

    /**
     * Returns an existing locked complaint, or reserves an identity key for a
     * caller that is about to create one. Must be called inside a transaction.
     */
    public function resolveOrReserve(string $waybill, string $category): array
    {
        $waybillKey = self::normalizeWaybill($waybill);
        $categoryKey = self::normalizeCategory($category);
        abort_if($waybillKey === '' || $categoryKey === '', 422, 'Resi dan jenis keluhan wajib diisi.');

        // Resolve an old CS ticket without a category before reserving the
        // requested category key; otherwise the two unique keys could collide.
        if ($categoryKey !== self::normalizeCategory(Complaint::UNCLASSIFIED_CATEGORY)) {
            $unclassified = DB::table('complaint_identity_keys')
                ->where('waybill_key', $waybillKey)
                ->where('category_key', self::normalizeCategory(Complaint::UNCLASSIFIED_CATEGORY))
                ->lockForUpdate()
                ->first();
            if ($unclassified?->complaint_id) {
                // If the requested category already has its own identity,
                // keep that canonical ticket. Never rewrite an identity key
                // onto another ticket during a concurrent submission.
                $existingCategoryKey = DB::table('complaint_identity_keys')
                    ->where('waybill_key', $waybillKey)
                    ->where('category_key', $categoryKey)
                    ->lockForUpdate()
                    ->first();
                if ($existingCategoryKey?->complaint_id) {
                    return [
                        'complaint' => Complaint::query()->lockForUpdate()->findOrFail($existingCategoryKey->complaint_id),
                        'identity_key_id' => $existingCategoryKey->id,
                        'created' => false,
                    ];
                }

                $complaint = Complaint::query()->lockForUpdate()->findOrFail($unclassified->complaint_id);
                $complaint->update(['category' => self::canonicalCategory($category)]);
                DB::table('complaint_identity_keys')->where('id', $unclassified->id)->update([
                    'category_key' => $categoryKey,
                    'updated_at' => now(),
                ]);
                return ['complaint' => $complaint->fresh(), 'identity_key_id' => $unclassified->id, 'created' => false];
            }
        }

        $key = DB::table('complaint_identity_keys')
            ->where('waybill_key', $waybillKey)
            ->where('category_key', $categoryKey)
            ->lockForUpdate()
            ->first();

        if (!$key) {
            try {
                DB::table('complaint_identity_keys')->insert([
                    'waybill_key' => $waybillKey,
                    'category_key' => $categoryKey,
                    'complaint_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException) {
                // A concurrent transaction won the unique identity key.
            }
            $key = DB::table('complaint_identity_keys')
                ->where('waybill_key', $waybillKey)
                ->where('category_key', $categoryKey)
                ->lockForUpdate()
                ->first();
        }

        if ($key?->complaint_id) {
            return [
                'complaint' => Complaint::query()->lockForUpdate()->findOrFail($key->complaint_id),
                'identity_key_id' => $key->id,
                'created' => false,
            ];
        }

        return ['complaint' => null, 'identity_key_id' => $key->id, 'created' => true];
    }

    public function bind(int $identityKeyId, Complaint $complaint): void
    {
        DB::table('complaint_identity_keys')->where('id', $identityKeyId)->update([
            'complaint_id' => $complaint->id,
            'updated_at' => now(),
        ]);
    }
}
