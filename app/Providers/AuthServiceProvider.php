<?php

namespace App\Providers;

use App\Models\AttendanceLog;
use App\Policies\AttendanceLogPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        AttendanceLog::class => AttendanceLogPolicy::class,
    ];

    public function boot()
    {
        $this->registerPolicies();
    }
}