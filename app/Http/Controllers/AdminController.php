<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class AdminController extends Controller
{
    public function index()
    {
        return response()->json(
            Admin::with([
                'bookings',
                'dorms',
            ])->get()
        );
    }

    public function show($id)
    {
        $admin = Admin::with([
            'bookings',
            'dorms',
        ])->find($id);

        if (!$admin) {
            return response()->json([
                'message' => 'Admin not found',
            ], 404);
        }

        return response()->json($admin);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'email' => 'required|email|max:100|unique:admin,email',
            'password' => 'required|string|min:6|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Admin validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $apiToken = Str::random(80);

        $admin = Admin::create([
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => strtolower($request->email),
            'password' => Hash::make($request->password),
            'api_token' => $apiToken,
        ]);

        $adminData = $admin->load([
            'bookings',
            'dorms',
        ])->toArray();

        $adminData['api_token'] = $apiToken;
        $adminData['user_role'] = 'admin';

        return response()->json([
            'message' => 'Admin added successfully',
            'data' => $adminData,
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
                'message' => 'Admin login validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $admin = Admin::whereRaw('LOWER(email) = ?', [
            strtolower($request->email),
        ])->first();

        if (!$admin) {
            return response()->json([
                'message' => 'Admin account not found',
            ], 404);
        }

        if (!$this->passwordMatches($request->password, $admin->password)) {
            return response()->json([
                'message' => 'Incorrect password',
            ], 401);
        }

        if ($this->passwordNeedsHashing($admin->password)) {
            $admin->password = Hash::make($request->password);
        }

        $apiToken = Str::random(80);
        $admin->api_token = $apiToken;
        $admin->save();

        $adminData = $admin->load([
            'bookings',
            'dorms',
        ])->toArray();

        $adminData['api_token'] = $apiToken;
        $adminData['user_role'] = 'admin';

        return response()->json([
            'message' => 'Admin login successful',
            'data' => $adminData,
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

        $admin = Admin::where('api_token', $token)->first();

        if (!$admin) {
            return response()->json([
                'message' => 'Invalid token',
            ], 401);
        }

        $admin->api_token = null;
        $admin->save();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }

    public function update(Request $request, $id)
    {
        $admin = Admin::find($id);

        if (!$admin) {
            return response()->json([
                'message' => 'Admin not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|required|string|max:50',
            'last_name' => 'sometimes|required|string|max:50',
            'email' => 'sometimes|required|email|max:100|unique:admin,email,' . $id . ',admin_id',
            'password' => 'nullable|string|min:6|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Admin update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('first_name')) {
            $admin->first_name = $request->first_name;
        }

        if ($request->has('last_name')) {
            $admin->last_name = $request->last_name;
        }

        if ($request->has('email')) {
            $admin->email = strtolower($request->email);
        }

        if ($request->has('password') && $request->password !== null) {
            $admin->password = Hash::make($request->password);
        }

        $admin->save();

        return response()->json([
            'message' => 'Admin updated successfully',
            'data' => $admin->load([
                'bookings',
                'dorms',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $admin = Admin::find($id);

        if (!$admin) {
            return response()->json([
                'message' => 'Admin not found',
            ], 404);
        }

        $admin->delete();

        return response()->json([
            'message' => 'Admin deleted successfully',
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