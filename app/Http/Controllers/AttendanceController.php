<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\User;
use App\Http\Requests\AttendanceRequest;
use App\Services\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Response;
use Carbon\Carbon;

class AttendanceController extends Controller
{
    protected $attendanceService;

    public function __construct(AttendanceService $attendanceService)
    {
        $this->attendanceService = $attendanceService;
    }

    public function nonce()
    {
        $nonce = $this->attendanceService->generateNonce(Auth::user());
        
        return response()->json([
            'nonce' => $nonce,
            'expires_in' => 60,
        ]);
    }

    public function clockIn(AttendanceRequest $request)
    {
        // Validate nonce
        if (!$this->attendanceService->validateNonce(Auth::user(), $request->nonce)) {
            return response()->json([
                'message' => 'Invalid or expired security token.'
            ], 422);
        }

        try {
            // Process image
            $imagePath = $this->attendanceService->processImage(
                $request->file('photo'), 
                'clock_in'
            );

            // Clock in
            $attendance = $this->attendanceService->clockIn(Auth::user(), [
                'image_path' => $imagePath,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'device_info' => json_encode($this->getDeviceInfo()),
            ]);

            return response()->json([
                'message' => 'Successfully clocked in!',
                'attendance' => $attendance,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }
    }

    public function clockOut(AttendanceRequest $request)
    {
        // Validate nonce
        if (!$this->attendanceService->validateNonce(Auth::user(), $request->nonce)) {
            return response()->json([
                'message' => 'Invalid or expired security token.'
            ], 422);
        }

        try {
            // Process image
            $imagePath = $this->attendanceService->processImage(
                $request->file('photo'), 
                'clock_out'
            );

            // Clock out
            $attendance = $this->attendanceService->clockOut(Auth::user(), [
                'image_path' => $imagePath,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'device_info' => json_encode($this->getDeviceInfo()),
            ]);

            return response()->json([
                'message' => 'Successfully clocked out!',
                'attendance' => $attendance,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage()
            ], 422);
        }
    }

    public function status()
    {
        $attendance = $this->attendanceService->getTodayAttendance(Auth::user());
        
        return response()->json([
            'attendance' => $attendance,
            'current_time' => now()->toISOString(),
        ]);
    }

    public function history(Request $request)
    {
        $user = Auth::user();
        $query = AttendanceLog::with('user')
            ->when(!$user->isAdmin(), function ($q) use ($user) {
                return $q->where('user_id', $user->id);
            })
            ->orderBy('work_date', 'desc');

        if ($request->has('start_date') && $request->has('end_date')) {
            $query->forDateRange($request->start_date, $request->end_date);
        }

        if ($request->has('user_id') && $user->isAdmin()) {
            $query->forUser($request->user_id);
        }

        $attendance = $query->paginate(20);

        return response()->json($attendance);
    }

    public function export(Request $request)
    {
        $this->authorize('export', AttendanceLog::class);

        $startDate = $request->get('start_date', now()->subDays(30)->format('Y-m-d'));
        $endDate = $request->get('end_date', now()->format('Y-m-d'));

        $attendance = AttendanceLog::with('user')
            ->forDateRange($startDate, $endDate)
            ->when($request->has('user_id'), function ($q) use ($request) {
                $q->forUser($request->user_id);
            })
            ->get();

        $csvData = "Employee,Work Date,Clock In,Clock Out,Duration,Status\n";

        foreach ($attendance as $log) {
            $csvData .= sprintf(
                "%s,%s,%s,%s,%s,%s\n",
                $log->user->name,
                $log->work_date->format('Y-m-d'),
                $log->clock_in_at ? $log->clock_in_at->format('H:i:s') : 'N/A',
                $log->clock_out_at ? $log->clock_out_at->format('H:i:s') : 'N/A',
                $log->duration ?? 'N/A',
                $log->status
            );
        }

        $filename = "attendance_export_{$startDate}_to_{$endDate}.csv";

        return Response::make($csvData, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"',
        ]);
    }

    private function getDeviceInfo()
    {
        return [
            'browser' => $this->getBrowser(),
            'platform' => $this->getPlatform(),
        ];
    }

    private function getBrowser()
    {
        $userAgent = request()->userAgent();
        if (strpos($userAgent, 'Chrome') !== false) return 'Chrome';
        if (strpos($userAgent, 'Firefox') !== false) return 'Firefox';
        if (strpos($userAgent, 'Safari') !== false) return 'Safari';
        return 'Unknown';
    }

    private function getPlatform()
    {
        $userAgent = request()->userAgent();
        if (strpos($userAgent, 'Windows') !== false) return 'Windows';
        if (strpos($userAgent, 'Mac') !== false) return 'Mac';
        if (strpos($userAgent, 'Linux') !== false) return 'Linux';
        if (strpos($userAgent, 'Android') !== false) return 'Android';
        if (strpos($userAgent, 'iPhone') !== false) return 'iOS';
        return 'Unknown';
    }
}