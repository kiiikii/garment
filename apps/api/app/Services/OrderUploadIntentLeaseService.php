<?php

namespace App\Services;

use App\Enums\OrderUploadIntentStatus;
use App\Models\OrderUploadIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderUploadIntentLeaseService
{
  private const LEASE_DURATION_SECONDS = 120;

  public function claimForUpload(
    int $intentId,
    string $leaseOwner,
  ): ?OrderUploadIntent {
    return DB::transaction(function () use (
      $intentId,
      $leaseOwner,
    ): ?OrderUploadIntent {
      $intent = OrderUploadIntent::query()
        ->whereKey($intentId)
        ->lockForUpdate()
        ->firstOrFail();

      if ($intent->status !== OrderUploadIntentStatus::PENDING_UPLOAD) {
        return null;
      }

      $leaseToken = (string) Str::uuid();

      if (!$intent->transitionTo(OrderUploadIntentStatus::UPLOADING)) {
        return null;
      }

      $intent->forceFill([
        "lease_owner" => $leaseOwner,
        "lease_token" => $leaseToken,
        "lease_expires_at" => now()->addSeconds(self::LEASE_DURATION_SECONDS),
      ]);

      if (!$intent->save()) {
        throw new \RuntimeException("Failed to persist upload lease");
      }

      return $intent;
    });
  }

  public function renew(
    int $intentId,
    string $leaseOwner,
    string $leaseToken,
  ): bool {
    throw new \LogicException("Not implemented yet.");
  }
}
