<?php

namespace App\Http\Requests;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
  public function authorize(): bool
  {
    return $this->user()?->role === Role::ADMIN;
  }

  public function rules(): array
  {
    $inlineCustomerSelected =
      array_key_exists("customer", $this->all()) &&
      !array_key_exists("customer_id", $this->all());

    return [
      "customer_id" => ["sometimes", "integer", "min:1"],
      "customer" => ["sometimes", "array:name,phone,origin_address"],
      "customer.name" => [
        Rule::requiredIf($inlineCustomerSelected),
        "string",
        "max:255",
      ],
      "customer.phone" => [
        Rule::requiredIf($inlineCustomerSelected),
        "string",
        "max:50",
      ],
      "customer.origin_address" => [
        Rule::requiredIf($inlineCustomerSelected),
        "string",
      ],
      "production_type" => ["required", "string", Rule::in(["CMT", "FOB"])],
      "sizes" => ["required", "array", "min:1"],
      "sizes.*" => ["required", "array:size_id,quantity"],
      "sizes.*.size_id" => ["required", "integer", "min:1", "distinct"],
      "sizes.*.quantity" => ["required", "integer", "min:1"],
      "images" => ["sometimes", "array", "max:10"],
      "images.*" => ["file", "mimes:jpg,jpeg,png,webp", "max:5120"],
      "order_number" => ["missing"],
      "status" => ["missing"],
    ];
  }

  /**
   * @return array<int, \Closure(Validator): void>
   */
  public function after(): array
  {
    return [
      function (Validator $validator): void {
        $input = $this->all();
        $hasCustomerId = array_key_exists("customer_id", $input);
        $hasInlineCustomer = array_key_exists("customer", $input);

        if ($hasCustomerId === $hasInlineCustomer) {
          $validator
            ->errors()
            ->add(
              "customer_id",
              "Provide exactly one of customer_id or customer.",
            );
        }
      },
    ];
  }
}
