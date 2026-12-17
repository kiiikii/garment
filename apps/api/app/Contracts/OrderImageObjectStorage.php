<?php

namespace App\Contracts;

use Illuminate\Http\UploadedFile;

interface OrderImageObjectStorage
{
  public function upload(UploadedFile $file, string $objectKey): string;
}
