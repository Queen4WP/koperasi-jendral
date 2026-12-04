<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectLoanRequest extends FormRequest
{
    public function authorize()
    {
        $user = auth('admin')->user() ?? $this->user();
        return $user !== null && $user->role === 'admin';
    }

    public function rules()
    {
        return [
            'rejection_reason' => ['required', 'string', 'max:500'],
        ];
    }
}
