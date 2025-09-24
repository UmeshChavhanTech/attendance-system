<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendanceCorrection extends Model
{
    use HasFactory;

    protected $fillable = [
        'attendance_log_id',
        'admin_id',
        'type',
        'corrected_time',
        'reason',
    ];

    protected $casts = [
        'corrected_time' => 'datetime',
    ];

    public function attendanceLog()
    {
        return $this->belongsTo(AttendanceLog::class);
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'admin_id');
    }
}