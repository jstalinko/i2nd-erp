<?php

namespace App\Services\Foundation;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Branch
    {
        if (! $company->is_active) {
            throw ValidationException::withMessages([
                'company_id' => 'Perusahaan nonaktif tidak dapat menambahkan cabang baru.',
            ]);
        }

        return DB::transaction(function () use ($company, $data): Branch {
            $code = strtoupper(trim((string) $data['code']));

            return Branch::query()->create([
                'company_id' => $company->id,
                'code' => $code,
                'name' => trim((string) $data['name']),
                'address' => trim((string) $data['address']),
                'city' => trim((string) $data['city']),
                'province' => trim((string) $data['province']),
                'postal_code' => isset($data['postal_code']) && trim((string) $data['postal_code']) !== ''
                    ? trim((string) $data['postal_code'])
                    : null,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
                'latitude' => array_key_exists('latitude', $data) && $data['latitude'] !== null && $data['latitude'] !== ''
                    ? (float) $data['latitude']
                    : null,
                'longitude' => array_key_exists('longitude', $data) && $data['longitude'] !== null && $data['longitude'] !== ''
                    ? (float) $data['longitude']
                    : null,
                'google_maps_url' => isset($data['google_maps_url']) && trim((string) $data['google_maps_url']) !== ''
                    ? trim((string) $data['google_maps_url'])
                    : null,
                'work_start_time' => isset($data['work_start_time']) && trim((string) $data['work_start_time']) !== ''
                    ? trim((string) $data['work_start_time'])
                    : '09:00',
                'work_end_time' => isset($data['work_end_time']) && trim((string) $data['work_end_time']) !== ''
                    ? trim((string) $data['work_end_time'])
                    : '17:00',
                'attendance_radius_meters' => isset($data['attendance_radius_meters']) && $data['attendance_radius_meters'] !== ''
                    ? min(100, max(10, (int) $data['attendance_radius_meters']))
                    : 100,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data, bool $allowCodeChange = false): Branch
    {
        return DB::transaction(function () use ($branch, $data, $allowCodeChange): Branch {
            $newCode = array_key_exists('code', $data)
                ? strtoupper(trim((string) $data['code']))
                : $branch->code;

            if ($newCode !== $branch->code && $branch->hasDocuments() && ! $allowCodeChange) {
                throw ValidationException::withMessages([
                    'code' => 'Kode cabang tidak boleh diubah karena cabang sudah memiliki dokumen.',
                ]);
            }

            $branch->fill([
                'code' => $newCode,
                'name' => trim((string) $data['name']),
                'address' => trim((string) $data['address']),
                'city' => trim((string) $data['city']),
                'province' => trim((string) $data['province']),
                'postal_code' => isset($data['postal_code']) && trim((string) $data['postal_code']) !== ''
                    ? trim((string) $data['postal_code'])
                    : null,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
            ]);

            $locationSync = [];

            if (array_key_exists('latitude', $data)) {
                $branch->latitude = $data['latitude'] !== null && $data['latitude'] !== ''
                    ? (float) $data['latitude']
                    : null;
                $locationSync['latitude'] = $branch->latitude;
            }

            if (array_key_exists('longitude', $data)) {
                $branch->longitude = $data['longitude'] !== null && $data['longitude'] !== ''
                    ? (float) $data['longitude']
                    : null;
                $locationSync['longitude'] = $branch->longitude;
            }

            if (array_key_exists('google_maps_url', $data)) {
                $branch->google_maps_url = $data['google_maps_url'] !== null && trim((string) $data['google_maps_url']) !== ''
                    ? trim((string) $data['google_maps_url'])
                    : null;
                $locationSync['google_maps_url'] = $branch->google_maps_url;
            }

            if (array_key_exists('work_start_time', $data) && $data['work_start_time'] !== null && trim((string) $data['work_start_time']) !== '') {
                $branch->work_start_time = trim((string) $data['work_start_time']);
            }

            if (array_key_exists('work_end_time', $data) && $data['work_end_time'] !== null && trim((string) $data['work_end_time']) !== '') {
                $branch->work_end_time = trim((string) $data['work_end_time']);
            }

            if (array_key_exists('attendance_radius_meters', $data) && $data['attendance_radius_meters'] !== null && $data['attendance_radius_meters'] !== '') {
                $branch->attendance_radius_meters = min(100, max(10, (int) $data['attendance_radius_meters']));
            }

            if (array_key_exists('is_active', $data)) {
                $branch->is_active = (bool) $data['is_active'];
            }

            $branch->save();

            if ($locationSync !== [] && $branch->publicProfile()->exists()) {
                $branch->publicProfile()->update($locationSync);
            }

            return $branch->refresh();
        });
    }

    public function setActive(Branch $branch, bool $isActive): Branch
    {
        return DB::transaction(function () use ($branch, $isActive): Branch {
            $branch->is_active = $isActive;
            $branch->save();

            return $branch->refresh();
        });
    }
}
