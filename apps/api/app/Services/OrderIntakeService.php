<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Size;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class OrderIntakeService
{
  private function resolveCustomer(array $validatedData): Customer
  {
    if (array_key_exists("customer_id", $validatedData)) {
      $customer = Customer::findOrFail($validatedData["customer_id"]);

      $errors = [];

      if (blank($customer->name)) {
        $errors["customer.name"] = ["The customer name is required"];
      }
      if (blank($customer->phone)) {
        $errors["customer.phone"] = ["The customer phone is required"];
      }
      if (blank($customer->origin_address)) {
        $errors["customer.origin_address"] = [
          "The customer origin address is required",
        ];
      }
      if ($errors !== []) {
        throw ValidationException::withMessages($errors);
      }

      return $customer;
    }

    return Customer::create($validatedData["customer"]);
  }

  private function resolveSizes(array $validatedData): Collection
  {
    $sizes = array_column($validatedData["sizes"], "size_id");
    $sizeRecords = Size::whereKey($sizes)->lockForUpdate()->get();

    if ($sizeRecords->count() !== count($sizes)) {
      throw new ModelNotFoundException()->setModel(Size::class);
    }

    $sizeRecordsById = $sizeRecords->keyBy("id");

    $errors = [];

    foreach ($validatedData["sizes"] as $index => $item) {
      $size = $sizeRecordsById->get($item["size_id"]);

      if ($size === null) {
        throw new ModelNotFoundException()->setModel(Size::class);
      }
      if (!$size->is_active) {
        $errors["sizes.{$index}.size_id"] = ["The selected size is inactive."];
      }
    }
    if ($errors !== []) {
      throw ValidationException::withMessages($errors);
    }
    return $sizeRecords;
  }

  private function persistOrderSizes(
    Order $order,
    array $validatedData,
    Collection $sizeRecords,
  ): void {
    $sizeRecordsById = $sizeRecords->keyBy("id");

    foreach ($validatedData["sizes"] as $item) {
      $size = $sizeRecordsById->get($item["size_id"]);

      $order->orderSizes()->create([
        "size_id" => $size->id,
        "quantity" => $item["quantity"],
      ]);
    }
  }

  private function generateOrderNumber(): string
  {
    return "ORD-" . (string) Str::ulid();
  }

  private function isOrderNumberCollision(QueryException $e): bool
  {
    $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    $driverMessage = (string) ($e->errorInfo[2] ?? $e->getMessage());

    if ($sqlState === "23505") {
      return str_contains($driverMessage, "orders_order_number_unique");
    }

    return $driverCode === 19 &&
      str_contains(
        $driverMessage,
        "UNIQUE constraint failed: orders.order_number",
      );
  }

  public function create(array $validatedData): Order
  {
    for ($attempt = 1; $attempt <= 3; $attempt++) {
      try {
        return DB::transaction(function () use ($validatedData): Order {
          $customer = $this->resolveCustomer($validatedData);
          $sizeRecords = $this->resolveSizes($validatedData);

          $order = Order::create([
            "customer_id" => $customer->id,
            "order_number" => $this->generateOrderNumber(),
            "production_type" => $validatedData["production_type"],
            "status" => OrderStatus::INTAKE,
            "customer_name_snapshot" => $customer->name,
            "customer_phone_snapshot" => $customer->phone,
            "customer_origin_address_snapshot" => $customer->origin_address,
          ]);

          $this->persistOrderSizes($order, $validatedData, $sizeRecords);
          return $order;
        });
      } catch (QueryException $e) {
        if (!$this->isOrderNumberCollision($e)) {
          throw $e;
        }
      }
    }
    throw new ConflictHttpException(
      "Failed to generate a unique order number after 3 attempts.",
    );
  }
}
