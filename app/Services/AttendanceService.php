<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\AttendanceNonce;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;
use Carbon\Carbon;

class AttendanceService
{
    public function generateNonce(User $user): string
    {
        // Clean up expired nonces
        AttendanceNonce::where('user_id', $user->id)
            ->where('expires_at', '<', now())
            ->delete();

        $token = bin2hex(random_bytes(32));
        
        AttendanceNonce::create([
            'user_id' => $user->id,
            'token' => $token,
            'expires_at' => now()->addMinutes(1), // 60 seconds
        ]);

        return $token;
    }

    public function validateNonce(User $user, string $nonce): bool
    {
        $nonceModel = AttendanceNonce::where('user_id', $user->id)
            ->where('token', $nonce)
            ->first();

        if (!$nonceModel || !$nonceModel->isValid()) {
            return false;
        }

        $nonceModel->markAsUsed();
        return true;
    }

    public function processImage($image, string $type): string
    {
        // Validate and process image
        $img = Image::make($image);
        
        // Resize if too large
        if ($img->width() > 1920 || $img->height() > 1080) {
            $img->resize(1920, 1080, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize();
            });
        }

        // Compress image
        $img->encode('jpg', 85);
        
        $filename = $type . '_' . now()->timestamp . '_' . uniqid() . '.jpg';
        $path = 'attendance/' . $filename;
        
        Storage::disk('public')->put($path, $img->stream());
        
        return $path;
    }

    public function getTodayAttendance(User $user): ?AttendanceLog
    {
        $orgTimezone = config('app.org_timezone', 'UTC');
        $workDate = now()->timezone($orgTimezone)->format('Y-m-d');
        
        return AttendanceLog::where('user_id', $user->id)
            ->where('work_date', $workDate)
            ->first();
    }

    public function clockIn(User $user, array $data): AttendanceLog
    {
        $orgTimezone = config('app.org_timezone', 'UTC');
        $workDate = now()->timezone($orgTimezone)->format('Y-m-d');
        
        // Check if already clocked in today
        $attendance = $this->getTodayAttendance($user);
        
        if ($attendance && $attendance->clock_in_at) {
            throw new \Exception('You have already clocked in today.');
        }

        if (!$attendance) {
            $attendance = new AttendanceLog([
                'user_id' => $user->id,
                'work_date' => $workDate,
            ]);
        }

        $attendance->fill([
            'clock_in_at' => now(),
            'clock_in_image' => $data['image_path'],
            'ip_address' => $data['ip_address'],
            'user_agent' => $data['user_agent'],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'device_info' => $data['device_info'] ?? null,
        ]);

        $attendance->save();

        return $attendance;
    }

    public function clockOut(User $user, array $data): AttendanceLog
    {
        $attendance = $this->getTodayAttendance($user);
        
        if (!$attendance || !$attendance->clock_in_at) {
            throw new \Exception('You must clock in before clocking out.');
        }

        if ($attendance->clock_out_at) {
            throw new \Exception('You have already clocked out today.');
        }

        $attendance->update([
            'clock_out_at' => now(),
            'clock_out_image' => $data['image_path'],
            'ip_address' => $data['ip_address'], // Update with current request info
            'user_agent' => $data['user_agent'],
            'latitude' => $data['latitude'] ?? null,
            'longitude' => $data['longitude'] ?? null,
            'device_info' => $data['device_info'] ?? null,
        ]);

        return $attendance;
    }
}