<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AttendanceRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'nonce' => 'required|string|size:64',
            'photo' => 'required|image|mimes:jpeg,png,webp|max:3072', // 3MB
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
        ];
    }

    public function messages()
    {
        return [
            'photo.required' => 'Live photo capture is required.',
            'photo.image' => 'The file must be a valid image.',
            'nonce.required' => 'Security token is missing.',
            'nonce.size' => 'Invalid security token.',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($this->has('captured_at')) {
                $capturedAt = Carbon::parse($this->captured_at);
                if ($capturedAt->diffInSeconds(now()) > 30) {
                    $validator->errors()->add('photo', 'Photo capture is too old. Please take a fresh photo.');
                }
            }
        });
    }
}