<?php

namespace Tests\Feature;

use App\Enums\OrderUploadIntentStatus;
use App\Models\OrderUploadIntent;
use App\Services\OrderUploadIntentLeaseService;

use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;

use Tests\TestCase;

class OrderUploadIntentLeaseServiceTest extends TestCase
{
  use RefreshDatabase;

  public function test_pending_upload_intent_can_be_claimed_successfully(): void
  {
    $this->travelTo(now()->startOfSecond());

    $requestUuid = Str::uuid()->toString();
    $objectKey = "orders-intents/{$requestUuid}/front.png";

    $intent = OrderUploadIntent::create([
      "request_id" => $requestUuid,
      "object_key" => $objectKey,
    ]);

    $intent->refresh();

    $this->assertSame(OrderUploadIntentStatus::PENDING_UPLOAD, $intent->status);

    $service = app(OrderUploadIntentLeaseService::class);
    $claimedIntent = $service->claimForUpload($intent->id, "upload-worker-1");

    $this->assertNotNull($claimedIntent);

    $this->assertSame(
      OrderUploadIntentStatus::UPLOADING,
      $claimedIntent->status,
    );

    $persistedIntent = OrderUploadIntent::findOrFail($intent->id);

    $this->assertSame(
      OrderUploadIntentStatus::UPLOADING,
      $persistedIntent->status,
    );
    $this->assertSame("upload-worker-1", $persistedIntent->lease_owner);
    $this->assertTrue(Str::isUuid($persistedIntent->lease_token));
    $this->assertTrue(
      $persistedIntent->lease_expires_at->equalTo(now()->addSeconds(120)),
    );
  }

  public function test_upload_intent_cannot_be_claimed_twice(): void
  {
    $this->travelTo(now()->startOfSecond());

    $requestUuid = Str::uuid()->toString();
    $objectKey = "orders-intents/{$requestUuid}/front.png";

    $intent = OrderUploadIntent::create([
      "request_id" => $requestUuid,
      "object_key" => $objectKey,
    ]);

    $intent->refresh();

    $this->assertSame(OrderUploadIntentStatus::PENDING_UPLOAD, $intent->status);

    $service = app(OrderUploadIntentLeaseService::class);
    $claimedIntentFirst = $service->claimForUpload(
      $intent->id,
      "upload-worker-1",
    );
    $claimedIntentSecond = $service->claimForUpload(
      $intent->id,
      "upload-worker-2",
    );

    $this->assertNotNull($claimedIntentFirst);
    $firstLeaseToken = $claimedIntentFirst->lease_token;
    $this->assertSame(
      OrderUploadIntentStatus::UPLOADING,
      $claimedIntentFirst->status,
    );

    $this->assertNull($claimedIntentSecond);

    $persistedIntent = OrderUploadIntent::findOrFail($intent->id);

    $this->assertSame(
      OrderUploadIntentStatus::UPLOADING,
      $persistedIntent->status,
    );
    $this->assertSame("upload-worker-1", $persistedIntent->lease_owner);
    $this->assertSame($firstLeaseToken, $persistedIntent->lease_token);
  }

  public function test_expired_upload_lease_cannot_be_reclaimed_without_reconciliation(): void
  {
    $this->travelTo(now()->startOfSecond());

    $requestUuid = Str::uuid()->toString();
    $objectKey = "orders-intents/{$requestUuid}/front.png";

    $intent = OrderUploadIntent::create([
      "request_id" => $requestUuid,
      "object_key" => $objectKey,
    ]);

    $intent->refresh();

    $this->assertSame(OrderUploadIntentStatus::PENDING_UPLOAD, $intent->status);

    $service = app(OrderUploadIntentLeaseService::class);
    $claimedIntentFirst = $service->claimForUpload(
      $intent->id,
      "upload-worker-1",
    );

    $this->assertNotNull($claimedIntentFirst);

    $firstLeaseToken = $claimedIntentFirst->lease_token;
    $this->assertNotNull($firstLeaseToken);
    $this->travel(121)->seconds();

    $claimedIntentSecond = $service->claimForUpload(
      $intent->id,
      "upload-worker-2",
    );

    $this->assertNull($claimedIntentSecond);

    $persistedIntent = OrderUploadIntent::findOrFail($intent->id);

    $this->assertSame(
      OrderUploadIntentStatus::UPLOADING,
      $persistedIntent->status,
    );

    $this->assertTrue($persistedIntent->lease_expires_at->isPast());
    $this->assertSame("upload-worker-1", $persistedIntent->lease_owner);
    $this->assertSame($firstLeaseToken, $persistedIntent->lease_token);
  }

  public function test_upload_lease_can_be_renewed_by_current_owner(): void
  {
    $this->travelTo(now()->startOfSecond());

    $requestUuid = Str::uuid()->toString();
    $objectKey = "orders-intents/{$requestUuid}/front.png";

    $intent = OrderUploadIntent::create([
      "request_id" => $requestUuid,
      "object_key" => $objectKey,
    ]);

    $intent->refresh();

    $this->assertSame(OrderUploadIntentStatus::PENDING_UPLOAD, $intent->status);

    $service = app(OrderUploadIntentLeaseService::class);
    $claimedIntentFirst = $service->claimForUpload(
      $intent->id,
      "upload-worker-1",
    );

    $this->assertNotNull($claimedIntentFirst);

    $firstLeaseToken = $claimedIntentFirst->lease_token;
    $this->assertNotNull($firstLeaseToken);

    $this->travel(30)->seconds();
    $renewalTime = now();

    $renewedIntent = $service->renewUploadLease(
      // Adjust method name/args if needed
      $intent->id,
      "upload-worker-1",
      $firstLeaseToken,
    );
  }
}
