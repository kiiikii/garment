<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Size;
use App\Services\OrderIntakeService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderIntakeServiceTest extends TestCase
{
  use RefreshDatabase;

  private OrderIntakeService $service;

  protected function setUp(): void
  {
    parent::setUp();
    $this->service = app(OrderIntakeService::class);
  }

  public function test_order_number_collision_retries_and_succeeds(): void
  {
    $collisionUlid = Str::ulid();
    $successUlid = Str::ulid();

    $customer = Customer::create([
      "name" => "Budi Santoso",
      "phone" => "081234567890",
      "origin_address" => "Jl. Slamet Riyadi No. 10, Surakarta",
    ]);

    $size = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $existingOrder = Order::create([
      "customer_id" => $customer->id,
      "order_number" => "ORD-" . (string) $collisionUlid,
      "customer_name_snapshot" => $customer->name,
      "customer_phone_snapshot" => $customer->phone,
      "customer_origin_address_snapshot" => $customer->origin_address,
      "production_type" => "CMT",
      "status" => OrderStatus::INTAKE,
    ]);

    Str::createUlidsUsingSequence([$collisionUlid, $successUlid]);

    $payload = [
      "customer_id" => $customer->id,
      "production_type" => "CMT",
      "sizes" => [["size_id" => $size->id, "quantity" => 5]],
    ];

    try {
      $order = $this->service->create($payload);
    } finally {
      Str::createUlidsNormally();
    }

    $this->assertNotNull($order->id);
    $this->assertEquals("ORD-" . (string) $successUlid, $order->order_number);
    $this->assertNotEquals(
      "ORD-" . (string) $collisionUlid,
      $order->order_number,
    );
    $this->assertDatabaseCount("orders", 2);
    $this->assertDatabaseHas("order_sizes", [
      "order_id" => $order->id,
      "size_id" => $size->id,
      "quantity" => 5,
    ]);

    $this->assertNotEquals($existingOrder->id, $order->id);
  }

  public function test_order_number_collision_fails_after_three_attempts(): void
  {
    $collisionUlid = Str::ulid();

    $customer = Customer::create([
      "name" => "Budi Santoso",
      "phone" => "081234567890",
      "origin_address" => "Jl. Slamet Riyadi No. 10, Surakarta",
    ]);

    $size = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $existingOrder = Order::create([
      "customer_id" => $customer->id,
      "order_number" => "ORD-" . (string) $collisionUlid,
      "customer_name_snapshot" => $customer->name,
      "customer_phone_snapshot" => $customer->phone,
      "customer_origin_address_snapshot" => $customer->origin_address,
      "production_type" => "CMT",
      "status" => OrderStatus::INTAKE,
    ]);

    Str::createUlidsUsingSequence([
      $collisionUlid,
      $collisionUlid,
      $collisionUlid,
    ]);

    try {
      $order = $this->service->create([
        "customer" => [
          "name" => "Siti Aminah",
          "phone" => "089876543210",
          "origin_address" => "Jl. Adi Sucipto No. 25, Surakarta",
        ],
        "production_type" => "CMT",
        "sizes" => [["size_id" => $size->id, "quantity" => 5]],
      ]);
      $this->fail("Expected ConflictHttpException was not thrown.");
    } catch (ConflictHttpException $e) {
      $this->assertEquals(409, $e->getStatusCode());
    } finally {
      Str::createUlidsNormally();
    }

    $this->assertDatabaseHas("orders", [
      "id" => $existingOrder->id,
      "order_number" => "ORD-" . (string) $collisionUlid,
    ]);

    $this->assertDatabaseCount("customers", 1);
    $this->assertDatabaseCount("orders", 1);
    $this->assertDatabaseCount("order_sizes", 0);
  }

  public function test_existing_customer_success_create_order(): void
  {
    $customer = Customer::create([
      "name" => "Budi Santoso",
      "phone" => "081234567890",
      "origin_address" => "Jl. Slamet Riyadi No. 10, Surakarta",
    ]);

    $size = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $payload = [
      "customer_id" => $customer->id,
      "production_type" => "CMT",
      "sizes" => [["size_id" => $size->id, "quantity" => 5]],
    ];

    $order = $this->service->create($payload);

    $this->assertInstanceOf(Order::class, $order);
    $this->assertEquals($customer->id, $order->customer->id);
    $this->assertEquals(OrderStatus::INTAKE, $order->status);
    $this->assertStringStartsWith("ORD-", $order->order_number);

    $this->assertDatabaseHas("orders", [
      "id" => $order->id,
      "customer_id" => $customer->id,
      "customer_name_snapshot" => $customer->name,
      "customer_phone_snapshot" => $customer->phone,
      "customer_origin_address_snapshot" => $customer->origin_address,
      "production_type" => "CMT",
    ]);

    $this->assertDatabaseHas("order_sizes", [
      "order_id" => $order->id,
      "size_id" => $size->id,
      "quantity" => 5,
    ]);

    $this->assertDatabaseCount("customers", 1);
  }

  public function test_inline_customer_success_create_order(): void
  {
    $size = Size::create([
      "name" => "XL",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $payload = [
      "customer" => [
        "name" => "Siti Aminah",
        "phone" => "089876543210",
        "origin_address" => "Jl. Adi Sucipto No. 25, Surakarta",
      ],
      "production_type" => "FOB",
      "sizes" => [["size_id" => $size->id, "quantity" => 10]],
    ];

    $order = $this->service->create($payload);

    $customer = $order->customer;

    $this->assertInstanceOf(Order::class, $order);
    $this->assertInstanceOf(Customer::class, $customer);
    $this->assertStringStartsWith("ORD-", $order->order_number);
    $this->assertEquals($customer->id, $order->customer_id);

    $this->assertDatabaseHas("customers", [
      "name" => "Siti Aminah",
      "phone" => "089876543210",
      "origin_address" => "Jl. Adi Sucipto No. 25, Surakarta",
    ]);

    $this->assertDatabaseHas("orders", [
      "id" => $order->id,
      "customer_id" => $order->customer_id,
      "production_type" => "FOB",
    ]);

    $this->assertDatabaseHas("order_sizes", [
      "order_id" => $order->id,
      "size_id" => $size->id,
      "quantity" => 10,
    ]);
  }

  public function test_customer_snapshot_saved_correctly(): void
  {
    $customer = Customer::create([
      "name" => "Andi Wijaya",
      "phone" => "081122334455",
      "origin_address" => "Jl. Veteran No. 45, Surakarta",
    ]);

    $size = Size::create([
      "name" => "M",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $order = $this->service->create([
      "customer_id" => $customer->id,
      "production_type" => "CMT",
      "sizes" => [["size_id" => $size->id, "quantity" => 3]],
    ]);

    $this->assertEquals("Andi Wijaya", $order->customer_name_snapshot);
    $this->assertEquals("081122334455", $order->customer_phone_snapshot);
    $this->assertEquals(
      "Jl. Veteran No. 45, Surakarta",
      $order->customer_origin_address_snapshot,
    );

    $this->assertDatabaseHas("orders", [
      "id" => $order->id,
      "customer_name_snapshot" => "Andi Wijaya",
      "customer_phone_snapshot" => "081122334455",
      "customer_origin_address_snapshot" => "Jl. Veteran No. 45, Surakarta",
    ]);
  }

  public function test_order_sizes_are_persisted_with_correct_size_and_quantity(): void
  {
    $customer = Customer::create([
      "name" => "Rina Kartika",
      "phone" => "082233445566",
      "origin_address" => "Jl. Slamet Riyadi No. 99, Surakarta",
    ]);

    $sizeS = Size::create([
      "name" => "S",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $sizeM = Size::create([
      "name" => "M",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $sizeL = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $order = $this->service->create([
      "customer_id" => $customer->id,
      "production_type" => "CMT",
      "sizes" => [
        ["size_id" => $sizeS->id, "quantity" => 10],
        ["size_id" => $sizeM->id, "quantity" => 20],
        ["size_id" => $sizeL->id, "quantity" => 30],
      ],
    ]);

    $this->assertDatabaseCount("order_sizes", 3);
    $this->assertCount(3, $order->orderSizes);

    $this->assertDatabaseHas("order_sizes", [
      "order_id" => $order->id,
      "size_id" => $sizeS->id,
      "quantity" => 10,
    ]);

    $this->assertDatabaseHas("order_sizes", [
      "order_id" => $order->id,
      "size_id" => $sizeM->id,
      "quantity" => 20,
    ]);

    $this->assertDatabaseHas("order_sizes", [
      "order_id" => $order->id,
      "size_id" => $sizeL->id,
      "quantity" => 30,
    ]);
  }

  public function test_incomplete_existing_customer_is_rejected(): void
  {
    $customerNoName = Customer::create([
      "name" => "",
      "phone" => "082233445566",
      "origin_address" => "Jl. Slamet Riyadi No. 99, Surakarta",
    ]);

    $customerNoPhone = Customer::create([
      "name" => "Dedi Kurniawan",
      "phone" => null,
      "origin_address" => "Jl. Slamet Riyadi No. 99, Surakarta",
    ]);

    $customerNoOriginAddress = Customer::create([
      "name" => "Dedi Kurniawan",
      "phone" => "082233445566",
      "origin_address" => "    ",
    ]);

    $cases = [
      [$customerNoName, "customer.name"],
      [$customerNoPhone, "customer.phone"],
      [$customerNoOriginAddress, "customer.origin_address"],
    ];

    $size = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    foreach ($cases as [$customer, $errorKey]) {
      try {
        $this->service->create([
          "customer_id" => $customer->id,
          "production_type" => "CMT",
          "sizes" => [["size_id" => $size->id, "quantity" => 5]],
        ]);

        $this->fail("Expected ValidationExecption was not thrown");
      } catch (ValidationException $e) {
        $this->assertArrayHasKey($errorKey, $e->errors());
        $this->assertCount(1, $e->errors());
      }
    }

    $this->assertDatabaseCount("orders", 0);
    $this->assertDatabaseCount("order_sizes", 0);
    $this->assertDatabaseCount("customers", 3);
  }

  public function test_non_existent_customer_throws_404_exception(): void
  {
    $size = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $this->expectException(ModelNotFoundException::class);

    $this->service->create([
      "customer_id" => 9999999,
      "production_type" => "CMT",
      "sizes" => [["size_id" => $size->id, "quantity" => 5]],
    ]);
  }

  public function test_non_existent_size_throws_404_exception(): void
  {
    $customer = Customer::create([
      "name" => "Budi Santoso",
      "phone" => "081234567890",
      "origin_address" => "Jl. Slamet Riyadi No. 10, Surakarta",
    ]);

    $validSize = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    try {
      $this->service->create([
        "customer_id" => $customer->id,
        "production_type" => "CMT",
        "sizes" => [
          ["size_id" => $validSize->id, "quantity" => 5],
          ["size_id" => 999999, "quantity" => 3],
        ],
      ]);

      $this->fail("Expected ModelNotFoundException was not thrown");
    } catch (ModelNotFoundException $e) {
      $this->assertEquals(Size::class, $e->getModel());
    }

    $this->assertDatabaseHas("customers", [
      "id" => $customer->id,
      "name" => "Budi Santoso",
    ]);

    $this->assertDatabaseCount("customers", 1);
    $this->assertDatabaseCount("orders", 0);
    $this->assertDatabaseCount("order_sizes", 0);
  }

  public function test_inactive_size_throws_422_validation_exception(): void
  {
    $customer = Customer::create([
      "name" => "Siti Aminah",
      "phone" => "089876543210",
      "origin_address" => "Jl. Adi Sucipto No. 25, Surakarta",
    ]);

    $activeSize = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $inactiveSize = Size::create([
      "name" => "XXl",
      "type" => "CUSTOM",
      "is_active" => false,
    ]);

    try {
      $this->service->create([
        "customer_id" => $customer->id,
        "production_type" => "CMT",
        "sizes" => [
          ["size_id" => $activeSize->id, "quantity" => 5],
          ["size_id" => $inactiveSize->id, "quantity" => 3],
        ],
      ]);
      $this->fail("Expected ValidationException was not thrown.");
    } catch (ValidationException $e) {
      $this->assertArrayHasKey("sizes.1.size_id", $e->errors());
      $this->assertArrayNotHasKey("sizes.0.size_id", $e->errors());
    }

    $this->assertDatabaseCount("orders", 0);
    $this->assertDatabaseCount("order_sizes", 0);
  }

  public function test_failure_rollback_entire_transaction(): void
  {
    $activeSize = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $inactiveSize = Size::create([
      "name" => "XXXL",
      "type" => "CUSTOM",
      "is_active" => false,
    ]);

    try {
      $this->service->create([
        "customer" => [
          "name" => "Joko Susilo",
          "phone" => "081355667788",
          "origin_address" => "Jl. Ahmad Yani No. 12, Surakarta",
        ],
        "production_type" => "CMT",
        "sizes" => [
          ["size_id" => $activeSize->id, "quantity" => 10],
          ["size_id" => $inactiveSize->id, "quantity" => 5],
        ],
      ]);
      $this->fail("Expected ValidationException was not thrown.");
    } catch (ValidationException $e) {
      $this->assertArrayHasKey("sizes.1.size_id", $e->errors());
    }
    $this->assertDatabaseCount("customers", 0);
    $this->assertDatabaseCount("orders", 0);
    $this->assertDatabaseCount("order_sizes", 0);
  }

  public function test_updating_customer_doesnt_change_order_snapshot(): void
  {
    $customer = Customer::create([
      "name" => "Dewi Lestari",
      "phone" => "081299887766",
      "origin_address" => "Jl. Ronggowarsito No. 8, Surakarta",
    ]);

    $size = Size::create([
      "name" => "L",
      "type" => "STANDARD",
      "is_active" => true,
    ]);

    $order = $this->service->create([
      "customer_id" => $customer->id,
      "production_type" => "CMT",
      "sizes" => [["size_id" => $size->id, "quantity" => 15]],
    ]);

    $customer->update([
      "name" => "Dewi Lestari (updated)",
      "phone" => "089900001111",
      "origin_address" => "Jl. Sudirman No. 100, Surakarta",
    ]);

    $this->assertDatabaseHas("customers", [
      "id" => $customer->id,
      "name" => "Dewi Lestari (updated)",
      "phone" => "089900001111",
      "origin_address" => "Jl. Sudirman No. 100, Surakarta",
    ]);

    $order->refresh();

    $this->assertEquals("Dewi Lestari", $order->customer_name_snapshot);
    $this->assertEquals("081299887766", $order->customer_phone_snapshot);
    $this->assertEquals(
      "Jl. Ronggowarsito No. 8, Surakarta",
      $order->customer_origin_address_snapshot,
    );

    $this->assertDatabaseHas("orders", [
      "id" => $order->id,
      "customer_name_snapshot" => "Dewi Lestari",
      "customer_phone_snapshot" => "081299887766",
      "customer_origin_address_snapshot" =>
        "Jl. Ronggowarsito No. 8, Surakarta",
    ]);
  }
}
