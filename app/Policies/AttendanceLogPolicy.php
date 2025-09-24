<?php

namespace App\Policies;

use App\Models\AttendanceLog;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class AttendanceLogPolicy
{
    public function viewAny(User $user)
    {
        return $user->isAdmin();
    }

    public function view(User $user, AttendanceLog $attendanceLog)
    {
        return $user->isAdmin() || $attendanceLog->user_id === $user->id;
    }

    public function export(User $user)
    {
        return $user->isAdmin();
    }

    public function correct(User $user)
    {
        return $user->isAdmin();
    }
}