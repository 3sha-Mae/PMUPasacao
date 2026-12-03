<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;

class AuditLogController extends Controller
{
    public function index()
    {
        $logs = AuditLog::with('user.roles')->latest()->paginate(request('per_page', 20));
        $logs->getCollection()->transform(function ($log) {
            $log->user = $log->user ? UserResource::make($log->user)->resolve() : null;
            return $log;
        });
        return response()->json($logs);
    }

    public function show(AuditLog $auditLog)
    {
        $auditLog->load('user.roles');
        if ($auditLog->user) {
            $auditLog->user = UserResource::make($auditLog->user)->resolve();
        }
        return response()->json($auditLog);
    }
}
