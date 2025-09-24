<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\AttendanceLog;
use App\Models\AttendanceNonce;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class CleanupAttendance extends Command
{
    protected $signature = 'attendance:cleanup {--days=90 : Remove records older than this many days}';
    protected $description = 'Clean up old attendance records and images';

    public function handle()
    {
        $days = $this->option('days');
        $cutoffDate = Carbon::now()->subDays($days);

        // Clean up expired nonces
        AttendanceNonce::where('expires_at', '<', $cutoffDate)->delete();

        // Clean up old attendance records and images
        $oldRecords = AttendanceLog::where('work_date', '<', $cutoffDate->format('Y-m-d'))->get();

        foreach ($oldRecords as $record) {
            // Delete images
            if ($record->clock_in_image) {
                Storage::disk('public')->delete($record->clock_in_image);
            }
            if ($record->clock_out_image) {
                Storage::disk('public')->delete($record->clock_out_image);
            }
            
            $record->delete();
        }

        $this->info("Cleaned up attendance records older than {$days} days.");
    }
}