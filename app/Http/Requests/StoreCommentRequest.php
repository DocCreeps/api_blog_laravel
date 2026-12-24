<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCommentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'max:1000'],
            'post_id' => ['required', Rule::exists('posts', 'id')->withoutTrashed()],
            'parent_id' => ['nullable', Rule::exists('comments', 'id')->withoutTrashed()],
        ];
    }
}
