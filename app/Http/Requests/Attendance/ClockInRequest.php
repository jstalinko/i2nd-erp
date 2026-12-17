<?php

namespace App\Http\Requests\Attendance;

use App\Models\Attendance;
use Illuminate\Foundation\Http\FormRequest;

class ClockInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('record', Attendance::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'Pilih cabang tempat Anda bertugas.',
            'latitude.required' => 'Lokasi GPS wajib diaktifkan untuk melakukan absensi.',
            'longitude.required' => 'Lokasi GPS wajib diaktifkan untuk melakukan absensi.',
            'photo.required' => 'Foto selfie wajib diambil sebelum absen masuk.',
            'photo.image' => 'File selfie harus berupa gambar yang valid.',
            'photo.max' => 'Ukuran foto selfie maksimal 5 MB.',
        ];
    }
}
