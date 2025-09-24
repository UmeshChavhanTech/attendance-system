<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\AttendanceNonce;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class AttendanceTest extends TestCase
{
    public function test_employee_can_clock_in_with_valid_nonce()
    {
        Storage::fake('public');
        
        $user = User::factory()->create();
        $nonce = AttendanceNonce::create([
            'user_id' => $user->id,
            'token' => 'testnonce123',
            'expires_at' => now()->addMinutes(5),
        ]);

        $response = $this->actingAs($user)->post('/attendance/clock-in', [
            'nonce' => 'testnonce123',
            'photo' => UploadedFile::fake()->image('attendance.jpg', 640, 480),
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('attendance_logs', [
            'user_id' => $user->id,
        ]);
    }

    public function test_employee_cannot_clock_in_with_invalid_nonce()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/attendance/clock-in', [
            'nonce' => 'invalidnonce',
            'photo' => UploadedFile::fake()->image('attendance.jpg'),
        ]);

        $response->assertStatus(422);
    }

    public function test_employee_cannot_clock_in_twice_same_day()
    {
        $user = User::factory()->create();
        
        // First clock-in
        $nonce1 = AttendanceNonce::create([
            'user_id' => $user->id,
            'token' => 'nonce1',
            'expires_at' => now()->addMinutes(5),
        ]);

        $this->actingAs($user)->post('/attendance/clock-in', [
            'nonce' => 'nonce1',
            'photo' => UploadedFile::fake()->image('attendance1.jpg'),
        ]);

        // Second clock-in attempt
        $nonce2 = AttendanceNonce::create([
            'user_id' => $user->id,
            'token' => 'nonce2',
            'expires_at' => now()->addMinutes(5),
        ]);

        $response = $this->actingAs($user)->post('/attendance/clock-in', [
            'nonce' => 'nonce2',
            'photo' => UploadedFile::fake()->image('attendance2.jpg'),
        ]);

        $response->assertStatus(422);
    }
}