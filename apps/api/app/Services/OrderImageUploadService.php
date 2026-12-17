<?php

namespace App\Services;

use App\Contracts\OrderImageObjectStorage;
use App\Models\OrderUploadIntent;
use Illuminate\Http\UploadedFile;

class OrderImageUploadService
{
  public function __construct(
    private readonly OrderImageObjectStorage $storage,
    private readonly OrderUploadIntentLeaseService $leases,
  ) {}

  public function upload(
    UploadedFile $file,
    string $requestId,
  ): OrderUploadIntent {
    throw new \LogicException("Not implemented yet");
  }
}
