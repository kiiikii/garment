<?php

namespace Tests\Feature;

use App\Contracts\OrderImageObjectStorage;
use App\Enums\OrderUploadIntentStatus;
use App\Models\OrderUploadIntent;
use App\Services\OrderImageUploadService;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

use Mockery;
use Tests\TestCase;

class OrderImageUploadServiceTest extends TestCase
{
  use DatabaseMigrations;

  public function test_upload_intent_is_committed_before_storage_upload(): void
  {
    $file = UploadedFile::fake()->image("front.png");
    $requestId = (string) Str::uuid();
    $versionId = "b2-version-123";

    $storage = Mockery::mock(OrderImageObjectStorage::class);
    $storage
      ->shouldReceive("upload")
      ->once()
      ->with($file, Mockery::type("string"))
      ->andReturnUsing(function (
        UploadedFile $receivedFile,
        string $objectKey,
      ) use ($file, $requestId, $versionId): string {
        $this->assertSame($file, $receivedFile);

        $intent = OrderUploadIntent::where(
          "object_key",
          $objectKey,
        )->firstOrFail();

        $this->assertSame(OrderUploadIntentStatus::UPLOADING, $intent->status);
        $this->assertSame($requestId, $intent->request_id);
        $this->assertSame(0, DB::transactionLevel());

        return $versionId;
      });

    $this->app->instance(OrderImageObjectStorage::class, $storage);
  }
}
