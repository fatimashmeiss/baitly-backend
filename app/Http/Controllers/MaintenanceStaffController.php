<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceStaff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class MaintenanceStaffController extends Controller
{
    public function index()
    {
        return response()->json(
            MaintenanceStaff::with([
                'maintenanceRequests',
            ])->get()
        );
    }

    public function show($id)
    {
        $staff = MaintenanceStaff::with([
            'maintenanceRequests',
        ])->find($id);

        if (!$staff) {
            return response()->json([
                'message' => 'Maintenance staff not found',
            ], 404);
        }

        return response()->json($staff);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'email' => 'required|email|max:100|unique:maintenancestaff,email',
            'password' => 'required|string|min:6|max:255',
            'specialization' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance staff validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $apiToken = Str::random(80);

        $staff = MaintenanceStaff::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => strtolower($request->email),
            'password' => Hash::make($request->password),
            'api_token' => $apiToken,
            'specialization' => $request->specialization,
        ]);

        $staffData = $staff->load([
            'maintenanceRequests',
        ])->toArray();

        $staffData['api_token'] = $apiToken;
        $staffData['user_role'] = 'maintenance_staff';

        return response()->json([
            'message' => 'Maintenance staff added successfully',
            'data' => $staffData,
        ], 201);
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:100',
            'password' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance staff login validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $staff = MaintenanceStaff::whereRaw('LOWER(email) = ?', [
            strtolower($request->email),
        ])->first();

        if (!$staff) {
            return response()->json([
                'message' => 'Maintenance staff account not found',
            ], 404);
        }

        if (!$this->passwordMatches($request->password, $staff->password)) {
            return response()->json([
                'message' => 'Incorrect password',
            ], 401);
        }

        if ($this->passwordNeedsHashing($staff->password)) {
            $staff->password = Hash::make($request->password);
        }

        $apiToken = Str::random(80);
        $staff->api_token = $apiToken;
        $staff->save();

        $staffData = $staff->load([
            'maintenanceRequests',
        ])->toArray();

        $staffData['api_token'] = $apiToken;
        $staffData['user_role'] = 'maintenance_staff';

        return response()->json([
            'message' => 'Maintenance staff login successful',
            'data' => $staffData,
        ]);
    }

    public function logout(Request $request)
    {
        $token = $this->getTokenFromRequest($request);

        if (!$token) {
            return response()->json([
                'message' => 'Token is required',
            ], 401);
        }

        $staff = MaintenanceStaff::where('api_token', $token)->first();

        if (!$staff) {
            return response()->json([
                'message' => 'Invalid token',
            ], 401);
        }

        $staff->api_token = null;
        $staff->save();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function update(Request $request, $id)
    {
        $staff = MaintenanceStaff::find($id);

        if (!$staff) {
            return response()->json([
                'message' => 'Maintenance staff not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|required|string|max:50',
            'last_name' => 'sometimes|required|string|max:50',
            'email' => 'sometimes|required|email|max:100|unique:maintenancestaff,email,' . $id . ',staff_id',
            'password' => 'nullable|string|min:6|max:255',
            'specialization' => 'nullable|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance staff update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('first_name')) {
            $staff->first_name = $request->first_name;
        }

        if ($request->has('last_name')) {
            $staff->last_name = $request->last_name;
        }

        if ($request->has('email')) {
            $staff->email = strtolower($request->email);
        }

        if ($request->has('password') && $request->password !== null) {
            $staff->password = Hash::make($request->password);
        }

        if ($request->has('specialization')) {
            $staff->specialization = $request->specialization;
        }

        $staff->save();

        return response()->json([
            'message' => 'Maintenance staff updated successfully',
            'data' => $staff->load([
                'maintenanceRequests',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $staff = MaintenanceStaff::find($id);

        if (!$staff) {
            return response()->json([
                'message' => 'Maintenance staff not found',
            ], 404);
        }

        $staff->delete();

        return response()->json([
            'message' => 'Maintenance staff deleted successfully',
        ]);
    }

    private function passwordMatches($plainPassword, $storedPassword)
    {
        if ($plainPassword === $storedPassword) {
            return true;
        }

        try {
            return Hash::check($plainPassword, $storedPassword);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function passwordNeedsHashing($storedPassword)
    {
        try {
            return Hash::needsRehash($storedPassword);
        } catch (\Throwable $e) {
            return true;
        }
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