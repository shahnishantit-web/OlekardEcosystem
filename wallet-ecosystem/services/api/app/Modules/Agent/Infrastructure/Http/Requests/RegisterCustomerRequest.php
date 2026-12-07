<?php

declare(strict_types=1);

namespace App\Modules\Agent\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RegisterCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'phone'      => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name'  => ['required', 'string', 'max:100'],
            'id_type'    => ['required', 'string', 'in:national_id,passport'],
            'id_number'  => ['required', 'string', 'max:50'],
            'email'      => ['nullable', 'email:rfc', 'max:255'],
            'address.line_1' => ['nullable', 'string', 'max:255'],
            'address.line_2' => ['nullable', 'string', 'max:255'],
            'address.postal_code' => ['nullable', 'string', 'max:32'],
            'address.country_id' => ['nullable', 'uuid', 'required_with:address.state_province_id,address.district_id,address.city_id'],
            'address.state_province_id' => ['nullable', 'uuid'],
            'address.district_id' => ['nullable', 'uuid'],
            'address.city_id' => ['nullable', 'uuid', 'required_with:address.country_id,address.state_province_id,address.district_id'],
        ];
    }
}
