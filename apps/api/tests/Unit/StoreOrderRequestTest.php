<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Http\Requests\StoreOrderRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use Tests\TestCase;

class StoreOrderRequestTest extends TestCase
{
  public function test_valid_customer_id_request_passes(): void
  {
    $this->assertRequestPasses($this->validPayload(["customer_id" => "7"]));
  }

  public function test_valid_inline_customer_request_passes(): void
  {
    $payload = $this->validPayload();
    unset($payload["customer_id"]);
    $payload = array_replace($payload, [
      "customer" => [
        "name" => "Budi Santoso",
        "phone" => "08123456789",
        "origin_address" => "Kebak Kramat",
      ],
    ]);

    $this->assertRequestPasses($payload);
  }

  public function test_customer_source_is_required_and_cannot_be_combined(): void
  {
    $payloadWithoutCustomer = $this->validPayload();
    unset($payloadWithoutCustomer["customer_id"]);
    $this->assertRequestFails($payloadWithoutCustomer, ["customer_id"]);

    $this->assertRequestFails(
      $this->validPayload([
        "customer_id" => "7",
        "customer" => [
          "name" => "Budi Santoso",
          "phone" => "08123456789",
          "origin_address" => "Kebak Kramat",
        ],
      ]),
      ["customer_id"],
    );
  }

  public function test_inline_customer_fields_are_required(): void
  {
    $payload = $this->validPayload();
    unset($payload["customer_id"]);
    $payload = array_replace($payload, [
      "customer" => [
        "name" => "Budi Santoso",
      ],
    ]);
    $this->assertRequestFails($payload, [
      "customer.phone",
      "customer.origin_address",
    ]);
  }

  public function test_inline_customer_fields_respect_database_length_limits(): void
  {
    $payload = $this->validPayload();
    unset($payload["customer_id"]);

    $payload["customer"] = [
      "name" => "Budi Santoso",
      "phone" => "08123456789",
      "origin_address" => "Kebak Kramat",
    ];

    $payload["customer"]["name"] = str_repeat("A", 255);
    $this->assertRequestPasses($payload);

    $payload["customer"]["name"] = str_repeat("A", 256);
    $this->assertRequestFails($payload, ["customer.name"]);

    $payload["customer"]["name"] = "Budi Santoso";
    $payload["customer"]["phone"] = str_repeat("1", 50);
    $this->assertRequestPasses($payload);

    $payload["customer"]["phone"] = str_repeat("1", 51);
    $this->assertRequestFails($payload, ["customer.phone"]);
  }

  public function test_customer_id_must_be_a_positive_integer(): void
  {
    $invalidIds = ["abc", "0", "-1", "1.5", null];

    foreach ($invalidIds as $invalidId) {
      $this->assertRequestFails(
        $this->validPayload(["customer_id" => $invalidId]),
        ["customer_id"],
      );
    }
  }

  public function test_production_type_must_be_cmt_or_fob(): void
  {
    $this->assertRequestFails(
      $this->validPayload(["production_type" => "RETAIL"]),
      ["production_type"],
    );
  }

  public function test_sizes_must_contain_at_least_one_item(): void
  {
    $this->assertRequestFails($this->validPayload(["sizes" => []]), ["sizes"]);
  }

  public function test_size_references_must_be_unique_and_positive_integers(): void
  {
    $payload = $this->validPayload([
      "sizes" => [
        ["size_id" => "2", "quantity" => "1"],
        ["size_id" => "2", "quantity" => "3"],
      ],
    ]);
    $this->assertRequestFails($payload, ["sizes.0.size_id", "sizes.1.size_id"]);

    foreach (["abc", "0", "1.5"] as $sizeId) {
      $this->assertRequestFails(
        $this->validPayload([
          "sizes" => [["size_id" => $sizeId, "quantity" => "1"]],
        ]),
        ["sizes.0.size_id"],
      );
    }
  }

  public function test_size_quantity_must_be_an_integer_of_at_least_one(): void
  {
    foreach (["0", "-1", "1.5", "abc"] as $quantity) {
      $this->assertRequestFails(
        $this->validPayload([
          "sizes" => [["size_id" => "1", "quantity" => $quantity]],
        ]),
        ["sizes.0.quantity"],
      );
    }
  }

  public function test_images_are_optional_and_allow_ten_valid_files(): void
  {
    $files = [];
    for ($index = 0; $index < 10; $index++) {
      $files[] = UploadedFile::fake()->create(
        "image-{$index}.jpg",
        10,
        "image/jpeg",
      );
    }

    $this->assertRequestPasses($this->validPayload(["images" => $files]));
    $this->assertRequestPasses($this->validPayload());
  }

  public function test_image_count_must_not_exceed_ten(): void
  {
    $files = [];
    for ($index = 0; $index < 11; $index++) {
      $files[] = UploadedFile::fake()->create(
        "image-{$index}.jpg",
        10,
        "image/jpeg",
      );
    }

    $this->assertRequestFails($this->validPayload(["images" => $files]), [
      "images",
    ]);
  }

  public function test_image_mime_type_must_be_jpeg_png_or_webp(): void
  {
    foreach (
      [
        UploadedFile::fake()->create("reference.jpg", 100, "image/jpeg"),
        UploadedFile::fake()->create("reference.png", 100, "image/png"),
        UploadedFile::fake()->create("reference.webp", 100, "image/webp"),
      ]
      as $image
    ) {
      $this->assertRequestPasses($this->validPayload(["images" => [$image]]));
    }

    $this->assertRequestFails(
      $this->validPayload([
        "images" => [
          UploadedFile::fake()->create("document.txt", 100, "text/plain"),
        ],
      ]),
      ["images.0"],
    );
  }

  public function test_each_image_must_not_exceed_five_megabytes(): void
  {
    $this->assertRequestPasses(
      $this->validPayload([
        "images" => [
          UploadedFile::fake()->create("maximum.jpg", 5120, "image/jpeg"),
        ],
      ]),
    );

    $this->assertRequestFails(
      $this->validPayload([
        "images" => [
          UploadedFile::fake()->create("oversized.jpg", 5121, "image/jpeg"),
        ],
      ]),
      ["images.0"],
    );
  }

  public function test_server_managed_fields_are_rejected_even_when_null(): void
  {
    foreach ([null, "client-value"] as $value) {
      $this->assertRequestFails(
        $this->validPayload(["order_number" => $value]),
        ["order_number"],
      );
      $this->assertRequestFails($this->validPayload(["status" => $value]), [
        "status",
      ]);
    }
  }

  public function test_only_admin_is_authorized(): void
  {
    $request = new StoreOrderRequest();
    $admin = new User();
    $admin->role = Role::ADMIN;
    $request->setUserResolver(fn() => $admin);
    $this->assertTrue($request->authorize());

    foreach ([Role::OWNER, Role::PPIC, Role::PRODUCTION_STAFF] as $role) {
      $user = new User();
      $user->role = $role;
      $request->setUserResolver(fn() => $user);
      $this->assertFalse($request->authorize());
    }

    $request->setUserResolver(fn() => null);
    $this->assertFalse($request->authorize());
  }

  public function test_customer_rejects_unallowed_keys(): void
  {
    $payload = $this->validPayload();
    unset($payload["customer_id"]);

    $payload["customer"] = [
      "name" => "Budi Santoso",
      "phone" => "08123456789",
      "origin_address" => "Kebak Kramat",
      "is_admin" => true,
    ];

    $this->assertRequestFails($payload, ["customer"]);
  }

  public function test_size_rejects_unallowed_keys(): void
  {
    $payload = $this->validPayload([
      "sizes" => [["size_id" => "1", "quantity" => "1", "price" => 10000]],
    ]);

    $this->assertRequestFails($payload, ["sizes.0"]);
  }

  private function validPayload(array $overrides = []): array
  {
    return array_replace(
      [
        "customer_id" => "7",
        "production_type" => "CMT",
        "sizes" => [["size_id" => "1", "quantity" => "1"]],
      ],
      $overrides,
    );
  }

  private function assertRequestPasses(array $data): void
  {
    $validator = $this->validatorFor($data);
    $this->assertTrue($validator->passes(), $validator->errors()->toJson());
  }

  private function assertRequestFails(array $data, array $errorKeys): void
  {
    $validator = $this->validatorFor($data);
    $this->assertFalse($validator->passes());
    $this->assertArrayHasKey($errorKeys[0], $validator->errors()->messages());

    foreach ($errorKeys as $errorKey) {
      $this->assertArrayHasKey($errorKey, $validator->errors()->messages());
    }
  }

  private function validatorFor(array $data): ValidatorInstance
  {
    $request = new StoreOrderRequest();
    $request->replace($data);

    $validator = Validator::make($data, $request->rules());
    $validator->after($request->after());

    return $validator;
  }
}
