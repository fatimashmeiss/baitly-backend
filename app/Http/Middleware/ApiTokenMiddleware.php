<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\MaintenanceStaff;
use App\Models\Resident;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiTokenMiddleware
{
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $token = $this->getTokenFromRequest($request);

        if (!$token) {
            return response()->json([
                'message' => 'Unauthorized. API token is required.',
            ], 401);
        }

        if (empty($roles)) {
            $roles = ['resident', 'admin', 'maintenance_staff'];
        }

        $authUser = null;
        $authRole = null;

        foreach ($roles as $role) {
            $role = strtolower($role);

            if ($role === 'resident') {
                $resident = Resident::where('api_token', $token)->first();

                if ($resident) {
                    $authUser = $resident;
                    $authRole = 'resident';
                    break;
                }
            }

            if ($role === 'admin') {
                $admin = Admin::where('api_token', $token)->first();

                if ($admin) {
                    $authUser = $admin;
                    $authRole = 'admin';
                    break;
                }
            }

            if ($role === 'maintenance_staff' || $role === 'maintenance-staff' || $role === 'staff') {
                $staff = MaintenanceStaff::where('api_token', $token)->first();

                if ($staff) {
                    $authUser = $staff;
                    $authRole = 'maintenance_staff';
                    break;
                }
            }
        }

        if (!$authUser) {
            return response()->json([
                'message' => 'Unauthorized. Invalid token or role.',
            ], 401);
        }

        $request->attributes->set('auth_user', $authUser);
        $request->attributes->set('auth_role', $authRole);

        return $next($request);
    }

    private function getTokenFromRequest(Request $request)
    {
        $header = $request->header('Authorization');

        if ($header && str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }

        return $request->api_token;
    }
}